<?php
/**
 * BACKUP SIMDOTEK: database + semua file upload dalam SATU file zip.
 *
 *   SIMDOTEK_backup_YYYY-MM-DD_HHMM.zip
 *     ├─ database/simdotek.sql   (hasil mysqldump: struktur + data)
 *     ├─ uploads/...             (semua file upload, sama persis dengan folder uploads/)
 *     └─ CARA_RESTORE.txt
 *
 * Berjalan otomatis dari aplikasinya sendiri: saat SIMDOTEK dipakai dan backup terakhir
 * sudah lebih dari BACKUP_EVERY_HOURS jam (cron/auto_backup.php) — tanpa Task Scheduler / cron.
 * Bisa juga manual dari Panel Admin (admin/backup.php) atau command line (backup/run_backup.php).
 * File backup disimpan di folder "backups" dalam project, dikunci dari browser lewat .htaccess.
 * Backup yang lebih lama dari BACKUP_KEEP buah terbaru dihapus otomatis.
 */

require_once __DIR__ . "/backup_config.php";

/** Folder tujuan backup (dibuat kalau belum ada, beserta .htaccess penguncinya). */
function bk_dir(): string
{
    $d = rtrim(BACKUP_DIR, "\\/");
    if (!is_dir($d)) @mkdir($d, 0775, true);
    $ht = $d . DIRECTORY_SEPARATOR . ".htaccess";
    if (is_dir($d) && !is_file($ht)) {
        @file_put_contents($ht, "# File backup SIMDOTEK: tidak boleh dibuka lewat browser.\n"
            . "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
    }
    return $d;
}

/**
 * Perlu backup otomatis? Ya kalau belum pernah berhasil atau backup terakhir sudah lebih dari
 * BACKUP_EVERY_HOURS jam. Percobaan yang gagal diulang paling cepat 1 jam kemudian.
 */
function bk_due(): bool
{
    $list = bk_list();
    $lastOk = $list ? strtotime($list[0]["time"]) : 0;
    if ($lastOk && time() - $lastOk < BACKUP_EVERY_HOURS * 3600) return false;
    $att = bk_dir() . DIRECTORY_SEPARATOR . "last_attempt.txt";
    if (is_file($att) && time() - (int) @file_get_contents($att) < 3600) return false;
    return true;
}

function bk_mark_attempt(): void
{
    @file_put_contents(bk_dir() . DIRECTORY_SEPARATOR . "last_attempt.txt", (string) time());
}

function bk_log(string $msg): void
{
    @file_put_contents(bk_dir() . DIRECTORY_SEPARATOR . "backup.log", "[" . date("Y-m-d H:i:s") . "] " . $msg . PHP_EOL, FILE_APPEND);
}

/** Daftar backup (terbaru dulu): [{name, size, time}] */
function bk_list(): array
{
    $out = [];
    foreach (glob(bk_dir() . DIRECTORY_SEPARATOR . "SIMDOTEK_backup_*.zip") ?: [] as $f) {
        $out[] = ["name" => basename($f), "size" => filesize($f), "time" => date("Y-m-d H:i:s", filemtime($f))];
    }
    usort($out, function ($a, $b) { return strcmp($b["name"], $a["name"]); });
    return $out;
}

/** Status backup terakhir (berhasil / gagal) dari last.json. */
function bk_last(): ?array
{
    $f = bk_dir() . DIRECTORY_SEPARATOR . "last.json";
    if (!is_file($f)) return null;
    $j = json_decode((string) file_get_contents($f), true);
    return is_array($j) ? $j : null;
}

function bk_mysqldump_path(): string
{
    foreach ([BACKUP_MYSQLDUMP, "C:\\xampp\\mysql\\bin\\mysqldump.exe", "/usr/bin/mysqldump", "/usr/local/bin/mysqldump"] as $p) {
        if ($p !== "" && is_file($p)) return $p;
    }
    return "mysqldump";   // cari lewat PATH
}

/** Dump database ke $sqlFile. Return pesan error atau null. */
function bk_dump_db(string $sqlFile): ?string
{
    // kredensial dari config/database.php (tanpa membuka koneksi)
    $src = (string) @file_get_contents(__DIR__ . "/../config/database.php");
    $get = function ($name, $def) use ($src) {
        return preg_match('/\$' . $name . '\s*=\s*"([^"]*)"/', $src, $m) ? $m[1] : $def;
    };
    $host = $get("DB_HOST", "localhost");
    $user = $get("DB_USER", "root");
    $pass = $get("DB_PASS", "");
    $name = $get("DB_NAME", "simdotek");

    // password lewat file opsi sementara, supaya tidak terlihat di daftar proses
    $cnf = tempnam(sys_get_temp_dir(), "bkcnf");
    file_put_contents($cnf, "[client]\nuser=\"" . addslashes($user) . "\"\npassword=\"" . addslashes($pass) . "\"\nhost=\"" . addslashes($host) . "\"\n");

    // SIMDOTEK tidak memakai stored procedure, jadi tanpa --routines
    // (di XAMPP tabel sistem mysql.proc sering rusak / versi lama dan membuat dump gagal)
    $cmd = escapeshellarg(bk_mysqldump_path())
         . " --defaults-extra-file=" . escapeshellarg($cnf)
         . " --single-transaction --skip-triggers --default-character-set=utf8mb4 --add-drop-table"
         . " --result-file=" . escapeshellarg($sqlFile)
         . " " . escapeshellarg($name) . " 2>&1";
    $out = [];
    $code = 0;
    exec($cmd, $out, $code);
    @unlink($cnf);

    if ($code !== 0 || !is_file($sqlFile) || filesize($sqlFile) < 100) {
        return "mysqldump gagal (kode " . $code . "): " . trim(implode(" ", $out));
    }
    return null;
}

/** Masukkan isi folder $dir ke zip dengan awalan $prefix. Return jumlah file. */
function bk_zip_dir(ZipArchive $zip, string $dir, string $prefix): int
{
    $n = 0;
    if (!is_dir($dir)) return 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile()) continue;
        $rel = substr($f->getPathname(), strlen($dir) + 1);
        $zip->addFile($f->getPathname(), $prefix . str_replace("\\", "/", $rel));
        $n++;
    }
    return $n;
}

