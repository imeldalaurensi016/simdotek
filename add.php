<?php
require_once __DIR__ . "/common.php";
$user = require_role(["engineer", "drafter"]);   // Engineer berkomentar, Drafter / Electrical membalas

if ($_SERVER["REQUEST_METHOD"] !== "POST") { dc_out(false, ["message" => "Metode tidak diizinkan."], 405); }

$pid  = (int) ($_POST["project_id"] ?? 0);
$num  = trim((string) ($_POST["drawing_number"] ?? ""));
$text = trim((string) ($_POST["comment"] ?? ""));

if ($pid <= 0 || $num === "")  { dc_out(false, ["message" => "Data komentar tidak lengkap."], 400); }
if ($text === "")              { dc_out(false, ["message" => "Komentar tidak boleh kosong."], 400); }
if (mb_strlen($text, "UTF-8") > DC_MAX_LEN) { dc_out(false, ["message" => "Komentar maksimal " . DC_MAX_LEN . " karakter."], 400); }

$uid  = (int) ($user["id"] ?? 0);
$isEng = $user["role"] === "engineer";
$name = (string) ($user["name"] ?? ($isEng ? "Engineer" : "Drafter"));

try {
    // Project harus ada
    $st = $conn->prepare("SELECT po_number, project_name FROM projects WHERE id = ? LIMIT 1");
    $st->bind_param("i", $pid);
    $st->execute();
    $project = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$project) { dc_out(false, ["message" => "Project tidak ditemukan."], 404); }

    // Drawing harus ada di project ini; ambil revisi aktifnya
    $st = $conn->prepare(
        "SELECT drawing_number, revision_number FROM drawings
         WHERE project_id = ? AND drawing_number = ? AND is_active = 1
         ORDER BY revision_number DESC LIMIT 1"
    );
    $st->bind_param("is", $pid, $num);
    $st->execute();
    $dr = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$dr) { dc_out(false, ["message" => "Drawing tidak ditemukan di project ini."], 404); }

    $drawingNo = $dr["drawing_number"];
    $rev       = (int) $dr["revision_number"];
    // Electrical memakai sesi role drafter; label di komentar tetap menunjukkan divisi aslinya
    $role      = $isEng ? "engineer" : ((($user["division"] ?? "") === "electrical") ? "electrical" : "drafter");

    $st = $conn->prepare(
        "INSERT INTO drawing_comments (project_id, drawing_number, revision_number, comment, created_by, created_by_name, created_by_role)
         VALUES (?,?,?,?,?,?,?)"
    );
    $st->bind_param("isisiss", $pid, $drawingNo, $rev, $text, $uid, $name, $role);
    $st->execute();
    $newId = (int) $conn->insert_id;
    $st->close();

    // Beri tahu pihak lawan (Engineer -> Drafter, Drafter -> Engineer).
    // Dibungkus try/catch: gagal notifikasi tidak boleh membatalkan komentar.
    try {
        $short = mb_strlen($text, "UTF-8") > 90 ? mb_substr($text, 0, 90, "UTF-8") . "..." : $text;
        $who   = $isEng ? "Engineer" : ($role === "electrical" ? "Electrical" : "Drafter");
        create_notification(
            $conn,
            "engineer",
            $isEng ? "Komentar Revisi Drawing" : "Balasan Komentar Drawing",
            $who . ($isEng ? " berkomentar" : " membalas komentar") . " pada drawing " . $drawingNo . " (Rev." . $rev . ") project " . $project["po_number"] . ": \"" . $short . "\"",
            [$isEng ? "drafter" : "engineer"],
            $pid,
            $isEng ? "engineer" : "drafter"
        );
    } catch (Throwable $e) { /* abaikan */ }

    dc_out(true, ["data" => ["id" => $newId]]);
} catch (Throwable $e) {
    dc_out(false, ["message" => "Gagal menyimpan komentar."], 500);
}