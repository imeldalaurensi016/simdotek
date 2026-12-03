<?php
/**
 * Notifikasi SIMDOTEK — penerima disesuaikan dengan HAK AKSES tiap role.
 *
 * Satu baris notifikasi dibuat per role penerima. Halaman notifikasi (notifications/list.php)
 * hanya menampilkan baris milik role yang sedang login, jadi role yang tidak ada di daftar
 * penerima tidak akan melihat notifikasinya.
 *
 * Aturan penerima ada di notif_access_map() di bawah. Mau mengubah siapa yang diberi tahu,
 * cukup ubah daftar di sana (tidak perlu mengubah file upload satu per satu).
 *
 *  - Jenis DOKUMEN (kok, time_schedule, nesting, s_curve, drawing, warehouse_report, konsep):
 *    otomatis dikirim ke SEMUA role yang boleh membuka dokumen itu, kecuali role pengunggah.
 *    Daftar penerima dari pemanggil diabaikan untuk jenis ini.
 *  - Jenis lain (project, workorder, engineer, qc, qc_completion): penerima tetap sesuai
 *    daftar dari pemanggil, tetapi role yang tidak berhak otomatis dibuang.
 *  - "electrical" memakai sesi role "drafter" dan "nesting" belum punya akun/halaman,
 *    jadi keduanya tidak dipakai sebagai penerima sendiri (electrical ikut notifikasi drafter).
 *  - Role PRIBADI (customer): tiap akun hanya boleh melihat datanya sendiri, jadi notifikasinya
 *    wajib ditujukan ke satu akun lewat $roleUsers, mis. ["customer" => $createdBy].
 *    Tanpa user id, role pribadi otomatis dilewati (tidak dikirim ke semua customer).
 */

function notif_valid_roles(): array
{
    return ["ppic", "engineer", "drafter", "produksi", "qc", "warehouse", "customer"];
}

/** Role yang notifikasinya per akun, bukan dibagi ke semua akun dengan role yang sama. */
function notif_personal_roles(): array
{
    return ["customer"];
}

/** Potongan WHERE untuk notifikasi yang boleh dilihat akun ini (pakai 2 parameter: role "s", user id "i"). */
function notif_owner_sql(string $role, string $alias = ""): string
{
    $a = $alias !== "" ? $alias . "." : "";
    return in_array($role, notif_personal_roles(), true)
        ? "(" . $a . "role = ? AND " . $a . "user_id = ?)"
        : "(" . $a . "role = ? AND (" . $a . "user_id IS NULL OR " . $a . "user_id = ?))";
}

function notif_access_map(): array
{
    return [
        /* ---- dokumen: siapa saja yang bisa membukanya ---- */
        "kok"              => ["ppic", "drafter", "produksi", "qc", "warehouse"],
        "time_schedule"    => ["ppic", "drafter", "produksi", "qc", "warehouse"],
        "nesting"          => ["ppic", "produksi", "qc", "warehouse"],
        "s_curve"          => ["ppic", "produksi", "qc"],
        "drawing"          => ["ppic", "drafter", "produksi", "qc", "warehouse", "engineer"],   // Engineer bisa membuka PDF drawing (memeriksa & memberi komentar)
        "warehouse_report" => ["ppic", "warehouse", "produksi", "qc"],   // report PPIC: ke Warehouse & Produksi
        "konsep"           => ["ppic", "warehouse", "qc"],

        /* ---- terarah: penerima dari pemanggil, dibatasi role yang berhak ---- */
        "project"          => notif_valid_roles(),
        "workorder"        => ["customer", "engineer", "drafter", "ppic"],
        "engineer"         => ["engineer", "drafter", "ppic"],
        "qc"               => ["engineer", "ppic"],
        "qc_completion"    => ["ppic"],
        "report_update"    => ["ppic", "warehouse"],   // Produksi memperbarui / menandai selesai report PPIC (Warehouse ikut memakai report itu)
        "revisi_desain"    => ["produksi", "qc", "engineer"],
        "packing_list"     => ["qc", "drafter"],   // Report Packing List QC: hanya Drafter & QC/PC yang boleh membukanya
    ];
}

function notif_fanout_types(): array
{
    return ["kok", "time_schedule", "nesting", "s_curve", "drawing", "warehouse_report", "konsep"];
}

/** Hitung daftar role penerima final untuk satu notifikasi. */
function notif_resolve_roles(string $type, array $requested, ?string $actorRole = null): array
{
    $type  = strtolower(trim($type));
    $actor = strtolower(trim((string) $actorRole));
    $map   = notif_access_map();

    if (in_array($type, notif_fanout_types(), true)) {
        $roles = $map[$type];
        if ($actor !== "") {
            $roles = array_diff($roles, [$actor]);
        }
    } else {
        $roles = [];
        foreach ($requested as $r) {
            $roles[] = strtolower(trim((string) $r));
        }
        if (isset($map[$type])) {
            $roles = array_intersect($roles, $map[$type]);
        }
    }

    $roles = array_intersect($roles, notif_valid_roles());
    return array_values(array_unique($roles));
}

