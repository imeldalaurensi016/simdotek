<?php

/**
 * API Konsep (file Excel dari PPIC -> Warehouse & QC).
 * Satu file untuk semua aksi, dipilih lewat parameter "action":
 *
 *   GET  konsep/API.php?action=list&project_id=1   -> daftar file (PPIC, Warehouse, QC)
 *   GET  konsep/API.php?action=file&id=5           -> download file (PPIC, Warehouse, QC)
 *   POST konsep/API.php?action=upload              -> upload file (PPIC)  [project_id, file, note]
 *   POST konsep/API.php?action=delete              -> hapus file (PPIC)   [id]
 *
 * Setiap upload = 1 file terkirim (tidak saling menimpa).
 * Role selain PPIC, Warehouse, dan QC ditolak di semua aksi.
 */

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/../config/upload_helper.php";
require_once __DIR__ . "/../config/notification_helper.php";

$action = strtolower(trim((string) ($_GET["action"] ?? $_POST["action"] ?? "")));

/* ---------------------------------------------------------
   DOWNLOAD FILE (bukan JSON, jadi ditangani lebih dulu)
--------------------------------------------------------- */
if ($action === "file") {
    $user = require_login();

    if (!in_array($user["role"], ["ppic", "warehouse", "qc"], true)) {
        http_response_code(403);
        exit("Anda tidak memiliki hak akses ke file ini.");
    }

    $id = (int) ($_GET["id"] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        exit("ID file tidak valid.");
    }

    $st = $conn->prepare("SELECT file_path, file_name FROM konsep_files WHERE id = ? LIMIT 1");
    $st->bind_param("i", $id);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$row) {
        http_response_code(404);
        exit("File Konsep tidak ditemukan.");
    }

    $path = realpath(__DIR__ . "/../" . $row["file_path"]);
    $root = realpath(__DIR__ . "/../uploads/konsep");

    if (!$path || !$root || strpos($path, $root) !== 0 || !is_file($path)) {
        http_response_code(404);
        exit("File tidak ditemukan di server.");
    }

    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $mimes = [
        "xlsx" => "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
        "xls"  => "application/vnd.ms-excel",
    ];

    header("X-Content-Type-Options: nosniff");
    header("Content-Type: " . ($mimes[$ext] ?? "application/octet-stream"));
    header("Content-Disposition: attachment; filename=\"" . addslashes(basename($row["file_name"])) . "\"");
    header("Content-Length: " . filesize($path));
    header("Cache-Control: private, max-age=0, must-revalidate");

    readfile($path);
    exit;
}

/* ---------------------------------------------------------
   AKSI JSON
--------------------------------------------------------- */
header("Content-Type: application/json; charset=UTF-8");

/* ----- LIST ----- */
if ($action === "list") {
    require_role(["ppic", "warehouse", "qc"]);

    $project_id = (int) ($_GET["project_id"] ?? 0);
    if ($project_id <= 0) json_error("project_id wajib diisi.", 400);

    $st = $conn->prepare(
        "SELECT k.id, k.project_id, k.file_name, k.note, k.uploaded_by,
                u.name AS uploaded_by_name, k.uploaded_at
         FROM konsep_files k
         LEFT JOIN users u ON u.id = k.uploaded_by
         WHERE k.project_id = ?
         ORDER BY k.uploaded_at DESC, k.id DESC"
    );
    if (!$st) json_error("Query Konsep gagal: " . $conn->error, 500);

    $st->bind_param("i", $project_id);
    $st->execute();
    $res = $st->get_result();

    $rows = [];
    while ($row = $res->fetch_assoc()) {
        $row["id"] = (int) $row["id"];
        $row["file_url"] = "konsep/API.php?action=file&id=" . $row["id"];   // path asli server tidak dikirim ke browser
        $rows[] = $row;
    }
    $st->close();

    echo json_encode(["success" => true, "data" => $rows], JSON_UNESCAPED_UNICODE);
    $conn->close();
    exit;
}

