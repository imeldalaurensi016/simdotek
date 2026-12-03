<?php

/**
 * Buka 1 file pintasan Folder Drafter / Folder Electrical dari detail project (baca-saja, semua divisi drawing).
 *   GET store_file.php?project_id=P&s=d|e&sid=S&id=F[&download=1]
 * File hanya dikirim kalau termasuk pintasan S di project P. Aturan akses sama dengan drawing/file.php:
 * PDF/gambar dilihat di browser (unduh hanya PPIC, Drafter, Engineer, Nesting); file lain (CAD dll.) diunduh.
 */

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/store_common.php";

/* ---- aturan akses drawing (sama dengan drawing/list.php & drawing/file.php) ---- */
if (!defined("DRAWING_HISTORY_ROLES")) {
    define("DRAWING_HISTORY_ROLES", ["ppic", "drafter"]);
    define("DRAWING_PDF_ROLES", ["produksi", "qc", "ppic", "drafter", "warehouse", "engineer"]);
    define("DRAWING_DWG_ROLES", ["ppic", "drafter", "engineer", "produksi", "warehouse", "qc", "nesting"]);
}
if (!defined("DRAWING_DOWNLOAD_ROLES")) {
    define("DRAWING_DOWNLOAD_ROLES", ["ppic", "drafter", "engineer", "nesting"]);
}
/* ---- akhir ---- */

$user = require_login();
$role = strtolower($user["role"]);

header("X-Content-Type-Options: nosniff");

function ds_fail($code, $msg) { http_response_code($code); header("Content-Type: text/plain; charset=UTF-8"); exit($msg); }

$pid = (int) ($_GET["project_id"] ?? 0);
$sp  = (string) ($_GET["s"] ?? "");
$sid = (int) ($_GET["sid"] ?? 0);
$fid = (int) ($_GET["id"] ?? 0);
if ($pid <= 0 || $sid <= 0 || $fid <= 0 || !isset(DS_SPACES[$sp])) { ds_fail(400, "Permintaan tidak valid."); }

$sc = ds_shortcuts($conn, $pid, $sp, $sid)[0] ?? null;
if (!$sc) { ds_fail(404, "Pintasan tidak ditemukan."); }

$f = null;
foreach (ds_files($conn, $sp, $sc) as $row) { if ((int) $row["id"] === $fid) { $f = $row; break; } }
if (!$f) { ds_fail(404, "File tidak termasuk pintasan ini."); }

$ext  = strtolower((string) $f["ext"]);
$view = in_array($ext, DS_VIEW_EXT, true);
if (!in_array($role, $view ? DRAWING_PDF_ROLES : DRAWING_DWG_ROLES, true)) { ds_fail(403, "Anda tidak memiliki akses ke file ini."); }

$wantDl = ($_GET["download"] ?? "") === "1";
if ($view && $wantDl && !in_array($role, DRAWING_DOWNLOAD_ROLES, true)) { ds_fail(403, "Divisi Anda hanya bisa melihat file ini, tidak mengunduhnya."); }

$path = preg_match('/^[a-f0-9]{16}\.[a-z0-9]{1,8}$/', (string) $f["stored_name"])
      ? __DIR__ . "/../uploads/" . DS_SPACES[$sp]["dir"] . "/" . $f["stored_name"] : null;
if (!$path || !is_file($path)) { ds_fail(404, "File fisik tidak ditemukan di server."); }

$types = ["pdf" => "application/pdf", "jpg" => "image/jpeg", "jpeg" => "image/jpeg", "png" => "image/png"];
$download = $wantDl || !$view;

session_write_close();

// sama dengan pintasan di detail project Drafter: Control Copy (isi dicap untuk PDF/JPG/PNG/DXF, nama file bertanda)
require_once __DIR__ . "/../config/control_copy.php";
$ccRow   = ["revision_number" => 0, "uploaded_at" => $f["uploaded_at"]];
$stamped = control_copy_apply($path, $ext, $ccRow);
$dlName  = control_copy_filename($ccRow, (string) pathinfo($f["file_name"], PATHINFO_FILENAME), $ext);

header("Content-Type: " . ($view ? $types[$ext] : "application/octet-stream"));
header("Content-Length: " . ($stamped !== null ? strlen($stamped) : filesize($path)));
header("Content-Disposition: " . ($download ? "attachment" : "inline") . "; filename*=UTF-8''" . rawurlencode($dlName));
if ($stamped !== null) { echo $stamped; } else { readfile($path); }
exit;
