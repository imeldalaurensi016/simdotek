-- =====================================================
-- Tabel S-Curve untuk SIMDOTEK
-- Jalankan query ini di phpMyAdmin atau MySQL CLI
-- =====================================================

CREATE TABLE IF NOT EXISTS `s_curve_files` (
    `id`               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `project_id`       INT UNSIGNED NOT NULL,
    `file_name`        VARCHAR(255)  NOT NULL,
    `file_path`        VARCHAR(500)  NOT NULL,
    `file_type`        ENUM('spreadsheet','image','pdf') NOT NULL DEFAULT 'spreadsheet'
                       COMMENT 'spreadsheet=XLSX/XLS, image=PNG/JPG, pdf=PDF',
    `is_active`        TINYINT(1)   NOT NULL DEFAULT 1,
    `uploaded_by`      INT UNSIGNED DEFAULT NULL,
    `uploaded_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_project` (`project_id`),
    INDEX `idx_active`  (`project_id`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

