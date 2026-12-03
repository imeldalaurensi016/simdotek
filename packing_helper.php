<?php
/**
 * Report Packing List QC: file Excel packing list dari Drafter (NO, DRAWING, DESCRIPTION, ..., QTY, UNIT, ...).
 *
 * Saat diupload, SIMDOTEK menambah kolom REPORT di sebelah kanan tabel (gambar & sel gabungan lama tidak bergeser):
 *   NEED   = QTY baris itu (rumus ke kolom QTY)
 *   FINISH = diisi QC/PC lewat tabel isian di SIMDOTEK
 *   MINUS  = FINISH - NEED
 * dan di bawah tabel: TOTAL, FINISH % (= total FINISH / total NEED), MINUS %.
 * FINISH % itulah yang masuk ke garis hijau S-Curve (config/scurve_helper.php).
 *
 * Semua perubahan ditulis langsung ke XML xlsx (ZipArchive + DOM), jadi 61+ gambar drawing, warna, garis
 * dan sel gabungan tetap utuh. Nilai hasil rumus ikut ditulis supaya tampilan web/PDF langsung benar,
 * dan Excel menghitung ulang saat file dibuka.
 */
require_once __DIR__ . "/scurve_helper.php";   // SCV_NS, scv_col2n, scv_n2col, scv_num, scv_sheets, scv_shared_strings, scv_force_recalc

const PL_REL_NS = "http://schemas.openxmlformats.org/officeDocument/2006/relationships";

/** Sheet packing list = sheet pertama yang punya baris judul berisi QTY dan DESCRIPTION. */
function pl_find_sheet(ZipArchive $z, array $ss): ?array
{
    foreach (scv_sheets($z) as $name => $path) {
        $p = pl_parse((string) $z->getFromName($path), $ss);
        if ($p) { $p["sheet"] = $path; $p["sheet_name"] = $name; return $p; }
    }
    return null;
}

/** Teks sel (shared string / inline / angka). */
function pl_cell_text(DOMElement $c, array $ss): string
{
    $v = null;
    foreach ($c->childNodes as $ch) if ($ch->localName === "v") $v = $ch->textContent;
    $t = $c->getAttribute("t");
    if ($t === "s" && $v !== null) return trim($ss[(int) $v] ?? "");
    if ($t === "inlineStr") { $s = ""; foreach ($c->getElementsByTagNameNS(SCV_NS, "t") as $tt) $s .= $tt->textContent; return trim($s); }
    return trim((string) $v);
}