/* Pastikan kolom tambahan ada (dibuat sekali). True kalau semua kolom siap dipakai. */
function notif_ensure_columns(mysqli $conn): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;
    $ready = true;

    $want = [
        "type"  => "VARCHAR(30) NULL DEFAULT NULL",
        "title" => "VARCHAR(150) NULL DEFAULT NULL",
        "actor" => "VARCHAR(100) NULL DEFAULT NULL",
    ];

    try {
        foreach ($want as $col => $def) {
            $r = $conn->query("SHOW COLUMNS FROM notifications LIKE '" . $col . "'");
            if ($r && $r->num_rows > 0) { $r->free(); continue; }
            if ($r) $r->free();
            $conn->query("ALTER TABLE notifications ADD COLUMN `" . $col . "` " . $def);
        }

        /* Skema lama: project_id wajib diisi (notifikasi Work Order / Revisi Desain tanpa project gagal
           tersimpan) dan role berupa ENUM tanpa produksi / warehouse / customer (tersimpan kosong,
           tidak pernah tampil). Dilonggarkan sekali; data yang ada tidak berubah. */
        $r = $conn->query("SHOW COLUMNS FROM notifications WHERE Field IN ('project_id','role')");
        $cols = [];
        while ($r && ($c = $r->fetch_assoc())) $cols[$c["Field"]] = $c;
        if ($r) $r->free();
        if (isset($cols["project_id"]) && $cols["project_id"]["Null"] === "NO") {
            $conn->query("ALTER TABLE notifications MODIFY project_id INT UNSIGNED NULL DEFAULT NULL");
        }
        if (isset($cols["role"]) && stripos($cols["role"]["Type"], "enum(") === 0) {
            $conn->query("ALTER TABLE notifications MODIFY role VARCHAR(20) NULL DEFAULT NULL");
        }
    } catch (Throwable $e) {
        error_log("[SIMDOTEK notifikasi] gagal menyiapkan kolom: " . $e->getMessage());
        $ready = false;
    }
    return $ready;
}

function create_notification(mysqli $conn, string $type, string $title, string $message, array $targetRoles, ?int $projectId = null, ?string $actorRole = null, array $roleUsers = []): void
{
    $roles = notif_resolve_roles($type, $targetRoles, $actorRole);

    /* role pribadi hanya dikirim kalau akun tujuannya jelas */
    $roles = array_values(array_filter($roles, function ($r) use ($roleUsers) {
        return !in_array($r, notif_personal_roles(), true) || (int) ($roleUsers[$r] ?? 0) > 0;
    }));
    if (empty($roles)) return;

    $typeKey     = strtolower(trim($type));
    $titleClean  = mb_substr(trim($title), 0, 150);
    $fullMessage = mb_substr(trim($title . " — " . $message), 0, 255);
    $actor       = ($actorRole !== null && trim($actorRole) !== "") ? mb_substr(trim($actorRole), 0, 100) : null;

    try {
        $withCols = notif_ensure_columns($conn);

        if ($withCols) {
            $st = $conn->prepare("INSERT INTO notifications (project_id,user_id,role,message,is_read,type,title,actor) VALUES (?,?,?,?,0,?,?,?)");
        } else {
            $st = $conn->prepare("INSERT INTO notifications (project_id,user_id,role,message,is_read) VALUES (?,?,?,?,0)");
        }
        if (!$st) {
            error_log("[SIMDOTEK notifikasi] prepare gagal: " . $conn->error);
            return;
        }

        foreach ($roles as $role) {
            $userId = in_array($role, notif_personal_roles(), true) ? (int) $roleUsers[$role] : null;
            if ($withCols) {
                $st->bind_param("iisssss", $projectId, $userId, $role, $fullMessage, $typeKey, $titleClean, $actor);
            } else {
                $st->bind_param("iiss", $projectId, $userId, $role, $fullMessage);
            }
            if (!$st->execute()) {
                error_log("[SIMDOTEK notifikasi] gagal simpan untuk role " . $role . ": " . $st->error);
            }
        }
        $st->close();

        /* bersihkan notifikasi lama (kira-kira tiap 50 kali kirim) */
        if (mt_rand(1, 50) === 1) {
            $conn->query("DELETE FROM notifications WHERE created_at < (NOW() - INTERVAL 90 DAY)");
        }
    } catch (Throwable $e) {
        error_log("[SIMDOTEK notifikasi] " . $e->getMessage());
    }
}