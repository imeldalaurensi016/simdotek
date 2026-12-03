<?php
// Daftar folder (termasuk folder KOSONG yang dibuat lewat "Tambah Folder") untuk Drawing Aktif.
// Dipanggil drafter-project-detail.html -> loadFolders() : GET drawing/folder_list.php?project_id=ID
require_once __DIR__ . "/Shortcut_common.php";   // $conn, $user, sc_out(), ...

if ($_SERVER["REQUEST_METHOD"] !== "GET") { sc_out(false, ["message" => "Method tidak diperbolehkan."], 405); }

$pid = trim((string) ($_GET["project_id"] ?? ""));
if ($pid === "" || !ctype_digit($pid)) { sc_out(false, ["message" => "Project tidak valid."], 400); }
$pid = (int) $pid;

// Tabel belum ada -> kembalikan list kosong (bukan error) supaya halaman tetap jalan
if (!drawing_ensure_folder_table($conn)) { sc_out(true, ["data" => []]); }

$st = $conn->prepare("SELECT id, name, path, created_at FROM drawing_folders WHERE project_id = ? ORDER BY path ASC");
if (!$st) { sc_out(false, ["message" => "Gagal menyiapkan query: " . $conn->error], 500); }
$st->bind_param("i", $pid);
$st->execute();
$res = $st->get_result();
$rows = [];
while ($r = $res->fetch_assoc()) {
    $r["id"] = (int) $r["id"];
    $rows[] = $r;
}
$st->close();
sc_out(true, ["data" => $rows]);