function pl_parse(string $xml, array $ss): ?array
{
    $d = new DOMDocument();
    $d->preserveWhiteSpace = true;
    if ($xml === "" || !@$d->loadXML($xml)) return null;
    $cells = []; $rowsEl = []; $text = []; $num = [];
    foreach ($d->getElementsByTagNameNS(SCV_NS, "row") as $row) {
        $r = (int) $row->getAttribute("r");
        $rowsEl[$r] = $row;
        foreach ($row->getElementsByTagNameNS(SCV_NS, "c") as $c) {
            $a = $c->getAttribute("r");
            if (!preg_match('/^[A-Z]+\d+$/', $a)) continue;
            $cells[$a] = $c;
            $s = pl_cell_text($c, $ss);
            $text[$a] = $s;
            $t = $c->getAttribute("t");
            $num[$a] = ($t === "" || $t === "n") && $s !== "" && is_numeric($s) ? (float) $s : null;
        }
    }
    ksort($rowsEl);
    $merges = [];
    foreach ($d->getElementsByTagNameNS(SCV_NS, "mergeCell") as $m) $merges[] = $m->getAttribute("ref");

    // baris judul: ada QTY dan DESCRIPTION
    $hdr = null;
    foreach ($rowsEl as $r => $_) {
        $hasQ = false; $hasD = false;
        foreach ($text as $a => $s) {
            if (!preg_match('/^[A-Z]+' . $r . '$/', $a)) continue;
            if (preg_match('/^QTY\b/i', $s)) $hasQ = true;
            if (preg_match('/DESCRIPTION|DESKRIPSI|URAIAN|NAMA BARANG/i', $s)) $hasD = true;
        }
        if ($hasQ && $hasD) { $hdr = $r; break; }
    }
    if ($hdr === null) return null;
    // judul dua baris (sel gabungan A3:A4 dll.)
    $sub = $hdr;
    foreach ($merges as $ref) {
        if (preg_match('/^[A-Z]+(\d+):[A-Z]+(\d+)$/', $ref, $m) && (int) $m[1] === $hdr && (int) $m[2] > $hdr) { $sub = max($sub, (int) $m[2]); }
    }

    $head = []; $lastCol = 1;
    foreach ($text as $a => $s) {
        preg_match('/^([A-Z]+)(\d+)$/', $a, $m);
        $r = (int) $m[2]; $cn = scv_col2n($m[1]);
        if ($r < $hdr || $r > $sub || $s === "") continue;
        $head[$cn][$r] = $s;
        $lastCol = max($lastCol, $cn);
    }
    foreach ($merges as $ref) {   // judul gabungan yang melebar ke kanan (mis. CEK G3:I3)
        if (preg_match('/^([A-Z]+)(\d+):([A-Z]+)(\d+)$/', $ref, $m) && (int) $m[2] >= $hdr && (int) $m[2] <= $sub) $lastCol = max($lastCol, scv_col2n($m[3]));
    }
    $label = function (int $cn) use ($head) { ksort($head[$cn]); return strtoupper(trim(implode(" ", $head[$cn] ?? []))); };

    $col = ["qty" => null, "desc" => null, "no" => null, "dim" => null, "unit" => null, "need" => null, "fin" => null, "min" => null];
    foreach (array_keys($head) as $cn) {
        $l = $label($cn);
        $subTxt = strtoupper($head[$cn][$sub] ?? "");
        if (preg_match('/^QTY\b/', $l) && ($col["qty"] === null || $cn > $col["qty"])) $col["qty"] = $cn;   // QTY paling kanan = jumlah total
        if ($col["desc"] === null && preg_match('/DESCRIPTION|DESKRIPSI|URAIAN|NAMA BARANG/', $l)) $col["desc"] = $cn;
        if ($col["no"] === null && preg_match('/^(NO|KODE)\b/', $l)) $col["no"] = $cn;
        if ($col["dim"] === null && preg_match('/DIMENSI|UKURAN/', $l)) $col["dim"] = $cn;
        if ($col["unit"] === null && preg_match('/^(UNIT|SATUAN)$/', $l)) $col["unit"] = $cn;
        if ($subTxt === "NEED") $col["need"] = $cn;
        if ($subTxt === "FINISH" && $sub > $hdr) $col["fin"] = $cn;
        if ($subTxt === "MINUS") $col["min"] = $cn;
    }
    if ($col["qty"] === null) return null;
    $q = scv_n2col($col["qty"]);

    // baris komponen = QTY berupa angka > 0; judul kelompok = teks tanpa QTY (BASE FRAME, LADDER, ...)
    $data = []; $sections = []; $maxRow = $sub;
    foreach ($rowsEl as $r => $_) {
        if ($r <= $sub) continue;
        $maxRow = max($maxRow, $r);
        $qv = $num[$q . $r] ?? null;
        if ($qv !== null && $qv > 0) { $data[] = $r; continue; }
        $first = "";
        foreach ([$col["no"], 1, $col["desc"]] as $cn) { if ($cn && ($text[scv_n2col($cn) . $r] ?? "") !== "") { $first = $text[scv_n2col($cn) . $r]; break; } }
        if ($first !== "" && !is_numeric($first)) $sections[$r] = $first;
    }
    // judul kelompok hanya yang berada di antara komponen (label TOTAL / FINISH / MINUS di bawah tidak termasuk)
    $lastData = $data ? max($data) : $sub;
    $sections = array_filter($sections, fn($r) => $r < $lastData, ARRAY_FILTER_USE_KEY);

    // baris ringkasan buatan SIMDOTEK (label di kolom DESCRIPTION)
    $sum = ["total" => null, "finish" => null, "minus" => null];
    if ($col["desc"]) {
        $dc = scv_n2col($col["desc"]);
        foreach ($rowsEl as $r => $_) {
            if ($r <= $lastData) continue;
            $t = strtoupper($text[$dc . $r] ?? "");
            if ($t === "TOTAL" && !$sum["total"]) $sum["total"] = $r;
            if ($t === "FINISH" && !$sum["finish"]) $sum["finish"] = $r;
            if ($t === "MINUS" && !$sum["minus"]) $sum["minus"] = $r;
        }
    }

    $title = "";
    foreach ($text as $a => $s) { if (preg_match('/^[A-Z]+(\d+)$/', $a, $m) && (int) $m[1] < $hdr && $s !== "") { $title = $s; break; } }

    return compact("d", "cells", "rowsEl", "text", "num", "merges", "hdr", "sub", "head", "lastCol", "col", "data", "sections", "sum", "maxRow", "title");
}

