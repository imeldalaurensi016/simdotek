<?php
require_once __DIR__ . "/link_common.php";
if ($_SERVER["REQUEST_METHOD"] !== "POST") { df_out(false, ["message" => "Metode tidak diizinkan."], 405); }

$id = (int) ($_POST["id"] ?? 0);
if ($id <= 0) { df_out(false, ["message" => "Data tidak valid."], 400); }

// hanya menghapus baris pintasan; file / folder asli tidak disentuh
$st = $conn->prepare("DELETE FROM " . DF_T_LINKS . " WHERE id = ?");
$st->bind_param("i", $id);
$st->execute();
$n = $st->affected_rows;
$st->close();
df_out(true, ["deleted" => $n]);