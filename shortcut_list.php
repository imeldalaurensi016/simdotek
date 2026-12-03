<?php
require_once __DIR__ . "/Shortcut_common.php";

$pid = trim($_GET["project_id"] ?? "");
if ($pid === "" || !ctype_digit($pid)) { sc_out(false, ["message" => "Project tidak valid."], 400); }
$pid = (int) $pid;

$cols = sc_has_cross($conn) ? "id, target_type, target_project_id, target_ref, dest_folder, created_by, created_at"
                            : "id, target_type, NULL AS target_project_id, target_ref, dest_folder, created_by, created_at";
$st = $conn->prepare(
    "SELECT $cols
     FROM drawing_shortcut_links WHERE project_id = ? ORDER BY created_at ASC, id ASC"
);
if (!$st) { sc_out(false, ["message" => "Gagal menyiapkan query: " . $conn->error], 500); }
$st->bind_param("i", $pid);
$st->execute();
$res = $st->get_result();
$rows = [];
while ($r = $res->fetch_assoc()) {
    $r["id"] = (int) $r["id"];
    $rows[] = $r;
}
$st->close();
sc_out(true, ["data" => $rows]);