function pl_prepared(array $p): bool { return $p["col"]["need"] && $p["col"]["fin"] && $p["col"]["min"] && $p["sum"]["finish"]; }

/* ---------- tulis sel ---------- */

function pl_row_el(array &$p, int $r): DOMElement
{
    if (isset($p["rowsEl"][$r])) return $p["rowsEl"][$r];
    $sd = $p["d"]->getElementsByTagNameNS(SCV_NS, "sheetData")->item(0);
    $el = $p["d"]->createElementNS(SCV_NS, "row");
    $el->setAttribute("r", (string) $r);
    $before = null;
    foreach ($sd->childNodes as $ch) if ($ch->localName === "row" && (int) $ch->getAttribute("r") > $r) { $before = $ch; break; }
    $sd->insertBefore($el, $before);
    $p["rowsEl"][$r] = $el;
    ksort($p["rowsEl"]);
    return $el;
}

/** $v: float (angka), string (teks), null (kosong). $f: rumus tanpa "=". $s: indeks gaya (null = biarkan). */
function pl_set(array &$p, int $cn, int $r, $v, ?string $f = null, ?int $s = null): void
{
    $d = $p["d"]; $a = scv_n2col($cn) . $r;
    $c = $p["cells"][$a] ?? null;
    if (!$c) {
        $row = pl_row_el($p, $r);
        $c = $d->createElementNS(SCV_NS, "c");
        $c->setAttribute("r", $a);
        $before = null;
        foreach ($row->childNodes as $ch) {
            if ($ch->localName === "c" && preg_match('/^([A-Z]+)/', $ch->getAttribute("r"), $m) && scv_col2n($m[1]) > $cn) { $before = $ch; break; }
        }
        $row->insertBefore($c, $before);
        $p["cells"][$a] = $c;
    }
    if ($s !== null) $c->setAttribute("s", (string) $s);
    $c->removeAttribute("t");
    foreach (iterator_to_array($c->childNodes) as $ch) $c->removeChild($ch);
    if ($f !== null) $c->appendChild($d->createElementNS(SCV_NS, "f", $f));
    if (is_string($v)) {
        $c->setAttribute("t", "inlineStr");
        $is = $d->createElementNS(SCV_NS, "is");
        $t = $d->createElementNS(SCV_NS, "t");
        $t->appendChild($d->createTextNode($v));
        $is->appendChild($t);
        $c->appendChild($is);
        $p["text"][$a] = $v; $p["num"][$a] = null;
    } elseif ($v !== null) {
        $c->appendChild($d->createElementNS(SCV_NS, "v", scv_num($v)));
        $p["text"][$a] = scv_num($v); $p["num"][$a] = (float) $v;
    } else {
        $p["text"][$a] = ""; $p["num"][$a] = null;
    }
}

function pl_style(array $p, int $cn, int $r): ?int
{
    $c = $p["cells"][scv_n2col($cn) . $r] ?? null;
    return $c && $c->getAttribute("s") !== "" ? (int) $c->getAttribute("s") : null;
}

