/**
 * KOPSURAT — kop & kaki surat resmi PT Tri Ratna Diesel Indonesia untuk PDF (jsPDF),
 * mengikuti kertas surat asli:
 *   atas : simbol logo + "PT TRI RATNA DIESEL / I N D O N E S I A" (abu-abu) | alamat di kanan
 *   bawah: pita lengkung abu-ungu di kiri | logo sertifikasi (B4T-sc, SNI) | www.triratnadiesel.co.id
 * Dipakai oleh berita-acara-pdf.js dan form-barang-pdf.js.
 *
 *   var kop = await KOPSURAT.load();      // muat gambar sekali
 *   KOPSURAT.header(doc, kop); KOPSURAT.footer(doc, kop);   // panggil di setiap halaman
 *   KOPSURAT.TOP = posisi y (mm) aman untuk isi di bawah kop
 */
(function (w) {
  "use strict";

  var COMPANY = "PT TRI RATNA DIESEL";
  var ADDRESS = ["Jl. Raya Bambe KM 19.3 Driyorejo", "Gresik 61177 INDONESIA", "Phone : +62 31 750 8550   Fax. : +62 31 750 8551"];
  var WEBSITE = "www.triratnadiesel.co.id";
  var GRAY = [104, 108, 122];          // warna tulisan kop (abu-abu tegas, tetap jelas saat dicetak)
  var BAND = [142, 136, 196];          // pita kaki surat (abu-ungu cerah)

  /* gambar -> dataURL; cropTop = ambil bagian atas saja (simbol logo tanpa tulisan) */
  function loadImg(src, cropTop) {
    return new Promise(function (resolve) {
      var im = new Image();
      im.onload = function () {
        try {
          var sw = im.naturalWidth, sh = Math.round(im.naturalHeight * (cropTop || 1));
          var sc = Math.min(1, 600 / Math.max(sw, sh));
          var c = document.createElement("canvas"); c.width = Math.round(sw * sc); c.height = Math.round(sh * sc);
          c.getContext("2d").drawImage(im, 0, 0, sw, sh, 0, 0, c.width, c.height);
          resolve({ data: c.toDataURL("image/png"), w: c.width, h: c.height });
        } catch (e) { resolve(null); }
      };
      im.onerror = function () { resolve(null); };
      im.src = src;
    });
  }

  async function load() {
    var r = await Promise.all([loadImg("logo-triratna-pdf.png", 0.78), loadImg("kop-sertifikat.png", 1)]);
    return { symbol: r[0], cert: r[1] };
  }

  function withOpacity(doc, op, fn) {
    var can = typeof doc.GState === "function" && typeof doc.setGState === "function";
    if (can) { doc.saveGraphicsState(); doc.setGState(new doc.GState({ opacity: op })); }
    fn();
    if (can) doc.restoreGraphicsState();
  }

  /* ---- KOP (atas) ---- */
  function header(doc, kop) {
    var ML = 18, MR = 192, tx = ML;
    if (kop && kop.symbol) {
      var lh = 18, lw = lh * kop.symbol.w / kop.symbol.h;
      withOpacity(doc, 1, function () { doc.addImage(kop.symbol.data, "PNG", ML, 9, lw, lh); });   // warna penuh
      tx = ML + lw + 3;
    }
    doc.setFont("helvetica", "bold"); doc.setFontSize(19); doc.setTextColor(GRAY[0], GRAY[1], GRAY[2]);
    doc.text(COMPANY, tx, 20);
    var tw = doc.getTextWidth(COMPANY);
    doc.setFont("helvetica", "normal"); doc.setFontSize(7.5);
    doc.text("I N D O N E S I A", tx + tw / 2, 25, { align: "center", charSpace: 0.9 });
    doc.setFontSize(7); doc.setTextColor(80);
    ADDRESS.forEach(function (l, i) { doc.text(l, MR, 14 + i * 3.4, { align: "right" }); });
    doc.setTextColor(0);
  }

  /* ---- KAKI SURAT (bawah) ---- */
  function footer(doc, kop) {
    var H = 297, MR = 196;
    // pita lengkung di kiri bawah: datar lalu melengkung turun ke kanan
    doc.setFillColor(BAND[0], BAND[1], BAND[2]);
    doc.lines([[74, 0], [10, 0, 16, 8.5, 26, 8.5], [-100, 0]], 0, H - 8.5, [1, 1], "F", true);
    // website
    doc.setFont("helvetica", "normal"); doc.setFontSize(7.5); doc.setTextColor(90);
    doc.text(WEBSITE, MR, H - 4.5, { align: "right" });
    var ww = doc.getTextWidth(WEBSITE);
    // logo sertifikasi di kiri website
    if (kop && kop.cert) {
      var ch = 9, cw = ch * kop.cert.w / kop.cert.h;
      doc.addImage(kop.cert.data, "PNG", MR - ww - 3 - cw, H - 12, cw, ch);
    }
    doc.setTextColor(0);
  }

  w.KOPSURAT = { load: load, header: header, footer: footer, TOP: 34, BOTTOM: 282 };
})(window);
