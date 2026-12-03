<?php
/**
 * Mulai sesi login SIMDOTEK dengan cookie yang aman (dipakai auth_helper, login, logout).
 *   - httponly : cookie tidak bisa dibaca JavaScript
 *   - samesite : Lax
 *   - secure   : otomatis aktif kalau diakses lewat HTTPS (termasuk di belakang
 *                Cloudflare Tunnel / reverse proxy yang mengirim X-Forwarded-Proto: https),
 *                jadi cookie tidak pernah terkirim lewat HTTP biasa. Di localhost (HTTP) tetap jalan.
 */
function simdotek_is_https(): bool
{
    if (!empty($_SERVER["HTTPS"]) && strtolower((string) $_SERVER["HTTPS"]) !== "off") return true;
    if (($_SERVER["SERVER_PORT"] ?? "") === "443") return true;
    return strtolower((string) ($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? "")) === "https";
}

/**
 * Alamat IP pengunjung yang sebenarnya.
 * Di belakang Cloudflare Tunnel / reverse proxy semua permintaan datang dari alamat proxy
 * (mis. 127.0.0.1), jadi pembatas per IP akan mengunci semua orang sekaligus. Header
 * CF-Connecting-IP / X-Forwarded-For HANYA dipercaya kalau permintaan memang datang dari
 * proxy di jaringan lokal; dari internet langsung, header itu diabaikan (bisa dipalsukan).
 */
function simdotek_client_ip(): string
{
    $remote = (string) ($_SERVER["REMOTE_ADDR"] ?? "0");
    $fromProxy = filter_var($remote, FILTER_VALIDATE_IP) &&
        !filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    if ($fromProxy) {
        foreach (["HTTP_CF_CONNECTING_IP", "HTTP_X_FORWARDED_FOR", "HTTP_X_REAL_IP"] as $h) {
            $first = trim(explode(",", (string) ($_SERVER[$h] ?? ""))[0]);
            if ($first !== "" && filter_var($first, FILTER_VALIDATE_IP)) return substr($first, 0, 45);
        }
    }
    return substr($remote, 0, 45);
}

function simdotek_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    ini_set("session.gc_maxlifetime", "28800");   // 8 jam (detik)
    ini_set("session.use_strict_mode", "1");      // tolak ID sesi buatan sendiri
    session_set_cookie_params([
        "lifetime" => 28800,
        "path"     => "/",
        "secure"   => simdotek_is_https(),
        "httponly" => true,
        "samesite" => "Lax",
    ]);
    session_start();
}
