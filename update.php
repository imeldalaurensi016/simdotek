<?php
/**
 * Produksi: Upload Update untuk report dari PPIC.
 * POST (multipart): id (report), file (hasil edit), note (opsional, catatan perubahan)
 * Versi yang berlaku sekarang dipindah ke riwayat (warehouse_report_versions), file baru menjadi
 * versi berlaku dengan Rev naik, lalu PPIC diberi notifikasi.
 */
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/../config/upload_helper.php";
require_once __DIR__ . "/../config/notification_helper.php";
require_once __DIR__ . "/../config/report_helper.php";

header("Content-Type: application/json; charset=UTF-8");
$user = require_role(["produksi"]);
if ($_SERVER["REQUEST_METHOD"] !== "POST") json_error("Method tidak diperbolehkan.", 405);

wr_ensure($conn);

$id   = (int) ($_POST["id"] ?? 0);
$note = mb_substr(trim((string) ($_POST["note"] ?? "")), 0, 255);
if ($id <= 0) json_error("Report tidak valid.", 400);

$st = $conn->prepare("SELECT r.*, p.project_name, p.po_number
                      FROM warehouse_reports r LEFT JOIN projects p ON p.id = r.project_id
                      WHERE r.id = ? LIMIT 1");
$st->bind_param("i", $id);
$st->execute();
$cur = $st->get_result()->fetch_assoc();
$st->close();
if (!$cur) json_error("Report tidak ditemukan.", 404);
if (!empty($cur["done_at"])) json_error("Report ini sudah ditandai selesai. Tekan Batalkan Selesai dulu untuk mengupload update.", 409);

$up = handle_file_upload($_FILES["file"] ?? [], "warehouse_report", wr_allowed_ext());
if (!$up["success"]) json_error($up["message"], 400);

$uid    = (int) $user["id"];
$newRev = (int) $cur["rev_no"] + 1;

$conn->begin_transaction();
try {
    // versi yang berlaku sekarang -> riwayat
    $prevBy   = $cur["updated_by"] !== null ? (int) $cur["updated_by"] : ($cur["uploaded_by"] !== null ? (int) $cur["uploaded_by"] : null);
    $prevRole = $cur["updated_by_role"] ?: "ppic";
    $prevAt   = $cur["updated_at"] ?: $cur["uploaded_at"];
    $prevNote = (int) $cur["rev_no"] > 0 ? $cur["update_note"] : $cur["note"];
    $rev      = (int) $cur["rev_no"];
    $h = $conn->prepare("INSERT INTO warehouse_report_versions (report_id, rev_no, file_name, file_path, note, uploaded_by, uploaded_role, uploaded_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $h->bind_param("iisssiss", $id, $rev, $cur["file_name"], $cur["file_path"], $prevNote, $prevBy, $prevRole, $prevAt);
    if (!$h->execute()) throw new Exception($h->error);
    $h->close();

    // file baru menjadi versi berlaku
    $role = "produksi";
    $noteVal = $note !== "" ? $note : null;
    $u = $conn->prepare("UPDATE warehouse_reports
                         SET file_name = ?, file_path = ?, rev_no = ?, updated_by = ?, updated_by_role = ?, updated_at = NOW(), update_note = ?
                         WHERE id = ?");
    $u->bind_param("ssiissi", $up["original_name"], $up["path"], $newRev, $uid, $role, $noteVal, $id);
    if (!$u->execute()) throw new Exception($u->error);
    $u->close();
    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    @unlink(__DIR__ . "/../" . $up["path"]);
    json_error("Gagal menyimpan update report: " . $e->getMessage(), 500);
}

$proj = $cur["project_name"] ?: ("Project #" . $cur["project_id"]);
try {
    create_notification($conn, "report_update", "Report Diperbarui Produksi",
        "Produksi memperbarui report \"" . $cur["file_name"] . "\" menjadi Report " . $newRev . " untuk project \"" . $proj . "\" (" . $cur["po_number"] . ")."
        . ($note !== "" ? " Catatan: " . mb_substr($note, 0, 120) : ""),
        ["ppic", "warehouse"], (int) $cur["project_id"], "produksi");
} catch (Throwable $e) { /* notifikasi gagal tidak membatalkan update */ }

echo json_encode(["success" => true, "message" => "Update terkirim ke PPIC sebagai Report " . $newRev . ".",   // kiriman asli PPIC tanpa nomor; update Produksi = Report 1, 2, ...
    "data" => ["id" => $id, "rev_no" => $newRev, "file_name" => $up["original_name"]]], JSON_UNESCAPED_UNICODE);
