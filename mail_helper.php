<?php
/**
 * EMAIL KE CUSTOMER saat status Work Order berubah.
 *
 * Pengirim SMTP sederhana tanpa library tambahan (STARTTLS / SSL + AUTH LOGIN).
 * Pengaturan akun ada di config/mail_config.php (contoh: mail_config.example.php, diisi IT).
 * Kalau belum diatur, email TIDAK dikirim tapi tetap dicatat (status SKIPPED) dan proses lain jalan normal.
 *
 * Setiap email dicatat di tabel email_outbox. Satu kejadian (mis. "disetujui") hanya dikirim sekali
 * per work order (kunci unik work_order_id + event_key). Email yang gagal dikirim dicoba ulang otomatis
 * (maks. 5x) lewat pemicu latar cron/auto_backup.php.
 */

if (is_file(__DIR__ . "/mail_config.php")) require_once __DIR__ . "/mail_config.php";

function mail_configured(): bool
{
    return defined("MAIL_HOST") && MAIL_HOST !== "" && defined("MAIL_FROM") && MAIL_FROM !== ""
        && !(defined("MAIL_PASS") && MAIL_PASS === "isi-password-atau-app-password");
}

function mail_ensure_table(mysqli $conn): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    $conn->query("CREATE TABLE IF NOT EXISTS email_outbox (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        work_order_id INT UNSIGNED NULL,
        event_key VARCHAR(40) NOT NULL,
        to_email VARCHAR(190) NOT NULL,
        cc_email VARCHAR(190) NULL,
        subject VARCHAR(255) NOT NULL,
        body_html MEDIUMTEXT NOT NULL,
        body_text TEXT NOT NULL,
        status ENUM('SENT','FAILED','SKIPPED') NOT NULL,
        attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
        last_error VARCHAR(255) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        sent_at DATETIME NULL,
        UNIQUE KEY uq_wo_event (work_order_id, event_key),
        KEY idx_status (status, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Buang CR/LF supaya nilai tidak bisa menyisipkan header email baru. */
function mail_clean(string $s): string
{
    return trim(str_replace(["\r", "\n"], " ", $s));
}

function mail_hdr_encode(string $s): string
{
    $s = mail_clean($s);
    return preg_match('/[^\x20-\x7E]/', $s) ? "=?UTF-8?B?" . base64_encode($s) . "?=" : $s;
}

/**
 * Kirim satu email lewat SMTP. Return null kalau berhasil, atau pesan error.
 * @param string[] $to
 * @param string[] $cc
 */
function smtp_send(array $to, array $cc, string $subject, string $html, string $text): ?string
{
    if (!mail_configured()) return "Email belum diatur (config/mail_config.php).";
    $to = array_values(array_filter(array_map("mail_clean", $to), function ($e) { return filter_var($e, FILTER_VALIDATE_EMAIL); }));
    $cc = array_values(array_filter(array_map("mail_clean", $cc), function ($e) { return filter_var($e, FILTER_VALIDATE_EMAIL); }));
    $cc = array_values(array_diff($cc, $to));
    if (!$to) return "Alamat email tujuan tidak valid.";

    $secure = defined("MAIL_SECURE") ? strtolower((string) MAIL_SECURE) : "tls";
    $port   = defined("MAIL_PORT") ? (int) MAIL_PORT : 587;
    $remote = ($secure === "ssl" ? "ssl://" : "tcp://") . MAIL_HOST . ":" . $port;
    $ctx    = stream_context_create(["ssl" => ["verify_peer" => true, "verify_peer_name" => true]]);
    $fp = @stream_socket_client($remote, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) return "Tidak bisa terhubung ke server email " . MAIL_HOST . ":" . $port . " (" . $errstr . ").";
    stream_set_timeout($fp, 20);

    $read = function () use ($fp): string {
        $data = "";
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            if (strlen($line) < 4 || $line[3] === " ") break;
        }
        return $data;
    };
    $cmd = function (?string $c, $expect, string $label = "") use ($fp, $read): string {
        if ($c !== null) fwrite($fp, $c . "\r\n");
        $r = $read();
        if (!in_array((int) substr($r, 0, 3), (array) $expect, true)) {
            throw new RuntimeException(($label !== "" ? $label : ($c === null ? "CONNECT" : strtok($c, " "))) . " ditolak server: " . trim($r));
        }
        return $r;
    };

    try {
        $cmd(null, 220);
        $me = preg_replace('/[^A-Za-z0-9.-]/', "", (string) (gethostname() ?: "simdotek")) ?: "simdotek";
        $cmd("EHLO " . $me, 250);
        if ($secure === "tls") {
            $cmd("STARTTLS", 220);
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException("Gagal mengaktifkan TLS ke server email.");
            }
            $cmd("EHLO " . $me, 250);
        }
        if (defined("MAIL_USER") && MAIL_USER !== "") {
            $cmd("AUTH LOGIN", 334);
            $cmd(base64_encode(MAIL_USER), 334, "USER");
            $cmd(base64_encode(defined("MAIL_PASS") ? MAIL_PASS : ""), 235, "PASSWORD");
        }
        $cmd("MAIL FROM:<" . mail_clean(MAIL_FROM) . ">", 250);
        foreach (array_merge($to, $cc) as $rcpt) $cmd("RCPT TO:<" . $rcpt . ">", [250, 251]);
        $cmd("DATA", 354);

        $b = "=_simdotek_" . bin2hex(random_bytes(8));
        $fromName = defined("MAIL_FROM_NAME") ? MAIL_FROM_NAME : "SIMDOTEK";
        $domain = substr(strrchr(MAIL_FROM, "@"), 1) ?: "simdotek.local";
        $msg  = "Date: " . date("r") . "\r\n";
        $msg .= "From: " . mail_hdr_encode($fromName) . " <" . mail_clean(MAIL_FROM) . ">\r\n";
        $msg .= "To: " . implode(", ", $to) . "\r\n";
        if ($cc) $msg .= "Cc: " . implode(", ", $cc) . "\r\n";
        $msg .= "Subject: " . mail_hdr_encode($subject) . "\r\n";
        $msg .= "Message-ID: <" . bin2hex(random_bytes(12)) . "@" . $domain . ">\r\n";
        $msg .= "MIME-Version: 1.0\r\n";
        $msg .= "Content-Type: multipart/alternative; boundary=\"" . $b . "\"\r\n\r\n";
        $msg .= "--" . $b . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
              . chunk_split(base64_encode($text)) . "\r\n";
        $msg .= "--" . $b . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
              . chunk_split(base64_encode($html)) . "\r\n";
        $msg .= "--" . $b . "--\r\n";
        fwrite($fp, $msg . "\r\n.\r\n");
        $cmd(null, 250, "KIRIM");
        @fwrite($fp, "QUIT\r\n");
        fclose($fp);
        return null;
    } catch (Throwable $e) {
        @fclose($fp);
        return mb_substr($e->getMessage(), 0, 250);
    }
}

