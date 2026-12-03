<?php
/**
 * User (non-admin): kirim permintaan ganti password ke Admin.
 *   GET  -> status permintaan terakhir milik akun yang login
 *   POST -> note (opsional, maks 255 karakter)
 * Password TIDAK diubah di sini; Admin yang mengaturnya lewat Panel Admin.
 */
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/account_helper.php";
require_once __DIR__ . "/../config/password_request_helper.php";
header("Content-Type: application/json; charset=UTF-8");

$user = require_login();
if (!empty($user["is_admin"])) {
    json_error("Admin mengatur password lewat Panel Admin.", 403);
}

$account = strtolower((string) ($user["username"] ?? ""));
if ($account === "admin" || !isset(simdotek_accounts()[$account])) {
    json_error("Akun tidak dikenal.", 400);
}

simdotek_ensure_password_requests($conn);

if ($_SERVER["REQUEST_METHOD"] === "GET") {
    $st = $conn->prepare("SELECT status, created_at, handled_at FROM password_requests WHERE account = ? ORDER BY id DESC LIMIT 1");
    $st->bind_param("s", $account);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    echo json_encode(["success" => true, "data" => $row ?: null], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") json_error("Method tidak diperbolehkan.", 405);

$st = $conn->prepare("SELECT id FROM password_requests WHERE account = ? AND status = 'PENDING' LIMIT 1");
$st->bind_param("s", $account);
$st->execute();
$exists = $st->get_result()->fetch_assoc();
$st->close();
if ($exists) json_error("Permintaan Anda sebelumnya masih menunggu Admin.", 409);

$note = trim((string) ($_POST["note"] ?? ""));
if (function_exists("mb_substr")) $note = mb_substr($note, 0, 255, "UTF-8"); else $note = substr($note, 0, 255);
$name = (string) ($user["name"] ?? $account);

$st = $conn->prepare("INSERT INTO password_requests (account, account_name, note) VALUES (?, ?, ?)");
$st->bind_param("sss", $account, $name, $note);
if (!$st->execute()) json_error("Gagal mengirim permintaan.", 500);
$st->close();

echo json_encode(["success" => true, "message" => "Permintaan terkirim ke Admin. Admin akan mengatur password baru untuk Anda."], JSON_UNESCAPED_UNICODE);