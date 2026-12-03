<?php

/**
 * Pintasan dari Folder Drafter / Folder Electrical untuk divisi LAIN (baca-saja).
 * Drafter memasang pintasan lewat drafter_folder/shortcut_add.php (tabel drawing_shortcut_store /
 * electrical_shortcut_store). File aslinya ada di folder pribadi divisi itu, jadi divisi lain
 * membacanya lewat sini: hanya file yang termasuk pintasan di project itu yang bisa dibuka.
 *
 * Dipakai oleh drawing/list.php (?store=1) dan drawing/store_file.php.
 */

const DS_SPACES = [
    "d" => ["store" => "drawing_shortcut_store",    "files" => "drafter_folder_files",    "dir" => "drafter_folder"],
    "e" => ["store" => "electrical_shortcut_store", "files" => "electrical_folder_files", "dir" => "electrical_folder"],
];
const DS_VIEW_EXT = ["pdf", "jpg", "jpeg", "png"];        // bisa dilihat di browser; selain ini diunduh

function ds_split($ref)
{
    $segs = array_values(array_filter(explode("/", str_replace("\\", "/", (string) $ref)), fn($s) => $s !== "" && $s !== "."));
    if (!$segs || in_array("..", $segs, true)) { return null; }
    return [$segs[0], implode("/", array_slice($segs, 1)), $segs];
}

function ds_key($folder, $rel) { return sha1(mb_strtolower($folder, "UTF-8") . "\n" . mb_strtolower($rel, "UTF-8")); }
function ds_like($s) { return str_replace(["|", "%", "_"], ["||", "|%", "|_"], $s); }

function ds_file_url($pid, $sp, $sid, $fid)
{
    return "drawing/store_file.php?project_id=" . (int) $pid . "&s=" . $sp . "&sid=" . (int) $sid . "&id=" . (int) $fid;
}

/** Semua pintasan di project; [] kalau tabel belum ada. */
function ds_shortcuts($conn, $pid, $sp, $sid = 0)
{
    $T = DS_SPACES[$sp];
    try {
        $sql = "SELECT id, store_type, store_ref, dest_folder FROM " . $T["store"] . " WHERE project_id = ?" . ($sid ? " AND id = ?" : "") . " ORDER BY id";
        $st = $conn->prepare($sql);
        if ($sid) { $st->bind_param("ii", $pid, $sid); } else { $st->bind_param("i", $pid); }
        $st->execute();
        $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $st->close();
        return $rows;
    } catch (Throwable $e) { return []; }
}

/** File-file yang dicakup satu pintasan (pintasan file = 1 file, pintasan folder = isi folder itu). */
function ds_files($conn, $sp, $sc)
{
    $T = DS_SPACES[$sp];
    $parts = ds_split($sc["store_ref"]);
    if ($parts === null) { return []; }
    list($folder, $rel) = $parts;
    $cols = "f.id, f.folder_name, f.rel_path, f.file_name, f.stored_name, f.ext, f.uploaded_at, u.name AS uploaded_by_name";
    try {
        if ($sc["store_type"] === "file") {
            if ($rel === "") { return []; }
            $key = ds_key($folder, $rel);
            $st = $conn->prepare("SELECT $cols FROM " . $T["files"] . " f LEFT JOIN users u ON u.id = f.uploaded_by WHERE f.path_hash = ? LIMIT 1");
            $st->bind_param("s", $key);
        } elseif ($rel === "") {
            $st = $conn->prepare("SELECT $cols FROM " . $T["files"] . " f LEFT JOIN users u ON u.id = f.uploaded_by WHERE f.folder_name = ? ORDER BY f.rel_path");
            $st->bind_param("s", $folder);
        } else {
            $like = ds_like($rel) . "/%";
            $st = $conn->prepare("SELECT $cols FROM " . $T["files"] . " f LEFT JOIN users u ON u.id = f.uploaded_by WHERE f.folder_name = ? AND f.rel_path LIKE ? ESCAPE '|' ORDER BY f.rel_path");
            $st->bind_param("ss", $folder, $like);
        }
        $st->execute();
        $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $st->close();
        return $rows;
    } catch (Throwable $e) { return []; }
}

/**
 * Isi pintasan sebagai "drawing" dengan format yang sama seperti drawing/list.php,
 * supaya halaman detail project semua divisi bisa menampilkannya di folder tujuannya.
 * Pintasan folder tampil sebagai subfolder (nama folder aslinya) di folder tujuan.
 */
function ds_drawing_groups($conn, $pid, $canPdf, $canDwg, $canDownload)
{
    $out = [];
    foreach (DS_SPACES as $sp => $T) {
        foreach (ds_shortcuts($conn, $pid, $sp) as $sc) {
            $parts = ds_split($sc["store_ref"]);
            if ($parts === null) { continue; }
            list(, $scRel, $segs) = $parts;
            foreach (ds_files($conn, $sp, $sc) as $f) {
                if ($sc["store_type"] === "file") {
                    $folder = $sc["dest_folder"];
                } else {
                    $sub = $scRel === "" ? $f["rel_path"] : substr($f["rel_path"], strlen($scRel) + 1);
                    $dir = trim(str_replace("\\", "/", dirname($sub)), "./");
                    $folder = $sc["dest_folder"] . "/" . end($segs) . ($dir !== "" ? "/" . $dir : "");
                }
                $ext  = strtolower((string) $f["ext"]);
                $view = in_array($ext, DS_VIEW_EXT, true);
                if ($view ? !$canPdf : !$canDwg) { continue; }
                $url  = ds_file_url($pid, $sp, $sc["id"], $f["id"]);
                $pdfUrl = $view ? $url . (($ext === "pdf" && !$canDownload) ? "#toolbar=0&navpanes=0" : "") : null;
                $recent = strtotime((string) $f["uploaded_at"]) >= strtotime("-24 hours");
                // nomor dibuat unik supaya tidak tertukar dengan drawing project bernama sama
                // (komentar, pencarian per nomor); nama yang tampil tetap diambil dari nama file (pdf_path / dwg_path)
                $num = pathinfo($f["file_name"], PATHINFO_FILENAME) . " [pintasan $sp" . $sc["id"] . "-" . $f["id"] . "]";
                $out["store:$sp:" . $sc["id"] . ":" . $f["id"]] = [
                    "drawing_number" => $num,
                    "active" => [
                        "id"               => 0,
                        "project_id"       => (int) $pid,
                        "drawing_number"   => $num,
                        "revision_number"  => 0,
                        "pdf_path"         => $view ? $f["file_name"] : null,
                        "dwg_path"         => $view ? null : $f["file_name"],
                        "is_active"        => 1,
                        "uploaded_at"      => $f["uploaded_at"],
                        "uploaded_by_name" => $f["uploaded_by_name"],
                        "folder_name"      => $folder,
                        "pdf_url"          => $pdfUrl,
                        "dwg_url"          => $view ? null : $url,
                        "is_image"         => in_array($ext, ["jpg", "jpeg", "png"], true),
                        "is_locked"        => false,
                        "cad_ext"          => $view ? null : strtoupper($ext),
                        "can_download"     => $canDownload,
                        "is_shortcut"      => true,
                        "is_recent"        => $recent,
                        "badge"            => $recent ? "baru" : null,
                    ],
                    "history" => [],
                ];
            }
        }
    }
    return $out;
}
