<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";

require_once __DIR__ . "/../config/doc_access.php";

$user = require_login();
doc_require_access($user, "nesting");

$id = (int) ($_GET["id"] ?? 0);

if ($id <= 0) {
    http_response_code(400);
    exit("ID file tidak valid.");
}

$st = $conn->prepare("SELECT file_path, file_name, is_active FROM nesting_files WHERE id = ? LIMIT 1");
$st->bind_param("i", $id);
$st->execute();
$row = $st->get_result()->fetch_assoc();
$st->close();

if (!$row) {
    http_response_code(404);
    exit("File nesting tidak ditemukan.");
}

if ((int) $row["is_active"] === 0 && $user["role"] !== "ppic") {
    http_response_code(403);
    exit("Versi lama nesting hanya dapat dibuka PPIC.");
}

$path = realpath(__DIR__ . "/../" . $row["file_path"]);
$root = realpath(__DIR__ . "/../uploads/nesting");

if (!$path || !$root || strpos($path, $root) !== 0 || !is_file($path)) {
    http_response_code(404);
    exit("File tidak ditemukan di server.");
}

$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$mimes = [
    "pdf" => "application/pdf",
    "xlsx" => "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
    "xls" => "application/vnd.ms-excel",
    "zip" => "application/zip",
];
$mime = $mimes[$ext] ?? "application/octet-stream";
$disposition = $ext === "pdf" ? "inline" : "attachment";

header("X-Content-Type-Options: nosniff");
header("Content-Type: " . $mime);
header("Content-Disposition: " . $disposition . '; filename="' . addslashes(basename($row["file_name"])) . '"');
header("Content-Length: " . filesize($path));
header("Cache-Control: private, max-age=0, must-revalidate");

readfile($path);