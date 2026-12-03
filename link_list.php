<?php
require_once __DIR__ . "/link_common.php";
if ($_SERVER["REQUEST_METHOD"] !== "GET") { df_out(false, ["message" => "Metode tidak diizinkan."], 405); }

$folder = trim((string) ($_GET["folder"] ?? ""));
if ($folder === "") { df_out(false, ["message" => "Folder tidak valid."], 400); }

try {
    $st = $conn->prepare("SELECT id, link_type, link_ref, dest_path, created_at FROM " . DF_T_LINKS . " WHERE dest_folder = ? ORDER BY created_at ASC, id ASC");
    $st->bind_param("s", $folder);
    $st->execute();
    $res = $st->get_result();
    $rows = [];
    while ($r = $res->fetch_assoc()) { $rows[] = $r; }
    $st->close();

    // Tiap pintasan dicocokkan ulang ke Folder Drafter, jadi selalu mengikuti file yang ada sekarang
    foreach ($rows as &$r) {
        $r["id"] = (int) $r["id"];
        $r["info"] = null;
        $parts = lk_split_ref($r["link_ref"]);
        if ($parts === null) { continue; }
        list($f, $rel, $segs) = $parts;

        if ($r["link_type"] === "file") {
            $x = $rel !== "" ? lk_find_file($conn, $f, $rel) : null;
            if ($x) {
                $r["info"] = [
                    "id"               => (int) $x["id"],
                    "folder_name"      => $x["folder_name"],
                    "rel_path"         => $x["rel_path"],
                    "file_name"        => $x["file_name"],
                    "ext"              => $x["ext"],
                    "size_bytes"       => (int) $x["size_bytes"],
                    "uploaded_at"      => $x["uploaded_at"],
                    "uploaded_by_name" => $x["uploaded_by_name"]
                ];
            }
        } else {
            $i = lk_folder_info($conn, $f, $rel);
            if ($i) {
                $r["info"] = [
                    "folder_name" => $i["folder_name"],
                    "path"        => $rel,
                    "name"        => end($segs),
                    "file_count"  => $i["file_count"],
                    "total_size"  => $i["total_size"]
                ];
            }
        }
    }
    unset($r);

    df_out(true, ["data" => $rows]);

} catch (Throwable $e) {
    df_out(false, ["message" => "Gagal membaca pintasan."], 500);
}