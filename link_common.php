<?php

/**
 * Bagian bersama endpoint "Pintasan antar folder" di menu Folder Drafter.
 * Pintasan hanya REFERENSI: file / folder asli tidak digandakan dan tidak dipindah.
 * Hanya role DRAFTER (termasuk Electrical) yang boleh memakai endpoint ini (diatur di common.php).
 *
 * Tabel drafter_folder_pintasan:
 *   dest_folder + dest_path = folder TEMPAT pintasan muncul (dest_path '' = folder induknya)
 *   link_type = 'file'   -> link_ref = "NamaFolder/Sub/file.ext"
 *   link_type = 'folder' -> link_ref = "NamaFolder" atau "NamaFolder/Sub"
 * Referensi memakai NAMA + LOKASI (bukan id), sama seperti pintasan ke project,
 * jadi tetap tersambung walau file diganti (upload ulang dengan nama sama).
 */

require_once __DIR__ . "/common.php";     // $conn, $user (hanya drafter), df_*

function lk_ensure_table($conn)
{
    static $done = false;
    if ($done) { return; }
    try {
        $conn->query("CREATE TABLE IF NOT EXISTS " . DF_T_LINKS . " (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            dest_folder VARCHAR(120) NOT NULL,
            dest_path   VARCHAR(500) NOT NULL DEFAULT '',
            link_type   ENUM('file','folder') NOT NULL,
            link_ref    VARCHAR(700) NOT NULL,
            uniq_key    CHAR(40) NOT NULL,
            created_by  INT NULL,
            created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_folder_link (uniq_key),
            KEY idx_link_dest (dest_folder)
        ) CHARACTER SET utf8mb4");
    } catch (Throwable $e) {
        error_log("[SIMDOTEK pintasan] gagal membuat tabel " . DF_T_LINKS . ": " . $e->getMessage());
    }
    $done = true;
}

function lk_key($type, $ref, $destFolder, $destPath)
{
    return sha1($type . "\n" . mb_strtolower($ref, "UTF-8") . "\n" . mb_strtolower($destFolder, "UTF-8") . "\n" . mb_strtolower($destPath, "UTF-8"));
}

// "Folder/Sub/file.ext" -> ["Folder", "Sub/file.ext", [segmen...]]; null kalau tidak valid
function lk_split_ref($ref)
{
    $segs = df_split_path($ref);
    if ($segs === null) { return null; }
    return [$segs[0], implode("/", array_slice($segs, 1)), $segs];
}

// Cari file di Folder Drafter dari folder + lokasi di dalamnya
function lk_find_file($conn, $folder, $rel)
{
    $key = df_key($folder, $rel);
    $st = $conn->prepare(
        "SELECT f.id, f.folder_name, f.rel_path, f.file_name, f.ext, f.size_bytes, f.uploaded_at, u.name AS uploaded_by_name
         FROM " . DF_T_FILES . " f LEFT JOIN users u ON u.id = f.uploaded_by
         WHERE f.path_hash = ? LIMIT 1"
    );
    $st->bind_param("s", $key);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return $row ?: null;
}

// Ringkasan satu folder (atau subfolder); folder KOSONG tetap dianggap ada. null kalau tidak ada.
function lk_folder_info($conn, $folder, $sub)
{
    $root = df_folder_exists($conn, $folder);
    if ($root === null) { return null; }
    if ($sub !== "" && df_rel_exists($conn, $root, $sub) !== "dir") { return null; }

    if ($sub === "") {
        $st = $conn->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(size_bytes),0) AS s FROM " . DF_T_FILES . " WHERE folder_name = ?");
        $st->bind_param("s", $root);
    } else {
        $like = df_like($sub) . "/%";
        $st = $conn->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(size_bytes),0) AS s FROM " . DF_T_FILES . " WHERE folder_name = ? AND rel_path LIKE ? ESCAPE '|'");
        $st->bind_param("ss", $root, $like);
    }
    $st->execute();
    $r = $st->get_result()->fetch_assoc();
    $st->close();
    return ["folder_name" => $root, "file_count" => (int) $r["n"], "total_size" => (int) $r["s"]];
}

lk_ensure_table($conn);