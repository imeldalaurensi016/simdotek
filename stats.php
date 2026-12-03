<?php
/**
 * Statistik ringkas untuk grafik di Panel Admin (admin-dashboard.html).
 *
 * GET -> JSON { success, data: { kpi, months, series, wo_status, documents, generated_at } }
 *
 * Khusus akun Administrator (sama seperti auth/switch_role.php).
 * Hanya MEMBACA data; tidak ada tabel/kolom yang dibuat atau diubah.
 * Setiap query dibungkus try/catch: kalau satu tabel belum ada, bagian itu
 * bernilai 0 dan bagian lain tetap tampil.
 */
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";

header("Content-Type: application/json; charset=UTF-8");
header("Cache-Control: no-store");

$user = require_login();
if (empty($user["is_admin"]) || ($user["division"] ?? "") !== "admin") {
    json_error("Hanya admin yang dapat melihat statistik ini.", 403);
}
if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    json_error("Method tidak diperbolehkan.", 405);
}

/* ---------- helper ---------- */
function st_rows(mysqli $conn, string $sql): array
{
    try {
        $res = $conn->query($sql);
        if (!$res) return [];
        $out = [];
        while ($r = $res->fetch_assoc()) $out[] = $r;
        return $out;
    } catch (Throwable $e) {
        return [];
    }
}

function st_scalar(mysqli $conn, string $sql, $default = 0)
{
    $rows = st_rows($conn, $sql);
    if (!$rows) return $default;
    $v = array_values($rows[0])[0] ?? null;
    return $v === null ? $default : $v;
}

