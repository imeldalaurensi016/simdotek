<?php
/**
 * Nomor dokumen berurutan (Work Order & Revisi Desain).
 *
 * Nomor baru = nomor urut TERBESAR yang ada untuk awalan itu + 1.
 *   Nomor yang dihapus TIDAK dipakai lagi (supaya tidak membingungkan dengan dokumen lama),
 *   dan nomor dokumen yang sudah ada tidak pernah diubah.
 *   Contoh: ada 0001, 0003 (0002 dihapus) -> dokumen baru dapat 0004.
 * Tidak memakai ID database, jadi nomor pertama tiap periode tetap 0001 walau data lama pernah dihapus.
 * Panggil selagi memegang GET_LOCK supaya dua dokumen yang dibuat bersamaan tidak dapat nomor kembar.
 *
 * @param string $table    nama tabel (konstanta dari kode, bukan input user)
 * @param string $col      kolom nomor dokumen
 * @param string $prefix   awalan nomor, mis. "WO-202611-" atau "RDP-2026-"
 * @param int    $exceptId baris yang sedang diberi nomor (diabaikan)
 */
function doc_number(mysqli $conn, string $table, string $col, string $prefix, int $exceptId = 0): string
{
    $from = strlen($prefix) + 1;
    $like = str_replace(["|", "%", "_"], ["||", "|%", "|_"], $prefix) . "%";
    $max  = 0;
    $st = $conn->prepare("SELECT COALESCE(MAX(CAST(SUBSTRING($col, ?) AS UNSIGNED)), 0) FROM $table
                          WHERE $col LIKE ? ESCAPE '|' AND id <> ?");
    if ($st) {
        $st->bind_param("isi", $from, $like, $exceptId);
        $st->execute();
        $st->bind_result($max);
        $st->fetch();
        $st->close();
    }
    return $prefix . str_pad((string) ((int) $max + 1), 4, "0", STR_PAD_LEFT);
}
