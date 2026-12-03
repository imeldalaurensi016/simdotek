<?php

/**
 * Riwayat upload folder per project (hanya Drafter & PPIC).
 *
 * Tabel drawings belum punya kolom "batch", jadi satu kali upload dikenali dari
 * waktunya: drawing yang diupload oleh orang yang sama dengan jeda <= 90 detik
 * dianggap satu upload (satu folder).
 *
 * Perubahan: tiap item sekarang juga membawa pdf_ext / dwg_ext (ekstensi file asli)
 * supaya Riwayat bisa menampilkan nama file seperti di Drawing Aktif
 * (mis. "GA-001.pdf" dan "GA-001.dwg").
 */

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/drawing_folder.php";

$user = require_role(["drafter", "ppic"]);

header("Content-Type: application/json; charset=UTF-8");

$project_id = trim($_GET["project_id"] ?? "");
if ($project_id === "" || !ctype_digit($project_id)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Project tidak valid."]);
    exit;
}
$project_id = (int) $project_id;

const BATCH_GAP_SECONDS = 90;

$hasFolderCol = drawing_ensure_folder_column($conn);

$stmt = $conn->prepare(
    "SELECT d.id, d.drawing_number, d.revision_number, d.pdf_path, d.dwg_path,
            d.is_active, d.uploaded_by, d.uploaded_at, u.name AS uploaded_by_name"
     . ($hasFolderCol ? ", d.folder_name" : "")
     . "
     FROM drawings d
     LEFT JOIN users u ON u.id = d.uploaded_by
     WHERE d.project_id = ?
     ORDER BY d.uploaded_at ASC, d.id ASC"
);

if (!$stmt) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Gagal menyiapkan query: " . $conn->error]);
    exit;
}

$stmt->bind_param("i", $project_id);
$stmt->execute();
$result = $stmt->get_result();

$batches = [];
$current = null;
$lastTime = 0;

while ($row = $result->fetch_assoc()) {

    $t = strtotime($row["uploaded_at"]);

    $newBatch = $current === null
        || ($t - $lastTime) > BATCH_GAP_SECONDS
        || (string) $row["uploaded_by"] !== (string) $current["_uploader"];

    if ($newBatch) {
        if ($current !== null) { $batches[] = $current; }
        $current = [
            "id" => (int) $row["id"],   // id folder (batch) = id drawing pertama di upload ini
            "_uploader" => $row["uploaded_by"],
            "started_at" => $row["uploaded_at"],
            "ended_at" => $row["uploaded_at"],
            "uploaded_by_name" => $row["uploaded_by_name"],
            "total" => 0,
            "baru" => 0,
            "revisi" => 0,
            "items" => []
        ];
    }

    $isRevision = ((int) $row["revision_number"] > 0);

    $current["ended_at"] = $row["uploaded_at"];
    $current["total"]++;
    if ($isRevision) { $current["revisi"]++; } else { $current["baru"]++; }

    $current["items"][] = [
        "id" => (int) $row["id"],
        "drawing_number" => $row["drawing_number"],
        "revision_number" => (int) $row["revision_number"],
        "is_active" => (int) $row["is_active"] === 1,
        "folder_name" => $row["folder_name"] ?? null,
        "pdf_url" => $row["pdf_path"] ? ("drawing/file.php?id=" . $row["id"] . "&type=pdf") : null,
        "dwg_url" => $row["dwg_path"] ? ("drawing/file.php?id=" . $row["id"] . "&type=dwg") : null,
        "pdf_path" => $row["pdf_path"],
        "dwg_path" => $row["dwg_path"],
        "pdf_ext" => $row["pdf_path"] ? strtolower(pathinfo($row["pdf_path"], PATHINFO_EXTENSION)) : null,
        "dwg_ext" => $row["dwg_path"] ? strtolower(pathinfo($row["dwg_path"], PATHINFO_EXTENSION)) : null,
        "is_image" => $row["pdf_path"] ? (bool) preg_match('/\.(jpe?g|png)$/i', $row["pdf_path"]) : false
    ];

    $lastTime = $t;
}

if ($current !== null) { $batches[] = $current; }

$stmt->close();

foreach ($batches as &$b) { unset($b["_uploader"]); }
unset($b);

echo json_encode(["success" => true, "data" => array_reverse($batches)], JSON_UNESCAPED_UNICODE);