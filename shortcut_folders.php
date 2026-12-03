<?php
require_once __DIR__ . "/shortcut_common.php";
if ($_SERVER["REQUEST_METHOD"] !== "GET") { df_out(false, ["message" => "Metode tidak diizinkan."], 405); }

$pid = trim((string) ($_GET["project_id"] ?? ""));
if ($pid === "" || !ctype_digit($pid)) { df_out(false, ["message" => "Project tidak valid."], 400); }
$pid = (int) $pid;

// Daftar folder tujuan di sebuah project (urut seperti pohon): folder berisi drawing, folder kosong,
// dan folder yang pernah dipakai sebagai tujuan pintasan. Subfolder otomatis membawa induknya.
$paths = [];
$add = function ($p) use (&$paths) {
    $p = drawing_clean_folder_name($p);
    if ($p === null || strncmp($p, "batch:", 6) === 0) { return; }
    $segs = explode("/", $p);
    for ($i = 1; $i <= count($segs); $i++) { $paths[implode("/", array_slice($segs, 0, $i))] = true; }
};

try {
    if (drawing_ensure_folder_column($conn)) {
        $st = $conn->prepare("SELECT DISTINCT folder_name FROM drawings WHERE project_id = ? AND folder_name IS NOT NULL AND folder_name <> ''");
        $st->bind_param("i", $pid);
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) { $add($r["folder_name"]); }
        $st->close();
    }

    $t = $conn->query("SHOW TABLES LIKE 'drawing_folders'");
    if ($t && $t->num_rows > 0) {
        $st = $conn->prepare("SELECT path FROM drawing_folders WHERE project_id = ?");
        $st->bind_param("i", $pid);
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) { $add($r["path"]); }
        $st->close();
    }

    foreach (["drawing_shortcut_links", DF_T_STORE] as $tbl) {
        $st = $conn->prepare("SELECT DISTINCT dest_folder FROM $tbl WHERE project_id = ?");
        $st->bind_param("i", $pid);
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) { $add($r["dest_folder"]); }
        $st->close();
    }
} catch (Throwable $e) {
    df_out(false, ["message" => "Gagal membaca folder project."], 500);
}

$list = array_keys($paths);
usort($list, function ($a, $b) {
    $x = explode("/", $a); $y = explode("/", $b);
    $n = min(count($x), count($y));
    for ($i = 0; $i < $n; $i++) {
        $c = strnatcasecmp($x[$i], $y[$i]);
        if ($c !== 0) { return $c; }
    }
    return count($x) - count($y);
});

$out = [];
foreach ($list as $p) {
    $segs = explode("/", $p);
    $out[] = ["path" => $p, "name" => end($segs), "depth" => count($segs) - 1];
}
df_out(true, ["data" => $out]);