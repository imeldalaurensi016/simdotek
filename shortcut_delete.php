<?php
require_once __DIR__ . "/Shortcut_common.php";
if ($_SERVER["REQUEST_METHOD"] !== "POST") { sc_out(false, ["message" => "Metode tidak diizinkan."], 405); }

$pid = (int) ($_POST["project_id"] ?? 0);
drawing_block_if_done($conn, $pid);   // Gambar Selesai = drawing terkunci
$id  = (int) ($_POST["id"] ?? 0);
if ($pid <= 0 || $id <= 0) { sc_out(false, ["message" => "Data tidak valid."], 400); }

// hanya menghapus baris pintasan; file / folder asli tidak disentuh
$st = $conn->prepare("DELETE FROM drawing_shortcut_links WHERE id = ? AND project_id = ?");
$st->bind_param("ii", $id, $pid);
$st->execute();
$n = $st->affected_rows;
$st->close();
sc_out(true, ["deleted" => $n]);