<?php
/**
 * Daftar akun SIMDOTEK + pengecekan/penyimpanan password.
 *
 * - Password bawaan ada di simdotek_accounts() di bawah.
 * - Jika admin mengganti password lewat Panel Admin, hash-nya disimpan di
 *   tabel users (kolom password) dan menggantikan password bawaan.
 * - Untuk mengembalikan ke password bawaan: UPDATE users SET password='-' WHERE id=<id akun>;
 */

function simdotek_accounts(): array
{
    return [
        "ppic"       => ["id" => 1, "password" => "123456",    "role" => "ppic",       "name" => "Admin PPIC"],
        "drafter"    => ["id" => 2, "password" => "123456",    "role" => "drafter",    "name" => "Admin Drafter"],
        "produksi"   => ["id" => 3, "password" => "123456",    "role" => "produksi",   "name" => "Admin Produksi"],
        "electrical" => ["id" => 4, "password" => "123456",    "role" => "electrical", "name" => "Admin Electrical"],
        "qc"         => ["id" => 5, "password" => "123456",    "role" => "qc",         "name" => "Admin QC"],
        "engineer"   => ["id" => 6, "password" => "123456",    "role" => "engineer",   "name" => "Admin Engineer"],
        "warehouse"  => ["id" => 7, "password" => "123456",    "role" => "warehouse",  "name" => "Admin Warehouse"],
        // id 8 dulu akun "customer". Customer sekarang TIDAK login: kirim & lacak work order
        // lewat kode lacak di customer-workorder.html (lihat config/wo_track_helper.php).
        "admin"      => ["id" => 9, "password" => "Admin#123", "role" => "admin",      "name" => "Administrator"],
        // Production Control memakai menu & hak akses QC (satu divisi), seperti Electrical di menu Drafter
        "pc"         => ["id" => 10, "password" => "123456",   "role" => "pc",         "name" => "Admin Production Control"],
    ];
}

/* Hash password tersimpan di tabel users, atau null jika belum pernah diganti. */
function simdotek_stored_hash(mysqli $conn, int $id): ?string
{
    $st = $conn->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
    $st->bind_param("i", $id);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    $hash = (string) ($row["password"] ?? "");
    if ($hash !== "" && !empty(password_get_info($hash)["algo"])) return $hash;
    return null;
}

function simdotek_verify_password(mysqli $conn, string $username, string $password): bool
{
    $acc = simdotek_accounts()[$username] ?? null;
    if (!$acc) return false;
    $hash = simdotek_stored_hash($conn, (int) $acc["id"]);
    if ($hash !== null) return password_verify($password, $hash);
    return hash_equals($acc["password"], $password);
}

function simdotek_set_password(mysqli $conn, string $username, string $new): bool
{
    $acc = simdotek_accounts()[$username] ?? null;
    if (!$acc) return false;
    $id   = (int) $acc["id"];
    $hash = password_hash($new, PASSWORD_DEFAULT);
    $st = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
    $st->bind_param("si", $hash, $id);
    $st->execute();
    $st->close();
    // pastikan benar-benar tersimpan utuh (kolom terlalu pendek akan memotong hash)
    $saved = simdotek_stored_hash($conn, $id);
    return $saved !== null && password_verify($new, $saved);
}