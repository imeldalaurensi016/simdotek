<?php
/**
 * Produksi: tandai update report sudah selesai, atau batalkan.
 * POST: id (report), action = done | undo
 *   done -> report berstatus Selesai, PPIC diberi notifikasi, Upload Update terkunci
 *   undo -> status selesai dibatalkan (Produksi bisa upload update lagi), PPIC ikut dikabari
 */
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/../config/notification_helper.php";
require_once __DIR__ . "/../config/report_helper.php";

header("Content-Type: application/json; charset=UTF-8");
$user = require_role(["produksi"]);
if ($_SERVER["REQUEST_METHOD"] !== "POST") json_error("Method tidak diperbolehkan.", 405);

wr_ensure($conn);

$id     = (int) ($_POST["id"] ?? 0);
$action = (string) ($_POST["action"] ?? "");
if ($id <= 0 || !in_array($action, ["done", "undo"], true)) json_error("Data tidak valid.", 400);

$st = $conn->prepare("SELECT r.id, r.project_id, r.file_name, r.rev_no, r.done_at, p.project_name, p.po_number
                      FROM warehouse_reports r LEFT JOIN projects p ON p.id = r.project_id
                      WHERE r.id = ? LIMIT 1");
$st->bind_param("i", $id);
$st->execute();
$cur = $st->get_result()->fetch_assoc();
$st->close();
if (!$cur) json_error("Report tidak ditemukan.", 404);

$uid  = (int) $user["id"];
$proj = ($cur["project_name"] ?: ("Project #" . $cur["project_id"])) . "\" (" . $cur["po_number"] . ")";

if ($action === "done") {
    if ($cur["done_at"]) json_error("Report ini sudah ditandai selesai.", 409);
    $u = $conn->prepare("UPDATE warehouse_reports SET done_at = NOW(), done_by = ? WHERE id = ? AND done_at IS NULL");
    $u->bind_param("ii", $uid, $id);
    $title = "Report Selesai Diupdate Produksi";
    $msg   = "Produksi menandai report \"" . $cur["file_name"] . "\"" . ((int) $cur["rev_no"] > 0 ? " (Report " . (int) $cur["rev_no"] . ")" : "")
           . " sudah selesai diupdate untuk project \"" . $proj . "\".";
    $ok    = "Report ditandai selesai. PPIC dan Warehouse sudah dikabari.";
} else {
    if (!$cur["done_at"]) json_error("Report ini belum ditandai selesai.", 409);
    $u = $conn->prepare("UPDATE warehouse_reports SET done_at = NULL, done_by = NULL WHERE id = ?");
    $u->bind_param("i", $id);
    $title = "Status Selesai Report Dibatalkan";
    $msg   = "Produksi membatalkan status selesai report \"" . $cur["file_name"] . "\" untuk project \"" . $proj . "\". Report akan diupdate lagi.";
    $ok    = "Status selesai dibatalkan. Report bisa diupdate lagi.";
}
$u->execute();
$changed = $u->affected_rows > 0;
$u->close();
if (!$changed) json_error("Status report gagal diubah (mungkin sudah berubah). Muat ulang halaman.", 409);

try { create_notification($conn, "report_update", $title, $msg, ["ppic", "warehouse"], (int) $cur["project_id"], "produksi"); }
catch (Throwable $e) { /* notifikasi gagal tidak membatalkan perubahan */ }

echo json_encode(["success" => true, "message" => $ok], JSON_UNESCAPED_UNICODE);
