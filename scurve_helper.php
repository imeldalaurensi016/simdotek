<?php
/**
 * Tulis progres lapangan mingguan ke file S-Curve (.xlsx) PPIC — dipakai Report Packing List QC
 * (packing_progress/API.php): setiap QC/PC menyimpan isian FINISH, angka FINISH % masuk ke garis hijau.
 *
 * Template S-Curve (sheet yang punya baris minggu W1, W2, ... dan baris berikut):
 *   - "TOTAL KUMULATIF PROGRESS RENCANA"  -> garis biru (tidak diubah)
 *   - "PROGRESS LAPANGAN" (kumulatif 0..1) -> yang DIISI
 *   - "PROGRESS AKTUAL"   (=lapangan - lapangan minggu lalu)
 *   - "TOTAL KUMULATIF PROGRESS AKTUAL"   -> garis hijau
 *   - "DEVIASI (+/-)"     (=kumulatif aktual - kumulatif rencana)
 *   - kotak TARGET / DEVIASI / AKTUAL di atas (rumus menunjuk ke kolom minggu terakhir)
 *
 * File diubah langsung di XML-nya (ZipArchive + DOM): warna, garis, sel gabungan, grafik Excel dan rumus tetap.
 * Hasil rumus ikut ditulis supaya website (SheetJS) langsung membaca angka baru, dan Excel menghitung ulang
 * saat file dibuka (fullCalcOnLoad). Setiap perubahan = versi S-Curve baru; versi lama tetap di riwayat PPIC.
 */

const SCV_NS = "http://schemas.openxmlformats.org/spreadsheetml/2006/main";

function scv_col2n(string $c): int { $n = 0; foreach (str_split($c) as $ch) $n = $n * 26 + (ord($ch) - 64); return $n; }
function scv_n2col(int $n): string { $s = ""; while ($n > 0) { $m = ($n - 1) % 26; $s = chr(65 + $m) . $s; $n = intdiv($n - 1, 26); } return $s; }
function scv_num($v): string { return rtrim(rtrim(sprintf("%.15F", (float) $v), "0"), ".") ?: "0"; }

/** Semua sheet di xlsx sesuai urutan: [nama => path XML]. */
function scv_sheets(ZipArchive $z): array
{
    $out = [];
    $wb = $z->getFromName("xl/workbook.xml");
    $rels = $z->getFromName("xl/_rels/workbook.xml.rels");
    if (!$wb || !$rels) return $out;
    preg_match_all('/<sheet\b[^>]*>/', $wb, $all);
    foreach ($all[0] as $tag) {
        if (!preg_match('/\br:id="([^"]+)"/', $tag, $m)) continue;
        $name = preg_match('/\bname="([^"]*)"/', $tag, $n) ? html_entity_decode($n[1], ENT_QUOTES | ENT_XML1, "UTF-8") : "";
        if (!preg_match('/<Relationship\b[^>]*\bId="' . preg_quote($m[1], "/") . '"[^>]*\bTarget="([^"]+)"/', $rels, $t)
            && !preg_match('/<Relationship\b[^>]*\bTarget="([^"]+)"[^>]*\bId="' . preg_quote($m[1], "/") . '"/', $rels, $t)) continue;
        $target = ltrim($t[1], "/");
        $out[$name] = strpos($target, "xl/") === 0 ? $target : "xl/" . $target;
    }
    return $out;
}

function scv_shared_strings(ZipArchive $z): array
{
    $out = [];
    $x = $z->getFromName("xl/sharedStrings.xml");
    if (!$x) return $out;
    $d = new DOMDocument();
    if (!@$d->loadXML($x)) return $out;
    foreach ($d->getElementsByTagNameNS(SCV_NS, "si") as $si) {
        $txt = "";
        foreach ($si->getElementsByTagNameNS(SCV_NS, "t") as $t) $txt .= $t->textContent;
        $out[] = $txt;
    }
    return $out;
}

