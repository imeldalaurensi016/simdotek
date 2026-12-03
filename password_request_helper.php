<?php
/**
 * Helper permintaan ganti password.
 * Hanya ADMIN yang dapat mengganti password (auth/change_password.php).
 * User lain mengirim permintaan lewat auth/request_password.php.
 */

function simdotek_ensure_password_requests(mysqli $conn): void
{
    $conn->query(
        "CREATE TABLE IF NOT EXISTS password_requests (
            id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            account       VARCHAR(30)  NOT NULL,
            account_name  VARCHAR(100) NOT NULL,
            note          VARCHAR(255) NULL,
            status        ENUM('PENDING','DONE','REJECTED') NOT NULL DEFAULT 'PENDING',
            created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            handled_at    DATETIME NULL,
            KEY idx_status_created (status, created_at),
            KEY idx_account (account)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
}

/* Tandai semua permintaan PENDING milik $account sebagai selesai. */
function simdotek_mark_requests_done(mysqli $conn, string $account): void
{
    try {
        simdotek_ensure_password_requests($conn);
        $st = $conn->prepare("UPDATE password_requests SET status = 'DONE', handled_at = NOW() WHERE account = ? AND status = 'PENDING'");
        $st->bind_param("s", $account);
        $st->execute();
        $st->close();
    } catch (Throwable $e) { /* tidak boleh menggagalkan penggantian password */ }
}