/** Tambah gaya persen (0.00%) berdasar gaya sel contoh di styles.xml. Hasil: indeks gaya baru. */
function pl_percent_style(ZipArchive $z, ?int $base): int
{
    $x = $z->getFromName("xl/styles.xml");
    $d = new DOMDocument(); $d->preserveWhiteSpace = true; $d->loadXML($x);
    $xfs = $d->getElementsByTagNameNS(SCV_NS, "cellXfs")->item(0);
    $list = []; foreach ($xfs->childNodes as $ch) if ($ch->localName === "xf") $list[] = $ch;
    $src = ($base !== null && isset($list[$base])) ? $list[$base] : $list[0];
    $xf = $src->cloneNode(true);
    $xf->setAttribute("numFmtId", "10");
    $xf->setAttribute("applyNumberFormat", "1");
    $xfs->appendChild($xf);
    $xfs->setAttribute("count", (string) (count($list) + 1));
    $z->addFromString("xl/styles.xml", $d->saveXML());
    return count($list);
}

/** Sel yang diketik manual oleh QC/PC di Excel (ada isi, tanpa rumus): dibiarkan apa adanya saat dihitung ulang. */
function pl_manual(array $p, ?int $cn, int $r): bool
{
    $c = $cn ? ($p["cells"][scv_n2col($cn) . $r] ?? null) : null;
    if (!$c) return false;
    $has = false;
    foreach ($c->childNodes as $ch) {
        if ($ch->localName === "f") return false;
        if ($ch->localName === "v" || $ch->localName === "is") $has = true;
    }
    return $has;
}

/** NEED satu komponen: angka yang diketik di kolom NEED (hasil edit QC/PC), selain itu = QTY. */
function pl_need(array $p, int $r): float
{
    $c = $p["col"];
    if (pl_manual($p, $c["need"], $r) && ($p["num"][scv_n2col($c["need"]) . $r] ?? null) !== null) return (float) $p["num"][scv_n2col($c["need"]) . $r];
    return (float) ($p["num"][scv_n2col($c["qty"]) . $r] ?? 0);
}

/**
 * Tulis ulang NEED / MINUS / total / persen dari QTY & FINISH yang ada sekarang. Hasil: ringkasan angka.
 * NEED & MINUS yang diketik manual (tanpa rumus) tidak ditimpa; FINISH % = total FINISH ÷ total NEED.
 */
function pl_recalc(array &$p): array
{
    $c = $p["col"]; $q = scv_n2col($c["qty"]); $N = scv_n2col($c["need"]); $F = scv_n2col($c["fin"]); $M = scv_n2col($c["min"]);
    $tn = 0.0; $tf = 0.0;
    foreach ($p["data"] as $r) {
        $need = pl_need($p, $r);
        $fin  = (float) ($p["num"][$F . $r] ?? 0);
        $tn += $need; $tf += $fin;
        if (!pl_manual($p, $c["need"], $r)) pl_set($p, $c["need"], $r, $need, "$q$r");
        if (!pl_manual($p, $c["min"], $r)) pl_set($p, $c["min"], $r, $fin - $need, "$F$r-$N$r");
    }
    $first = $p["data"] ? min($p["data"]) : $p["sub"] + 1; $last = $p["data"] ? max($p["data"]) : $first;
    $T = $p["sum"]["total"]; $FR = $p["sum"]["finish"]; $MR = $p["sum"]["minus"];
    $pct = $tn > 0 ? $tf / $tn : 0.0;
    if ($T) {
        pl_set($p, $c["need"], $T, $tn, "SUM($N$first:$N$last)");
        pl_set($p, $c["fin"], $T, $tf, "SUM($F$first:$F$last)");
        pl_set($p, $c["min"], $T, $tf - $tn, "SUM($M$first:$M$last)");
    }
    if ($FR && $T) pl_set($p, $c["fin"], $FR, $pct, "IF($N$T=0,0,$F$T/$N$T)");
    if ($MR && $T) pl_set($p, $c["min"], $MR, $pct - 1, "IF($N$T=0,0,$M$T/$N$T)");
    return ["need" => $tn, "finish" => $tf, "minus" => $tf - $tn, "pct" => $pct];
}

/**
 * Siapkan file Drafter: tambah kolom REPORT (NEED/FINISH/MINUS) + baris TOTAL / FINISH % / MINUS %.
 * Hasil: isi xlsx baru, atau melempar Exception kalau bukan packing list (tidak ada kolom QTY & DESCRIPTION).
 * File yang sudah disiapkan dikembalikan apa adanya (hanya dihitung ulang).
 */
