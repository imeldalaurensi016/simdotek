<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/../config/upload_helper.php";
require_once __DIR__ . "/../config/notification_helper.php";

header("Content-Type: application/json; charset=UTF-8");
$user = require_role(["ppic"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Method tidak diperbolehkan."]);
    exit;
}

$project_id = (int) ($_POST["project_id"] ?? 0);
$note = mb_substr(trim((string) ($_POST["note"] ?? "")), 0, 255);

if ($project_id <= 0) {
    echo json_encode(["success" => false, "message" => "project_id wajib diisi."]);
    exit;
}

// Pastikan project ada (sekaligus ambil nama untuk notifikasi).
$p = $conn->prepare("SELECT project_name, po_number FROM projects WHERE id = ? LIMIT 1");
$p->bind_param("i", $project_id);
$p->execute();
$proj = $p->get_result()->fetch_assoc();
$p->close();

if (!$proj) {
    echo json_encode(["success" => false, "message" => "Project tidak ditemukan."]);
    exit;
}

$upload = handle_file_upload(
    $_FILES["file"] ?? [],
    "warehouse_report",
    ["xlsx", "xls", "pdf", "doc", "docx", "csv"]
);

if (!$upload["success"]) {
    echo json_encode(["success" => false, "message" => $upload["message"]]);
    exit;
}

$file_name = $upload["original_name"];
$file_path = $upload["path"];
$uploaded_by = (int) $user["id"];

$stmt = $conn->prepare(
    "INSERT INTO warehouse_reports (project_id, file_name, file_path, note, uploaded_by)
     VALUES (?, ?, ?, ?, ?)"
);

if (!$stmt || !$stmt->bind_param("isssi", $project_id, $file_name, $file_path, $note, $uploaded_by) || !$stmt->execute()) {
    @unlink(__DIR__ . "/../" . $file_path);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Gagal menyimpan data report."]);
    exit;
}

$newId = $stmt->insert_id;
$stmt->close();

$projectName = $proj["project_name"] ?: ("Project #" . $project_id);

create_notification(
    $conn,
    "warehouse_report",
    "Report Baru",
    "PPIC mengirim report untuk project \"" . $projectName . "\" (" . $file_name . ").",
    ["warehouse", "produksi"],   // jenis dokumen: penerima akhir mengikuti notif_access_map (warehouse_report)
    $project_id,
    "ppic"
);

echo json_encode([
    "success" => true,
    "message" => "Report berhasil dikirim ke Warehouse dan Produksi.",
    "data" => [
        "id" => $newId,
        "project_id" => $project_id,
        "file_name" => $file_name,
        "note" => $note
    ]
], JSON_UNESCAPED_UNICODE);

$conn->close();
