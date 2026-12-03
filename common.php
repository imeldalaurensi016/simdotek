<?php

/**
 * Bagian bersama endpoint "Komentar Drawing Project".
 *
 * Engineer menulis komentar / koreksi / permintaan revisi pada drawing project milik Drafter.
 * Drafter (termasuk Electrical, yang memakai sesi role "drafter") membaca dan MEMBALAS komentar itu.
 * PPIC tidak ikut: komentar revisi hanya urusan Engineer dan Drafter.
 *
 *   list.php    GET  project_id                          : engineer, drafter
 *   add.php     POST project_id, drawing_number, comment : engineer (komentar), drafter (balasan)
 *   delete.php  POST id                                  : engineer, drafter (hanya miliknya sendiri)
 *
 * created_by_role: "engineer" = komentar revisi (dihitung "perlu revisi"),
 *                  "drafter" / "electrical" = balasan (tidak dihitung "perlu revisi").
 *
 * Tabel drawing_comments dibuat otomatis (tidak perlu SQL manual). Tabel drawings TIDAK diubah.
 * Komentar menyimpan nomor revisi drawing saat komentar ditulis, jadi Drafter bisa melihat
 * mana komentar yang masih perlu dikerjakan dan mana yang sudah dilewati revisi baru.
 */

require_once __DIR__ . "/../config/database.php";        // $conn (mysqli)
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/../config/notification_helper.php";

const DC_MAX_LEN = 1000;

function dc_out($ok, $extra = [], $code = 200)
{
    http_response_code($code);
    header("Content-Type: application/json; charset=UTF-8");
    echo json_encode(array_merge(["success" => $ok], $extra), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function dc_ensure_table($conn)
{
    static $done = false;
    if ($done) { return; }
    try {
        $conn->query("CREATE TABLE IF NOT EXISTS drawing_comments (
            id              INT AUTO_INCREMENT PRIMARY KEY,
            project_id      INT NOT NULL,
            drawing_number  VARCHAR(190) NOT NULL,
            revision_number INT NULL,
            comment         TEXT NOT NULL,
            created_by      INT NOT NULL,
            created_by_name VARCHAR(150) NULL,
            created_by_role VARCHAR(30)  NULL,
            created_at      DATETIME DEFAULT CURRENT_TIMESTAMP,
            KEY idx_dc_project (project_id, drawing_number(100))
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) { /* sudah ada / tidak boleh CREATE: query berikutnya yang melaporkan */ }
    $done = true;
}

dc_ensure_table($conn);