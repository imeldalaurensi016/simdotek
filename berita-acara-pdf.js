/**
 * BAPDF — pembuat PDF "FORM PERMINTAAN" (Berita Acara / Berita Acara Khusus / Surat Pernyataan).
 * Mengikuti form asli PT Tri Ratna Diesel Indonesia: halaman 1 isi permintaan,
 * halaman 2 tanda tangan + catatan. Tanda tangan dilakukan manual di kertas.
 *
 * Butuh jsPDF + jspdf-autotable.
 *   var doc = await BAPDF.make(data);   // data = berita_acara/API.php?action=detail
 *   doc.save("nama.pdf")  |  window.open(doc.output("bloburl"))
 */
(function (w) {
  "use strict";

  var COMPANY = "PT TRI RATNA DIESEL";
  var ADDRESS = ["Jl. Raya Bambe KM 19.3 Driyorejo", "Gresik 61177 INDONESIA", "Phone : +62 31 750 8550   Fax. : +62 31 750 8551"];
  var WEBSITE = "www.triratnadiesel.co.id";
  var JENIS = [
    ["BA", "BERITA ACARA", "(BA)"],
    ["BAK", "BERITA ACARA KHUSUS", "(BAK)"],
    ["SP", "SURAT PERNYATAAN", "(SP)"]
  ];
  var NOTES = [
    ["BERITA ACARA (BA)", "PENAMBAHAN DAN PENGURANGAN KOMPONEN MATERIAL DARI DESIGN"],
    ["BERITA ACARA KHUSUS (BAK)", "PERUBAHAN DESIGN DARI RUTAN, PERUBAHAN KOMPONEN MATERIAL DARI DESIGN DENGAN PRODUKSI, PEMAKAIAN KOMPONEN MATERIAL UNTUK LAIN PROJECT"],
    ["SURAT PERNYATAAN (SP)", "BARANG TIBA DAN TELAH DIKIRIM DENGAN ADANYA BUKTI SURAT JALAN NAMUN MASIH TERDAPAT KEKURANGAN PEMAKAIAN DI PRODUKSI"]
  ];
  /* 7 penanda tangan (halaman 2): [jabatan, nama]. Nama tetap sesuai form asli;
     null = Requestor, diisi per form (kosong -> garis untuk ditulis tangan). Baris = kelompok, 3 kolom. */
  var SIGNERS = [
    [["Production Planning and Control (PPC)", "Rahadimas Giyan S"], null, ["Requestor", null]],
    [["Deputi Manager", "Sugito"], null, ["Manager Engineering", "Gede Gowinda"]],
    [["General Manager Manufacture", "Nur Aji"], ["Direktur Utama", "Ronny Tengker"], ["Direktur FAT", "Sri Rahayu"]]
  ];

  var HARI  = ["Minggu", "Senin", "Selasa", "Rabu", "Kamis", "Jumat", "Sabtu"];
  var BULAN = ["Januari", "Februari", "Maret", "April", "Mei", "Juni", "Juli", "Agustus", "September", "Oktober", "November", "Desember"];

  function pad2(n) { return String(n).padStart(2, "0"); }
  function toDate(v) { var p = String(v || "").split("-"); return p.length === 3 ? new Date(+p[0], +p[1] - 1, +p[2]) : new Date(); }
  function tglPanjang(v) { var d = toDate(v); return pad2(d.getDate()) + " " + BULAN[d.getMonth()] + " " + d.getFullYear(); }
  function hari(v) { return HARI[toDate(v).getDay()]; }

  // font standar jsPDF: ganti tanda baca "pintar" ke ASCII
  function t(s) {
    return String(s == null ? "" : s)
      .replace(/[‘’]/g, "'").replace(/[“”]/g, '"')
      .replace(/[–—]/g, "-").replace(/→/g, "->").replace(/•/g, "-").replace(/ /g, " ")
      .replace(/[^\x09\x0A\x0D\x20-\x7E¡-ÿ]/g, "?");
  }

  /* Logo: hanya bagian simbol (tulisan perusahaan ditulis di samping, seperti kop asli) */
  function loadSymbol(src, cropTop) {
    return new Promise(function (resolve) {
      var im = new Image();
      im.onload = function () {
        try {
          var sh = Math.round(im.naturalHeight * cropTop), sw = im.naturalWidth;
          var sc = Math.min(1, 360 / Math.max(sw, sh));
          var c = document.createElement("canvas"); c.width = Math.round(sw * sc); c.height = Math.round(sh * sc);
          c.getContext("2d").drawImage(im, 0, 0, sw, sh, 0, 0, c.width, c.height);
          resolve({ data: c.toDataURL("image/png"), w: c.width, h: c.height });
        } catch (e) { resolve(null); }
      };
      im.onerror = function () { resolve(null); };
      im.src = src;
    });
  }

  async function make(d) {
    if (!w.jspdf || !w.jspdf.jsPDF) throw new Error("Library PDF belum termuat. Periksa koneksi internet lalu muat ulang halaman.");
    d = d || {};
    // kop & kaki surat resmi bersama (kop-surat.js); tanpa file itu pakai kop sederhana di bawah
    var K = w.KOPSURAT, kopImg = K ? await K.load() : null;
    var logo = K ? null : await loadSymbol("logo-triratna-pdf.png", 0.78);

    var doc = new w.jspdf.jsPDF({ unit: "mm", format: "a4" });
    if (typeof doc.autoTable !== "function") throw new Error("Library tabel PDF belum termuat. Periksa koneksi internet lalu muat ulang halaman.");
    var ML = 18, MR = 192, W = MR - ML, CX = 105;
    doc.setTextColor(0); doc.setDrawColor(0); doc.setLineWidth(0.25);

    function kop() {
      if (K) { K.header(doc, kopImg); return; }
      var tx = ML;
      if (logo) {   // simbol di kiri; kalau gambar gagal dimuat, nama perusahaan tetap tertulis
        var lh = 19, lw = lh * logo.w / logo.h;
        doc.addImage(logo.data, "PNG", ML, 9, lw, lh);
        tx = ML + lw + 3;
      }
      doc.setFont("helvetica", "bold"); doc.setFontSize(19); doc.setTextColor(46, 49, 146);
      doc.text(COMPANY, tx, 20);
      var tw = doc.getTextWidth(COMPANY);
      doc.setFont("helvetica", "normal"); doc.setFontSize(8); doc.setTextColor(60);
      doc.text("I N D O N E S I A", tx + tw / 2, 25, { align: "center", charSpace: 0.6 });
      doc.setFont("helvetica", "normal"); doc.setFontSize(7); doc.setTextColor(90);
      ADDRESS.forEach(function (l, i) { doc.text(l, MR, 13 + i * 3.4, { align: "right" }); });
      doc.setTextColor(0);
    }
    function footer() {
      if (K) { K.footer(doc, kopImg); return; }
      doc.setFillColor(232, 234, 238);
      doc.roundedRect(ML - 3, 281, W + 6, 9, 2, 2, "F");
      doc.setFont("helvetica", "normal"); doc.setFontSize(7.5); doc.setTextColor(70);
      doc.text(WEBSITE, MR, 286.8, { align: "right" });
      doc.setTextColor(0);
    }

    /* ================= HALAMAN 1 ================= */
    kop();
    var y = 42;
    doc.setFont("helvetica", "bold"); doc.setFontSize(14);
    doc.text("FORM PERMINTAAN", CX, y, { align: "center" });
    var tw0 = doc.getTextWidth("FORM PERMINTAAN");
    doc.setLineWidth(0.4); doc.line(CX - tw0 / 2, y + 1.2, CX + tw0 / 2, y + 1.2); doc.setLineWidth(0.25);
    doc.setFont("helvetica", "normal"); doc.setFontSize(8.5);
    doc.text(t(d.doc_no || ""), CX, y + 5.5, { align: "center" });

    y = 62;
    doc.setFontSize(10);
    doc.text("Hal", ML, y); doc.text(":", ML + 12, y);
    doc.setFont("helvetica", "bold");
    doc.text(doc.splitTextToSize(t(String(d.hal || "").toUpperCase()), W - 16), ML + 16, y);

    /* pilihan BA / BAK / SP */
    y = 76;
    var cols = [ML + 22, CX, MR - 22];
    JENIS.forEach(function (j, i) {
      var cx = cols[i], on = d.jenis === j[0];
      doc.setLineWidth(0.3); doc.rect(cx - 2.5, y - 6.5, 5, 5);
      if (on) {   // tanda centang
        doc.setLineWidth(0.6);
        doc.line(cx - 1.6, y - 4.2, cx - 0.4, y - 2.6); doc.line(cx - 0.4, y - 2.6, cx + 1.9, y - 6);
        doc.setLineWidth(0.25);
      }
      doc.setFont("helvetica", on ? "bold" : "normal"); doc.setFontSize(9);
      doc.text(j[1], cx, y + 2.5, { align: "center" });
      doc.text(j[2], cx, y + 7, { align: "center" });
    });

    y = 95;
    doc.setFont("helvetica", "normal"); doc.setFontSize(9.5);
    doc.text(t("Pada hari ini " + hari(d.tanggal) + ", Tanggal " + tglPanjang(d.tanggal) + " telah dibuat:"), ML + 8, y);

    y += 8;
    function field(label, val) {
      doc.setFont("helvetica", "normal"); doc.setFontSize(9.5);
      doc.text(label, ML, y); doc.text(":", ML + 28, y);
      var lines = doc.splitTextToSize(t(val || "-"), W - 32);
      doc.text(lines, ML + 32, y);
      y += Math.max(1, lines.length) * 4.6 + 2;
    }
    field("Nama Project", d.nama_project);
    field("Section", d.section_name);

    y += 2;
    doc.setFont("helvetica", "bold"); doc.setFontSize(9.5);
    doc.text("Alasan", ML, y);
    doc.line(ML, y + 0.8, ML + doc.getTextWidth("Alasan"), y + 0.8);
    doc.text(":", ML + 28, y);
    var al = doc.splitTextToSize(t(String(d.alasan || "").toUpperCase()), W - 32);
    doc.text(al, ML + 32, y);
    y += Math.max(1, al.length) * 4.6 + 3;

    /* tabel material: sebanyak baris yang dibuat di form (baris kosong untuk ditulis tangan), minimal 8 seperti form asli */
    // KETERANGAN = satu kotak memanjang untuk semua baris (seperti form asli), isinya gabungan keterangan tiap baris
    var items = d.items || [];
    var ket = items.map(function (it) { return t(it.keterangan).trim(); }).filter(Boolean).join("\n");
    var rowsWanted = Math.max(8, Number(d.baris) || 0, items.length);
    var body = [];
    for (var r = 0; r < rowsWanted; r++) {
      var it = items[r] || {};
      var row = [t(it.sebelum || ""), t(it.perubahan || "")];
      if (r === 0) row.push({ content: ket, rowSpan: rowsWanted, styles: { halign: "left", valign: "top", cellPadding: 3 } });
      body.push(row);
    }
    doc.autoTable({
      startY: y,
      margin: { left: ML, right: 210 - MR, top: 36, bottom: 20 },   // top: ruang kop di halaman lanjutan
      theme: "grid",
      head: [["MATERIAL SEBELUMNYA", "PENAMBAHAN / PERUBAHAN / PENGGANTIAN & PENAMBAHAN KESALAHAN PEMOTONGAN", "KETERANGAN"]],
      body: body,
      styles: { font: "helvetica", fontSize: 8.5, textColor: 0, lineColor: 0, lineWidth: 0.25, cellPadding: 2, valign: "middle", halign: "center", minCellHeight: 7 },
      headStyles: { fillColor: [255, 255, 255], textColor: 0, fontStyle: "normal", fontSize: 7.5, halign: "center" },
      columnStyles: { 0: { cellWidth: W * 0.35 }, 1: { cellWidth: W * 0.35 }, 2: { cellWidth: W * 0.30, halign: "left" } },
      didDrawPage: function (data) { if (data.pageNumber > 1) kop(); }   // halaman 1 sudah punya kop
    });
    y = doc.lastAutoTable.finalY + 6;

    /* kalimat penutup: tiap paragraf rata kiri-kanan (justify), baris pertama menjorok seperti surat resmi */
    doc.setFont("helvetica", "normal"); doc.setFontSize(9.5);
    var LH2 = 4.8, IND = 10;
    // jsPDF tidak meratakan baris terakhir sebuah blok, jadi tiap baris diratakan manual: spasi antar kata dilebarkan
    function justify(line, x, yy, width) {
      var words = line.split(/\s+/).filter(Boolean);
      if (words.length < 2) { doc.text(line, x, yy); return; }
      var used = words.reduce(function (s, wd) { return s + doc.getTextWidth(wd); }, 0);
      var gap = (width - used) / (words.length - 1), cx = x;
      words.forEach(function (wd) { doc.text(wd, cx, yy); cx += doc.getTextWidth(wd) + gap; });
    }
    String(t(d.penutup || "")).split(/\r?\n/).forEach(function (p) {
      p = p.trim();
      if (!p) { y += 2; return; }
      // baris pertama lebih pendek (menjorok), sisanya selebar halaman
      var first = doc.splitTextToSize(p, W - IND)[0];
      var rest = p.slice(first.length).trim();
      var restLines = rest ? doc.splitTextToSize(rest, W) : [];
      var n = 1 + restLines.length;
      if (y + n * LH2 > 276) { doc.addPage(); kop(); y = 42; }
      if (restLines.length) justify(first, ML + IND, y, W - IND); else doc.text(first, ML + IND, y);
      restLines.forEach(function (ln, i) {
        if (i === restLines.length - 1) doc.text(ln, ML, y + (i + 1) * LH2);   // baris terakhir paragraf tetap rata kiri
        else justify(ln, ML, y + (i + 1) * LH2, W);
      });
      y += n * LH2 + 2.5;
    });

    /* ================= HALAMAN 2: TANDA TANGAN + CATATAN ================= */
    doc.addPage(); kop();
    y = 42;
    doc.setFont("helvetica", "normal"); doc.setFontSize(9.5);
    doc.text(t((d.kota || "Gresik") + ", " + tglPanjang(d.tanggal)), MR, y, { align: "right" });

    /* 7 penanda tangan, 3 kolom x 3 kelompok (susunan sesuai form asli), TANPA kotak/garis tabel.
       Setiap kelompok: jabatan | ruang tanda tangan | nama. Nama tetap, kecuali Requestor. */
    y = 50;
    var cw = W / 3, hJab = 7, hTtd = 24, hNama = 7;
    doc.setLineWidth(0.3); doc.setDrawColor(0);
    SIGNERS.forEach(function (grp) {
      var gy = y;
      grp.forEach(function (s, i) {
        if (!s) return;   // kolom tengah kosong
        var cx = ML + cw * i + cw / 2;
        // jabatan selalu satu baris di dalam kotaknya: huruf mengecil bila terlalu panjang
        doc.setFont("helvetica", "bold");
        var fs = 8.5;
        doc.setFontSize(fs);
        while (fs > 6 && doc.getTextWidth(s[0]) > cw - 4) { fs -= 0.25; doc.setFontSize(fs); }
        doc.text(s[0], cx, gy + 4.8, { align: "center" });
        var nama = s[1] === null ? t((d.signers && d.signers.requestor) || "") : s[1];
        doc.setFont("helvetica", "normal"); doc.setFontSize(8.5);
        var ny = gy + hJab + hTtd + 4.8;
        if (nama) {
          doc.text("Nama: " + nama, cx, ny, { align: "center" });
        } else {   // Requestor belum diisi: garis untuk ditulis tangan
          doc.text("Nama :", cx - 22, ny);
          doc.line(cx - 12, ny + 0.6, cx + 24, ny + 0.6);
        }
      });
      y += hJab + hTtd + hNama + 9;   // jarak antar kelompok (tanpa garis tabel, supaya tidak mepet)
    });
    y -= 9;

    /* NOTE */
    y += 10;
    doc.setFont("helvetica", "bold"); doc.setFontSize(9);
    doc.text("NOTE :", ML, y); doc.line(ML, y + 0.8, ML + doc.getTextWidth("NOTE :"), y + 0.8);
    y += 7;
    doc.setFontSize(8.5);
    NOTES.forEach(function (n) {
      doc.setFont("helvetica", "normal");
      doc.text(n[0], ML, y); doc.text(":", ML + 50, y);
      var lines = doc.splitTextToSize(n[1], W - 56);
      doc.text(lines, ML + 56, y);
      y += lines.length * 4.2 + 3;
    });

    /* footer di semua halaman */
    var total = doc.getNumberOfPages();
    for (var p = 1; p <= total; p++) { doc.setPage(p); footer(); }
    return doc;
  }

  w.BAPDF = { make: make, tglPanjang: tglPanjang, hari: hari };
})(window);
