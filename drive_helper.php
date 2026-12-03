<?php
/**
 * Lampiran Work Order dari Customer -> Google Drive.
 *
 * Alur dua tahap (supaya PDF yang dibuat saat Submit sudah memuat link Drive):
 *   1) action=stage_files : file diupload ke Drive (lewat Google Apps Script), link-nya
 *      disimpan sementara di session, dan dikirim balik ke browser.
 *   2) action=create / resubmit : browser mengirim isian (berisi link tadi) + PDF hasil generate.
 *      Server hanya memercayai link yang memang ada di session (atau link lama di database),
 *      bukan link kiriman browser.
 *
 * Khusus file gambar, salinan privat disimpan di uploads/workorder/img/ agar gambarnya bisa
 * ditampilkan langsung di PDF (gambar dari Drive tidak bisa ditempel langsung dari browser).
 * Peta salinan itu disimpan di answers["_local"] dan tidak pernah dikirim ke browser.
 */
// drive_config.php boleh belum ada: API tetap jalan, hanya upload lampiran yang menampilkan pesan "belum dikonfigurasi"
if (is_file(__DIR__ . "/drive_config.php")) require_once __DIR__ . "/drive_config.php";
if (!defined("WO_DRIVE_SCRIPT_URL")) define("WO_DRIVE_SCRIPT_URL", "");
if (!defined("WO_DRIVE_SECRET")) define("WO_DRIVE_SECRET", "");
require_once __DIR__ . "/upload_helper.php";

const WO_FILE_KEYS = [
    "sketsa", "foto_lokasi", "tabel_data_unit", "flowchart_unit", "wiring_electrical",
    "test_report", "sni", "brosur", "buku_manual", "partlist",
    "data_pelengkap_1", "data_pelengkap_2", "data_pelengkap_3", "data_pelengkap_4",
    "data_pelengkap_5", "data_pelengkap_6", "data_pelengkap_7", "data_pelengkap_8",
    "data_pelengkap_9", "data_pelengkap_10", "tanda_tangan",
];
const WO_REQUIRED_FILES = ["sketsa" => "Sketsa tangan / drawing", "tabel_data_unit" => "Tabel Data Unit", "tanda_tangan" => "Tanda tangan pemohon"];
const WO_ALLOWED_EXT = [
    "pdf", "doc", "docx", "txt", "rtf", "odt", "xls", "xlsx", "csv", "ods",
    "jpg", "jpeg", "png", "gif", "webp", "bmp", "heic", "dwg", "dxf", "dwf",
];
const WO_IMAGE_EXT = ["jpg", "jpeg", "png", "gif", "webp", "bmp"];   // bisa ditampilkan di PDF

/** Folder privat untuk salinan gambar (dibuat otomatis + diblok dari akses langsung). */
function wo_private_dir(string $sub): string
{
    $dir = __DIR__ . "/../uploads/workorder/" . $sub . "/";
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    if (!is_file($dir . ".htaccess")) {
        @file_put_contents($dir . ".htaccess",
            "# File hanya boleh diambil lewat workorder/API.php atau workorder/pdf.php\n" .
            "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n" .
            "<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
    }
    return $dir;
}

/** Simpan lampiran di uploads/workorder/att/ (folder privat, hanya bisa dibuka lewat workorder/API.php?action=attach). */
function wo_local_store(string $tmpPath, string $filename): array
{
    $dir  = wo_private_dir("att");
    $ext  = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $base = preg_replace('/[^A-Za-z0-9_-]/', "_", pathinfo($filename, PATHINFO_FILENAME));
    $name = bin2hex(random_bytes(12)) . "_" . substr($base, 0, 60) . "." . $ext;   // awalan acak = 24 karakter + "_"
    if (!@copy($tmpPath, $dir . $name)) {
        return ["success" => false, "message" => "Gagal menyimpan lampiran di server."];
    }
    // dicatat TANPA alamat server (bukan http://localhost/...) supaya link tetap benar setelah
    // pindah ke hosting; browser melengkapi alamatnya (lihat WOPDF.absUrl di workorder-pdf.js)
    return ["success" => true, "url" => "workorder/API.php?action=attach&f=" . rawurlencode($name), "message" => "OK"];
}

/**
 * Link lampiran lama "http://localhost/SIMDOTEK_3/workorder/API.php?action=attach&f=..."
 * diubah menjadi tanpa alamat server (sekali jalan; baris yang sudah benar dilewati).
 */
function wo_attach_relative_migrate(mysqli $conn): void
{
    foreach ([["work_orders", "answers"], ["work_order_revisions", "answers_snapshot"]] as [$table, $col]) {
        $res = $conn->query("SELECT id, $col AS a FROM $table WHERE $col LIKE '%action=attach%' AND $col LIKE '%http%'");
        if (!$res) continue;
        while ($r = $res->fetch_assoc()) {
            $a = json_decode((string) $r["a"], true);
            if (!is_array($a)) continue;
            $changed = false;
            foreach ($a as $k => $v) {
                if (is_string($v) && preg_match('~^https?://[^?]*/(workorder/API\.php\?action=attach&f=.+)$~i', $v, $m)) {
                    $a[$k] = $m[1];
                    $changed = true;
                }
            }
            if (!$changed) continue;
            $json = json_encode($a, JSON_UNESCAPED_UNICODE);
            $id   = (int) $r["id"];
            $up   = $conn->prepare("UPDATE $table SET $col = ? WHERE id = ?");
            $up->bind_param("si", $json, $id);
            $up->execute();
            $up->close();
        }
    }
}

/** Kirim 1 file ke Apps Script. Return ["success"=>bool, "url"=>string, "message"=>string] */
function wo_drive_upload(string $tmpPath, string $filename, string $mime): array
{
    // Kalau Google Drive tidak dikonfigurasi, lampiran disimpan di server sendiri
    if (WO_DRIVE_SCRIPT_URL === "" || WO_DRIVE_SECRET === "") {
        return wo_local_store($tmpPath, $filename);
    }
    if (!function_exists("curl_init")) {
        return ["success" => false, "message" => "Ekstensi cURL PHP belum aktif di server."];
    }
    $raw = @file_get_contents($tmpPath);
    if ($raw === false) return ["success" => false, "message" => "File upload tidak bisa dibaca server."];

    $payload = json_encode([
        "secret"   => WO_DRIVE_SECRET,
        "filename" => $filename,
        "mime"     => $mime ?: "application/octet-stream",
        "data"     => base64_encode($raw),
    ]);

    $ch = curl_init(WO_DRIVE_SCRIPT_URL);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => ["Content-Type: text/plain;charset=utf-8"],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,   // Apps Script membalas dengan redirect 302
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT        => 120,
    ]);
    $body = curl_exec($ch);
    $err  = curl_error($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($body === false) return ["success" => false, "message" => "Gagal menghubungi Google Drive: " . $err];
    $j = json_decode($body, true);
    if (!is_array($j)) return ["success" => false, "message" => "Balasan Google Drive tidak valid (HTTP $code). Periksa deployment Apps Script."];
    if (empty($j["success"]) || empty($j["url"])) {
        return ["success" => false, "message" => "Google Drive menolak upload: " . ($j["message"] ?? "tidak diketahui")];
    }
    return ["success" => true, "url" => (string) $j["url"], "message" => "OK"];
}

