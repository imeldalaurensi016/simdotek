<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/../config/report_helper.php";

header("Content-Type: application/json; charset=UTF-8");
require_role(wr_view_roles());   // report dikirim ke Warehouse & Produksi; QC ikut melihat

wr_ensure($conn);

$project_id = (int) ($_GET["project_id"] ?? 0);
if ($project_id <= 0) json_error("project_id wajib diisi.", 400);

/* versi berlaku + siapa yang terakhir memperbarui (Produksi) */
$st = $conn->prepare(
    "SELECT r.id, r.project_id, r.file_name, r.note, r.uploaded_by,
            u.name AS uploaded_by_name, r.uploaded_at,
            r.rev_no, r.updated_at, r.updated_by_role, r.update_note, uu.name AS updated_by_name,
            r.done_at, ud.name AS done_by_name
     FROM warehouse_reports r
     LEFT JOIN users u ON u.id = r.uploaded_by
     LEFT JOIN users uu ON uu.id = r.updated_by
     LEFT JOIN users ud ON ud.id = r.done_by
     WHERE r.project_id = ?
     ORDER BY COALESCE(r.updated_at, r.uploaded_at) DESC, r.id DESC"
);

if (!$st) json_error("Query report gagal: " . $conn->error, 500);

$st->bind_param("i", $project_id);
$st->execute();
$res = $st->get_result();

$rows = [];
$byId = [];
while ($row = $res->fetch_assoc()) {
    $row["id"] = (int) $row["id"];
    $row["rev_no"] = (int) $row["rev_no"];
    $row["versions"] = [];
    $byId[$row["id"]] = count($rows);
    $rows[] = $row;
}
$st->close();

/* riwayat versi sebelumnya (terbaru dulu), tetap bisa dibuka lewat file.php?v=<id> */
if ($rows) {
    $ids = implode(",", array_map("intval", array_keys($byId)));
    $vr = $conn->query("SELECT v.id, v.report_id, v.rev_no, v.file_name, v.note, v.uploaded_role, v.uploaded_at, u.name AS uploaded_by_name
                        FROM warehouse_report_versions v LEFT JOIN users u ON u.id = v.uploaded_by
                        WHERE v.report_id IN ($ids) ORDER BY v.rev_no DESC, v.id DESC");
    while ($vr && ($v = $vr->fetch_assoc())) {
        $v["id"] = (int) $v["id"];
        $v["rev_no"] = (int) $v["rev_no"];
        $rows[$byId[(int) $v["report_id"]]]["versions"][] = $v;
    }
}

echo json_encode(["success" => true, "data" => $rows], JSON_UNESCAPED_UNICODE);
$conn->close();
