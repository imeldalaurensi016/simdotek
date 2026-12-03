<?php
/**
 * CONTOH pengaturan email SIMDOTEK (untuk IT).
 * Salin file ini menjadi config/mail_config.php lalu isi sesuai akun email kantor.
 * Selama mail_config.php belum ada, SIMDOTEK tetap berjalan normal; email ke customer
 * hanya dicatat sebagai "belum dikirim (email belum diatur)" di Panel Admin.
 *
 * Contoh Gmail / Google Workspace : MAIL_HOST smtp.gmail.com, port 587, tls,
 *                                   MAIL_PASS = App Password (bukan password biasa).
 * Contoh Microsoft 365            : smtp.office365.com, port 587, tls.
 * Contoh server kantor            : tanyakan host, port, dan jenis enkripsinya ke IT.
 */
define("MAIL_HOST", "smtp.gmail.com");
define("MAIL_PORT", 587);
define("MAIL_SECURE", "tls");                 // "tls" (STARTTLS, port 587) | "ssl" (port 465) | "" (tanpa enkripsi)
define("MAIL_USER", "simdotek@contoh.co.id");  // akun login SMTP
define("MAIL_PASS", "isi-password-atau-app-password");
define("MAIL_FROM", "simdotek@contoh.co.id");  // alamat pengirim (biasanya sama dengan MAIL_USER)
define("MAIL_FROM_NAME", "SIMDOTEK - PT Tri Ratna Diesel Indonesia");

// Alamat SIMDOTEK yang bisa dibuka customer dari internet, untuk link "Lacak Work Order" di email.
// Kosongkan untuk memakai alamat yang sedang dipakai server (cocok kalau sudah memakai domain asli).
define("MAIL_APP_URL", "");                   // mis. "https://simdotek.triratnadiesel.co.id"

define("MAIL_CC_BOSS", true);                 // tembusan (CC) ke email atasan yang diisi di work order
