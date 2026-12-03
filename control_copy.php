<?php
/**
 * CONTROL COPY - stempel otomatis di drawing (diproses di server).
 *
 * Kotak 30 x 5 mm, tulisan merah, satu baris: "CONTROL COPY  REV n  DATE dd/mm/yyyy".
 * - Posisi: margin atas drawing; kalau margin atas tidak cukup, pindah ke margin bawah.
 * - REV  = drawings.revision_number , DATE = drawings.uploaded_at (baris revisi yang sedang dibuka).
 * - PDF  : stempel ditulis ke dalam isi halaman PDF (incremental update, tanpa library tambahan,
 *          butuh ekstensi zlib yang memang aktif bawaan PHP/XAMPP).
 * - JPG/PNG : stempel digambar di strip putih di atas gambar (butuh ekstensi GD).
 * - DWG tidak bisa diberi stempel di server dan tetap dikirim apa adanya.
 *
 * Fungsi yang dipakai halaman lain:
 *   control_copy_apply(string $absPath, string $ext, array $drawingRow): ?string
 *     -> isi file yang sudah diberi stempel, atau null kalau gagal (file asli dikirim).
 */

if (!defined("CC_BOX_W_MM")) {
    define("CC_BOX_W_MM", 30.0);
    define("CC_BOX_H_MM", 5.0);
    define("CC_GAP_MM", 0.25);          // jarak aman minimal dari garis frame / tepi halaman
    define("CC_MAX_PAGES", 300);
    define("CC_MAX_SCAN_BYTES", 12 * 1024 * 1024);
    define("CC_IMAGE_LONG_MM", 420.0);  // anggap sisi terpanjang gambar = kertas A3
}

function control_copy_label(array $drawing): array
{
    $rev = (int) ($drawing["revision_number"] ?? 0);
    $ts = strtotime((string) ($drawing["uploaded_at"] ?? ""));
    $date = $ts ? date("d/m/Y", $ts) : date("d/m/Y");
    return [$rev, $date];
}

function control_copy_apply(string $absPath, string $ext, array $drawing): ?string
{
    try {
        $data = @file_get_contents($absPath);
        if ($data === false || $data === "") return null;
        list($rev, $date) = control_copy_label($drawing);
        $ext = strtolower($ext);
        if ($ext === "pdf") {
            $st = new CcPdfStamper($data);
            return $st->stamp((string) $rev, $date);
        }
        if ($ext === "jpg" || $ext === "jpeg" || $ext === "png") {
            return cc_stamp_image($data, $ext, (string) $rev, $date);
        }
        if ($ext === "dxf") {
            return cc_stamp_dxf($data, (string) $rev, $date);
        }
        if ($ext === "html" || $ext === "htm") {
            return cc_stamp_html($data, (string) $rev, $date);
        }
    } catch (Throwable $e) {
        error_log("[CONTROL COPY] " . $e->getMessage() . " (" . $absPath . ")");
    }
    return null;
}

/**
 * Nama file unduhan bertanda control copy, dipakai untuk SEMUA jenis file (termasuk DWG yang isinya
 * tidak bisa dicap): "CONTROL COPY REV 1 - GA-001.dwg".
 */
