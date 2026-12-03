<?php

/**
 * Durasi project: dari customer mengirim Work Order sampai PPIC menekan "Konfirmasi Project Selesai".
 *
 *   mulai   = work_orders.submitted_at (kalau kosong: created_at)   <- lewat project_flow.work_order_id
 *   selesai = projects.finished_at (kalau belum selesai: waktu sekarang -> durasi "berjalan")
 *
 * Tidak ada kolom / tabel baru. Dibaca saat project/list.php dan project/detail.php dipanggil.
 * Kalau "Batalkan Selesai" ditekan, finished_at kosong lagi sehingga hitungan berjalan lagi.
 */

// [project_id => waktu mulai (string DATETIME)]; kosong kalau tabel belum ada
function dur_start_map(mysqli $conn): array
{
    $map = [];
    try {
        $r = @$conn->query(
            "SELECT pf.project_id, COALESCE(w.submitted_at, w.created_at) AS start_at
             FROM project_flow pf
             JOIN work_orders w ON w.id = pf.work_order_id"
        );
        if ($r) {
            while ($row = $r->fetch_assoc()) {
                if (!empty($row["start_at"])) { $map[(int) $row["project_id"]] = $row["start_at"]; }
            }
        }
    } catch (Throwable $e) { /* tabel belum ada: durasi tidak ditampilkan */ }
    return $map;
}

// Waktu sekarang menurut database (satu zona waktu dengan kolom DATETIME)
function dur_now(mysqli $conn): string
{
    try {
        $r = $conn->query("SELECT NOW() AS n");
        $row = $r ? $r->fetch_assoc() : null;
        if ($row && !empty($row["n"])) { return $row["n"]; }
    } catch (Throwable $e) { }
    return date("Y-m-d H:i:s");
}

// Tambahkan wo_submitted_at, duration_seconds, duration_running ke satu baris project
function dur_apply(array &$p, array $startMap, string $now): void
{
    $pid = (int) ($p["id"] ?? 0);
    $p["wo_submitted_at"]  = $startMap[$pid] ?? null;
    $p["duration_seconds"] = null;
    $p["duration_running"] = false;

    if (empty($p["wo_submitted_at"])) { return; }

    $start    = strtotime($p["wo_submitted_at"]);
    $finished = !empty($p["finished_at"]);
    $end      = strtotime($finished ? $p["finished_at"] : $now);
    if ($start === false || $end === false) { return; }

    $p["duration_seconds"] = max(0, $end - $start);
    $p["duration_running"] = !$finished;
}