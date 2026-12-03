<?php

/**
 * Bagian bersama endpoint pintasan (shortcut_list / shortcut_add / shortcut_delete).
 * Pintasan hanya REFERENSI: file asli tidak digandakan dan tidak dipindah.
 *
 * Kunci folder:
 *   - path folder dengan "/" sebagai pemisah, mis. "Folder A/Sub B"
 *   - "batch:<id>" untuk folder upload lama (sebelum nama folder disimpan)
 */

require_once __DIR__ . "/../config/database.php";      // $conn (mysqli)
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/drawing_folder.php";

$user = require_role(["drafter", "ppic"]);              // sama seperti history.php

header("Content-Type: application/json; charset=UTF-8");

function sc_out($ok, $extra = [], $code = 200)
{
    http_response_code($code);
    echo json_encode(array_merge(["success" => $ok], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

function sc_user_id($user)
{
    if (is_array($user)) {
        if (isset($user["id"])) { return (int) $user["id"]; }
        if (isset($user["user_id"])) { return (int) $user["user_id"]; }
    }
    return null;
}

function sc_ensure_table($conn)
{
    static $done = false;
    if ($done) { return; }
    try {
        $conn->query("CREATE TABLE IF NOT EXISTS drawing_shortcut_links (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            project_id  INT NOT NULL,
            target_type ENUM('drawing','folder') NOT NULL,
            target_ref  VARCHAR(255) NOT NULL,
            dest_folder VARCHAR(255) NOT NULL,
            uniq_key    CHAR(40) NOT NULL,
            created_by  INT NULL,
            created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_link (project_id, uniq_key),
            KEY idx_dest (project_id, dest_folder(100))
        )");
    } catch (Throwable $e) { /* sudah ada / tidak boleh CREATE: query berikutnya yang melaporkan */ }
    $done = true;
}

// Rapikan kunci folder dari browser
function sc_norm_folder($v)
{
    $v = trim((string) $v);
    if (strncmp($v, "batch:", 6) === 0) {
        $id = (int) substr($v, 6);
        return $id > 0 ? "batch:" . $id : null;
    }
    return drawing_clean_folder_name($v);
}

// $x berada di dalam folder $t (atau sama dengan $t)?
function sc_inside($x, $t)
{
    if ($x === $t) { return true; }
    if (strncmp($t, "batch:", 6) === 0) { return false; }
    return strncmp($x, $t . "/", strlen($t) + 1) === 0;
}

function sc_like($s) { return str_replace(["|", "%", "_"], ["||", "|%", "|_"], $s); }

// $tp = id project ASAL (pintasan lintas project). Kosong untuk pintasan biasa, sehingga kunci lama tetap sama.
function sc_key($type, $ref, $dest, $tp = null)
{
    return sha1($type . "\n" . $ref . "\n" . $dest . ($tp ? "\n#" . (int) $tp : ""));
}

// Kolom target_project_id (project asal drawing untuk pintasan lintas project).
// Dibuat otomatis sekali saja. Kalau user database tidak boleh ALTER, jalankan sql/drawing_shortcut_cross_project.sql.
function sc_has_cross($conn)
{
    static $ok = null;
    if ($ok !== null) { return $ok; }

    $has = function () use ($conn) {
        try {
            $r = $conn->query("SHOW COLUMNS FROM drawing_shortcut_links LIKE 'target_project_id'");
            return $r && $r->num_rows > 0;
        } catch (Throwable $e) { return false; }
    };

    if ($has()) { return $ok = true; }

    try {
        $conn->query("ALTER TABLE drawing_shortcut_links
            ADD COLUMN target_project_id INT NULL DEFAULT NULL AFTER target_type,
            ADD INDEX idx_target_project (target_project_id)");
    } catch (Throwable $e) { /* dicek ulang di bawah */ }

    return $ok = $has();
}

// Folder dianggap ada jika berisi drawing (atau subfolder berisi drawing) atau pernah dipakai sebagai tujuan pintasan
function sc_folder_exists($conn, $pid, $key)
{
    if (strncmp($key, "batch:", 6) === 0) {
        $id = (int) substr($key, 6);
        $st = $conn->prepare("SELECT 1 FROM drawings WHERE id = ? AND project_id = ? LIMIT 1");
        $st->bind_param("ii", $id, $pid);
        $st->execute();
        $ok = $st->get_result()->num_rows > 0;
        $st->close();
        return $ok;
    }

    $like = sc_like($key) . "/%";

    if (drawing_ensure_folder_column($conn)) {
        $st = $conn->prepare("SELECT 1 FROM drawings WHERE project_id = ? AND (folder_name = ? OR folder_name LIKE ? ESCAPE '|') LIMIT 1");
        $st->bind_param("iss", $pid, $key, $like);
        $st->execute();
        $ok = $st->get_result()->num_rows > 0;
        $st->close();
        if ($ok) { return true; }
    }

    // folder kosong yang dibuat lewat "Tambah Folder" juga dianggap ada
    try {
        $t = $conn->query("SHOW TABLES LIKE 'drawing_folders'");
        if ($t && $t->num_rows > 0) {
            $st = $conn->prepare("SELECT 1 FROM drawing_folders WHERE project_id = ? AND (path = ? OR path LIKE ? ESCAPE '|') LIMIT 1");
            $st->bind_param("iss", $pid, $key, $like);
            $st->execute();
            $ok = $st->get_result()->num_rows > 0;
            $st->close();
            if ($ok) { return true; }
        }
    } catch (Throwable $e) { /* abaikan */ }

    $st = $conn->prepare("SELECT 1 FROM drawing_shortcut_links WHERE project_id = ? AND (dest_folder = ? OR dest_folder LIKE ? ESCAPE '|') LIMIT 1");
    $st->bind_param("iss", $pid, $key, $like);
    $st->execute();
    $ok = $st->get_result()->num_rows > 0;
    $st->close();
    return $ok;
}

sc_ensure_table($conn);