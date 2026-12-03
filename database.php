<?php

/**
 * Koneksi database SIMDOTEK.
 *
 * File ini TIDAK ada di dalam zip yang diupload (biasanya memang
 * sengaja tidak disertakan karena isinya kredensial rahasia).
 * Isi 4 nilai di bawah ini sesuai database kamu, lalu simpan.
 */

$DB_HOST = "localhost";
$DB_USER = "root";
$DB_PASS = "";
$DB_NAME = "simdotek";

// Zona waktu PHP disamakan dengan MySQL & Windows (WIB). Bawaan php.ini XAMPP = Europe/Berlin (selisih 6 jam).
date_default_timezone_set("Asia/Jakarta");

$conn = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);

if ($conn->connect_error) {

    http_response_code(500);
    header("Content-Type: application/json; charset=UTF-8");

    echo json_encode([
        "success" => false,
        "message" => "Koneksi database gagal: " . $conn->connect_error
    ]);

    exit;
}

$conn->set_charset("utf8mb4");
