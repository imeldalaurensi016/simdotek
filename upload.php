<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/../config/upload_helper.php";
require_once __DIR__ . "/../config/notification_helper.php";

header("Content-Type: application/json; charset=UTF-8");
$user=require_role(["ppic"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {

    http_response_code(405);

    echo json_encode([
        "success" => false,
        "message" => "Method tidak diperbolehkan."
    ]);

    exit;
}

$project_id = trim($_POST["project_id"] ?? "");
$uploaded_by = trim($_POST["uploaded_by"] ?? "");

if ($project_id === "") {

    echo json_encode([
        "success" => false,
        "message" => "project_id wajib diisi."
    ]);

    exit;
}

$upload = handle_file_upload(
    $_FILES["file"] ?? [],
    "kok",
    ["xlsx", "xls", "pdf"]
);

if (!$upload["success"]) {

    echo json_encode([
        "success" => false,
        "message" => $upload["message"]
    ]);

    exit;
}

$conn->begin_transaction();

try {

    $deactivate = $conn->prepare(
        "UPDATE kok_files SET is_active = 0 WHERE project_id = ? AND is_active = 1"
    );
    $deactivate->bind_param("i", $project_id);
    $deactivate->execute();
    $deactivate->close();

    $file_name = $upload["original_name"];
    $file_path = $upload["path"];
    $uploaded_by_val = (int)$user["id"];

    $stmt = $conn->prepare("
        INSERT INTO kok_files (project_id, file_name, file_path, is_active, uploaded_by)
        VALUES (?, ?, ?, 1, ?)
    ");

    $stmt->bind_param("issi", $project_id, $file_name, $file_path, $uploaded_by_val);
    $stmt->execute();

    $newId = $stmt->insert_id;
    $stmt->close();

    $conn->commit();

    $projLookup = $conn->prepare("SELECT project_name FROM projects WHERE id = ? LIMIT 1");
    $projLookup->bind_param("i", $project_id);
    $projLookup->execute();
    $projRow = $projLookup->get_result()->fetch_assoc();
    $projLookup->close();
    $projectName = $projRow["project_name"] ?? ("Project #" . $project_id);

    create_notification(
        $conn,
        "kok",
        "KOK Baru",
        "File KOK project \"" . $projectName . "\" telah diupload.",
        ["drafter", "produksi", "nesting", "electrical"],
        (int) $project_id,
        "ppic"
    );

    echo json_encode([
        "success" => true,
        "message" => "File KOK berhasil diupload.",
        "data" => [
            "id" => $newId,
            "project_id" => (int) $project_id,
            "file_name" => $file_name,
            "file_path" => $file_path,
            "is_active" => 1
        ]
    ]);

} catch (Exception $e) {

    $conn->rollback();

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Gagal menyimpan data KOK."
    ]);
}

$conn->close();