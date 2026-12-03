<?php

/**
 * Helper pemeriksaan drawing oleh QC (centang per drawing + tombol "Selesai").
 *
 * Tabel dibuat otomatis kalau belum ada:
 *   qc_drawing_checks : drawing yang sudah dicentang QC
 *   qc_drawing_done   : saat QC menekan "Selesai" (menyimpan daftar drawing saat itu)
 *
 * Status "done" hanya sah selama:
 *   - ada drawing aktif (yang punya PDF, karena QC hanya melihat PDF),
 *   - semua drawing itu masih tercentang, dan
 *   - daftar drawing aktif sama dengan saat tombol Selesai ditekan
 *     (kalau Drafter upload drawing baru / revisi, QC harus cek ulang).
 */

function qcdc_ensure_tables(mysqli $conn): void
{
    static $done = false;
    if ($done) return;
    $done = true;

    try {
        $conn->query(
            "CREATE TABLE IF NOT EXISTS qc_drawing_checks (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                project_id INT UNSIGNED NOT NULL,
                drawing_id INT UNSIGNED NOT NULL,
                checked_by INT UNSIGNED DEFAULT NULL,
                checked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_project_drawing (project_id, drawing_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $conn->query(
            "CREATE TABLE IF NOT EXISTS qc_drawing_done (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                project_id INT UNSIGNED NOT NULL,
                drawings_hash CHAR(32) NOT NULL,
                done_by INT UNSIGNED DEFAULT NULL,
                done_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_project (project_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    } catch (Throwable $e) { /* dicek lewat query berikutnya */ }
}

/** Drawing aktif yang bisa dilihat QC (punya PDF). */
function qcdc_active_ids(mysqli $conn, int $projectId): array
{
    $ids = [];
    $st = $conn->prepare(
        "SELECT id FROM drawings
         WHERE project_id = ? AND is_active = 1 AND pdf_path IS NOT NULL AND pdf_path <> ''
         ORDER BY id"
    );
    $st->bind_param("i", $projectId);
    $st->execute();
    $r = $st->get_result();
    while ($row = $r->fetch_assoc()) $ids[] = (int) $row["id"];
    $st->close();
    return $ids;
}

function qcdc_state(mysqli $conn, int $projectId): array
{
    qcdc_ensure_tables($conn);

    $ids = qcdc_active_ids($conn, $projectId);

    $checked = [];
    $st = $conn->prepare("SELECT drawing_id FROM qc_drawing_checks WHERE project_id = ?");
    $st->bind_param("i", $projectId);
    $st->execute();
    $r = $st->get_result();
    while ($row = $r->fetch_assoc()) $checked[] = (int) $row["drawing_id"];
    $st->close();
    $checked = array_values(array_intersect($checked, $ids));

    $hash = md5(implode(",", $ids));

    $st = $conn->prepare(
        "SELECT d.drawings_hash, d.done_at, u.name AS done_by_name
         FROM qc_drawing_done d
         LEFT JOIN users u ON u.id = d.done_by
         WHERE d.project_id = ?
         ORDER BY d.id DESC LIMIT 1"
    );
    $st->bind_param("i", $projectId);
    $st->execute();
    $doneRow = $st->get_result()->fetch_assoc();
    $st->close();

    $total = count($ids);
    $done  = $doneRow && $total > 0
        && $doneRow["drawings_hash"] === $hash
        && count($checked) === $total;

    return [
        "total"         => $total,
        "checked_count" => count($checked),
        "checked"       => $checked,
        "has_done_row"  => (bool) $doneRow,
        "done"          => $done,
        "done_at"       => $done ? $doneRow["done_at"] : null,
        "done_by_name"  => $done ? $doneRow["done_by_name"] : null,
    ];
}

/** Simpan konfirmasi QC ke PPIC (tabel qc_completions, sama dengan qc/completion.php). */
function qcdc_insert_completion(mysqli $conn, int $projectId, string $status, string $note, int $userId): bool
{
    try {
        $ins = $conn->prepare(
            "INSERT INTO qc_completions (project_id, completion_status, completion_note, confirmed_by)
             VALUES (?, ?, ?, ?)"
        );
        return $ins && $ins->bind_param("issi", $projectId, $status, $note, $userId) && $ins->execute();
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Kalau konfirmasi terbaru ke PPIC masih "selesai" padahal pemeriksaan drawing
 * sudah tidak sah lagi (ada centang dibatalkan / drawing baru), ubah jadi
 * "belum_selesai" supaya tombol selesai di PPIC ikut terkunci.
 */
function qcdc_revoke_if_needed(mysqli $conn, int $projectId, array $state, int $userId, string $reason): void
{
    if ($state["done"] || !$state["has_done_row"]) return;

    try {
        $st = $conn->prepare("SELECT completion_status FROM qc_completions WHERE project_id = ? ORDER BY id DESC LIMIT 1");
        $st->bind_param("i", $projectId);
        $st->execute();
        $last = $st->get_result()->fetch_assoc();
        $st->close();

        if ($last && in_array($last["completion_status"], ["selesai", "selesai_dengan_komentar"], true)) {
            qcdc_insert_completion($conn, $projectId, "belum_selesai", $reason, $userId);
        }
    } catch (Throwable $e) { /* abaikan */ }
}