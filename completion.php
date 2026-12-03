<?php

/**
 * API konfirmasi penyelesaian project dari QC ke PPIC.
 *
 *   POST qc/completion.php?action=submit   (QC)        JSON: { po_number, completion_status, completion_note }
 *   POST qc/completion.php?action=cancel   (QC)        JSON: { po_number }  -> batalkan konfirmasi "Selesai"
 *   GET  qc/completion.php?action=status   (QC, PPIC)  query: po_number ATAU project_id
 *
 * Setelah QC mengirim "Selesai", konfirmasi terkunci (tidak bisa dikirim lagi) sampai QC menekan
 * "Batalkan Selesai". Pembatalan menyimpan "belum_selesai" (tombol PPIC terkunci lagi) dan, bila PPIC
 * sudah terlanjur menekan "Konfirmasi Project Selesai", status selesai project ikut dibatalkan.
 *
 * completion_status:
 *   selesai                  -> semua dokumen sesuai, project selesai
 *   selesai_dengan_komentar  -> selesai, tapi ada catatan untuk PPIC (catatan wajib)
 *   belum_selesai            -> masih ada yang perlu dilengkapi / diperbaiki
 *
 * Status yang berlaku = konfirmasi TERBARU. Tombol "Konfirmasi Project Selesai"
 * di PPIC hanya bisa dipakai kalau status terbaru "selesai" atau
 * "selesai_dengan_komentar" (dicek juga di project/Set_finished.php).
 */

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/../config/notification_helper.php";

header("Content-Type: application/json; charset=UTF-8");

$action = strtolower(trim((string) ($_GET["action"] ?? "")));