function pl_prepare(string $src): string
{
    $tmp = tempnam(sys_get_temp_dir(), "pl");
    if (!$tmp || !copy($src, $tmp)) throw new Exception("File tidak bisa disalin.");
    $z = new ZipArchive();
    if ($z->open($tmp) !== true) { @unlink($tmp); throw new Exception("File Excel tidak bisa dibuka (pastikan formatnya .xlsx)."); }
    try {
        $ss = scv_shared_strings($z);
        $p = pl_find_sheet($z, $ss);
        if (!$p) throw new Exception("Packing list tidak dikenali: baris judul dengan kolom QTY dan DESCRIPTION tidak ditemukan.");
        if (!$p["data"]) throw new Exception("Tidak ada komponen dengan QTY di packing list ini.");

        if (!pl_prepared($p)) {
            $c0 = $p["lastCol"];
            $N = $c0 + 1; $F = $c0 + 2; $M = $c0 + 3;
            $sHead = pl_style($p, $p["col"]["qty"], $p["hdr"]);
            $sSub  = pl_style($p, $p["col"]["qty"], $p["sub"]) ?? $sHead;
            $sNum  = pl_style($p, $p["col"]["qty"], $p["data"][0]);
            $sPct  = pl_percent_style($z, $sNum);

            // judul kolom
            if ($p["sub"] > $p["hdr"]) {
                pl_set($p, $N, $p["hdr"], "REPORT", null, $sHead);
                pl_set($p, $F, $p["hdr"], null, null, $sHead);
                pl_set($p, $M, $p["hdr"], null, null, $sHead);
                $mc = $p["d"]->getElementsByTagNameNS(SCV_NS, "mergeCells")->item(0);
                if (!$mc) {
                    $mc = $p["d"]->createElementNS(SCV_NS, "mergeCells");
                    $sd = $p["d"]->getElementsByTagNameNS(SCV_NS, "sheetData")->item(0);
                    $sd->parentNode->insertBefore($mc, $sd->nextSibling);
                }
                $m = $p["d"]->createElementNS(SCV_NS, "mergeCell");
                $m->setAttribute("ref", scv_n2col($N) . $p["hdr"] . ":" . scv_n2col($M) . $p["hdr"]);
                $mc->appendChild($m);
                $mc->setAttribute("count", (string) $mc->getElementsByTagNameNS(SCV_NS, "mergeCell")->length);
            }
            pl_set($p, $N, $p["sub"], "NEED", null, $sSub);
            pl_set($p, $F, $p["sub"], "FINISH", null, $sSub);
            pl_set($p, $M, $p["sub"], "MINUS", null, $sSub);

            // baris komponen: FINISH kosong dulu (diisi QC)
            foreach ($p["data"] as $r) {
                pl_set($p, $N, $r, null, null, $sNum);
                pl_set($p, $F, $r, null, null, $sNum);
                pl_set($p, $M, $r, null, null, $sNum);
            }
            // baris ringkasan di bawah komponen terakhir
            $T = max($p["data"]) + 2;
            $dc = $p["col"]["desc"] ?? 1;
            pl_set($p, $dc, $T, "TOTAL", null, $sHead);
            pl_set($p, $dc, $T + 1, "FINISH", null, $sHead);
            pl_set($p, $dc, $T + 2, "MINUS", null, $sHead);
            foreach ([$N, $F, $M] as $cn) pl_set($p, $cn, $T, null, null, $sNum);
            pl_set($p, $F, $T + 1, null, null, $sPct);
            pl_set($p, $M, $T + 2, null, null, $sPct);

            $p["col"]["need"] = $N; $p["col"]["fin"] = $F; $p["col"]["min"] = $M;
            $p["sum"] = ["total" => $T, "finish" => $T + 1, "minus" => $T + 2];

            // lebar kolom baru, area sheet & area cetak ikut melebar ke kolom REPORT
            $cols = $p["d"]->getElementsByTagNameNS(SCV_NS, "cols")->item(0);
            if ($cols) {
                $covered = false;
                foreach ($cols->childNodes as $ch) if ($ch->localName === "col" && (int) $ch->getAttribute("min") <= $N && (int) $ch->getAttribute("max") >= $N) $covered = true;
                if (!$covered) {
                    $cc = $p["d"]->createElementNS(SCV_NS, "col");
                    $cc->setAttribute("min", (string) $N); $cc->setAttribute("max", (string) $M);
                    $cc->setAttribute("width", "11"); $cc->setAttribute("customWidth", "1");
                    $before = null;
                    foreach ($cols->childNodes as $ch) if ($ch->localName === "col" && (int) $ch->getAttribute("min") > $M) { $before = $ch; break; }
                    $cols->insertBefore($cc, $before);
                }
            }
            $dim = $p["d"]->getElementsByTagNameNS(SCV_NS, "dimension")->item(0);
            $lastRow = max($p["maxRow"], $T + 2);
            if ($dim) $dim->setAttribute("ref", "A1:" . scv_n2col($M) . $lastRow);
            $wb = $z->getFromName("xl/workbook.xml");
            if ($wb && preg_match('#(<definedName[^>]*name="_xlnm\.Print_Area"[^>]*>)([^<]*)(</definedName>)#', $wb, $pa)) {
                $new = preg_replace_callback('/(!\$A\$\d+:)\$([A-Z]+)\$(\d+)/', fn($m) => $m[1] . '$' . scv_n2col(max(scv_col2n($m[2]), $M)) . '$' . max((int) $m[3], $lastRow), $pa[2]);
                $z->addFromString("xl/workbook.xml", str_replace($pa[0], $pa[1] . $new . $pa[3], $wb));
            }
        }

        pl_recalc($p);
        $z->addFromString($p["sheet"], $p["d"]->saveXML());
        scv_force_recalc($z);
        $z->close();
        $out = file_get_contents($tmp);
        @unlink($tmp);
        return $out;
    } catch (Throwable $e) {
        @$z->close(); @unlink($tmp);
        throw $e;
    }
}

