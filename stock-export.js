/* =====================================================
   STOCK EXPORT — SIMDOTEK
   Cetak seluruh daftar barang gudang ke PDF / Excel.
   Dipakai oleh warehouse-stock.html & ppic-stock.html.
   Butuh: JsBarcode, jsPDF + jspdf-autotable (PDF), ExcelJS (Excel).

   StockExport.run("pdf" | "excel", tombol, {
       fetchItems: function () { return Promise<{success, data}> },
       toast:      function (pesan, "ok" | "bad") { ... }
   });
===================================================== */
(function (w) {
    "use strict";

    var BULAN = ["Januari", "Februari", "Maret", "April", "Mei", "Juni",
        "Juli", "Agustus", "September", "Oktober", "November", "Desember"];

    var TITLE    = "LAPORAN STOK BARANG";
    var SUBTITLE = "SIMDOTEK  |  Gudang / Warehouse";

    var BRAND = [4, 102, 200];        // #0466C8
    var BRAND_DARK = [3, 83, 164];
    var GREEN = [5, 133, 78];
    var RED   = [185, 28, 28];
    var INK   = [15, 23, 42];
    var MUTED = [100, 116, 139];
    var FAINT = [148, 163, 184];

    /* ---------- util ---------- */
    function pad(n) { return String(n).padStart(2, "0"); }

    function parse(s) {
        if (!s) return null;
        var d = s instanceof Date ? s : new Date(String(s).replace(" ", "T"));
        return isNaN(d.getTime()) ? null : d;
    }

    function longDate(s) {
        var d = parse(s);
        if (!d) return "-";
        return d.getDate() + " " + BULAN[d.getMonth()] + " " + d.getFullYear() + ", " + pad(d.getHours()) + "." + pad(d.getMinutes());
    }

    function shortDate(s) {
        var d = parse(s);
        if (!d) return "-";
        return pad(d.getDate()) + "/" + pad(d.getMonth() + 1) + "/" + d.getFullYear() + " " + pad(d.getHours()) + ":" + pad(d.getMinutes());
    }

    function num(n) { return (Number(n) || 0).toLocaleString("id-ID", { maximumFractionDigits: 2 }); }

    function stamp() {
        var d = new Date();
        return d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate()) + "_" + pad(d.getHours()) + pad(d.getMinutes());
    }

    function isEmpty(it) { return (Number(it.stock) || 0) <= 0; }

    function roleLabel(r) {
        if (r === "ppic") return "PPIC";
        if (r === "qc") return "QC";
        return r ? r.charAt(0).toUpperCase() + r.slice(1) : "";
    }

    function userInfo() {
        var name = "", role = "";
        try {
            name = sessionStorage.getItem("trd_user_name") || "";
            role = sessionStorage.getItem("trd_user_role") || "";
        } catch (e) { }
        return { name: name, role: roleLabel(role) };
    }

    function printedBy(u) { return (u.name || "-") + (u.role ? " (" + u.role + ")" : ""); }

    function summary(list) {
        var s = { items: list.length, empty: 0, inN: 0, outN: 0 };
        list.forEach(function (it) {
            if (isEmpty(it)) s.empty++;
            s.inN  += Number(it.in_n)  || 0;
            s.outN += Number(it.out_n) || 0;
        });
        return s;
    }

    /* barcode jadi gambar PNG (null kalau kode tidak bisa jadi barcode) */
    function barcodePng(code) {
        try {
            var c = document.createElement("canvas");
            w.JsBarcode(c, code, { format: "CODE128", width: 2, height: 50, displayValue: false, margin: 6, lineColor: "#000000", background: "#ffffff" });
            return { url: c.toDataURL("image/png"), ratio: c.width / c.height };
        } catch (e) {
            return null;
        }
    }

    /* =====================================================
       PDF
    ===================================================== */
    function pdf(list) {
        var J = w.jspdf;
        if (!J || !J.jsPDF) throw new Error("Library PDF belum termuat. Periksa koneksi internet lalu muat ulang halaman.");

        var doc = new J.jsPDF({ unit: "mm", format: "a4", orientation: "landscape" });
        if (typeof doc.autoTable !== "function") throw new Error("Library tabel PDF belum termuat. Periksa koneksi internet lalu muat ulang halaman.");

        var W = doc.internal.pageSize.getWidth(), H = doc.internal.pageSize.getHeight(), M = 12;
        var u = userInfo(), now = new Date(), s = summary(list);

        function color(fn, c) { doc[fn](c[0], c[1], c[2]); }

        /* --- kop halaman pertama --- */
        color("setFillColor", BRAND);
        doc.rect(0, 0, W, 26, "F");
        color("setFillColor", BRAND_DARK);
        doc.rect(0, 26, W, 1.2, "F");

        doc.setTextColor(255);
        doc.setFont("helvetica", "bold"); doc.setFontSize(17);
        doc.text(TITLE, M, 12.5);
        doc.setFont("helvetica", "normal"); doc.setFontSize(9.5);
        doc.text(SUBTITLE, M, 19.5);
        doc.setFontSize(9);
        doc.text("Tanggal cetak: " + longDate(now), W - M, 12.5, { align: "right" });
        doc.text("Dicetak oleh: " + printedBy(u), W - M, 19.5, { align: "right" });

        /* --- kartu ringkasan --- */
        var cards = [
            ["Jumlah Jenis Barang",    num(s.items), BRAND],
            ["Barang Stok Habis",      num(s.empty), s.empty ? RED : INK],
            ["Total Transaksi Masuk",  num(s.inN),   GREEN],
            ["Total Transaksi Keluar", num(s.outN),  RED]
        ];
        var gap = 5, cw = (W - 2 * M - gap * 3) / 4, cy = 33, ch = 17;
        cards.forEach(function (c, i) {
            var x = M + i * (cw + gap);
            doc.setFillColor(244, 248, 253); doc.setDrawColor(211, 228, 250); doc.setLineWidth(0.3);
            doc.roundedRect(x, cy, cw, ch, 2, 2, "FD");
            color("setFillColor", c[2]);
            doc.rect(x, cy + 3, 1.3, ch - 6, "F");

            color("setTextColor", MUTED);
            doc.setFont("helvetica", "bold"); doc.setFontSize(7.5);
            doc.text(c[0].toUpperCase(), x + 5, cy + 6.5);
            color("setTextColor", c[2]);
            doc.setFontSize(15);
            doc.text(c[1], x + 5, cy + 14);
        });

        /* --- tabel --- */
        var codes = list.map(function (it) { return barcodePng(it.code); });
        var trx = function (sign, q, n, unit) { return n ? sign + num(q) + " " + unit + "\n" + n + " transaksi" : "-"; };

        doc.autoTable({
            startY: cy + ch + 6,
            margin: { left: M, right: M, top: 19, bottom: 15 },
            theme: "grid",
            head: [["No", "Barcode", "Kode", "Nama Barang", "Satuan", "Stok", "Transaksi\nMasuk", "Transaksi\nKeluar", "Terakhir\nMasuk", "Terakhir\nKeluar", "Status"]],
            body: list.map(function (it, i) {
                return [
                    i + 1, "", it.code, it.name, it.unit, num(it.stock),
                    trx("+", it.in_qty, it.in_n, it.unit), trx("-", it.out_qty, it.out_n, it.unit),
                    shortDate(it.last_in), shortDate(it.last_out),
                    isEmpty(it) ? "HABIS" : "Tersedia"
                ];
            }),
            styles: {
                font: "helvetica", fontSize: 8, valign: "middle", overflow: "linebreak",
                cellPadding: { top: 2, bottom: 2, left: 2, right: 2 },
                lineColor: [226, 232, 240], lineWidth: 0.2, textColor: [30, 41, 59]
            },
            headStyles: { fillColor: BRAND, textColor: 255, fontStyle: "bold", halign: "center", valign: "middle", fontSize: 8, lineColor: BRAND },
            alternateRowStyles: { fillColor: [248, 250, 252] },
            columnStyles: {
                0:  { cellWidth: 9,  halign: "center", textColor: MUTED },
                1:  { cellWidth: 36, minCellHeight: 13 },
                2:  { cellWidth: 26, fontStyle: "bold" },
                3:  { cellWidth: "auto" },
                4:  { cellWidth: 14, halign: "center" },
                5:  { cellWidth: 16, halign: "right", fontStyle: "bold", fontSize: 9 },
                6:  { cellWidth: 24, halign: "right" },
                7:  { cellWidth: 24, halign: "right" },
                8:  { cellWidth: 24, halign: "center", fontSize: 7.5 },
                9:  { cellWidth: 24, halign: "center", fontSize: 7.5 },
                10: { cellWidth: 17, halign: "center", fontStyle: "bold", fontSize: 7.5 }
            },
            didParseCell: function (d) {
                if (d.section !== "body") return;
                var it = list[d.row.index], ci = d.column.index, empty = isEmpty(it);
                if (ci === 5 && empty)  { d.cell.styles.textColor = RED; d.cell.styles.fillColor = [254, 242, 242]; }
                if (ci === 6) d.cell.styles.textColor = it.in_n  ? GREEN : FAINT;
                if (ci === 7) d.cell.styles.textColor = it.out_n ? RED   : FAINT;
                if ((ci === 8 || ci === 9) && d.cell.raw === "-") d.cell.styles.textColor = FAINT;
                if (ci === 10) {
                    d.cell.styles.textColor = empty ? RED : GREEN;
                    d.cell.styles.fillColor = empty ? [254, 226, 226] : [220, 252, 231];
                }
            },
            didDrawCell: function (d) {
                if (d.section !== "body" || d.column.index !== 1) return;
                var img = codes[d.row.index];
                if (!img) return;
                var maxW = d.cell.width - 4, maxH = d.cell.height - 4;
                var iw = Math.min(maxW, maxH * img.ratio), ih = iw / img.ratio;
                doc.addImage(img.url, "PNG", d.cell.x + (d.cell.width - iw) / 2, d.cell.y + (d.cell.height - ih) / 2, iw, ih);
            }
        });

        /* --- tanda tangan --- */
        var y = doc.lastAutoTable.finalY + 10;
        if (y + 36 > H - 15) { doc.addPage(); y = 26; }
        var bw = 62, x2 = W - M - bw, x1 = x2 - bw - 24;
        [[x1, "Dibuat oleh,", u.name || "", u.role], [x2, "Mengetahui,", "", ""]].forEach(function (b) {
            var cx = b[0] + bw / 2;
            color("setTextColor", INK);
            doc.setFont("helvetica", "normal"); doc.setFontSize(9);
            doc.text(b[1], cx, y, { align: "center" });
            doc.setDrawColor(100, 116, 139); doc.setLineWidth(0.3);
            doc.line(b[0], y + 23, b[0] + bw, y + 23);
            doc.setFont("helvetica", "bold");
            doc.text(b[2] || " ", cx, y + 21, { align: "center" });
            doc.setFont("helvetica", "normal"); doc.setFontSize(8);
            color("setTextColor", MUTED);
            doc.text(b[3] || "Nama & tanda tangan", cx, y + 27.5, { align: "center" });
        });

        /* --- kop ringkas halaman lanjutan + footer semua halaman --- */
        var total = doc.internal.getNumberOfPages();
        for (var p = 1; p <= total; p++) {
            doc.setPage(p);
            if (p > 1) {
                color("setFillColor", BRAND);
                doc.rect(0, 0, W, 12, "F");
                doc.setTextColor(255);
                doc.setFont("helvetica", "bold"); doc.setFontSize(10);
                doc.text(TITLE, M, 8);
                doc.setFont("helvetica", "normal"); doc.setFontSize(8);
                doc.text("Tanggal cetak: " + longDate(now), W - M, 8, { align: "right" });
            }
            doc.setDrawColor(226, 232, 240); doc.setLineWidth(0.3);
            doc.line(M, H - 10, W - M, H - 10);
            color("setTextColor", MUTED);
            doc.setFont("helvetica", "normal"); doc.setFontSize(7.5);
            doc.text("SIMDOTEK - Laporan Stok Barang", M, H - 5.5);
            doc.text("Halaman " + p + " dari " + total, W - M, H - 5.5, { align: "right" });
        }

        doc.save("laporan-stok-barang_" + stamp() + ".pdf");
    }

    /* =====================================================
       EXCEL
    ===================================================== */
    function argb(c) { return "FF" + c.map(function (v) { return pad(v.toString(16)).toUpperCase(); }).join(""); }
    function fill(hex) { return { type: "pattern", pattern: "solid", fgColor: { argb: hex } }; }

    function excel(list) {
        var X = w.ExcelJS;
        if (!X) throw new Error("Library Excel belum termuat. Periksa koneksi internet lalu muat ulang halaman.");

        var u = userInfo(), now = new Date(), s = summary(list);
        var HR = 8;   // baris judul kolom tabel

        var wb = new X.Workbook();
        wb.creator = "SIMDOTEK";
        wb.created = now;

        var ws = wb.addWorksheet("Stok Barang", {
            views: [{ state: "frozen", ySplit: HR }],
            pageSetup: {
                paperSize: 9, orientation: "landscape", fitToPage: true, fitToWidth: 1, fitToHeight: 0,
                printTitlesRow: HR + ":" + HR,
                margins: { left: 0.4, right: 0.4, top: 0.5, bottom: 0.6, header: 0.3, footer: 0.3 }
            },
            headerFooter: { oddFooter: "&L&8SIMDOTEK - Laporan Stok Barang&R&8Halaman &P dari &N" }
        });

        var COLS = [
            ["No", 6], ["Barcode", 28], ["Kode Barang", 18], ["Nama Barang", 38], ["Satuan", 9], ["Stok", 11],
            ["Total Masuk", 13], ["Jml Transaksi Masuk", 13], ["Total Keluar", 13], ["Jml Transaksi Keluar", 13],
            ["Terakhir Masuk", 19], ["Terakhir Keluar", 19], ["Status", 11]
        ];
        ws.columns = COLS.map(function (c) { return { width: c[1] }; });

        var WHITE = { argb: "FFFFFFFF" };
        var line = { style: "thin", color: { argb: "FFE2E8F0" } };
        var box = { top: line, left: line, bottom: line, right: line };

        /* --- kop --- */
        function band(row, text, font, bg, height) {
            ws.mergeCells("A" + row + ":M" + row);
            var c = ws.getCell("A" + row);
            c.value = text; c.font = font; c.fill = fill(bg);
            c.alignment = { vertical: "middle", horizontal: "left", indent: 1 };
            ws.getRow(row).height = height;
        }
        band(1, TITLE, { bold: true, size: 16, color: WHITE }, argb(BRAND), 32);
        band(2, SUBTITLE, { size: 10, color: WHITE }, argb(BRAND_DARK), 18);
        band(3, "Tanggal cetak: " + longDate(now) + "      Dicetak oleh: " + printedBy(u),
            { size: 9, italic: true, color: { argb: argb(MUTED) } }, "FFF8FAFC", 18);

        /* --- kartu ringkasan (baris 5 label, baris 6 angka) --- */
        var cards = [
            ["A", "C", "Jumlah Jenis Barang",    s.items, BRAND],
            ["D", "D", "Barang Stok Habis",      s.empty, s.empty ? RED : INK],
            ["E", "H", "Total Transaksi Masuk",  s.inN,   GREEN],
            ["I", "M", "Total Transaksi Keluar", s.outN,  RED]
        ];
        cards.forEach(function (c) {
            var accent = { style: "thick", color: { argb: argb(c[4]) } };
            var edge = { style: "thin", color: { argb: "FFD3E4FA" } };
            ws.mergeCells(c[0] + "5:" + c[1] + "5");
            ws.mergeCells(c[0] + "6:" + c[1] + "6");
            var lb = ws.getCell(c[0] + "5"), vl = ws.getCell(c[0] + "6");
            lb.value = c[2].toUpperCase();
            lb.font = { bold: true, size: 8, color: { argb: argb(MUTED) } };
            vl.value = c[3];
            vl.numFmt = "#,##0";
            vl.font = { bold: true, size: 16, color: { argb: argb(c[4]) } };
            [lb, vl].forEach(function (cell) {
                cell.fill = fill("FFF4F8FD");
                cell.alignment = { vertical: "middle", horizontal: "left", indent: 1 };
            });
            lb.border = { top: edge, left: accent, right: edge };
            vl.border = { bottom: edge, left: accent, right: edge };
        });
        ws.getRow(5).height = 18;
        ws.getRow(6).height = 28;

        /* --- judul kolom --- */
        var hr = ws.getRow(HR);
        hr.height = 32;
        COLS.forEach(function (c, i) {
            var cell = hr.getCell(i + 1);
            cell.value = c[0];
            cell.font = { bold: true, size: 10, color: WHITE };
            cell.fill = fill(argb(BRAND));
            cell.alignment = { horizontal: "center", vertical: "middle", wrapText: true };
            cell.border = { top: line, bottom: line, left: { style: "thin", color: { argb: "FF3B82D6" } }, right: { style: "thin", color: { argb: "FF3B82D6" } } };
        });

        /* --- isi --- */
        var qtyFmt = function (v) { return Number(v) % 1 === 0 ? '#,##0;-#,##0;"-"' : '#,##0.00;-#,##0.00;"-"'; };

        list.forEach(function (it, i) {
            var r = HR + 1 + i, row = ws.getRow(r), empty = isEmpty(it);
            var vals = [
                i + 1, "", it.code, it.name, it.unit, Number(it.stock) || 0,
                Number(it.in_qty) || 0, Number(it.in_n) || 0, Number(it.out_qty) || 0, Number(it.out_n) || 0,
                longDate(it.last_in), longDate(it.last_out), empty ? "HABIS" : "Tersedia"
            ];
            row.height = 44;

            vals.forEach(function (v, ci) {
                var cell = row.getCell(ci + 1);
                cell.value = v;
                cell.border = box;
                cell.font = { size: 10, color: { argb: "FF1E293B" } };
                cell.alignment = { vertical: "middle", horizontal: "left", wrapText: ci === 3 };
                if (i % 2 === 1) cell.fill = fill("FFF8FAFC");
            });

            row.getCell(1).alignment = { vertical: "middle", horizontal: "center" };
            row.getCell(1).font = { size: 9, color: { argb: argb(MUTED) } };
            row.getCell(3).font = { size: 10, bold: true, color: { argb: argb(INK) } };
            row.getCell(5).alignment = { vertical: "middle", horizontal: "center" };

            [6, 7, 9].forEach(function (ci) {
                row.getCell(ci).numFmt = qtyFmt(row.getCell(ci).value);
                row.getCell(ci).alignment = { vertical: "middle", horizontal: "right" };
            });
            [8, 10].forEach(function (ci) {
                row.getCell(ci).numFmt = '#,##0;-#,##0;"-"';
                row.getCell(ci).alignment = { vertical: "middle", horizontal: "center" };
            });
            [11, 12].forEach(function (ci) {
                row.getCell(ci).alignment = { vertical: "middle", horizontal: "center" };
                if (row.getCell(ci).value === "-") row.getCell(ci).font = { size: 10, color: { argb: argb(FAINT) } };
            });

            row.getCell(6).font = { size: 11, bold: true, color: { argb: argb(empty ? RED : INK) } };
            if (empty) row.getCell(6).fill = fill("FFFEF2F2");
            row.getCell(7).font = { size: 10, bold: true, color: { argb: argb(it.in_n ? GREEN : FAINT) } };
            row.getCell(9).font = { size: 10, bold: true, color: { argb: argb(it.out_n ? RED : FAINT) } };

            var st = row.getCell(13);
            st.font = { size: 9, bold: true, color: { argb: argb(empty ? RED : GREEN) } };
            st.fill = fill(empty ? "FFFEE2E2" : "FFDCFCE7");
            st.alignment = { vertical: "middle", horizontal: "center" };

            var img = barcodePng(it.code);
            if (img) {
                var ih = 44, iw = Math.min(185, ih * img.ratio);
                ws.addImage(wb.addImage({ base64: img.url, extension: "png" }), {
                    tl: { col: 1.04, row: r - 1 + 0.12 },
                    ext: { width: iw, height: ih },
                    editAs: "oneCell"
                });
            }
        });

        ws.autoFilter = { from: { row: HR, column: 1 }, to: { row: HR + list.length, column: COLS.length } };

        return wb.xlsx.writeBuffer().then(function (buf) {
            var blob = new Blob([buf], { type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" });
            var a = document.createElement("a");
            a.href = URL.createObjectURL(blob);
            a.download = "laporan-stok-barang_" + stamp() + ".xlsx";
            document.body.appendChild(a);
            a.click();
            setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
        });
    }

    /* =====================================================
       RUN — ambil SEMUA barang (tidak terpengaruh kolom cari) lalu cetak
    ===================================================== */
    function run(kind, btn, opt) {
        if (btn.disabled) return;
        var label = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Menyiapkan...';

        Promise.resolve()
            .then(function () { return opt.fetchItems(); })
            .then(function (res) {
                if (!res || !res.success) throw new Error((res && res.message) || "Gagal memuat barang.");
                var list = res.data || [];
                if (!list.length) throw new Error("Belum ada barang untuk dicetak.");
                return kind === "pdf" ? pdf(list) : excel(list);
            })
            .then(function () {
                opt.toast(kind === "pdf" ? "File PDF laporan stok berhasil dibuat." : "File Excel laporan stok berhasil dibuat.", "ok");
            })
            .catch(function (e) {
                opt.toast((e && e.message) || "Gagal membuat file.", "bad");
            })
            .then(function () {
                btn.disabled = false;
                btn.innerHTML = label;
            });
    }

    w.StockExport = { run: run };

})(window);