// Tabel dibuat otomatis kalau belum ada (aman dijalankan berulang).
try {
    $conn->query(
        "CREATE TABLE IF NOT EXISTS qc_completions (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            project_id INT UNSIGNED NOT NULL,
            completion_status ENUM('selesai','selesai_dengan_komentar','belum_selesai') NOT NULL,
            completion_note TEXT NULL,
            confirmed_by INT UNSIGNED DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_project (project_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
} catch (Throwable $e) { /* dicek lewat query berikutnya */ }

/** Konfirmasi terbaru QC untuk satu project (null kalau belum ada). */
function qcc_latest(mysqli $conn, int $projectId): ?array
{
    $st = $conn->prepare("SELECT completion_status, created_at FROM qc_completions WHERE project_id = ? ORDER BY id DESC LIMIT 1");
    $st->bind_param("i", $projectId);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return $row ?: null;
}

/* ----- STATUS TERBARU ----- */
if ($action === "status") {
    require_role(["qc", "ppic"]);

    $project_id = (int) ($_GET["project_id"] ?? 0);
    $po_number  = trim((string) ($_GET["po_number"] ?? ""));

    if ($project_id <= 0) {
        if ($po_number === "") json_error("po_number atau project_id wajib diisi.", 400);

        $p = $conn->prepare("SELECT id FROM projects WHERE po_number = ? LIMIT 1");
        $p->bind_param("s", $po_number);
        $p->execute();
        $proj = $p->get_result()->fetch_assoc();
        $p->close();

        if (!$proj) json_error("Project tidak ditemukan.", 404);
        $project_id = (int) $proj["id"];
    }

    // Drafter upload drawing baru / revisi setelah QC selesai -> konfirmasi lama dicabut,
    // juga saat yang membuka halaman PPIC (bukan hanya saat QC membuka halamannya).
    require_once __DIR__ . "/../config/qc_drawing_helper.php";
    qcdc_revoke_if_needed($conn, $project_id, qcdc_state($conn, $project_id), 0,
        "Ada drawing baru atau revisi dari Drafter, QC perlu memeriksa ulang.");

    $st = $conn->prepare(
        "SELECT c.completion_status, c.completion_note, c.created_at, u.name AS confirmed_by_name
         FROM qc_completions c
         LEFT JOIN users u ON u.id = c.confirmed_by
         WHERE c.project_id = ?
         ORDER BY c.id DESC
         LIMIT 1"
    );
    if (!$st) json_error("Query status gagal: " . $conn->error, 500);

    $st->bind_param("i", $project_id);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();

    // data = null kalau QC belum pernah mengonfirmasi
    echo json_encode(["success" => true, "data" => $row ?: null], JSON_UNESCAPED_UNICODE);
    $conn->close();
    exit;
}

/* ----- KIRIM KONFIRMASI ----- */
if ($action === "submit") {
    $user = require_role(["qc"]);

    if ($_SERVER["REQUEST_METHOD"] !== "POST") json_error("Method tidak diperbolehkan.", 405);

    $in = json_decode((string) file_get_contents("php://input"), true);
    if (!is_array($in)) $in = $_POST;

    $po_number = trim((string) ($in["po_number"] ?? ""));
    $status    = trim((string) ($in["completion_status"] ?? ""));
    $note      = mb_substr(trim((string) ($in["completion_note"] ?? "")), 0, 1000);

    $labels = [
        "selesai"                 => "Selesai",
        "belum_selesai"           => "Belum selesai",
    ];

    if ($po_number === "") json_error("po_number wajib diisi.", 400);
    if (!isset($labels[$status])) json_error("Status penyelesaian tidak valid.", 400);
    if ($status === "selesai") $note = "";   // "Selesai" = tanpa catatan

    $p = $conn->prepare("SELECT id, po_number, project_name FROM projects WHERE po_number = ? LIMIT 1");
    $p->bind_param("s", $po_number);
    $p->execute();
    $proj = $p->get_result()->fetch_assoc();
    $p->close();

    if (!$proj) json_error("Project tidak ditemukan.", 404);

    // Terkunci sampai QC menekan "Selesai" pada pemeriksaan drawing Drafter.
    require_once __DIR__ . "/../config/qc_drawing_helper.php";
    if (!qcdc_state($conn, (int) $proj["id"])["done"]) {
        json_error("Konfirmasi terkunci. Centang semua drawing Drafter lalu tekan Selesai terlebih dahulu.", 403);
    }

    $project_id   = (int) $proj["id"];
    $confirmed_by = (int) $user["id"];

    // sudah dikonfirmasi Selesai -> terkunci sampai dibatalkan lewat action=cancel
    $last = qcc_latest($conn, $project_id);
    if ($last && in_array($last["completion_status"], ["selesai", "selesai_dengan_komentar"], true)) {
        json_error("Project ini sudah dikonfirmasi Selesai ke PPIC. Tekan \"Batalkan Selesai\" dulu kalau ingin mengubahnya.", 409);
    }

    $ins = $conn->prepare(
        "INSERT INTO qc_completions (project_id, completion_status, completion_note, confirmed_by)
         VALUES (?, ?, ?, ?)"
    );
    if (!$ins || !$ins->bind_param("issi", $project_id, $status, $note, $confirmed_by) || !$ins->execute()) {
        json_error("Gagal menyimpan konfirmasi. Pastikan tabel qc_completions sudah dibuat (sql/qc_completions.sql).", 500);
    }
    $ins->close();

    // Notifikasi hanya ke PPIC (dibungkus try/catch: gagal notifikasi tidak membatalkan konfirmasi).
    try {
        $projectLabel = $proj["po_number"] . " — " . ($proj["project_name"] ?: ("Project #" . $project_id));
        $msg = "QC menyatakan project \"" . $projectLabel . "\" " . strtolower($labels[$status]) . ".";
        if ($note !== "") $msg .= " Catatan: " . $note;

        create_notification($conn, "qc_completion", "Konfirmasi QC: " . $labels[$status], $msg, ["ppic"], $project_id, "qc");
    } catch (Throwable $e) { /* abaikan */ }

    echo json_encode([
        "success" => true,
        "message" => "Konfirmasi \"" . $labels[$status] . "\" terkirim ke PPIC.",
        "data" => ["completion_status" => $status, "completion_note" => $note]
    ], JSON_UNESCAPED_UNICODE);

    $conn->close();
    exit;
}

/* ----- BATALKAN KONFIRMASI SELESAI ----- */
if ($action === "cancel") {
    $user = require_role(["qc"]);
    if ($_SERVER["REQUEST_METHOD"] !== "POST") json_error("Method tidak diperbolehkan.", 405);

    $in = json_decode((string) file_get_contents("php://input"), true);
    if (!is_array($in)) $in = $_POST;
    $po_number = trim((string) ($in["po_number"] ?? ""));
    if ($po_number === "") json_error("po_number wajib diisi.", 400);

    $p = $conn->prepare("SELECT id, po_number, project_name FROM projects WHERE po_number = ? LIMIT 1");
    $p->bind_param("s", $po_number);
    $p->execute();
    $proj = $p->get_result()->fetch_assoc();
    $p->close();
    if (!$proj) json_error("Project tidak ditemukan.", 404);
    $project_id = (int) $proj["id"];

    $last = qcc_latest($conn, $project_id);
    if (!$last || !in_array($last["completion_status"], ["selesai", "selesai_dengan_komentar"], true)) {
        json_error("Tidak ada konfirmasi Selesai yang bisa dibatalkan.", 409);
    }

    $uid  = (int) $user["id"];
    $note = "QC membatalkan konfirmasi Selesai.";
    $ins = $conn->prepare("INSERT INTO qc_completions (project_id, completion_status, completion_note, confirmed_by) VALUES (?, 'belum_selesai', ?, ?)");
    if (!$ins || !$ins->bind_param("isi", $project_id, $note, $uid) || !$ins->execute()) {
        json_error("Gagal membatalkan konfirmasi.", 500);
    }
    $ins->close();

    // PPIC sudah terlanjur "Konfirmasi Project Selesai"? -> ikut dibatalkan (syaratnya, konfirmasi QC, sudah tidak berlaku)
    $unfinished = false;
    try {
        $c = $conn->query("SHOW COLUMNS FROM projects LIKE 'finished_at'");
        if ($c && $c->num_rows > 0) {
            $u = $conn->prepare("UPDATE projects SET finished_at = NULL, finished_by_name = NULL WHERE id = ? AND finished_at IS NOT NULL");
            $u->bind_param("i", $project_id);
            $u->execute();
            $unfinished = $u->affected_rows > 0;
            $u->close();
        }
    } catch (Throwable $e) { /* kolom belum ada = project memang belum pernah diselesaikan */ }

    try {
        $label = $proj["po_number"] . " — " . ($proj["project_name"] ?: ("Project #" . $project_id));
        create_notification($conn, "qc_completion", "Konfirmasi QC Dibatalkan",
            "QC membatalkan konfirmasi Selesai project \"" . $label . "\"."
            . ($unfinished ? " Status selesai project ikut dibatalkan otomatis." : " Tombol Konfirmasi Project Selesai terkunci lagi."),
            ["ppic"], $project_id, "qc");
        if ($unfinished) {
            create_notification($conn, "project", "Status Selesai Dibatalkan",
                "Status selesai project \"" . $label . "\" dibatalkan karena QC membatalkan konfirmasi Selesai.",
                ["drafter", "produksi", "nesting", "electrical", "warehouse", "engineer"], $project_id, "qc");
        }
    } catch (Throwable $e) { /* abaikan */ }

    echo json_encode(["success" => true,
        "message" => "Konfirmasi Selesai dibatalkan." . ($unfinished ? " Status selesai project di PPIC ikut dibatalkan." : ""),
        "data" => ["project_unfinished" => $unfinished]], JSON_UNESCAPED_UNICODE);
    $conn->close();
    exit;
}

json_error("Action tidak dikenal. Gunakan: status, submit, atau cancel.", 400);