function st_has_col(mysqli $conn, string $table, string $col): bool
{
    try {
        $t = $conn->real_escape_string($table);
        $c = $conn->real_escape_string($col);
        $res = $conn->query("SHOW COLUMNS FROM `{$t}` LIKE '{$c}'");
        return $res && $res->num_rows > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function st_has_table(mysqli $conn, string $table): bool
{
    try {
        $t = $conn->real_escape_string($table);
        $res = $conn->query("SHOW TABLES LIKE '{$t}'");
        return $res && $res->num_rows > 0;
    } catch (Throwable $e) {
        return false;
    }
}

/* 6 bulan terakhir (termasuk bulan ini), format YYYY-MM */
$months = [];
for ($i = 5; $i >= 0; $i--) {
    $months[] = date("Y-m", strtotime("first day of -{$i} month"));
}
$since = $months[0] . "-01";

/* hasil GROUP BY bulan -> array nilai sejajar dengan $months */
function st_monthly(mysqli $conn, string $table, string $dateExpr, array $months, string $since, string $where = "1=1"): array
{
    $map = [];
    if (st_has_table($conn, $table)) {
        $rows = st_rows(
            $conn,
            "SELECT DATE_FORMAT({$dateExpr}, '%Y-%m') AS ym, COUNT(*) AS n
             FROM `{$table}`
             WHERE {$where} AND {$dateExpr} >= '{$since}'
             GROUP BY ym"
        );
        foreach ($rows as $r) $map[$r["ym"]] = (int) $r["n"];
    }
    $out = [];
    foreach ($months as $m) $out[] = $map[$m] ?? 0;
    return $out;
}

/* ---------- Project ---------- */
$hasProjects = st_has_table($conn, "projects");
$hasFinished = $hasProjects && st_has_col($conn, "projects", "finished_at");

$projectsTotal    = $hasProjects ? (int) st_scalar($conn, "SELECT COUNT(*) FROM projects") : 0;
$projectsFinished = $hasFinished ? (int) st_scalar($conn, "SELECT COUNT(*) FROM projects WHERE finished_at IS NOT NULL") : 0;
$projectsRunning  = max(0, $projectsTotal - $projectsFinished);

$projDateExpr = "project_date";
if ($hasProjects && st_has_col($conn, "projects", "created_at")) {
    $projDateExpr = "COALESCE(project_date, created_at)";
}
$projectMonthly = $hasProjects ? st_monthly($conn, "projects", $projDateExpr, $months, $since) : array_fill(0, 6, 0);

/* rata-rata durasi (hari) dari WO dikirim sampai project dikonfirmasi selesai */
$avgDays = null;
if ($hasFinished && st_has_table($conn, "project_flow") && st_has_table($conn, "work_orders")) {
    $v = st_scalar(
        $conn,
        "SELECT AVG(TIMESTAMPDIFF(HOUR, COALESCE(w.submitted_at, w.created_at), p.finished_at)) / 24
         FROM projects p
         JOIN project_flow pf ON pf.project_id = p.id
         JOIN work_orders w ON w.id = pf.work_order_id
         WHERE p.finished_at IS NOT NULL",
        null
    );
    if ($v !== null) $avgDays = round((float) $v, 1);
}

/* ---------- Work Order ---------- */
$hasWo = st_has_table($conn, "work_orders");
$woStatus = [];
if ($hasWo) {
    foreach (st_rows($conn, "SELECT status, COUNT(*) AS n FROM work_orders GROUP BY status") as $r) {
        $woStatus[(string) $r["status"]] = (int) $r["n"];
    }
}
$woTotal   = array_sum($woStatus);
$woWaiting = $woStatus["MENUNGGU_ENGINEER"] ?? 0;

$woDateExpr = st_has_col($conn, "work_orders", "submitted_at") ? "COALESCE(submitted_at, created_at)" : "created_at";
$woMonthly  = $hasWo ? st_monthly($conn, "work_orders", $woDateExpr, $months, $since) : array_fill(0, 6, 0);

/* ---------- Drawing ---------- */
$hasDrawings = st_has_table($conn, "drawings");
$drawingsActive = $hasDrawings ? (int) st_scalar($conn, "SELECT COUNT(*) FROM drawings WHERE is_active = 1") : 0;
$drawingMonthly = $hasDrawings ? st_monthly($conn, "drawings", "uploaded_at", $months, $since) : array_fill(0, 6, 0);

/* ---------- Dokumen per kategori ---------- */
function st_count_docs(mysqli $conn, string $table): int
{
    if (!st_has_table($conn, $table)) return 0;
    $where = st_has_col($conn, $table, "is_active") ? " WHERE is_active = 1" : "";
    return (int) st_scalar($conn, "SELECT COUNT(*) FROM `{$table}`{$where}");
}

$documents = [
    ["label" => "Drawing",          "value" => $drawingsActive],
    ["label" => "KOK",              "value" => st_count_docs($conn, "kok_files")],
    ["label" => "Time Schedule",    "value" => st_count_docs($conn, "time_schedules")],
    ["label" => "S-Curve",          "value" => st_count_docs($conn, "s_curve_files")],
    ["label" => "Nesting",          "value" => st_count_docs($conn, "nesting_files")],
    ["label" => "Dokumen Engineer", "value" => st_count_docs($conn, "engineer_files")],
    ["label" => "Laporan Warehouse","value" => st_count_docs($conn, "warehouse_reports")],
    ["label" => "Konsep",           "value" => st_count_docs($conn, "konsep_files")],
];
usort($documents, function ($a, $b) { return $b["value"] <=> $a["value"]; });

echo json_encode([
    "success" => true,
    "data" => [
        "generated_at" => date("Y-m-d H:i:s"),
        "kpi" => [
            "projects_total"    => $projectsTotal,
            "projects_running"  => $projectsRunning,
            "projects_finished" => $projectsFinished,
            "wo_total"          => $woTotal,
            "wo_waiting"        => $woWaiting,
            "drawings_active"   => $drawingsActive,
            "avg_days"          => $avgDays,
        ],
        "months" => $months,
        "series" => [
            "wo"      => $woMonthly,
            "project" => $projectMonthly,
            "drawing" => $drawingMonthly,
        ],
        "wo_status" => $woStatus,
        "documents" => $documents,
    ],
], JSON_UNESCAPED_UNICODE);

$conn->close();