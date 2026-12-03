<?php
// Hapus SATU file (PDF/gambar atau DWG) dari drawing aktif. Hanya Drafter.
// POST: project_id, drawing_number, kind = pdf | dwg | all
//  - kind pdf/dwg : hanya file itu dihapus dari versi aktif. Kalau itu file TERAKHIR drawing tsb,
//                   seluruh drawing (semua revisi + pintasannya) ikut dihapus.
//  - kind all     : seluruh drawing (semua revisi + pintasannya) dihapus.
require_once __DIR__ . "/Shortcut_common.php";   // $conn, $user, sc_out(), ...

if ($_SERVER["REQUEST_METHOD"] !== "POST") { sc_out(false, ["message" => "Method tidak diperbolehkan."], 405); }
if (($user["role"] ?? "") !== "drafter") { sc_out(false, ["message" => "Hanya Drafter yang boleh menghapus file."], 403); }

$pid  = (int) ($_POST["project_id"] ?? 0);
drawing_block_if_done($conn, $pid);   // Gambar Selesai = drawing terkunci
$num  = trim((string) ($_POST["drawing_number"] ?? ""));
$kind = strtolower(trim((string) ($_POST["kind"] ?? "")));
if ($pid <= 0 || $num === "" || !in_array($kind, ["pdf", "dwg", "all"], true)) {
    sc_out(false, ["message" => "Data tidak valid."], 400);
}

$st = $conn->prepare("SELECT id, pdf_path, dwg_path FROM drawings WHERE project_id = ? AND drawing_number = ? AND is_active = 1 LIMIT 1");
$st->bind_param("is", $pid, $num);
$st->execute();
$active = $st->get_result()->fetch_assoc();
$st->close();
if (!$active) { sc_out(false, ["message" => "Drawing tidak ditemukan."], 404); }

$hasPdf = !empty($active["pdf_path"]);
$hasDwg = !empty($active["dwg_path"]);
if ($kind === "pdf" && !$hasPdf) { sc_out(false, ["message" => "File PDF tidak ada."], 404); }
if ($kind === "dwg" && !$hasDwg) { sc_out(false, ["message" => "File DWG tidak ada."], 404); }

$wholeDrawing = ($kind === "all")
    || ($kind === "pdf" && !$hasDwg)
    || ($kind === "dwg" && !$hasPdf);

$paths = [];
try {
    $conn->begin_transaction();

    if ($wholeDrawing) {
        $sel = $conn->prepare("SELECT pdf_path, dwg_path FROM drawings WHERE project_id = ? AND drawing_number = ?");
        $sel->bind_param("is", $pid, $num);
        $sel->execute();
        $rs = $sel->get_result();
        while ($r = $rs->fetch_assoc()) {
            foreach (["pdf_path", "dwg_path"] as $c) { if (!empty($r[$c])) { $paths[$r[$c]] = true; } }
        }
        $sel->close();

        $del = $conn->prepare("DELETE FROM drawings WHERE project_id = ? AND drawing_number = ?");
        $del->bind_param("is", $pid, $num);
        $del->execute();
        $del->close();

        // pintasan yang menunjuk drawing ini
        $sh = $conn->prepare("DELETE FROM drawing_shortcut_links WHERE project_id = ? AND target_type = 'drawing' AND target_ref = ?");
        $sh->bind_param("is", $pid, $num);
        $sh->execute();
        $sh->close();
    } else {
        $col = $kind === "pdf" ? "pdf_path" : "dwg_path";
        if (!empty($active[$col])) { $paths[$active[$col]] = true; }
        $id = (int) $active["id"];
        $up = $conn->prepare("UPDATE drawings SET $col = NULL WHERE id = ?");
        $up->bind_param("i", $id);
        $up->execute();
        $up->close();
    }

    $conn->commit();
} catch (Throwable $e) {
    @$conn->rollback();
    sc_out(false, ["message" => "Gagal menghapus: " . $e->getMessage()], 500);
}

// Hapus file fisik yang tidak dipakai baris lain (hanya di dalam folder uploads/)
$files = 0;
$root = realpath(__DIR__ . "/../uploads");
$chk = $conn->prepare("SELECT COUNT(*) AS n FROM drawings WHERE pdf_path = ? OR dwg_path = ?");
foreach (array_keys($paths) as $p) {
    $chk->bind_param("ss", $p, $p);
    $chk->execute();
    $n = (int) $chk->get_result()->fetch_assoc()["n"];
    if ($n > 0) { continue; }
    $full = realpath(__DIR__ . "/../" . $p);
    if ($root && $full && strncmp($full, $root, strlen($root)) === 0 && is_file($full) && @unlink($full)) { $files++; }
}
$chk->close();

sc_out(true, ["whole_drawing" => $wholeDrawing, "files" => $files]);