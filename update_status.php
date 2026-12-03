<?php
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/../config/notification_helper.php";

header("Content-Type: application/json; charset=UTF-8");
$user = require_role(["drafter"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Method tidak diperbolehkan."]);
    exit;
}

$id     = trim($_POST["id"] ?? "");
$status = strtoupper(trim($_POST["status"] ?? ""));

if ($id === "" || !ctype_digit($id)) {
    echo json_encode(["success" => false, "message" => "ID berkas tidak valid."]);
    exit;
}
if (!in_array($status, ["DIPROSES", "SELESAI"], true)) {
    echo json_encode(["success" => false, "message" => "Status tidak valid."]);
    exit;
}
$id  = (int) $id;
$uid = (int) $user["id"];

$st = $conn->prepare(
    "SELECT e.id, e.title, e.project_id, p.project_name
     FROM engineer_files e LEFT JOIN projects p ON p.id = e.project_id
     WHERE e.id = ? LIMIT 1"
);
$st->bind_param("i", $id);
$st->execute();
$row = $st->get_result()->fetch_assoc();
$st->close();

if (!$row) {
    http_response_code(404);
    echo json_encode(["success" => false, "message" => "Berkas tidak ditemukan."]);
    exit;
}

$up = $conn->prepare(
    "UPDATE engineer_files
     SET status = ?,
         taken_by = COALESCE(taken_by, ?),
         taken_at = COALESCE(taken_at, NOW()),
         done_at  = CASE WHEN ? = 'SELESAI' THEN NOW() ELSE NULL END
     WHERE id = ?"
);
$up->bind_param("sisi", $status, $uid, $status, $id);

if (!$up->execute()) {
    $up->close();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Status gagal diperbarui."]);
    exit;
}
$up->close();

$label = $status === "DIPROSES" ? "sedang dikerjakan Drafter" : "selesai dikerjakan Drafter";
try {
    create_notification(
        $conn,
        "engineer",
        $status === "DIPROSES" ? "Berkas Diproses" : "Berkas Selesai",
        "Berkas \"" . $row["title"] . "\" project \"" . ($row["project_name"] ?? ("#" . $row["project_id"])) . "\" " . $label . ".",
        ["engineer", "ppic"],
        (int) $row["project_id"],
        "drafter"
    );
} catch (Throwable $e) { }

echo json_encode(["success" => true, "message" => "Status berhasil diperbarui.", "data" => ["id" => $id, "status" => $status]]);
$conn->close();