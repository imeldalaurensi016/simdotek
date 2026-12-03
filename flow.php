<?php
/**
 * ALUR WORK ORDER -> PROJECT (PO/SO)
 *
 *   Customer -> Engineer (review) -> Drafter (drawing penawaran)   [workorder/API.php]
 *   PPIC buat project dari menu Project: pilih Work Order + input PO & SO
 *                                                                  [action: create_project]
 *   Engineer upload dokumen customer di dalam project              [engineer/upload.php]
 *   Drafter upload drawing project (terkunci sampai Engineer upload) [drawing/upload_batch.php]
 *
 * Action:
 *   wo_list (GET)          : ppic                   -> WO disetujui + status drawing penawaran + status project
 *   create_project (POST)  : ppic                   -> buat project (PO + SO) yang menempel ke 1 work order
 *   project_doc (GET)      : engineer,drafter,ppic  -> info WO asal sebuah project + dokumen customer (referensi)
 *   wo_timeline (GET)      : ppic                   -> riwayat proses 1 WO + lama tiap tahap (hari/jam/menit)
 *
 * Lama proses dihitung dari data yang SUDAH tercatat otomatis (tanpa tabel baru):
 *   work_order_revisions.submitted_at  = Customer kirim / kirim ulang
 *   work_order_revisions.decided_at    = Engineer setuju / kembalikan (manual atau otomatis 24 jam)
 *   work_order_files.uploaded_at       = Drafter upload drawing penawaran (diterima PPIC)
 *   project_flow.linked_at             = PPIC input PO/SO (project dibuat)
 *   work_orders.finished_at            = Drafter menekan "Tandai Selesai"  -> HITUNGAN LAMA PROSES BERHENTI DI SINI
 * Tahap "PPIC input PO/SO" tetap ditampilkan, tetapi tidak ikut dihitung ke total.
 * Semua waktu memakai jam server database (NOW()), bukan jam browser.
 *
 * Dokumen customer = PDF revisi Work Order yang DISETUJUI Engineer (workorder/pdf.php?id=<rev id>).
 * Dokumen ini hanya REFERENSI di halaman project. Kunci upload Drafter hanya terbuka
 * setelah Engineer mengupload berkas sendiri di project (tabel engineer_files).
 */
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/../config/notification_helper.php";
require_once __DIR__ . "/../config/flow-helper.php";

header("Content-Type: application/json; charset=UTF-8");
$user = require_role(["ppic", "engineer", "drafter"]);
$role = $user["role"];
$uid  = (int) $user["id"];
$by   = (string) ($user["name"] ?? $role);

flow_ensure_tables($conn);

// Kolom waktu "Tandai Selesai" Drafter (juga dibuat oleh API.php; di sini supaya aman jika flow.php dibuka lebih dulu)
$hasFin = @$conn->query("SHOW COLUMNS FROM work_orders LIKE 'finished_at'");
if ($hasFin && $hasFin->num_rows === 0) {
    $conn->query("ALTER TABLE work_orders ADD COLUMN finished_at DATETIME NULL DEFAULT NULL");
    $conn->query("UPDATE work_orders SET finished_at = updated_at WHERE status = 'SELESAI' AND finished_at IS NULL");
}
// Kolom persetujuan drawing penawaran & revisi drawing (dibuat API.php; di sini juga supaya aman bila flow.php dibuka lebih dulu)
$want = ["drawing_approved_at" => "DATETIME NULL DEFAULT NULL", "drawing_approved_by_name" => "VARCHAR(150) NULL DEFAULT NULL",
         "drawing_approve_closed" => "TINYINT(1) NOT NULL DEFAULT 0"];
foreach ($want as $col => $def) {
    $c = @$conn->query("SHOW COLUMNS FROM work_orders LIKE '$col'");
    if ($c && $c->num_rows === 0) $conn->query("ALTER TABLE work_orders ADD COLUMN $col $def");
}
$t = @$conn->query("SHOW TABLES LIKE 'work_order_files'");
if ($t && $t->num_rows > 0) {
    $c = @$conn->query("SHOW COLUMNS FROM work_order_files LIKE 'is_active'");
    if ($c && $c->num_rows === 0) {
        $conn->query("ALTER TABLE work_order_files ADD COLUMN revision_no INT NOT NULL DEFAULT 0 AFTER folder");
        $conn->query("ALTER TABLE work_order_files ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER revision_no");
    }
}
$t = @$conn->query("SHOW TABLES LIKE 'work_order_revreq'");
$hasRevReq = $t && $t->num_rows > 0;

