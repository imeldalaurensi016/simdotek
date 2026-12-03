<?php
// Download satu folder (beserta subfolder) sebagai ZIP. Nama file di dalam ZIP = nomor drawing + ekstensi.
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/drawing_folder.php";

require_once __DIR__ . "/../config/project_data.php";   // aturan akses drawing bersama (DRAWING_PDF_ROLES / DRAWING_DWG_ROLES)

$user = require_login();
$role = (string) ($user["role"] ?? "");
// sama persis dengan drawing/list.php & drawing/file.php: siapa yang boleh membuka file satuan, boleh juga mengunduh ZIP-nya
$canPdf = drawing_can_access_type($role, "pdf");
$canDwg = drawing_can_access_type($role, "dwg");

function dl_fail($msg, $code)
{
    http_response_code($code);
    header("Content-Type: application/json; charset=UTF-8");
    echo json_encode(["success" => false, "message" => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}
function dl_seg($s)
{
    $s = trim((string) preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', "_", (string) $s));
    return $s === "" ? "_" : $s;
}

if (!$canPdf && !$canDwg) { dl_fail("Role Anda tidak punya akses ke file drawing.", 403); }
if (!drawing_can_download($role)) { dl_fail("Divisi Anda hanya bisa melihat drawing di browser, tidak bisa mengunduh.", 403); }
if (!class_exists("ZipArchive")) { dl_fail("Ekstensi PHP zip belum aktif di server (aktifkan extension=zip di php.ini).", 500); }

$pid = (int) ($_GET["project_id"] ?? 0);
$folder = drawing_clean_folder_name($_GET["folder"] ?? "");
if ($pid <= 0 || $folder === null || strncmp($folder, "batch:", 6) === 0) { dl_fail("Folder tidak valid.", 400); }
if (!drawing_ensure_folder_column($conn)) { dl_fail("Kolom folder belum tersedia.", 500); }

@set_time_limit(180);

$parts = explode("/", $folder);
$rootName = dl_seg(end($parts));
$like = str_replace(["|", "%", "_"], ["||", "|%", "|_"], $folder) . "/%";

$st = $conn->prepare("SELECT drawing_number, revision_number, uploaded_at, pdf_path, dwg_path, folder_name FROM drawings
                      WHERE project_id = ? AND is_active = 1 AND (folder_name = ? OR folder_name LIKE ? ESCAPE '|')
                      ORDER BY folder_name, drawing_number");
$st->bind_param("iss", $pid, $folder, $like);
$st->execute();
$res = $st->get_result();

$uploadRoot = realpath(__DIR__ . "/../uploads/drawing");
$tmp = tempnam(sys_get_temp_dir(), "dwgzip");
$zip = new ZipArchive();
if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) { dl_fail("Gagal membuat file ZIP.", 500); }

$used = [];
$added = 0;
while ($r = $res->fetch_assoc()) {
    $inner = ltrim(substr((string) $r["folder_name"], strlen($folder)), "/");
    $dir = $rootName;
    if ($inner !== "") { $dir .= "/" . implode("/", array_map("dl_seg", explode("/", $inner))); }

    foreach ([["pdf", $r["pdf_path"], $canPdf], ["dwg", $r["dwg_path"], $canDwg]] as $f) {
        if (!$f[1] || !$f[2]) { continue; }
        $real = realpath(__DIR__ . "/../" . $f[1]);
        if (!$real || !$uploadRoot || !is_file($real) || strpos($real, $uploadRoot) !== 0) { continue; }
        $ext = strtolower(pathinfo($real, PATHINFO_EXTENSION));
        // nama file bertanda control copy (semua jenis, termasuk DWG): "CONTROL COPY REV n - <nomor>.<ext>"
        require_once __DIR__ . "/../config/control_copy.php";
        $base  = control_copy_filename($r, dl_seg($r["drawing_number"]), "");
        $entry = $dir . "/" . $base . "." . $ext;
        $n = 2;
        while (isset($used[mb_strtolower($entry)])) {
            $entry = $dir . "/" . $base . " (" . $n++ . ")." . $ext;
        }
        $used[mb_strtolower($entry)] = true;
        // PDF / gambar / DXF diberi stempel CONTROL COPY (REV & DATE dari baris revisi ini); DWG apa adanya
        $stampedData = control_copy_apply($real, $ext, $r);
        if ($stampedData !== null) {
            $zip->addFromString($entry, $stampedData);
        } else {
            $zip->addFile($real, $entry);
        }
        $added++;
    }
}
$st->close();

if ($added === 0) {
    $zip->close();
    @unlink($tmp);
    dl_fail("Folder ini belum berisi file yang bisa diunduh.", 404);
}

// subfolder kosong ikut dibuat
if (drawing_ensure_folder_table($conn)) {
    $fs = $conn->prepare("SELECT path FROM drawing_folders WHERE project_id = ? AND (path = ? OR path LIKE ? ESCAPE '|')");
    $fs->bind_param("iss", $pid, $folder, $like);
    $fs->execute();
    $fr = $fs->get_result();
    while ($x = $fr->fetch_assoc()) {
        $inner = ltrim(substr((string) $x["path"], strlen($folder)), "/");
        $dir = $rootName . ($inner !== "" ? "/" . implode("/", array_map("dl_seg", explode("/", $inner))) : "");
        $zip->addEmptyDir($dir);
    }
    $fs->close();
}
$zip->close();

$fileName = $rootName . ".zip";
$ascii = preg_replace('/[^\x20-\x7E]/', "_", $fileName);
header("Content-Type: application/zip");
header('Content-Disposition: attachment; filename="' . addslashes($ascii) . '"; filename*=UTF-8\'\'' . rawurlencode($fileName));
header("Content-Length: " . filesize($tmp));
header("Cache-Control: private, max-age=0, must-revalidate");
readfile($tmp);
@unlink($tmp);
exit;