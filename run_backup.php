<?php
/**
 * Backup dari command line (opsional; backup otomatis sudah berjalan dari aplikasi sendiri).
 *   php backup/run_backup.php
 * Tidak bisa dijalankan lewat browser.
 */
if (PHP_SAPI !== "cli") {
    http_response_code(403);
    exit("Hanya bisa dijalankan dari command line.");
}
require_once __DIR__ . "/backup_lib.php";

$res = bk_run("otomatis");
echo ($res["success"] ? "OK: " : "GAGAL: ") . $res["message"] . ($res["file"] ? " -> " . bk_dir() . DIRECTORY_SEPARATOR . $res["file"] : "") . PHP_EOL;
exit($res["success"] ? 0 : 1);
