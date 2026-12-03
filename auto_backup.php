<?php
/**
 * Pemicu backup otomatis (tanpa Task Scheduler / cron di server).
 * Dipanggil diam-diam oleh halaman SIMDOTEK (notification-manager.js, maks. 1x per jam per browser).
 * Hanya membuat backup kalau backup terakhir sudah lebih dari BACKUP_EVERY_HOURS jam;
 * selain itu langsung selesai. Wajib login (tamu tidak bisa memicu backup).
 */
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/../backup/backup_lib.php";

header("Content-Type: application/json; charset=UTF-8");
header("Cache-Control: no-store");

require_login();
session_write_close();   // backup bisa beberapa detik; jangan kunci sesi halaman lain

// tugas latar lain: coba ulang email customer yang gagal terkirim (config/mail_helper.php)
try {
    require_once __DIR__ . "/../config/database.php";
    require_once __DIR__ . "/../config/mail_helper.php";
    mail_retry_failed($conn);
} catch (Throwable $e) { /* abaikan */ }

if (!bk_due()) {
    echo json_encode(["success" => true, "ran" => false]);
    exit;
}

ignore_user_abort(true);   // tetap selesai walau user pindah halaman
bk_mark_attempt();
$res = bk_run("otomatis");
echo json_encode(["success" => $res["success"], "ran" => true], JSON_UNESCAPED_UNICODE);
