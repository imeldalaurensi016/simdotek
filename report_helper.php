<?php
/**
 * Report dari PPIC (tabel warehouse_reports) + versi update dari Produksi.
 *
 * Di layar: kiriman asli PPIC tanpa nomor ("Asli dari PPIC" di riwayat); update Produksi ditulis "Report N" (N = rev_no).
 * Alur: PPIC mengirim report (rev_no 0) ke Warehouse & Produksi. Produksi mengunduh, mengedit di Excel/Word,
 * lalu "Upload Update" (warehouse_report/update.php). File baru menjadi versi berlaku (Rev naik) dan
 * langsung dilihat Warehouse; versi sebelumnya disimpan di warehouse_report_versions (riwayat, tetap bisa
 * dibuka). PPIC menerima notifikasi setiap ada update.
 * Setelah semua update beres, Produksi menekan "Tandai Selesai" (warehouse_report/done.php):
 * PPIC dikabari dan Upload Update terkunci sampai Produksi menekan "Batalkan Selesai".
 */

/** Tambah kolom versi + tabel riwayat (sekali, aman dijalankan berulang). */
function wr_ensure(mysqli $conn): void
{
    static $done = false;
    if ($done) return;
    $done = true;

    $cols = [
        "rev_no"          => "INT NOT NULL DEFAULT 0",
        "updated_by"      => "INT UNSIGNED NULL",
        "updated_by_role" => "VARCHAR(20) NULL",
        "updated_at"      => "DATETIME NULL",
        "update_note"     => "VARCHAR(255) NULL",
        // Produksi menandai update report sudah selesai (Upload Update terkunci sampai dibatalkan)
        "done_at"         => "DATETIME NULL",
        "done_by"         => "INT UNSIGNED NULL",
    ];
    foreach ($cols as $c => $def) {
        $r = $conn->query("SHOW COLUMNS FROM warehouse_reports LIKE '" . $c . "'");
        if ($r && $r->num_rows === 0) $conn->query("ALTER TABLE warehouse_reports ADD COLUMN " . $c . " " . $def);
    }
    $conn->query("CREATE TABLE IF NOT EXISTS warehouse_report_versions (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        report_id INT UNSIGNED NOT NULL,
        rev_no INT NOT NULL,
        file_name VARCHAR(255) NOT NULL,
        file_path VARCHAR(255) NOT NULL,
        note VARCHAR(255) NULL,
        uploaded_by INT UNSIGNED NULL,
        uploaded_role VARCHAR(20) NULL,
        uploaded_at DATETIME NOT NULL,
        KEY idx_report (report_id, rev_no)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Jenis file report yang boleh diupload (kiriman PPIC maupun update Produksi). */
function wr_allowed_ext(): array
{
    return ["xlsx", "xls", "pdf", "doc", "docx", "csv"];
}

/** Peran yang boleh melihat & membuka report. */
function wr_view_roles(): array
{
    return ["ppic", "warehouse", "produksi", "qc"];
}
