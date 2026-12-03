<?php

/**
 * Helper data project (dipakai project/list.php & project/detail.php).
 *  - Versi lama file (is_active = 0) hanya untuk PPIC (drawing: PPIC + Drafter).
 *  - Drawing PDF : produksi, qc, ppic, drafter, warehouse
 *  - Drawing DWG : produksi, nesting, ppic, drafter, warehouse
 */

// Error apa pun dikirim sebagai JSON supaya muncul di halaman, bukan data kosong.
set_exception_handler(function ($e) {
    if (!headers_sent()) {
        http_response_code(500);
        header("Content-Type: application/json; charset=UTF-8");
    }
    echo json_encode(
        ["success" => false, "message" => "Server error: " . $e->getMessage()],
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
});

if (!defined("DRAWING_HISTORY_ROLES")) {
    define("DRAWING_HISTORY_ROLES", ["ppic", "drafter"]);
    define("DRAWING_PDF_ROLES", ["produksi", "qc", "ppic", "drafter", "warehouse", "engineer"]);   // sama dengan drawing/list.php & drawing/file.php
    define("DRAWING_DWG_ROLES", ["ppic", "drafter", "engineer", "produksi", "warehouse", "qc", "nesting"]);   // file CAD tidak bisa dilihat di browser, jadi semua yang berhak boleh mengunduhnya
}
if (!defined("DRAWING_DOWNLOAD_ROLES")) {
    // boleh mengunduh drawing (PDF/gambar, CAD, ZIP folder); Produksi, Warehouse, QC/PC hanya melihat di browser
    define("DRAWING_DOWNLOAD_ROLES", ["ppic", "drafter", "engineer", "nesting"]);   // unduh PDF/gambar & ZIP folder; Produksi, Warehouse, QC/PC hanya melihat PDF/gambar
}
if (!function_exists("drawing_can_see_history")) {
    function drawing_can_see_history(string $role): bool { return in_array($role, DRAWING_HISTORY_ROLES, true); }
    function drawing_can_access_type(string $role, string $type): bool { return in_array($role, $type === "pdf" ? DRAWING_PDF_ROLES : DRAWING_DWG_ROLES, true); }
}
if (!function_exists("drawing_can_download")) {
    function drawing_can_download(string $role): bool { return in_array($role, DRAWING_DOWNLOAD_ROLES, true); }
}

require_once __DIR__ . "/doc_access.php";

/** $kind: kok | nesting | time_schedule | s_curve  (role yang tidak berhak mendapat daftar kosong) */
function pd_fetch_files(mysqli $conn, string $kind, int $projectId, string $role): array
{
    if (!doc_can_access($role, $kind)) return [];

    $map = [
        "kok"           => ["kok_files",     ""],
        "nesting"       => ["nesting_files", ", k.status"],
        "time_schedule" => ["time_schedules",""],
        "s_curve"       => ["s_curve_files",  ", k.file_type"],
    ];
    [$table, $extra] = $map[$kind];

    $sql = "SELECT k.id, k.project_id, k.file_name, k.file_path, k.is_active, k.uploaded_by,
                   u.name AS uploaded_by_name, k.uploaded_at" . $extra . "
            FROM {$table} k
            LEFT JOIN users u ON u.id = k.uploaded_by
            WHERE k.project_id = ?
            ORDER BY k.uploaded_at DESC, k.id DESC";

    $rows = [];
    $st = $conn->prepare($sql);
    if (!$st) throw new RuntimeException("Query {$kind} gagal: " . $conn->error);
    $st->bind_param("i", $projectId);
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) {
        $r["id"] = (int) $r["id"];
        $r["is_active"] = (int) $r["is_active"];
        if ($r["is_active"] === 1 || $role === "ppic") $rows[] = $r;
    }
    $st->close();
    return $rows;
}

function pd_fetch_drawing_rows(mysqli $conn, int $projectId, string $role): array
{
    $canHistory = drawing_can_see_history($role);
    $canPdf = drawing_can_access_type($role, "pdf");
    $canDwg = drawing_can_access_type($role, "dwg");

    $sql = "SELECT d.id, d.project_id, d.drawing_number, d.revision_number, d.pdf_path, d.dwg_path,
                   d.is_active, d.uploaded_by, u.name AS uploaded_by_name, d.uploaded_at
            FROM drawings d
            LEFT JOIN users u ON u.id = d.uploaded_by
            WHERE d.project_id = ?" . ($canHistory ? "" : " AND d.is_active = 1") . "
            ORDER BY d.drawing_number ASC, d.revision_number DESC, d.id DESC";

    $rows = [];
    $st = $conn->prepare($sql);
    if (!$st) throw new RuntimeException("Query drawing gagal: " . $conn->error);
    $st->bind_param("i", $projectId);
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) {
        $r["id"] = (int) $r["id"];
        $r["revision_number"] = (int) $r["revision_number"];
        $r["is_active"] = (int) $r["is_active"];
        $r["is_image"] = $r["pdf_path"] ? (bool) preg_match('/\.(jpe?g|png)$/i', $r["pdf_path"]) : false;
        $r["is_locked"] = ($r["is_active"] === 0);

        if ($r["is_active"] === 1) {
            $recent = strtotime($r["uploaded_at"]) >= strtotime("-24 hours");   // badge Baru/Diperbarui 24 jam (sama dengan drawing/list.php)
            $r["badge"] = $recent ? ($r["revision_number"] > 0 ? "diperbarui" : "baru") : null;
        }

        $r["cad_ext"] = ($canPdf && $r["dwg_path"]) ? strtoupper(pathinfo($r["dwg_path"], PATHINFO_EXTENSION)) : null;   // CAD tetap terlihat walau tidak bisa diunduh
        if (!$canPdf) $r["pdf_path"] = null;
        if (!$canDwg) $r["dwg_path"] = null;

        $rows[] = $r;
    }
    $st->close();
    return $rows;
}

function pd_group_drawings(array $rows): array
{
    $groups = [];
    foreach ($rows as $r) {
        $k = $r["drawing_number"];
        if (!isset($groups[$k])) $groups[$k] = ["drawing_number" => $k, "active" => null, "history" => []];
        if ($r["is_active"] === 1) $groups[$k]["active"] = $r;
        else $groups[$k]["history"][] = $r;
    }
    $out = [];
    foreach ($groups as $g) {
        if (!$g["active"]) continue;
        $g["history"] = array_merge([$g["active"]], $g["history"]);
        $out[] = $g;
    }
    return $out;
}