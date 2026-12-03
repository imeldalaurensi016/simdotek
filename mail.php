<?php
/**
 * Khusus ADMIN: status email customer (config/mail_helper.php).
 *   GET                       -> sudah diatur? + ringkasan & riwayat email terakhir
 *   POST action=test, to=...  -> kirim email uji (untuk IT mengecek pengaturan SMTP)
 */
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/../config/mail_helper.php";

header("Content-Type: application/json; charset=UTF-8");
header("Cache-Control: no-store");

$user = require_login();
if (empty($user["is_admin"]) || ($user["division"] ?? "") !== "admin") {
    json_error("Hanya admin yang dapat mengatur email.", 403);
}
mail_ensure_table($conn);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (($_POST["action"] ?? "") !== "test") json_error("Aksi tidak dikenal.", 400);
    $to = trim((string) ($_POST["to"] ?? ""));
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) json_error("Alamat email tujuan tidak valid.", 422);
    if (!mail_configured()) json_error("Email belum diatur. IT perlu membuat config/mail_config.php (contoh: config/mail_config.example.php).", 409);
    $html = wo_mail_layout("Email Uji", "#0466C8", "Halo,", ["Dikirim oleh" => (string) ($user["name"] ?? "Admin"), "Waktu" => date("d/m/Y H:i")],
        "Ini email uji dari SIMDOTEK. Kalau email ini sampai, pengaturan email customer sudah benar.", "", "");
    $err = smtp_send([$to], [], "[SIMDOTEK] Email Uji", $html, "Ini email uji dari SIMDOTEK. Pengaturan email sudah benar.");
    if ($err !== null) json_error("Email uji gagal: " . $err, 502);
    echo json_encode(["success" => true, "message" => "Email uji terkirim ke " . $to . ". Cek kotak masuk (atau folder Spam)."], JSON_UNESCAPED_UNICODE);
    exit;
}

$counts = ["SENT" => 0, "FAILED" => 0, "SKIPPED" => 0];
$res = $conn->query("SELECT status, COUNT(*) n FROM email_outbox WHERE created_at > (NOW() - INTERVAL 30 DAY) GROUP BY status");
while ($res && ($r = $res->fetch_assoc())) $counts[$r["status"]] = (int) $r["n"];

$items = [];
$res = $conn->query("SELECT o.to_email, o.subject, o.status, o.attempts, o.last_error, o.created_at, o.sent_at
                     FROM email_outbox o ORDER BY o.id DESC LIMIT 8");
while ($res && ($r = $res->fetch_assoc())) $items[] = $r;

echo json_encode([
    "success" => true,
    "data" => [
        "configured" => mail_configured(),
        "host"       => defined("MAIL_HOST") ? MAIL_HOST : null,
        "from"       => defined("MAIL_FROM") ? MAIL_FROM : null,
        "counts_30d" => $counts,
        "items"      => $items,
    ],
], JSON_UNESCAPED_UNICODE);
