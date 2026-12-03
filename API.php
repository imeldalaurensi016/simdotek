<?php
/**
 * WORK ORDER API — Tahap 1
 *
 * Alur status:
 *   MENUNGGU_ENGINEER --(Engineer setuju)-----------> DISETUJUI --> DIPROSES --> SELESAI
 *   MENUNGGU_ENGINEER --(Engineer kembalikan)-------> DIKEMBALIKAN
 *   MENUNGGU_ENGINEER --(lewat 24 jam, otomatis)----> DIKEMBALIKAN
 *   DIKEMBALIKAN --(Customer kirim ulang)-----------> MENUNGGU_ENGINEER (timer 24 jam mulai dari nol)
 *
 * Action:
 *   list | detail                    : customer (miliknya), engineer, drafter, ppic
 *   create | resubmit                : customer
 *   review (approve / return)        : engineer
 *   update_status (DIPROSES/SELESAI) : drafter, ppic  (SELESAI wajib ada drawing penawaran)
 *   comments | add_comment | delete_comment: komentar Engineer/Drafter/PPIC pada tiap drawing
 *   request_revision (POST)          : engineer, minta revisi drawing penawaran -> WO kembali DIPROSES
 *   approve_drawing (POST)           : engineer, setujui semua drawing penawaran -> WO SELESAI + masuk Riwayat Drafter
 *   unapprove_drawing (POST)         : engineer, batalkan persetujuan drawing penawaran
 *   stage_files                      : customer, upload lampiran ke Google Drive sebelum submit
 *   revisions                        : riwayat revisi + PDF tiap pengiriman (customer miliknya, engineer, drafter, ppic)
 *   img                              : gambar lampiran (salinan privat) untuk dimasukkan ke PDF
 *   send_to_project (POST)           : engineer, salin dokumen customer WO ke project PO/SO -> upload Drafter terbuka
 *   files_all (GET)                  : engineer, drafter, ppic -> riwayat semua dokumen/drawing penawaran (lintas WO)
 *   history (GET) / delete_wo (POST) : engineer, riwayat semua WO + hapus WO beserta project & data turunannya
 *   (PDF revisi diambil lewat workorder/pdf.php)
 *   files | upload_file | delete_file: drawing penawaran per work order (Tahap 2)
 *                                       files: engineer, drafter, ppic | upload: drafter | delete: drafter, ppic
 *
 * Visibilitas: Drafter & PPIC baru melihat work order (list/detail/revisions/files/comments)
 * SETELAH Engineer menyetujui (DISETUJUI/DIPROSES/SELESAI). Sebelum itu hanya Customer & Engineer.
 * Notifikasi "Work Order Baru/Dikirim Ulang" hanya ke Engineer.
 *
 * Batas review 24 jam diperiksa otomatis setiap ada request ke API ini
 * (list / detail / review), jadi tidak perlu cron job.
 */
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/../config/notification_helper.php";
require_once __DIR__ . "/../config/upload_helper.php";
require_once __DIR__ . "/../config/drive_helper.php";
require_once __DIR__ . "/../config/flow-helper.php";
require_once __DIR__ . "/../config/wo_track_helper.php";
require_once __DIR__ . "/../config/mail_helper.php";   // email status Work Order ke customer

header("Content-Type: application/json; charset=UTF-8");

const WO_REVIEW_HOURS = 24;

/* Staf (Engineer/Drafter/PPIC) login seperti biasa. Customer TIDAK login: aksesnya lewat kode lacak
   (lihat config/wo_track_helper.php). Admin yang berperan sebagai Customer melihat semua work order. */
$user = current_user();
if ($user && in_array($user["role"], ["engineer", "drafter", "ppic"], true)) {
    $role = $user["role"];
    $uid  = (int) $user["id"];
} else {
    $role = "customer";
    $uid  = wo_track_is_admin($user) ? (int) $user["id"] : 0;
}
$isCustomer      = ($role === "customer");
$isAdminCustomer = $isCustomer && wo_track_is_admin($user);

/* Drafter & PPIC hanya melihat work order yang SUDAH disetujui Engineer.
   Selama MENUNGGU_ENGINEER / DIKEMBALIKAN, WO hanya terlihat oleh Customer (pemilik) dan Engineer. */
const WO_STATUS_AFTER_APPROVAL = ["DISETUJUI", "DIPROSES", "SELESAI"];
$limitToApproved = in_array($role, ["drafter", "ppic"], true);
function wo_in_approved_sql(): string
{
    return "'" . implode("','", WO_STATUS_AFTER_APPROVAL) . "'";
}
/** Tolak akses Drafter/PPIC ke WO yang belum disetujui Engineer (404 agar tidak membocorkan keberadaannya). */
function wo_require_visible(mysqli $conn, int $woId): void
{
    global $limitToApproved;
    if (!$limitToApproved) return;
    $st = $conn->prepare("SELECT status FROM work_orders WHERE id = ? LIMIT 1");
    $st->bind_param("i", $woId);
    $st->execute();
    $r = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$r || !in_array($r["status"], WO_STATUS_AFTER_APPROVAL, true)) {
        out(["success" => false, "message" => "Work order tidak ditemukan."], 404);
    }
}

function out(array $arr, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($arr, JSON_UNESCAPED_UNICODE);
    exit;
}

