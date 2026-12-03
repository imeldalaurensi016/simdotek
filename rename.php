<?php
/**
 * Ganti nama folder di menu "Folder Drafter".
 *
 * POST:
 *   folder    = nama folder induk (level atas) saat ini
 *   path      = lokasi subfolder yang diganti namanya ("" = ganti nama folder induk itu sendiri)
 *   new_name  = nama baru (hanya nama, tanpa "/")
 *
 * Yang ikut diperbarui: semua file & subfolder di dalamnya (rel_path / folder_name + path_hash),
 * serta pintasan di project (drawing_shortcut_store) dan pintasan antar folder (drafter_folder_pintasan)
 * yang menunjuk ke / berada di folder ini.
 * File fisik di uploads/drafter_folder/ tidak disentuh (namanya acak), jadi aman.
 */
require_once __DIR__ . "/shortcut_common.php";   // common.php (df_*, $conn, $user drafter) + ss_key()
require_once __DIR__ . "/link_common.php";       // pintasan antar folder: lk_key()

if ($_SERVER["REQUEST_METHOD"] !== "POST") { df_out(false, ["message" => "Metode tidak diizinkan."], 405); }

$folderIn = df_clean_segment($_POST["folder"] ?? "");
$newName  = df_clean_segment($_POST["new_name"] ?? "");
if ($folderIn === null) { df_out(false, ["message" => "Folder tidak valid."], 400); }
if ($newName === null)  { df_out(false, ["message" => "Nama folder baru tidak valid."], 400); }

$root = df_folder_exists($conn, $folderIn);
if ($root === null) { df_out(false, ["message" => "Folder tidak ditemukan."], 404); }

$subStr = trim((string) ($_POST["path"] ?? ""));
$segs = [];
if ($subStr !== "") {
    $segs = df_split_path($subStr);
    if ($segs === null) { df_out(false, ["message" => "Lokasi subfolder tidak valid."], 400); }
}
$oldSub = implode("/", $segs);

// ===== Hitung nama lama & baru =====
if ($oldSub === "") {
    // --- ganti nama folder induk ---
    $oldLabel = $root;
    $newRoot  = $newName;
    $newSub   = "";
    if ($newRoot === $root) { df_out(true, ["folder" => $root, "path" => ""]); }
    if (mb_strtolower($newRoot, "UTF-8") !== mb_strtolower($root, "UTF-8") && df_folder_exists($conn, $newRoot) !== null) {
        df_out(false, ["message" => "Sudah ada folder bernama \"" . $newRoot . "\"."], 409);
    }
    $oldRef = $root;
    $newRef = $newRoot;
} else {
    // --- ganti nama subfolder ---
    if (df_rel_exists($conn, $root, $oldSub) !== "dir") { df_out(false, ["message" => "Subfolder tidak ditemukan."], 404); }
    $parentSegs = array_slice($segs, 0, -1);
    $parent  = implode("/", $parentSegs);
    $newRoot = $root;
    $newSub  = ($parent !== "" ? $parent . "/" : "") . $newName;
    if ($newSub === $oldSub) { df_out(true, ["folder" => $root, "path" => $oldSub]); }
    if (strlen($newSub) > 480) { df_out(false, ["message" => "Lokasi folder terlalu panjang."], 400); }
    if (mb_strtolower($newSub, "UTF-8") !== mb_strtolower($oldSub, "UTF-8")) {
        $used = df_rel_exists($conn, $root, $newSub);
        if ($used === "dir")  { df_out(false, ["message" => "Sudah ada folder bernama \"" . $newName . "\" di lokasi ini."], 409); }
        if ($used === "file") { df_out(false, ["message" => "Sudah ada file bernama \"" . $newName . "\" di lokasi ini."], 409); }
    }
    $oldRef = $root . "/" . $oldSub;
    $newRef = $root . "/" . $newSub;
}

// Ganti awalan $old -> $new pada $s (awalan dicocokkan tanpa membedakan huruf besar/kecil); null kalau $s bukan di dalam $old
function rn_swap($s, $old, $new)
{
    if (mb_strtolower($s, "UTF-8") === mb_strtolower($old, "UTF-8")) { return $new; }
    $pre = $old . "/";
    if (mb_strtolower(mb_substr($s, 0, mb_strlen($pre, "UTF-8"), "UTF-8"), "UTF-8") === mb_strtolower($pre, "UTF-8")) {
        return $new . "/" . mb_substr($s, mb_strlen($pre, "UTF-8"), null, "UTF-8");
    }
    return null;
}

