<?php
/**
 * Helper alur: Work Order -> PO/SO (PPIC) -> Instruksi Pengerjaan (Engineering) -> Drafter.
 *
 * Membuat tabel penghubung `project_flow` secara otomatis (tidak perlu jalankan SQL manual).
 * Tabel `projects` dan `engineer_files` yang sudah ada TIDAK diubah.
 *
 *   project_flow.instruction_status:
 *     MENUNGGU = PO/SO sudah diinput PPIC, Engineering belum kirim instruksi
 *     DIKIRIM  = Engineering sudah kirim instruksi + dokumen customer ke Drafter
 */
function flow_ensure_tables(mysqli $conn): void
{
    static $done = false;
    if ($done) return;
    $conn->query("CREATE TABLE IF NOT EXISTS project_flow (
        project_id INT NOT NULL PRIMARY KEY,
        work_order_id INT NOT NULL,
        so_number VARCHAR(60) NOT NULL,
        linked_by INT NULL,
        linked_by_name VARCHAR(150) NULL,
        linked_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        instruction_status VARCHAR(12) NOT NULL DEFAULT 'MENUNGGU',
        instruction_note VARCHAR(1000) NULL,
        instruction_file_id INT NULL,
        instruction_by INT NULL,
        instruction_by_name VARCHAR(150) NULL,
        instruction_at DATETIME NULL,
        UNIQUE KEY uq_wo (work_order_id),
        INDEX idx_instr (instruction_status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}