/** Alamat dasar SIMDOTEK untuk link di email (MAIL_APP_URL, atau alamat server yang sedang dipakai). */
function mail_app_url(): string
{
    if (defined("MAIL_APP_URL") && MAIL_APP_URL !== "") return rtrim(MAIL_APP_URL, "/");
    $https  = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") || (($_SERVER["SERVER_PORT"] ?? "") === "443");
    $host   = $_SERVER["HTTP_HOST"] ?? "localhost";
    $script = str_replace("\\", "/", (string) ($_SERVER["SCRIPT_NAME"] ?? "/"));
    $root   = rtrim(dirname(dirname($script)), "/");   // skrip pemanggil selalu satu folder di bawah root project
    return ($https ? "https" : "http") . "://" . $host . $root;
}

/** Simpan + kirim (kalau sudah diatur). Kejadian yang sama untuk WO yang sama hanya sekali. */
function mail_queue(mysqli $conn, ?int $woId, string $eventKey, string $to, string $cc, string $subject, string $html, string $text): void
{
    try {
        mail_ensure_table($conn);
        $status = mail_configured() ? "FAILED" : "SKIPPED";   // FAILED sementara sampai benar-benar terkirim
        $err    = mail_configured() ? null : "Email belum diatur (config/mail_config.php).";
        $ccVal  = $cc !== "" ? $cc : null;
        $st = $conn->prepare("INSERT IGNORE INTO email_outbox (work_order_id, event_key, to_email, cc_email, subject, body_html, body_text, status, last_error)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $st->bind_param("issssssss", $woId, $eventKey, $to, $ccVal, $subject, $html, $text, $status, $err);
        $st->execute();
        $id = (int) $st->insert_id;
        $inserted = $st->affected_rows > 0;
        $st->close();
        if ($inserted && mail_configured()) mail_send_row($conn, $id);
    } catch (Throwable $e) { /* email gagal tidak boleh mengganggu proses utama */ }
}

function mail_send_row(mysqli $conn, int $id): bool
{
    $st = $conn->prepare("SELECT to_email, cc_email, subject, body_html, body_text FROM email_outbox WHERE id = ?");
    $st->bind_param("i", $id);
    $st->execute();
    $r = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$r) return false;
    $err = smtp_send([$r["to_email"]], $r["cc_email"] ? [$r["cc_email"]] : [], $r["subject"], $r["body_html"], $r["body_text"]);
    if ($err === null) {
        $u = $conn->prepare("UPDATE email_outbox SET status = 'SENT', attempts = attempts + 1, last_error = NULL, sent_at = NOW() WHERE id = ?");
        $u->bind_param("i", $id);
    } else {
        $u = $conn->prepare("UPDATE email_outbox SET status = 'FAILED', attempts = attempts + 1, last_error = ? WHERE id = ?");
        $u->bind_param("si", $err, $id);
    }
    $u->execute();
    $u->close();
    return $err === null;
}