/* =====================================================
   TABEL & KOLOM (dibuat / ditambah otomatis)
===================================================== */
$conn->query("CREATE TABLE IF NOT EXISTS work_orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    wo_number VARCHAR(30) NULL,
    created_by INT NOT NULL,
    created_by_name VARCHAR(150) NULL,
    requester_email VARCHAR(190) NOT NULL,
    boss_email VARCHAR(190) NOT NULL,
    pemohon VARCHAR(190) NOT NULL,
    nama_pemohon VARCHAR(190) NOT NULL,
    unit_category VARCHAR(255) NOT NULL,
    request_type VARCHAR(255) NOT NULL,
    output_type VARCHAR(255) NOT NULL,
    title VARCHAR(255) NULL,
    deadline DATE NULL,
    answers LONGTEXT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'MENUNGGU_ENGINEER',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_created_by (created_by),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

function wo_ensure_columns(mysqli $conn): void
{
    $have = [];
    $r = $conn->query("SHOW COLUMNS FROM work_orders");
    while ($c = $r->fetch_assoc()) { $have[$c["Field"]] = true; }

    $add = [
        "submitted_at"     => "DATETIME NULL DEFAULT NULL",
        "review_deadline"  => "DATETIME NULL DEFAULT NULL",
        "reviewed_at"      => "DATETIME NULL DEFAULT NULL",
        "reviewed_by_name" => "VARCHAR(150) NULL DEFAULT NULL",
        "return_reason"    => "VARCHAR(500) NULL DEFAULT NULL",
        "return_type"      => "VARCHAR(10) NULL DEFAULT NULL",   // MANUAL | AUTO
        "engineer_note"    => "VARCHAR(500) NULL DEFAULT NULL",  // catatan saat menyetujui
        "resubmit_count"   => "INT NOT NULL DEFAULT 0",
        "finished_at"      => "DATETIME NULL DEFAULT NULL",      // waktu Drafter menekan "Tandai Selesai"
        // Engineer menyetujui drawing penawaran (setelah Drafter Tandai Selesai). Baru setelah ini WO masuk
        // Riwayat Work Order Drafter. Dikosongkan lagi bila Engineer meminta revisi.
        "drawing_approved_at"      => "DATETIME NULL DEFAULT NULL",
        "drawing_approved_by_name" => "VARCHAR(150) NULL DEFAULT NULL",
        // 1 = WO menjadi SELESAI karena persetujuan ini (Drafter belum Tandai Selesai);
        // dipakai saat persetujuan dibatalkan untuk mengembalikan WO ke DIPROSES
        "drawing_approve_closed"   => "TINYINT(1) NOT NULL DEFAULT 0",
    ];
    $changed = false;
    foreach ($add as $col => $def) {
        if (!isset($have[$col])) { $conn->query("ALTER TABLE work_orders ADD COLUMN $col $def"); $changed = true; }
    }
    // persetujuan drawing sebelum kolom penanda ada: selesai tepat saat disetujui = selesai karena persetujuan
    if (!isset($have["drawing_approve_closed"])) {
        $conn->query("UPDATE work_orders SET drawing_approve_closed = 1
                      WHERE drawing_approved_at IS NOT NULL AND finished_at = drawing_approved_at");
    }
    // WO yang sudah SELESAI sebelum kolom finished_at ada: pakai waktu update terakhir sebagai perkiraan
    $conn->query("UPDATE work_orders SET finished_at = updated_at WHERE status = 'SELESAI' AND finished_at IS NULL");

    // Status lama 'BARU' dianggap menunggu review. Timer 24 jam dimulai dari sekarang
    // supaya data lama tidak langsung dikembalikan otomatis.
    $conn->query("UPDATE work_orders
                  SET status = 'MENUNGGU_ENGINEER',
                      submitted_at = NOW(),
                      review_deadline = DATE_ADD(NOW(), INTERVAL " . WO_REVIEW_HOURS . " HOUR)
                  WHERE status = 'BARU'");
    $conn->query("UPDATE work_orders SET submitted_at = created_at WHERE submitted_at IS NULL");
    $conn->query("ALTER TABLE work_orders ALTER COLUMN status SET DEFAULT 'MENUNGGU_ENGINEER'");
}
wo_ensure_columns($conn);
wo_track_ensure($conn);

/* Work order yang boleh dibuka Customer di request ini: [id => kode]. null = semua (Admin). */
$guestWo = $isAdminCustomer ? null : ($isCustomer ? wo_track_resolve($conn, wo_track_from_request()) : []);

/** Customer boleh membuka work order ini? (staf selalu boleh; batas status Drafter/PPIC dicek terpisah) */
function wo_customer_can(int $woId): bool
{
    global $isCustomer, $guestWo;
    return !$isCustomer || $guestWo === null || isset($guestWo[$woId]);
}

/** Customer tanpa login membuka PDF di tab baru, jadi kodenya ikut di link. */
function wo_code_qs(int $woId): string
{
    global $isCustomer, $guestWo;
    return ($isCustomer && $guestWo !== null && isset($guestWo[$woId])) ? "&code=" . $guestWo[$woId] : "";
}

/* Tahap 2: drawing penawaran yang diupload Drafter, menempel ke work order (belum ada PO/project) */
$conn->query("CREATE TABLE IF NOT EXISTS work_order_files (
    id INT AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT NOT NULL,
    kind VARCHAR(20) NOT NULL DEFAULT 'PENAWARAN',
    title VARCHAR(200) NOT NULL,
    note VARCHAR(500) NULL,
    pdf_path VARCHAR(255) NULL,
    pdf_name VARCHAR(255) NULL,
    dwg_path VARCHAR(255) NULL,
    dwg_name VARCHAR(255) NULL,
    uploaded_by INT NOT NULL,
    uploaded_by_name VARCHAR(150) NULL,
    uploaded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_wo (work_order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

/* Kolom folder: nama folder asal drawing (kalau Drafter upload satu folder), kosong untuk file lepas */
$colFolder = $conn->query("SHOW COLUMNS FROM work_order_files LIKE 'folder'");
if ($colFolder && $colFolder->num_rows === 0) {
    $conn->query("ALTER TABLE work_order_files ADD COLUMN folder VARCHAR(255) NULL DEFAULT NULL AFTER title");
}

/* Revisi drawing penawaran: upload ulang dengan NAMA yang sama = revisi baru (Rev 0, 1, 2, ...).
   Hanya revisi terbaru yang is_active = 1; revisi lama tetap tersimpan sebagai riwayat. */
$colRev = $conn->query("SHOW COLUMNS FROM work_order_files LIKE 'revision_no'");
if ($colRev && $colRev->num_rows === 0) {
    $conn->query("ALTER TABLE work_order_files ADD COLUMN revision_no INT NOT NULL DEFAULT 0 AFTER folder");
    $conn->query("ALTER TABLE work_order_files ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER revision_no");
}

$conn->query("CREATE TABLE IF NOT EXISTS work_order_comments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT NOT NULL,
    file_id INT NOT NULL,
    comment VARCHAR(1000) NOT NULL,
    created_by INT NOT NULL,
    created_by_name VARCHAR(150) NULL,
    created_by_role VARCHAR(20) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_wo (work_order_id),
    INDEX idx_file (file_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

/* Permintaan revisi drawing penawaran dari Engineer ke Drafter (WO dibuka lagi ke DIPROSES).
   resolved_at terisi saat Drafter menandai SELESAI lagi. */
$conn->query("CREATE TABLE IF NOT EXISTS work_order_revreq (
    id INT AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT NOT NULL,
    note VARCHAR(1000) NOT NULL,
    created_by INT NOT NULL,
    created_by_name VARCHAR(150) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL DEFAULT NULL,
    INDEX idx_wo (work_order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

/* Riwayat revisi: tiap Submit / Resubmit = 1 baris (Rev 0, 1, 2, ...) lengkap dengan PDF, status, dan komentar */
$conn->query("CREATE TABLE IF NOT EXISTS work_order_revisions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    work_order_id INT NOT NULL,
    rev_no INT NOT NULL DEFAULT 0,
    pdf_path VARCHAR(255) NULL,
    pdf_name VARCHAR(255) NULL,
    answers_snapshot LONGTEXT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'MENUNGGU_ENGINEER',
    submitted_by INT NULL,
    submitted_by_name VARCHAR(150) NULL,
    submitted_at DATETIME NOT NULL,
    decision_note VARCHAR(500) NULL,
    decided_by_name VARCHAR(150) NULL,
    decided_at DATETIME NULL,
    return_type VARCHAR(10) NULL,
    UNIQUE KEY uq_wo_rev (work_order_id, rev_no),
    INDEX idx_wo (work_order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

wo_attach_relative_migrate($conn);   // link lampiran lama http://localhost/... -> tanpa alamat server

/** Catat keputusan pada revisi terbaru yang masih menunggu review. */
function wo_rev_decide(mysqli $conn, int $woId, string $status, ?string $note, ?string $by, string $returnType): void
{
    $st = $conn->prepare("UPDATE work_order_revisions
                          SET status = ?, decision_note = ?, decided_by_name = ?, decided_at = NOW(), return_type = ?
                          WHERE work_order_id = ? AND status = 'MENUNGGU_ENGINEER'
                          ORDER BY rev_no DESC LIMIT 1");
    if (!$st) return;
    $st->bind_param("ssssi", $status, $note, $by, $returnType, $woId);
    $st->execute();
    $st->close();
}

/** Validasi file PDF kiriman browser (hasil generate saat Submit). Return pesan error atau null. */
function wo_check_pdf($f): ?string
{
    if (!is_array($f) || !isset($f["error"]) || is_array($f["error"]) || $f["error"] === UPLOAD_ERR_NO_FILE) {
        return "PDF work order belum terbentuk. Coba kirim ulang.";
    }
    if ($f["error"] !== UPLOAD_ERR_OK) return "Upload PDF gagal (kode error " . $f["error"] . "). Periksa batas upload_max_filesize / post_max_size PHP.";
    if ($f["size"] > 25 * 1024 * 1024) return "Ukuran PDF melebihi 25 MB.";
    $fh = @fopen($f["tmp_name"], "rb");
    $head = $fh ? fread($fh, 5) : "";
    if ($fh) fclose($fh);
    if ($head !== "%PDF-") return "File PDF tidak valid.";
    return null;
}

/** Simpan PDF revisi di uploads/workorder/rev/. Return ["success", "path", "name"]. */
function wo_store_pdf(array $f, string $woNo, int $rev): array
{
    $dir  = wo_private_dir("rev");
    $safe = preg_replace('/[^A-Za-z0-9_-]/', "_", $woNo);
    $file = $safe . "_rev" . $rev . "_" . date("YmdHis") . "_" . bin2hex(random_bytes(3)) . ".pdf";
    if (!@move_uploaded_file($f["tmp_name"], $dir . $file)) return ["success" => false];
    return ["success" => true, "path" => "uploads/workorder/rev/" . $file, "name" => "Work-Order-" . $safe . "-Rev" . $rev . ".pdf"];
}

function wo_rev_insert(mysqli $conn, int $woId, int $rev, array $pdf, string $json, int $uid, string $by): bool
{
    $st = $conn->prepare("INSERT INTO work_order_revisions
        (work_order_id, rev_no, pdf_path, pdf_name, answers_snapshot, status, submitted_by, submitted_by_name, submitted_at)
        VALUES (?, ?, ?, ?, ?, 'MENUNGGU_ENGINEER', ?, ?, NOW())");
    if (!$st) return false;
    $st->bind_param("iisssis", $woId, $rev, $pdf["path"], $pdf["name"], $json, $uid, $by);
    $ok = $st->execute();
    $st->close();
    return $ok;
}

/**
 * Nomor WO berurutan per bulan: WO-YYYYMM-0001, 0002, ...
 * Nomor baru = nomor terbesar bulan ini + 1; nomor WO yang dihapus tidak dipakai lagi.
 * Panggil saat GET_LOCK('simdotek_wo_number') masih dipegang supaya tidak kembar.
 */
function wo_next_number(mysqli $conn, int $exceptId = 0): string
{
    require_once __DIR__ . "/../config/doc_number_helper.php";
    return doc_number($conn, "work_orders", "wo_number", "WO-" . date("Ym") . "-", $exceptId);
}

/* Customer tidak login, jadi tidak punya lonceng notifikasi: kabar untuk Customer tampil
   di halaman lacak work order (status, alasan dikembalikan, riwayat revisi). */
function wo_notify(mysqli $conn, string $title, string $msg, array $roles, string $actor): void
{
    try { create_notification($conn, "workorder", $title, $msg, $roles, null, $actor); }
    catch (Throwable $e) { /* notifikasi gagal tidak boleh membatalkan proses utama */ }
}

/** Judul berkas di Dokumen Engineer project untuk satu drawing penawaran (memuat nomor revisi). */
function wo_pen_eng_title(string $no, string $title, int $rev): string
{
    return mb_substr("Drawing Penawaran " . $no . " - " . $title . " (Rev." . $rev . ")", 0, 200);
}

/** Jumlah drawing penawaran revisi terbaru WO yang belum ada di Dokumen Engineer project-nya. */
function wo_pen_unsent(mysqli $conn, int $woId, string $no, int $projectId): int
{
    $have = [];
    $st = $conn->prepare("SELECT title FROM engineer_files WHERE project_id = ?");
    $st->bind_param("i", $projectId);
    $st->execute();
    $rs = $st->get_result();
    while ($e = $rs->fetch_assoc()) $have[mb_strtolower($e["title"], "UTF-8")] = true;
    $st->close();
    $n = 0;
    $st = $conn->prepare("SELECT title, revision_no FROM work_order_files WHERE work_order_id = ? AND is_active = 1");
    $st->bind_param("i", $woId);
    $st->execute();
    $rs = $st->get_result();
    while ($f = $rs->fetch_assoc()) {
        if (!isset($have[mb_strtolower(wo_pen_eng_title($no, $f["title"], (int) $f["revision_no"]), "UTF-8")])) $n++;
    }
    $st->close();
    return $n;
}

/* =====================================================
   AUTO-KEMBALI: lewat 24 jam belum direview Engineer
===================================================== */
function wo_expire_overdue(mysqli $conn): void
{
    $res = $conn->query("SELECT id, wo_number, title FROM work_orders
                         WHERE status = 'MENUNGGU_ENGINEER'
                           AND review_deadline IS NOT NULL AND review_deadline <= NOW()");
    if (!$res || $res->num_rows === 0) return;

    $reason = "Dikembalikan otomatis: belum direview Engineer dalam " . WO_REVIEW_HOURS . " jam. Silakan kirim ulang.";
    $up = $conn->prepare("UPDATE work_orders
                          SET status = 'DIKEMBALIKAN', return_type = 'AUTO', return_reason = ?,
                              reviewed_at = NOW(), reviewed_by_name = NULL
                          WHERE id = ? AND status = 'MENUNGGU_ENGINEER'");
    while ($r = $res->fetch_assoc()) {
        $id = (int) $r["id"];
        $up->bind_param("si", $reason, $id);
        $up->execute();
        if ($up->affected_rows > 0) {
            wo_rev_decide($conn, $id, "DIKEMBALIKAN", $reason, null, "AUTO");
            $no = $r["wo_number"] ?: ("#" . $id);
            wo_notify($conn, "Work Order Dikembalikan Otomatis",
                "Work order " . $no . " (" . $r["title"] . ") melewati batas review " . WO_REVIEW_HOURS . " jam dan dikembalikan ke Customer.",
                ["engineer"], "system");
            wo_mail($conn, $id, "returned", $reason);
        }
    }
    $up->close();
}
wo_expire_overdue($conn);

/* Daftar email atasan yang diizinkan (sama dengan pilihan di Google Form) */
$BOSS_EMAILS = [
    "atasan1@contoh.co.id",
    "atasan2@contoh.co.id",
    "atasan3@contoh.co.id",
    "atasan4@contoh.co.id",
];

/** Validasi isian form; kembalikan [data, pesanError]. */
function wo_validate(array $ans, array $BOSS_EMAILS): array
{
    $get = function (string $k, int $max = 255) use ($ans): string {
        $v = isset($ans[$k]) && is_scalar($ans[$k]) ? trim((string) $ans[$k]) : "";
        return mb_substr($v, 0, $max);
    };
    $d = [
        "email"   => $get("email", 190),
        "boss"    => $get("boss_email", 190),
        "pemohon" => $get("pemohon", 190),
        "nama"    => $get("nama_pemohon", 190),
        "unit"    => $get("kategori_unit"),
        "jenis"   => $get("jenis_permintaan"),
        "output"  => $get("jenis_output"),
        "title"   => $get("judul"),
        "dl"      => $get("deadline", 10),
    ];
    $req = ["Email" => $d["email"], "Email atasan" => $d["boss"], "Pemohon" => $d["pemohon"],
            "Nama pemohon" => $d["nama"], "Kategori unit" => $d["unit"],
            "Jenis permintaan gambar" => $d["jenis"], "Jenis output" => $d["output"]];
    foreach ($req as $label => $v) {
        if ($v === "" || $v === "__other__") return [$d, "$label wajib diisi."];
    }
    if (!filter_var($d["email"], FILTER_VALIDATE_EMAIL)) return [$d, "Format email tidak valid."];
    if (!in_array(strtolower($d["boss"]), $BOSS_EMAILS, true)) return [$d, "Email atasan tidak dikenali."];
    if (strtolower($d["boss"]) === strtolower($d["email"])) return [$d, "Email atasan tidak boleh sama dengan email pemohon."];

    if ($d["title"] === "") $d["title"] = "Work Order - " . $d["unit"];
    $d["deadline"] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $d["dl"]) ? $d["dl"] : null;
    return [$d, null];
}

$action = $_REQUEST["action"] ?? "list";

/* ---------- TRACK: cek 1 kode lacak (Customer menambahkan work order ke daftarnya) ---------- */
if ($action === "track") {
    $code = wo_track_normalize((string) ($_GET["code"] ?? ""));
    $map  = $code !== "" ? wo_track_resolve($conn, [$code]) : [];
    if (!$map) out(["success" => false, "message" => "Kode lacak tidak ditemukan. Periksa lagi penulisannya."], 404);
    $id = (int) array_key_first($map);
    $st = $conn->prepare("SELECT id, wo_number, title, status FROM work_orders WHERE id = ? LIMIT 1");
    $st->bind_param("i", $id);
    $st->execute();
    $r = $st->get_result()->fetch_assoc();
    $st->close();
    out(["success" => true, "data" => [
        "id" => (int) $r["id"], "wo_number" => $r["wo_number"], "title" => $r["title"],
        "status" => $r["status"], "track_code" => $code, "track_label" => wo_track_format($code),
    ]]);
}

/* ---------- LIST ---------- */
if ($action === "list") {
    $cols = "id, wo_number, requester_email, pemohon, nama_pemohon, unit_category,
             request_type, output_type, title, deadline, status, created_at,
             submitted_at, review_deadline, reviewed_at, reviewed_by_name,
             return_reason, return_type, resubmit_count, engineer_note, track_code,
             drawing_approved_at, drawing_approved_by_name,
             (SELECT COUNT(*) FROM work_order_files f WHERE f.work_order_id = work_orders.id AND f.is_active = 1) AS file_count,
             (SELECT COUNT(*) FROM work_order_revreq q WHERE q.work_order_id = work_orders.id AND q.resolved_at IS NULL) AS open_revreq,
             (SELECT rv.id FROM work_order_revisions rv
               WHERE rv.work_order_id = work_orders.id AND rv.pdf_path IS NOT NULL
               ORDER BY rv.rev_no DESC LIMIT 1) AS wo_rev_id,
             GREATEST(TIMESTAMPDIFF(SECOND, NOW(), review_deadline), 0) AS seconds_left";
    if ($isCustomer && $guestWo !== null) {
        if (!$guestWo) out(["success" => true, "data" => []]);
        $ids = implode(",", array_map("intval", array_keys($guestWo)));
        $st = $conn->prepare("SELECT $cols FROM work_orders WHERE id IN ($ids) ORDER BY id DESC");
    } elseif ($limitToApproved) {
        $st = $conn->prepare("SELECT $cols FROM work_orders WHERE status IN (" . wo_in_approved_sql() . ") ORDER BY id DESC LIMIT 200");
    } else {
        $st = $conn->prepare("SELECT $cols FROM work_orders ORDER BY id DESC LIMIT 200");
    }
    $st->execute();
    $res  = $st->get_result();
    $rows = [];
    while ($r = $res->fetch_assoc()) {
        $r["id"] = (int) $r["id"];
        $r["resubmit_count"] = (int) $r["resubmit_count"];
        $r["file_count"] = $isCustomer ? null : (int) $r["file_count"];   // drawing penawaran bersifat internal
        $r["open_revreq"] = $isCustomer ? null : (int) $r["open_revreq"];
        $r["wo_pdf_url"] = $r["wo_rev_id"] ? "workorder/pdf.php?id=" . (int) $r["wo_rev_id"] . wo_code_qs($r["id"]) : null;
        unset($r["wo_rev_id"]);
        $r["seconds_left"] = $r["status"] === "MENUNGGU_ENGINEER" ? (int) $r["seconds_left"] : null;
        $r["track_label"]  = wo_track_format($r["track_code"]);
        $rows[] = $r;
    }
    $st->close();
    out(["success" => true, "data" => $rows]);
}

/* ---------- DETAIL ---------- */
if ($action === "detail") {
    $id = (int) ($_GET["id"] ?? 0);
    if ($id <= 0) out(["success" => false, "message" => "ID tidak valid."], 400);

    $st = $conn->prepare("SELECT *, GREATEST(TIMESTAMPDIFF(SECOND, NOW(), review_deadline), 0) AS seconds_left
                          FROM work_orders WHERE id = ? LIMIT 1");
    $st->bind_param("i", $id);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$row || !wo_customer_can($id)
        || ($limitToApproved && !in_array($row["status"], WO_STATUS_AFTER_APPROVAL, true))) {
        out(["success" => false, "message" => "Work order tidak ditemukan."], 404);
    }
    $row["id"]          = (int) $row["id"];
    $row["track_label"] = wo_track_format($row["track_code"]);
    $row["answers"] = json_decode($row["answers"] ?? "{}", true) ?: new stdClass();
    // path salinan gambar di server tidak dikirim ke browser; cukup daftar field yang punya gambar
    $row["img_keys"] = [];
    if (is_array($row["answers"])) {
        if (isset($row["answers"]["_local"]) && is_array($row["answers"]["_local"])) {
            $row["img_keys"] = array_keys($row["answers"]["_local"]);
        }
        unset($row["answers"]["_local"]);
    }
    $row["seconds_left"] = $row["status"] === "MENUNGGU_ENGINEER" ? (int) $row["seconds_left"] : null;

    // permintaan revisi drawing penawaran (internal: tidak dikirim ke Customer), terbaru di atas
    $row["revreqs"] = [];
    if (!$isCustomer) {
        $q = $conn->prepare("SELECT id, note, created_by_name, created_at, resolved_at
                             FROM work_order_revreq WHERE work_order_id = ? ORDER BY id DESC");
        $q->bind_param("i", $id);
        $q->execute();
        $rs = $q->get_result();
        while ($x = $rs->fetch_assoc()) { $x["id"] = (int) $x["id"]; $row["revreqs"][] = $x; }
        $q->close();
    }
    out(["success" => true, "data" => $row]);
}

/* ---------- IMG: gambar lampiran (salinan privat) untuk PDF ---------- */
if ($action === "img") {
    $id  = (int) ($_GET["id"] ?? 0);
    $key = preg_replace('/[^a-z0-9_]/', "", (string) ($_GET["key"] ?? ""));
    $st = $conn->prepare("SELECT created_by, answers FROM work_orders WHERE id = ? LIMIT 1");
    $st->bind_param("i", $id);
    $st->execute();
    $r = $st->get_result()->fetch_assoc();
    $st->close();
    if ($r && !wo_customer_can($id)) $r = null;
    $a    = $r ? (json_decode($r["answers"] ?? "{}", true) ?: []) : [];
    $rel  = (is_array($a["_local"] ?? null) && isset($a["_local"][$key])) ? $a["_local"][$key] : "";
    $path = $rel ? realpath(__DIR__ . "/../" . $rel) : false;
    $root = realpath(__DIR__ . "/../uploads/workorder/img");
    if (!$path || !$root || !is_file($path) || strpos($path, $root) !== 0) {
        http_response_code(404);
        header("Content-Type: text/plain; charset=UTF-8");
        exit("Gambar tidak tersedia.");
    }
    $mimes = ["jpg" => "image/jpeg", "jpeg" => "image/jpeg", "png" => "image/png", "gif" => "image/gif", "webp" => "image/webp", "bmp" => "image/bmp"];
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    header_remove("Content-Type");
    header("X-Content-Type-Options: nosniff");
    header("Content-Type: " . ($mimes[$ext] ?? "application/octet-stream"));
    header("Content-Length: " . filesize($path));
    header("Cache-Control: private, max-age=0, must-revalidate");
    readfile($path);
    exit;
}

/* ---------- ATTACH: lampiran yang disimpan di server (mode tanpa Google Drive) ---------- */
if ($action === "attach") {
    // Seperti link Drive "siapa pun yang punya link": nama file berawalan 24 karakter acak (tidak bisa ditebak)
    // dan link-nya hanya ada di PDF / detail work order. Link di PDF dibuka di tab baru tanpa login
    // maupun kode lacak, jadi tidak dicek di sini. Folder att/ sendiri tetap tertutup (.htaccess).
    $f    = basename((string) ($_GET["f"] ?? ""));
    $root = realpath(__DIR__ . "/../uploads/workorder/att");
    $path = $root ? realpath($root . DIRECTORY_SEPARATOR . $f) : false;
    if ($f === "" || !$path || strpos($path, $root) !== 0 || !is_file($path)) {
        http_response_code(404);
        header("Content-Type: text/plain; charset=UTF-8");
        exit("Lampiran tidak ditemukan.");
    }
    $mimes = ["pdf" => "application/pdf", "jpg" => "image/jpeg", "jpeg" => "image/jpeg",
              "png" => "image/png", "gif" => "image/gif", "webp" => "image/webp", "bmp" => "image/bmp"];
    $ext    = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $show   = substr($f, 25);   // buang awalan acak (24 karakter + "_")
    $inline = isset($mimes[$ext]);
    header_remove("Content-Type");
    header("X-Content-Type-Options: nosniff");
    header("Content-Type: " . ($mimes[$ext] ?? "application/octet-stream"));
    header("Content-Disposition: " . ($inline ? "inline" : "attachment") . '; filename="' . addslashes($show) . '"');
    header("Content-Length: " . filesize($path));
    header("Cache-Control: private, max-age=0, must-revalidate");
    readfile($path);
    exit;
}

/* ---------- REVISIONS: riwayat pengiriman, PDF, status, dan komentar revisi ---------- */
if ($action === "revisions") {
    $id = (int) ($_GET["id"] ?? 0);
    $st = $conn->prepare("SELECT id FROM work_orders WHERE id = ? LIMIT 1");
    $st->bind_param("i", $id);
    $st->execute();
    $own = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$own || !wo_customer_can($id)) {
        out(["success" => false, "message" => "Work order tidak ditemukan."], 404);
    }
    wo_require_visible($conn, $id);
    $st = $conn->prepare("SELECT id, rev_no, pdf_path, status, submitted_by_name, submitted_at,
                                 decision_note, decided_by_name, decided_at, return_type
                          FROM work_order_revisions WHERE work_order_id = ? ORDER BY rev_no DESC");
    $st->bind_param("i", $id);
    $st->execute();
    $res = $st->get_result();
    $list = [];
    while ($r = $res->fetch_assoc()) {
        $rid = (int) $r["id"];
        $list[] = [
            "id"                => $rid,
            "rev_no"            => (int) $r["rev_no"],
            "status"            => $r["status"],
            "submitted_by_name" => $r["submitted_by_name"],
            "submitted_at"      => $r["submitted_at"],
            "decision_note"     => $r["decision_note"],
            "decided_by_name"   => $r["decided_by_name"],
            "decided_at"        => $r["decided_at"],
            "return_type"       => $r["return_type"],
            "pdf_url"           => $r["pdf_path"] ? "workorder/pdf.php?id=" . $rid . wo_code_qs($id) : null,
            "download_url"      => $r["pdf_path"] ? "workorder/pdf.php?id=" . $rid . "&download=1" . wo_code_qs($id) : null,
        ];
    }
    $st->close();
    out(["success" => true, "data" => $list]);
}

/* ---------- PACKING_LIST: PDF Packing List yang dikirim QC ke Customer (qc/API.php pdf_send) ---------- */
function wo_packing_rows(mysqli $conn, int $woId, int $pdfId = 0): array
{
    $t = $conn->query("SHOW COLUMNS FROM qc_packing_pdf LIKE 'work_order_id'");
    if (!$t || !$t->num_rows) return [];   // tabel/kolom belum dibuat = belum pernah ada kiriman
    $sql = "SELECT id, original_name, stored_name, file_size, note, sent_by_name, sent_at
            FROM qc_packing_pdf WHERE target = 'customer' AND work_order_id = ?" . ($pdfId ? " AND id = ?" : "") . " ORDER BY id DESC";
    $st = $conn->prepare($sql);
    if ($pdfId) $st->bind_param("ii", $woId, $pdfId); else $st->bind_param("i", $woId);
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    return $rows;
}

if ($action === "packing_list") {
    $id = (int) ($_GET["id"] ?? 0);
    if ($id <= 0 || !wo_customer_can($id)) out(["success" => false, "message" => "Work order tidak ditemukan."], 404);
    $list = [];
    try {
        foreach (wo_packing_rows($conn, $id) as $r) {
            $base = "workorder/API.php?action=packing_pdf&id=" . $id . "&pid=" . (int) $r["id"] . wo_code_qs($id);
            $list[] = [
                "id"           => (int) $r["id"],
                "name"         => $r["original_name"],
                "size"         => (int) $r["file_size"],
                "note"         => $r["note"],
                "sent_by_name" => $r["sent_by_name"],
                "sent_at"      => $r["sent_at"],
                "view_url"     => $base,
                "download_url" => $base . "&download=1",
            ];
        }
    } catch (Throwable $e) { $list = []; }
    out(["success" => true, "data" => $list]);
}

if ($action === "packing_pdf") {
    $id  = (int) ($_GET["id"] ?? 0);
    $pid = (int) ($_GET["pid"] ?? 0);
    $r = null;
    if ($id > 0 && $pid > 0 && wo_customer_can($id)) {
        try { $r = wo_packing_rows($conn, $id, $pid)[0] ?? null; } catch (Throwable $e) { $r = null; }
    }
    $root = realpath(__DIR__ . "/../uploads/qc_folder/pdf");
    $path = $r ? realpath(__DIR__ . "/../uploads/qc_folder/pdf/" . basename($r["stored_name"])) : false;
    if (!$path || !$root || !is_file($path) || strpos($path, $root) !== 0) {
        http_response_code(404);
        header("Content-Type: text/plain; charset=UTF-8");
        exit("PDF Packing List tidak tersedia.");
    }
    $name = preg_replace('/[\r\n"\\\\]/', "", $r["original_name"] ?: "packing-list.pdf");
    header_remove("Content-Type");
    header("X-Content-Type-Options: nosniff");
    header("Content-Type: application/pdf");
    header("Content-Disposition: " . (isset($_GET["download"]) ? "attachment" : "inline") . '; filename="' . $name . '"');
    header("Content-Length: " . filesize($path));
    header("Cache-Control: private, max-age=0, must-revalidate");
    readfile($path);
    exit;
}

/* ---------- FILES: daftar drawing penawaran (internal, bukan untuk customer) ---------- */
if ($action === "files") {
    if ($isCustomer) out(["success" => false, "message" => "Tidak punya akses."], 403);
    $id = (int) ($_GET["id"] ?? 0);
    if ($id <= 0) out(["success" => false, "message" => "ID tidak valid."], 400);
    wo_require_visible($conn, $id);

    // semua revisi; yang aktif (terbaru) jadi baris utama, revisi lama masuk "history" drawing yang sama
    $st = $conn->prepare("SELECT id, title, folder, revision_no, is_active, note, pdf_name, dwg_name, pdf_path, dwg_path, uploaded_by_name, uploaded_at
                          FROM work_order_files WHERE work_order_id = ? ORDER BY id DESC");
    $st->bind_param("i", $id);
    $st->execute();
    $res = $st->get_result();
    $files = []; $old = [];
    while ($f = $res->fetch_assoc()) {
        $row = [
            "id"               => (int) $f["id"],
            "title"            => $f["title"],
            "folder"           => $f["folder"],
            "revision_no"      => (int) $f["revision_no"],
            "note"             => $f["note"],
            "pdf_name"         => $f["pdf_name"],
            "dwg_name"         => $f["dwg_name"],
            "pdf_url"          => $f["pdf_path"] ? "workorder/file.php?id=" . (int) $f["id"] . "&type=pdf" : null,
            "dwg_url"          => $f["dwg_path"] ? "workorder/file.php?id=" . (int) $f["id"] . "&type=dwg" : null,
            "uploaded_by_name" => $f["uploaded_by_name"],
            "uploaded_at"      => $f["uploaded_at"],
        ];
        if ((int) $f["is_active"] === 1) { $row["history"] = []; $files[] = $row; }
        else { $old[mb_strtolower($f["title"], "UTF-8")][] = $row; }
    }
    $st->close();
    foreach ($files as &$fr) { $fr["history"] = $old[mb_strtolower($fr["title"], "UTF-8")] ?? []; }
    unset($fr);
    out(["success" => true, "data" => $files]);
}

/* ---------- COMMENTS: daftar komentar drawing (internal) ---------- */
if ($action === "comments") {
    // komentar drawing penawaran hanya urusan Engineer <-> Drafter (PPIC & Customer tidak)
    if (!in_array($role, ["engineer", "drafter"], true)) out(["success" => false, "message" => "Tidak punya akses."], 403);
    $id = (int) ($_GET["id"] ?? 0);
    if ($id <= 0) out(["success" => false, "message" => "ID tidak valid."], 400);
    wo_require_visible($conn, $id);

    $st = $conn->prepare("SELECT id, file_id, comment, created_by, created_by_name, created_by_role, created_at
                          FROM work_order_comments WHERE work_order_id = ? ORDER BY id ASC");
    $st->bind_param("i", $id);
    $st->execute();
    $res = $st->get_result();
    $list = [];
    while ($c = $res->fetch_assoc()) {
        $list[] = [
            "id"              => (int) $c["id"],
            "file_id"         => (int) $c["file_id"],
            "comment"         => $c["comment"],
            "created_by_name" => $c["created_by_name"],
            "created_by_role" => $c["created_by_role"],
            "created_at"      => $c["created_at"],
            "mine"            => ((int) $c["created_by"] === $uid),
        ];
    }
    $st->close();
    out(["success" => true, "data" => $list]);
}

/* ---------- HISTORY: riwayat semua work order yang pernah dikirim Customer (khusus Engineer) ---------- */
if ($action === "history") {
    if ($role !== "engineer") out(["success" => false, "message" => "Tidak punya akses."], 403);
    flow_ensure_tables($conn);
    $res = $conn->query("SELECT w.id, w.wo_number, w.title, w.pemohon, w.nama_pemohon, w.unit_category,
                                w.output_type, w.deadline, w.status, w.created_at, w.submitted_at,
                                w.reviewed_at, w.reviewed_by_name, w.resubmit_count, w.drawing_approved_at,
                                (SELECT COUNT(*) FROM work_order_revisions r WHERE r.work_order_id = w.id) AS rev_count,
                                (SELECT COUNT(*) FROM work_order_files f WHERE f.work_order_id = w.id AND f.is_active = 1) AS file_count,
                                pf.project_id, p.po_number, p.project_name,
                                (SELECT COUNT(*) FROM work_order_revisions rv
                                  WHERE rv.work_order_id = w.id AND rv.status = 'DISETUJUI' AND rv.pdf_path IS NOT NULL) AS approved_docs,
                                (SELECT COUNT(*) FROM engineer_files ef
                                  WHERE ef.project_id = pf.project_id AND ef.title LIKE 'Dokumen Customer %') AS doc_sent
                         FROM work_orders w
                         LEFT JOIN project_flow pf ON pf.work_order_id = w.id
                         LEFT JOIN projects p ON p.id = pf.project_id
                         WHERE w.status <> 'MENUNGGU_ENGINEER'   -- yang belum diputuskan cukup di tab Review
                         ORDER BY w.id DESC LIMIT 500");
    if (!$res) out(["success" => false, "message" => "Query gagal: " . $conn->error], 500);
    $rows = [];
    while ($r = $res->fetch_assoc()) {
        $r["id"]           = (int) $r["id"];
        $r["rev_count"]    = (int) $r["rev_count"];
        $r["file_count"]   = (int) $r["file_count"];
        $r["project_id"]   = $r["project_id"] !== null ? (int) $r["project_id"] : null;
        $r["resubmit_count"] = (int) $r["resubmit_count"];
        $r["approved_docs"]  = (int) $r["approved_docs"];
        $r["doc_sent"]       = (int) $r["doc_sent"] > 0;
        $r["drawing_fix"]    = $r["status"] === "SELESAI" && !empty($r["drawing_approved_at"]);
        // drawing penawaran (revisi terbaru) yang belum masuk Dokumen Engineer project
        $r["pen_unsent"]     = $r["project_id"] ? wo_pen_unsent($conn, $r["id"], $r["wo_number"] ?: ("#" . $r["id"]), $r["project_id"]) : 0;
        $rows[] = $r;
    }
    out(["success" => true, "data" => $rows]);
}

/* ---------- FILES_ALL: riwayat semua dokumen/drawing penawaran per work order (Engineer, Drafter, PPIC) ---------- */
if ($action === "files_all") {
    if ($isCustomer) out(["success" => false, "message" => "Tidak punya akses."], 403);
    $where = "WHERE f.is_active = 1";   // revisi lama tidak ikut; cukup versi terbaru
    if ($limitToApproved) $where .= " AND w.status IN (" . wo_in_approved_sql() . ")";
    // Riwayat Drafter: hanya WO yang drawing penawarannya sudah disetujui Engineer
    if ($role === "drafter") $where .= " AND w.drawing_approved_at IS NOT NULL";
    $res = $conn->query("SELECT f.id, f.work_order_id, f.title, f.folder, f.revision_no, f.note, f.pdf_name, f.dwg_name, f.pdf_path, f.dwg_path,
                                f.uploaded_by_name, f.uploaded_at,
                                w.wo_number, w.title AS wo_title, w.status AS wo_status, w.nama_pemohon,
                                (SELECT rv.id FROM work_order_revisions rv
                                  WHERE rv.work_order_id = w.id AND rv.pdf_path IS NOT NULL
                                  ORDER BY rv.rev_no DESC LIMIT 1) AS wo_rev_id,
                                (SELECT COUNT(*) FROM work_order_comments c WHERE c.file_id = f.id) AS cmt_count
                         FROM work_order_files f
                         JOIN work_orders w ON w.id = f.work_order_id
                         $where
                         ORDER BY f.id DESC LIMIT 500");
    if (!$res) out(["success" => false, "message" => "Query gagal: " . $conn->error], 500);
    $rows = [];
    while ($f = $res->fetch_assoc()) {
        $rows[] = [
            "id"               => (int) $f["id"],
            "work_order_id"    => (int) $f["work_order_id"],
            "wo_number"        => $f["wo_number"],
            "wo_title"         => $f["wo_title"],
            "wo_status"        => $f["wo_status"],
            "wo_pdf_url"       => $f["wo_rev_id"] ? "workorder/pdf.php?id=" . (int) $f["wo_rev_id"] : null,
            "nama_pemohon"     => $f["nama_pemohon"],
            "title"            => $f["title"],
            "folder"           => $f["folder"],
            "revision_no"      => (int) $f["revision_no"],
            "note"             => $f["note"],
            "pdf_name"         => $f["pdf_name"],
            "dwg_name"         => $f["dwg_name"],
            "pdf_url"          => $f["pdf_path"] ? "workorder/file.php?id=" . (int) $f["id"] . "&type=pdf" : null,
            "dwg_url"          => $f["dwg_path"] ? "workorder/file.php?id=" . (int) $f["id"] . "&type=dwg" : null,
            "uploaded_by_name" => $f["uploaded_by_name"],
            "uploaded_at"      => $f["uploaded_at"],
            "cmt_count"        => (int) $f["cmt_count"],
        ];
    }
    out(["success" => true, "data" => $rows]);
}

/* ---------- selebihnya harus POST ---------- */
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    out(["success" => false, "message" => "Method tidak diperbolehkan."], 405);
}

/* ---------- STAGE_FILES: customer upload lampiran ke Google Drive (sebelum Submit) ---------- */
if ($action === "stage_files") {
    if (!$isCustomer) out(["success" => false, "message" => "Hanya customer yang dapat mengupload lampiran."], 403);
    if (!$isAdminCustomer && !wo_rate_allow($conn, "stage", 60)) {
        out(["success" => false, "message" => "Terlalu banyak upload dari perangkat ini. Coba lagi dalam 1 jam."], 429);
    }
    [$res, $err] = wo_stage_files();
    if ($err) out(["success" => false, "message" => $err], 422);
    out(["success" => true, "data" => $res]);
}

/* ---------- CREATE: hanya customer ---------- */
if ($action === "create") {
    if (!$isCustomer) out(["success" => false, "message" => "Hanya customer yang dapat membuat work order."], 403);

    $ans = json_decode($_POST["answers"] ?? "", true);
    if (!is_array($ans)) out(["success" => false, "message" => "Data formulir tidak valid."], 400);
    [$d, $err] = wo_validate($ans, $BOSS_EMAILS);
    if ($err) out(["success" => false, "message" => $err], 422);

    // PDF hasil generate + lampiran (link Drive dari tahap stage_files)
    $pdfErr = wo_check_pdf($_FILES["pdf_file"] ?? null);
    if ($pdfErr) out(["success" => false, "message" => $pdfErr], 422);
    $errFile = wo_apply_stage($ans, []);
    if ($errFile) out(["success" => false, "message" => $errFile], 422);
    if (!$isAdminCustomer && !wo_rate_allow($conn, "create", 10)) {
        out(["success" => false, "message" => "Terlalu banyak work order dari perangkat ini. Coba lagi dalam 1 jam."], 429);
    }

    // tanpa login: created_by = 0 dan nama diambil dari isian "Nama Pemohon"
    $name = $isAdminCustomer ? (string) ($user["name"] ?? "Administrator") : $d["nama"];
    $json = json_encode($ans, JSON_UNESCAPED_UNICODE);
    $hours = WO_REVIEW_HOURS;

    $conn->query("SELECT GET_LOCK('simdotek_wo_number', 10)");   // cegah nomor kembar kalau 2 customer submit bersamaan
    $ins = $conn->prepare(
        "INSERT INTO work_orders
            (created_by, created_by_name, requester_email, boss_email, pemohon, nama_pemohon,
             unit_category, request_type, output_type, title, deadline, answers,
             status, submitted_at, review_deadline)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                 'MENUNGGU_ENGINEER', NOW(), DATE_ADD(NOW(), INTERVAL $hours HOUR))"
    );
    $ins->bind_param("isssssssssss", $uid, $name, $d["email"], $d["boss"], $d["pemohon"], $d["nama"],
        $d["unit"], $d["jenis"], $d["output"], $d["title"], $d["deadline"], $json);
    if (!$ins->execute()) {
        $err = $ins->error; $ins->close();
        $conn->query("SELECT RELEASE_LOCK('simdotek_wo_number')");
        out(["success" => false, "message" => "Gagal menyimpan work order: " . $err], 500);
    }
    $id = (int) $ins->insert_id;
    $ins->close();

    $wo = wo_next_number($conn, $id);
    $up = $conn->prepare("UPDATE work_orders SET wo_number = ? WHERE id = ?");
    $up->bind_param("si", $wo, $id);
    $up->execute();
    $up->close();
    $conn->query("SELECT RELEASE_LOCK('simdotek_wo_number')");

    // simpan PDF + catat Rev 0 di riwayat revisi
    $pdf = wo_store_pdf($_FILES["pdf_file"], $wo, 0);
    if (!$pdf["success"] || !wo_rev_insert($conn, $id, 0, $pdf, $json, $uid, $name)) {
        if (!empty($pdf["path"])) @unlink(__DIR__ . "/../" . $pdf["path"]);
        $conn->query("DELETE FROM work_orders WHERE id = " . (int) $id);
        out(["success" => false, "message" => "PDF work order gagal disimpan di server."], 500);
    }
    unset($_SESSION["wo_stage"]);
    $code = wo_track_assign($conn, $id);

    wo_notify($conn, "Work Order Baru",
        "Work order " . $wo . " (" . $d["title"] . ") menunggu review Engineer, maksimal " . WO_REVIEW_HOURS . " jam.",
        ["engineer"], "customer");
    wo_mail($conn, $id, "submitted");   // berisi kode lacak, supaya customer tidak kehilangan kodenya

    out(["success" => true, "message" => "Work order terkirim.", "data" => [
        "id" => $id, "wo_number" => $wo, "track_code" => $code, "track_label" => wo_track_format($code),
    ]]);
}

/* ---------- RESUBMIT: customer mengirim ulang work order yang dikembalikan ---------- */
if ($action === "resubmit") {
    if (!$isCustomer) out(["success" => false, "message" => "Hanya customer yang dapat mengirim ulang."], 403);

    $id  = (int) ($_POST["id"] ?? 0);
    $ans = json_decode($_POST["answers"] ?? "", true);
    if ($id <= 0 || !is_array($ans)) out(["success" => false, "message" => "Data tidak valid."], 400);

    $st = $conn->prepare("SELECT wo_number, status, created_by, answers, resubmit_count FROM work_orders WHERE id = ? LIMIT 1");
    $st->bind_param("i", $id);
    $st->execute();
    $cur = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$cur || !wo_customer_can($id)) out(["success" => false, "message" => "Work order tidak ditemukan."], 404);
    if ($cur["status"] !== "DIKEMBALIKAN") out(["success" => false, "message" => "Hanya work order berstatus Dikembalikan yang bisa dikirim ulang."], 409);

    [$d, $err] = wo_validate($ans, $BOSS_EMAILS);
    if ($err) out(["success" => false, "message" => $err], 422);

    // PDF terbaru + lampiran (file baru dari stage_files; file lama tetap pakai link lama)
    $pdfErr = wo_check_pdf($_FILES["pdf_file"] ?? null);
    if ($pdfErr) out(["success" => false, "message" => $pdfErr], 422);
    $oldAns  = json_decode($cur["answers"] ?? "{}", true) ?: [];
    $errFile = wo_apply_stage($ans, $oldAns);
    if ($errFile) out(["success" => false, "message" => $errFile], 422);

    $mx = $conn->prepare("SELECT COALESCE(MAX(rev_no), -1) FROM work_order_revisions WHERE work_order_id = ?");
    $mx->bind_param("i", $id);
    $mx->execute();
    $mx->bind_result($maxRev);
    $mx->fetch();
    $mx->close();
    $rev = max((int) $cur["resubmit_count"] + 1, (int) $maxRev + 1);
    $pdf = wo_store_pdf($_FILES["pdf_file"], $cur["wo_number"] ?: ("WO-" . $id), $rev);
    if (!$pdf["success"]) out(["success" => false, "message" => "PDF work order gagal disimpan di server."], 500);

    $json  = json_encode($ans, JSON_UNESCAPED_UNICODE);
    $hours = WO_REVIEW_HOURS;
    $up = $conn->prepare(
        "UPDATE work_orders SET
            requester_email = ?, boss_email = ?, pemohon = ?, nama_pemohon = ?,
            unit_category = ?, request_type = ?, output_type = ?, title = ?, deadline = ?, answers = ?,
            status = 'MENUNGGU_ENGINEER', submitted_at = NOW(),
            review_deadline = DATE_ADD(NOW(), INTERVAL $hours HOUR),
            reviewed_at = NULL, reviewed_by_name = NULL, return_reason = NULL, return_type = NULL,
            resubmit_count = resubmit_count + 1
         WHERE id = ? AND status = 'DIKEMBALIKAN'"
    );
    $up->bind_param("ssssssssssi", $d["email"], $d["boss"], $d["pemohon"], $d["nama"],
        $d["unit"], $d["jenis"], $d["output"], $d["title"], $d["deadline"], $json, $id);
    $up->execute();
    $ok = $up->affected_rows > 0;
    $up->close();
    if (!$ok) {
        @unlink(__DIR__ . "/../" . $pdf["path"]);
        out(["success" => false, "message" => "Gagal mengirim ulang work order."], 500);
    }
    if (!wo_rev_insert($conn, $id, $rev, $pdf, $json, $uid, $isAdminCustomer ? (string) ($user["name"] ?? "Administrator") : $d["nama"])) {
        out(["success" => false, "message" => "Work order terkirim ulang, tetapi riwayat revisi gagal dicatat."], 500);
    }
    unset($_SESSION["wo_stage"]);

    wo_notify($conn, "Work Order Dikirim Ulang",
        "Customer mengirim ulang work order " . $cur["wo_number"] . " (" . $d["title"] . "). Menunggu review Engineer, maksimal " . WO_REVIEW_HOURS . " jam.",
        ["engineer"], "customer");
    wo_mail($conn, $id, "resubmitted");

    out(["success" => true, "message" => "Work order dikirim ulang.", "data" => ["id" => $id, "wo_number" => $cur["wo_number"]]]);
}

/* ---------- REVIEW: Engineer setuju / kembalikan ---------- */
if ($action === "review") {
    if ($role !== "engineer") out(["success" => false, "message" => "Hanya Engineer yang dapat mereview work order."], 403);

    $id       = (int) ($_POST["id"] ?? 0);
    $decision = strtolower(trim($_POST["decision"] ?? ""));   // approve | return
    $note     = mb_substr(trim($_POST["note"] ?? ""), 0, 500);
    if ($id <= 0 || !in_array($decision, ["approve", "return"], true)) {
        out(["success" => false, "message" => "Data tidak valid."], 400);
    }
    if ($decision === "return" && $note === "") {
        out(["success" => false, "message" => "Alasan wajib diisi saat mengembalikan work order."], 422);
    }

    $st = $conn->prepare("SELECT wo_number, title, status FROM work_orders WHERE id = ? LIMIT 1");
    $st->bind_param("i", $id);
    $st->execute();
    $cur = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$cur) out(["success" => false, "message" => "Work order tidak ditemukan."], 404);
    if ($cur["status"] !== "MENUNGGU_ENGINEER") {
        out(["success" => false, "message" => "Work order ini sudah tidak menunggu review (status: " . $cur["status"] . ")."], 409);
    }

    $by = (string) ($user["name"] ?? "Engineer");
    $no = $cur["wo_number"] ?: ("#" . $id);

    if ($decision === "approve") {
        $up = $conn->prepare("UPDATE work_orders
                              SET status = 'DISETUJUI', reviewed_at = NOW(), reviewed_by_name = ?,
                                  engineer_note = ?, return_reason = NULL, return_type = NULL
                              WHERE id = ? AND status = 'MENUNGGU_ENGINEER'");
        $noteVal = $note !== "" ? $note : null;
        $up->bind_param("ssi", $by, $noteVal, $id);
    } else {
        $up = $conn->prepare("UPDATE work_orders
                              SET status = 'DIKEMBALIKAN', reviewed_at = NOW(), reviewed_by_name = ?,
                                  return_reason = ?, return_type = 'MANUAL', engineer_note = NULL
                              WHERE id = ? AND status = 'MENUNGGU_ENGINEER'");
        $up->bind_param("ssi", $by, $note, $id);
    }
    $up->execute();
    $ok = $up->affected_rows > 0;
    $up->close();
    if (!$ok) out(["success" => false, "message" => "Keputusan gagal disimpan (mungkin sudah diproses)."], 409);
    wo_rev_decide($conn, $id, $decision === "approve" ? "DISETUJUI" : "DIKEMBALIKAN",
                  $note !== "" ? $note : null, $by, "MANUAL");

    if ($decision === "approve") {
        wo_notify($conn, "Work Order Disetujui",
            "Work order " . $no . " (" . $cur["title"] . ") disetujui Engineer dan siap dibuatkan drawing penawaran oleh Drafter.",
            ["drafter", "ppic"], "engineer");
        wo_mail($conn, $id, "approved", $note);
        out(["success" => true, "message" => "Work order disetujui dan diteruskan ke Drafter.", "data" => ["id" => $id, "status" => "DISETUJUI"]]);
    }

    wo_mail($conn, $id, "returned", $note);
    out(["success" => true, "message" => "Work order dikembalikan ke Customer.", "data" => ["id" => $id, "status" => "DIKEMBALIKAN"]]);
}

/* ---------- SEND_TO_PROJECT: Engineer teruskan dokumen customer (revisi WO yang disetujui) ke project PO/SO ----------
   PDF disalin otomatis jadi berkas Engineer di project (tabel engineer_files) -> kunci upload Drafter terbuka. */
if ($action === "send_to_project") {
    if ($role !== "engineer") out(["success" => false, "message" => "Hanya Engineer yang dapat meneruskan dokumen customer."], 403);
    flow_ensure_tables($conn);

    $id = (int) ($_POST["id"] ?? 0);
    if ($id <= 0) out(["success" => false, "message" => "Data tidak valid."], 400);

    $st = $conn->prepare("SELECT w.wo_number, w.title, w.status, w.drawing_approved_at, pf.project_id, p.project_name, p.po_number
                          FROM work_orders w
                          LEFT JOIN project_flow pf ON pf.work_order_id = w.id
                          LEFT JOIN projects p ON p.id = pf.project_id
                          WHERE w.id = ? LIMIT 1");
    $st->bind_param("i", $id);
    $st->execute();
    $cur = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$cur) out(["success" => false, "message" => "Work order tidak ditemukan."], 404);
    if (empty($cur["project_id"])) out(["success" => false, "message" => "PPIC belum membuat project (PO/SO) dari work order ini."], 409);
    if (!in_array($cur["status"], WO_STATUS_AFTER_APPROVAL, true)) out(["success" => false, "message" => "Work order belum disetujui."], 409);
    // drawing penawaran ikut dikirim, jadi harus sudah FIX (Drafter selesai + disetujui Engineer)
    if ($cur["status"] !== "SELESAI" || empty($cur["drawing_approved_at"])) {
        out(["success" => false, "message" => "Drawing penawaran belum fix. Setujui drawing penawarannya dulu sebelum mengirim ke Drafter."], 409);
    }
    $pid = (int) $cur["project_id"];
    $no  = $cur["wo_number"] ?: ("#" . $id);
    $safe  = preg_replace('/[^A-Za-z0-9_-]/', "_", $no);
    $instr = mb_substr(trim($_POST["note"] ?? ""), 0, 500);   // komentar Engineer untuk Drafter (opsional)
    $byLine = "\nDikirim oleh: " . (string) ($user["name"] ?? "Engineer");
    $engDir = __DIR__ . "/../uploads/engineer/";
    foreach (["pdf", "dwg"] as $d) { if (!is_dir($engDir . $d)) @mkdir($engDir . $d, 0775, true); }

    /** salin 1 berkas WO ke uploads/engineer/<sub>/ (salinan, bukan referensi, supaya project berdiri sendiri) */
    $copyIn = function (string $rel, string $sub, string $prefix) use ($engDir) {
        $src  = realpath(__DIR__ . "/../" . $rel);
        $root = realpath(__DIR__ . "/../uploads/workorder");
        if (!$src || !$root || strpos($src, $root) !== 0 || !is_file($src)) return null;
        $ext  = strtolower(pathinfo($src, PATHINFO_EXTENSION));
        $file = $prefix . "_" . date("YmdHis") . "_" . bin2hex(random_bytes(3)) . "." . $ext;
        return @copy($src, $engDir . $sub . "/" . $file) ? "uploads/engineer/" . $sub . "/" . $file : null;
    };
    $existing = [];   // judul berkas engineer yang sudah ada di project (untuk melewati yang sudah terkirim)
    $st = $conn->prepare("SELECT title FROM engineer_files WHERE project_id = ?");
    $st->bind_param("i", $pid);
    $st->execute();
    $rs = $st->get_result();
    while ($e = $rs->fetch_assoc()) $existing[mb_strtolower($e["title"], "UTF-8")] = true;
    $st->close();
    $ins = $conn->prepare("INSERT INTO engineer_files (project_id, title, note, pdf_path, pdf_name, dwg_path, dwg_name, status, uploaded_by)
                           VALUES (?, ?, ?, ?, ?, ?, ?, 'BARU', ?)");

    // 1) dokumen customer (sekali saja per project)
    $docSent = false;
    foreach (array_keys($existing) as $t) { if (strpos($t, "dokumen customer ") === 0) { $docSent = true; break; } }
    $newDoc = false;
    if (!$docSent) {
        $st = $conn->prepare("SELECT rev_no, pdf_path, pdf_name FROM work_order_revisions
                              WHERE work_order_id = ? AND status = 'DISETUJUI' AND pdf_path IS NOT NULL
                              ORDER BY rev_no DESC LIMIT 1");
        $st->bind_param("i", $id);
        $st->execute();
        $rev = $st->get_result()->fetch_assoc();
        $st->close();
        if (!$rev) out(["success" => false, "message" => "Dokumen customer yang disetujui tidak ditemukan."], 409);
        $dstRel = $copyIn($rev["pdf_path"], "pdf", "DokumenCustomer_" . $safe . "_rev" . (int) $rev["rev_no"]);
        if (!$dstRel) out(["success" => false, "message" => "File PDF dokumen customer tidak ada di server."], 404);
        $title   = mb_substr("Dokumen Customer " . $no, 0, 200);
        $dstName = $rev["pdf_name"] ?: ("Dokumen-Customer-" . $safe . ".pdf");
        $note    = "Otomatis dari Work Order " . $no . " (Rev " . (int) $rev["rev_no"] . ") yang disetujui Engineer."
                 . ($instr !== "" ? "\nInstruksi Engineer: " . $instr : "") . $byLine;
        $nul = null;
        $ins->bind_param("issssssi", $pid, $title, $note, $dstRel, $dstName, $nul, $nul, $uid);
        if (!$ins->execute()) { @unlink(__DIR__ . "/../" . $dstRel); out(["success" => false, "message" => "Gagal menyimpan: " . $ins->error], 500); }
        $newDoc = true;
    }

    // 2) drawing penawaran revisi terbaru (yang fix). Judul memuat nomor revisi, jadi revisi baru ikut terkirim lagi.
    $st = $conn->prepare("SELECT title, revision_no, pdf_path, pdf_name, dwg_path, dwg_name FROM work_order_files
                          WHERE work_order_id = ? AND is_active = 1 ORDER BY folder, title");
    $st->bind_param("i", $id);
    $st->execute();
    $rs = $st->get_result();
    $nDrw = 0; $fail = [];
    while ($f = $rs->fetch_assoc()) {
        $title = wo_pen_eng_title($no, $f["title"], (int) $f["revision_no"]);
        if (isset($existing[mb_strtolower($title, "UTF-8")])) continue;
        $pdfRel = $f["pdf_path"] ? $copyIn($f["pdf_path"], "pdf", "Penawaran_" . $safe) : null;
        $xlsRel = $f["dwg_path"] ? $copyIn($f["dwg_path"], "dwg", "Penawaran_" . $safe) : null;
        if (!$pdfRel && !$xlsRel) { $fail[] = $f["title"]; continue; }
        $note = "Drawing penawaran dari Work Order " . $no . " (Rev." . (int) $f["revision_no"] . ", disetujui Engineer)."
              . ($instr !== "" ? "\nInstruksi Engineer: " . $instr : "") . $byLine;
        $pdfName = $pdfRel ? $f["pdf_name"] : null;
        $xlsName = $xlsRel ? $f["dwg_name"] : null;
        $ins->bind_param("issssssi", $pid, $title, $note, $pdfRel, $pdfName, $xlsRel, $xlsName, $uid);
        if ($ins->execute()) $nDrw++;
        else { $fail[] = $f["title"]; foreach ([$pdfRel, $xlsRel] as $p) { if ($p) @unlink(__DIR__ . "/../" . $p); } }
    }
    $st->close();
    $ins->close();

    if (!$newDoc && $nDrw === 0) {
        out(["success" => false, "message" => $fail ? "Drawing penawaran gagal disalin: " . implode(", ", array_slice($fail, 0, 3))
                                                    : "Dokumen customer dan semua drawing penawaran sudah terkirim ke project ini."], 409);
    }

    $what = ($newDoc ? "dokumen customer" : "") . ($newDoc && $nDrw ? " dan " : "") . ($nDrw ? $nDrw . " drawing penawaran" : "");
    wo_notify($conn, "Instruksi Engineer ke Tim Drawing",
        "Engineer mengirim " . $what . " " . $no . " ke project \"" . $cur["project_name"] . "\" (PO " . $cur["po_number"] . "). Upload drawing project sudah terbuka."
        . ($instr !== "" ? " Instruksi: " . mb_substr($instr, 0, 120) : ""),
        ["drafter", "ppic"], "engineer");
    try {
        create_notification($conn, "project", "Dokumen Work Order di Project",
            ucfirst($what) . " " . $no . " masuk ke project \"" . $cur["project_name"] . "\" (PO " . $cur["po_number"] . "). Siap dikerjakan Drafter.",
            ["drafter", "ppic"], $pid, "engineer");
    } catch (Throwable $e) { /* abaikan */ }

    out(["success" => true, "message" => ucfirst($what) . " dikirim ke project PO " . $cur["po_number"] . ". Upload Drafter sudah terbuka."
                                        . ($fail ? " (" . count($fail) . " drawing gagal disalin)" : ""),
         "data" => ["project_id" => $pid, "drawings" => $nDrw]]);
}

/* ---------- DELETE_WO: Engineer hapus work order + semua data turunannya ----------
   Ikut terhapus: revisi & PDF customer, drawing penawaran Drafter (+komentar),
   tautan PO/SO, dan PROJECT yang dibuat dari WO ini (beserta data project: upload Engineer,
   drawing, KOK, nesting, jadwal, dll. lewat ON DELETE CASCADE). */
if ($action === "delete_wo") {
    if ($role !== "engineer") out(["success" => false, "message" => "Hanya Engineer yang dapat menghapus work order."], 403);
    flow_ensure_tables($conn);

    $id = (int) ($_POST["id"] ?? 0);
    if ($id <= 0) out(["success" => false, "message" => "Data tidak valid."], 400);

    $st = $conn->prepare("SELECT w.wo_number, w.title, pf.project_id, p.project_name, p.po_number
                          FROM work_orders w
                          LEFT JOIN project_flow pf ON pf.work_order_id = w.id
                          LEFT JOIN projects p ON p.id = pf.project_id
                          WHERE w.id = ? LIMIT 1");
    $st->bind_param("i", $id);
    $st->execute();
    $cur = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$cur) out(["success" => false, "message" => "Work order tidak ditemukan."], 404);

    // kumpulkan path file lokal untuk dihapus setelah database berhasil dibersihkan
    $paths = [];
    foreach (["SELECT pdf_path AS a, dwg_path AS b FROM work_order_files WHERE work_order_id = ?",
              "SELECT pdf_path AS a, NULL AS b FROM work_order_revisions WHERE work_order_id = ?"] as $sql) {
        $q = $conn->prepare($sql);
        $q->bind_param("i", $id);
        $q->execute();
        $rs = $q->get_result();
        while ($f = $rs->fetch_assoc()) { foreach (["a", "b"] as $k) { if (!empty($f[$k])) $paths[] = $f[$k]; } }
        $q->close();
    }

    $pid = $cur["project_id"] !== null ? (int) $cur["project_id"] : 0;
    $conn->begin_transaction();
    try {
        foreach (["work_order_comments", "work_order_files", "work_order_revisions", "work_order_revreq", "project_flow"] as $t) {
            $d = $conn->prepare("DELETE FROM $t WHERE work_order_id = ?");
            $d->bind_param("i", $id);
            if (!$d->execute()) throw new Exception($d->error);
            $d->close();
        }
        $d = $conn->prepare("DELETE FROM work_orders WHERE id = ?");
        $d->bind_param("i", $id);
        if (!$d->execute()) throw new Exception($d->error);
        $d->close();
        if ($pid > 0) {
            $d = $conn->prepare("DELETE FROM projects WHERE id = ?");
            $d->bind_param("i", $pid);
            if (!$d->execute()) throw new Exception($d->error);
            $d->close();
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        out(["success" => false, "message" => "Gagal menghapus: " . $e->getMessage()], 500);
    }

    // hapus berkas fisik (hanya di dalam uploads/workorder)
    $root = realpath(__DIR__ . "/../uploads/workorder");
    foreach ($paths as $rel) {
        $real = realpath(__DIR__ . "/../" . $rel);
        if ($real && $root && strpos($real, $root) === 0 && is_file($real)) { @unlink($real); }
    }

    $no = $cur["wo_number"] ?: ("#" . $id);
    wo_notify($conn, "Work Order Dihapus",
        "Work order " . $no . " (" . $cur["title"] . ")" . ($pid > 0 ? " beserta project \"" . $cur["project_name"] . "\" (PO " . $cur["po_number"] . ")" : "") . " dihapus oleh Engineer.",
        ["drafter", "ppic"], "engineer");

    out(["success" => true, "message" => "Work order " . $no . ($pid > 0 ? " dan project terkait" : "") . " berhasil dihapus.",
         "data" => ["id" => $id, "project_deleted" => $pid > 0]]);
}

/* ---------- UPDATE STATUS: Drafter / PPIC (DISETUJUI -> DIPROSES -> SELESAI) ---------- */
if ($action === "update_status") {
    if (!in_array($role, ["drafter", "ppic"], true)) out(["success" => false, "message" => "Tidak punya akses."], 403);

    $id     = (int) ($_POST["id"] ?? 0);
    $status = strtoupper(trim($_POST["status"] ?? ""));
    if ($id <= 0 || !in_array($status, ["DIPROSES", "SELESAI"], true)) {
        out(["success" => false, "message" => "Data tidak valid."], 400);
    }

    $st = $conn->prepare("SELECT wo_number, title, status FROM work_orders WHERE id = ? LIMIT 1");
    $st->bind_param("i", $id);
    $st->execute();
    $cur = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$cur) out(["success" => false, "message" => "Work order tidak ditemukan."], 404);

    $allowedFrom = $status === "DIPROSES" ? ["DISETUJUI", "DIPROSES"] : ["DISETUJUI", "DIPROSES", "SELESAI"];
    if (!in_array($cur["status"], $allowedFrom, true)) {
        out(["success" => false, "message" => "Work order harus disetujui Engineer dulu sebelum dikerjakan."], 409);
    }

    if ($status === "SELESAI") {
        $c = $conn->prepare("SELECT COUNT(*) FROM work_order_files WHERE work_order_id = ?");
        $c->bind_param("i", $id);
        $c->execute();
        $c->bind_result($nFiles);
        $c->fetch();
        $c->close();
        if ((int) $nFiles === 0) {
            out(["success" => false, "message" => "Upload minimal satu drawing penawaran sebelum menandai selesai."], 422);
        }
    }

    // finished_at dicatat sekali, saat pertama kali ditandai SELESAI (dipakai untuk menghitung lama proses di PPIC)
    $st = $conn->prepare("UPDATE work_orders
                          SET status = ?,
                              finished_at = IF(? = 'SELESAI', COALESCE(finished_at, NOW()), finished_at)
                          WHERE id = ?");
    $st->bind_param("ssi", $status, $status, $id);
    $st->execute();
    $st->close();

    // ditandai selesai lagi = permintaan revisi Engineer yang masih terbuka dianggap sudah dikerjakan
    if ($status === "SELESAI") {
        $q = $conn->prepare("UPDATE work_order_revreq SET resolved_at = NOW() WHERE work_order_id = ? AND resolved_at IS NULL");
        $q->bind_param("i", $id);
        $q->execute();
        $q->close();
    }

    $no = $cur["wo_number"] ?: ("#" . $id);
    if ($status === "DIPROSES") {
        wo_notify($conn, "Work Order Diproses", "Work order " . $no . " (" . $cur["title"] . ") sedang dikerjakan Drafter.",
            ["engineer", "ppic"], "drafter");
        if ($cur["status"] === "DISETUJUI") wo_mail($conn, $id, "processing");   // hanya saat mulai dikerjakan (sekali)
    } else {
        // Selesai dari Drafter -> Engineer memeriksa. PPIC baru dikabari saat drawing FIX (Engineer menyetujui).
        wo_notify($conn, "Work Order Selesai",
            "Work order " . $no . " (" . $cur["title"] . ") selesai dikerjakan Drafter. Periksa dan setujui drawing penawarannya.",
            ["engineer"], "drafter");
    }

    out(["success" => true, "message" => "Status diperbarui.", "data" => ["id" => $id, "status" => $status]]);
}

/* ---------- UPLOAD_FILE: Drafter upload drawing penawaran (satu drawing per request; silent=1 untuk mode folder) ---------- */
if ($action === "upload_file") {
    if ($role !== "drafter") out(["success" => false, "message" => "Hanya Drafter yang dapat mengupload drawing penawaran."], 403);

    $id     = (int) ($_POST["id"] ?? 0);
    $title  = mb_substr(trim($_POST["title"] ?? ""), 0, 200);
    $note   = mb_substr(trim($_POST["note"] ?? ""), 0, 500);
    $folder = mb_substr(trim(str_replace("\\", "/", (string) ($_POST["folder"] ?? "")), " /"), 0, 255);
    $folder = ($folder === "") ? null : $folder;
    $silent = (($_POST["silent"] ?? "") === "1");   // mode folder: notifikasi dikirim sekali lewat notify_batch
    if ($id <= 0) out(["success" => false, "message" => "Work order tidak valid."], 400);
    if ($title === "") out(["success" => false, "message" => "Nama / nomor drawing wajib diisi."], 422);

    $st = $conn->prepare("SELECT wo_number, title, status FROM work_orders WHERE id = ? LIMIT 1");
    $st->bind_param("i", $id);
    $st->execute();
    $cur = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$cur) out(["success" => false, "message" => "Work order tidak ditemukan."], 404);
    if (!in_array($cur["status"], ["DISETUJUI", "DIPROSES"], true)) {
        out(["success" => false, "message" => "Drawing hanya bisa diupload untuk work order yang disetujui dan belum selesai."], 409);
    }

    $hasPdf = isset($_FILES["pdf_file"]) && $_FILES["pdf_file"]["error"] !== UPLOAD_ERR_NO_FILE;
    $hasDwg = isset($_FILES["dwg_file"]) && $_FILES["dwg_file"]["error"] !== UPLOAD_ERR_NO_FILE;
    if (!$hasPdf && !$hasDwg) out(["success" => false, "message" => "Upload minimal satu file: PDF atau Excel."], 422);

    $pdfPath = $pdfName = $dwgPath = $dwgName = null;
    if ($hasPdf) {
        $up = handle_file_upload($_FILES["pdf_file"], "workorder/pdf", ["pdf"]);
        if (!$up["success"]) out(["success" => false, "message" => "PDF: " . $up["message"]], 422);
        $pdfPath = $up["path"]; $pdfName = $up["original_name"];
    }
    if ($hasDwg) {
        $up = handle_file_upload($_FILES["dwg_file"], "workorder/excel", ["xls", "xlsx"]);
        if (!$up["success"]) {
            if ($pdfPath) { @unlink(__DIR__ . "/../" . $pdfPath); }
            out(["success" => false, "message" => "Excel: " . $up["message"]], 422);
        }
        $dwgPath = $up["path"]; $dwgName = $up["original_name"];
    }

    // nama sama dengan drawing yang sudah ada di WO ini = REVISI: nomor naik, versi lama jadi riwayat
    $st = $conn->prepare("SELECT id, revision_no, folder FROM work_order_files
                          WHERE work_order_id = ? AND is_active = 1 AND LOWER(title) = LOWER(?) ORDER BY id DESC LIMIT 1");
    $st->bind_param("is", $id, $title);
    $st->execute();
    $prev = $st->get_result()->fetch_assoc();
    $st->close();
    $rev = $prev ? (int) $prev["revision_no"] + 1 : 0;
    if ($prev && $folder === null && $prev["folder"] !== null) $folder = $prev["folder"];   // revisi satuan tetap di folder lamanya

    $by = (string) ($user["name"] ?? "Drafter");
    $conn->begin_transaction();
    try {
        $ins = $conn->prepare("INSERT INTO work_order_files
            (work_order_id, kind, title, folder, revision_no, is_active, note, pdf_path, pdf_name, dwg_path, dwg_name, uploaded_by, uploaded_by_name)
            VALUES (?, 'PENAWARAN', ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?)");
        $ins->bind_param("ississsssis", $id, $title, $folder, $rev, $note, $pdfPath, $pdfName, $dwgPath, $dwgName, $uid, $by);
        if (!$ins->execute()) throw new Exception($ins->error);
        $newId = (int) $ins->insert_id;
        $ins->close();
        if ($prev) {
            $pid0 = (int) $prev["id"];
            $u = $conn->prepare("UPDATE work_order_files SET is_active = 0 WHERE id = ?");
            $u->bind_param("i", $pid0);
            if (!$u->execute()) throw new Exception($u->error);
            $u->close();
            // utas komentar ikut pindah ke revisi terbaru supaya diskusinya tidak terputus
            $u = $conn->prepare("UPDATE work_order_comments SET file_id = ? WHERE file_id = ?");
            $u->bind_param("ii", $newId, $pid0);
            if (!$u->execute()) throw new Exception($u->error);
            $u->close();
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        foreach ([$pdfPath, $dwgPath] as $f) { if ($f) { @unlink(__DIR__ . "/../" . $f); } }
        out(["success" => false, "message" => "Gagal menyimpan drawing: " . $e->getMessage()], 500);
    }

    // upload pertama otomatis menandai work order sedang dikerjakan
    $conn->query("UPDATE work_orders SET status = 'DIPROSES' WHERE id = " . $id . " AND status = 'DISETUJUI'");
    if ($conn->affected_rows > 0) wo_mail($conn, $id, "processing");

    if (!$silent) {
        $no = $cur["wo_number"] ?: ("#" . $id);
        wo_notify($conn, "Drawing Penawaran Diupload",
            "Drafter mengupload drawing penawaran \"" . $title . "\"" . ($rev > 0 ? " (Rev." . $rev . ")" : "") . " untuk work order " . $no . " (" . $cur["title"] . ").",
            ["engineer", "ppic"], "drafter");
    }

    out(["success" => true, "message" => $rev > 0 ? "Revisi drawing tersimpan (Rev." . $rev . ")." : "Drawing penawaran berhasil diupload.",
         "data" => ["id" => $newId, "revision_no" => $rev]]);
}

/* ---------- NOTIFY_BATCH: satu notifikasi ringkas setelah Drafter selesai upload folder ---------- */
if ($action === "notify_batch") {
    if ($role !== "drafter") out(["success" => false, "message" => "Hanya Drafter yang dapat melakukan ini."], 403);

    $id    = (int) ($_POST["id"] ?? 0);
    $count = (int) ($_POST["count"] ?? 0);
    if ($id <= 0 || $count <= 0) out(["success" => false, "message" => "Data tidak valid."], 400);
    if ($count > 1000) $count = 1000;

    $st = $conn->prepare("SELECT wo_number, title FROM work_orders WHERE id = ? LIMIT 1");
    $st->bind_param("i", $id);
    $st->execute();
    $cur = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$cur) out(["success" => false, "message" => "Work order tidak ditemukan."], 404);

    $no = $cur["wo_number"] ?: ("#" . $id);
    wo_notify($conn, "Drawing Penawaran Diupload",
        "Drafter mengupload " . $count . " drawing penawaran untuk work order " . $no . " (" . $cur["title"] . ").",
        ["engineer", "ppic"], "drafter");

    out(["success" => true, "message" => "Notifikasi terkirim."]);
}

/* ---------- DELETE_FILE: Drafter hapus drawing penawaran (selama WO belum selesai) ---------- */
if ($action === "delete_file") {
    if (!in_array($role, ["drafter", "ppic"], true)) out(["success" => false, "message" => "Hanya Drafter atau PPIC yang dapat menghapus drawing."], 403);

    $fid = (int) ($_POST["file_id"] ?? 0);
    if ($fid <= 0) out(["success" => false, "message" => "Data tidak valid."], 400);

    $st = $conn->prepare("SELECT f.work_order_id, f.title, f.is_active, f.pdf_path, f.dwg_path, w.status
                          FROM work_order_files f JOIN work_orders w ON w.id = f.work_order_id
                          WHERE f.id = ? LIMIT 1");
    $st->bind_param("i", $fid);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$row) out(["success" => false, "message" => "Drawing tidak ditemukan."], 404);
    if ($row["status"] === "SELESAI") out(["success" => false, "message" => "Work order sudah selesai, drawing tidak bisa dihapus."], 409);

    // menghapus revisi terbaru = kembali ke revisi sebelumnya (kalau ada), komentar ikut pindah
    $back = null;
    if ((int) $row["is_active"] === 1) {
        $woId = (int) $row["work_order_id"];
        $st = $conn->prepare("SELECT id, revision_no FROM work_order_files
                              WHERE work_order_id = ? AND is_active = 0 AND LOWER(title) = LOWER(?) ORDER BY revision_no DESC, id DESC LIMIT 1");
        $st->bind_param("is", $woId, $row["title"]);
        $st->execute();
        $back = $st->get_result()->fetch_assoc();
        $st->close();
    }

    $conn->begin_transaction();
    try {
        $del = $conn->prepare("DELETE FROM work_order_files WHERE id = ?");
        $del->bind_param("i", $fid);
        if (!$del->execute()) throw new Exception($del->error);
        $del->close();
        if ($back) {
            $bid = (int) $back["id"];
            $u = $conn->prepare("UPDATE work_order_files SET is_active = 1 WHERE id = ?");
            $u->bind_param("i", $bid);
            if (!$u->execute()) throw new Exception($u->error);
            $u->close();
            $u = $conn->prepare("UPDATE work_order_comments SET file_id = ? WHERE file_id = ?");
            $u->bind_param("ii", $bid, $fid);
            if (!$u->execute()) throw new Exception($u->error);
            $u->close();
        } else {
            $u = $conn->prepare("DELETE FROM work_order_comments WHERE file_id = ?");
            $u->bind_param("i", $fid);
            if (!$u->execute()) throw new Exception($u->error);
            $u->close();
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        out(["success" => false, "message" => "Gagal menghapus drawing: " . $e->getMessage()], 500);
    }
    foreach ([$row["pdf_path"], $row["dwg_path"]] as $f) { if ($f) { @unlink(__DIR__ . "/../" . $f); } }

    out(["success" => true, "message" => $back ? "Revisi terbaru dihapus, kembali ke Rev." . (int) $back["revision_no"] . "." : "Drawing dihapus."]);
}

/* ---------- REQUEST_REVISION: Engineer minta Drafter merevisi drawing penawaran ----------
   WO kembali ke DIPROSES (juga bila sudah SELESAI) supaya Drafter bisa upload drawing revisi.
   finished_at dikosongkan: lama proses di PPIC berjalan lagi sampai Drafter menandai SELESAI lagi. */
if ($action === "request_revision") {
    if ($role !== "engineer") out(["success" => false, "message" => "Hanya Engineer yang dapat meminta revisi drawing."], 403);

    $id   = (int) ($_POST["id"] ?? 0);
    $note = mb_substr(trim($_POST["note"] ?? ""), 0, 1000);
    if ($id <= 0) out(["success" => false, "message" => "Data tidak valid."], 400);
    if ($note === "") out(["success" => false, "message" => "Tulis dulu bagian drawing yang perlu direvisi."], 422);

    $st = $conn->prepare("SELECT wo_number, title, status, drawing_approved_at,
                                 (SELECT COUNT(*) FROM work_order_files f WHERE f.work_order_id = work_orders.id) AS n_files
                          FROM work_orders WHERE id = ? LIMIT 1");
    $st->bind_param("i", $id);
    $st->execute();
    $cur = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$cur) out(["success" => false, "message" => "Work order tidak ditemukan."], 404);
    if ($cur["drawing_approved_at"]) {
        out(["success" => false, "message" => "Drawing sudah disetujui. Batalkan persetujuan dulu sebelum meminta revisi."], 409);
    }
    if (!in_array($cur["status"], ["DIPROSES", "SELESAI"], true) || (int) $cur["n_files"] === 0) {
        out(["success" => false, "message" => "Revisi hanya bisa diminta setelah Drafter mengupload drawing penawaran."], 409);
    }

    $by = (string) ($user["name"] ?? "Engineer");
    $conn->begin_transaction();
    try {
        $ins = $conn->prepare("INSERT INTO work_order_revreq (work_order_id, note, created_by, created_by_name) VALUES (?, ?, ?, ?)");
        $ins->bind_param("isis", $id, $note, $uid, $by);
        if (!$ins->execute()) throw new Exception($ins->error);
        $ins->close();
        $up = $conn->prepare("UPDATE work_orders SET status = 'DIPROSES', finished_at = NULL,
                                     drawing_approved_at = NULL, drawing_approved_by_name = NULL WHERE id = ?");
        $up->bind_param("i", $id);
        if (!$up->execute()) throw new Exception($up->error);
        $up->close();
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        out(["success" => false, "message" => "Gagal menyimpan permintaan revisi: " . $e->getMessage()], 500);
    }

    $no = $cur["wo_number"] ?: ("#" . $id);
    wo_notify($conn, "Revisi Drawing Penawaran",
        $by . " meminta revisi drawing penawaran work order " . $no . " (" . $cur["title"] . "): " . mb_substr($note, 0, 120),
        ["drafter"], "engineer");   // drawing belum fix, jadi PPIC belum perlu tahu

    out(["success" => true, "message" => "Permintaan revisi terkirim ke Drafter. Work order kembali berstatus Diproses."]);
}

/* ---------- APPROVE_DRAWING: Engineer menyetujui semua drawing penawaran work order ---------- */
if ($action === "approve_drawing") {
    if ($role !== "engineer") out(["success" => false, "message" => "Hanya Engineer yang dapat menyetujui drawing."], 403);

    $id = (int) ($_POST["id"] ?? 0);
    if ($id <= 0) out(["success" => false, "message" => "Data tidak valid."], 400);

    $st = $conn->prepare("SELECT wo_number, title, status, drawing_approved_at,
                                 (SELECT COUNT(*) FROM work_order_files f WHERE f.work_order_id = work_orders.id AND f.is_active = 1) AS n_files
                          FROM work_orders WHERE id = ? LIMIT 1");
    $st->bind_param("i", $id);
    $st->execute();
    $cur = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$cur) out(["success" => false, "message" => "Work order tidak ditemukan."], 404);
    if (!in_array($cur["status"], WO_STATUS_AFTER_APPROVAL, true) || (int) $cur["n_files"] === 0) {
        out(["success" => false, "message" => "Belum ada drawing penawaran yang bisa disetujui."], 409);
    }
    if ($cur["drawing_approved_at"]) out(["success" => false, "message" => "Drawing penawaran sudah disetujui."], 409);

    // Engineer boleh menyetujui kapan saja setelah ada drawing (tidak perlu menunggu Drafter "Tandai Selesai"):
    // WO langsung SELESAI (finished_at dicatat bila belum), permintaan revisi yang masih terbuka dianggap tuntas.
    $by = (string) ($user["name"] ?? "Engineer");
    $closed = $cur["status"] === "SELESAI" ? 0 : 1;
    $up = $conn->prepare("UPDATE work_orders SET status = 'SELESAI', finished_at = COALESCE(finished_at, NOW()),
                                 drawing_approved_at = NOW(), drawing_approved_by_name = ?, drawing_approve_closed = ? WHERE id = ?");
    $up->bind_param("sii", $by, $closed, $id);
    $up->execute();
    $up->close();
    $q = $conn->prepare("UPDATE work_order_revreq SET resolved_at = NOW() WHERE work_order_id = ? AND resolved_at IS NULL");
    $q->bind_param("i", $id);
    $q->execute();
    $q->close();

    $no = $cur["wo_number"] ?: ("#" . $id);
    wo_notify($conn, "Drawing Penawaran Disetujui",
        $by . " menyetujui drawing penawaran work order " . $no . " (" . $cur["title"] . ").",
        ["drafter"], "engineer");
    // drawing sekarang FIX (selesai + disetujui) -> PPIC boleh input PO/SO
    wo_notify($conn, "Drawing Penawaran Fix",
        "Drawing penawaran work order " . $no . " (" . $cur["title"] . ") sudah fix dan disetujui Engineer. Siap input PO/SO.",
        ["ppic"], "engineer");
    wo_mail($conn, $id, "finished");   // sekali per work order (batal setujui lalu setujui lagi tidak mengirim ulang)

    out(["success" => true, "message" => "Drawing penawaran disetujui."]);
}

/* ---------- UNAPPROVE_DRAWING: Engineer membatalkan persetujuan drawing penawaran ----------
   WO keluar lagi dari Riwayat Drafter. Bila WO selesai KARENA persetujuan itu, statusnya kembali DIPROSES;
   bila Drafter memang sudah Tandai Selesai, tetap SELESAI (menunggu diperiksa lagi). */
if ($action === "unapprove_drawing") {
    if ($role !== "engineer") out(["success" => false, "message" => "Hanya Engineer yang dapat membatalkan persetujuan."], 403);

    $id = (int) ($_POST["id"] ?? 0);
    if ($id <= 0) out(["success" => false, "message" => "Data tidak valid."], 400);

    $st = $conn->prepare("SELECT wo_number, title, drawing_approved_at, drawing_approve_closed FROM work_orders WHERE id = ? LIMIT 1");
    $st->bind_param("i", $id);
    $st->execute();
    $cur = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$cur) out(["success" => false, "message" => "Work order tidak ditemukan."], 404);
    if (!$cur["drawing_approved_at"]) out(["success" => false, "message" => "Drawing penawaran belum disetujui."], 409);

    $reopen = (int) $cur["drawing_approve_closed"] === 1;
    $sql = "UPDATE work_orders SET drawing_approved_at = NULL, drawing_approved_by_name = NULL, drawing_approve_closed = 0"
         . ($reopen ? ", status = 'DIPROSES', finished_at = NULL" : "") . " WHERE id = ?";
    $up = $conn->prepare($sql);
    $up->bind_param("i", $id);
    $up->execute();
    $up->close();

    $by = (string) ($user["name"] ?? "Engineer");
    $no = $cur["wo_number"] ?: ("#" . $id);
    wo_notify($conn, "Persetujuan Drawing Dibatalkan",
        $by . " membatalkan persetujuan drawing penawaran work order " . $no . " (" . $cur["title"] . ").",
        ["drafter"], "engineer");
    // PPIC sudah dikabari "fix" saat disetujui -> kabari juga bahwa drawing itu belum bisa dipakai
    wo_notify($conn, "Drawing Penawaran Dibatalkan",
        "Persetujuan drawing penawaran work order " . $no . " (" . $cur["title"] . ") dibatalkan Engineer. Drawing sedang ditinjau/direvisi, jangan dipakai dulu.",
        ["ppic"], "engineer");

    out(["success" => true, "message" => "Persetujuan drawing dibatalkan." . ($reopen ? " Work order kembali berstatus Diproses." : "")]);
}

/* ---------- ADD_COMMENT: Engineer / Drafter berkomentar pada satu drawing penawaran ---------- */
if ($action === "add_comment") {
    if (!in_array($role, ["engineer", "drafter"], true)) out(["success" => false, "message" => "Tidak punya akses."], 403);

    $id      = (int) ($_POST["id"] ?? 0);
    $fid     = (int) ($_POST["file_id"] ?? 0);
    $comment = mb_substr(trim($_POST["comment"] ?? ""), 0, 1000);
    if ($id <= 0 || $fid <= 0) out(["success" => false, "message" => "Data tidak valid."], 400);
    if ($comment === "") out(["success" => false, "message" => "Komentar tidak boleh kosong."], 422);

    $st = $conn->prepare("SELECT w.wo_number, w.title AS wo_title, w.status, f.title AS file_title
                          FROM work_order_files f JOIN work_orders w ON w.id = f.work_order_id
                          WHERE f.id = ? AND w.id = ? LIMIT 1");
    $st->bind_param("ii", $fid, $id);
    $st->execute();
    $cur = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$cur) out(["success" => false, "message" => "Drawing tidak ditemukan."], 404);

    $by = (string) ($user["name"] ?? ucfirst($role));
    $ins = $conn->prepare("INSERT INTO work_order_comments
        (work_order_id, file_id, comment, created_by, created_by_name, created_by_role)
        VALUES (?, ?, ?, ?, ?, ?)");
    $ins->bind_param("iisiss", $id, $fid, $comment, $uid, $by, $role);
    if (!$ins->execute()) {
        $e = $ins->error; $ins->close();
        out(["success" => false, "message" => "Gagal menyimpan komentar: " . $e], 500);
    }
    $ins->close();

    // Komentar drawing = urusan Engineer <-> Drafter. PPIC tidak diberi tahu soal komentar
    // (PPIC cukup menerima notifikasi "Drawing Penawaran Diupload" dari Drafter).
    $targets = ["engineer" => ["drafter"], "drafter" => ["engineer"]];
    $no = $cur["wo_number"] ?: ("#" . $id);
    wo_notify($conn, "Komentar Drawing Work Order",
        $by . " berkomentar pada drawing \"" . $cur["file_title"] . "\" (" . $no . "): " . mb_substr($comment, 0, 100),
        $targets[$role] ?? ["engineer"], $role);

    out(["success" => true, "message" => "Komentar terkirim."]);
}

/* ---------- DELETE_COMMENT: hanya komentar milik sendiri ---------- */
if ($action === "delete_comment") {
    if ($isCustomer) out(["success" => false, "message" => "Tidak punya akses."], 403);
    $cid = (int) ($_POST["comment_id"] ?? 0);
    if ($cid <= 0) out(["success" => false, "message" => "Data tidak valid."], 400);

    $del = $conn->prepare("DELETE FROM work_order_comments WHERE id = ? AND created_by = ?");
    $del->bind_param("ii", $cid, $uid);
    $del->execute();
    $ok = $del->affected_rows > 0;
    $del->close();
    if (!$ok) out(["success" => false, "message" => "Komentar tidak ditemukan atau bukan milik Anda."], 404);
    out(["success" => true, "message" => "Komentar dihapus."]);
}

out(["success" => false, "message" => "Action tidak dikenal."], 400);