<?php

// Kalau ada error fatal PHP, balas JSON berisi pesan aslinya (bukan halaman HTML),
// supaya halaman upload bisa menampilkan penyebab sebenarnya.
ob_start();
ini_set("display_errors", "0");
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e["type"], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        while (ob_get_level()) { ob_end_clean(); }
        if (!headers_sent()) { header("Content-Type: application/json; charset=UTF-8"); }
        echo json_encode([
            "success" => false,
            "message" => "Error server: " . $e["message"] . " (" . basename($e["file"]) . ":" . $e["line"] . ")"
        ], JSON_UNESCAPED_UNICODE);
    }
});

/**
 * Upload drawing BANYAK FILE sekaligus (dipakai fitur "Upload Folder"
 * dan tombol "Revisi" per baris).
 *
 * Aturan:
 *  - File dikelompokkan per NOMOR DRAWING = nama file tanpa ekstensi.
 *    Contoh: "GA-001.pdf" + "GA-001.dwg" => satu drawing "GA-001".
 *  - Nomor drawing belum pernah ada di project ini  => Rev.1 (Baru).
 *  - Nomor drawing sudah ada                        => Rev.N+1 (Revisi),
 *    versi lama disimpan sebagai riwayat (is_active = 0).
 *  - Drawing lain yang tidak ikut diupload TIDAK disentuh (tetap aktif).
 *  - Kalau POST "drawing_number" dikirim (tombol Revisi), semua file
 *    dianggap satu drawing dengan nomor itu, apa pun nama filenya.
 *
 * Endpoint ini dipanggil berkali-kali oleh browser (per beberapa drawing)
 * supaya tidak kena batas max_file_uploads PHP (default 20).
 * Notifikasi TIDAK dibuat di sini, tapi sekali saja di akhir lewat
 * drawing/notify_batch.php supaya lonceng divisi lain tidak spam.
 */

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/upload_helper.php";
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/drawing_folder.php";
header("Content-Type: application/json; charset=UTF-8");

