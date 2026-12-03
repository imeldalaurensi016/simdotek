<?php

/**
 * Drawing project DIKUNCI selama Drafter sudah menandai "Gambar Selesai" (projects.drawing_status = SELESAI):
 * upload, revisi, hapus, ganti nama, buat folder, dan pintasan ditolak. Tekan "Batal Lengkap" untuk membuka lagi.
 * Dipanggil di setiap endpoint yang mengubah drawing project; berhenti dengan JSON 423 kalau terkunci.
 */
function drawing_block_if_done(mysqli $conn, int $projectId): void
{
    try {
        $st = $conn->prepare("SELECT drawing_status FROM projects WHERE id = ? LIMIT 1");
        $st->bind_param("i", $projectId);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
    } catch (Throwable $e) { return; }   // kolom drawing_status belum ada: belum pernah ditandai selesai
    if (($row["drawing_status"] ?? "") !== "SELESAI") { return; }
    http_response_code(423);
    header("Content-Type: application/json; charset=UTF-8");
    echo json_encode(["success" => false, "locked" => true,
        "message" => "Gambar project ini sudah ditandai SELESAI, jadi drawing terkunci. Tekan \"Batal Lengkap\" dulu untuk mengubahnya."], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Pastikan tabel drawings punya kolom folder_name (nama folder tempat drawing diupload).
 * Dibuat otomatis sekali saja. Kalau user database tidak boleh ALTER, jalankan manual:
 *
 *   ALTER TABLE drawings
 *     ADD COLUMN folder_name VARCHAR(255) NULL DEFAULT NULL,
 *     ADD INDEX idx_drawings_folder (project_id, folder_name);
 */
function drawing_ensure_folder_column(mysqli $conn): bool
{
    static $ok = null;
    if ($ok !== null) { return $ok; }

    $has = function () use ($conn): bool {
        try {
            $r = $conn->query("SHOW COLUMNS FROM drawings LIKE 'folder_name'");
            return $r && $r->num_rows > 0;
        } catch (Throwable $e) { return false; }
    };

    if ($has()) { return $ok = true; }

    try {
        $conn->query("ALTER TABLE drawings
            ADD COLUMN folder_name VARCHAR(255) NULL DEFAULT NULL,
            ADD INDEX idx_drawings_folder (project_id, folder_name)");
    } catch (Throwable $e) { /* dicek ulang di bawah */ }

    return $ok = $has();
}

/**
 * Bersihkan nama / path folder. Pemisah subfolder "/" DIPERTAHANKAN, contoh: "Folder A/Sub B".
 * Backslash dijadikan "/", karakter kontrol dan ":" dibuang, segmen kosong / "." / ".." diabaikan.
 */
function drawing_clean_folder_name($name): ?string
{
    $name = str_replace("\\", "/", (string) $name);
    $parts = [];
    foreach (explode("/", $name) as $p) {
        $p = trim(preg_replace('/[\x00-\x1F\x7F:]+/u', " ", $p));
        if ($p === "" || $p === "." || $p === "..") { continue; }
        $parts[] = $p;
    }
    if (!$parts) { return null; }
    return mb_substr(implode("/", $parts), 0, 255);
}

/**
 * Tabel folder sungguhan: satu baris = satu folder (pohon lewat parent_id).
 * drawings.folder_id menunjuk ke folder tempat drawing berada.
 * Dibuat otomatis sekali saja. Kalau user database tidak boleh CREATE/ALTER,
 * jalankan sql/drawing_folders.sql secara manual.
 */
function drawing_ensure_folder_table(mysqli $conn): bool
{
    static $ok = null;
    if ($ok !== null) { return $ok; }

    $hasCol = function () use ($conn): bool {
        try {
            $r = $conn->query("SHOW COLUMNS FROM drawings LIKE 'folder_id'");
            return $r && $r->num_rows > 0;
        } catch (Throwable $e) { return false; }
    };

    try {
        $conn->query("CREATE TABLE IF NOT EXISTS drawing_folders (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            project_id INT UNSIGNED NOT NULL,
            parent_id INT UNSIGNED NULL DEFAULT NULL,
            name VARCHAR(255) NOT NULL,
            path VARCHAR(255) NOT NULL,
            created_by INT UNSIGNED NULL DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT current_timestamp(),
            PRIMARY KEY (id),
            UNIQUE KEY uq_folder_path (project_id, path),
            KEY idx_folder_parent (parent_id),
            CONSTRAINT fk_dfolders_project FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE,
            CONSTRAINT fk_dfolders_parent FOREIGN KEY (parent_id) REFERENCES drawing_folders (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) { return $ok = false; }

    if (!$hasCol()) {
        try {
            $conn->query("ALTER TABLE drawings
                ADD COLUMN folder_id INT UNSIGNED NULL DEFAULT NULL,
                ADD INDEX idx_drawings_folder_id (folder_id),
                ADD CONSTRAINT fk_drawings_folder FOREIGN KEY (folder_id) REFERENCES drawing_folders (id) ON DELETE SET NULL");
        } catch (Throwable $e) { /* dicek ulang di bawah */ }
    }

    return $ok = $hasCol();
}

/**
 * Ambil id folder untuk path "Induk/Sub/Sub2"; folder (dan induknya) dibuat kalau belum ada.
 * Return null kalau path kosong (file satuan, tanpa folder).
 * Panggil di dalam transaksi upload supaya ikut rollback kalau gagal.
 */
function drawing_folder_id(mysqli $conn, int $projectId, ?string $path, ?int $userId): ?int
{
    if ($path === null || $path === "") { return null; }

    $parentId = null;
    $acc = [];
    foreach (explode("/", $path) as $seg) {
        $acc[] = $seg;
        $cur = implode("/", $acc);

        $st = $conn->prepare("SELECT id FROM drawing_folders WHERE project_id = ? AND path = ? LIMIT 1");
        $st->bind_param("is", $projectId, $cur);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();

        if ($row) {
            $parentId = (int) $row["id"];
            continue;
        }

        $ins = $conn->prepare("INSERT INTO drawing_folders (project_id, parent_id, name, path, created_by) VALUES (?, ?, ?, ?, ?)");
        $ins->bind_param("iissi", $projectId, $parentId, $seg, $cur, $userId);
        $ins->execute();
        $parentId = (int) $conn->insert_id;
        $ins->close();
    }
    return $parentId;
}