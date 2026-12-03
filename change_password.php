<?php
/**
 * Khusus ADMIN: ganti password akun (termasuk akun admin sendiri).
 * User lain tidak bisa mengganti sendiri; mereka mengirim permintaan lewat auth/request_password.php.
 * POST: account, current_password (password admin saat ini), new_password
 */
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/account_helper.php";
require_once __DIR__ . "/../config/password_request_helper.php";
header("Content-Type: application/json; charset=UTF-8");

$user = require_login();
if (empty($user["is_admin"]) || ($user["division"] ?? "") !== "admin") {
    json_error("Hanya admin yang dapat mengganti password.", 403);
}
if ($_SERVER["REQUEST_METHOD"] !== "POST") json_error("Method tidak diperbolehkan.", 405);

$account = strtolower(trim($_POST["account"] ?? ""));
$current = (string) ($_POST["current_password"] ?? "");
$new     = (string) ($_POST["new_password"] ?? "");

if (!isset(simdotek_accounts()[$account])) json_error("Akun tidak dikenal.", 400);
if (strlen($new) < 8)                      json_error("Password baru minimal 8 karakter.", 400);
if (!simdotek_verify_password($conn, "admin", $current)) json_error("Password admin saat ini salah.", 403);

if (!simdotek_set_password($conn, $account, $new)) {
    json_error("Gagal menyimpan. Pastikan akun ada di tabel users dan kolom password bertipe VARCHAR(255).", 500);
}

simdotek_mark_requests_done($conn, $account);   // permintaan user untuk akun ini dianggap selesai

echo json_encode(["success" => true, "message" => "Password akun \"" . $account . "\" berhasil diganti."], JSON_UNESCAPED_UNICODE);