/** Baca satu sheet template S-Curve; null kalau bukan template (tidak ada baris minggu). */
function scv_parse_xml(string $xml, array $ss): ?array
{
    $d = new DOMDocument();
    $d->preserveWhiteSpace = true;
    if (!@$d->loadXML($xml)) return null;
    $cells = []; $rowsEl = []; $text = []; $val = [];
    foreach ($d->getElementsByTagNameNS(SCV_NS, "row") as $row) {
        $r = (int) $row->getAttribute("r");
        $rowsEl[$r] = $row;
        foreach ($row->getElementsByTagNameNS(SCV_NS, "c") as $c) {
            $a = $c->getAttribute("r");
            if (!preg_match('/^([A-Z]+)(\d+)$/', $a)) continue;
            $cells[$a] = $c;
            $v = null;
            foreach ($c->childNodes as $ch) if ($ch->localName === "v") $v = $ch->textContent;
            $t = $c->getAttribute("t");
            if ($t === "s" && $v !== null) $s = $ss[(int) $v] ?? "";
            elseif ($t === "inlineStr") { $s = ""; foreach ($c->getElementsByTagNameNS(SCV_NS, "t") as $tt) $s .= $tt->textContent; }
            else $s = (string) $v;
            $text[$a] = trim($s);
            $val[$a] = ($t === "" || $t === "n") && $v !== null && is_numeric($v) ? (float) $v : null;
        }
    }

    // label baris = teks pertama yang bukan angka di baris itu
    $label = [];
    foreach ($text as $a => $s) {
        preg_match('/^([A-Z]+)(\d+)$/', $a, $m);
        $r = (int) $m[2];
        if ($s !== "" && !is_numeric($s) && !isset($label[$r])) $label[$r] = strtoupper(preg_replace('/\s+/', " ", $s));
    }

    $weekRow = null; $weekCols = [];
    foreach ($rowsEl as $r => $_) {
        $cols = [];
        foreach ($text as $a => $s) { if (preg_match('/^([A-Z]+)' . $r . '$/', $a, $m) && preg_match('/^W\d+$/i', $s)) $cols[] = $m[1]; }
        if (count($cols) >= 3) { $weekRow = $r; usort($cols, fn($x, $y) => scv_col2n($x) <=> scv_col2n($y)); $weekCols = $cols; break; }
    }
    if ($weekRow === null) return null;

    ksort($label);
    $find = function (callable $ok) use ($label, $weekRow) {
        foreach ($label as $r => $l) if ($r > $weekRow && $ok($l)) return $r;
        return null;
    };
    $lapRow  = $find(fn($l) => (bool) preg_match('/PROGRES+\s*LAPANGAN/', $l));
    $planRow = $find(fn($l) => strpos($l, "KUMULATIF") !== false && strpos($l, "RENCANA") !== false);
    $kumRow  = $find(fn($l) => strpos($l, "KUMULATIF") !== false && strpos($l, "AKTUAL") !== false);
    $aktRow  = $find(fn($l) => (bool) preg_match('/^PROGRES+\s*AKTUAL/', $l));
    $devRow  = $find(fn($l) => strpos($l, "DEVIASI") === 0);

    // nama bulan dari baris di atas baris minggu (sel gabungan: isi ada di kolom pertama)
    $months = []; $cur = "";
    foreach ($weekCols as $c) {
        for ($k = scv_col2n($c); $k >= 1; $k--) {
            $s = $text[scv_n2col($k) . ($weekRow - 1)] ?? "";
            if ($s !== "") { $cur = strtoupper(substr(preg_replace('/[^A-Za-z]/', "", $s), 0, 3)); break; }
        }
        $months[$c] = $cur;
    }
    $weeks = [];
    foreach ($weekCols as $c) {
        $weeks[] = [
            "col"   => $c,
            "label" => trim($months[$c] . " " . strtoupper($text[$c . $weekRow])),
            "plan"  => $planRow ? ($val[$c . $planRow] ?? null) : null,
            "lap"   => $lapRow ? ($val[$c . $lapRow] ?? null) : null,
        ];
    }
    return compact("d", "cells", "rowsEl", "text", "val", "weekRow", "weeks", "lapRow", "planRow", "kumRow", "aktRow", "devRow");
}

