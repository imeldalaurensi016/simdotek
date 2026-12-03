<?php
/**
 * Tambah pintasan ke folder yang sedang dibuka.
 * POST:
 *   dest_folder = folder induk tujuan
 *   dest_path   = subfolder tujuan ("" = folder induknya)
 *   items       = JSON: [{"type":"file"|"folder","ref":"Folder/Sub/file.ext"}, ...]
 */
require_once __DIR__ . "/link_common.php";
if ($_SERVER["REQUEST_METHOD"] !== "POST") { df_out(false, ["message" => "Metode tidak diizinkan."], 405); }

$destIn  = df_clean_segment($_POST["dest_folder"] ?? "");
$destStr = trim((string) ($_POST["dest_path"] ?? ""));
$items   = json_decode((string) ($_POST["items"] ?? "[]"), true);

if ($destIn === null || !is_array($items) || count($items) === 0) {
    df_out(false, ["message" => "Data pintasan tidak lengkap."], 400);
}
if (count($items) > 200) { df_out(false, ["message" => "Terlalu banyak pintasan sekaligus (maksimal 200)."], 400); }

// Folder tujuan harus ada
$destRoot = df_folder_exists($conn, $destIn);
if ($destRoot === null) { df_out(false, ["message" => "Folder tujuan tidak ditemukan."], 404); }

$destSegs = [];
if ($destStr !== "") {
    $destSegs = df_split_path($destStr);
    if ($destSegs === null) { df_out(false, ["message" => "Lokasi folder tujuan tidak valid."], 400); }
}
$destPath = implode("/", $destSegs);
if ($destPath !== "" && df_rel_exists($conn, $destRoot, $destPath) !== "dir") {
    df_out(false, ["message" => "Subfolder tujuan tidak ditemukan."], 404);
}
$destFull = mb_strtolower($destRoot . ($destPath !== "" ? "/" . $destPath : ""), "UTF-8");

$uid     = df_user_id($user);
$added   = 0;
$skipped = [];

foreach ($items as $it) {
    $type = is_array($it) ? (string) ($it["type"] ?? "") : "";
    $ref  = is_array($it) ? trim((string) ($it["ref"] ?? "")) : "";
    if ($ref === "" || !in_array($type, ["file", "folder"], true)) {
        $skipped[] = ["ref" => $ref, "reason" => "Data tidak lengkap."]; continue;
    }

    $parts = lk_split_ref($ref);
    if ($parts === null) { $skipped[] = ["ref" => $ref, "reason" => "Lokasi tidak valid."]; continue; }
    list($folder, $rel, $segs) = $parts;

    if ($type === "file") {
        if ($rel === "") { $skipped[] = ["ref" => $ref, "reason" => "Lokasi file tidak valid."]; continue; }
        $f = lk_find_file($conn, $folder, $rel);
        if (!$f) { $skipped[] = ["ref" => $ref, "reason" => "File asli tidak ditemukan."]; continue; }
        $ref = $f["folder_name"] . "/" . $f["rel_path"];

        // File yang sudah berada di folder tujuan tidak perlu dipintas
        $parentSegs = df_split_path($ref);
        $parent = mb_strtolower(implode("/", array_slice($parentSegs, 0, -1)), "UTF-8");
        if ($parent === $destFull) { $skipped[] = ["ref" => $ref, "reason" => "File ini sudah ada di folder ini."]; continue; }
    } else {
        $info = lk_folder_info($conn, $folder, $rel);
        if (!$info) { $skipped[] = ["ref" => $ref, "reason" => "Folder asli tidak ditemukan."]; continue; }
        $ref = $info["folder_name"] . ($rel !== "" ? "/" . $rel : "");

        $refLow = mb_strtolower($ref, "UTF-8");
        // Folder tidak boleh dipintas ke dirinya sendiri atau ke dalam isinya (berputar-putar)
        if ($destFull === $refLow || strpos($destFull . "/", $refLow . "/") === 0) {
            $skipped[] = ["ref" => $ref, "reason" => "Tidak bisa dipintas ke folder itu sendiri atau ke dalam isinya."]; continue;
        }
        // Folder yang sudah langsung berada di folder tujuan tidak perlu dipintas
        $rs = df_split_path($ref);
        if ($rs !== null && mb_strtolower(implode("/", array_slice($rs, 0, -1)), "UTF-8") === $destFull) {
            $skipped[] = ["ref" => $ref, "reason" => "Folder ini sudah ada di folder ini."]; continue;
        }
    }

    $key = lk_key($type, $ref, $destRoot, $destPath);
    $errno = 0;
    $errmsg = "";
    try {
        $st = $conn->prepare("INSERT INTO " . DF_T_LINKS . " (dest_folder, dest_path, link_type, link_ref, uniq_key, created_by) VALUES (?,?,?,?,?,?)");
        $st->bind_param("sssssi", $destRoot, $destPath, $type, $ref, $key, $uid);
        $ok = $st->execute();
        if (!$ok) { $errno = (int) $st->errno; $errmsg = (string) $st->error; }
        $st->close();
    } catch (mysqli_sql_exception $e) {
        $errno = (int) $e->getCode();
        $errmsg = $e->getMessage();
        $ok = false;
    } catch (Throwable $e) {
        $errno = -1;
        $errmsg = $e->getMessage();
        $ok = false;
    }

    if ($ok) { $added++; continue; }
    if ($errno === 1062) {
        $skipped[] = ["ref" => $ref, "reason" => "Pintasan ke lokasi ini sudah ada."];
    } else {
        error_log("[SIMDOTEK pintasan] gagal simpan (" . $errno . "): " . $errmsg . " | ref=" . $ref);
        $skipped[] = ["ref" => $ref, "reason" => "Gagal menyimpan, kode " . $errno . ": " . mb_substr($errmsg, 0, 160, "UTF-8")];
    }
}

df_out(true, ["added" => $added, "skipped" => $skipped]);