try {
    $conn->begin_transaction();

    // 1) file
    if ($oldSub === "") {
        $st = $conn->prepare("SELECT id, rel_path FROM " . DF_T_FILES . " WHERE folder_name = ?");
        $st->bind_param("s", $root);
    } else {
        $like = df_like($oldSub) . "/%";
        $st = $conn->prepare("SELECT id, rel_path FROM " . DF_T_FILES . " WHERE folder_name = ? AND rel_path LIKE ? ESCAPE '|'");
        $st->bind_param("ss", $root, $like);
    }
    $st->execute();
    $res = $st->get_result();
    $fileRows = [];
    while ($r = $res->fetch_assoc()) { $fileRows[] = $r; }
    $st->close();

    $up = $conn->prepare("UPDATE " . DF_T_FILES . " SET folder_name = ?, rel_path = ?, path_hash = ? WHERE id = ?");
    foreach ($fileRows as $r) {
        $rel = $r["rel_path"];
        if ($oldSub !== "") {
            $rel = rn_swap($rel, $oldSub, $newSub);
            if ($rel === null) { continue; }
        }
        if (strlen($rel) > 495) { throw new RuntimeException("Lokasi file terlalu panjang setelah ganti nama."); }
        $hash = df_key($newRoot, $rel);
        $id = (int) $r["id"];
        $up->bind_param("sssi", $newRoot, $rel, $hash, $id);
        $up->execute();
    }
    $up->close();

    // 2) catatan folder (termasuk folder kosong)
    if ($oldSub === "") {
        $st = $conn->prepare("SELECT id, rel_path FROM " . DF_T_DIRS . " WHERE folder_name = ?");
        $st->bind_param("s", $root);
    } else {
        $like = df_like($oldSub) . "/%";
        $st = $conn->prepare("SELECT id, rel_path FROM " . DF_T_DIRS . " WHERE folder_name = ? AND (rel_path = ? OR rel_path LIKE ? ESCAPE '|')");
        $st->bind_param("sss", $root, $oldSub, $like);
    }
    $st->execute();
    $res = $st->get_result();
    $dirRows = [];
    while ($r = $res->fetch_assoc()) { $dirRows[] = $r; }
    $st->close();

    $up = $conn->prepare("UPDATE " . DF_T_DIRS . " SET folder_name = ?, rel_path = ?, path_hash = ? WHERE id = ?");
    foreach ($dirRows as $r) {
        $rel = $r["rel_path"];
        if ($oldSub !== "") {
            $rel = rn_swap($rel, $oldSub, $newSub);
            if ($rel === null) { continue; }
        }
        $hash = df_dir_key($newRoot, $rel);
        $id = (int) $r["id"];
        $up->bind_param("sssi", $newRoot, $rel, $hash, $id);
        $up->execute();
    }
    $up->close();

    // 3) pintasan di project yang menunjuk ke folder / file di dalam folder ini
    $res = $conn->query("SELECT id, store_type, store_ref, dest_folder FROM " . DF_T_STORE . "");
    $links = [];
    while ($r = $res->fetch_assoc()) { $links[] = $r; }
    $up = $conn->prepare("UPDATE " . DF_T_STORE . " SET store_ref = ?, uniq_key = ? WHERE id = ?");
    foreach ($links as $r) {
        $ref = rn_swap($r["store_ref"], $oldRef, $newRef);
        if ($ref === null) { continue; }
        $key = ss_key($r["store_type"], $ref, $r["dest_folder"]);
        $id = (int) $r["id"];
        $up->bind_param("ssi", $ref, $key, $id);
        $up->execute();
    }
    $up->close();

    // 4) pintasan antar folder: sisi asal (link_ref) dan sisi tujuan (dest_folder / dest_path)
    $res = $conn->query("SELECT id, link_type, link_ref, dest_folder, dest_path FROM " . DF_T_LINKS . "");
    $lks = [];
    while ($r = $res->fetch_assoc()) { $lks[] = $r; }
    $up = $conn->prepare("UPDATE " . DF_T_LINKS . " SET link_ref = ?, dest_folder = ?, dest_path = ?, uniq_key = ? WHERE id = ?");
    foreach ($lks as $r) {
        $ref = $r["link_ref"];
        $df  = $r["dest_folder"];
        $dp  = $r["dest_path"];
        $changed = false;

        $n = rn_swap($ref, $oldRef, $newRef);
        if ($n !== null) { $ref = $n; $changed = true; }

        $destRef = $df . ($dp !== "" ? "/" . $dp : "");
        $nd = rn_swap($destRef, $oldRef, $newRef);
        if ($nd !== null) {
            $p = strpos($nd, "/");
            if ($p === false) { $df = $nd; $dp = ""; }
            else { $df = substr($nd, 0, $p); $dp = substr($nd, $p + 1); }
            $changed = true;
        }
        if (!$changed) { continue; }

        $key = lk_key($r["link_type"], $ref, $df, $dp);
        $id = (int) $r["id"];
        $up->bind_param("ssssi", $ref, $df, $dp, $key, $id);
        $up->execute();
    }
    $up->close();

    $conn->commit();
} catch (Throwable $e) {
    @$conn->rollback();
    df_out(false, ["message" => "Gagal mengganti nama folder."], 500);
}

df_out(true, ["folder" => $newRoot, "path" => $newSub]);