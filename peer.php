<?php

/**
 * Pintasan dari folder DIVISI LAIN di detail project (BACA-SAJA).
 * Drafter melihat pintasan Folder Electrical, Electrical melihat pintasan Folder Drafter,
 * di project yang sama. Tidak bisa ditambah / diubah / dihapus dari sini.
 *
 * Akses DIBATASI pada pintasan: file hanya dikirim kalau termasuk pintasan yang dipasang
 * di project itu (pintasan file = file itu saja, pintasan folder = isi folder itu saja).
 * Folder divisi lain tetap tidak bisa dijelajahi bebas.
 *
 *   GET peer.php?action=list&project_id=P                    -> daftar pintasan divisi lain + info file/folder
 *   GET peer.php?action=folder&project_id=P&sid=S            -> isi folder untuk pintasan folder S
 *   GET peer.php?action=file&project_id=P&sid=S&id=F[&download=1] -> file F (dengan Control Copy seperti file.php?cc=1)
 */

require_once __DIR__ . "/common.php";   // $conn, $user, DF_SPACE, df_*

$peer   = DF_SPACE === "electrical" ? "drafter" : "electrical";
$P      = [
    "files" => $peer . "_folder_files",
    "store" => $peer === "electrical" ? "electrical_shortcut_store" : "drawing_shortcut_store",
    "dir"   => __DIR__ . "/../uploads/" . $peer . "_folder/",
    "label" => $peer === "electrical" ? "Folder Electrical" : "Folder Drafter",
];

$action = (string) ($_GET["action"] ?? "list");
$pid    = (string) ($_GET["project_id"] ?? "");
if ($pid === "" || !ctype_digit($pid)) { df_out(false, ["message" => "Project tidak valid."], 400); }
$pid = (int) $pid;

/** "Folder/Sub/file.ext" -> [folder, rel, segs] */
function pe_split($ref)
{
    $segs = df_split_path($ref);
    return $segs === null ? null : [$segs[0], implode("/", array_slice($segs, 1)), $segs];
}

/** Satu pintasan divisi lain di project ini; null kalau tidak ada / tabel belum ada. */
function pe_shortcut($conn, $P, $pid, $sid)
{
    try {
        $st = $conn->prepare("SELECT id, store_type, store_ref, dest_folder, created_at FROM " . $P["store"] . " WHERE id = ? AND project_id = ? LIMIT 1");
        $st->bind_param("ii", $sid, $pid);
        $st->execute();
        $r = $st->get_result()->fetch_assoc();
        $st->close();
        return $r ?: null;
    } catch (Throwable $e) { return null; }
}

function pe_file_url($pid, $sid, $fid)
{
    return "drafter_folder/peer.php?action=file&project_id=" . $pid . "&sid=" . $sid . "&id=" . $fid;
}

/* ---------- daftar pintasan divisi lain ---------- */
if ($action === "list") {
    $rows = [];
    try {
        $st = $conn->prepare("SELECT id, store_type, store_ref, dest_folder, created_at FROM " . $P["store"] . " WHERE project_id = ? ORDER BY created_at ASC, id ASC");
        $st->bind_param("i", $pid);
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) { $rows[] = $r; }
        $st->close();
    } catch (Throwable $e) { df_out(true, ["data" => [], "label" => $P["label"]]); }   // divisi lain belum pernah memakai pintasan

    foreach ($rows as &$r) {
        $r["id"]   = (int) $r["id"];
        $r["info"] = null;
        $parts = pe_split($r["store_ref"]);
        if ($parts === null) { continue; }
        list($folder, $rel, $segs) = $parts;
        try {
            if ($r["store_type"] === "file") {
                if ($rel === "") { continue; }
                $key = df_key($folder, $rel);
                $st = $conn->prepare("SELECT f.id, f.folder_name, f.rel_path, f.file_name, f.ext, f.size_bytes, f.uploaded_at, u.name AS uploaded_by_name
                                      FROM " . $P["files"] . " f LEFT JOIN users u ON u.id = f.uploaded_by WHERE f.path_hash = ? LIMIT 1");
                $st->bind_param("s", $key);
                $st->execute();
                $f = $st->get_result()->fetch_assoc();
                $st->close();
                if ($f) {
                    $r["info"] = [
                        "id" => (int) $f["id"], "folder_name" => $f["folder_name"], "rel_path" => $f["rel_path"],
                        "file_name" => $f["file_name"], "ext" => $f["ext"], "size_bytes" => (int) $f["size_bytes"],
                        "uploaded_at" => $f["uploaded_at"], "uploaded_by_name" => $f["uploaded_by_name"],
                        "url" => pe_file_url($pid, $r["id"], (int) $f["id"]),
                    ];
                }
            } else {
                if ($rel === "") {
                    $st = $conn->prepare("SELECT MAX(folder_name) AS folder_name, COUNT(*) AS n, SUM(size_bytes) AS s FROM " . $P["files"] . " WHERE folder_name = ?");
                    $st->bind_param("s", $folder);
                } else {
                    $like = df_like($rel) . "/%";
                    $st = $conn->prepare("SELECT MAX(folder_name) AS folder_name, COUNT(*) AS n, SUM(size_bytes) AS s FROM " . $P["files"] . " WHERE folder_name = ? AND rel_path LIKE ? ESCAPE '|'");
                    $st->bind_param("ss", $folder, $like);
                }
                $st->execute();
                $i = $st->get_result()->fetch_assoc();
                $st->close();
                if ($i && (int) $i["n"] > 0) {
                    $r["info"] = ["folder_name" => $i["folder_name"], "path" => $rel, "name" => end($segs),
                                  "file_count" => (int) $i["n"], "total_size" => (int) $i["s"]];
                }
            }
        } catch (Throwable $e) { /* tabel divisi lain belum ada: tampil sebagai "tidak tersedia" */ }
    }
    unset($r);
    df_out(true, ["data" => $rows, "label" => $P["label"]]);
}

