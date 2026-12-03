/**
 * REVPDF - pembuat PDF "FORM REVISI DESIGN PRODUK" + pad tanda tangan.
 * Membutuhkan jsPDF (window.jspdf), sama seperti workorder-pdf.js.
 *
 *   var doc = await REVPDF.make(data);      // data = hasil revisi_desain/API.php?action=detail
 *   doc.save("nama.pdf")  |  window.open(doc.output("bloburl"))
 *
 *   var pad = REVPDF.sigPad(canvasElement); // pad.clear() | pad.isEmpty() | pad.toDataURL()
 *
 * Field tanda tangan yang dibaca:
 *   ttd_pemohon + created_at          -> kolom "Pemohon"
 *   ttd_qc + qc_signed_at             -> "Revisi" slot 1 (QC)
 *   ttd_engineer + engineer_signed_at -> "Revisi" slot 2 (Engineer, boleh kosong)
 */
(function (w) {
  "use strict";

  // Isi kalau perusahaan sudah punya nomor form resmi (kolom kop di kanan atas).
  var FORM_NO = "";
  var NO_REV  = "";

  function pad2(n) { return String(n).padStart(2, "0"); }

  // dd/mm/yyyy h:mm:ss (format tanggal di contoh form)
  function fmtFull(v) {
    var d = (v instanceof Date) ? v : new Date(String(v || "").replace(" ", "T"));
    if (!v || isNaN(d)) return v ? String(v) : "";
    return pad2(d.getDate()) + "/" + pad2(d.getMonth() + 1) + "/" + d.getFullYear() + " " +
      d.getHours() + ":" + pad2(d.getMinutes()) + ":" + pad2(d.getSeconds());
  }
  function fmtDay(v) {
    var d = new Date(String(v || "").replace(" ", "T"));
    if (!v || isNaN(d)) return "";
    return pad2(d.getDate()) + "/" + pad2(d.getMonth() + 1) + "/" + d.getFullYear();
  }

  // font standar jsPDF: ganti tanda baca "pintar" ke ASCII
  function pdfText(s) {
    return String(s == null ? "" : s)
      .replace(/[\u2018\u2019]/g, "'").replace(/[\u201C\u201D]/g, '"')
      .replace(/[\u2013\u2014]/g, "-").replace(/\u2022/g, "-").replace(/\u00A0/g, " ")
      .replace(/[^\x09\x0A\x0D\x20-\x7E\u00A1-\u00FF]/g, "?");
  }

  function loadImage(src, maxPx) {
    return new Promise(function (resolve) {
      if (!src) return resolve(null);
      var im = new Image();
      im.onload = function () {
        try {
          var sc = Math.min(1, maxPx / Math.max(im.naturalWidth, im.naturalHeight));
          var wd = Math.max(1, Math.round(im.naturalWidth * sc)), ht = Math.max(1, Math.round(im.naturalHeight * sc));
          var c = document.createElement("canvas"); c.width = wd; c.height = ht;
          c.getContext("2d").drawImage(im, 0, 0, wd, ht);
          resolve({ data: c.toDataURL("image/png"), w: wd, h: ht });
        } catch (e) { resolve(null); }
      };
      im.onerror = function () { resolve(null); };
      im.src = src;
    });
  }

  async function make(d) {
    if (!w.jspdf || !w.jspdf.jsPDF) throw new Error("Library PDF belum termuat. Periksa koneksi internet lalu muat ulang halaman.");
    d = d || {};

    var logo   = await loadImage("triratnadiesel.png", 220);
    var sigPem = await loadImage(d.ttd_pemohon, 700);
    var sigQc  = await loadImage(d.ttd_qc, 700);
    var sigEng = await loadImage(d.ttd_engineer, 700);

    var doc = new w.jspdf.jsPDF({ unit: "mm", format: "a4" });
    var ML = 15, W = 180, BOTTOM = 276, LH = 4.8;
    var y = 15;
    doc.setLineWidth(0.25); doc.setDrawColor(0); doc.setTextColor(0);

    /* ---- Kop form ---- */
    var HH = 26, c1 = 28, c3 = 56, rowH = HH / 4;
    doc.rect(ML, y, W, HH);
    doc.line(ML + c1, y, ML + c1, y + HH);
    doc.line(ML + W - c3, y, ML + W - c3, y + HH);
    for (var r = 1; r < 4; r++) doc.line(ML + W - c3, y + rowH * r, ML + W, y + rowH * r);
    if (logo) {
      var lw = 20, lh = lw * logo.h / logo.w;
      if (lh > 22) { lh = 22; lw = lh * logo.w / logo.h; }
      doc.addImage(logo.data, "PNG", ML + (c1 - lw) / 2, y + (HH - lh) / 2, lw, lh);
    }
    doc.setFont("helvetica", "bold"); doc.setFontSize(11);
    var tx = ML + c1 + (W - c1 - c3) / 2;
    doc.text("PT. TRI RATNA DIESEL INDONESIA", tx, y + HH / 2 - 1.5, { align: "center" });
    doc.text("FORM REVISI DESIGN PRODUK", tx, y + HH / 2 + 4.5, { align: "center" });
    var mx = ML + W - c3;
    var meta = [["Form No", FORM_NO], ["No. Rev", NO_REV], ["Tanggal", fmtFull(d.created_at)], ["Lampiran ke", ""]];
    doc.setFontSize(8.5);
    meta.forEach(function (it, i) {
      var by = y + rowH * i + rowH / 2 + 1.1;
      doc.setFont("helvetica", "normal");
      doc.text(it[0], mx + 1.5, by);
      doc.text(":", mx + 20, by);
      doc.text(pdfText(it[1]), mx + 23, by);
    });
    y += HH + 9;

    function ensure(h) { if (y + h > BOTTOM) { doc.addPage(); y = 15; } }

    function heading(t) {
      ensure(14);
      doc.setFont("helvetica", "bold"); doc.setFontSize(10.5);
      doc.text(t, ML, y + 3.5);
      doc.line(ML, y + 4.3, ML + doc.getTextWidth(t), y + 4.3);
      y += 9;
    }

    var VX = ML + 42, VW = W - 42;
    function row(label, value) {
      doc.setFont("helvetica", "normal"); doc.setFontSize(10);
      var lines = doc.splitTextToSize(pdfText(value) || "-", VW);
      ensure(lines.length * LH + 2);
      doc.text(label, ML + 4, y + 3.3);
      doc.text(":", ML + 38, y + 3.3);
      doc.text(lines, VX, y + 3.3);
      y += lines.length * LH + 2;
    }

    // label + kotak berisi teks (kotak otomatis menyesuaikan tinggi, bisa lanjut ke halaman berikut)
    function boxField(label, value) {
      doc.setFont("helvetica", "normal"); doc.setFontSize(10);
      ensure(24);
      doc.text(label, ML + 4, y + 3.5);
      doc.text(":", ML + 38, y + 3.5);
      y += 6;
      var lines = [];
      String(pdfText(value) || "").split(/\r?\n/).forEach(function (p) {
        lines = lines.concat(p === "" ? [""] : doc.splitTextToSize(p, W - 8));
      });
      if (!lines.length) lines = [""];
      var i = 0;
      while (i < lines.length) {
        var room = BOTTOM - y - 6;
        var n = Math.max(1, Math.min(lines.length - i, Math.floor(room / LH)));
        if (room < LH * 2 && i < lines.length) { doc.addPage(); y = 15; continue; }
        var h = Math.max(n * LH + 6, 16);
        doc.rect(ML, y, W, h);
        doc.text(lines.slice(i, i + n), ML + 4, y + 5.2);
        y += h; i += n;
        if (i < lines.length) { doc.addPage(); y = 15; }
      }
      y += 6;
    }

    heading("Informasi Dasar");
    row("Email", d.email);
    row("Nama Pemohon", d.nama_pemohon);
    y += 2;
    heading("Data Produk");
    row("Nama Produk", d.nama_produk);
    row("Bagian Produk", d.bagian_produk);
    y += 2;
    boxField("Permasalahan", d.permasalahan);
    boxField("Tindakan", d.tindakan);
    boxField("Keterangan", d.keterangan);

    /* ---- Tanda tangan: satu kotak, "Pemohon" di tengah, "Revisi" (QC + Engineer) di kanan ---- */
    var boxH = 50;
    ensure(boxH + 4);
    doc.rect(ML, y, W, boxH);
    doc.setFont("helvetica", "normal"); doc.setFontSize(10);

    function sigSlot(cx, wMax, img, tgl) {
      var sy = y + 15, sh = 22;
      if (img) {
        var iw = wMax, ih = iw * img.h / img.w;
        if (ih > sh) { ih = sh; iw = ih * img.w / img.h; }
        doc.addImage(img.data, "PNG", cx - iw / 2, sy + (sh - ih) / 2, iw, ih);
      }
      doc.setFont("helvetica", "normal"); doc.setFontSize(9);
      doc.text(tgl ? fmtDay(tgl) : "", cx, y + 43, { align: "center" });
    }
    // Pemohon
    var cxPem = ML + W * 0.40;
    doc.setFontSize(10);
    doc.text("Pemohon", cxPem, y + 7, { align: "center" });
    sigSlot(cxPem, 38, sigPem, d.created_at);
    // Revisi (QC + Engineer)
    var cxRev = ML + W * 0.76;
    doc.text("Revisi", cxRev, y + 7, { align: "center" });
    doc.line(cxRev - doc.getTextWidth("Revisi") / 2, y + 8, cxRev + doc.getTextWidth("Revisi") / 2, y + 8);
    sigSlot(cxRev - 17, 28, sigQc, d.qc_signed_at);
    sigSlot(cxRev + 17, 28, sigEng, d.engineer_signed_at);
    y += boxH;

    /* ---- Footer tiap halaman ---- */
    var total = doc.getNumberOfPages();
    for (var pg = 1; pg <= total; pg++) {
      doc.setPage(pg);
      doc.setFont("helvetica", "normal"); doc.setFontSize(8); doc.setTextColor(120);
      doc.text((d.doc_no ? "No. Dokumen " + d.doc_no + " Rev." + (Number(d.rev_no) || 0) + "   |   " : "") + "Halaman " + pg + " dari " + total, ML + W / 2, 289, { align: "center" });
    }
    doc.setTextColor(0);
    return doc;
  }

  /* ---- Pad tanda tangan (mouse / sentuh / pena) ---- */
  function sigPad(canvas) {
    var ctx = canvas.getContext("2d");
    var drawing = false, empty = true, last = null;
    ctx.lineWidth = 2.4; ctx.lineCap = "round"; ctx.lineJoin = "round"; ctx.strokeStyle = "#000";
    canvas.style.touchAction = "none";

    function pos(e) {
      var r = canvas.getBoundingClientRect();
      return { x: (e.clientX - r.left) * canvas.width / r.width, y: (e.clientY - r.top) * canvas.height / r.height };
    }
    canvas.addEventListener("pointerdown", function (e) {
      drawing = true; last = pos(e);
      try { canvas.setPointerCapture(e.pointerId); } catch (x) { }
      ctx.beginPath(); ctx.arc(last.x, last.y, 1.2, 0, Math.PI * 2); ctx.fillStyle = "#000"; ctx.fill();
      empty = false; e.preventDefault();
    });
    canvas.addEventListener("pointermove", function (e) {
      if (!drawing) return;
      var p = pos(e);
      ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke();
      last = p; e.preventDefault();
    });
    function stop() { drawing = false; }
    canvas.addEventListener("pointerup", stop);
    canvas.addEventListener("pointercancel", stop);
    canvas.addEventListener("pointerleave", stop);

    return {
      clear: function () { ctx.clearRect(0, 0, canvas.width, canvas.height); empty = true; },
      isEmpty: function () { return empty; },
      toDataURL: function () { return canvas.toDataURL("image/png"); }
    };
  }

  w.REVPDF = { make: make, sigPad: sigPad, fmtFull: fmtFull };
})(window);