/* ----- UPLOAD ----- */
if ($action === "upload") {
    $user = require_role(["ppic"]);

    if ($_SERVER["REQUEST_METHOD"] !== "POST") json_error("Method tidak diperbolehkan.", 405);

    $project_id = (int) ($_POST["project_id"] ?? 0);
    $note = mb_substr(trim((string) ($_POST["note"] ?? "")), 0, 255);

    if ($project_id <= 0) json_error("project_id wajib diisi.", 400);

    // Pastikan project ada (sekaligus ambil nama untuk notifikasi).
    $p = $conn->prepare("SELECT project_name, po_number FROM projects WHERE id = ? LIMIT 1");
    $p->bind_param("i", $project_id);
    $p->execute();
    $proj = $p->get_result()->fetch_assoc();
    $p->close();

    if (!$proj) json_error("Project tidak ditemukan.", 404);

    // Konsep hanya file Excel.
    $upload = handle_file_upload($_FILES["file"] ?? [], "konsep", ["xlsx", "xls"]);
    if (!$upload["success"]) json_error($upload["message"], 400);

    $file_name = $upload["original_name"];
    $file_path = $upload["path"];
    $uploaded_by = (int) $user["id"];

    $stmt = $conn->prepare(
        "INSERT INTO konsep_files (project_id, file_name, file_path, note, uploaded_by)
         VALUES (?, ?, ?, ?, ?)"
    );

    if (!$stmt || !$stmt->bind_param("isssi", $project_id, $file_name, $file_path, $note, $uploaded_by) || !$stmt->execute()) {
        @unlink(__DIR__ . "/../" . $file_path);
        json_error("Gagal menyimpan data Konsep. Pastikan tabel konsep_files sudah dibuat (sql/konsep.sql).", 500);
    }

    $newId = $stmt->insert_id;
    $stmt->close();

    $projectName = $proj["project_name"] ?: ("Project #" . $project_id);

    // Hanya Warehouse dan QC yang diberi tahu.
    create_notification(
        $conn,
        "konsep",
        "Konsep Baru",
        "PPIC mengirim file Konsep untuk project \"" . $projectName . "\" (" . $file_name . ").",
        ["warehouse", "qc"],
        $project_id,
        "ppic"
    );

    echo json_encode([
        "success" => true,
        "message" => "Konsep berhasil dikirim ke Warehouse dan QC.",
        "data" => [
            "id" => $newId,
            "project_id" => $project_id,
            "file_name" => $file_name,
            "note" => $note
        ]
    ], JSON_UNESCAPED_UNICODE);

    $conn->close();
    exit;
}

/* ----- DELETE ----- */
if ($action === "delete") {
    require_role(["ppic"]);

    if ($_SERVER["REQUEST_METHOD"] !== "POST") json_error("Method tidak diperbolehkan.", 405);

    $id = trim((string) ($_POST["id"] ?? ""));
    if ($id === "" || !ctype_digit($id)) json_error("ID Konsep tidak valid.", 400);
    $id = (int) $id;

    $st = $conn->prepare("SELECT id, file_path FROM konsep_files WHERE id = ? LIMIT 1");
    $st->bind_param("i", $id);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$row) json_error("File Konsep tidak ditemukan.", 404);

    $del = $conn->prepare("DELETE FROM konsep_files WHERE id = ?");
    $del->bind_param("i", $id);

    if (!$del->execute()) {
        $del->close();
        json_error("Gagal menghapus data dari database.", 500);
    }
    $del->close();

    if (!empty($row["file_path"])) {
        @unlink(__DIR__ . "/../" . $row["file_path"]);
    }

    echo json_encode(["success" => true, "message" => "File Konsep berhasil dihapus."]);
    $conn->close();
    exit;
}

json_error("Action tidak dikenal. Gunakan: list, file, upload, atau delete.", 400);