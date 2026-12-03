<?php

/**
 * Konfirmasi kelengkapan gambar oleh Drafter.
 *
 * status: SELESAI | BELUM_LENGKAP  (disimpan di kolom projects.drawing_status)
 *
 * Kolom dibuat otomatis sekali saja. Kalau user database tidak boleh ALTER,
 * jalankan manual di phpMyAdmin:
 *
 *   ALTER TABLE projects
 *     ADD COLUMN drawing_status VARCHAR(20) NOT NULL DEFAULT 'BELUM_LENGKAP',
 *     ADD COLUMN drawing_status_at DATETIME NULL DEFAULT NULL,
 *     ADD COLUMN drawing_status_by_name VARCHAR(100) NULL DEFAULT NULL;
 */

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/../config/notification_helper.php";

$user = require_role(["drafter"]);

header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Method tidak diperbolehkan."]);
    exit;
}

$project_id = (int) ($_POST["project_id"] ?? 0);
$status     = strtoupper(trim($_POST["status"] ?? ""));

if ($project_id <= 0) {
    echo json_encode(["success" => false, "message" => "project_id wajib diisi."]);
    exit;
}

if (!in_array($status, ["SELESAI", "BELUM_LENGKAP"], true)) {
    echo json_encode(["success" => false, "message" => "Status tidak valid."]);
    exit;
}

function project_ensure_drawing_status_columns(mysqli $conn): bool
{
    $has = function () use ($conn): bool {
        try {
            $r = $conn->query("SHOW COLUMNS FROM projects LIKE 'drawing_status'");
            return $r && $r->num_rows > 0;
        } catch (Throwable $e) { return false; }
    };

    if ($has()) { return true; }

    try {
        $conn->query("ALTER TABLE projects
            ADD COLUMN drawing_status VARCHAR(20) NOT NULL DEFAULT 'BELUM_LENGKAP',
            ADD COLUMN drawing_status_at DATETIME NULL DEFAULT NULL,
            ADD COLUMN drawing_status_by_name VARCHAR(100) NULL DEFAULT NULL");
    } catch (Throwable $e) { /* dicek ulang di bawah */ }

    return $has();
}

try {

    if (!project_ensure_drawing_status_columns($conn)) {
        echo json_encode([
            "success" => false,
            "message" => "Kolom drawing_status belum ada di tabel projects dan gagal dibuat otomatis. Jalankan perintah ALTER TABLE yang ada di komentar atas file drawing/set_status.php."
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $st = $conn->prepare("SELECT po_number, project_name, drawing_status FROM projects WHERE id = ? LIMIT 1");
    $st->bind_param("i", $project_id);
    $st->execute();
    $project = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$project) {
        echo json_encode(["success" => false, "message" => "Project tidak ditemukan."]);
        exit;
    }

    // Jumlah drawing aktif (dipakai untuk validasi & isi notifikasi)
    $st = $conn->prepare("SELECT COUNT(*) AS total FROM drawings WHERE project_id = ? AND is_active = 1");
    $st->bind_param("i", $project_id);
    $st->execute();
    $total = (int) ($st->get_result()->fetch_assoc()["total"] ?? 0);
    $st->close();

    // pintasan apa pun ikut dihitung: file dari Folder Drafter / Electrical, dan pintasan drawing / folder (termasuk lintas project)
    require_once __DIR__ . "/store_common.php";
    foreach (DS_SPACES as $sp => $T) {
        foreach (ds_shortcuts($conn, $project_id, $sp) as $sc) { $total += max(1, count(ds_files($conn, $sp, $sc))); }
    }
    try {
        $st = $conn->prepare("SELECT COUNT(*) AS n FROM drawing_shortcut_links WHERE project_id = ?");
        $st->bind_param("i", $project_id);
        $st->execute();
        $total += (int) ($st->get_result()->fetch_assoc()["n"] ?? 0);
        $st->close();
    } catch (Throwable $e) { /* tabel pintasan belum ada */ }

    if ($status === "SELESAI" && $total === 0) {
        echo json_encode([
            "success" => false,
            "message" => "Belum ada drawing (upload atau pintasan) untuk project ini, jadi belum bisa ditandai selesai."
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $previous = $project["drawing_status"] ?: "BELUM_LENGKAP";
    $byName   = (string) ($user["name"] ?? "Drafter");

    $st = $conn->prepare("
        UPDATE projects
        SET drawing_status = ?, drawing_status_at = NOW(), drawing_status_by_name = ?
        WHERE id = ?
    ");
    $st->bind_param("ssi", $status, $byName, $project_id);
    $st->execute();
    $st->close();

    // Notifikasi hanya kalau statusnya benar-benar berubah
    if ($previous !== $status) {

        $label = $project["po_number"] . " — " . $project["project_name"];

        if ($status === "SELESAI") {
            $title   = "Drawing Selesai";
            $message = "Drafter menandai semua gambar project \"" . $label . "\" sudah lengkap (" . $total . " drawing).";
        } else {
            $title   = "Drawing Belum Lengkap";
            $message = "Drafter menandai gambar project \"" . $label . "\" belum lengkap dan masih dilengkapi.";
        }

        create_notification(
            $conn,
            "drawing",
            $title,
            $message,
            ["ppic", "produksi", "nesting", "qc"],
            $project_id,
            "drafter"
        );
    }

    $st = $conn->prepare("SELECT drawing_status, drawing_status_at, drawing_status_by_name FROM projects WHERE id = ? LIMIT 1");
    $st->bind_param("i", $project_id);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();

    echo json_encode(["success" => true, "data" => $row], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {

    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Gagal menyimpan status: " . $e->getMessage()], JSON_UNESCAPED_UNICODE);
}

$conn->close();