<?php
// "Ganti nama folder": semua drawing, subfolder, dan pintasan di dalamnya ikut mengikuti nama baru.
require_once __DIR__ . "/Shortcut_common.php";   // $conn, $user, sc_out(), sc_inside(), sc_key(), sc_like(), ...

if ($_SERVER["REQUEST_METHOD"] !== "POST") { sc_out(false, ["message" => "Method tidak diperbolehkan."], 405); }
if (($user["role"] ?? "") !== "drafter") { sc_out(false, ["message" => "Hanya Drafter yang boleh mengganti nama folder."], 403); }

$pid = (int) ($_POST["project_id"] ?? 0);
drawing_block_if_done($conn, $pid);   // Gambar Selesai = drawing terkunci
if ($pid <= 0) { sc_out(false, ["message" => "Project tidak valid."], 400); }

$old = sc_norm_folder($_POST["path"] ?? "");
if ($old === null || strncmp($old, "batch:", 6) === 0) { sc_out(false, ["message" => "Folder ini tidak bisa diganti namanya."], 400); }

$newName = drawing_clean_folder_name($_POST["new_name"] ?? "");
if ($newName === null || strpos($newName, "/") !== false) {
    sc_out(false, ["message" => "Nama folder tidak valid. Isi nama, tanpa tanda / atau \\."], 400);
}

$i = strrpos($old, "/");
$parent = $i === false ? "" : substr($old, 0, $i);
$new = $parent !== "" ? ($parent . "/" . $newName) : $newName;
if (mb_strlen($new) > 255) { sc_out(false, ["message" => "Nama folder terlalu panjang."], 400); }
if ($new === $old) { sc_out(true, ["path" => $new]); }

// Bentrok dengan folder lain? (ganti huruf besar/kecil saja tetap boleh)
if (mb_strtolower($new) !== mb_strtolower($old) && sc_folder_exists($conn, $pid, $new)) {
    sc_out(false, ["message" => "Sudah ada folder bernama \"" . $newName . "\" di sini."], 409);
}

$hasFolderTbl = drawing_ensure_folder_table($conn);
$start = mb_strlen($old) + 1;
$like  = sc_like($old) . "/%";

try {
    $conn->begin_transaction();

    // 1) drawing
    $st = $conn->prepare("UPDATE drawings SET folder_name = CONCAT(?, SUBSTRING(folder_name, ?))
                          WHERE project_id = ? AND (folder_name = ? OR folder_name LIKE ? ESCAPE '|')");
    $st->bind_param("siiss", $new, $start, $pid, $old, $like);
    $st->execute();
    $st->close();

    // 2) tabel folder (nama folder ini + path semua subfolder)
    if ($hasFolderTbl) {
        $st = $conn->prepare("UPDATE drawing_folders SET name = IF(path = ?, ?, name), path = CONCAT(?, SUBSTRING(path, ?))
                              WHERE project_id = ? AND (path = ? OR path LIKE ? ESCAPE '|')");
        $st->bind_param("sssiiss", $old, $newName, $new, $start, $pid, $old, $like);
        $st->execute();
        $st->close();
    }

    // 3) pintasan yang menunjuk / berada di folder ini
    $st = $conn->prepare("SELECT id, target_type, target_ref, dest_folder FROM drawing_shortcut_links WHERE project_id = ?");
    $st->bind_param("i", $pid);
    $st->execute();
    $res = $st->get_result();
    $links = [];
    while ($r = $res->fetch_assoc()) { $links[] = $r; }
    $st->close();

    foreach ($links as $r) {
        $ref  = $r["target_ref"];
        $dest = $r["dest_folder"];
        if ($r["target_type"] === "folder" && sc_inside($ref, $old)) { $ref = $new . substr($ref, strlen($old)); }
        if (sc_inside($dest, $old)) { $dest = $new . substr($dest, strlen($old)); }
        if ($ref === $r["target_ref"] && $dest === $r["dest_folder"]) { continue; }
        $key = sc_key($r["target_type"], $ref, $dest);
        $u = $conn->prepare("UPDATE drawing_shortcut_links SET target_ref = ?, dest_folder = ?, uniq_key = ? WHERE id = ?");
        $id = (int) $r["id"];
        $u->bind_param("sssi", $ref, $dest, $key, $id);
        $u->execute();
        $u->close();
    }

    $conn->commit();
} catch (Throwable $e) {
    @$conn->rollback();
    sc_out(false, ["message" => "Gagal mengganti nama folder: " . $e->getMessage()], 500);
}
sc_out(true, ["path" => $new]);