/** Sheet template S-Curve (sheet bernama PROGRES / S CURVE dicoba dulu). Hasil: [path, parse] atau null. */
function scv_template_sheet(ZipArchive $z, array $ss): ?array
{
    $sheets = scv_sheets($z);
    $names = array_keys($sheets);
    usort($names, fn($a, $b) => (preg_match('/PROGRES|S[\s-]*CURVE/i', $a) ? 0 : 1) <=> (preg_match('/PROGRES|S[\s-]*CURVE/i', $b) ? 0 : 1)
        ?: array_search($a, array_keys($sheets)) <=> array_search($b, array_keys($sheets)));
    foreach ($names as $n) {
        $p = scv_parse_xml((string) $z->getFromName($sheets[$n]), $ss);
        if ($p && $p["lapRow"]) return [$sheets[$n], $p];
    }
    return null;
}

/** Info minggu file S-Curve; null kalau bukan template (baris PROGRESS LAPANGAN tidak ada). */
function scv_read(string $path): ?array
{
    $z = new ZipArchive();
    if ($z->open($path) !== true) return null;
    $t = scv_template_sheet($z, scv_shared_strings($z));
    $z->close();
    return $t ? $t[1] : null;
}

/** Minggu berikutnya setelah minggu terakhir yang progres lapangannya sudah diisi (> 0). */
function scv_default_col(array $p): string
{
    $last = -1;
    foreach ($p["weeks"] as $i => $w) if (($w["lap"] ?? 0) > 0) $last = $i;
    $i = min($last + 1, count($p["weeks"]) - 1);
    return $p["weeks"][max($i, 0)]["col"];
}

/** Sel sudah berumus? (sel kosong berformat belum punya rumus -> rumusnya perlu dibuat) */
function scv_has_f(array $p, string $a): bool
{
    if (!isset($p["cells"][$a])) return false;
    foreach ($p["cells"][$a]->childNodes as $ch) if ($ch->localName === "f") return true;
    return false;
}

/** Ganti/buat sel numerik (urutan kolom dalam baris tetap benar). */
function scv_set_cell(array &$p, string $col, int $row, ?float $value, ?string $formula = null, ?string $styleFrom = null): void
{
    $d = $p["d"]; $a = $col . $row;
    $c = $p["cells"][$a] ?? null;
    if (!$c) {
        $rowEl = $p["rowsEl"][$row] ?? null;
        if (!$rowEl) return;
        $c = $d->createElementNS(SCV_NS, "c");
        $c->setAttribute("r", $a);
        $sty = $styleFrom && isset($p["cells"][$styleFrom]) ? $p["cells"][$styleFrom]->getAttribute("s") : "";
        if ($sty !== "") $c->setAttribute("s", $sty);
        $before = null;
        foreach ($rowEl->childNodes as $ch) {
            if ($ch->localName === "c" && preg_match('/^([A-Z]+)/', $ch->getAttribute("r"), $m) && scv_col2n($m[1]) > scv_col2n($col)) { $before = $ch; break; }
        }
        $rowEl->insertBefore($c, $before);
        $p["cells"][$a] = $c;
    }
    $c->removeAttribute("t");
    foreach (iterator_to_array($c->childNodes) as $ch) {
        if ($ch->localName === "f") { if ($formula !== null) $c->removeChild($ch); }
        elseif ($ch->localName === "v" || $ch->localName === "is") $c->removeChild($ch);
    }
    if ($formula !== null) $c->appendChild($d->createElementNS(SCV_NS, "f", $formula));
    if ($value !== null) $c->appendChild($d->createElementNS(SCV_NS, "v", scv_num($value)));
    $p["val"][$a] = $value;
}

/** Buang calcChain + minta Excel menghitung ulang semua rumus saat file dibuka. */
function scv_force_recalc(ZipArchive $z): void
{
    if ($z->locateName("xl/calcChain.xml") !== false) {
        $z->deleteName("xl/calcChain.xml");
        $ct = $z->getFromName("[Content_Types].xml");
        if ($ct) $z->addFromString("[Content_Types].xml", preg_replace('#<Override[^>]*PartName="/xl/calcChain\.xml"[^>]*/>#', "", $ct));
        $rels = $z->getFromName("xl/_rels/workbook.xml.rels");
        if ($rels) $z->addFromString("xl/_rels/workbook.xml.rels", preg_replace('#<Relationship[^>]*Target="[^"]*calcChain\.xml"[^>]*/>#', "", $rels));
    }
    $wb = $z->getFromName("xl/workbook.xml");
    if (!$wb) return;
    if (preg_match('/<calcPr\b[^>]*>/', $wb, $cm)) {
        if (strpos($cm[0], "fullCalcOnLoad") === false) {
            $wb = str_replace($cm[0], preg_replace('#\s*(/?)>$#', ' fullCalcOnLoad="1"$1>', $cm[0]), $wb);
        }
    } else {
        $wb = str_replace("</workbook>", '<calcPr fullCalcOnLoad="1"/></workbook>', $wb);
    }
    $z->addFromString("xl/workbook.xml", $wb);
}

