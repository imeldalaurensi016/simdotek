<?php
/**
 * QC -> Engineer: QC mengirim PDF hasil revisi + catatan revisi untuk satu project.
 * Dipanggil dari qc-project.html (form #revisionForm).
 *
 * POST (multipart):
 *   po_number        nomor PO project
 *   document_source  asal dokumen (default "ppic")
 *   document_type    drawing_pdf | time_schedule | kok | nesting | report | dokumen_lain
 *   target_role      engineering | ppic (hanya dipakai untuk dokumen_lain)
 *   revision_note    komentar / catatan revisi
 *   revision_file    PDF revisi (maks 10 MB)
 */
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/../config/upload_helper.php";
require_once __DIR__ . "/../config/notification_helper.php";
require_once __DIR__ . "/revision_common.php";

header("Content-Type: application/json; charset=UTF-8");
$user = require_role(["qc"]);

function qc_json(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    qc_json(["success" => false, "message" => "Method tidak diperbolehkan."], 405);
}

$types = qcrev_types();
$sources = ["ppic", "drafter", "electrical", "engineer"];

$po     = trim($_POST["po_number"] ?? "");
$source = strtolower(trim($_POST["document_source"] ?? "ppic"));
$type   = strtolower(trim($_POST["document_type"] ?? ""));
$note   = trim($_POST["revision_note"] ?? "");

if ($po === "")                    qc_json(["success" => false, "message" => "Project wajib dipilih."], 400);
if (!isset($types[$type]))         qc_json(["success" => false, "message" => "Jenis dokumen tidak valid."], 400);
if (!in_array($source, $sources, true)) { $source = "ppic"; }
if ($note === "")                  qc_json(["success" => false, "message" => "Komentar revisi wajib diisi."], 400);
$note = mb_substr($note, 0, 2000);

if (!isset($_FILES["revision_file"]) || $_FILES["revision_file"]["error"] === UPLOAD_ERR_NO_FILE) {
    qc_json(["success" => false, "message" => "PDF revisi wajib diupload."], 400);
}

/* Project dicari lewat nomor PO (yang dikirim form QC) */
$st = $conn->prepare("SELECT id, po_number, project_name FROM projects WHERE po_number = ? LIMIT 1");
$st->bind_param("s", $po);
$st->execute();
$project = $st->get_result()->fetch_assoc();
$st->close();

if (!$project) {
    qc_json(["success" => false, "message" => "Project dengan PO tersebut tidak ditemukan."], 404);
}
$project_id = (int) $project["id"];

/* Pastikan isinya benar-benar PDF (bukan cuma namanya) */
$tmp = $_FILES["revision_file"]["tmp_name"] ?? "";
if ($_FILES["revision_file"]["error"] === UPLOAD_ERR_OK && is_uploaded_file($tmp)) {
    $fh = @fopen($tmp, "rb");
    $magic = $fh ? fread($fh, 4) : "";
    if ($fh) { fclose($fh); }
    if ($magic !== "%PDF") {
        qc_json(["success" => false, "message" => "File harus berformat PDF yang valid."], 400);
    }
}

$up = handle_file_upload($_FILES["revision_file"], "qc", ["pdf"]);
if (!$up["success"]) {
    qc_json(["success" => false, "message" => $up["message"]], 400);
}

$targetRole = qcrev_target($type, (string) ($_POST["target_role"] ?? ""));
$targetLabel = ($targetRole === "ppic") ? "PPIC" : "Engineering";

try {
    if (!qcrev_ensure_target($conn)) {
        throw new Exception("Kolom tujuan revisi belum tersedia: " . $conn->error);
    }
    $uid = (int) $user["id"];
    $ins = $conn->prepare(
        "INSERT INTO qc_revisions
            (project_id, document_source, document_type, target_role, revision_note, file_path, file_name, uploaded_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $ins->bind_param("issssssi", $project_id, $source, $type, $targetRole, $note, $up["path"], $up["original_name"], $uid);
    if (!$ins->execute()) {
        throw new Exception($ins->error);
    }
    $newId = (int) $ins->insert_id;
    $ins->close();
} catch (Throwable $e) {
    @unlink(__DIR__ . "/../" . $up["path"]);
    qc_json(["success" => false, "message" => "Gagal menyimpan revisi: " . $e->getMessage()], 500);
}

/* Beri tahu penerima revisi (kalau gagal, revisi tetap tersimpan). Tujuan ditentukan server (qcrev_target). */
try {
    create_notification(
        $conn,
        "qc",
        "Revisi QC Baru",
        "QC mengirim revisi " . $types[$type] . " untuk project \"" . $project["project_name"] . "\" (" . $project["po_number"] . "). Catatan: " . mb_substr($note, 0, 120),
        [$targetRole],
        $project_id,
        "qc"
    );
} catch (Throwable $e) { /* abaikan */ }

qc_json([
    "success" => true,
    "message" => "Revisi berhasil dikirim ke " . $targetLabel . ".",
    "data"    => ["id" => $newId, "document_type" => $type],
]);