// Hanya Drafter yang boleh upload / merevisi drawing.
$user = require_role(["drafter"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Method tidak diperbolehkan."]);
    exit;
}

$project_id  = (int) ($_POST["project_id"] ?? 0);
drawing_block_if_done($conn, $project_id);   // Gambar Selesai = drawing terkunci
$uploaded_by = (string) $user["id"];   // dari session login, bukan dari browser

if ($project_id <= 0) {
    echo json_encode(["success" => false, "message" => "project_id wajib diisi."]);
    exit;
}

if (!isset($_FILES["files"]) || !is_array($_FILES["files"]["name"])) {
    echo json_encode(["success" => false, "message" => "Tidak ada file yang diterima server. Cek juga post_max_size / upload_max_filesize di php.ini."]);
    exit;
}

// Ekstensi -> slot kolom database
const PREVIEW_EXT = ["pdf", "jpg", "jpeg", "png", "html", "htm"];   // disimpan di kolom pdf_path
const CAD_EXT     = ["dwg", "dxf", "drw"];           // disimpan di kolom dwg_path

$chk = $conn->prepare("SELECT id FROM projects WHERE id = ? LIMIT 1");
$chk->bind_param("i", $project_id);
$chk->execute();
$projectExists = $chk->get_result()->num_rows > 0;
$chk->close();

if (!$projectExists) {
    echo json_encode(["success" => false, "message" => "Project tidak ditemukan."]);
    exit;
}

// Upload drawing terkunci sampai Engineer mengunggah dokumen untuk project ini.
// (Kalau tabel engineer_files belum ada, pemeriksaan dilewati supaya upload tidak macet.)
$engChk = @$conn->prepare("SELECT COUNT(*) AS n FROM engineer_files WHERE project_id = ? AND (pdf_path IS NOT NULL OR dwg_path IS NOT NULL)");
if ($engChk) {
    $engChk->bind_param("i", $project_id);
    $engChk->execute();
    $engRow = $engChk->get_result()->fetch_assoc();
    $engChk->close();
    if ((int) ($engRow["n"] ?? 0) === 0) {
        http_response_code(403);
        echo json_encode(["success" => false, "message" => "Upload drawing terkunci: Engineer belum mengunggah dokumen untuk project ini."]);
        exit;
    }
}

// Nama folder asal (seperti Google Drive). Kosong = file satuan.
$hasFolderCol = drawing_ensure_folder_column($conn);
$hasFolderTbl = $hasFolderCol && drawing_ensure_folder_table($conn);   // tabel folder + drawings.folder_id
$folderName   = $hasFolderCol ? drawing_clean_folder_name($_POST["folder_name"] ?? "") : null;

// Folder per drawing: JSON {"nomor drawing (huruf kecil)": "Folder Induk/Subfolder"}
// dikirim halaman supaya struktur folder (termasuk subfolder) ikut tersimpan.
$folderMap = json_decode((string) ($_POST["folder_map"] ?? ""), true);
if (!is_array($folderMap)) { $folderMap = []; }
$folderMap = array_change_key_case($folderMap, CASE_LOWER);

/* ---------- 1. Kelompokkan file per nomor drawing ---------- */

$groups = [];   // key (lowercase) => ["number" => ..., "pdf" => file|null, "dwg" => file|null]
$skipped = [];  // file yang ditolak (format salah / dobel)

// Dipakai tombol "Revisi" per baris: semua file yang dikirim dianggap satu drawing
// dengan nomor ini, apa pun nama filenya.
$override = trim($_POST["drawing_number"] ?? "");

$count = count($_FILES["files"]["name"]);

for ($i = 0; $i < $count; $i++) {

    $file = [
        "name"     => $_FILES["files"]["name"][$i],
        "type"     => $_FILES["files"]["type"][$i],
        "tmp_name" => $_FILES["files"]["tmp_name"][$i],
        "error"    => $_FILES["files"]["error"][$i],
        "size"     => $_FILES["files"]["size"][$i],
    ];

    $base = pathinfo($file["name"], PATHINFO_FILENAME);
    $ext  = strtolower(pathinfo($file["name"], PATHINFO_EXTENSION));
    $number = $override !== "" ? $override : trim($base);

    if ($number === "") {
        $skipped[] = ["file" => $file["name"], "reason" => "Nama file kosong."];
        continue;
    }

    if (in_array($ext, PREVIEW_EXT, true)) {
        $slot = "pdf";
    } elseif (in_array($ext, CAD_EXT, true)) {
        $slot = "dwg";
    } else {
        $skipped[] = ["file" => $file["name"], "reason" => "Format ." . $ext . " tidak didukung."];
        continue;
    }

    $key = mb_strtolower($number);

    if (!isset($groups[$key])) {
        $groups[$key] = ["number" => $number, "pdf" => null, "dwg" => null];
    }

    if ($groups[$key][$slot] !== null) {
        $skipped[] = ["file" => $file["name"], "reason" => "Dobel untuk drawing " . $number . " (sudah ada file lain di slot yang sama)."];
        continue;
    }

    $groups[$key][$slot] = $file;
}

/* ---------- 2. Proses tiap drawing ---------- */

$uploaded_by_val = $uploaded_by !== "" ? (int) $uploaded_by : null;
$results = [];

foreach ($groups as $gkey => $g) {

    $number = $g["number"];
    $pdf_path = null;
    $dwg_path = null;
    $newPdf = null;   // file yang BARU diupload di putaran ini (untuk dibersihkan kalau gagal)
    $newDwg = null;

    try {

        if ($g["pdf"] !== null) {
            $up = handle_file_upload($g["pdf"], "drawing/pdf", PREVIEW_EXT);
            if (!$up["success"]) {
                throw new RuntimeException($g["pdf"]["name"] . ": " . $up["message"]);
            }
            $pdf_path = $up["path"];
            $newPdf = $pdf_path;
        }

        if ($g["dwg"] !== null) {
            $up = handle_file_upload($g["dwg"], "drawing/dwg", CAD_EXT);
            if (!$up["success"]) {
                throw new RuntimeException($g["dwg"]["name"] . ": " . $up["message"]);
            }
            $dwg_path = $up["path"];
            $newDwg = $dwg_path;
        }

        $conn->begin_transaction();

        $find = $conn->prepare("
            SELECT revision_number, pdf_path, dwg_path" . ($hasFolderCol ? ", folder_name" : "") . "
            FROM drawings
            WHERE project_id = ? AND drawing_number = ?
            ORDER BY revision_number DESC
            LIMIT 1
            FOR UPDATE
        ");
        $find->bind_param("is", $project_id, $number);
        $find->execute();
        $found = $find->get_result();

        $nextRevision = 0;   // upload pertama = Rev.0
        $isRevision = false;
        $inherited = [];
        $rowFolder = $folderName;   // folder tujuan baris ini
        if ($hasFolderCol && isset($folderMap[$gkey])) { $rowFolder = drawing_clean_folder_name($folderMap[$gkey]); }

        if ($found->num_rows > 0) {
            $last = $found->fetch_assoc();
            $nextRevision = (int) $last["revision_number"] + 1;
            $isRevision = true;

            // Revisi dari tombol "Revisi" (tanpa folder dikirim) tetap berada di folder yang sama.
            if ($rowFolder === null && $hasFolderCol && !empty($last["folder_name"])) { $rowFolder = $last["folder_name"]; }

            // Revisi yang hanya mengganti SATU jenis file (mis. hanya DWG):
            // jenis lain otomatis memakai file dari revisi sebelumnya, tidak jadi kosong.
            if ($pdf_path === null && !empty($last["pdf_path"])) { $pdf_path = $last["pdf_path"]; $inherited[] = "PDF/gambar"; }
            if ($dwg_path === null && !empty($last["dwg_path"])) { $dwg_path = $last["dwg_path"]; $inherited[] = "DWG"; }

            // Versi lama dijadikan riwayat (tetap tersimpan, tidak tampil di daftar aktif)
            $lock = $conn->prepare("
                UPDATE drawings
                SET is_active = 0
                WHERE project_id = ? AND drawing_number = ? AND is_active = 1
            ");
            $lock->bind_param("is", $project_id, $number);
            $lock->execute();
            $lock->close();
        }

        $find->close();

        if ($hasFolderTbl) {
            // Folder disimpan sebagai baris sendiri di drawing_folders; drawing menunjuk lewat folder_id.
            $folderId = drawing_folder_id($conn, $project_id, $rowFolder, $uploaded_by_val);
            $ins = $conn->prepare("
                INSERT INTO drawings
                    (project_id, drawing_number, revision_number, pdf_path, dwg_path, is_active, uploaded_by, folder_name, folder_id)
                VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?)
            ");
            $ins->bind_param("isissisi", $project_id, $number, $nextRevision, $pdf_path, $dwg_path, $uploaded_by_val, $rowFolder, $folderId);
        } elseif ($hasFolderCol) {
            $ins = $conn->prepare("
                INSERT INTO drawings
                    (project_id, drawing_number, revision_number, pdf_path, dwg_path, is_active, uploaded_by, folder_name)
                VALUES (?, ?, ?, ?, ?, 1, ?, ?)
            ");
            $ins->bind_param("isissis", $project_id, $number, $nextRevision, $pdf_path, $dwg_path, $uploaded_by_val, $rowFolder);
        } else {
            $ins = $conn->prepare("
                INSERT INTO drawings
                    (project_id, drawing_number, revision_number, pdf_path, dwg_path, is_active, uploaded_by)
                VALUES (?, ?, ?, ?, ?, 1, ?)
            ");
            $ins->bind_param("isissi", $project_id, $number, $nextRevision, $pdf_path, $dwg_path, $uploaded_by_val);
        }
        $ins->execute();
        $ins->close();

        $conn->commit();

        $warning = null;
        if ($pdf_path === null) { $warning = "tanpa PDF/gambar"; }
        if ($dwg_path === null) { $warning = $warning ? ($warning . " dan tanpa DWG") : "tanpa DWG"; }

        $results[] = [
            "drawing_number" => $number,
            "revision_number" => $nextRevision,
            "status" => $isRevision ? "revisi" : "baru",
            "warning" => $warning,
            "inherited" => $inherited,
            "folder" => $rowFolder
        ];

    } catch (Throwable $e) {

        @$conn->rollback();

        // Jangan tinggalkan file yatim di server kalau penyimpanan database gagal
        foreach ([$newPdf, $newDwg] as $orphan) {
            if ($orphan) { @unlink(__DIR__ . "/../" . $orphan); }
        }

        $results[] = [
            "drawing_number" => $number,
            "status" => "gagal",
            "message" => $e->getMessage()
        ];
    }
}

$baru   = count(array_filter($results, fn($r) => $r["status"] === "baru"));
$revisi = count(array_filter($results, fn($r) => $r["status"] === "revisi"));
$gagal  = count(array_filter($results, fn($r) => $r["status"] === "gagal"));

echo json_encode([
    "success" => true,
    "summary" => ["baru" => $baru, "revisi" => $revisi, "gagal" => $gagal],
    "results" => $results,
    "skipped" => $skipped
], JSON_UNESCAPED_UNICODE);

$conn->close();