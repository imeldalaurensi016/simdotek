<?php

/**
 * Pemeriksaan drawing Drafter oleh QC.
 *
 *   GET  qc/drawing_check.php?action=status&project_id=ID   (QC, PPIC)
 *   POST qc/drawing_check.php?action=toggle                 (QC)
 *        JSON: { project_id, drawing_ids: [..], checked: true|false }
 *   POST qc/drawing_check.php?action=finish                 (QC)
 *        JSON: { project_id }
 *
 * finish: semua drawing aktif harus sudah dicentang. Hanya MENANDAI pemeriksaan drawing selesai
 * (tidak mengirim apa pun ke PPIC). Setelah itu kotak "Konfirmasi Pemeriksaan ke PPIC" di halaman QC
 * terbuka, dan QC sendiri yang mengirim konfirmasi ke PPIC dari sana (qc/completion.php).
 */

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/../config/notification_helper.php";
require_once __DIR__ . "/../config/qc_drawing_helper.php";

header("Content-Type: application/json; charset=UTF-8");

$action = strtolower(trim((string) ($_GET["action"] ?? "")));

function qcdc_out(array $data): void
{
    echo json_encode(["success" => true, "data" => $data], JSON_UNESCAPED_UNICODE);
    exit;
}

/* tabel qc_completions (dipakai finish & revoke) */
try {
    $conn->query(
        "CREATE TABLE IF NOT EXISTS qc_completions (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            project_id INT UNSIGNED NOT NULL,
            completion_status ENUM('selesai','selesai_dengan_komentar','belum_selesai') NOT NULL,
            completion_note TEXT NULL,
            confirmed_by INT UNSIGNED DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_project (project_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
} catch (Throwable $e) { /* dicek lewat query berikutnya */ }

function qcdc_read_input(): array
{
    $in = json_decode((string) file_get_contents("php://input"), true);
    return is_array($in) ? $in : $_POST;
}

function qcdc_load_project(mysqli $conn, int $projectId): array
{
    $st = $conn->prepare("SELECT id, po_number, project_name FROM projects WHERE id = ? LIMIT 1");
    $st->bind_param("i", $projectId);
    $st->execute();
    $p = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$p) json_error("Project tidak ditemukan.", 404);
    return $p;
}

/* ----- STATUS ----- */
if ($action === "status") {
    $user = require_role(["qc", "ppic"]);
    $projectId = (int) ($_GET["project_id"] ?? 0);
    if ($projectId <= 0) json_error("project_id wajib diisi.", 400);

    $state = qcdc_state($conn, $projectId);

    // Drafter upload drawing baru / revisi setelah QC selesai -> cabut konfirmasi lama.
    if ($user["role"] === "qc") {
        qcdc_revoke_if_needed($conn, $projectId, $state, (int) $user["id"],
            "Ada drawing baru atau revisi dari Drafter, QC perlu memeriksa ulang.");
    }

    qcdc_out($state);
}

/* ----- CENTANG / BATAL CENTANG ----- */
if ($action === "toggle") {
    $user = require_role(["qc"]);
    if ($_SERVER["REQUEST_METHOD"] !== "POST") json_error("Method tidak diperbolehkan.", 405);

    $in        = qcdc_read_input();
    $projectId = (int) ($in["project_id"] ?? 0);
    $checked   = filter_var($in["checked"] ?? false, FILTER_VALIDATE_BOOLEAN);
    $reqIds    = array_values(array_unique(array_map("intval", (array) ($in["drawing_ids"] ?? []))));

    if ($projectId <= 0 || !$reqIds) json_error("project_id dan drawing_ids wajib diisi.", 400);
    qcdc_load_project($conn, $projectId);

    $valid = array_values(array_intersect($reqIds, qcdc_active_ids($conn, $projectId)));
    if (!$valid) json_error("Drawing tidak ditemukan atau sudah tidak aktif.", 404);

    $before = qcdc_state($conn, $projectId);
    $uid    = (int) $user["id"];

    if ($checked) {
        $st = $conn->prepare("INSERT IGNORE INTO qc_drawing_checks (project_id, drawing_id, checked_by) VALUES (?, ?, ?)");
        foreach ($valid as $did) { $st->bind_param("iii", $projectId, $did, $uid); $st->execute(); }
        $st->close();
    } else {
        $st = $conn->prepare("DELETE FROM qc_drawing_checks WHERE project_id = ? AND drawing_id = ?");
        foreach ($valid as $did) { $st->bind_param("ii", $projectId, $did); $st->execute(); }
        $st->close();

        // Batal centang = pemeriksaan harus diselesaikan ulang.
        $dl = $conn->prepare("DELETE FROM qc_drawing_done WHERE project_id = ?");
        $dl->bind_param("i", $projectId);
        $dl->execute();
        $dl->close();

        // Konfirmasi "selesai" yang SUDAH dikirim QC ke PPIC dicabut (kalau belum pernah dikirim, PPIC tidak perlu tahu)
        if ($before["done"]) {
            $st = $conn->prepare("SELECT completion_status FROM qc_completions WHERE project_id = ? ORDER BY id DESC LIMIT 1");
            $st->bind_param("i", $projectId);
            $st->execute();
            $last = $st->get_result()->fetch_assoc();
            $st->close();
            if ($last && in_array($last["completion_status"], ["selesai", "selesai_dengan_komentar"], true)) {
                qcdc_insert_completion($conn, $projectId, "belum_selesai",
                    "QC membatalkan centang drawing, pemeriksaan diulang.", $uid);
            }
        }
    }

    qcdc_out(qcdc_state($conn, $projectId));
}

/* ----- SELESAI (hanya menandai pemeriksaan drawing selesai; konfirmasi ke PPIC dikirim QC terpisah) ----- */
if ($action === "finish") {
    $user = require_role(["qc"]);
    if ($_SERVER["REQUEST_METHOD"] !== "POST") json_error("Method tidak diperbolehkan.", 405);

    $in        = qcdc_read_input();
    $projectId = (int) ($in["project_id"] ?? 0);
    if ($projectId <= 0) json_error("project_id wajib diisi.", 400);

    qcdc_load_project($conn, $projectId);   // pastikan project ada
    $state = qcdc_state($conn, $projectId);
    $uid   = (int) $user["id"];

    if ($state["total"] === 0) {
        json_error("Belum ada drawing dari Drafter untuk diperiksa.", 400);
    }
    if ($state["checked_count"] < $state["total"]) {
        json_error("Masih ada " . ($state["total"] - $state["checked_count"]) . " drawing yang belum dicentang.", 400);
    }
    if ($state["done"]) {
        qcdc_out($state);   // sudah ditandai selesai
    }

    $hash = md5(implode(",", qcdc_active_ids($conn, $projectId)));
    $ins  = $conn->prepare("INSERT INTO qc_drawing_done (project_id, drawings_hash, done_by) VALUES (?, ?, ?)");
    if (!$ins || !$ins->bind_param("isi", $projectId, $hash, $uid) || !$ins->execute()) {
        json_error("Gagal menyimpan status selesai.", 500);
    }
    $ins->close();

    qcdc_out(qcdc_state($conn, $projectId));
}

json_error("Action tidak dikenal. Gunakan: status, toggle, atau finish.", 400);