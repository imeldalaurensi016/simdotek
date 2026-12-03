/**
 * WOPDF - pembuat PDF "FORM WORK ORDER ENGINEERING" (dipakai halaman Customer dan Engineer).
 * Membutuhkan jsPDF (window.jspdf). Layout mengikuti form lama; link lampiran bisa diklik,
 * gambar lampiran (jpg/png/gif/webp/bmp) dan tanda tangan tampil langsung di PDF.
 *
 *   var m   = WOPDF.model(answers, tanggalText, imgKeys);
 *   var doc = await WOPDF.make(answers, {tanggal, revNo, imgKeys, imageSrc: function(key){ return url|null; }});
 *   doc.save("nama.pdf")  |  doc.output("blob")
 */
(function (w) {
  "use strict";

  var BULAN = ["Jan","Feb","Mar","Apr","Mei","Jun","Jul","Agu","Sep","Okt","Nov","Des"];
  var STMT_OK = "Saya menyatakan bahwa semua data yang saya isi sudah benar dan saya menyetujui syarat & ketentuan yang berlaku.";
  var STMT_NO = "Pemohon belum menyatakan persetujuan.";
  var EXTRA_LABELS = {boss_email:"Email Atasan Pemohon", judul:"Judul / Nama Pekerjaan", deskripsi:"Deskripsi Kebutuhan", deadline:"Deadline yang Diharapkan"};
  var USED_KEYS = ["email","pemohon","nama_pemohon","kategori_unit","jenis_permintaan","jenis_output",
    "nama_project","lokasi_project","kota","alamat_detail",
    "panjang","lebar","tinggi_dinding","tinggi_puncak","jarak_kolom","sketsa","foto_lokasi",
    "model_drawing","tabel_data_unit","flowchart_unit","wiring_electrical","test_report","sni","brosur","buku_manual","partlist",
    "data_pelengkap_1","data_pelengkap_2","data_pelengkap_3","data_pelengkap_4","data_pelengkap_5",
    "data_pelengkap_6","data_pelengkap_7","data_pelengkap_8","data_pelengkap_9","data_pelengkap_10",
    "note","persetujuan","tanda_tangan","_local"];

  function pad(n){ return String(n).padStart(2, "0"); }
  /* Lampiran yang disimpan di server sendiri dicatat TANPA alamat server
     ("workorder/API.php?action=attach&f=..."), supaya tetap benar setelah pindah hosting.
     Alamat lengkapnya disusun dari alamat web yang sedang dibuka. */
  var ATTACH_REL = /^workorder\/API\.php\?action=attach&f=/i;
  function isUrl(v){ return /^https?:\/\//i.test(v) || ATTACH_REL.test(String(v || "")); }
  function absUrl(v){
    v = String(v || "");
    if(!ATTACH_REL.test(v)) return v;
    try{ return new URL(v, document.baseURI).href; }catch(e){ return v; }
  }
  function isImageName(n){ return /\.(jpe?g|png|gif|webp|bmp)$/i.test(String(n || "")); }
  function fmtDay(v){
    if(!v || v === "0000-00-00") return "-";
    var p = String(v).split(" ")[0].split("-"); if(p.length !== 3) return v;
    return parseInt(p[2], 10) + " " + (BULAN[parseInt(p[1], 10) - 1] || p[1]) + " " + p[0];
  }
  // dd/mm/yyyy hh:mm:ss (format tanggal di kop form)
  function fmtFull(v){
    var d = (v instanceof Date) ? v : new Date(String(v || "").replace(" ", "T"));
    if(!v || isNaN(d)) return v ? String(v) : "";
    return pad(d.getDate()) + "/" + pad(d.getMonth() + 1) + "/" + d.getFullYear() + " " + pad(d.getHours()) + ":" + pad(d.getMinutes()) + ":" + pad(d.getSeconds());
  }

  // Satu sumber data untuk tampilan layar DAN PDF
  function model(answers, tanggal, imgKeys){
    var a = answers || {};
    if(Array.isArray(a)) a = {};
    imgKeys = imgKeys || [];
    function g(k){ var v = a[k]; return v == null ? "" : String(v).trim(); }
    function T(label, k){ return {label:label, key:k, type:"text", value:g(k)}; }
    function F(label, k){ return {label:label, key:k, type:"file", value:g(k)}; }
    function join(keys){ return keys.map(g).filter(function(x){ return x; }).join(" "); }

    var pel = [];
    for(var i = 1; i <= 10; i++) pel.push(F("Data Pelengkap " + i, "data_pelengkap_" + i));
    var note = T("Note", "note"); note.multiline = true;
    pel.push(note);

    var sections = [
      {title:"Informasi Dasar", rows:[
        T("Email Pemohon","email"),
        {label:"Nama Pemohon", type:"text", value:join(["pemohon","nama_pemohon"])},
        T("Kategori Unit","kategori_unit"),
        T("Jenis Permintaan Gambar","jenis_permintaan"),
        T("Jenis Output","jenis_output")]},
      {title:"Data Project", rows:[
        T("Nama Project","nama_project"),
        {label:"Lokasi Project", type:"text", value:join(["lokasi_project","kota","alamat_detail"])}]},
      {title:"Dimensi Lokasi / Gedung", rows:[
        T("Panjang (meter)","panjang"), T("Lebar (meter)","lebar"),
        T("Tinggi dinding (meter)","tinggi_dinding"), T("Tinggi puncak gudang (meter)","tinggi_puncak"),
        T("Jarak antar Kolom (meter)","jarak_kolom"),
        F("Sketsa tangan / drawing dwg","sketsa"),
        F("Foto Lokasi (Gudang,area sekitar,dll)","foto_lokasi")]},
      {title:"Data Unit / Plant", rows:[
        T("Model Drawing","model_drawing"),
        F("Tabel Data Unit","tabel_data_unit"), F("Flowchart Unit","flowchart_unit"),
        F("Wiring electrical","wiring_electrical"),
        F("Test Report yang berlaku / Expired","test_report"),
        F("SNI yang berlaku / Expired","sni"),
        F("Brosur","brosur"), F("Buku Manual","buku_manual"), F("Partlist","partlist")]},
      {title:"Data Pendukung", rows:pel}
    ];

    var extra = Object.keys(a).filter(function(k){ return USED_KEYS.indexOf(k) < 0 && a[k] != null && String(a[k]).trim() !== ""; });
    if(extra.length){
      sections.push({title:"Isian Tambahan", rows:extra.map(function(k){
        return {label:EXTRA_LABELS[k] || k, type:"text", value:(k === "deadline" ? fmtDay(a[k]) : String(a[k]))};
      })});
    }
    return {
      tanggal: tanggal || "",
      sections: sections,
      imgKeys: imgKeys,
      sign: {nama: g("nama_pemohon") || "-", hasImg: imgKeys.indexOf("tanda_tangan") >= 0, text: g("tanda_tangan"), agreed: g("persetujuan") !== ""}
    };
  }

  // muat gambar lalu kecilkan agar PDF ringan
  function loadImage(src, maxPx, mime){
    return new Promise(function(resolve){
      if(!src) return resolve(null);
      var im = new Image();
      im.onload = function(){
        try{
          var sc = Math.min(1, maxPx / Math.max(im.naturalWidth, im.naturalHeight));
          var wd = Math.max(1, Math.round(im.naturalWidth * sc)), ht = Math.max(1, Math.round(im.naturalHeight * sc));
          var c = document.createElement("canvas"); c.width = wd; c.height = ht;
          var cx = c.getContext("2d");
          if(mime === "image/jpeg"){ cx.fillStyle = "#fff"; cx.fillRect(0, 0, wd, ht); }
          cx.drawImage(im, 0, 0, wd, ht);
          resolve({data:c.toDataURL(mime, 0.85), fmt:(mime === "image/png" ? "PNG" : "JPEG"), w:wd, h:ht});
        }catch(e){ resolve(null); }
      };
      im.onerror = function(){ resolve(null); };
      im.src = src;
    });
  }
  // font standar jsPDF: ganti tanda baca "pintar" ke ASCII
  function pdfText(s){
    return String(s == null ? "" : s)
      .replace(/[\u2018\u2019]/g, "'").replace(/[\u201C\u201D]/g, '"')
      .replace(/[\u2013\u2014]/g, "-").replace(/\u2022/g, "-").replace(/\u00A0/g, " ")
      .replace(/[^\x09\x0A\x0D\x20-\x7E\u00A1-\u00FF]/g, "?");
  }
  function wrapChars(doc, text, maxW){
    var lines = [], cur = "";
    for(var i = 0; i < text.length; i++){
      var t = cur + text.charAt(i);
      if(doc.getTextWidth(t) > maxW && cur !== ""){ lines.push(cur); cur = text.charAt(i); } else cur = t;
    }
    if(cur !== "") lines.push(cur);
    return lines.length ? lines : [""];
  }

  // opts: {tanggal, revNo, imgKeys, imageSrc(key)}
  async function make(answers, opts){
    if(!w.jspdf || !w.jspdf.jsPDF) throw new Error("Library PDF belum termuat. Periksa koneksi internet lalu muat ulang halaman.");
    opts = opts || {};
    var m = model(answers, opts.tanggal, opts.imgKeys);
    var srcOf = typeof opts.imageSrc === "function" ? opts.imageSrc : function(){ return null; };

    // muat semua gambar lebih dulu
    var logo = await loadImage("triratnadiesel.png", 220, "image/png");
    var pics = {};
    
    var sigSrc = srcOf("tanda_tangan");
    var sig = sigSrc ? await loadImage(sigSrc, 700, "image/jpeg") : null;

    var doc = new w.jspdf.jsPDF({unit:"mm", format:"a4"});
    var ML = 15, W = 180, BOTTOM = 280, LH = 4.6;
    var y = 15;
    doc.setLineWidth(0.25); doc.setDrawColor(0); doc.setTextColor(0);

    // ---- Kop form ----
    var HH = 26, c1 = 28, c3 = 56, rowH = HH / 4;
    doc.rect(ML, y, W, HH);
    doc.line(ML + c1, y, ML + c1, y + HH);
    doc.line(ML + W - c3, y, ML + W - c3, y + HH);
    for(var r = 1; r < 4; r++) doc.line(ML + W - c3, y + rowH * r, ML + W, y + rowH * r);
    if(logo){
      var lw = 20, lh = lw * logo.h / logo.w;
      if(lh > 22){ lh = 22; lw = lh * logo.w / logo.h; }
      doc.addImage(logo.data, logo.fmt, ML + (c1 - lw) / 2, y + (HH - lh) / 2, lw, lh);
    }
    doc.setFont("helvetica", "bold"); doc.setFontSize(11);
    var tx = ML + c1 + (W - c1 - c3) / 2;
    doc.text("PT. TRI RATNA DIESEL INDONESIA", tx, y + HH / 2 - 1.5, {align:"center"});
    doc.text("FORM WORK ORDER ENGINEERING", tx, y + HH / 2 + 4.5, {align:"center"});
    var mx = ML + W - c3;
    var meta = [["Form No","ENG.001/TRD-MNF/00",true],["No. Rev","00",true],["Tanggal",pdfText(m.tanggal),false],["Lampiran ke","",false]];
    doc.setFontSize(8.5);
    meta.forEach(function(it, i){
      var by = y + rowH * i + rowH / 2 + 1.1;
      doc.setFont("helvetica", "normal"); doc.text(it[0], mx + 1.5, by);
      doc.text(":", mx + 20, by);
      doc.setFont("helvetica", it[2] ? "italic" : "normal"); doc.text(it[1], mx + 23, by);
    });
    y += HH + 8;

    function ensure(h){ if(y + h > BOTTOM){ doc.addPage(); y = 15; } }

    // ---- Isi form ----
    var LBL_W = 62, VX = ML + 66, VW = W - 66;
    m.sections.forEach(function(s){
      ensure(14);
      doc.setFont("helvetica", "bold"); doc.setFontSize(10.5);
      var title = pdfText(s.title);
      doc.text(title, ML, y + 3.5);
      doc.line(ML, y + 4.3, ML + doc.getTextWidth(title), y + 4.3);
      y += 8.5;

      s.rows.forEach(function(row){
        doc.setFont("helvetica", "normal"); doc.setFontSize(10);
        var label = doc.splitTextToSize(pdfText(row.label), LBL_W);
        var isLink = row.type === "file" && isUrl(row.value), href = isLink ? absUrl(row.value) : "";
        var val = pdfText(isLink ? href : row.value), lines;
        if(val === "") lines = ["-"];
        else if(isLink) lines = wrapChars(doc, val, VW);
        else {
          lines = [];
          val.split(/\r?\n/).forEach(function(p){ lines = lines.concat(p === "" ? [""] : doc.splitTextToSize(p, VW)); });
        }
        var n = Math.max(label.length, lines.length);
        ensure(n * LH + 1.6);
        doc.setTextColor(0); doc.text(label, ML, y + 3.3);
        doc.text(":", ML + 63, y + 3.3);
        lines.forEach(function(ln, i){
          var ly = y + 3.3 + i * LH;
          if(isLink){
            doc.setTextColor(11, 87, 208);
            doc.textWithLink(ln, VX, ly, {url:href});
            doc.setDrawColor(11, 87, 208); doc.line(VX, ly + 0.6, VX + doc.getTextWidth(ln), ly + 0.6);
            doc.setDrawColor(0); doc.setTextColor(0);
          } else doc.text(ln, VX, ly);
        });
        y += n * LH + 1.6;

        // gambar lampiran tampil langsung di bawah barisnya
        var pic = pics[row.key];
        if(pic){
          var pw = Math.min(VW, 110), ph = pw * pic.h / pic.w;
          if(ph > 75){ ph = 75; pw = ph * pic.w / pic.h; }
          ensure(ph + 3);
          doc.addImage(pic.data, pic.fmt, VX, y, pw, ph);
          doc.setDrawColor(180); doc.rect(VX, y, pw, ph); doc.setDrawColor(0);
          y += ph + 3;
        }
      });
      y += 3;
    });

    // ---- Tanda tangan pemohon ----
    doc.setFont("helvetica", "normal"); doc.setFontSize(10);
    var stmt = doc.splitTextToSize('"' + pdfText(m.sign.agreed ? STMT_OK : STMT_NO) + '"', W - 8);
    var boxH = 8 + 28 + 6 + 3 + stmt.length * LH + 3;
    ensure(boxH + 4);
    y += 4;
    doc.rect(ML, y, W, boxH);
    doc.text("Pemohon", ML + W / 2, y + 5.5, {align:"center"});
    var sy = y + 8, sh = 28;
    if(sig){
      var iw = 50, ih = iw * sig.h / sig.w;
      if(ih > sh - 2){ ih = sh - 2; iw = ih * sig.w / sig.h; }
      doc.addImage(sig.data, sig.fmt, ML + (W - iw) / 2, sy + (sh - ih) / 2, iw, ih);
    }
    doc.text(pdfText(m.sign.nama), ML + W / 2, sy + sh + 4.5, {align:"center"});
    var ly2 = sy + sh + 8;
    doc.line(ML, ly2, ML + W, ly2);
    doc.text(stmt, ML + 4, ly2 + 5);

    // ---- Footer tiap halaman ----
    var total = doc.getNumberOfPages();
    for(var pg = 1; pg <= total; pg++){
      doc.setPage(pg);
      doc.setFont("helvetica", "normal"); doc.setFontSize(8); doc.setTextColor(120);
      var ft = (opts.revNo != null ? "Pengiriman ke-" + (parseInt(opts.revNo, 10) + 1) + "   |   " : "") + "Halaman " + pg + " dari " + total;
      doc.text(ft, ML + W / 2, 289, {align:"center"});
    }
    doc.setTextColor(0);
    return doc;
  }

  w.WOPDF = {model: model, make: make, isUrl: isUrl, absUrl: absUrl, isImageName: isImageName, fmtFull: fmtFull, fmtDay: fmtDay};
})(window);