/** Buka packing list (sudah disiapkan) untuk dibaca. */
function pl_load(string $path): array
{
    $z = new ZipArchive();
    if ($z->open($path) !== true) throw new Exception("File packing list tidak bisa dibuka.");
    $ss = scv_shared_strings($z);
    $p = pl_find_sheet($z, $ss);
    if (!$p || !pl_prepared($p)) { $z->close(); throw new Exception("File packing list belum punya kolom REPORT."); }
    $p["zip"] = $z;
    return $p;
}

/** Daftar komponen untuk tabel isian QC + ringkasan. */
function pl_rows(string $path): array
{
    $p = pl_load($path);
    $c = $p["col"]; $txt = fn($cn, $r) => $cn ? ($p["text"][scv_n2col($cn) . $r] ?? "") : "";
    $rows = [];
    $sec = $p["sections"]; ksort($sec);
    foreach ($p["data"] as $r) {
        $cur = ""; foreach ($sec as $sr => $name) { if ($sr < $r) $cur = $name; }
        $rows[] = [
            "row" => $r, "section" => $cur, "no" => $txt($c["no"], $r), "desc" => $txt($c["desc"], $r),
            "dim" => $txt($c["dim"], $r), "unit" => $txt($c["unit"], $r),
            "need" => pl_need($p, $r),
            "finish" => $p["num"][scv_n2col($c["fin"]) . $r] ?? null,
            // MINUS yang diketik manual di Excel (null = otomatis FINISH − NEED)
            "minus" => pl_manual($p, $c["min"], $r) ? ($p["num"][scv_n2col($c["min"]) . $r] ?? $txt($c["min"], $r)) : null,
        ];
    }
    $sum = pl_summary($p);
    $p["zip"]->close();
    return ["title" => $p["title"], "rows" => $rows, "summary" => $sum];
}

function pl_summary(array $p): array
{
    $c = $p["col"]; $tn = 0.0; $tf = 0.0;
    foreach ($p["data"] as $r) { $tn += pl_need($p, $r); $tf += (float) ($p["num"][scv_n2col($c["fin"]) . $r] ?? 0); }
    return ["need" => $tn, "finish" => $tf, "minus" => $tf - $tn, "pct" => $tn > 0 ? $tf / $tn : 0.0];
}

