<?php
/**
 * Menyajikan PDF revisi work order (hasil generate saat Customer Submit / Resubmit).
 *   ?id=<id revisi>            -> tampil di browser (inline)
 *   ?id=<id revisi>&download=1 -> unduh
 * Akses: Engineer, Drafter, PPIC, Admin-sebagai-Customer (semua);
 *        Customer tanpa login hanya dengan kode lacak work order tsb (?code=...).
 */
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/../config/wo_track_helper.php";

$user    = current_user();
$isStaff = ($user && in_array($user["role"], ["engineer", "drafter", "ppic"], true)) || wo_track_is_admin($user);
$code    = wo_track_normalize((string) ($_GET["code"] ?? ""));
if (!$isStaff && $code === "") { http_response_code(404); exit("Dokumen tidak ditemukan."); }

$id = (int) ($_GET["id"] ?? 0);
if ($id <= 0) { http_response_code(400); exit("ID tidak valid."); }

$st = $conn->prepare("SELECT r.pdf_path, r.pdf_name, r.rev_no, w.track_code, w.wo_number
                      FROM work_order_revisions r
                      JOIN work_orders w ON w.id = r.work_order_id
                      WHERE r.id = ? LIMIT 1");
$st->bind_param("i", $id);
$st->execute();
$row = $st->get_result()->fetch_assoc();
$st->close();

if (!$row || (!$isStaff && !hash_equals((string) $row["track_code"], $code))) {
    http_response_code(404); exit("Dokumen tidak ditemukan.");
}
if (!$row["pdf_path"]) { http_response_code(404); exit("PDF belum tersedia untuk revisi ini."); }

$path = realpath(__DIR__ . "/../" . $row["pdf_path"]);
$root = realpath(__DIR__ . "/../uploads/workorder/rev");
if (!$path || !$root || !is_file($path) || strpos($path, $root) !== 0) {
    http_response_code(404); exit("File PDF tidak ditemukan di server.");
}

$inline = ($_GET["download"] ?? "") !== "1";
$name   = $row["pdf_name"] ?: ("Work-Order-Rev" . (int) $row["rev_no"] . ".pdf");

header("X-Content-Type-Options: nosniff");
header("Content-Type: application/pdf");
header("Content-Disposition: " . ($inline ? "inline" : "attachment") . '; filename="' . addslashes(basename($name)) . '"');
header("Content-Length: " . filesize($path));
header("Cache-Control: private, max-age=0, must-revalidate");
readfile($path);
exit;