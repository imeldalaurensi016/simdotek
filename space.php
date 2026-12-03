<?php

/**
 * Ruang folder yang sedang dipakai: "drafter" (Folder Drafter) atau "electrical" (Folder Electrical).
 *   GET                      -> {space, can_switch}
 *   POST space=drafter|electrical -> khusus Admin (berperan Drafter): pindah ruang, disimpan di sesi.
 * Akun Drafter & Electrical tidak bisa berpindah: ruangnya selalu sesuai akun (lihat common.php).
 */

require_once __DIR__ . "/common.php";   // $user, DF_SPACE

$isAdmin = ($user["division"] ?? "") === "admin";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!$isAdmin) { df_out(false, ["message" => "Hanya Admin yang dapat berpindah folder."], 403); }
    $want = ($_POST["space"] ?? "") === "electrical" ? "electrical" : "drafter";
    $_SESSION["df_space"] = $want;
    df_out(true, ["space" => $want, "can_switch" => true]);
}

df_out(true, ["space" => DF_SPACE, "can_switch" => $isAdmin]);
