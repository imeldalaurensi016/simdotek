<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";

header("Content-Type: application/json; charset=UTF-8");
$user = require_role(["ppic"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Method tidak diperbolehkan."]);
    exit;
}

$id = trim($_POST["id"] ?? "");

if ($id === "" || !ctype_digit($id)) {
    echo json_encode(["success" => false, "message" => "ID file tidak valid."]);
    exit;
}

$id = (int)$id;

$stmt = $conn->prepare("SELECT id, file_path, is_active FROM nesting_files WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$file = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$file) {
    echo json_encode(["success" => false, "message" => "File tidak ditemukan."]);
    exit;
}

if ((int)$file["is_active"] === 1) {
    echo json_encode([
        "success" => false,
        "message" => "File yang sedang AKTIF tidak bisa dihapus. Ganti dulu dengan file baru."
    ]);
    exit;
}

$del = $conn->prepare("DELETE FROM nesting_files WHERE id = ?");
$del->bind_param("i", $id);

if (!$del->execute()) {
    $del->close();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Gagal menghapus data dari database."]);
    exit;
}

$del->close();

if ($file["file_path"]) {
    @unlink(__DIR__ . "/../" . $file["file_path"]);
}

echo json_encode(["success" => true, "message" => "File nesting berhasil dihapus."]);

$conn->close();