/** Coba ulang email yang gagal (maks. 5x, jeda min. 10 menit, hanya 3 hari terakhir). */
function mail_retry_failed(mysqli $conn, int $limit = 10): int
{
    if (!mail_configured()) return 0;
    mail_ensure_table($conn);
    $ids = [];
    $res = $conn->query("SELECT id FROM email_outbox
                         WHERE status = 'FAILED' AND attempts < 5
                           AND created_at > (NOW() - INTERVAL 3 DAY)
                           AND COALESCE(sent_at, created_at) < (NOW() - INTERVAL 10 MINUTE)
                         ORDER BY id LIMIT " . (int) $limit);
    while ($res && ($r = $res->fetch_assoc())) $ids[] = (int) $r["id"];
    $ok = 0;
    foreach ($ids as $id) if (mail_send_row($conn, $id)) $ok++;
    return $ok;
}

/* ---------------------------------------------------------------
   ISI EMAIL STATUS WORK ORDER
--------------------------------------------------------------- */
function wo_mail_layout(string $title, string $color, string $greeting, array $rows, string $bodyHtml, string $link, string $button): string
{
    $e = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, "UTF-8"); };
    $tr = "";
    foreach ($rows as $k => $v) {
        $tr .= '<tr><td style="padding:6px 0;color:#64748b;width:150px;vertical-align:top">' . $e($k) . '</td>'
             . '<td style="padding:6px 0;color:#0f172a;font-weight:600">' . $e($v) . '</td></tr>';
    }
    return '<!doctype html><html><body style="margin:0;background:#eef3fa;font-family:Segoe UI,Arial,sans-serif">'
        . '<table width="100%" cellpadding="0" cellspacing="0" style="background:#eef3fa;padding:24px 12px"><tr><td align="center">'
        . '<table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#fff;border-radius:14px;overflow:hidden;border:1px solid #dbe4f0">'
        . '<tr><td style="background:#023E8A;padding:20px 26px;color:#fff">'
        . '<div style="font-size:18px;font-weight:700;letter-spacing:.3px">SIMDOTEK</div>'
        . '<div style="font-size:12px;opacity:.85">PT Tri Ratna Diesel Indonesia &bull; Document &amp; Drawing Management</div></td></tr>'
        . '<tr><td style="padding:24px 26px 6px">'
        . '<div style="display:inline-block;padding:6px 14px;border-radius:20px;background:' . $color . ';color:#fff;font-size:12px;font-weight:700">' . $e($title) . '</div>'
        . '<p style="font-size:14px;color:#1e293b;margin:18px 0 6px">' . $e($greeting) . '</p>'
        . '<div style="font-size:14px;color:#334155;line-height:1.6">' . $bodyHtml . '</div>'
        . '<table cellpadding="0" cellspacing="0" style="margin:16px 0;font-size:13.5px;width:100%;border-top:1px solid #eef2f7;border-bottom:1px solid #eef2f7">' . $tr . '</table>'
        . ($link !== "" ? '<p style="margin:20px 0"><a href="' . $e($link) . '" style="display:inline-block;background:#0466C8;color:#fff;text-decoration:none;padding:11px 22px;border-radius:9px;font-weight:700;font-size:14px">' . $e($button) . '</a></p>'
            . '<p style="font-size:12px;color:#64748b;margin:0 0 6px">Kalau tombol tidak bisa diklik, salin link ini ke browser:<br><span style="color:#0466C8;word-break:break-all">' . $e($link) . '</span></p>' : '')
        . '</td></tr>'
        . '<tr><td style="padding:16px 26px 22px;font-size:11.5px;color:#94a3b8;border-top:1px solid #eef2f7">'
        . 'Email ini dikirim otomatis oleh SIMDOTEK. Mohon tidak membalas email ini.<br>Simpan kode lacak Anda untuk memantau Work Order kapan saja.</td></tr>'
        . '</table></td></tr></table></body></html>';
}

/**
 * Kirim email status Work Order ke customer (requester_email, CC atasan).
 * $type: submitted | resubmitted | returned | approved | processing | finished | packing
 * $keySuffix: pembeda event yang bisa terjadi berkali-kali (packing: id PDF).
 * $extra: baris tambahan di tabel email, mis. ["Catatan dari QC" => "..."].
 */
