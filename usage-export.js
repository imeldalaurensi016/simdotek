/* =====================================================
   EXPORT EXCEL "PEMAKAIAN BARANG" BERGAYA (ExcelJS)
   Dipakai Detail Project PPIC & Warehouse (tombol Export Excel).
   - Sheet "Ringkasan"        : total keluar per barang
   - Sheet "Detail Transaksi" : setiap pengambilan barang
   Kepala laporan (logo + judul + info project), header tabel biru,
   baris belang, garis tipis, filter, baris judul dibekukan & siap cetak.
   trdExportUsageExcel(...) mengembalikan false kalau ExcelJS tidak termuat
   (halaman lalu memakai export lama sebagai cadangan).
===================================================== */
(function (w) {
  var C = {
    navy: "FF001B48", blue: "FF023E8A", blue2: "FF0466C8",
    soft: "FFE8F1FD", zebra: "FFF5F9FE", line: "FFD5E0EC",
    text: "FF1E293B", muted: "FF64748B", white: "FFFFFFFF", green: "FF05854E"
  };
  var thin = { style: "thin", color: { argb: C.line } };
  var BORDER = { top: thin, left: thin, bottom: thin, right: thin };

  function fill(argb) { return { type: "pattern", pattern: "solid", fgColor: { argb: argb } }; }
  function colName(n) { var s = ""; while (n > 0) { var m = (n - 1) % 26; s = String.fromCharCode(65 + m) + s; n = Math.floor((n - 1) / 26); } return s; }
  function qtyFmt(v) { return Number.isInteger(Number(v)) ? "#,##0" : "#,##0.00"; }

  async function logoDataUrl() {
    try {
      var r = await fetch("logo-menu.png", { credentials: "same-origin" });
      if (!r.ok) return null;
      var b = await r.blob();
      return await new Promise(function (res) {
        var fr = new FileReader();
        fr.onload = function () { res(fr.result); };
        fr.onerror = function () { res(null); };
        fr.readAsDataURL(b);
      });
    } catch (e) { return null; }
  }

  /* Kepala laporan: judul, sub judul, info project. Mengembalikan nomor baris header tabel. */
  function header(ws, wb, logoId, nCols, title, info) {
    var last = colName(nCols);

    ws.mergeCells("A1:" + last + "1");
    var t = ws.getCell("A1");
    t.value = title;
    t.font = { name: "Calibri", size: 16, bold: true, color: { argb: C.white } };
    t.alignment = { vertical: "middle", horizontal: "center" };
    t.fill = fill(C.blue);
    ws.getRow(1).height = 34;

    ws.mergeCells("A2:" + last + "2");
    var s = ws.getCell("A2");
    s.value = "PT Tri Ratna Diesel Indonesia  •  SIMDOTEK";
    s.font = { name: "Calibri", size: 10, color: { argb: C.white } };
    s.alignment = { vertical: "middle", horizontal: "center" };
    s.fill = fill(C.blue2);
    ws.getRow(2).height = 18;

    if (logoId != null) {
      ws.addImage(logoId, { tl: { col: 0.15, row: 0.15 }, ext: { width: 44, height: 44 } });
    }

    var r = 4;
    info.forEach(function (it) {
      ws.mergeCells("A" + r + ":B" + r);
      ws.mergeCells("C" + r + ":" + last + r);
      var l = ws.getCell("A" + r), v = ws.getCell("C" + r);
      l.value = it[0];
      l.font = { bold: true, size: 10, color: { argb: C.blue } };
      l.fill = fill(C.soft);
      v.value = it[1] || "-";
      v.font = { size: 10, color: { argb: C.text } };
      [l, v].forEach(function (c) { c.border = BORDER; c.alignment = { vertical: "middle", indent: 1 }; });
      ws.getRow(r).height = 18;
      r++;
    });
    return r + 1;   // satu baris kosong sebelum tabel
  }

  /* Tabel: header biru, baris belang, garis tipis, filter, beku di bawah header. */
  function table(ws, startRow, cols, data) {
    var hr = ws.getRow(startRow);
    cols.forEach(function (c, i) {
      var cell = hr.getCell(i + 1);
      cell.value = c.title;
      cell.font = { bold: true, size: 10.5, color: { argb: C.white } };
      cell.fill = fill(C.blue2);
      cell.border = BORDER;
      cell.alignment = { vertical: "middle", horizontal: "center", wrapText: true };
    });
    hr.height = 24;

    data.forEach(function (vals, idx) {
      var row = ws.getRow(startRow + 1 + idx);
      vals.forEach(function (v, i) {
        var cell = row.getCell(i + 1), c = cols[i];
        cell.value = v;
        cell.border = BORDER;
        cell.font = { size: 10, color: { argb: c.color || C.text }, bold: !!c.bold };
        cell.alignment = { vertical: "middle", horizontal: c.align || "left", indent: c.align ? 0 : 1, wrapText: !!c.wrap };
        if (c.qty) cell.numFmt = qtyFmt(v);
        if (idx % 2 === 1) cell.fill = fill(C.zebra);
      });
      row.height = 19;
    });

    ws.autoFilter = { from: { row: startRow, column: 1 }, to: { row: startRow, column: cols.length } };
    ws.views = [{ state: "frozen", ySplit: startRow }];
    ws.pageSetup = { orientation: "landscape", fitToPage: true, fitToWidth: 1, fitToHeight: 0, paperSize: 9,
                     margins: { left: 0.4, right: 0.4, top: 0.5, bottom: 0.5, header: 0.2, footer: 0.2 } };
    ws.pageSetup.printTitlesRow = startRow + ":" + startRow;
    ws.headerFooter = { oddFooter: "&L&8SIMDOTEK • Pemakaian Barang&R&8Halaman &P dari &N" };
    return startRow + data.length;   // baris data terakhir
  }

  /**
   * o = { project:{po_number, project_name, customer_name}, summary:[{code,name,qty,unit,last}],
   *       rows:[{created_at,code,name,qty,unit,user_name}], nowText, fname, stamp:function }
   */
  w.trdExportUsageExcel = async function (o) {
    if (typeof w.ExcelJS === "undefined") return false;
    var p = o.project || {}, stamp = o.stamp || function (v) { return v; };

    var wb = new w.ExcelJS.Workbook();
    wb.creator = "SIMDOTEK";
    wb.created = new Date();

    var logo = await logoDataUrl(), logoId = null;
    if (logo) { try { logoId = wb.addImage({ base64: logo, extension: "png" }); } catch (e) { logoId = null; } }

    var info = [
      ["Nomor PO", p.po_number],
      ["Nama Project", p.project_name],
      ["Customer", p.customer_name],
      ["Diexport", o.nowText]
    ];

    /* ---- Sheet 1: Ringkasan ---- */
    var ws1 = wb.addWorksheet("Ringkasan", { properties: { tabColor: { argb: C.blue2 } } });
    ws1.columns = [{ width: 6 }, { width: 18 }, { width: 40 }, { width: 13 }, { width: 11 }, { width: 19 }];
    var start1 = header(ws1, wb, logoId, 6, "LAPORAN PEMAKAIAN BARANG", info);
    var cols1 = [
      { title: "No", align: "center" },
      { title: "Kode Barang" },
      { title: "Nama Barang", wrap: true },
      { title: "Jumlah", align: "right", qty: true, bold: true, color: C.green },
      { title: "Satuan", align: "center" },
      { title: "Update Terakhir", align: "center" }
    ];
    var end1 = table(ws1, start1, cols1, o.summary.map(function (r, i) {
      return [i + 1, r.code, r.name, Number(r.qty), r.unit, stamp(r.last)];
    }));

    var tr = ws1.getRow(end1 + 1);
    ws1.mergeCells("A" + (end1 + 1) + ":C" + (end1 + 1));
    tr.getCell(1).value = "Total jenis barang";
    tr.getCell(4).value = o.summary.length;
    tr.getCell(5).value = "jenis";
    for (var i = 1; i <= 6; i++) {
      var c = tr.getCell(i);
      c.font = { bold: true, size: 10.5, color: { argb: C.blue } };
      c.fill = fill(C.soft);
      c.border = BORDER;
      c.alignment = { vertical: "middle", horizontal: i === 1 ? "right" : (i === 4 ? "right" : "center"), indent: i === 1 ? 1 : 0 };
    }
    tr.height = 21;

    /* ---- Sheet 2: Detail Transaksi ---- */
    var ws2 = wb.addWorksheet("Detail Transaksi", { properties: { tabColor: { argb: C.blue } } });
    ws2.columns = [{ width: 6 }, { width: 18 }, { width: 18 }, { width: 40 }, { width: 13 }, { width: 11 }, { width: 22 }];
    var start2 = header(ws2, wb, logoId, 7, "DETAIL PENGAMBILAN BARANG", info.concat([["Jumlah transaksi", String(o.rows.length)]]));
    table(ws2, start2, [
      { title: "No", align: "center" },
      { title: "Tanggal & Waktu", align: "center" },
      { title: "Kode Barang" },
      { title: "Nama Barang", wrap: true },
      { title: "Jumlah", align: "right", qty: true, bold: true, color: C.green },
      { title: "Satuan", align: "center" },
      { title: "Dicatat Oleh" }
    ], o.rows.map(function (r, i) {
      return [i + 1, stamp(r.created_at), r.code, r.name, Number(r.qty), r.unit, r.user_name || "-"];
    }));

    var buf = await wb.xlsx.writeBuffer();
    var blob = new Blob([buf], { type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" });
    var a = document.createElement("a");
    a.href = URL.createObjectURL(blob);
    a.download = o.fname + ".xlsx";
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(function () { URL.revokeObjectURL(a.href); }, 2000);
    return true;
  };
})(window);
