<?php
/**
 * Menyajikan file drawing penawaran (PDF inline / Excel unduh).
 * Customer tidak boleh mengakses: drawing penawaran bersifat internal sampai penawaran dirilis.
 */
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";

$user = require_role(["engineer", "drafter", "ppic"]);

$id   = (int) ($_GET["id"] ?? 0);
$type = strtolower(trim($_GET["type"] ?? ""));

if ($id <= 0) { http_response_code(400); exit("ID tidak valid."); }
if (!in_array($type, ["pdf", "dwg"], true)) { http_response_code(400); exit("Tipe file tidak valid."); }

$st = $conn->prepare("SELECT pdf_path, pdf_name, dwg_path, dwg_name FROM work_order_files WHERE id = ? LIMIT 1");
$st->bind_param("i", $id);
$st->execute();
$row = $st->get_result()->fetch_assoc();
$st->close();

if (!$row) { http_response_code(404); exit("Berkas tidak ditemukan."); }

$relative = $type === "pdf" ? $row["pdf_path"] : $row["dwg_path"];
$name     = $type === "pdf" ? $row["pdf_name"] : $row["dwg_name"];
if (!$relative) { http_response_code(404); exit("File " . strtoupper($type) . " tidak tersedia."); }

$path = realpath(__DIR__ . "/../" . $relative);
$root = realpath(__DIR__ . "/../uploads/workorder");
if (!$path || !$root || !is_file($path) || strpos($path, $root) !== 0) {
    http_response_code(404);
    exit("File tidak ditemukan di server.");
}

$ext   = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$mimes = ["pdf" => "application/pdf", "xls" => "application/vnd.ms-excel", "xlsx" => "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet", "dwg" => "application/acad", "dxf" => "application/dxf"];
$mime  = $mimes[$ext] ?? "application/octet-stream";
$inline = ($ext === "pdf" && ($_GET["download"] ?? "") !== "1");

header("X-Content-Type-Options: nosniff");
header("Content-Type: " . $mime);
header("Content-Disposition: " . ($inline ? "inline" : "attachment") . '; filename="' . addslashes(basename($name ?: $path)) . '"');
header("Content-Length: " . filesize($path));
header("Cache-Control: private, max-age=0, must-revalidate");
readfile($path);
exit;