function bk_restore_text(string $stamp): string
{
    return "CARA RESTORE BACKUP SIMDOTEK (" . $stamp . ")\r\n"
        . "==========================================\r\n\r\n"
        . "1. DATABASE\r\n"
        . "   - Buat database kosong (mis. simdotek) kalau belum ada.\r\n"
        . "   - Import file database/simdotek.sql, contoh:\r\n"
        . "       mysql -u root -p simdotek < database/simdotek.sql\r\n"
        . "     atau lewat phpMyAdmin > Import.\r\n\r\n"
        . "2. FILE UPLOAD\r\n"
        . "   - Salin folder uploads/ dari zip ini ke folder aplikasi SIMDOTEK\r\n"
        . "     (timpa folder uploads/ yang lama).\r\n"
        . "   - Pastikan file uploads/.htaccess ikut tersalin (mengunci akses langsung).\r\n\r\n"
        . "3. Buka SIMDOTEK dan cek beberapa project, drawing, dan work order.\r\n";
}

/** Hapus backup lama, sisakan BACKUP_KEEP terbaru. Return jumlah yang dihapus. */
function bk_prune(): int
{
    $n = 0;
    foreach (array_slice(bk_list(), max(1, (int) BACKUP_KEEP)) as $b) {
        if (@unlink(bk_dir() . DIRECTORY_SEPARATOR . $b["name"])) $n++;
    }
    return $n;
}

/**
 * Jalankan satu backup lengkap. $by = "otomatis" | nama admin.
 * Return ["success"=>bool, "message"=>string, "file"=>?, "size"=>?]
 */
function bk_run(string $by = "otomatis"): array
{
    @set_time_limit(900);
    $dir = bk_dir();
    if (!is_dir($dir) || !is_writable($dir)) {
        return bk_finish(false, "Folder backup tidak bisa ditulis: " . $dir, $by);
    }
    if (!class_exists("ZipArchive")) {
        return bk_finish(false, "Ekstensi PHP zip belum aktif (extension=zip di php.ini).", $by);
    }

    // satu backup dalam satu waktu
    $lock = fopen($dir . DIRECTORY_SEPARATOR . "backup.lock", "c");
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        return ["success" => false, "message" => "Backup lain sedang berjalan. Coba lagi beberapa menit lagi."];
    }

    $stamp = date("Y-m-d_Hi");
    $name  = "SIMDOTEK_backup_" . $stamp . ".zip";
    $zipF  = $dir . DIRECTORY_SEPARATOR . $name;
    $tmpZ  = $zipF . ".part";
    $sql   = $dir . DIRECTORY_SEPARATOR . "simdotek_" . $stamp . ".sql";

    try {
        $err = bk_dump_db($sql);
        if ($err) return bk_finish(false, $err, $by);

        $zip = new ZipArchive();
        if ($zip->open($tmpZ, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return bk_finish(false, "Gagal membuat file zip.", $by);
        }
        $zip->addFile($sql, "database/simdotek.sql");
        $files = bk_zip_dir($zip, realpath(__DIR__ . "/../uploads") ?: (__DIR__ . "/../uploads"), "uploads/");
        $zip->addFromString("CARA_RESTORE.txt", bk_restore_text($stamp));
        if (!$zip->close()) return bk_finish(false, "Gagal menyimpan file zip.", $by);

        if (is_file($zipF)) @unlink($zipF);   // backup di menit yang sama: timpa
        if (!@rename($tmpZ, $zipF)) return bk_finish(false, "Gagal memindahkan file backup.", $by);

        $pruned = bk_prune();
        $size = filesize($zipF);
        return bk_finish(true, "Backup berhasil: database + " . $files . " file upload" . ($pruned ? " (" . $pruned . " backup lama dihapus)" : "") . ".", $by, $name, $size);
    } finally {
        @unlink($sql);
        if (is_file($tmpZ)) @unlink($tmpZ);
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function bk_finish(bool $ok, string $msg, string $by, ?string $file = null, ?int $size = null): array
{
    $res = ["success" => $ok, "message" => $msg, "file" => $file, "size" => $size, "at" => date("Y-m-d H:i:s"), "by" => $by];
    @file_put_contents(bk_dir() . DIRECTORY_SEPARATOR . "last.json", json_encode($res, JSON_UNESCAPED_UNICODE));
    bk_log(($ok ? "OK   " : "GAGAL") . " (" . $by . ") " . $msg);
    return $res;
}
