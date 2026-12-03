<?php
/**
 * Kode lacak Work Order — Customer TANPA login.
 *
 * Saat Customer mengirim work order, sistem membuat 1 kode acak (12 karakter, mis. 7F3K-92QX-LM4P).
 * Browser Customer menyimpan kode itu dan mengirimkannya lagi (parameter "codes", dipisah koma)
 * setiap kali membuka / memperbaiki work order. Siapa pun yang memegang kode bisa melihat
 * work order tsb, jadi kode dibuat cukup panjang dan acak supaya tidak bisa ditebak.
 *
 * Admin (yang berganti peran menjadi Customer) melihat semua work order beserta kodenya.
 */

const WO_TRACK_ALPHABET = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789";   // tanpa 0/O/1/I supaya tidak tertukar
const WO_TRACK_LEN      = 12;
const WO_TRACK_MAX      = 50;                                    // maksimal kode per request

/** Tambah kolom track_code + isi kode untuk work order lama yang belum punya. */
function wo_track_ensure(mysqli $conn): void
{
    $c = $conn->query("SHOW COLUMNS FROM work_orders LIKE 'track_code'");
    if ($c && $c->num_rows === 0) {
        $conn->query("ALTER TABLE work_orders ADD COLUMN track_code CHAR(" . WO_TRACK_LEN . ") NULL DEFAULT NULL, ADD UNIQUE KEY uq_track_code (track_code)");
    }
    $res = $conn->query("SELECT id FROM work_orders WHERE track_code IS NULL");
    if (!$res || $res->num_rows === 0) return;
    while ($r = $res->fetch_assoc()) wo_track_assign($conn, (int) $r["id"]);
}

function wo_track_new(): string
{
    $out = "";
    $max = strlen(WO_TRACK_ALPHABET) - 1;
    for ($i = 0; $i < WO_TRACK_LEN; $i++) $out .= WO_TRACK_ALPHABET[random_int(0, $max)];
    return $out;
}

/** Beri kode baru ke work order (ulang kalau kebetulan kembar). Return kode atau "" kalau gagal. */
function wo_track_assign(mysqli $conn, int $woId): string
{
    $st = $conn->prepare("UPDATE work_orders SET track_code = ? WHERE id = ? AND track_code IS NULL");
    if (!$st) return "";
    for ($try = 0; $try < 5; $try++) {
        $code = wo_track_new();
        $st->bind_param("si", $code, $woId);
        if (@$st->execute() && $st->affected_rows > 0) { $st->close(); return $code; }
    }
    $st->close();
    return "";
}

/** "7f3k 92qx-lm4p" -> "7F3K92QXLM4P"; "" kalau formatnya tidak mungkin benar. */
function wo_track_normalize(string $raw): string
{
    $c = preg_replace('/[^A-Z0-9]/', "", strtoupper($raw));
    return (strlen($c) === WO_TRACK_LEN && strspn($c, WO_TRACK_ALPHABET) === WO_TRACK_LEN) ? $c : "";
}

/** Tampilan kode: 7F3K-92QX-LM4P */
function wo_track_format(?string $code): ?string
{
    return $code ? implode("-", str_split($code, 4)) : null;
}

/** Kode-kode dari request (parameter "codes" dipisah koma, atau "code" tunggal). */
function wo_track_from_request(): array
{
    $raw = (string) ($_REQUEST["codes"] ?? ($_REQUEST["code"] ?? ""));
    $out = [];
    foreach (explode(",", $raw) as $part) {
        $c = wo_track_normalize($part);
        if ($c !== "") $out[$c] = true;
        if (count($out) >= WO_TRACK_MAX) break;
    }
    return array_keys($out);
}

/** Kode -> [id work order => kode]. Kode yang tidak dikenal diabaikan. */
function wo_track_resolve(mysqli $conn, array $codes): array
{
    if (!$codes) return [];
    $ph = implode(",", array_fill(0, count($codes), "?"));
    $st = $conn->prepare("SELECT id, track_code FROM work_orders WHERE track_code IN ($ph)");
    if (!$st) return [];
    $st->bind_param(str_repeat("s", count($codes)), ...$codes);
    $st->execute();
    $res = $st->get_result();
    $map = [];
    while ($r = $res->fetch_assoc()) $map[(int) $r["id"]] = $r["track_code"];
    $st->close();
    return $map;
}

/** Admin yang sedang berperan sebagai Customer? (melihat semua work order) */
function wo_track_is_admin(?array $user): bool
{
    return $user && ($user["role"] ?? "") === "customer" && !empty($user["is_admin"]) && ($user["division"] ?? "") === "admin";
}

/**
 * Pembatas sederhana untuk aksi tanpa login (kirim WO / upload lampiran) per alamat IP,
 * supaya form publik tidak bisa dibanjiri. Return true kalau masih boleh.
 */
function wo_rate_allow(mysqli $conn, string $action, int $maxPerHour): bool
{
    $conn->query("CREATE TABLE IF NOT EXISTS wo_rate_log (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ip VARCHAR(45) NOT NULL,
        action VARCHAR(20) NOT NULL,
        at DATETIME NOT NULL,
        INDEX idx_ip_action (ip, action, at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    require_once __DIR__ . "/session_helper.php";
    $ip = simdotek_client_ip();   // IP asli pengunjung, juga di belakang Cloudflare Tunnel / proxy
    $st = $conn->prepare("SELECT COUNT(*) FROM wo_rate_log WHERE ip = ? AND action = ? AND at > (NOW() - INTERVAL 1 HOUR)");
    $n  = 0;
    if ($st) {
        $st->bind_param("ss", $ip, $action);
        $st->execute();
        $st->bind_result($n);
        $st->fetch();
        $st->close();
    }
    if ((int) $n >= $maxPerHour) return false;

    $ins = $conn->prepare("INSERT INTO wo_rate_log (ip, action, at) VALUES (?, ?, NOW())");
    if ($ins) { $ins->bind_param("ss", $ip, $action); $ins->execute(); $ins->close(); }
    if (mt_rand(1, 50) === 1) $conn->query("DELETE FROM wo_rate_log WHERE at < (NOW() - INTERVAL 1 DAY)");
    return true;
}
