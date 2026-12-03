<?php
/**
 * Pengaturan backup SIMDOTEK.
 *
 * BACKUP_DIR         : folder penyimpanan backup = folder "backups" di dalam project.
 *                      Dikunci dari akses browser oleh backups/.htaccess (dibuat otomatis).
 *                      Kalau server tidak memakai Apache (.htaccess tidak berlaku), IT sebaiknya
 *                      memindahkan folder ini ke luar folder web.
 * BACKUP_KEEP        : jumlah backup terbaru yang disimpan (yang lebih lama dihapus otomatis).
 * BACKUP_EVERY_HOURS : backup otomatis dibuat kalau backup terakhir sudah lebih lama dari ini.
 *                      Dipicu saat SIMDOTEK dipakai (cron/auto_backup.php), jadi tidak perlu
 *                      Task Scheduler / cron di server.
 * BACKUP_MYSQLDUMP   : lokasi mysqldump; kosongkan untuk dicari otomatis.
 */
date_default_timezone_set("Asia/Jakarta");   // nama file & log backup memakai jam WIB

define("BACKUP_DIR", dirname(__DIR__) . DIRECTORY_SEPARATOR . "backups");
define("BACKUP_KEEP", 14);
define("BACKUP_EVERY_HOURS", 24);
define("BACKUP_MYSQLDUMP", "");
