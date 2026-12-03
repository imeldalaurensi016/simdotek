<?php

/**
 * Helper upload file bersama untuk modul time_schedule, kok, nesting,
 * dan drawing. Semua modul itu punya pola yang sama: terima 1 file,
 * validasi ekstensi & ukuran, simpan ke folder uploads/<modul>/,
 * lalu balikin nama file unik yang dipakai untuk disimpan di kolom
 * file_path / pdf_path / dwg_path.
 */

// Ukuran maksimal upload (10 MB). Ubah di sini kalau perlu.
define("MAX_UPLOAD_SIZE", 300 * 1024 * 1024);

/**
 * Simpan file yang diupload ke folder tujuan.
 *
 * @param array  $file        Salah satu elemen dari $_FILES
 * @param string $subfolder   Nama folder di dalam /uploads (mis. "kok")
 * @param array  $allowedExt  Daftar ekstensi yang diizinkan, huruf kecil
 *
 * @return array ["success" => bool, "message" => string, "path" => string, "original_name" => string]
 */
function handle_file_upload(array $file, string $subfolder, array $allowedExt): array
{
    if (!isset($file) || $file["error"] === UPLOAD_ERR_NO_FILE) {

        return [
            "success" => false,
            "message" => "File wajib diupload."
        ];
    }

    if ($file["error"] !== UPLOAD_ERR_OK) {

        return [
            "success" => false,
            "message" => "Upload file gagal (kode error: " . $file["error"] . ")."
        ];
    }

    if ($file["size"] > MAX_UPLOAD_SIZE) {

        return [
            "success" => false,
            "message" => "Ukuran file melebihi batas maksimal 200 MB."
        ];
    }

    $originalName = $file["name"];
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

    if (!in_array($ext, $allowedExt, true)) {

        return [
            "success" => false,
            "message" => "Format file tidak didukung. Format yang diizinkan: "
                . strtoupper(implode(", ", $allowedExt))
        ];
    }

    $targetDir = __DIR__ . "/../uploads/" . $subfolder . "/";

    if (!is_dir($targetDir)) {

        mkdir($targetDir, 0775, true);
    }

    $safeBase = preg_replace("/[^A-Za-z0-9_-]/", "_", pathinfo($originalName, PATHINFO_FILENAME));
    $uniqueName = $safeBase . "_" . date("YmdHis") . "_" . bin2hex(random_bytes(3)) . "." . $ext;

    $targetPath = $targetDir . $uniqueName;

    if (!move_uploaded_file($file["tmp_name"], $targetPath)) {

        return [
            "success" => false,
            "message" => "Gagal menyimpan file ke server."
        ];
    }

    return [
        "success" => true,
        "message" => "File berhasil diupload.",
        "path" => "uploads/" . $subfolder . "/" . $uniqueName,
        "original_name" => $originalName
    ];
}