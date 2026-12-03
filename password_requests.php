<?php
/**
 * Khusus ADMIN: daftar permintaan ganti password dari user.
 *   GET            -> daftar (PENDING dulu) + jumlah PENDING
 *   POST action=reject, id=<id>  -> tolak permintaan
 * Permintaan menjadi DONE otomatis saat Admin mengganti password akun itu
 * lewat auth/change_password.php.
 */
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/password_request_helper.php";
header("Content-Type: application/json; charset=UTF-8");

$user = require_login();
if (empty($user["is_admin"]) || ($user["division"] ?? "") !== "admin") {
    json_error("Hanya admin yang dapat melihat permintaan password.", 403);
}

simdotek_ensure_password_requests($conn);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (($_POST["action"] ?? "") !== "reject") json_error("Aksi tidak dikenal.", 400);
    $id = (int) ($_POST["id"] ?? 0);
    if ($id <= 0) json_error("ID tidak valid.", 400);
    $st = $conn->prepare("UPDATE password_requests SET status = 'REJECTED', handled_at = NOW() WHERE id = ? AND status = 'PENDING'");
    $st->bind_param("i", $id);
    $st->execute();
    $st->close();
}

$rows = [];
$res = $conn->query("SELECT id, account, account_name, note, status, created_at, handled_at
                     FROM password_requests
                     ORDER BY (status = 'PENDING') DESC, id DESC LIMIT 30");
while ($r = $res->fetch_assoc()) { $r["id"] = (int) $r["id"]; $rows[] = $r; }

$pending = 0;
foreach ($rows as $r) if ($r["status"] === "PENDING") $pending++;

echo json_encode(["success" => true, "data" => ["items" => $rows, "pending" => $pending]], JSON_UNESCAPED_UNICODE);