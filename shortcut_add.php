<?php
require_once __DIR__ . "/Shortcut_common.php";
if ($_SERVER["REQUEST_METHOD"] !== "POST") { sc_out(false, ["message" => "Metode tidak diizinkan."], 405); }

$pid        = (int) ($_POST["project_id"] ?? 0);
drawing_block_if_done($conn, $pid);   // Gambar Selesai = drawing terkunci
$type       = $_POST["target_type"] ?? "";
$ref        = trim((string) ($_POST["target_ref"] ?? ""));
$dest       = sc_norm_folder($_POST["dest_folder"] ?? "");
$createDest = ($_POST["create_dest"] ?? "") === "1";   // dipakai saat upload: folder tujuan boleh baru (isinya hanya pintasan)

// Pintasan LINTAS PROJECT: project_id = project tempat pintasan diletakkan, target_project_id = project asal drawing.
$tp = (int) ($_POST["target_project_id"] ?? 0);
if ($tp === $pid) { $tp = 0; }                          // asal = tujuan -> pintasan biasa
$cross = $tp > 0;

if ($pid <= 0 || $ref === "" || $dest === null || !in_array($type, ["drawing", "folder"], true)) {
    sc_out(false, ["message" => "Data pintasan tidak lengkap."], 400);
}

if (!$createDest && !sc_folder_exists($conn, $pid, $dest)) {
    sc_out(false, ["message" => "Folder tujuan tidak ditemukan."], 404);
}

if ($cross && $type !== "drawing") {
    sc_out(false, ["message" => "Pintasan lintas project hanya untuk drawing."], 400);
}
if ($cross && !sc_has_cross($conn)) {
    sc_out(false, ["message" => "Kolom target_project_id belum ada. Jalankan sql/drawing_shortcut_cross_project.sql di phpMyAdmin."], 500);
}

if ($type === "drawing") {

    // Drawing asli dicari di project ASAL (lintas project) atau di project ini (pintasan biasa)
    $srcPid = $cross ? $tp : $pid;
    $hasCol = drawing_ensure_folder_column($conn);
    $st = $conn->prepare("SELECT " . ($hasCol ? "folder_name" : "NULL AS folder_name") . ", is_active FROM drawings WHERE project_id = ? AND drawing_number = ? ORDER BY is_active DESC, revision_number DESC LIMIT 1");
    $st->bind_param("is", $srcPid, $ref);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$row) { sc_out(false, ["message" => "Drawing asli tidak ditemukan."], 404); }
    if (!$cross && (string) $row["folder_name"] === $dest) {
        sc_out(false, ["message" => "Drawing ini sudah berada di folder tersebut."], 422);
    }

} else {

    $ref = sc_norm_folder($ref);
    if ($ref === null || !sc_folder_exists($conn, $pid, $ref)) { sc_out(false, ["message" => "Folder asli tidak ditemukan."], 404); }
    if ($ref === $dest) { sc_out(false, ["message" => "Pintasan tidak boleh diletakkan di folder itu sendiri."], 422); }

    // Cegah siklus. Dari folder asli, telusuri isinya (subfolder) dan pintasan folder di dalamnya.
    // Jika folder tujuan ikut terjangkau, pintasan ini akan membentuk siklus.
    $st = $conn->prepare("SELECT dest_folder, target_ref FROM drawing_shortcut_links WHERE project_id = ? AND target_type = 'folder'");
    $st->bind_param("i", $pid);
    $st->execute();
    $res = $st->get_result();
    $edges = [];
    while ($e = $res->fetch_assoc()) { $edges[] = [$e["dest_folder"], $e["target_ref"]]; }
    $st->close();

    $queue = [$ref]; $seen = [];
    while ($queue) {
        $t = array_pop($queue);
        if (isset($seen[$t])) { continue; }
        $seen[$t] = true;
        if (sc_inside($dest, $t)) {
            sc_out(false, ["message" => "Pintasan ini akan membentuk siklus antarfolder."], 422);
        }
        foreach ($edges as $e) {
            if (sc_inside($e[0], $t)) { $queue[] = $e[1]; }
        }
    }
}

$uid = sc_user_id($user);
$key = sc_key($type, $ref, $dest, $cross ? $tp : null);

try {
    if (sc_has_cross($conn)) {
        $tpv = $cross ? $tp : null;
        $st = $conn->prepare("INSERT INTO drawing_shortcut_links (project_id, target_type, target_project_id, target_ref, dest_folder, uniq_key, created_by) VALUES (?,?,?,?,?,?,?)");
        $st->bind_param("isisssi", $pid, $type, $tpv, $ref, $dest, $key, $uid);
    } else {
        $st = $conn->prepare("INSERT INTO drawing_shortcut_links (project_id, target_type, target_ref, dest_folder, uniq_key, created_by) VALUES (?,?,?,?,?,?)");
        $st->bind_param("issssi", $pid, $type, $ref, $dest, $key, $uid);
    }
    if (!$st->execute()) {
        if ($st->errno === 1062) { sc_out(false, ["message" => "Pintasan ke lokasi ini sudah ada."], 409); }
        sc_out(false, ["message" => "Gagal menyimpan pintasan."], 500);
    }
    sc_out(true, ["data" => ["id" => (int) $conn->insert_id]]);
} catch (mysqli_sql_exception $e) {
    if ((int) $e->getCode() === 1062) { sc_out(false, ["message" => "Pintasan ke lokasi ini sudah ada."], 409); }
    sc_out(false, ["message" => "Gagal menyimpan pintasan."], 500);
}