<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";

header("Content-Type: application/json; charset=UTF-8");
require_role(["ppic"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Method tidak diperbolehkan."]);
    exit;
}

$id = trim($_POST["id"] ?? "");
if ($id === "" || !ctype_digit($id)) {
    echo json_encode(["success" => false, "message" => "ID report tidak valid."]);
    exit;
}
$id = (int) $id;

require_once __DIR__ . "/../config/report_helper.php";
wr_ensure($conn);

// file versi lama (update Produksi) ikut dihapus bersama report-nya
$oldFiles = [];
$vs = $conn->prepare("SELECT file_path FROM warehouse_report_versions WHERE report_id = ?");
$vs->bind_param("i", $id);
$vs->execute();
$vr = $vs->get_result();
while ($v = $vr->fetch_assoc()) $oldFiles[] = $v["file_path"];
$vs->close();

$st = $conn->prepare("SELECT id, file_path FROM warehouse_reports WHERE id = ? LIMIT 1");
$st->bind_param("i", $id);
$st->execute();
$row = $st->get_result()->fetch_assoc();
$st->close();

if (!$row) {
    echo json_encode(["success" => false, "message" => "Report tidak ditemukan."]);
    exit;
}

$del = $conn->prepare("DELETE FROM warehouse_reports WHERE id = ?");
$del->bind_param("i", $id);

if (!$del->execute()) {
    $del->close();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Gagal menghapus data dari database."]);
    exit;
}
$del->close();

if (!empty($row["file_path"])) {
    @unlink(__DIR__ . "/../" . $row["file_path"]);
}
$dv = $conn->prepare("DELETE FROM warehouse_report_versions WHERE report_id = ?");
$dv->bind_param("i", $id);
$dv->execute();
$dv->close();
foreach ($oldFiles as $f) { if ($f) @unlink(__DIR__ . "/../" . $f); }

echo json_encode(["success" => true, "message" => "Report berhasil dihapus."]);
$conn->close();