function control_copy_filename(array $drawing, string $name, string $ext): string
{
    list($rev) = control_copy_label($drawing);
    $name = trim(preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/', "_", $name), " ._");
    if ($name === "") $name = "drawing";
    return "CONTROL COPY REV " . $rev . " - " . $name . ($ext !== "" ? "." . strtolower($ext) : "");
}

/**
 * HTML: kotak merah "CONTROL COPY  REV n  DATE dd/mm/yyyy" menempel di pojok kiri atas layar
 * (position:fixed -> tetap terlihat saat digulir dan tercetak di setiap halaman saat print).
 * Hanya CSS + 1 elemen, tanpa script (file HTML drawing dibuka dengan CSP sandbox).
 */
function cc_stamp_html(string $data, string $rev, string $date): ?string
{
    if (stripos($data, "data-control-copy") !== false) return null;   // sudah pernah dicap
    $label = "CONTROL COPY&nbsp;&nbsp;REV " . htmlspecialchars($rev) . "&nbsp;&nbsp;DATE " . htmlspecialchars($date);
    $stamp = '<div data-control-copy="1" style="position:fixed;top:4mm;left:4mm;z-index:2147483647;'
           . 'border:0.4mm solid #e00000;background:#fff;color:#e00000;padding:0.6mm 2mm;'
           . 'font:bold 8.5pt/1.2 Arial,Helvetica,sans-serif;letter-spacing:.2px;white-space:nowrap;'
           . 'pointer-events:none;-webkit-print-color-adjust:exact;print-color-adjust:exact">' . $label . '</div>';
    // sisipkan tepat setelah tag <body ...>; tanpa <body>, taruh di paling depan
    if (preg_match('/<body\b[^>]*>/i', $data, $m, PREG_OFFSET_CAPTURE)) {
        $pos = $m[0][1] + strlen($m[0][0]);
        return substr($data, 0, $pos) . $stamp . substr($data, $pos);
    }
    return $stamp . $data;
}

/**
 * DXF (ASCII): kotak + tulisan merah "CONTROL COPY  REV n  DATE dd/mm/yyyy" di layer tersendiri
 * CONTROL_COPY, diletakkan tepat di atas pojok kiri atas batas gambar. Layer terpisah supaya bisa
 * dimatikan saat nesting (stempel tidak ikut terpotong). Entitas lain tidak diubah sama sekali.
 * DXF biner / struktur tidak dikenali -> null (file asli dikirim).
 */
function cc_stamp_dxf(string $data, string $rev, string $date): ?string
{
    if (strncmp($data, "AutoCAD Binary DXF", 18) === 0) return null;
    $eol   = strpos($data, "\r\n") !== false ? "\r\n" : "\n";
    $lines = preg_split('/\r\n|\n|\r/', $data);
    if (count($lines) < 8) return null;
    $n = count($lines) - (end($lines) === "" ? 1 : 0);
    if ($n % 2 === 1) $n--;
    // pasangan (kode grup, nilai)
    $P = [];
    for ($i = 0; $i < $n; $i += 2) $P[] = [trim($lines[$i]), rtrim($lines[$i + 1], "\r")];
    $cnt = count($P);

    // cari batas bagian: HEADER, TABLES/LAYER, ENTITIES
    $ver = "AC1009"; $seedIdx = -1; $ext = [];
    $entStart = $entEnd = $layTbl = $layEnd = $layer0 = -1;
    for ($i = 0; $i < $cnt; $i++) {
        [$c, $v] = $P[$i];
        if ($c === "9" && $v === '$ACADVER' && isset($P[$i + 1])) $ver = trim($P[$i + 1][1]);
        if ($c === "9" && $v === '$HANDSEED' && isset($P[$i + 1]) && $P[$i + 1][0] === "5") $seedIdx = $i + 1;
        if ($c === "9" && ($v === '$EXTMIN' || $v === '$EXTMAX')) {
            for ($k = $i + 1; $k <= $i + 3 && $k < $cnt; $k++) {
                if ($P[$k][0] === "10") $ext[$v][0] = (float) $P[$k][1];
                if ($P[$k][0] === "20") $ext[$v][1] = (float) $P[$k][1];
            }
        }
        if ($c === "0" && $v === "SECTION" && isset($P[$i + 1]) && $P[$i + 1][1] === "ENTITIES") $entStart = $i + 2;
        if ($c === "0" && $v === "ENDSEC" && $entStart >= 0 && $entEnd < 0 && $i >= $entStart) $entEnd = $i;
        if ($c === "0" && $v === "TABLE" && isset($P[$i + 1]) && $P[$i + 1][0] === "2" && $P[$i + 1][1] === "LAYER") $layTbl = $i;
        if ($layTbl >= 0 && $layEnd < 0 && $i > $layTbl && $c === "0" && $v === "ENDTAB") $layEnd = $i;
        if ($layTbl >= 0 && $layEnd < 0 && $c === "0" && $v === "LAYER" && $i > $layTbl + 1) {
            for ($k = $i + 1; $k < $cnt && $P[$k][0] !== "0"; $k++) {
                if ($P[$k][0] === "2") {
                    if ($P[$k][1] === "0" && $layer0 < 0) $layer0 = $i;
                    if (strcasecmp($P[$k][1], "CONTROL_COPY") === 0) return null;   // sudah pernah dicap
                }
            }
        }
    }
    if ($entStart < 0 || $entEnd < 0) return null;
    $modern = strcmp($ver, "AC1009") > 0;   // R13+ : entitas wajib punya handle & penanda subclass

    // batas gambar: dari header; kalau tidak valid, hitung dari koordinat entitas
    $minX = $ext['$EXTMIN'][0] ?? null; $minY = $ext['$EXTMIN'][1] ?? null;
    $maxX = $ext['$EXTMAX'][0] ?? null; $maxY = $ext['$EXTMAX'][1] ?? null;
    if ($minX === null || $maxX === null || $maxX <= $minX || $maxY <= $minY || abs($maxX) > 1e19 || abs($minX) > 1e19) {
        $minX = $minY = INF; $maxX = $maxY = -INF;
        for ($i = $entStart; $i < $entEnd; $i++) {
            $c = $P[$i][0];
            if ($c === "10" || $c === "11") { $x = (float) $P[$i][1]; $minX = min($minX, $x); $maxX = max($maxX, $x); }
            if ($c === "20" || $c === "21") { $y = (float) $P[$i][1]; $minY = min($minY, $y); $maxY = max($maxY, $y); }
        }
        if (!is_finite($minX) || !is_finite($minY)) { $minX = $minY = 0.0; $maxX = $maxY = 100.0; }
    }
    $size = max($maxX - $minX, $maxY - $minY, 1.0);
    $h = $size * 0.02; $w = $h * 7.5;                 // kotak sebanding ukuran gambar (seperti 30 x 5 mm di A3)
    $x0 = $minX; $y0 = $maxY + $h * 0.4; $x1 = $x0 + $w; $y1 = $y0 + $h;
    $label = "CONTROL COPY  REV " . $rev . "  DATE " . $date;

    // handle baru (R13+): lanjut dari $HANDSEED; pemilik = blok model space (dari entitas yang sudah ada)
    $seed = $seedIdx >= 0 ? hexdec(trim($P[$seedIdx][1])) : 0;
    $owner = null;
    for ($i = $entStart; $i < $entEnd; $i++) { if ($P[$i][0] === "330") { $owner = $P[$i][1]; break; } }
    if ($modern && $seed <= 0) return null;
    $next = function () use (&$seed) { return strtoupper(dechex($seed++)); };

    $ent = [];
    $head = function (string $type, string $sub) use (&$ent, $modern, $owner, $next) {
        $ent[] = ["0", $type];
        if ($modern) {
            $ent[] = ["5", $next()];
            if ($owner !== null) $ent[] = ["330", $owner];
            $ent[] = ["100", "AcDbEntity"];
        }
        $ent[] = ["8", "CONTROL_COPY"];
        $ent[] = ["62", "1"];   // merah
        if ($modern) $ent[] = ["100", $sub];
    };
    $f = function ($x) { return cc_fmt((float) $x); };
    foreach ([[$x0, $y0, $x1, $y0], [$x1, $y0, $x1, $y1], [$x1, $y1, $x0, $y1], [$x0, $y1, $x0, $y0]] as $L) {
        $head("LINE", "AcDbLine");
        array_push($ent, ["10", $f($L[0])], ["20", $f($L[1])], ["30", "0"], ["11", $f($L[2])], ["21", $f($L[3])], ["31", "0"]);
    }
    $head("TEXT", "AcDbText");
    array_push($ent, ["10", $f($x0 + $h * 0.25)], ["20", $f($y0 + $h * 0.25)], ["30", "0"], ["40", $f($h * 0.5)], ["1", $label]);
    if ($modern) $ent[] = ["100", "AcDbText"];

    // layer CONTROL_COPY di tabel layer (salin bentuk layer "0" supaya formatnya cocok dengan versi file ini)
    $lay = [];
    if ($layTbl >= 0 && $layEnd > $layTbl) {
        if ($layer0 >= 0) {
            $skip102 = false;
            for ($k = $layer0; $k < $cnt && ($k === $layer0 || $P[$k][0] !== "0"); $k++) {
                [$c, $v] = $P[$k];
                if ($c === "102") { $skip102 = (strpos($v, "{") === 0); continue; }   // grup {ACAD_...} milik layer 0 tidak disalin
                if ($skip102) continue;
                if ($c === "1001") break;                                           // xdata tidak disalin
                if ($c === "5") $v = $next();
                elseif ($c === "2") $v = "CONTROL_COPY";
                elseif ($c === "62") $v = "1";
                elseif ($c === "70") $v = "0";
                elseif ($c === "6") $v = "CONTINUOUS";
                $lay[] = [$c, $v];
            }
        } elseif (!$modern) {
            $lay = [["0", "LAYER"], ["2", "CONTROL_COPY"], ["70", "0"], ["62", "1"], ["6", "CONTINUOUS"]];
        }
    }
    if ($seedIdx >= 0) $P[$seedIdx][1] = strtoupper(dechex($seed));

    // susun ulang: entitas baru sebelum ENDSEC bagian ENTITIES, layer baru sebelum ENDTAB tabel LAYER
    $out = [];
    for ($i = 0; $i < $cnt; $i++) {
        if ($i === $layEnd && $lay) {
            foreach ($lay as $p) $out[] = $p;
        }
        if ($i === $entEnd) { foreach ($ent as $p) $out[] = $p; }
        // jumlah layer di kepala tabel (kode 70 tepat setelah nama tabel) ikut naik
        if ($lay && $layTbl >= 0 && $i > $layTbl && $i < $layTbl + 6 && $P[$i][0] === "70" && ctype_digit(trim($P[$i][1]))) {
            $out[] = ["70", (string) ((int) trim($P[$i][1]) + 1)];
            continue;
        }
        $out[] = $P[$i];
    }
    $buf = "";
    foreach ($out as $p) $buf .= $p[0] . $eol . $p[1] . $eol;
    return $buf;
}

function cc_fmt(float $x): string
{
    $s = rtrim(rtrim(number_format($x, 3, ".", ""), "0"), ".");
    return ($s === "" || $s === "-0") ? "0" : $s;
}

function cc_text_width(string $s): float
{
    static $w = [" " => 278, "/" => 278, "|" => 280, "." => 278, "-" => 333, ":" => 333,
        "C" => 722, "O" => 778, "N" => 722, "T" => 611, "R" => 722, "L" => 611, "P" => 667,
        "Y" => 667, "E" => 667, "V" => 667, "D" => 722, "A" => 722];
    $sum = 0;
    for ($i = 0, $n = strlen($s); $i < $n; $i++) {
        $ch = $s[$i];
        if ($ch >= "0" && $ch <= "9") $sum += 556;
        else $sum += isset($w[$ch]) ? $w[$ch] : 700;
    }
    return $sum / 1000.0;
}

/* ===================== JPG / PNG ===================== */

function cc_stamp_image(string $data, string $ext, string $rev, string $date): string
{
    if (!function_exists("imagecreatefromstring")) throw new RuntimeException("Ekstensi GD belum aktif.");
    $src = @imagecreatefromstring($data);
    if (!$src) throw new RuntimeException("Gambar tidak bisa dibaca.");
    $w = imagesx($src);
    $h = imagesy($src);
    $pxmm = max($w, $h) / CC_IMAGE_LONG_MM;
    $boxW = (int) round(CC_BOX_W_MM * $pxmm);
    $boxH = (int) round(CC_BOX_H_MM * $pxmm);
    $gap = max(1, (int) round(CC_GAP_MM * $pxmm * 2));
    $strip = $boxH + 2 * $gap;

    $dst = imagecreatetruecolor($w, $h + $strip);
    $white = imagecolorallocate($dst, 255, 255, 255);
    $red = imagecolorallocate($dst, 255, 0, 0);
    imagefilledrectangle($dst, 0, 0, $w, $h + $strip, $white);
    imagecopy($dst, $src, 0, $strip, 0, 0, $w, $h);

    $bx = max($gap, $w - $boxW - $gap);
    $by = $gap;
    imagerectangle($dst, $bx, $by, $bx + $boxW - 1, $by + $boxH - 1, $red);

    // teks digambar kecil dengan font bawaan GD, lalu diskalakan agar pas di dalam kotak
    $text = "CONTROL COPY  REV " . $rev . "  DATE " . $date;
    $tw = strlen($text) * imagefontwidth(3);
    $th = imagefontheight(3);
    $tmp = imagecreatetruecolor($tw, $th);
    $tw_white = imagecolorallocate($tmp, 255, 255, 255);
    imagefilledrectangle($tmp, 0, 0, $tw, $th, $tw_white);
    imagestring($tmp, 3, 0, 0, $text, imagecolorallocate($tmp, 255, 0, 0));
    $maxW = $boxW - 2 * $gap;
    $maxH = $boxH - 2 * $gap;
    $scale = min($maxW / $tw, $maxH / $th);
    $dw = max(1, (int) floor($tw * $scale));
    $dh = max(1, (int) floor($th * $scale));
    imagecopyresampled($dst, $tmp, $bx + (int) (($boxW - $dw) / 2), $by + (int) (($boxH - $dh) / 2), 0, 0, $dw, $dh, $tw, $th);

    ob_start();
    if ($ext === "png") imagepng($dst);
    else imagejpeg($dst, null, 92);
    $out = (string) ob_get_clean();
    imagedestroy($src);
    imagedestroy($dst);
    imagedestroy($tmp);
    if ($out === "") throw new RuntimeException("Gagal menulis gambar.");
    return $out;
}

/* ===================== PDF ===================== */

class CcPdfStamper
{
    private $d;
    private $xref = [];
    private $trailer = null;
    private $cache = [];
    private $objstm = [];
    private $usesXrefStream = false;
    private $startxref = 0;

    public function __construct(string $data)
    {
        $this->d = $data;
        $this->readXref();
    }

    /* ---------- parser ---------- */

    private function skipWs(string $s, int $i): int
    {
        $n = strlen($s);
        while ($i < $n) {
            $c = $s[$i];
            if ($c === " " || $c === "\t" || $c === "\r" || $c === "\n" || $c === "\x0c" || $c === "\x00") {
                $i++;
            } elseif ($c === "%") {
                while ($i < $n && $s[$i] !== "\r" && $s[$i] !== "\n") $i++;
            } else {
                break;
            }
        }
        return $i;
    }

    private function parseName(string $s, int $i): array
    {
        $j = $i + 1;
        $j += strcspn($s, " \t\r\n\x0c\x00()<>[]{}/%", $j);
        return [substr($s, $i + 1, $j - $i - 1), $j];
    }

    /** @return array [node, nextIndex]  node = ['t'=>type,'v'=>value,'o'=>keyOrder,'raw'=>text] */
    private function po(string $s, int $i): array
    {
        $i = $this->skipWs($s, $i);
        if ($i >= strlen($s)) throw new RuntimeException("Akhir data tak terduga");
        $c = $s[$i];
        $st = $i;
        if ($c === "<" && substr($s, $i + 1, 1) === "<") {
            $i += 2;
            $dict = [];
            $order = [];
            while (true) {
                $i = $this->skipWs($s, $i);
                if (substr($s, $i, 2) === ">>") { $i += 2; break; }
                if (substr($s, $i, 1) !== "/") throw new RuntimeException("Kunci dictionary tidak valid");
                list($k, $i) = $this->parseName($s, $i);
                list($v, $i) = $this->po($s, $i);
                $dict[$k] = $v;
                $order[] = $k;
            }
            return [["t" => "dict", "v" => $dict, "o" => $order, "raw" => substr($s, $st, $i - $st)], $i];
        }
        if ($c === "[") {
            $i++;
            $arr = [];
            while (true) {
                $i = $this->skipWs($s, $i);
                if (substr($s, $i, 1) === "]") { $i++; break; }
                list($v, $i) = $this->po($s, $i);
                $arr[] = $v;
            }
            return [["t" => "arr", "v" => $arr, "raw" => substr($s, $st, $i - $st)], $i];
        }
        if ($c === "/") {
            list($k, $i) = $this->parseName($s, $i);
            return [["t" => "name", "v" => $k, "raw" => substr($s, $st, $i - $st)], $i];
        }
        if ($c === "(") {
            $depth = 0;
            $n = strlen($s);
            while ($i < $n) {
                $ch = $s[$i];
                if ($ch === "\\") { $i += 2; continue; }
                if ($ch === "(") $depth++;
                elseif ($ch === ")") { $depth--; if ($depth === 0) { $i++; break; } }
                $i++;
            }
            return [["t" => "str", "v" => null, "raw" => substr($s, $st, $i - $st)], $i];
        }
        if ($c === "<") {
            $j = strpos($s, ">", $i);
            if ($j === false) throw new RuntimeException("String hex tidak ditutup");
            return [["t" => "str", "v" => null, "raw" => substr($s, $st, $j + 1 - $st)], $j + 1];
        }
        if (preg_match('/\G[+-]?(?:\d+\.?\d*|\.\d+)/', $s, $m, 0, $i)) {
            $txt = $m[0];
            $i += strlen($txt);
            if (preg_match('/^\d+$/', $txt) && preg_match('/\G[ \t\r\n]+(\d+)[ \t\r\n]+R(?![A-Za-z0-9])/', $s, $m2, 0, $i)) {
                $end = $i + strlen($m2[0]);
                return [["t" => "ref", "v" => [(int) $txt, (int) $m2[1]], "raw" => substr($s, $st, $end - $st)], $end];
            }
            $val = (strpos($txt, ".") !== false) ? (float) $txt : (int) $txt;
            return [["t" => "num", "v" => $val, "raw" => $txt], $i];
        }
        if (preg_match('/\G[A-Za-z]+/', $s, $m, 0, $i)) {
            return [["t" => "kw", "v" => $m[0], "raw" => $m[0]], $i + strlen($m[0])];
        }
        throw new RuntimeException("Tidak bisa membaca objek PDF pada posisi " . $i);
    }

    private function numOf($node, $default = 0)
    {
        return ($node && $node["t"] === "num") ? $node["v"] : $default;
    }

    /* ---------- filter ---------- */

    private function inflate(string $data): string
    {
        $r = @gzuncompress($data);
        if ($r === false) $r = @gzinflate(substr($data, 2));
        if ($r === false) throw new RuntimeException("Stream Flate tidak bisa dibuka");
        return $r;
    }

    private function pngPredict(string $data, int $columns, int $colors, int $bpc): string
    {
        $bpp = max(1, intdiv($colors * $bpc + 7, 8));
        $rowlen = intdiv($columns * $colors * $bpc + 7, 8);
        $len = strlen($data);
        $out = "";
        $prev = array_fill(0, $rowlen, 0);
        $pos = 0;
        while ($pos < $len) {
            $ft = ord($data[$pos]);
            $chunk = substr($data, $pos + 1, $rowlen);
            $pos += 1 + $rowlen;
            $row = array_values(unpack("C*", str_pad($chunk, $rowlen, "\x00")));
            for ($x = 0; $x < $rowlen; $x++) {
                $a = $x >= $bpp ? $row[$x - $bpp] : 0;
                $b = $prev[$x];
                $c = $x >= $bpp ? $prev[$x - $bpp] : 0;
                if ($ft === 1) {
                    $row[$x] = ($row[$x] + $a) & 255;
                } elseif ($ft === 2) {
                    $row[$x] = ($row[$x] + $b) & 255;
                } elseif ($ft === 3) {
                    $row[$x] = ($row[$x] + (($a + $b) >> 1)) & 255;
                } elseif ($ft === 4) {
                    $p = $a + $b - $c;
                    $pa = abs($p - $a);
                    $pb = abs($p - $b);
                    $pc = abs($p - $c);
                    $pr = ($pa <= $pb && $pa <= $pc) ? $a : (($pb <= $pc) ? $b : $c);
                    $row[$x] = ($row[$x] + $pr) & 255;
                }
            }
            $out .= pack("C*", ...$row);
            $prev = $row;
        }
        return $out;
    }

    private function decodeStream(array $node, string $raw): string
    {
        $dv = $node["v"];
        $filters = [];
        if (isset($dv["Filter"])) {
            $f = $dv["Filter"];
            if ($f["t"] === "name") $filters = [$f["v"]];
            elseif ($f["t"] === "arr") foreach ($f["v"] as $x) $filters[] = $x["v"];
        }
        $parms = isset($dv["DecodeParms"]) ? $dv["DecodeParms"] : (isset($dv["DP"]) ? $dv["DP"] : null);
        $plist = [];
        if ($parms) {
            if ($parms["t"] === "dict") $plist = [$parms];
            elseif ($parms["t"] === "arr") $plist = $parms["v"];
        }
        $data = $raw;
        foreach ($filters as $idx => $name) {
            if ($name !== "FlateDecode" && $name !== "Fl") throw new RuntimeException("Filter tidak didukung: " . $name);
            $data = $this->inflate($data);
            $p = isset($plist[$idx]) ? $plist[$idx] : null;
            if ($p && $p["t"] === "dict") {
                $pr = (int) $this->numOf(isset($p["v"]["Predictor"]) ? $p["v"]["Predictor"] : null, 1);
                if ($pr >= 10) {
                    $data = $this->pngPredict(
                        $data,
                        (int) $this->numOf(isset($p["v"]["Columns"]) ? $p["v"]["Columns"] : null, 1),
                        (int) $this->numOf(isset($p["v"]["Colors"]) ? $p["v"]["Colors"] : null, 1),
                        (int) $this->numOf(isset($p["v"]["BitsPerComponent"]) ? $p["v"]["BitsPerComponent"] : null, 8)
                    );
                } elseif ($pr > 1) {
                    throw new RuntimeException("Predictor tidak didukung");
                }
            }
        }
        return $data;
    }

    /* ---------- xref ---------- */

    private function readXref(): void
    {
        $d = $this->d;
        if (strpos($d, "%PDF-") === false) throw new RuntimeException("Bukan file PDF");
        $k = strrpos($d, "startxref");
        if ($k === false || !preg_match('/\Gstartxref\s+(\d+)/', $d, $m, 0, $k)) throw new RuntimeException("startxref tidak ditemukan");
        $this->startxref = (int) $m[1];
        $seen = [];
        $queue = [$this->startxref];
        $first = true;
        while (count($queue) > 0) {
            $off = array_shift($queue);
            if (isset($seen[$off]) || $off <= 0 || $off >= strlen($d)) continue;
            $seen[$off] = true;
            $i = $this->skipWs($d, $off);
            if (substr($d, $i, 4) === "xref") {
                list($tr, $xs) = $this->readTable($i + 4);
                if ($first) { $this->trailer = $tr; $this->usesXrefStream = false; }
                if ($xs !== null) $queue[] = $xs;
            } else {
                $tr = $this->readXrefStream($i);
                if ($first) { $this->trailer = $tr; $this->usesXrefStream = true; }
            }
            if (isset($tr["v"]["Prev"])) $queue[] = (int) $this->numOf($tr["v"]["Prev"]);
            $first = false;
        }
        if ($this->trailer === null) throw new RuntimeException("Trailer tidak ditemukan");
        if (isset($this->trailer["v"]["Encrypt"])) throw new RuntimeException("PDF terenkripsi");
        if (!isset($this->trailer["v"]["Root"]) || $this->trailer["v"]["Root"]["t"] !== "ref") throw new RuntimeException("Root tidak ada");
    }

    private function readTable(int $i): array
    {
        $d = $this->d;
        while (true) {
            $i = $this->skipWs($d, $i);
            if (substr($d, $i, 7) === "trailer") { $i += 7; break; }
            if (!preg_match('/\G(\d+)[ \t\r\n]+(\d+)/', $d, $m, 0, $i)) throw new RuntimeException("Subseksi xref rusak");
            $start = (int) $m[1];
            $cnt = (int) $m[2];
            $i += strlen($m[0]);
            for ($n = 0; $n < $cnt; $n++) {
                $i = $this->skipWs($d, $i);
                if (!preg_match('/\G(\d{10}) +(\d{5}) +([nf])/', $d, $e, 0, $i)) throw new RuntimeException("Entri xref rusak");
                $i += strlen($e[0]);
                if ($e[3] === "n" && !isset($this->xref[$start + $n])) {
                    $this->xref[$start + $n] = ["o", (int) $e[1], (int) $e[2]];
                }
            }
        }
        list($tr, $i) = $this->po($d, $i);
        $xs = isset($tr["v"]["XRefStm"]) ? (int) $this->numOf($tr["v"]["XRefStm"]) : null;
        return [$tr, $xs];
    }

    private function readObjectAt(int $off): array
    {
        if (!preg_match('/\G\s*(\d+)\s+(\d+)\s+obj/', $this->d, $m, 0, $off)) throw new RuntimeException("Header objek tidak ditemukan di " . $off);
        $i = $off + strlen($m[0]);
        list($node, $i) = $this->po($this->d, $i);
        return [(int) $m[1], (int) $m[2], $node, $i];
    }

    private function streamData(array $node, int $i): ?string
    {
        $d = $this->d;
        $j = $this->skipWs($d, $i);
        if (substr($d, $j, 6) !== "stream") return null;
        $j += 6;
        if (substr($d, $j, 2) === "\r\n") $j += 2;
        elseif (substr($d, $j, 1) === "\n" || substr($d, $j, 1) === "\r") $j += 1;
        $length = null;
        if (isset($node["v"]["Length"])) {
            $ln = $node["v"]["Length"];
            if ($ln["t"] === "num") {
                $length = (int) $ln["v"];
            } elseif ($ln["t"] === "ref") {
                $r = $this->getObj($ln["v"][0]);
                if ($r && $r["node"]["t"] === "num") $length = (int) $r["node"]["v"];
            }
        }
        if ($length !== null && $length >= 0 && strncmp(ltrim(substr($d, $j + $length, 30), "\r\n \t"), "endstream", 9) === 0) {
            return substr($d, $j, $length);
        }
        $e = strpos($d, "endstream", $j);
        if ($e === false) throw new RuntimeException("endstream tidak ditemukan");
        $raw = substr($d, $j, $e - $j);
        if (substr($raw, -2) === "\r\n") $raw = substr($raw, 0, -2);
        elseif (substr($raw, -1) === "\n" || substr($raw, -1) === "\r") $raw = substr($raw, 0, -1);
        return $raw;
    }

    private function readXrefStream(int $i): array
    {
        list($num, $gen, $node, $j) = $this->readObjectAt($i);
        $raw = $this->streamData($node, $j);
        if ($raw === null) throw new RuntimeException("Xref stream tidak valid");
        $data = $this->decodeStream($node, $raw);
        $dv = $node["v"];
        $W = [];
        foreach ($dv["W"]["v"] as $x) $W[] = (int) $x["v"];
        $size = (int) $this->numOf($dv["Size"]);
        $index = [0, $size];
        if (isset($dv["Index"])) {
            $index = [];
            foreach ($dv["Index"]["v"] as $x) $index[] = (int) $x["v"];
        }
        $rl = $W[0] + $W[1] + $W[2];
        $pos = 0;
        for ($k = 0; $k + 1 < count($index); $k += 2) {
            for ($n = 0; $n < $index[$k + 1]; $n++) {
                $e = substr($data, $pos, $rl);
                $pos += $rl;
                if (strlen($e) < $rl) break;
                $a = $W[0] ? $this->be(substr($e, 0, $W[0])) : 1;
                $b = $this->be(substr($e, $W[0], $W[1]));
                $c = $W[2] ? $this->be(substr($e, $W[0] + $W[1], $W[2])) : 0;
                $on = $index[$k] + $n;
                if (isset($this->xref[$on])) continue;
                if ($a === 1) $this->xref[$on] = ["o", $b, $c];
                elseif ($a === 2) $this->xref[$on] = ["s", $b, $c];
            }
        }
        return $node;
    }

    private function be(string $s): int
    {
        $v = 0;
        for ($i = 0, $n = strlen($s); $i < $n; $i++) $v = ($v << 8) | ord($s[$i]);
        return $v;
    }

    /** @return array|null ['node'=>node,'end'=>int|null,'gen'=>int,'instream'=>bool] */
    private function getObj(int $num): ?array
    {
        if (isset($this->cache[$num])) return $this->cache[$num];
        if (!isset($this->xref[$num])) return null;
        $e = $this->xref[$num];
        if ($e[0] === "o") {
            list($n, $g, $node, $i) = $this->readObjectAt($e[1]);
            if ($n !== $num) throw new RuntimeException("Xref tidak cocok untuk objek " . $num);
            $r = ["node" => $node, "end" => $i, "gen" => $e[2], "instream" => false];
        } else {
            $stm = $e[1];
            if (!isset($this->objstm[$stm])) {
                $o = $this->getObj($stm);
                if (!$o || $o["end"] === null) throw new RuntimeException("Object stream tidak ditemukan");
                $raw = $this->streamData($o["node"], $o["end"]);
                $data = $this->decodeStream($o["node"], (string) $raw);
                $N = (int) $this->numOf($o["node"]["v"]["N"]);
                $first = (int) $this->numOf($o["node"]["v"]["First"]);
                $hdr = array_map("intval", preg_split('/\s+/', trim(substr($data, 0, $first))));
                $this->objstm[$stm] = [$data, $first, $hdr, $N];
            }
            list($data, $first, $hdr, $N) = $this->objstm[$stm];
            $idx = $e[2];
            for ($k = 0; $k < $N; $k++) {
                if ($hdr[2 * $k] === $num) { $idx = $k; break; }
            }
            list($node, $x) = $this->po($data, $first + $hdr[2 * $idx + 1]);
            $r = ["node" => $node, "end" => null, "gen" => 0, "instream" => true];
        }
        $this->cache[$num] = $r;
        return $r;
    }

    private function resolve($node)
    {
        $depth = 0;
        while ($node && $node["t"] === "ref" && $depth < 20) {
            $r = $this->getObj($node["v"][0]);
            $node = $r ? $r["node"] : null;
            $depth++;
        }
        return $node;
    }

    private function contentsOf(array $page): string
    {
        if (!isset($page["v"]["Contents"])) return "";
        $cn = $page["v"]["Contents"];
        $items = [];
        if ($cn["t"] === "ref") {
            $r = $this->getObj($cn["v"][0]);
            if (!$r) return "";
            $items = ($r["node"]["t"] === "arr") ? $r["node"]["v"] : [$cn];
        } elseif ($cn["t"] === "arr") {
            $items = $cn["v"];
        }
        $out = "";
        foreach ($items as $it) {
            if ($it["t"] !== "ref") continue;
            $r = $this->getObj($it["v"][0]);
            if (!$r || $r["instream"]) continue;
            $raw = $this->streamData($r["node"], $r["end"]);
            if ($raw === null) continue;
            $out .= $this->decodeStream($r["node"], $raw) . "\n";
        }
        return $out;
    }

    private function pageList(): array
    {
        $root = $this->resolve($this->trailer["v"]["Root"]);
        if (!$root || !isset($root["v"]["Pages"])) throw new RuntimeException("Pages tidak ada");
        $out = [];
        $this->walk($root["v"]["Pages"], [], 0, $out);
        return $out;
    }

    private function walk(array $ref, array $inh, int $depth, array &$out): void
    {
        if ($depth > 40 || $ref["t"] !== "ref") return;
        $r = $this->getObj($ref["v"][0]);
        if (!$r || $r["node"]["t"] !== "dict") return;
        $n = $r["node"];
        foreach (["Resources", "MediaBox", "CropBox", "Rotate"] as $k) {
            if (isset($n["v"][$k])) $inh[$k] = $n["v"][$k];
        }
        if (isset($n["v"]["Kids"])) {
            $kids = $this->resolve($n["v"]["Kids"]);
            if ($kids && $kids["t"] === "arr") {
                foreach ($kids["v"] as $kid) $this->walk($kid, $inh, $depth + 1, $out);
            }
        } else {
            $out[] = [$ref["v"][0], $r["gen"], $n, $inh];
        }
    }

    /* ---------- cari batas isi gambar (path vektor) ---------- */

    private function scanBBox(string $content, float $pageArea): ?array
    {
        $ctm = [1, 0, 0, 1, 0, 0];
        $stack = [];
        $ops = [];
        $path = [];
        $bb = [1e18, 1e18, -1e18, -1e18];
        $i = 0;
        $n = strlen($content);
        $tx = function ($x, $y) use (&$ctm) {
            return [$ctm[0] * $x + $ctm[2] * $y + $ctm[4], $ctm[1] * $x + $ctm[3] * $y + $ctm[5]];
        };
        $commit = function ($fillOnly) use (&$path, &$bb, $pageArea) {
            if (!$path) return;
            $xs = array_column($path, 0);
            $ys = array_column($path, 1);
            $x0 = min($xs); $y0 = min($ys); $x1 = max($xs); $y1 = max($ys);
            if ($fillOnly && ($x1 - $x0) * ($y1 - $y0) >= 0.9 * $pageArea) return; // latar putih
            $bb[0] = min($bb[0], $x0); $bb[1] = min($bb[1], $y0);
            $bb[2] = max($bb[2], $x1); $bb[3] = max($bb[3], $y1);
        };
        while ($i < $n) {
            $i = $this->skipWs($content, $i);
            if ($i >= $n) break;
            $c = $content[$i];
            if (strpos("+-.0123456789", $c) !== false) {
                if (preg_match('/\G[+-]?(?:\d+\.?\d*|\.\d+)/', $content, $m, 0, $i)) {
                    $ops[] = (float) $m[0];
                    $i += strlen($m[0]);
                } else {
                    $i++;
                }
                continue;
            }
            if ($c === "(") {
                $depth = 0;
                while ($i < $n) {
                    $ch = $content[$i];
                    if ($ch === "\\") { $i += 2; continue; }
                    if ($ch === "(") $depth++;
                    elseif ($ch === ")") { $depth--; if ($depth === 0) { $i++; break; } }
                    $i++;
                }
                $ops = [];
                continue;
            }
            if ($c === "<") {
                if (substr($content, $i + 1, 1) === "<") {
                    $i += 2;
                    $depth = 1;
                    while ($i < $n && $depth > 0) {
                        $two = substr($content, $i, 2);
                        if ($two === "<<") { $depth++; $i += 2; }
                        elseif ($two === ">>") { $depth--; $i += 2; }
                        else $i++;
                    }
                } else {
                    $j = strpos($content, ">", $i);
                    $i = ($j === false) ? $n : $j + 1;
                }
                $ops = [];
                continue;
            }
            if ($c === "[" || $c === "]") { $i++; continue; }
            if ($c === "/") {
                $i += 1 + strcspn($content, " \t\r\n\x0c\x00()<>[]{}/%", $i + 1);
                continue;
            }
            $len = strcspn($content, " \t\r\n\x0c\x00()<>[]{}/%", $i);
            if ($len === 0) { $i++; continue; }
            $op = substr($content, $i, $len);
            $i += $len;
            if ($op === "BI") {
                $k = strpos($content, "ID", $i);
                if ($k === false) break;
                if (preg_match('/[ \t\r\n]EI(?=[ \t\r\n]|$)/', $content, $m, PREG_OFFSET_CAPTURE, $k + 2)) {
                    $i = $m[0][1] + strlen($m[0][0]);
                } else {
                    $i = $n;
                }
                $ops = [];
                continue;
            }
            $cnt = count($ops);
            if ($op === "q") {
                $stack[] = $ctm;
            } elseif ($op === "Q") {
                if ($stack) $ctm = array_pop($stack);
            } elseif ($op === "cm" && $cnt >= 6) {
                $a = array_slice($ops, -6);
                $ctm = [
                    $a[0] * $ctm[0] + $a[1] * $ctm[2], $a[0] * $ctm[1] + $a[1] * $ctm[3],
                    $a[2] * $ctm[0] + $a[3] * $ctm[2], $a[2] * $ctm[1] + $a[3] * $ctm[3],
                    $a[4] * $ctm[0] + $a[5] * $ctm[2] + $ctm[4], $a[4] * $ctm[1] + $a[5] * $ctm[3] + $ctm[5],
                ];
            } elseif (($op === "m" || $op === "l") && $cnt >= 2) {
                $path[] = $tx($ops[$cnt - 2], $ops[$cnt - 1]);
            } elseif ($op === "c" && $cnt >= 6) {
                foreach ([0, 2, 4] as $k) $path[] = $tx($ops[$cnt - 6 + $k], $ops[$cnt - 5 + $k]);
            } elseif (($op === "v" || $op === "y") && $cnt >= 4) {
                foreach ([0, 2] as $k) $path[] = $tx($ops[$cnt - 4 + $k], $ops[$cnt - 3 + $k]);
            } elseif ($op === "re" && $cnt >= 4) {
                list($x, $y, $w, $h) = array_slice($ops, -4);
                $path[] = $tx($x, $y);
                $path[] = $tx($x + $w, $y);
                $path[] = $tx($x + $w, $y + $h);
                $path[] = $tx($x, $y + $h);
            } elseif ($op === "S" || $op === "s" || $op === "B" || $op === "B*" || $op === "b" || $op === "b*") {
                $commit(false);
                $path = [];
            } elseif ($op === "f" || $op === "F" || $op === "f*") {
                $commit(true);
                $path = [];
            } elseif ($op === "n") {
                $path = [];
            } elseif ($op === "Do") {
                $p = [$tx(0, 0), $tx(1, 0), $tx(1, 1), $tx(0, 1)];
                $xs = array_column($p, 0);
                $ys = array_column($p, 1);
                $bb[0] = min($bb[0], min($xs)); $bb[1] = min($bb[1], min($ys));
                $bb[2] = max($bb[2], max($xs)); $bb[3] = max($bb[3], max($ys));
            }
            $ops = [];
        }
        return ($bb[0] > $bb[2]) ? null : $bb;
    }

    /* ---------- geometri halaman (termasuk /Rotate) ---------- */

    private function displayMap(int $rot, float $x0, float $y0, float $W, float $H): array
    {
        if ($rot === 90) return [0, 1, -1, 0, $x0 + $W, $y0];
        if ($rot === 180) return [-1, 0, 0, -1, $x0 + $W, $y0 + $H];
        if ($rot === 270) return [0, -1, 1, 0, $x0, $y0 + $H];
        return [1, 0, 0, 1, $x0, $y0];
    }

    private function userToDisplay(int $rot, float $x0, float $y0, float $W, float $H, float $x, float $y): array
    {
        if ($rot === 90) return [$y - $y0, $W - ($x - $x0)];
        if ($rot === 180) return [$W - ($x - $x0), $H - ($y - $y0)];
        if ($rot === 270) return [$H - ($y - $y0), $x - $x0];
        return [$x - $x0, $y - $y0];
    }

    /** @return array [x, y, where]  (koordinat tampilan, titik kiri-bawah kotak) */
    private function choosePosition(float $dispW, float $dispH, ?array $bb, float $boxW, float $boxH, float $gap, float $mm): array
    {
        $need = $boxH + 2 * $gap;
        if ($bb === null) {
            $topSpace = $dispH; $botSpace = $dispH; $right = $dispW;
        } else {
            $topSpace = $dispH - $bb[3]; $botSpace = $bb[1]; $right = $bb[2];
        }
        $x = $right - $boxW;
        $x = max($gap, min($x, $dispW - $boxW - $gap));
        if ($bb === null) return [$x, $dispH - $boxH - 2.5 * $mm, "top"];
        if ($topSpace >= $need) return [$x, $bb[3] + ($topSpace - $boxH) / 2.0, "top"];
        if ($botSpace >= $need) return [$x, ($botSpace - $boxH) / 2.0, "bottom"];
        if ($topSpace >= $botSpace) return [$x, max(0.2 * $mm, $dispH - $boxH - 0.2 * $mm), "top-tight"];
        return [$x, 0.2 * $mm, "bottom-tight"];
    }

    /* ---------- stempel ---------- */

    public function stamp(string $rev, string $date): string
    {
        $pages = $this->pageList();
        if (!$pages) throw new RuntimeException("PDF tidak punya halaman");
        if (count($pages) > CC_MAX_PAGES) throw new RuntimeException("Halaman terlalu banyak");

        $mm = 72.0 / 25.4;
        $boxW = CC_BOX_W_MM * $mm;
        $boxH = CC_BOX_H_MM * $mm;
        $gap = CC_GAP_MM * $mm;
        $text = "CONTROL COPY  REV " . $rev . "  DATE " . $date;

        $nextNum = (int) $this->numOf($this->trailer["v"]["Size"]);
        $objs = [];     // [num, gen, body]
        $newObj = function ($body) use (&$nextNum, &$objs) {
            $n = $nextNum++;
            $objs[] = [$n, 0, $body];
            return $n;
        };
        $fontNum = $newObj("<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>");

        foreach ($pages as $pg) {
            list($pnum, $pgen, $pnode, $inh) = $pg;
            $mbNode = $this->resolve(isset($pnode["v"]["MediaBox"]) ? $pnode["v"]["MediaBox"] : (isset($inh["MediaBox"]) ? $inh["MediaBox"] : null));
            if (!$mbNode || $mbNode["t"] !== "arr" || count($mbNode["v"]) !== 4) throw new RuntimeException("MediaBox tidak ada");
            $mb = [];
            foreach ($mbNode["v"] as $x) $mb[] = (float) $this->numOf($this->resolve($x));
            $x0 = min($mb[0], $mb[2]);
            $y0 = min($mb[1], $mb[3]);
            $W = abs($mb[2] - $mb[0]);
            $H = abs($mb[3] - $mb[1]);
            $rotNode = $this->resolve(isset($pnode["v"]["Rotate"]) ? $pnode["v"]["Rotate"] : (isset($inh["Rotate"]) ? $inh["Rotate"] : null));
            $rot = (((int) $this->numOf($rotNode, 0)) % 360 + 360) % 360;
            if ($rot % 90 !== 0) $rot = 0;

            $content = $this->contentsOf($pnode);
            $dispW = ($rot === 90 || $rot === 270) ? $H : $W;
            $dispH = ($rot === 90 || $rot === 270) ? $W : $H;

            $bb = null;
            if (strlen($content) <= CC_MAX_SCAN_BYTES) {
                $ub = $this->scanBBox($content, $W * $H);
                if ($ub !== null) {
                    $c1 = $this->userToDisplay($rot, $x0, $y0, $W, $H, $ub[0], $ub[1]);
                    $c2 = $this->userToDisplay($rot, $x0, $y0, $W, $H, $ub[2], $ub[3]);
                    $bb = [min($c1[0], $c2[0]), min($c1[1], $c2[1]), max($c1[0], $c2[0]), max($c1[1], $c2[1])];
                }
            }
            list($px, $py, $where) = $this->choosePosition($dispW, $dispH, $bb, $boxW, $boxH, $gap, $mm);
            $fits = substr($where, -5) !== "tight";

            $fs = min(($boxW - 2 * 0.8 * $mm) / cc_text_width($text), 5.0);
            $tw = cc_text_width($text) * $fs;
            $tx = $px + ($boxW - $tw) / 2.0;
            $ty = $py + ($boxH - $fs * 0.72) / 2.0;
            $a = $this->displayMap($rot, $x0, $y0, $W, $H);
            $am = [];
            foreach ($a as $v) $am[] = cc_fmt((float) $v);

            $stamp = "q\n" . implode(" ", $am) . " cm\n";
            if ($fits) {
                $stamp .= "1 1 1 rg 1 0 0 RG 0.5 w\n" . cc_fmt($px) . " " . cc_fmt($py) . " " . cc_fmt($boxW) . " " . cc_fmt($boxH) . " re B\n";
            } else {
                $stamp .= "1 0 0 RG 0.5 w\n" . cc_fmt($px) . " " . cc_fmt($py) . " " . cc_fmt($boxW) . " " . cc_fmt($boxH) . " re S\n";
            }
            $stamp .= "BT\n/TRDCCF " . cc_fmt($fs) . " Tf\n1 0 0 rg\n" . cc_fmt($tx) . " " . cc_fmt($ty) . " Td\n(" . $text . ") Tj\nET\nQ\n";

            $res = isset($pnode["v"]["Resources"]) ? $pnode["v"]["Resources"] : (isset($inh["Resources"]) ? $inh["Resources"] : null);
            $resRaw = $res ? $res["raw"] : "<< >>";

            $comp = gzcompress($content);
            $formNum = $newObj(
                "<< /Type /XObject /Subtype /Form /FormType 1 /BBox [" . cc_fmt($x0) . " " . cc_fmt($y0) . " " . cc_fmt($x0 + $W) . " " . cc_fmt($y0 + $H) . "] /Resources " . $resRaw
                . " /Filter /FlateDecode /Length " . strlen($comp) . " >>\nstream\n" . $comp . "\nendstream"
            );
            $sc = gzcompress("q /TRDORIG Do Q\n" . $stamp);
            $csNum = $newObj("<< /Filter /FlateDecode /Length " . strlen($sc) . " >>\nstream\n" . $sc . "\nendstream");

            $parts = [];
            foreach ($pnode["o"] as $k) {
                if ($k === "Contents" || $k === "Resources") continue;
                $parts[] = "/" . $k . " " . $pnode["v"][$k]["raw"];
            }
            $parts[] = "/Resources << /XObject << /TRDORIG " . $formNum . " 0 R >> /Font << /TRDCCF " . $fontNum . " 0 R >> >>";
            $parts[] = "/Contents " . $csNum . " 0 R";
            $objs[] = [$pnum, $pgen, "<< " . implode("\n", $parts) . " >>"];
        }

        /* ---- tulis incremental update ---- */
        $out = $this->d;
        if (substr($out, -1) !== "\n") $out .= "\n";
        $offsets = [];
        foreach ($objs as $o) {
            $offsets[$o[0]] = [strlen($out), $o[1]];
            $out .= $o[0] . " " . $o[1] . " obj\n" . $o[2] . "\nendobj\n";
        }
        $extra = "";
        foreach (["Info", "ID"] as $k) {
            if (isset($this->trailer["v"][$k])) $extra .= " /" . $k . " " . $this->trailer["v"][$k]["raw"];
        }
        $rootRaw = $this->trailer["v"]["Root"]["raw"];
        $newSize = $nextNum;
        $xpos = strlen($out);
        ksort($offsets);
        if ($this->usesXrefStream) {
            $xnum = $newSize;
            $newSize++;
            $offsets[$xnum] = [$xpos, 0];
            ksort($offsets);
            $ranges = [];
            foreach ($offsets as $n => $v) {
                $last = count($ranges) - 1;
                if ($last >= 0 && $ranges[$last][0] + $ranges[$last][1] === $n) $ranges[$last][1]++;
                else $ranges[] = [$n, 1];
            }
            $rows = "";
            foreach ($offsets as $n => $v) $rows .= pack("C", 1) . pack("N", $v[0]) . pack("n", $v[1]);
            $idx = [];
            foreach ($ranges as $r) $idx[] = $r[0] . " " . $r[1];
            $out .= $xnum . " 0 obj\n<< /Type /XRef /Size " . $newSize . " /W [1 4 2] /Index [" . implode(" ", $idx) . "] /Root " . $rootRaw
                . " /Prev " . $this->startxref . $extra . " /Length " . strlen($rows) . " >>\nstream\n" . $rows . "\nendstream\nendobj\n";
        } else {
            $out .= "xref\n";
            foreach ($offsets as $n => $v) {
                $out .= $n . " 1\n" . sprintf("%010d %05d n \n", $v[0], $v[1]);
            }
            $out .= "trailer\n<< /Size " . $newSize . " /Root " . $rootRaw . " /Prev " . $this->startxref . $extra . " >>\n";
        }
        $out .= "startxref\n" . $xpos . "\n%%EOF\n";
        return $out;
    }
}