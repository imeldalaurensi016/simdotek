<?php
/**
 * Khusus ADMIN: status backup & backup manual.
 *   GET            -> status backup terakhir + daftar backup tersimpan
 *   POST action=run -> jalankan backup sekarang (database + semua file upload)
 * File backup tetap di luar folder web; halaman ini tidak menyediakan unduhan.
 */
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/../backup/backup_lib.php";

header("Content-Type: application/json; charset=UTF-8");
header("Cache-Control: no-store");

$user = require_login();
if (empty($user["is_admin"]) || ($user["division"] ?? "") !== "admin") {
    json_error("Hanya admin yang dapat mengatur backup.", 403);
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (($_POST["action"] ?? "") !== "run") json_error("Aksi tidak dikenal.", 400);
    session_write_close();   // backup bisa beberapa menit; jangan kunci sesi halaman lain
    $res = bk_run((string) ($user["name"] ?? "Admin"));
    http_response_code($res["success"] ? 200 : 500);
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}

$list = bk_list();
echo json_encode([
    "success" => true,
    "data" => [
        "dir"   => bk_dir(),
        "keep"  => (int) BACKUP_KEEP,
        "last"  => bk_last(),
        "count" => count($list),
        "total_size" => array_sum(array_column($list, "size")),
        "items" => array_slice($list, 0, 5),
    ],
], JSON_UNESCAPED_UNICODE);