$sid = (int) ($_GET["sid"] ?? 0);
$sc  = $sid > 0 ? pe_shortcut($conn, $P, $pid, $sid) : null;
if (!$sc) { df_out(false, ["message" => "Pintasan tidak ditemukan."], 404); }
$parts = pe_split($sc["store_ref"]);
if ($parts === null) { df_out(false, ["message" => "Pintasan tidak valid."], 404); }
list($scFolder, $scRel) = $parts;

/* ---------- isi folder (hanya untuk pintasan folder) ---------- */
if ($action === "folder") {
    if ($sc["store_type"] !== "folder") { df_out(false, ["message" => "Bukan pintasan folder."], 400); }
    $rows = [];
    try {
        if ($scRel === "") {
            $st = $conn->prepare("SELECT f.id, f.rel_path, f.file_name, f.ext, f.size_bytes, f.uploaded_at, u.name AS uploaded_by_name
                                  FROM " . $P["files"] . " f LEFT JOIN users u ON u.id = f.uploaded_by
                                  WHERE f.folder_name = ? ORDER BY f.rel_path ASC");
            $st->bind_param("s", $scFolder);
        } else {
            $like = df_like($scRel) . "/%";
            $st = $conn->prepare("SELECT f.id, f.rel_path, f.file_name, f.ext, f.size_bytes, f.uploaded_at, u.name AS uploaded_by_name
                                  FROM " . $P["files"] . " f LEFT JOIN users u ON u.id = f.uploaded_by
                                  WHERE f.folder_name = ? AND f.rel_path LIKE ? ESCAPE '|' ORDER BY f.rel_path ASC");
            $st->bind_param("ss", $scFolder, $like);
        }
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) {
            $r["id"] = (int) $r["id"];
            $r["size_bytes"] = (int) $r["size_bytes"];
            $r["url"] = pe_file_url($pid, $sid, $r["id"]);
            $rows[] = $r;
        }
        $st->close();
    } catch (Throwable $e) { $rows = []; }
    df_out(true, ["data" => $rows]);
}

/* ---------- kirim 1 file (harus termasuk pintasan ini) ---------- */
if ($action === "file") {
    $fid = (int) ($_GET["id"] ?? 0);
    $f = null;
    try {
        $st = $conn->prepare("SELECT folder_name, rel_path, path_hash, file_name, stored_name, ext, uploaded_at FROM " . $P["files"] . " WHERE id = ? LIMIT 1");
        $st->bind_param("i", $fid);
        $st->execute();
        $f = $st->get_result()->fetch_assoc();
        $st->close();
    } catch (Throwable $e) { $f = null; }
    if (!$f) { df_out(false, ["message" => "File tidak ditemukan."], 404); }

    if ($sc["store_type"] === "file") {
        $ok = hash_equals(df_key($scFolder, $scRel), (string) $f["path_hash"]);
    } else {
        $ok = mb_strtolower($f["folder_name"], "UTF-8") === mb_strtolower($scFolder, "UTF-8")
           && ($scRel === "" || mb_stripos($f["rel_path"], $scRel . "/", 0, "UTF-8") === 0);
    }
    if (!$ok) { df_out(false, ["message" => "File tidak termasuk pintasan ini."], 404); }

    $path = preg_match('/^[a-f0-9]{16}\.[a-z0-9]{1,8}$/', (string) $f["stored_name"]) ? $P["dir"] . $f["stored_name"] : null;
    if (!$path || !is_file($path)) { df_out(false, ["message" => "File fisik tidak ditemukan di server."], 404); }

    $types    = ["pdf" => "application/pdf", "jpg" => "image/jpeg", "jpeg" => "image/jpeg", "png" => "image/png"];
    $inlineOk = isset($types[$f["ext"]]);
    $download = ($_GET["download"] ?? "") === "1" || !$inlineOk;
    $mime     = $inlineOk ? $types[$f["ext"]] : "application/octet-stream";

    session_write_close();

    // sama dengan pintasan Folder Drafter biasa: dibuka dari detail project = Control Copy
    // (PDF/JPG/PNG/DXF dicap isinya; semua jenis file diberi nama bertanda control copy)
    require_once __DIR__ . "/../config/control_copy.php";
    $ccRow   = ["revision_number" => 0, "uploaded_at" => $f["uploaded_at"]];
    $stamped = control_copy_apply($path, $f["ext"], $ccRow);
    $dlName  = control_copy_filename($ccRow, (string) pathinfo($f["file_name"], PATHINFO_FILENAME), (string) $f["ext"]);

    header("Content-Type: " . $mime);
    header("X-Content-Type-Options: nosniff");
    header("Content-Length: " . ($stamped !== null ? strlen($stamped) : filesize($path)));
    header("Content-Disposition: " . ($download ? "attachment" : "inline") . "; filename*=UTF-8''" . rawurlencode($dlName));
    if ($stamped !== null) { echo $stamped; } else { readfile($path); }
    exit;
}

df_out(false, ["message" => "Aksi tidak dikenal."], 400);