/**
 * Tulis isian FINISH dari QC ($finish = [baris => angka|null]) lalu hitung ulang.
 * Hasil: [isi xlsx baru, ringkasan angka].
 */
function pl_save_finish(string $src, array $finish): array
{
    $tmp = tempnam(sys_get_temp_dir(), "pl");
    if (!$tmp || !copy($src, $tmp)) throw new Exception("File tidak bisa disalin.");
    $z = new ZipArchive();
    if ($z->open($tmp) !== true) { @unlink($tmp); throw new Exception("File packing list tidak bisa dibuka."); }
    try {
        $ss = scv_shared_strings($z);
        $p = pl_find_sheet($z, $ss);
        if (!$p || !pl_prepared($p)) throw new Exception("File packing list belum punya kolom REPORT.");
        $valid = array_flip($p["data"]);
        foreach ($finish as $r => $v) {
            $r = (int) $r;
            if (!isset($valid[$r])) continue;
            $val = ($v === null || $v === "") ? null : (float) $v;
            if ($val !== null && $val < 0) throw new Exception("FINISH tidak boleh negatif (baris $r).");
            pl_set($p, $p["col"]["fin"], $r, $val);
        }
        $sum = pl_recalc($p);
        $z->addFromString($p["sheet"], $p["d"]->saveXML());
        scv_force_recalc($z);
        $z->close();
        $out = file_get_contents($tmp);
        @unlink($tmp);
        return [$out, $sum];
    } catch (Throwable $e) {
        @$z->close(); @unlink($tmp);
        throw $e;
    }
}

/* ---------- untuk Export PDF ---------- */

/** Gambar yang ditempel di sheet: [["n"=>urutan, "row"=>baris (1..), "col"=>kolom (1..), "media"=>path di zip]] */
function pl_images(ZipArchive $z, string $sheetPath): array
{
    $dir = dirname($sheetPath);
    $rels = $z->getFromName($dir . "/_rels/" . basename($sheetPath) . ".rels");
    if (!$rels || !preg_match('#Target="([^"]*drawings/drawing\d+\.xml)"#', $rels, $m)) return [];
    $drawPath = pl_resolve($dir, $m[1]);
    $dx = $z->getFromName($drawPath);
    $drels = $z->getFromName(dirname($drawPath) . "/_rels/" . basename($drawPath) . ".rels");
    if (!$dx || !$drels) return [];
    $map = [];
    if (preg_match_all('#<Relationship\b[^>]*>#', $drels, $all)) {
        foreach ($all[0] as $tag) {
            if (preg_match('/Id="([^"]+)"/', $tag, $i) && preg_match('/Target="([^"]+)"/', $tag, $t)) $map[$i[1]] = pl_resolve(dirname($drawPath), $t[1]);
        }
    }
    $d = new DOMDocument(); @$d->loadXML($dx);
    $xp = new DOMXPath($d);
    $xp->registerNamespace("xdr", "http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing");
    $xp->registerNamespace("a", "http://schemas.openxmlformats.org/drawingml/2006/main");
    $out = []; $n = 0;
    foreach ($xp->query("//xdr:twoCellAnchor|//xdr:oneCellAnchor") as $an) {
        $from = $xp->query("xdr:from", $an)->item(0);
        $blip = $xp->query(".//a:blip", $an)->item(0);
        if (!$from || !$blip) continue;
        $rid = $blip->getAttributeNS(PL_REL_NS, "embed");
        if (!isset($map[$rid])) continue;
        $out[] = ["n" => $n++, "row" => (int) $xp->query("xdr:row", $from)->item(0)->textContent + 1,
                  "col" => (int) $xp->query("xdr:col", $from)->item(0)->textContent + 1, "media" => $map[$rid]];
    }
    return $out;
}

function pl_resolve(string $base, string $target): string
{
    if ($target[0] === "/") return ltrim($target, "/");
    $parts = explode("/", $base . "/" . $target); $out = [];
    foreach ($parts as $s) { if ($s === "..") array_pop($out); elseif ($s !== "." && $s !== "") $out[] = $s; }
    return implode("/", $out);
}