/**
 * Tulis progres lapangan (kumulatif 0..1) di kolom minggu $col, hitung ulang AKTUAL / KUMULATIF / DEVIASI,
 * arahkan kotak TARGET / DEVIASI / AKTUAL ke minggu terakhir yang terisi. Hasil: isi xlsx baru (string).
 */
function scv_write(string $srcPath, string $col, float $value): string
{
    $tmp = tempnam(sys_get_temp_dir(), "scv");
    if (!$tmp || !copy($srcPath, $tmp)) throw new Exception("File S-Curve tidak bisa disalin.");
    $z = new ZipArchive();
    if ($z->open($tmp) !== true) { @unlink($tmp); throw new Exception("File S-Curve tidak bisa dibuka."); }
    try {
        $t = scv_template_sheet($z, scv_shared_strings($z));
        if (!$t) throw new Exception("File S-Curve tidak memakai template (baris PROGRESS LAPANGAN tidak ditemukan).");
        [$sheet, $p] = $t;
        $cols = array_column($p["weeks"], "col");
        $idx = array_search($col, $cols, true);
        if ($idx === false) throw new Exception("Kolom minggu tidak ditemukan di S-Curve.");

        $L = $p["lapRow"];
        scv_set_cell($p, $col, $L, $value, null, $idx > 0 ? $cols[$idx - 1] . $L : null);

        // minggu terakhir yang sudah terisi (minimal minggu yang baru ditulis)
        $last = $idx;
        foreach ($cols as $i => $c) if (isset($p["cells"][$c . $L]) && $p["val"][$c . $L] !== null && $i > $last) $last = $i;

        $prevLap = 0.0; $kum = 0.0;
        foreach ($cols as $i => $c) {
            $lapV = $p["val"][$c . $L] ?? null;
            $plan = $p["planRow"] ? ($p["val"][$c . $p["planRow"]] ?? 0.0) : 0.0;
            $prev = $i > 0 ? $cols[$i - 1] : null;
            if ($i <= $last) {
                if ($lapV === null) { scv_set_cell($p, $c, $L, 0.0, null, $prev ? $prev . $L : null); $lapV = 0.0; }
                $akt = $i === 0 ? $lapV : $lapV - $prevLap;
                $kum += $akt;
                if ($p["aktRow"]) {
                    $A = $p["aktRow"];
                    $f = scv_has_f($p, $c . $A) ? null : ($prev ? "$c$L-$prev$L" : "$c$L");
                    scv_set_cell($p, $c, $A, $akt, $f, $prev ? $prev . $A : null);
                }
                if ($p["kumRow"]) {
                    $K = $p["kumRow"]; $A = $p["aktRow"] ?: $L;
                    $f = scv_has_f($p, $c . $K) ? null : ($prev ? "$c$A+$prev$K" : "$c$A");
                    scv_set_cell($p, $c, $K, $kum, $f, $prev ? $prev . $K : null);
                }
                $prevLap = $lapV;
                if ($p["devRow"] && isset($p["cells"][$c . $p["devRow"]])) scv_set_cell($p, $c, $p["devRow"], $kum - $plan);
            } elseif ($p["devRow"] && isset($p["cells"][$c . $p["devRow"]])) {
                $kv = $p["kumRow"] ? ($p["val"][$c . $p["kumRow"]] ?? 0.0) : 0.0;
                scv_set_cell($p, $c, $p["devRow"], $kv - $plan);
            }
        }

        // kotak TARGET / DEVIASI / AKTUAL: rumus "=N32" dkk. digeser ke minggu TERAKHIR yang terisi
        $kpiCol = $cols[$last];
        $watch = array_filter([$p["planRow"], $p["kumRow"], $p["lapRow"], $p["devRow"], $p["aktRow"]]);
        foreach ($p["cells"] as $a => $cEl) {
            if (!preg_match('/^([A-Z]+)(\d+)$/', $a, $m) || (int) $m[2] >= $p["weekRow"] - 1) continue;
            foreach ($cEl->childNodes as $ch) {
                if ($ch->localName !== "f" || !preg_match('/^\$?([A-Z]+)\$?(\d+)$/', trim($ch->textContent), $fm)) continue;
                $refRow = (int) $fm[2];
                if (!in_array($refRow, $watch, true)) continue;
                scv_set_cell($p, $m[1], (int) $m[2], $p["val"][$kpiCol . $refRow] ?? 0.0, $kpiCol . $refRow);
                break;
            }
        }

        $z->addFromString($sheet, $p["d"]->saveXML());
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

/** S-Curve aktif project (xlsx) atau null. */
function scv_active(mysqli $conn, int $projectId): ?array
{
    $st = $conn->prepare("SELECT id, file_name, file_path FROM s_curve_files WHERE project_id = ? AND is_active = 1 ORDER BY id DESC LIMIT 1");
    $st->bind_param("i", $projectId);
    $st->execute();
    $r = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$r || strtolower(pathinfo($r["file_name"], PATHINFO_EXTENSION)) !== "xlsx") return null;
    $r["abs"] = __DIR__ . "/../" . $r["file_path"];
    return is_file($r["abs"]) ? $r : null;
}

/**
 * Simpan progres (0..1) ke S-Curve aktif sebagai versi baru di minggu $col (null = minggu berikutnya yang kosong).
 * Hasil: ["ok" => bool, "changed" => bool, "message" => ..., "week" => label, "value" => persen]
 */
function scv_apply(mysqli $conn, int $projectId, float $value, ?string $col, int $userId): array
{
    $sc = scv_active($conn, $projectId);
    if (!$sc) return ["ok" => false, "message" => "S-Curve project ini belum ada atau bukan file Excel (.xlsx), jadi garis hijau belum bisa diperbarui."];
    $p = scv_read($sc["abs"]);
    if (!$p) return ["ok" => false, "message" => "File S-Curve tidak memakai template (baris PROGRESS LAPANGAN tidak ditemukan)."];
    if ($value < 0 || $value > 1) return ["ok" => false, "message" => "Progres harus di antara 0 dan 100%."];

    if ($col === null) $col = scv_default_col($p);
    $week = null;
    foreach ($p["weeks"] as $w) if ($w["col"] === $col) $week = $w;
    if (!$week) return ["ok" => false, "message" => "Minggu tidak ditemukan di S-Curve."];
    if ($week["lap"] !== null && abs($week["lap"] - $value) < 0.00001) {
        return ["ok" => true, "changed" => false, "message" => "S-Curve sudah berisi progres " . round($value * 100, 2) . "% untuk " . $week["label"] . ".", "week" => $week["label"], "value" => round($value * 100, 2)];
    }

    $bin = scv_write($sc["abs"], $col, $value);
    $base = preg_replace('/[^A-Za-z0-9_-]/', "_", pathinfo($sc["file_name"], PATHINFO_FILENAME));
    $rel = "uploads/s_curve/" . $base . "_" . date("YmdHis") . "_" . bin2hex(random_bytes(3)) . ".xlsx";
    if (file_put_contents(__DIR__ . "/../" . $rel, $bin) === false) return ["ok" => false, "message" => "File S-Curve baru gagal disimpan."];

    $conn->begin_transaction();
    try {
        $st = $conn->prepare("UPDATE s_curve_files SET is_active = 0 WHERE project_id = ? AND is_active = 1");
        $st->bind_param("i", $projectId); $st->execute(); $st->close();
        $type = "spreadsheet";
        $st = $conn->prepare("INSERT INTO s_curve_files (project_id, file_name, file_path, file_type, is_active, uploaded_by) VALUES (?, ?, ?, ?, 1, ?)");
        $st->bind_param("isssi", $projectId, $sc["file_name"], $rel, $type, $userId); $st->execute(); $st->close();
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback(); @unlink(__DIR__ . "/../" . $rel);
        return ["ok" => false, "message" => "S-Curve gagal diperbarui: " . $e->getMessage()];
    }
    return ["ok" => true, "changed" => true, "message" => "S-Curve diperbarui: progres " . $week["label"] . " = " . round($value * 100, 2) . "%.", "week" => $week["label"], "value" => round($value * 100, 2)];
}
