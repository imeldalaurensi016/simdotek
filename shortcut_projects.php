<?php
require_once __DIR__ . "/shortcut_common.php";
if ($_SERVER["REQUEST_METHOD"] !== "GET") { df_out(false, ["message" => "Metode tidak diizinkan."], 405); }

// Daftar project untuk dipilih sebagai tujuan pintasan
try {
    $res = $conn->query("SELECT id, po_number, project_name FROM projects ORDER BY id DESC");
    $rows = [];
    while ($r = $res->fetch_assoc()) {
        $rows[] = ["id" => (int) $r["id"], "po_number" => $r["po_number"], "project_name" => $r["project_name"]];
    }
    df_out(true, ["data" => $rows]);
} catch (Throwable $e) {
    df_out(false, ["message" => "Gagal membaca daftar project."], 500);
}