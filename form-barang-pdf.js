/**
 * FPBPDF — pembuat PDF "FORM PERMINTAAN BARANG" (mengikuti form asli FM-PUR-043).
 * Kop berkotak (logo | judul | No. Dok/Rev/Halaman), data form, tabel barang, tanggal permintaan & ETA,
 * kotak tanda tangan 5 kolom (ditandatangani manual). TANPA kertas surat resmi (itu khusus Berita Acara).
 *
 * Butuh jsPDF + jspdf-autotable. kop-surat.js (bila dimuat) hanya dipakai untuk gambar simbol logo.
 *   var doc = await FPBPDF.make(data);   // data = form_barang/API.php?action=detail
 */
(function (w) {
  "use strict";

  var DOK = { no: "FM-PUR-043", rev: "00" };   // nomor dokumen resmi form (kop kanan)
  var SIGN = [
    ["Diminta Oleh,", "REQUESTOR", "Staff"],
    ["Diperiksa Oleh,", "PPC / WAREHOUSE", "Staff"],
    ["Disetujui Oleh,", "*SPV PROD/SPV ENG", "Supervisor"],
    ["Disetujui Oleh,", "DEPT. PROD", "Dept. Manager"],
    ["Diproses Oleh,", "PURCHASING", "Tim Pembelian"]
  ];

  function t(s) {
    return String(s == null ? "" : s)
      .replace(/[‘’]/g, "'").replace(/[“”]/g, '"')
      .replace(/[–—]/g, "-").replace(/→/g, "->").replace(/•/g, "-").replace(/ /g, " ")
      .replace(/[^\x09\x0A\x0D\x20-\x7E¡-ÿ]/g, "?");
  }

  async function make(d) {
    if (!w.jspdf || !w.jspdf.jsPDF) throw new Error("Library PDF belum termuat. Periksa koneksi internet lalu muat ulang halaman.");
    d = d || {};
    var logo = w.KOPSURAT ? (await w.KOPSURAT.load()).symbol : null;   // simbol logo saja
    var TOP = 16, BOTTOM = 282;

    var doc = new w.jspdf.jsPDF({ unit: "mm", format: "a4" });
    if (typeof doc.autoTable !== "function") throw new Error("Library tabel PDF belum termuat. Periksa koneksi internet lalu muat ulang halaman.");
    var ML = 20, W = 170, MR = ML + W;
    doc.setTextColor(0); doc.setDrawColor(0); doc.setLineWidth(0.3);

    /* ---- kop berkotak: logo | judul | No. Dok/Rev/Halaman ---- */
    var y = TOP, HH = 20, c1 = 32, c3 = 40;
    doc.rect(ML, y, W, HH);
    doc.line(ML + c1, y, ML + c1, y + HH);
    doc.line(MR - c3, y, MR - c3, y + HH);
    if (logo) {
      var lh = HH - 4, lw = lh * logo.w / logo.h;
      if (lw > c1 - 4) { lw = c1 - 4; lh = lw * logo.h / logo.w; }
      doc.addImage(logo.data, "PNG", ML + (c1 - lw) / 2, y + (HH - lh) / 2, lw, lh);
    }
    doc.setFont("helvetica", "bold"); doc.setFontSize(12.5);
    doc.text("FORM PERMINTAAN BARANG", ML + c1 + (W - c1 - c3) / 2, y + 7, { align: "center" });
    doc.setFont("helvetica", "normal"); doc.setFontSize(7.5);
    [["No. Dok", DOK.no], ["Rev", DOK.rev], ["Halaman", "1 dari 1"]].forEach(function (m, i) {
      var by = y + 5.5 + i * 5;
      doc.text(m[0], MR - c3 + 2, by); doc.text(":", MR - c3 + 14, by); doc.text(m[1], MR - c3 + 16, by);
    });

    /* ---- data form (2 kolom) ---- */
    y += HH + 8;
    var LX = ML, LC = ML + 30, RX = ML + 96, RC = ML + 124;
    function pair(xLabel, xColon, label, value, opt) {
      opt = opt || {};
      doc.setFont("helvetica", "normal"); doc.setFontSize(9); doc.setTextColor(0);
      doc.text(label, xLabel, y); doc.text(":", xColon, y);
      if (opt.color) doc.setTextColor(opt.color[0], opt.color[1], opt.color[2]);
      var v = t(value || "-");
      var maxW = (xLabel === LX ? RX - LC - 6 : MR - xColon - 3);
      var lines = doc.splitTextToSize(v, maxW);
      doc.text(lines, xColon + 2, y);
      if (opt.underline) { var tw = doc.getTextWidth(lines[0]); doc.setDrawColor(0); doc.line(xColon + 2, y + 0.8, xColon + 2 + tw, y + 0.8); }
      doc.setTextColor(0);
      return lines.length;
    }
    var n1 = Math.max(pair(LX, LC, "No. Surat", d.doc_no), pair(RX, RC, "Kategori", d.kategori, { underline: true }));
    y += 6 + (n1 - 1) * 4;
    var n2 = Math.max(pair(LX, LC, "Departemen", d.departemen), pair(RX, RC, "Status Urgensi", d.urgensi, { color: d.urgensi === "URGENT" ? [220, 38, 38] : [0, 0, 0] }));
    y += 6 + (n2 - 1) * 4;
    var n3 = Math.max(pair(LX, LC, "Nama Project", d.nama_project || "-"), pair(RX, RC, "Tanggal Form", d.tanggal_form));
    y += 6 + (n3 - 1) * 4;

    /* ---- tabel barang: sebanyak baris yang dibuat di form (baris kosong untuk ditulis tangan), minimal 4 ---- */
    var body = (d.items || []).map(function (it, i) { return [(i + 1) + ".", t(it.jumlah), t(it.nama), t(it.spesifikasi), t(it.keterangan)]; });
    var rowsWanted = Math.max(4, Number(d.baris) || 0);
    for (var k = body.length; k < rowsWanted; k++) body.push([(k + 1) + ".", "", "", "", ""]);
    doc.autoTable({
      startY: y,
      margin: { left: ML, right: 210 - MR, top: TOP, bottom: 297 - BOTTOM },
      theme: "grid",
      head: [["No", "Jumlah", "Nama Barang", "Spesifikasi / Tipe", "Keterangan"]],
      body: body,
      styles: { font: "helvetica", fontSize: 8.5, textColor: 0, lineColor: 0, lineWidth: 0.25, cellPadding: 2, valign: "middle", minCellHeight: 7.5 },
      headStyles: { fillColor: [255, 255, 255], textColor: 0, fontStyle: "normal", fontSize: 8, halign: "center" },
      columnStyles: {
        0: { cellWidth: 11, halign: "center" }, 1: { cellWidth: 17, halign: "center" },
        2: { cellWidth: 52 }, 3: { cellWidth: 45 }, 4: { cellWidth: W - 11 - 17 - 52 - 45, halign: "center" }
      }
    });
    y = doc.lastAutoTable.finalY + 9;

    /* ---- tanggal permintaan & ETA ---- */
    doc.setFont("helvetica", "normal"); doc.setFontSize(9);
    doc.text("Tanggal Permintaan", ML, y); doc.text(":", ML + 38, y); doc.text(t(d.tanggal_permintaan || "-"), ML + 40, y);
    y += 6;
    doc.text("ETA Supply (Target)", ML, y); doc.text(":", ML + 38, y); doc.text(t(d.eta_supply || "-"), ML + 40, y);

    /* ---- kotak tanda tangan 5 kolom ---- */
    y += 12;
    if (y + 44 > BOTTOM) { doc.addPage(); y = TOP + 4; }
    var cw = W / SIGN.length, hh = 7, bh = 27;
    doc.setLineWidth(0.3);
    doc.rect(ML, y, W, hh + bh);
    doc.line(ML, y + hh, MR, y + hh);
    SIGN.forEach(function (s, i) {
      var x = ML + cw * i, cx = x + cw / 2;
      if (i > 0) doc.line(x, y, x, y + hh + bh);
      doc.setFont("helvetica", "normal"); doc.setFontSize(8);
      doc.text(s[0], cx, y + 4.8, { align: "center" });
      doc.setFont("helvetica", "bold"); doc.setFontSize(7.5);
      var role = doc.splitTextToSize(s[1], cw - 3);
      var ry = y + hh + bh - 7 - (role.length - 1) * 3.3;
      doc.text(role, cx, ry, { align: "center" });
      var lastW = doc.getTextWidth(role[role.length - 1]);
      doc.line(cx - lastW / 2, ry + (role.length - 1) * 3.3 + 0.8, cx + lastW / 2, ry + (role.length - 1) * 3.3 + 0.8);
      doc.setFont("helvetica", "normal"); doc.setFontSize(7.5);
      doc.text(s[2], cx, y + hh + bh - 2.5, { align: "center" });
    });
    y += hh + bh + 5;
    doc.setFont("helvetica", "italic"); doc.setFontSize(8);
    doc.text("*Coret salah satu", ML, y);

    /* kalau tabel panjang sampai lebih dari 1 halaman: perbarui "Halaman 1 dari N" di kop */
    var total = doc.getNumberOfPages();
    if (total > 1) {
      var hy = TOP + 5.5 + 2 * 5;
      doc.setPage(1); doc.setFont("helvetica", "normal"); doc.setFontSize(7.5); doc.setFillColor(255, 255, 255);
      doc.rect(MR - c3 + 15.5, hy - 2.6, c3 - 16, 3.4, "F");
      doc.text("1 dari " + total, MR - c3 + 16, hy);
    }
    return doc;
  }

  w.FPBPDF = { make: make };
})(window);
