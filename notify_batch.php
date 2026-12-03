<?php

/**
 * Membuat SATU notifikasi ringkasan setelah upload folder selesai.
 */

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/notification_helper.php";
require_once __DIR__ . "/../config/auth_helper.php";

header("Content-Type: application/json; charset=UTF-8");

require_role(["drafter"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Method tidak diperbolehkan."]);
    exit;
}

$project_id = (int) ($_POST["project_id"] ?? 0);
$baru       = max(0, (int) ($_POST["baru"] ?? 0));
$revisi     = max(0, (int) ($_POST["revisi"] ?? 0));
$note       = trim($_POST["note"] ?? "");

if ($project_id <= 0 || ($baru + $revisi) === 0) {
    echo json_encode(["success" => false, "message" => "Tidak ada perubahan untuk diberitahukan."]);
    exit;
}

$stmt = $conn->prepare("SELECT project_name FROM projects WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $project_id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

$projectName = $row["project_name"] ?? ("Project #" . $project_id);

$parts = [];
if ($baru > 0)   { $parts[] = $baru . " baru"; }
if ($revisi > 0) { $parts[] = $revisi . " direvisi"; }

$total = $baru + $revisi;
$message = "Drafter upload " . $total . " drawing di \"" . $projectName . "\": " . implode(", ", $parts) . ".";

if ($note !== "") {
    $message .= " Catatan: " . $note;
}

if (mb_strlen($message) > 250) {
    $message = mb_substr($message, 0, 247) . "...";
}

$title = $revisi > 0 ? "Drawing direvisi" : "Drawing baru";

create_notification(
    $conn,
    "drawing",
    $title,
    $message,
    ["ppic", "produksi", "nesting", "qc"],
    $project_id,
    "drafter"
);

echo json_encode(["success" => true]);