/**
 * TAHAP 1: proses semua file_<key> di $_FILES -> Drive (+ salinan lokal untuk gambar),
 * simpan hasilnya di session. Return [hasil per key, pesanError|null].
 */
function wo_stage_files(): array
{
    $result = [];
    foreach ($_FILES as $field => $f) {
        if (strpos($field, "file_") !== 0) continue;
        $key = substr($field, 5);
        if (!in_array($key, WO_FILE_KEYS, true)) continue;
        if (!isset($f["error"]) || is_array($f["error"]) || $f["error"] === UPLOAD_ERR_NO_FILE) continue;
        if ($f["error"] !== UPLOAD_ERR_OK) return [[], "Upload file gagal (kode error " . $f["error"] . ")."];
        if ($f["size"] > MAX_UPLOAD_SIZE) return [[], "Ukuran file melebihi batas maksimal 10 MB."];

        $name = (string) $f["name"];
        $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, WO_ALLOWED_EXT, true)) return [[], "Format file \"" . $name . "\" tidak didukung."];

        $up = wo_drive_upload($f["tmp_name"], $name, (string) ($f["type"] ?? ""));
        if (!$up["success"]) return [[], $up["message"]];

        $local = null;
        if (in_array($ext, WO_IMAGE_EXT, true)) {
            $dir  = wo_private_dir("img");
            $file = "img_" . date("YmdHis") . "_" . bin2hex(random_bytes(4)) . "." . $ext;
            if (!@copy($f["tmp_name"], $dir . $file)) return [[], "Gagal menyimpan salinan gambar di server."];
            $local = "uploads/workorder/img/" . $file;
        }
        $_SESSION["wo_stage"][$key] = ["url" => $up["url"], "name" => $name, "local" => $local];
        $result[$key] = ["url" => $up["url"], "name" => $name, "is_image" => $local !== null];
    }
    return [$result, null];
}

/**
 * TAHAP 2: tetapkan nilai semua field file di $ans secara otomatis dari sumber tepercaya:
 *   - link yang ada di session DAN sama dengan kiriman browser  -> file baru
 *   - selain itu: link lama di database ($old) bila ada, kalau tidak kosong.
 * Salinan lokal gambar ($ans["_local"]) ikut disesuaikan. Return pesan error atau null.
 */
function wo_apply_stage(array &$ans, array $old = []): ?string
{
    unset($ans["_local"]);
    $local = is_array($old["_local"] ?? null) ? $old["_local"] : [];

    foreach (WO_FILE_KEYS as $key) {
        $st = $_SESSION["wo_stage"][$key] ?? null;
        $sent = isset($ans[$key]) && is_scalar($ans[$key]) ? trim((string) $ans[$key]) : "";
        if ($st && $sent !== "" && $sent === $st["url"]) {
            $ans[$key] = $st["url"];
            if (!empty($st["local"])) $local[$key] = $st["local"]; else unset($local[$key]);
        } else {
            $ans[$key] = isset($old[$key]) && is_scalar($old[$key]) ? (string) $old[$key] : "";
            if ($ans[$key] === "") unset($local[$key]);
        }
    }
    foreach (WO_REQUIRED_FILES as $key => $label) {
        if ($ans[$key] === "") return $label . " wajib diupload.";
    }
    if ($local) $ans["_local"] = $local;
    return null;
}