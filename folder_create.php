<?php
// "Tambah Folder": membuat folder baru (boleh kosong) langsung di Drawing Aktif.
require_once __DIR__ . "/Shortcut_common.php";   // $conn, $user, sc_out(), sc_norm_folder(), sc_folder_exists(), ...

if ($_SERVER["REQUEST_METHOD"] !== "POST") { sc_out(false, ["message" => "Method tidak diperbolehkan."], 405); }
if (($user["role"] ?? "") !== "drafter") { sc_out(false, ["message" => "Hanya Drafter yang boleh membuat folder."], 403); }

$pid = (int) ($_POST["project_id"] ?? 0);
drawing_block_if_done($conn, $pid);   // Gambar Selesai = drawing terkunci
if ($pid <= 0) { sc_out(false, ["message" => "Project tidak valid."], 400); }

$name = drawing_clean_folder_name($_POST["name"] ?? "");
if ($name === null || strpos($name, "/") !== false) {
    sc_out(false, ["message" => "Nama folder tidak valid. Isi nama, tanpa tanda / atau \\."], 400);
}

$parentRaw = trim((string) ($_POST["parent"] ?? ""));
$parent = "";
if ($parentRaw !== "") {
    if (strncmp($parentRaw, "batch:", 6) === 0) { sc_out(false, ["message" => "Folder ini tidak bisa diisi subfolder."], 400); }
    $parent = (string) sc_norm_folder($parentRaw);
}
$path = $parent !== "" ? ($parent . "/" . $name) : $name;
if (mb_strlen($path) > 255) { sc_out(false, ["message" => "Nama folder terlalu panjang."], 400); }

$chk = $conn->prepare("SELECT id FROM projects WHERE id = ? LIMIT 1");
$chk->bind_param("i", $pid);
$chk->execute();
$exists = $chk->get_result()->num_rows > 0;
$chk->close();
if (!$exists) { sc_out(false, ["message" => "Project tidak ditemukan."], 404); }

if (!drawing_ensure_folder_table($conn)) {
    sc_out(false, ["message" => "Tabel folder belum ada. Jalankan sql/drawing_folders.sql di phpMyAdmin."], 500);
}
if (sc_folder_exists($conn, $pid, $path)) { sc_out(false, ["message" => "Folder \"" . $name . "\" sudah ada di sini."], 409); }

try {
    $conn->begin_transaction();
    drawing_folder_id($conn, $pid, $path, sc_user_id($user));
    $conn->commit();
} catch (Throwable $e) {
    @$conn->rollback();
    sc_out(false, ["message" => "Gagal membuat folder: " . $e->getMessage()], 500);
}
sc_out(true, ["path" => $path]);