<?php
// Hapus FOLDER (beserta isi & subfolder) dari Drawing Aktif. Hanya Drafter.
// POST: project_id, folder  (path folder, mis. "Folder A/Sub B")
//  - semua drawing aktif di folder/subfolder ikut dihapus (semua revisi + file fisiknya)
//  - baris folder di tabel drawing_folders dihapus (termasuk folder kosong)
//  - pintasan terkait dihapus: ke drawing itu (termasuk dari project lain), ke folder itu, dan yang diletakkan di dalamnya
require_once __DIR__ . "/Shortcut_common.php";   // $conn, $user, sc_out(), sc_like(), sc_has_cross(), ...

if ($_SERVER["REQUEST_METHOD"] !== "POST") { sc_out(false, ["message" => "Method tidak diperbolehkan."], 405); }
if (($user["role"] ?? "") !== "drafter") { sc_out(false, ["message" => "Hanya Drafter yang boleh menghapus folder."], 403); }

$pid    = (int) ($_POST["project_id"] ?? 0);
drawing_block_if_done($conn, $pid);   // Gambar Selesai = drawing terkunci
$rawKey = trim((string) ($_POST["folder"] ?? ""));
if ($pid <= 0 || $rawKey === "" || $rawKey === "__none__" || strncmp($rawKey, "batch:", 6) === 0) {
    sc_out(false, ["message" => "Folder tidak valid."], 400);
}
$folder = drawing_clean_folder_name($rawKey);
if ($folder === null) { sc_out(false, ["message" => "Folder tidak valid."], 400); }
$like = sc_like($folder) . "/%";

$hasCol = drawing_ensure_folder_column($conn);
if (!$hasCol) { sc_out(false, ["message" => "Kolom folder_name belum tersedia."], 500); }

// 1. Nomor drawing yang berada di folder ini (termasuk subfolder)
$numbers = [];
$q = $conn->prepare("SELECT DISTINCT drawing_number FROM drawings
                     WHERE project_id = ? AND (folder_name = ? OR folder_name LIKE ? ESCAPE '|')");
$q->bind_param("iss", $pid, $folder, $like);
$q->execute();
$res = $q->get_result();
while ($r = $res->fetch_assoc()) { $numbers[] = $r["drawing_number"]; }
$q->close();

$paths = [];
$cross = sc_has_cross($conn);

try {
    $conn->begin_transaction();

    // 2. Hapus semua revisi drawing tersebut
    $sel = $conn->prepare("SELECT pdf_path, dwg_path FROM drawings WHERE project_id = ? AND drawing_number = ?");
    $del = $conn->prepare("DELETE FROM drawings WHERE project_id = ? AND drawing_number = ?");
    foreach ($numbers as $num) {
        $sel->bind_param("is", $pid, $num);
        $sel->execute();
        $rs = $sel->get_result();
        while ($r = $rs->fetch_assoc()) {
            foreach (["pdf_path", "dwg_path"] as $c) { if (!empty($r[$c])) { $paths[$r[$c]] = true; } }
        }
        $del->bind_param("is", $pid, $num);
        $del->execute();
    }
    $sel->close(); $del->close();

    // 3. Hapus baris folder (folder kosong & subfolder ikut hilang dari daftar)
    $t = $conn->query("SHOW TABLES LIKE 'drawing_folders'");
    if ($t && $t->num_rows > 0) {
        $df = $conn->prepare("DELETE FROM drawing_folders WHERE project_id = ? AND (path = ? OR path LIKE ? ESCAPE '|')");
        $df->bind_param("iss", $pid, $folder, $like);
        $df->execute();
        $df->close();
    }

    // 4. Hapus pintasan terkait
    // 4a. pintasan ke drawing yang dihapus (di project ini, dan di project lain bila lintas project)
    if ($cross) {
        $s1 = $conn->prepare("DELETE FROM drawing_shortcut_links WHERE target_type = 'drawing' AND target_ref = ?
                              AND ((project_id = ? AND target_project_id IS NULL) OR target_project_id = ?)");
        foreach ($numbers as $num) { $s1->bind_param("sii", $num, $pid, $pid); $s1->execute(); }
    } else {
        $s1 = $conn->prepare("DELETE FROM drawing_shortcut_links WHERE project_id = ? AND target_type = 'drawing' AND target_ref = ?");
        foreach ($numbers as $num) { $s1->bind_param("is", $pid, $num); $s1->execute(); }
    }
    $s1->close();

    // 4b. pintasan ke folder ini / subfoldernya
    $s2 = $conn->prepare("DELETE FROM drawing_shortcut_links WHERE project_id = ? AND target_type = 'folder'
                          AND (target_ref = ? OR target_ref LIKE ? ESCAPE '|')");
    $s2->bind_param("iss", $pid, $folder, $like); $s2->execute(); $s2->close();

    // 4c. pintasan yang diletakkan di dalam folder ini
    $s3 = $conn->prepare("DELETE FROM drawing_shortcut_links WHERE project_id = ? AND (dest_folder = ? OR dest_folder LIKE ? ESCAPE '|')");
    $s3->bind_param("iss", $pid, $folder, $like); $s3->execute(); $s3->close();

    $conn->commit();
} catch (Throwable $e) {
    @$conn->rollback();
    sc_out(false, ["message" => "Gagal menghapus folder: " . $e->getMessage()], 500);
}

// 5. Hapus file fisik yang tidak dipakai baris lain
$files = 0;
$chk = $conn->prepare("SELECT COUNT(*) AS n FROM drawings WHERE pdf_path = ? OR dwg_path = ?");
foreach (array_keys($paths) as $p) {
    $chk->bind_param("ss", $p, $p); $chk->execute();
    $n = (int) $chk->get_result()->fetch_assoc()["n"];
    if ($n === 0) {
        $full = __DIR__ . "/../" . $p;
        if (is_file($full) && @unlink($full)) { $files++; }
    }
}
$chk->close();

sc_out(true, ["message" => "OK", "data" => ["drawings" => count($numbers), "files" => $files]]);