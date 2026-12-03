-- =====================================================
-- SIMDOTEK — Tabel Notifikasi
-- Jalankan file ini sekali di database kamu (phpMyAdmin /
-- mysql CLI) untuk membuat tabel yang dipakai fitur lonceng.
-- =====================================================

CREATE TABLE IF NOT EXISTS notifications (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id      INT UNSIGNED NULL,
    type            VARCHAR(30)  NOT NULL,      -- project | drawing | kok | nesting
    title           VARCHAR(150) NOT NULL,
    message         VARCHAR(255) NOT NULL,
    target_roles    VARCHAR(150) NOT NULL,      -- contoh: "drafter,spv,nesting"
    actor_role      VARCHAR(30)  NULL,          -- role yang memicu aksi
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_notifications_project
        FOREIGN KEY (project_id) REFERENCES projects(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tabel kecil untuk menandai "siapa (role) sudah baca notifikasi mana".
-- Karena sistem belum punya akun per-user yang sesungguhnya,
-- status baca dilacak per ROLE, bukan per orang.
CREATE TABLE IF NOT EXISTS notification_reads (
    notification_id INT UNSIGNED NOT NULL,
    role             VARCHAR(30)  NOT NULL,
    read_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (notification_id, role),

    CONSTRAINT fk_reads_notification
        FOREIGN KEY (notification_id) REFERENCES notifications(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE INDEX idx_notifications_created_at ON notifications (created_at);