function wo_mail(mysqli $conn, int $woId, string $type, string $note = "", string $keySuffix = "", array $extra = []): void
{
    try {
        $st = $conn->prepare("SELECT wo_number, title, nama_pemohon, requester_email, boss_email, track_code,
                                     resubmit_count, review_deadline, deadline
                              FROM work_orders WHERE id = ? LIMIT 1");
        $st->bind_param("i", $woId);
        $st->execute();
        $w = $st->get_result()->fetch_assoc();
        $st->close();
        if (!$w || !filter_var($w["requester_email"], FILTER_VALIDATE_EMAIL)) return;

        $e    = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, "UTF-8"); };
        $no   = $w["wo_number"] ?: ("#" . $woId);
        $code = $w["track_code"] ? implode("-", str_split($w["track_code"], 4)) : "";
        $link = $w["track_code"] ? mail_app_url() . "/customer-workorder.html?kode=" . rawurlencode($code) : "";
        $rev  = (int) $w["resubmit_count"];
        $hi   = "Yth. " . ($w["nama_pemohon"] ?: "Bapak/Ibu") . ",";
        $rows = ["Nomor Work Order" => $no, "Judul" => $w["title"]];
        if ($code !== "") $rows["Kode Lacak"] = $code;

        $map = [
            "submitted"   => ["Work Order Diterima", "#0466C8", "submitted:r0",
                "Work order Anda sudah kami terima dan sedang menunggu review Engineer (maksimal 24 jam). <b>Simpan kode lacak di bawah</b> untuk memantau status work order Anda."],
            "resubmitted" => ["Perbaikan Work Order Diterima", "#0466C8", "resubmitted:r" . $rev,
                "Perbaikan work order Anda (Rev." . $rev . ") sudah kami terima dan sedang menunggu review Engineer kembali."],
            "returned"    => ["Work Order Dikembalikan", "#c2410c", "returned:r" . $rev,
                "Mohon maaf, work order Anda <b>dikembalikan</b> dan perlu diperbaiki. Silakan perbaiki sesuai catatan di bawah, lalu kirim ulang melalui halaman lacak."],
            "approved"    => ["Work Order Disetujui", "#05854e", "approved",
                "Work order Anda sudah <b>disetujui Engineer</b> dan akan dibuatkan drawing penawaran oleh tim Drafter."],
            "processing"  => ["Work Order Sedang Dikerjakan", "#7c3aed", "processing",
                "Work order Anda sedang <b>dikerjakan</b> oleh tim Drafter."],
            "finished"    => ["Work Order Selesai", "#05854e", "finished",
                "Drawing penawaran untuk work order Anda sudah <b>selesai dan disetujui Engineer</b>. Tim kami akan menindaklanjuti untuk proses berikutnya."],
            "packing"     => ["Packing List Dikirim", "#0466C8", "packing:" . $keySuffix,
                "Tim QC telah mengirimkan <b>PDF Packing List</b> untuk work order Anda. Silakan buka halaman lacak untuk melihat atau mengunduhnya."],
        ];
        if (!isset($map[$type])) return;
        [$title, $color, $key, $body] = $map[$type];

        if ($note !== "") {
            $label = $type === "returned" ? "Alasan / Catatan" : ($type === "packing" ? "File" : "Catatan Engineer");
            $rows[$label] = $note;
        }
        foreach ($extra as $k => $v) { if ((string) $v !== "") $rows[$k] = (string) $v; }
        $rows["Status"] = $title;

        $button = $type === "returned" ? "Perbaiki & Kirim Ulang" : ($type === "packing" ? "Lihat Packing List" : "Lacak Work Order");
        $html = wo_mail_layout($title, $color, $hi, $rows, $body, $link, $button);
        $text = $hi . "\n\n" . strip_tags(str_replace(["<b>", "</b>"], "", $body)) . "\n\n";
        foreach ($rows as $k => $v) $text .= $k . ": " . $v . "\n";
        if ($link !== "") $text .= "\nLacak work order: " . $link . "\n";
        $text .= "\n-- \nEmail otomatis SIMDOTEK, PT Tri Ratna Diesel Indonesia. Mohon tidak membalas email ini.\n";

        $cc = (defined("MAIL_CC_BOSS") ? MAIL_CC_BOSS : true) && filter_var($w["boss_email"], FILTER_VALIDATE_EMAIL) ? $w["boss_email"] : "";
        mail_queue($conn, $woId, $key, $w["requester_email"], $cc, "[SIMDOTEK] " . $title . " - " . $no, $html, $text);
    } catch (Throwable $e) { /* abaikan: email tidak boleh menggagalkan proses work order */ }
}