/* Drawing penawaran FIX = Drafter sudah Tandai Selesai DAN Engineer sudah menyetujui.
   Baru setelah fix PPIC boleh input PO/SO (sebelumnya drawing hanya bisa dilihat, berlabel "Belum fix"). */
function wo_drawing_fix(array $w): bool
{
    return ($w["status"] ?? "") === "SELESAI" && !empty($w["drawing_approved_at"]);
}

function fout(array $arr, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($arr, JSON_UNESCAPED_UNICODE);
    exit;
}
function fnotify(mysqli $conn, string $title, string $msg, array $roles, ?int $projectId, string $actor): void
{
    try { create_notification($conn, "project", $title, $msg, $roles, $projectId, $actor); }
    catch (Throwable $e) { /* notifikasi gagal tidak boleh membatalkan proses utama */ }
}
function need_role(array $allowed): void
{
    global $role;
    if (!in_array($role, $allowed, true)) fout(["success" => false, "message" => "Anda tidak memiliki hak akses untuk tindakan ini."], 403);
}

/** Revisi WO terakhir yang disetujui Engineer (dokumen customer). null jika tidak ada. */
function latest_approved_rev(mysqli $conn, int $woId): ?array
{
    $st = $conn->prepare("SELECT id, rev_no, pdf_path, pdf_name, submitted_at
                          FROM work_order_revisions
                          WHERE work_order_id = ? AND status = 'DISETUJUI' AND pdf_path IS NOT NULL
                          ORDER BY rev_no DESC LIMIT 1");
    $st->bind_param("i", $woId);
    $st->execute();
    $r = $st->get_result()->fetch_assoc();
    $st->close();
    return $r ?: null;
}

/** Jumlah berkas yang sudah diupload Engineer per project (kunci upload Drafter). */
function engineer_counts(mysqli $conn): array
{
    $map = [];
    $r = @$conn->query("SELECT project_id, COUNT(*) AS n FROM engineer_files
                        WHERE pdf_path IS NOT NULL OR dwg_path IS NOT NULL
                        GROUP BY project_id");
    if ($r) {
        while ($e = $r->fetch_assoc()) { $map[(int) $e["project_id"]] = (int) $e["n"]; }
    }
    return $map;
}

/* ---------- Helper lama proses ---------- */
function flow_ts(?string $s): ?int
{
    if ($s === null || $s === "" || strpos($s, "0000-00-00") === 0) return null;
    $t = strtotime($s);
    return $t === false ? null : $t;
}
/** Selisih detik antara dua datetime MySQL. null jika salah satu kosong. */
function flow_secs(?string $from, ?string $to): ?int
{
    $a = flow_ts($from);
    $b = flow_ts($to);
    if ($a === null || $b === null) return null;
    return max(0, $b - $a);
}
function flow_fmt(?string $s): string
{
    $t = flow_ts($s);
    return $t === null ? "-" : date("d/m/Y H:i", $t);
}
/** Satu tahap pada riwayat. end = null berarti tahap masih berjalan (dihitung sampai $now). */
function flow_stage(string $title, string $actor, ?string $detail, ?string $start, ?string $end,
                    string $now, string $state, ?string $result, ?string $note = null): array
{
    return [
        "title"   => $title,
        "actor"   => $actor,          // customer | engineer | drafter | ppic
        "detail"  => $detail,
        "start"   => $start,
        "end"     => $end,
        "ongoing" => ($start !== null && $end === null),
        "counted" => true,            // false = ditampilkan saja, tidak masuk total lama proses
        "seconds" => flow_secs($start, $end ?? $now),
        "state"   => $state,          // done | returned | active
        "result"  => $result,
        "note"    => $note,
    ];
}

$action = $_REQUEST["action"] ?? "";

/* =====================================================
   PPIC: daftar WO disetujui + status penawaran + status project
===================================================== */
if ($action === "wo_list") {
    need_role(["ppic"]);
    $sql = "SELECT w.id, w.wo_number, w.title, w.pemohon, w.nama_pemohon, w.requester_email, w.boss_email,
                   w.unit_category, w.request_type, w.output_type, w.deadline, w.status, w.finished_at,
                   w.drawing_approved_at, w.drawing_approved_by_name,
                   (SELECT COUNT(*) FROM work_order_files f WHERE f.work_order_id = w.id AND f.is_active = 1) AS file_count,
                   " . ($hasRevReq ? "(SELECT COUNT(*) FROM work_order_revreq q WHERE q.work_order_id = w.id AND q.resolved_at IS NULL)" : "0") . " AS open_revreq,
                   pf.project_id, pf.so_number, pf.linked_at, pf.linked_by_name,
                   p.po_number, p.project_name,
                   COALESCE((SELECT MIN(r.submitted_at) FROM work_order_revisions r WHERE r.work_order_id = w.id),
                            w.submitted_at, w.created_at) AS first_submitted_at,
                   (SELECT COUNT(*) FROM work_order_revisions r
                     WHERE r.work_order_id = w.id AND r.status = 'DIKEMBALIKAN') AS return_count,
                   NOW() AS now_db
            FROM work_orders w
            LEFT JOIN project_flow pf ON pf.work_order_id = w.id
            LEFT JOIN projects p ON p.id = pf.project_id
            WHERE w.status IN ('DISETUJUI','DIPROSES','SELESAI')
            ORDER BY (pf.project_id IS NULL) DESC, w.id DESC
            LIMIT 300";
    $res = $conn->query($sql);
    if (!$res) fout(["success" => false, "message" => "Query gagal: " . $conn->error], 500);
    $eng  = engineer_counts($conn);
    $rows = [];
    while ($r = $res->fetch_assoc()) {
        $r["id"]         = (int) $r["id"];
        $r["file_count"] = (int) $r["file_count"];
        $r["open_revreq"] = (int) $r["open_revreq"];
        $r["drawing_fix"] = wo_drawing_fix($r) && $r["file_count"] > 0;
        $r["project_id"] = $r["project_id"] !== null ? (int) $r["project_id"] : null;
        $r["eng_count"]  = $r["project_id"] !== null ? ($eng[$r["project_id"]] ?? 0) : 0;
        // Lama proses total: dari Customer kirim sampai PPIC input PO/SO (atau sampai sekarang jika belum)
        $r["return_count"]   = (int) $r["return_count"];
        // Berhenti saat Drafter menekan "Tandai Selesai" (finished_at)
        $r["total_seconds"]  = flow_secs($r["first_submitted_at"], $r["finished_at"] ?: $r["now_db"]);
        $r["process_done"]   = $r["finished_at"] !== null;
        unset($r["now_db"]);
        $rows[] = $r;
    }
    fout(["success" => true, "data" => $rows]);
}

/* =====================================================
   PPIC: buat project dari menu Project (PO + SO + Work Order)
===================================================== */
if ($action === "create_project") {
    need_role(["ppic"]);
    if ($_SERVER["REQUEST_METHOD"] !== "POST") fout(["success" => false, "message" => "Method tidak diperbolehkan."], 405);

    $woId   = (int) ($_POST["work_order_id"] ?? 0);
    $po     = mb_substr(trim($_POST["po_number"] ?? ""), 0, 60);
    $so     = mb_substr(trim($_POST["so_number"] ?? ""), 0, 60);
    $pname  = mb_substr(trim($_POST["project_name"] ?? ""), 0, 255);
    $cname  = mb_substr(trim($_POST["customer_name"] ?? ""), 0, 255);
    $pdate  = trim($_POST["project_date"] ?? "");
    $target = trim($_POST["target_production"] ?? "");

    if ($woId <= 0)    fout(["success" => false, "message" => "Work order wajib dipilih."], 400);
    if ($po === "")    $po = "TANPA-PO-" . $woId;
    if ($pname === "") fout(["success" => false, "message" => "Nama project wajib diisi."], 400);

    // WO harus ada, sudah disetujui Engineer, dan sudah punya drawing penawaran
    $st = $conn->prepare("SELECT wo_number, title, status, drawing_approved_at,
                                 (SELECT COUNT(*) FROM work_order_files f WHERE f.work_order_id = work_orders.id AND f.is_active = 1) AS fc
                          FROM work_orders WHERE id = ? LIMIT 1");
    $st->bind_param("i", $woId);
    $st->execute();
    $wo = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$wo) fout(["success" => false, "message" => "Work order tidak ditemukan."], 404);
    if (!in_array($wo["status"], ["DISETUJUI", "DIPROSES", "SELESAI"], true)) {
        fout(["success" => false, "message" => "Work order belum disetujui Engineering."], 409);
    }
    if ((int) $wo["fc"] < 1) {
        fout(["success" => false, "message" => "Drawing penawaran dari Drafter belum ada untuk work order ini."], 409);
    }
    if (!wo_drawing_fix($wo)) {
        fout(["success" => false, "message" => "Drawing penawaran belum fix: Drafter harus menandai selesai dan Engineer menyetujuinya dulu."], 409);
    }
    if (!latest_approved_rev($conn, $woId)) {
        fout(["success" => false, "message" => "Dokumen customer yang disetujui tidak ditemukan untuk work order ini."], 409);
    }

    $st = $conn->prepare("SELECT project_id FROM project_flow WHERE work_order_id = ? LIMIT 1");
    $st->bind_param("i", $woId);
    $st->execute();
    $dupWo = $st->get_result()->fetch_assoc();
    $st->close();
    if ($dupWo) fout(["success" => false, "message" => "Work order ini sudah dibuatkan project."], 409);

    $st = $conn->prepare("SELECT id FROM projects WHERE po_number = ? LIMIT 1");
    $st->bind_param("s", $po);
    $st->execute();
    $dupPo = $st->get_result()->num_rows > 0;
    $st->close();
    if ($dupPo) fout(["success" => false, "message" => "Nomor PO tersebut sudah terdaftar."], 409);

    $conn->begin_transaction();
    try {
        $status = "ON_PROCESS";
        $ins = $conn->prepare("INSERT INTO projects (po_number, project_name, customer_name, project_date, target_production, status, created_by)
                               VALUES (?, ?, ?, ?, ?, ?, ?)");
        $ins->bind_param("ssssssi", $po, $pname, $cname, $pdate, $target, $status, $uid);
        if (!$ins->execute()) throw new Exception($ins->error);
        $pid = (int) $ins->insert_id;
        $ins->close();

        $lk = $conn->prepare("INSERT INTO project_flow (project_id, work_order_id, so_number, linked_by, linked_by_name)
                              VALUES (?, ?, ?, ?, ?)");
        $lk->bind_param("iisis", $pid, $woId, $so, $uid, $by);
        if (!$lk->execute()) throw new Exception($lk->error);
        $lk->close();

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        fout(["success" => false, "message" => "Gagal menyimpan: " . $e->getMessage()], 500);
    }

    $no = $wo["wo_number"] ?: ("WO-" . $woId);
    // Engineer: upload dokumen customer di project
    $soTxt = ($so !== "" ? " / SO " . $so : "");
    fnotify($conn, "Project Baru dari PO/SO",
        "PPIC membuat project \"" . $pname . "\" (PO " . $po . $soTxt . ") dari " . $no . ". Silakan upload dokumen customer di project ini.",
        ["engineer"], $pid, "ppic");
    // Drafter: menunggu dokumen dari Engineer
    fnotify($conn, "Project Baru",
        "Project \"" . $pname . "\" (PO " . $po . $soTxt . ") telah dibuat PPIC. Upload drawing terbuka setelah Engineer mengupload dokumen customer.",
        ["drafter"], $pid, "ppic");
    // Semua divisi lain: PO + SO
    fnotify($conn, "Project Baru",
        "Project \"" . $pname . "\" (PO " . $po . $soTxt . ") telah dibuat oleh PPIC.",
        ["qc", "produksi", "nesting", "electrical", "warehouse"], $pid, "ppic");

    fout(["success" => true, "message" => "Project berhasil dibuat dan terhubung ke " . $no . ".",
          "data" => ["project_id" => $pid, "po_number" => $po, "so_number" => $so]]);
}

/* =====================================================
   PPIC: riwayat proses 1 work order + lama tiap tahap
   Customer -> Engineer -> (dikembalikan -> Customer revisi -> Engineer)* -> Drafter -> PPIC
===================================================== */
if ($action === "wo_timeline") {
    need_role(["ppic"]);
    $woId = (int) ($_GET["id"] ?? 0);
    if ($woId <= 0) fout(["success" => false, "message" => "Work order tidak valid."], 400);

    $st = $conn->prepare("SELECT w.*, NOW() AS now_db FROM work_orders w WHERE w.id = ? LIMIT 1");
    $st->bind_param("i", $woId);
    $st->execute();
    $wo = $st->get_result()->fetch_assoc();
    $st->close();
    // PPIC hanya melihat WO yang sudah disetujui Engineer (sama seperti API.php)
    if (!$wo || !in_array($wo["status"], ["DISETUJUI", "DIPROSES", "SELESAI"], true)) {
        fout(["success" => false, "message" => "Work order tidak ditemukan."], 404);
    }
    $now = $wo["now_db"];

    // Riwayat pengiriman + keputusan Engineer (Rev 0, 1, 2, ...)
    $revs = [];
    $st = $conn->prepare("SELECT rev_no, status, submitted_by_name, submitted_at, decision_note,
                                 decided_by_name, decided_at, return_type
                          FROM work_order_revisions WHERE work_order_id = ? ORDER BY rev_no ASC");
    $st->bind_param("i", $woId);
    $st->execute();
    $rs = $st->get_result();
    while ($r = $rs->fetch_assoc()) { $revs[] = $r; }
    $st->close();

    // Data lama (sebelum tabel revisi ada): susun 1 revisi dari tabel work_orders
    if (!$revs) {
        $revs[] = [
            "rev_no"            => 0,
            "status"            => "DISETUJUI",
            "submitted_by_name" => $wo["created_by_name"] ?? null,
            "submitted_at"      => $wo["submitted_at"] ?? $wo["created_at"],
            "decision_note"     => $wo["engineer_note"] ?? null,
            "decided_by_name"   => $wo["reviewed_by_name"] ?? null,
            "decided_at"        => $wo["reviewed_at"] ?? null,
            "return_type"       => null,
        ];
    }

    // Drawing penawaran dari Drafter
    $files = [];
    $st = $conn->prepare("SELECT title, uploaded_by_name, uploaded_at
                          FROM work_order_files WHERE work_order_id = ? ORDER BY uploaded_at ASC, id ASC");
    $st->bind_param("i", $woId);
    $st->execute();
    $rs = $st->get_result();
    while ($r = $rs->fetch_assoc()) { $files[] = $r; }
    $st->close();

    // PPIC input PO/SO
    $st = $conn->prepare("SELECT pf.linked_at, pf.linked_by_name, pf.so_number, p.po_number
                          FROM project_flow pf LEFT JOIN projects p ON p.id = pf.project_id
                          WHERE pf.work_order_id = ? LIMIT 1");
    $st->bind_param("i", $woId);
    $st->execute();
    $pf = $st->get_result()->fetch_assoc();
    $st->close();

    $stages     = [];
    $firstSubmit = $revs[0]["submitted_at"];
    $approvedAt = null;
    $nRev       = count($revs);

    foreach ($revs as $i => $r) {
        $revNo   = (int) $r["rev_no"];
        $cust    = $r["submitted_by_name"] ?: ($wo["created_by_name"] ?: "Customer");
        $decided = $r["decided_at"] ?: null;
        $dby     = $r["decided_by_name"] ?: null;
        $detail  = "Dikirim " . $cust . " (Rev " . $revNo . ")";

        if ($r["status"] === "DISETUJUI") {
            $state  = "done";
            $result = "Disetujui" . ($dby ? " oleh " . $dby : "");
            $approvedAt = $decided;
        } elseif ($r["status"] === "DIKEMBALIKAN") {
            $state  = "returned";
            $result = $r["return_type"] === "AUTO"
                ? "Dikembalikan otomatis (melewati batas review " . 24 . " jam)"
                : "Dikembalikan ke Customer" . ($dby ? " oleh " . $dby : "");
        } else {
            $state  = "active";
            $result = "Menunggu keputusan Engineer";
        }
        $stages[] = flow_stage("Review Engineer", "engineer", $detail,
                               $r["submitted_at"], $decided, $now, $state, $result, $r["decision_note"] ?: null);

        if ($r["status"] === "DIKEMBALIKAN") {
            $next = $revs[$i + 1] ?? null;
            $stages[] = flow_stage("Customer merevisi", "customer", null,
                                   $decided, $next ? $next["submitted_at"] : null, $now,
                                   $next ? "done" : "active",
                                   $next ? "Dikirim ulang ke Engineer" : "Menunggu Customer mengirim ulang");
        }
    }

    // Drafter: dari disetujui Engineer sampai Drafter menekan "Tandai Selesai"
    $firstFile  = $files ? $files[0]["uploaded_at"] : null;
    $lastFile   = $files ? $files[count($files) - 1]["uploaded_at"] : null;
    $finishedAt = $wo["finished_at"] ?? null;
    if (!$finishedAt && $wo["status"] === "SELESAI") $finishedAt = $lastFile;   // cadangan data lama
    if ($approvedAt) {
        $note = $files ? count($files) . " file diupload (pertama " . flow_fmt($firstFile) . ", terakhir " . flow_fmt($lastFile) . ")" : null;
        if ($finishedAt)      { $dResult = "Drawing penawaran selesai dan dikirim ke PPIC"; $dDetail = "Ditandai selesai oleh Drafter"; }
        elseif ($files)       { $dResult = "Drawing sudah diupload, menunggu Drafter menekan Tandai Selesai"; $dDetail = "Diupload oleh " . ($files[0]["uploaded_by_name"] ?: "Drafter"); }
        else                  { $dResult = "Sedang dikerjakan"; $dDetail = "Menunggu Drafter mengupload drawing"; }
        $stages[] = flow_stage("Drafter membuat dokumen penawaran", "drafter", $dDetail,
                               $approvedAt, $finishedAt, $now, $finishedAt ? "done" : "active", $dResult, $note);
    }

    // PPIC: dari penawaran selesai sampai PO/SO diinput (informasi saja, TIDAK masuk total)
    $linkedAt = $pf["linked_at"] ?? null;
    if ($finishedAt) {
        $ps = flow_stage("PPIC input PO/SO", "ppic",
                         $linkedAt ? "Diinput oleh " . ($pf["linked_by_name"] ?: "PPIC") : null,
                         $finishedAt, $linkedAt, $now,
                         $linkedAt ? "done" : "active",
                         $linkedAt ? "Project dibuat (PO " . ($pf["po_number"] ?? "-") . " / SO " . ($pf["so_number"] ?? "-") . ")"
                                   : "Menunggu PPIC input PO/SO",
                         "Tahap ini tidak dihitung ke total lama proses.");
        $ps["counted"] = false;
        $stages[] = $ps;
    }

    // Ringkasan: total + lama per pihak
    $perActor = ["customer" => 0, "engineer" => 0, "drafter" => 0, "ppic" => 0];
    $current = null;
    foreach ($stages as $s) {
        if (!$s["counted"]) continue;
        if ($s["seconds"] !== null) $perActor[$s["actor"]] += $s["seconds"];
        if ($s["ongoing"]) $current = $s["title"];
    }
    $returns = 0;
    foreach ($revs as $r) { if ($r["status"] === "DIKEMBALIKAN") $returns++; }

    fout(["success" => true, "data" => [
        "id"        => $woId,
        "wo_number" => $wo["wo_number"],
        "title"     => $wo["title"],
        "now"       => $now,
        "stages"    => $stages,
        "summary"   => [
            "started_at"     => $firstSubmit,
            "finished_at"    => $finishedAt,
            "finished"       => $finishedAt !== null,
            "linked_at"      => $linkedAt,
            "total_seconds"  => flow_secs($firstSubmit, $finishedAt ?: $now),
            "by_actor"       => $perActor,
            "return_count"   => $returns,
            "revision_count" => $nRev,
            "current_stage"  => $current,
        ],
    ]]);
}

/* =====================================================
   Engineer / Drafter / PPIC: info WO asal sebuah project (referensi)
===================================================== */
if ($action === "project_doc") {
    $pid = (int) ($_GET["project_id"] ?? 0);
    if ($pid <= 0) fout(["success" => false, "message" => "Project tidak valid."], 400);

    $st = $conn->prepare("SELECT pf.work_order_id, w.wo_number, w.title
                          FROM project_flow pf
                          JOIN work_orders w ON w.id = pf.work_order_id
                          WHERE pf.project_id = ? LIMIT 1");
    $st->bind_param("i", $pid);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();

    // Project lama (tanpa work order) -> tidak ada dokumen referensi
    if (!$row) fout(["success" => true, "data" => null]);

    $eng = engineer_counts($conn);
    $rev = latest_approved_rev($conn, (int) $row["work_order_id"]);
    fout(["success" => true, "data" => [
        "project_id"   => $pid,
        "wo_number"    => $row["wo_number"],
        "wo_title"     => $row["title"],
        "eng_count"    => $eng[$pid] ?? 0,
        "customer_doc" => $rev ? [
            "rev_no"       => (int) $rev["rev_no"],
            "view_url"     => "workorder/pdf.php?id=" . (int) $rev["id"],
            "download_url" => "workorder/pdf.php?id=" . (int) $rev["id"] . "&download=1",
        ] : null,
    ]]);
}

fout(["success" => false, "message" => "Action tidak dikenal."], 400);