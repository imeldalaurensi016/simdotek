<?php
/**
 * Siapa saja yang boleh melihat / membuka dokumen project dari PPIC (selain drawing).
 * Dipakai endpoint list & file tiap dokumen, serta project/list.php & project/detail.php
 * (lewat pd_fetch_files) supaya data yang dikirim ke browser ikut tersaring.
 * Penerima notifikasinya sama (config/notification_helper.php -> notif_access_map).
 * Versi lama (is_active = 0) tetap hanya untuk PPIC.
 */
function doc_access_roles(string $kind): array
{
    $map = [
        "kok"           => ["ppic", "drafter", "produksi", "qc", "warehouse"],
        "time_schedule" => ["ppic", "drafter", "produksi", "qc", "warehouse"],
        "nesting"       => ["ppic", "produksi", "qc", "warehouse", "nesting"],
        "s_curve"       => ["ppic", "produksi", "qc"],
    ];
    return $map[$kind] ?? ["ppic"];
}

function doc_can_access(string $role, string $kind): bool
{
    return in_array($role, doc_access_roles($kind), true);
}

/** Hentikan request kalau role tidak berhak (untuk endpoint file / list). */
function doc_require_access(array $user, string $kind, bool $json = false): void
{
    if (doc_can_access((string) ($user["role"] ?? ""), $kind)) return;
    http_response_code(403);
    if ($json) {
        header("Content-Type: application/json; charset=UTF-8");
        echo json_encode(["success" => false, "message" => "Anda tidak memiliki hak akses ke dokumen ini."], JSON_UNESCAPED_UNICODE);
    } else {
        echo "Anda tidak memiliki hak akses ke file ini.";
    }
    exit;
}