/**
 * Isi tabel untuk PDF: judul, kolom (sampai MINUS), baris judul kolom, baris komponen & kelompok, ringkasan,
 * dan gambar per baris. Angka persen sudah diformat.
 */
function pl_sheet(string $path): array
{
    $p = pl_load($path);
    $c = $p["col"];
    $cols = range(1, $c["min"]);
    $headRows = range($p["hdr"], $p["sub"]);
    $fmt = function ($cn, $r) use ($p, $c) {
        $a = scv_n2col($cn) . $r; $v = $p["num"][$a] ?? null;
        if ($v === null) return $p["text"][$a] ?? "";
        if (in_array($r, [$p["sum"]["finish"], $p["sum"]["minus"]], true) && in_array($cn, [$c["fin"], $c["min"]], true)) return number_format($v * 100, 2) . "%";
        return (floor($v) == $v) ? (string) (int) $v : rtrim(rtrim(number_format($v, 3, ".", ""), "0"), ".");
    };
    $head = [];
    foreach ($headRows as $r) { $line = []; foreach ($cols as $cn) $line[] = $p["text"][scv_n2col($cn) . $r] ?? ""; $head[] = $line; }
    $merges = [];
    foreach ($p["merges"] as $ref) {
        if (preg_match('/^([A-Z]+)(\d+):([A-Z]+)(\d+)$/', $ref, $m) && (int) $m[2] >= $p["hdr"] && (int) $m[4] <= $p["sub"]) {
            $merges[] = ["r" => (int) $m[2] - $p["hdr"], "c" => scv_col2n($m[1]) - 1, "rs" => (int) $m[4] - (int) $m[2] + 1, "cs" => scv_col2n($m[3]) - scv_col2n($m[1]) + 1];
        }
    }
    if ($p["sub"] > $p["hdr"]) $merges[] = ["r" => 0, "c" => $c["need"] - 1, "rs" => 1, "cs" => 3];
    $imgs = [];
    foreach (pl_images($p["zip"], $p["sheet"]) as $im) $imgs[$im["row"]][] = $im["n"];
    $body = [];
    $rows = array_merge(array_keys($p["sections"]), $p["data"]);
    sort($rows);
    foreach ($rows as $r) {
        $line = []; foreach ($cols as $cn) $line[] = $fmt($cn, $r);
        $body[] = ["row" => $r, "section" => isset($p["sections"][$r]), "cells" => $line, "images" => $imgs[$r] ?? []];
    }
    $sum = [];
    foreach (["total", "finish", "minus"] as $k) {
        $r = $p["sum"][$k]; if (!$r) continue;
        $line = []; foreach ($cols as $cn) $line[] = $fmt($cn, $r);
        $sum[] = $line;
    }
    $out = ["title" => $p["title"], "head" => $head, "merges" => $merges, "body" => $body, "summary" => $sum,
            "img_col" => $imgs ? 2 : null, "pct" => pl_summary($p)["pct"], "report_from" => $c["need"] - 1];
    $p["zip"]->close();
    return $out;
}

/** Isi 1 gambar (urutan n) + jenisnya. */
function pl_image(string $path, int $n): ?array
{
    $z = new ZipArchive();
    if ($z->open($path) !== true) return null;
    $ss = scv_shared_strings($z);
    $p = pl_find_sheet($z, $ss);
    $res = null;
    if ($p) foreach (pl_images($z, $p["sheet"]) as $im) {
        if ($im["n"] !== $n) continue;
        $bin = $z->getFromName($im["media"]);
        $ext = strtolower(pathinfo($im["media"], PATHINFO_EXTENSION));
        $types = ["png" => "image/png", "jpg" => "image/jpeg", "jpeg" => "image/jpeg", "gif" => "image/gif", "bmp" => "image/bmp", "emf" => "image/x-emf", "wmf" => "image/x-wmf"];
        if ($bin !== false) $res = ["bin" => $bin, "type" => $types[$ext] ?? "application/octet-stream"];
        break;
    }
    $z->close();
    return $res;
}
