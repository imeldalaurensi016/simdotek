<?php
/**
 * Aturan bersama revisi QC (dipakai qc/upload-revision.php dan qc/list.php).
 *   drawing_pdf (label "Drawing")              -> Engineer (lalu diteruskan ke Drafter)
 *   time_schedule, kok, nesting, report        -> PPIC
 *   dokumen_lain                               -> sesuai tombol yang dipilih QC (engineer | ppic)
 * Tujuan disimpan di kolom target_role supaya Engineer dan PPIC hanya melihat revisi untuk mereka.
 */

function qcrev_types(): array
{
    return [
        "drawing_pdf"   => "Drawing",
        "time_schedule" => "Time Schedule",
        "kok"           => "KOK",
        "nesting"       => "Nesting",
        "report"        => "Report",
        "dokumen_lain"  => "Dokumen lainnya",
    ];
}

/** Tujuan revisi; $chosen hanya dipakai untuk "dokumen_lain". */
function qcrev_target(string $type, string $chosen = ""): string
{
    if ($type === "drawing_pdf") return "engineer";
    if ($type === "dokumen_lain") return strtolower(trim($chosen)) === "ppic" ? "ppic" : "engineer";
    return "ppic";
}

/** Tambah kolom target_role sekali (baris lama diisi dari jenis dokumennya). */
function qcrev_ensure_target(mysqli $conn): bool
{
    $res = $conn->query("SHOW COLUMNS FROM qc_revisions LIKE 'target_role'");
    if ($res && $res->num_rows > 0) return true;
    if (!$conn->query("ALTER TABLE qc_revisions ADD COLUMN target_role VARCHAR(20) NULL AFTER document_type")) return false;
    $conn->query("UPDATE qc_revisions SET target_role = IF(document_type IN ('drawing_pdf','dokumen_lain'), 'engineer', 'ppic') WHERE target_role IS NULL");
    return true;
}
