<?php
require_once __DIR__ . "/common.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") { df_out(false, ["message" => "Metode tidak diizinkan."], 405); }

$uid = df_user_id($user);
$hasName = trim((string) ($_POST["name"] ?? "")) !== "";

// Mode 1: folder baru di level atas -> hanya folder_name (nama folder baru)
if (!$hasName) {
    $name = df_clean_segment($_POST["folder_name"] ?? "");
    if ($name === null) { df_out(false, ["message" => "Nama folder tidak valid."], 400); }
    if (df_folder_exists($conn, $name) !== null) { df_out(false, ["message" => "Folder dengan nama itu sudah ada."], 409); }
    df_add_dirs($conn, $name, [""], $uid);
    df_out(true, ["folder" => $name, "path" => ""]);
}

// Mode 2: subfolder -> folder_name (folder induk), path (lokasi saat ini, boleh kosong), name (nama subfolder baru)
$root = df_folder_exists($conn, df_clean_segment($_POST["folder_name"] ?? "") ?? "");
if ($root === null) { df_out(false, ["message" => "Folder induk tidak ditemukan."], 404); }

$name = df_clean_segment($_POST["name"]);
if ($name === null) { df_out(false, ["message" => "Nama folder tidak valid."], 400); }

$parentSegs = [];
$parentStr = trim((string) ($_POST["path"] ?? ""));
if ($parentStr !== "") {
    $parentSegs = df_split_path($parentStr);
    if ($parentSegs === null) { df_out(false, ["message" => "Lokasi folder tidak valid."], 400); }
}
if (count($parentSegs) >= 11) { df_out(false, ["message" => "Folder terlalu dalam."], 400); }

$parent = implode("/", $parentSegs);
$rel = ($parent !== "" ? $parent . "/" : "") . $name;
if (strlen($rel) > 480) { df_out(false, ["message" => "Lokasi folder terlalu panjang."], 400); }

$used = df_rel_exists($conn, $root, $rel);
if ($used === "dir")  { df_out(false, ["message" => "Folder dengan nama itu sudah ada di lokasi ini."], 409); }
if ($used === "file") { df_out(false, ["message" => "Sudah ada file dengan nama itu di lokasi ini."], 409); }

// catat folder baru beserta induk-induknya
$segs = explode("/", $rel);
$rels = [""];
for ($i = 1; $i <= count($segs); $i++) { $rels[] = implode("/", array_slice($segs, 0, $i)); }
df_add_dirs($conn, $root, $rels, $uid);

df_out(true, ["folder" => $root, "path" => $rel]);