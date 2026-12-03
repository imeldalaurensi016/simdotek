/*!
 * SIMDOTEK — toast.js v5  (SATU file untuk semua halaman)
 * Pasang sekali sebelum </body>:   <script src="toast.js"></script>
 *
 * Desain mengikuti karakter SIMDOTEK: kartu putih bersudut bulat dengan pita
 * gradasi di kiri (navy -> biru, seperti banner kartu project), ikon kotak
 * bergradasi warna status, label kecil "SIMDOTEK · jam", font Poppins.
 * Judul toast sukses otomatis dari pesan ("Berhasil Dihapus", "Berhasil Dicatat", ...).
 * Muncul dari kanan, hilang otomatis dalam 4 detik.
 *
 * Semua cara pemanggilan lama tetap jalan:
 *
 *   showToast("Data berhasil disimpan.", "success");
 *   showToast("Gagal memuat data.", "error", "Kesalahan");
 *   showToast("Pastikan semua field terisi.", "warning");
 *   showToast("Ada pembaruan.", "info", "Info", 4000, { label: "Lihat", onClick: function () {} });
 *   showToast({ type:"success", title:"Berhasil Disimpan", message:"Data PO 25 diperbarui.",
 *               tag:"Project", actionText:"Lihat Detail", actionUrl:"detail-project.html" });
 *   SimToast.success("Berhasil", "Data tersimpan");        // (judul, pesan)
 *   TRDToast.error("Gagal menyimpan data.");               // (pesan)
 *   TRDToast.auto("Folder dibuat.");                       // jenis ditebak dari kata di pesan
 *   clearAllToasts();                                      // tutup semua
 *
 * alert("...") bawaan browser otomatis dialihkan menjadi toast.
 * Teks pesan ditampilkan sebagai teks biasa (aman dari HTML); isi { html:true } jika perlu tag HTML.
 * Ikon otomatis dari kata di pesan, atau pilih sendiri: icon:"trash" | "upload" | "download" |
 * "save" | "send" | "edit" | "user" | "folder" | "file" | "lock" | "bell" | "copy" | false.
 *
 * PENGATURAN (taruh SEBELUM toast.js dimuat, semuanya opsional):
 *   <script>
 *     window.SIMDOTEK_TOAST_THEME = "light";    // "light" (bawaan) | "navy" (seperti sidebar)
 *     window.SIMDOTEK_TOAST_DURATION = 4000;    // lama tampil (ms); duration:0 = tidak hilang otomatis
 *     window.SIMDOTEK_TOAST_SOUND = true;       // suara pendek (bawaan: mati)
 *     window.SIMDOTEK_TOAST_AUTOICON = false;   // matikan ikon otomatis dari kata
 *     window.SIMDOTEK_TOAST_BRAND = { primary: "#1d5fd8", navy1: "#061a4a", navy2: "#0a2a6e" };
 *   </script>
 */
(function (w, d) {
  "use strict";
  if (w.__SIMDOTEK_TOAST__) return;
  w.__SIMDOTEK_TOAST__ = true;

  /* ---------- konfigurasi ---------- */
  var MAX_VISIBLE = 4;
  var GAP = 10;
  var THEME = w.SIMDOTEK_TOAST_THEME === "navy" ? "navy" : "light";
  var SOUND = w.SIMDOTEK_TOAST_SOUND === true;
  var AUTOICON = w.SIMDOTEK_TOAST_AUTOICON !== false;
  var DURATION = Number(w.SIMDOTEK_TOAST_DURATION);
  if (!isFinite(DURATION) || DURATION <= 0) DURATION = 4000;
  var REDUCED = false;
  try { REDUCED = !!(w.matchMedia && w.matchMedia("(prefers-reduced-motion: reduce)").matches); } catch (e) { REDUCED = false; }

  /* ---------- palet SIMDOTEK (diambil dari tampilan dashboard) ---------- */
  var BRAND = {
    primary: "#0b57d0",  /* biru SIMDOTEK (theme.css --blue-600) */
    navy1:   "#071a3f",  /* navy tua (theme.css --navy-900) */
    navy2:   "#0a2f78",  /* navy tengah banner kartu project */
    ink:     "#0b1b3f",  /* judul (theme.css --text) */
    mute:    "#5b6b8c",  /* teks pesan */
    faint:   "#8593b3",  /* teks waktu */
    tint:    "#eef4ff",  /* latar kartu */
    line:    "#e1e7f2"   /* garis tepi kartu (theme.css --line) */
  };
  (function () {
    var u = w.SIMDOTEK_TOAST_BRAND;
    if (u && typeof u === "object") {
      for (var k in u) { if (Object.prototype.hasOwnProperty.call(u, k)) BRAND[k] = u[k]; }
    }
  })();

  var TYPES = {
    success: { title: "Berhasil",   role: "status", snd: [660, 880] },
    error:   { title: "Gagal",      role: "alert",  snd: [320, 220] },
    warning: { title: "Perhatian",  role: "alert",  snd: [520, 520] },
    info:    { title: "Informasi",  role: "status", snd: [600, 600] }
  };

  /* judul toast sukses ditebak dari kata di pesan (kalau title tidak diisi) */
  var SUCCESS_TITLES = [
    [/dihapus|terhapus/, "Berhasil Dihapus"],
    [/dikembalikan/, "Berhasil Dikembalikan"],
    [/diupload|diunggah|terupload/, "Berhasil Diupload"],
    [/tercatat|dicatat/, "Berhasil Dicatat"],
    [/terkirim|dikirim|diteruskan/, "Berhasil Dikirim"],
    [/tersimpan|disimpan/, "Berhasil Disimpan"],
    [/didaftarkan|terdaftar/, "Berhasil Didaftarkan"],
    [/diperbarui|diubah|diganti/, "Berhasil Diperbarui"],
    [/disalin/, "Berhasil Disalin"],
    [/dibuat/, "Berhasil Dibuat"],
    [/selesai|dikonfirmasi/, "Selesai"]
  ];
  function autoTitle(type, message) {
    if (type !== "success") return TYPES[type].title;
    var s = String(message).toLowerCase();
    for (var i = 0; i < SUCCESS_TITLES.length; i++) {
      if (SUCCESS_TITLES[i][0].test(s)) return SUCCESS_TITLES[i][1];
    }
    return TYPES.success.title;
  }

  var SVG_OPEN = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">';
  var ICONS = {
    success: SVG_OPEN + '<path d="M5 12.5l4.5 4.5L19 7.5"/></svg>',
    error:   SVG_OPEN + '<path d="M6.5 6.5l11 11M17.5 6.5l-11 11"/></svg>',
    warning: SVG_OPEN + '<path d="M12 4.2L21 19.6H3Z"/><path d="M12 10.2v3.8"/><circle cx="12" cy="16.9" r=".9" fill="currentColor"/></svg>',
    info:    SVG_OPEN + '<path d="M12 11v6"/><circle cx="12" cy="7.6" r=".8" fill="currentColor"/></svg>',
    close:   SVG_OPEN + '<path d="M7 7l10 10M17 7L7 17"/></svg>'
  };
  var CLOCK = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>';

  /* ---------- set ikon + pilih otomatis dari kata di pesan ---------- */
  var ICON_SET = {
    trash:    ["M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3"],
    upload:   ["M12 16V4M7 9l5-5 5 5M4 20h16"],
    download: ["M12 4v12M7 11l5 5 5-5M4 20h16"],
    save:     ["M5 4h11l3 3v13H5z", "M8 4v5h7V4M8 20v-6h8v6"],
    send:     ["M21 3L10 14M21 3l-7 18-4-7-7-4z"],
    edit:     ["M4 20h4L19 9l-4-4L4 16z", "M13 7l4 4"],
    user:     ["M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8z", "M4 21a8 8 0 0 1 16 0"],
    folder:   ["M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"],
    file:     ["M7 3h7l5 5v13H7z", "M14 3v5h5"],
    lock:     ["M6 11h12v9H6z", "M8 11V8a4 4 0 0 1 8 0v3"],
    bell:     ["M6 17v-6a6 6 0 0 1 12 0v6l2 2H4z", "M10 21h4"],
    copy:     ["M9 9h11v11H9z", "M5 15V4h11"]
  };
  var ICON_RULES = [
    [/hapus|delete/, "trash"],
    [/upload|diupload|unggah|diunggah/, "upload"],
    [/download|diunduh|unduh/, "download"],
    [/kirim|terkirim|dikirim|diteruskan/, "send"],
    [/simpan|tersimpan|disimpan/, "save"],
    [/disalin|salin|copy/, "copy"],
    [/sandi|password|kunci/, "lock"],
    [/notifikasi/, "bell"],
    [/folder/, "folder"],
    [/file|berkas|dokumen|drawing|pdf/, "file"],
    [/diperbarui|diubah|diganti|edit|ganti/, "edit"],
    [/login|akun|pengguna|user/, "user"]
  ];
  function iconSvg(name) {
    var ps = ICON_SET[name];
    if (!ps) return "";
    var out = SVG_OPEN;
    for (var i = 0; i < ps.length; i++) out += '<path d="' + ps[i] + '"/>';
    return out + "</svg>";
  }
  function escHtml(t) {
    return String(t).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
  }
  /* ik: nama ikon, string <svg ...>, teks/emoji, atau false = ikon status */
  function pickGlyph(type, title, message, ik) {
    if (ik === false) return ICONS[type];
    if (typeof ik === "string" && ik) {
      if (ICON_SET[ik]) return iconSvg(ik);
      if (/^\s*<svg/i.test(ik)) return ik;
      return '<span class="sdt__emoji">' + escHtml(ik) + "</span>";
    }
    if (AUTOICON && (type === "success" || type === "info")) {
      var s = (String(title) + " " + String(message)).toLowerCase();
      for (var i = 0; i < ICON_RULES.length; i++) {
        if (ICON_RULES[i][0].test(s)) return iconSvg(ICON_RULES[i][1]);
      }
    }
    return ICONS[type];
  }

  /* ---------- CSS ---------- */
  var CSS = [
    ".sdt-wrap{position:fixed;top:92px;right:28px;z-index:2147483000;display:flex;flex-direction:column;gap:" + GAP + "px;width:min(360px,calc(100vw - 32px));pointer-events:none;font-family:'Poppins','Inter',system-ui,-apple-system,'Segoe UI',Roboto,sans-serif}",

    /* kartu putih + pita warna di kiri (gradasi navy -> biru seperti banner kartu project) */
    ".sdt{--c:var(--brand);--band:linear-gradient(160deg,var(--navy1) 0%,var(--navy2) 45%,var(--brand) 100%);--soft:color-mix(in srgb,var(--c) 11%,#ffffff);--tx:var(--ink);--tx2:var(--mute);--tx3:var(--faint);position:relative;display:flex;align-items:flex-start;gap:12px;padding:14px 14px 16px 19px;color:var(--tx);background:radial-gradient(130% 120% at 100% 0%,var(--soft) 0%,rgba(255,255,255,0) 58%),#ffffff;border:1px solid var(--line);border-radius:18px;box-shadow:0 22px 44px -18px rgba(7,26,63,.38),0 3px 10px rgba(7,26,63,.06);overflow:hidden;pointer-events:auto;touch-action:pan-y;opacity:0;transform:translateX(calc(100% + 48px));will-change:transform,opacity;transition:transform .55s cubic-bezier(.22,1,.36,1),opacity .25s ease}",
    ".sdt::before{content:'';position:absolute;left:0;top:0;bottom:0;width:5px;background:var(--band)}",
    ".sdt.is-in{opacity:1;transform:translateX(0)}",
    ".sdt.is-drag{transition:none;cursor:grabbing;user-select:none;-webkit-user-select:none}",
    ".sdt.is-out{opacity:0;transform:translateX(calc(100% + 48px));pointer-events:none;transition:transform .35s cubic-bezier(.5,0,.75,0),opacity .3s ease .05s}",
    ".sdt.is-out.is-swipe{transform:translateX(var(--sx,120%))}",
    ".sdt.is-collapse{transition:max-height .3s cubic-bezier(.4,0,.2,1),margin-bottom .3s cubic-bezier(.4,0,.2,1),padding .3s cubic-bezier(.4,0,.2,1),border-width .3s,opacity .2s ease,transform .3s;max-height:0!important;margin-bottom:-" + GAP + "px;padding-top:0;padding-bottom:0;border-width:0}",
    ".sdt.is-bump{animation:sdtBump .35s cubic-bezier(.34,1.6,.64,1) 1}",

    /* warna status: hijau = kartu project siap, merah, oranye, biru SIMDOTEK */
    ".sdt--success{--c:#0b8a5a;--band:linear-gradient(160deg,#053b2b 0%,#0b6b4b 45%,#22a06b 100%)}",
    ".sdt--error{--c:#dc2626;--band:linear-gradient(160deg,#5b0f1a 0%,#b91c1c 45%,#f05252 100%)}",
    ".sdt--warning{--c:#d97706;--band:linear-gradient(160deg,#7a3306 0%,#c2410c 45%,#f59e0b 100%)}",
    ".sdt--info{--c:var(--brand)}",

    /* garis progres tipis di bawah */
    ".sdt__bar{position:absolute;left:5px;right:0;bottom:0;height:3px;background:var(--band);opacity:.85;transform-origin:left;animation:sdtBar var(--ms,4s) linear forwards}",
    ".sdt.is-paused .sdt__bar{animation-play-state:paused}",
    ".sdt.is-sticky .sdt__bar{display:none}",

    /* ikon: kotak membulat berisi gradasi status */
    ".sdt__icon{flex:0 0 auto;width:40px;height:40px;border-radius:12px;display:flex;align-items:center;justify-content:center;background:var(--band);color:#ffffff;box-shadow:0 8px 16px -6px color-mix(in srgb,var(--c) 70%,transparent),inset 0 1px 0 rgba(255,255,255,.25)}",
    ".sdt__icon svg{width:19px;height:19px;display:block}",
    ".sdt__emoji{font-size:17px;line-height:1;font-style:normal}",
    ".sdt.is-in .sdt__icon{animation:sdtPop .5s cubic-bezier(.34,1.6,.64,1) .15s both}",

    /* teks */
    ".sdt__body{flex:1 1 auto;min-width:0}",
    ".sdt__head{display:flex;align-items:flex-start;justify-content:space-between;gap:8px}",
    ".sdt__headtext{min-width:0}",
    ".sdt__eyebrow{display:flex;align-items:center;gap:6px;font-size:9.5px;font-weight:700;letter-spacing:.14em;line-height:1.6;text-transform:uppercase;color:var(--c)}",
    ".sdt__eyebrow i{width:3px;height:3px;border-radius:50%;background:var(--tx3);flex:0 0 auto}",
    ".sdt__time{display:inline-flex;align-items:center;gap:4px;font-weight:500;letter-spacing:.02em;text-transform:none;color:var(--tx3)}",
    ".sdt__time svg{width:10px;height:10px;display:block;flex:0 0 auto}",
    ".sdt__titlebox{display:flex;align-items:center;flex-wrap:wrap;gap:4px 8px;min-width:0}",
    ".sdt__tag{display:none;padding:1px 8px;border-radius:99px;background:var(--soft);color:var(--c);font-size:9px;font-weight:700;letter-spacing:.05em;line-height:1.6;text-transform:uppercase;border:1px solid color-mix(in srgb,var(--c) 22%,transparent)}",
    ".sdt.has-tag .sdt__tag{display:inline-block}",
    ".sdt__title{margin:0;font-size:13.5px;font-weight:700;line-height:1.4;letter-spacing:-.01em;color:var(--tx)}",
    ".sdt__count{display:none;padding:1px 8px;border-radius:99px;background:var(--band);color:#fff;font-size:11px;font-weight:700;line-height:1.55}",
    ".sdt.has-count .sdt__count{display:inline-block}",
    ".sdt.is-bump .sdt__count{animation:sdtCount .4s cubic-bezier(.34,1.8,.64,1) 1}",
    ".sdt__close{flex:0 0 auto;width:26px;height:26px;margin:-4px -5px 0 0;padding:0;border:0;border-radius:9px;background:transparent;color:#8a97b3;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:background .2s,color .2s}",
    ".sdt__close svg{width:12px;height:12px;display:block}",
    ".sdt__close:hover{background:color-mix(in srgb,var(--c) 12%,transparent);color:var(--c)}",
    ".sdt__close:focus-visible{outline:2px solid var(--c);outline-offset:1px}",
    ".sdt__msg{margin:3px 0 0;font-size:12px;line-height:1.55;color:var(--tx2);white-space:pre-line;word-break:break-word;max-height:110px;overflow-y:auto}",
    ".sdt__msg strong{color:var(--tx);font-weight:600}",

    /* tombol aksi */
    ".sdt__foot{display:flex;justify-content:flex-end;margin-top:10px}",
    ".sdt__btn{display:inline-flex;align-items:center;padding:6px 14px;border:0;border-radius:10px;background:var(--band);color:#ffffff;font-family:inherit;font-size:11px;font-weight:600;line-height:1.3;text-decoration:none;cursor:pointer;box-shadow:0 6px 14px -6px color-mix(in srgb,var(--c) 70%,transparent);transition:filter .2s,transform .15s}",
    ".sdt__btn:hover{filter:brightness(1.12)}",
    ".sdt__btn:active{transform:scale(.96)}",

    /* tutup semua */
    ".sdt-clear{order:99;align-self:flex-end;pointer-events:auto;border:0;border-radius:99px;padding:6px 14px;background:linear-gradient(135deg,var(--navy1) 0%,var(--navy2) 55%,var(--brand) 100%);color:#ffffff;font-family:inherit;font-size:11px;font-weight:600;cursor:pointer;box-shadow:0 10px 22px -10px rgba(7,26,63,.6);animation:sdtFade .3s ease both;transition:filter .2s}",
    ".sdt-clear:hover{filter:brightness(1.15)}",

    /* tema navy: seperti sidebar */
    ".sdt-wrap.navy .sdt{--tx:#ffffff;--tx2:rgba(255,255,255,.82);--tx3:rgba(255,255,255,.6);--soft:rgba(255,255,255,.08);background:linear-gradient(135deg,var(--navy2) 0%,var(--navy1) 100%);border-color:rgba(255,255,255,.14);box-shadow:0 22px 44px -16px rgba(2,8,23,.65),0 4px 12px rgba(2,8,23,.3)}",
    ".sdt-wrap.navy .sdt--success{--c:#34d399}",
    ".sdt-wrap.navy .sdt--error{--c:#ff7a7f}",
    ".sdt-wrap.navy .sdt--warning{--c:#fdba74}",
    ".sdt-wrap.navy .sdt--info{--c:#7fb0ff;--band:linear-gradient(160deg,#0a2f78 0%,#1a6fe0 55%,#5b9bff 100%)}",
    ".sdt-wrap.navy .sdt__close{color:rgba(255,255,255,.7)}",
    ".sdt-wrap.navy .sdt__close:hover{background:rgba(255,255,255,.14);color:#fff}",

    /* keyframes */
    "@keyframes sdtBar{from{transform:scaleX(1)}to{transform:scaleX(0)}}",
    "@keyframes sdtPop{0%{transform:scale(.5) rotate(-8deg)}100%{transform:scale(1) rotate(0)}}",
    "@keyframes sdtBump{0%{transform:scale(1)}40%{transform:scale(1.03)}100%{transform:scale(1)}}",
    "@keyframes sdtCount{0%{transform:scale(.4)}60%{transform:scale(1.3)}100%{transform:scale(1)}}",
    "@keyframes sdtFade{from{opacity:0;transform:translateY(-6px)}to{opacity:1;transform:none}}",

    "@media (max-width:575.98px){.sdt-wrap{top:72px;right:16px;left:16px;width:auto}.sdt{padding:12px 12px 14px 17px;gap:10px}.sdt__icon{width:36px;height:36px}}",
    "@media (prefers-reduced-motion:reduce){.sdt{transition-duration:.15s}.sdt.is-in .sdt__icon,.sdt.is-bump{animation:none}}",
    "@media print{.sdt-wrap{display:none!important}}"
  ].join("\n");

  var wrap = null;
  var pending = [];
  var queue = [];
  var cssDone = false;
  var clearBtn = null;
  var audio = null;

  function injectCSS() {
    if (cssDone) return;
    var st = d.createElement("style");
    st.id = "sdt-style";
    st.appendChild(d.createTextNode(CSS));
    (d.head || d.documentElement).appendChild(st);
    cssDone = true;
  }

  /* ---------- penempatan di kanan atas ---------- */
  var HEADER_SEL = ".page-header, :has(> .page-title)";
  function place() {
    if (!wrap) return;
    var top = 92, right = 28;
    var small = (w.innerWidth || 1024) <= 575;
    var hdr = null;
    try { hdr = d.querySelector(HEADER_SEL); } catch (e) { hdr = null; }
    if (hdr && hdr.getBoundingClientRect) {
      var r = hdr.getBoundingClientRect();
      if (r.width > 0 && r.height > 0) {
        top = Math.max(16, Math.round(r.bottom + 14));
        right = Math.max(16, Math.round(((d.documentElement && d.documentElement.clientWidth) || w.innerWidth || 1024) - r.right));
      }
    }
    var maxTop = Math.max(16, (w.innerHeight || 800) - 160);
    if (top > maxTop) top = maxTop;
    wrap.style.top = top + "px";
    wrap.style.right = small ? "" : right + "px";
  }

  var raf = w.requestAnimationFrame || function (fn) { return setTimeout(fn, 16); };

  var placing = false;
  function schedulePlace() {
    if (placing || !wrap) return;
    placing = true;
    raf(function () { placing = false; place(); });
  }

  function getWrap() {
    if (wrap && wrap.parentNode) return wrap;
    if (!d.body) return null;
    injectCSS();
    wrap = d.createElement("div");
    wrap.className = "sdt-wrap" + (THEME === "navy" ? " navy" : "");
    wrap.setAttribute("aria-live", "polite");
    wrap.setAttribute("aria-atomic", "false");

    var bs = wrap.style;
    bs.setProperty("--brand", BRAND.primary);
    bs.setProperty("--navy1", BRAND.navy1);
    bs.setProperty("--navy2", BRAND.navy2);
    bs.setProperty("--ink", BRAND.ink);
    bs.setProperty("--mute", BRAND.mute);
    bs.setProperty("--faint", BRAND.faint);
    bs.setProperty("--tint", BRAND.tint);
    bs.setProperty("--line", BRAND.line);

    d.body.appendChild(wrap);
    place();
    return wrap;
  }

  /* ---------- util ---------- */
  function norm(type) {
    type = String(type == null ? "" : type).toLowerCase();
    if (type === "danger" || type === "err" || type === "bad" || type === "fail" || type === "failed") return "error";
    if (type === "ok" || type === "done") return "success";
    if (type === "warn") return "warning";
    return TYPES[type] ? type : "";
  }

  function guess(msg) {
    var s = String(msg == null ? "" : msg).toLowerCase();
    if (/gagal|error|salah|tidak bisa|tidak dapat|tidak ditemukan|ditolak|kesalahan|tidak valid|terputus|kedaluwarsa|expired/.test(s)) return "error";
    if (/berhasil|tersimpan|terkirim|dibuat|dihapus|diperbarui|diganti|dimasukkan|disalin|dikonfirmasi|diupload|diunggah|selesai|dibatalkan|diteruskan|dikirim/.test(s)) return "success";
    if (/wajib|harus|pilih|lengkapi|belum|terkunci|tidak ada|tidak tersedia|maksimal|melebihi|dilewati|format|kosong|masih|tidak boleh|isi /.test(s)) return "warning";
    return "info";
  }

  function extend(a, b) {
    for (var k in b) { if (Object.prototype.hasOwnProperty.call(b, k)) a[k] = b[k]; }
    return a;
  }

  function pad2(n) { return (n < 10 ? "0" : "") + n; }

  function timeLabel() {
    var n = new Date();
    return pad2(n.getHours()) + ":" + pad2(n.getMinutes());
  }

  function liveList() {
    if (!wrap) return [];
    var out = [];
    for (var i = 0; i < wrap.children.length; i++) {
      var c = wrap.children[i];
      if (c.classList && c.classList.contains("sdt") && !c._gone) out.push(c);
    }
    return out;
  }

  function beep(type) {
    if (!SOUND) return;
    try {
      var AC = w.AudioContext || w.webkitAudioContext;
      if (!AC) return;
      audio = audio || new AC();
      if (audio.state === "suspended" && audio.resume) audio.resume();
      var f = TYPES[type].snd, n = audio.currentTime;
      var o = audio.createOscillator(), g = audio.createGain();
      o.type = "sine";
      o.frequency.setValueAtTime(f[0], n);
      o.frequency.setValueAtTime(f[1], n + 0.09);
      g.gain.setValueAtTime(0.0001, n);
      g.gain.exponentialRampToValueAtTime(0.07, n + 0.02);
      g.gain.exponentialRampToValueAtTime(0.0001, n + 0.24);
      o.connect(g); g.connect(audio.destination);
      o.start(n); o.stop(n + 0.26);
    } catch (e) { /* abaikan */ }
  }

  function syncClear() {
    if (!wrap) return;
    var many = liveList().length >= 3;
    if (many && !clearBtn) {
      clearBtn = d.createElement("button");
      clearBtn.type = "button";
      clearBtn.className = "sdt-clear";
      clearBtn.textContent = "Tutup semua";
      clearBtn.addEventListener("click", clearAll);
      wrap.appendChild(clearBtn);
    } else if (!many && clearBtn) {
      if (clearBtn.parentNode) clearBtn.parentNode.removeChild(clearBtn);
      clearBtn = null;
    }
  }

  function drain() {
    while (queue.length && liveList().length < MAX_VISIBLE) show(queue.shift());
    syncClear();
  }

  function close(el, swipeDir) {
    if (!el || el._gone) return;
    el._gone = true;
    clearTimeout(el._t);
    el.classList.remove("is-in", "is-drag");
    if (swipeDir) {
      el.style.transform = "";
      el.style.opacity = "";
      el.style.setProperty("--sx", swipeDir > 0 ? "120%" : "-120%");
      el.classList.add("is-swipe");
    }
    el.classList.add("is-out");
    syncClear();

    /* setelah meluncur keluar, tinggi menciut supaya toast lain turun mulus */
    setTimeout(function () {
      if (!el.parentNode) return;
      el.style.maxHeight = el.offsetHeight + "px";
      void el.offsetHeight;
      el.classList.add("is-collapse");
    }, REDUCED ? 0 : 260);

    setTimeout(drain, REDUCED ? 80 : 360);
    setTimeout(function () {
      if (el.parentNode) el.parentNode.removeChild(el);
      drain();
    }, REDUCED ? 260 : 600);
  }

  function arm(el, ms) {
    clearTimeout(el._t);
    el._left = ms;
    el._t0 = Date.now();
    el._t = setTimeout(function () { close(el); }, ms);
  }

  function pause(el) {
    if (!el._ms || el._gone || el._holding) return;
    el._holding = true;
    clearTimeout(el._t);
    el._left = Math.max(400, el._left - (Date.now() - el._t0));
    el.classList.add("is-paused");
  }

  function resume(el) {
    if (!el._ms || el._gone || !el._holding) return;
    el._holding = false;
    el.classList.remove("is-paused");
    el._t0 = Date.now();
    el._t = setTimeout(function () { close(el); }, el._left);
  }

  function enableSwipe(el) {
    var startX = 0, dx = 0, dragging = false, pid = null;
    el.addEventListener("pointerdown", function (e) {
      if (e.button != null && e.button !== 0) return;
      if (e.target && e.target.closest && e.target.closest("button,a")) return;
      dragging = true; dx = 0; startX = e.clientX; pid = e.pointerId;
      try { el.setPointerCapture(pid); } catch (err) { /* abaikan */ }
      el.classList.add("is-drag");
      pause(el);
    });
    el.addEventListener("pointermove", function (e) {
      if (!dragging) return;
      dx = e.clientX - startX;
      el.style.transform = "translateX(" + dx + "px)";
      el.style.opacity = String(Math.max(0.25, 1 - Math.abs(dx) / 260));
    });
    function end() {
      if (!dragging) return;
      dragging = false;
      try { el.releasePointerCapture(pid); } catch (err) { /* abaikan */ }
      if (Math.abs(dx) > 90) { close(el, dx > 0 ? 1 : -1); return; }
      el.classList.remove("is-drag");
      el.style.transform = "";
      el.style.opacity = "";
      resume(el);
    }
    el.addEventListener("pointerup", end);
    el.addEventListener("pointercancel", end);
  }

  function restartAnim(node) {
    if (!node) return;
    node.style.animation = "none";
    void node.offsetWidth;
    node.style.animation = "";
  }

  function bump(el, ms) {
    el._n = (el._n || 1) + 1;
    var c = el.querySelector(".sdt__count");
    if (c) c.textContent = "\u00D7" + el._n;
    el.classList.add("has-count");
    el.classList.remove("is-bump");
    void el.offsetWidth;
    el.classList.add("is-bump");
    setTimeout(function () { el.classList.remove("is-bump"); }, 420);

    restartAnim(el.querySelector(".sdt__bar"));

    if (ms > 0 && !el._holding) arm(el, ms);
    else if (ms > 0) el._left = ms;
  }

  /* ---------- inti ---------- */
  function show(o) {
    o = o || {};
    var message = o.message == null ? "" : String(o.message);
    var type = norm(o.type) || guess(message);
    var cfg = TYPES[type];
    var title = o.title != null && o.title !== "" ? String(o.title) : autoTitle(type, message);

    /* semua toast hilang dalam DURATION (4 detik); duration:0 = tetap tampil sampai ditutup */
    var ms = (o.duration != null && Number(o.duration) === 0) ? 0 : DURATION;

    var host = getWrap();
    if (!host) { pending.push(o); return null; }

    var key = type + "|" + title + "|" + message;
    var lives = liveList();
    for (var i = 0; i < lives.length; i++) {
      if (lives[i]._key === key) { bump(lives[i], ms); beep(type); return lives[i]; }
    }
    if (lives.length >= MAX_VISIBLE) { queue.push(o); return null; }

    var act = null;
    var a = o.action && typeof o.action === "object" ? o.action : null;
    var label = (a && a.label) || o.actionText || "";
    if (typeof label === "string" && label.replace(/\s/g, "")) {
      act = {
        label: label,
        onClick: (a && a.onClick) || o.onAction || null,
        url: (a && a.href) || o.actionUrl || ""
      };
    }

    var el = d.createElement("div");
    el.className = "sdt sdt--" + type + (ms === 0 ? " is-sticky" : "") + (o.tag ? " has-tag" : "");
    el.setAttribute("role", cfg.role);
    el._key = key;

    var ic = d.createElement("div");
    ic.className = "sdt__icon";
    ic.innerHTML = pickGlyph(type, title, message, o.icon);

    var body = d.createElement("div");
    body.className = "sdt__body";

    var head = d.createElement("div");
    head.className = "sdt__head";
    var htext = d.createElement("div");
    htext.className = "sdt__headtext";

    /* baris kecil "SIMDOTEK · 14:30" */
    var eb = d.createElement("div");
    eb.className = "sdt__eyebrow";
    eb.appendChild(d.createTextNode("SIMDOTEK"));
    eb.appendChild(d.createElement("i"));
    var tm = d.createElement("span");
    tm.className = "sdt__time";
    tm.innerHTML = CLOCK;
    tm.appendChild(d.createTextNode(o.time ? String(o.time) : timeLabel()));
    eb.appendChild(tm);
    htext.appendChild(eb);

    var tb = d.createElement("div");
    tb.className = "sdt__titlebox";
    if (o.tag) {
      var tg = d.createElement("span");
      tg.className = "sdt__tag";
      tg.textContent = String(o.tag);
      tb.appendChild(tg);
    }
    var h = d.createElement("p");
    h.className = "sdt__title";
    h.textContent = title;
    tb.appendChild(h);
    var cn = d.createElement("span");
    cn.className = "sdt__count";
    tb.appendChild(cn);

    var x = d.createElement("button");
    x.type = "button";
    x.className = "sdt__close";
    x.setAttribute("aria-label", "Tutup notifikasi");
    x.innerHTML = ICONS.close;
    x.addEventListener("click", function (e) { if (e && e.stopPropagation) e.stopPropagation(); close(el); });

    htext.appendChild(tb);
    head.appendChild(htext);
    head.appendChild(x);
    body.appendChild(head);

    if (message) {
      var p = d.createElement("p");
      p.className = "sdt__msg";
      if (o.html === true) p.innerHTML = message; else p.textContent = message;
      body.appendChild(p);
    }

    if (act) {
      var foot = d.createElement("div");
      foot.className = "sdt__foot";
      var btn = d.createElement("button");
      btn.type = "button";
      btn.className = "sdt__btn";
      btn.textContent = act.label;
      btn.addEventListener("click", function (e) {
        if (e && e.stopPropagation) e.stopPropagation();
        if (typeof act.onClick === "function") act.onClick();
        else if (act.url) w.location.href = act.url;
        close(el);
      });
      foot.appendChild(btn);
      body.appendChild(foot);
    }

    var bar = d.createElement("div");
    bar.className = "sdt__bar";

    el.appendChild(ic);
    el.appendChild(body);
    el.appendChild(bar);

    if (ms > 0) {
      el.setAttribute("style", "--ms:" + ms + "ms");
      el._ms = ms;
      el.addEventListener("mouseenter", function () { pause(el); });
      el.addEventListener("mouseleave", function () { resume(el); });
      el.addEventListener("focusin", function () { pause(el); });
      el.addEventListener("focusout", function () { resume(el); });
    }
    enableSwipe(el);

    host.appendChild(el);
    place();
    if (ms > 0) arm(el, ms);
    beep(type);

    raf(function () { raf(function () { el.classList.add("is-in"); }); });

    syncClear();
    return el;
  }

  function flush() {
    if (!pending.length || !getWrap()) return;
    var q = pending.splice(0, pending.length);
    q.forEach(function (o) { show(o); });
  }

  function clearAll() {
    queue.length = 0;
    liveList().forEach(function (el, i) {
      setTimeout(function () { close(el); }, REDUCED ? 0 : i * 60);
    });
  }

  /* ---------- konfirmasi (pengganti confirm() bawaan, gaya sama dengan toast) ----------
   *   if (!(await simConfirm("Hapus barang ini?\n\nTidak bisa dibatalkan."))) return;
   * Baris pertama pesan = judul, sisanya = penjelasan. Resolve true (OK) / false (Batal).
   * Opsi: { title, okText, cancelText, type: "danger" | "warning" | "info" | "success" }
   */
  var CONFIRM_CSS = [
    ".sdc-ov{position:fixed;inset:0;z-index:2147483001;display:flex;align-items:center;justify-content:center;padding:16px;background:rgba(7,26,63,.42);-webkit-backdrop-filter:blur(3px);backdrop-filter:blur(3px);font-family:'Poppins','Inter',system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;opacity:0;transition:opacity .2s ease}",
    ".sdc-ov.is-in{opacity:1}",
    ".sdc{--c:var(--brand);--band:linear-gradient(160deg,var(--navy1) 0%,var(--navy2) 45%,var(--brand) 100%);--soft:color-mix(in srgb,var(--c) 11%,#ffffff);position:relative;width:min(440px,100%);display:flex;gap:14px;padding:20px 20px 18px 25px;background:radial-gradient(130% 120% at 100% 0%,var(--soft) 0%,rgba(255,255,255,0) 58%),#ffffff;border:1px solid var(--line);border-radius:18px;box-shadow:0 30px 60px -20px rgba(7,26,63,.5),0 4px 12px rgba(7,26,63,.08);overflow:hidden;transform:translateY(10px) scale(.97);transition:transform .35s cubic-bezier(.22,1,.36,1)}",
    ".sdc-ov.is-in .sdc{transform:none}",
    ".sdc::before{content:'';position:absolute;left:0;top:0;bottom:0;width:5px;background:var(--band)}",
    ".sdc--danger{--c:#dc2626;--band:linear-gradient(160deg,#5b0f1a 0%,#b91c1c 45%,#f05252 100%)}",
    ".sdc--warning{--c:#d97706;--band:linear-gradient(160deg,#7a3306 0%,#c2410c 45%,#f59e0b 100%)}",
    ".sdc--success{--c:#0b8a5a;--band:linear-gradient(160deg,#053b2b 0%,#0b6b4b 45%,#22a06b 100%)}",
    ".sdc__icon{flex:0 0 auto;width:44px;height:44px;border-radius:13px;display:flex;align-items:center;justify-content:center;background:var(--band);color:#fff;box-shadow:0 8px 16px -6px color-mix(in srgb,var(--c) 70%,transparent),inset 0 1px 0 rgba(255,255,255,.25)}",
    ".sdc__icon svg{width:21px;height:21px;display:block}",
    ".sdc__body{flex:1 1 auto;min-width:0}",
    ".sdc__eyebrow{font-size:9.5px;font-weight:700;letter-spacing:.14em;line-height:1.6;text-transform:uppercase;color:var(--c)}",
    ".sdc__title{margin:1px 0 0;font-size:15px;font-weight:700;line-height:1.4;letter-spacing:-.01em;color:var(--ink);word-break:break-word}",
    ".sdc__msg{margin:6px 0 0;font-size:12.5px;line-height:1.6;color:var(--mute);white-space:pre-line;word-break:break-word;max-height:40vh;overflow-y:auto}",
    ".sdc__foot{display:flex;justify-content:flex-end;gap:8px;margin-top:18px;flex-wrap:wrap}",
    ".sdc__btn{display:inline-flex;align-items:center;justify-content:center;min-width:92px;padding:9px 18px;border-radius:11px;font-family:inherit;font-size:12.5px;font-weight:600;line-height:1.3;cursor:pointer;transition:filter .2s,background .2s,transform .15s}",
    ".sdc__btn:active{transform:scale(.96)}",
    ".sdc__btn--no{border:1px solid var(--line);background:#fff;color:var(--ink)}",
    ".sdc__btn--no:hover{background:#f3f6fb}",
    ".sdc__btn--ok{border:0;background:var(--band);color:#fff;box-shadow:0 8px 16px -8px color-mix(in srgb,var(--c) 75%,transparent)}",
    ".sdc__btn--ok:hover{filter:brightness(1.12)}",
    ".sdc__btn:focus-visible{outline:2px solid var(--c);outline-offset:2px}",
    "@media (max-width:575.98px){.sdc{padding:18px 16px 16px 21px;gap:12px}.sdc__icon{width:38px;height:38px}.sdc__foot .sdc__btn{flex:1}}",
    "@media (prefers-reduced-motion:reduce){.sdc-ov,.sdc{transition:none}}"
  ].join("\n");
  var confirmCssDone = false;
  var Q_ICON = SVG_OPEN + '<path d="M9.2 9.2a2.9 2.9 0 0 1 5.6 1.1c0 2-2.8 2.4-2.8 4.3"/><circle cx="12" cy="17.7" r=".9" fill="currentColor"/></svg>';

  /* jenis, ikon dan teks tombol ditebak dari kata pertama judul */
  function confirmKind(title) {
    var s = String(title).toLowerCase().replace(/^\s+/, "");
    if (/^(hapus|delete)/.test(s)) return { type: "danger", icon: iconSvg("trash"), ok: "Hapus" };
    if (/^tolak/.test(s)) return { type: "danger", icon: ICONS.warning, ok: "Tolak" };
    if (/^batalkan/.test(s)) return { type: "warning", icon: ICONS.warning, ok: "Ya, Batalkan" };
    if (/^(bersihkan|kosongkan)/.test(s)) return { type: "warning", icon: ICONS.warning, ok: "Bersihkan" };
    if (/^(membatalkan|perubahan belum|isi form)/.test(s)) return { type: "warning", icon: ICONS.warning, ok: "Ya, Lanjutkan" };
    if (/^kirim/.test(s)) return { type: "info", icon: iconSvg("send"), ok: "Kirim" };
    if (/^(setujui|tandai|konfirmasi)/.test(s)) return { type: "success", icon: ICONS.success, ok: "Ya, Lanjutkan" };
    return { type: "info", icon: Q_ICON, ok: "Ya, Lanjutkan" };
  }

  function confirmBox(message, opts) {
    opts = opts && typeof opts === "object" ? opts : {};
    return new Promise(function (resolve) {
      if (!d.body) { resolve(true); return; }
      if (!confirmCssDone) {
        var st = d.createElement("style");
        st.id = "sdc-style";
        st.appendChild(d.createTextNode(CONFIRM_CSS));
        (d.head || d.documentElement).appendChild(st);
        confirmCssDone = true;
      }
      var text = String(message == null ? "" : message).replace(/\r/g, "");
      var nl = text.indexOf("\n");
      var title = opts.title != null ? String(opts.title) : (nl < 0 ? text : text.slice(0, nl));
      var desc = opts.title != null ? text : (nl < 0 ? "" : text.slice(nl + 1).replace(/^\n+/, ""));
      var k = confirmKind(title);
      var type = opts.type || k.type;

      var ov = d.createElement("div");
      ov.className = "sdc-ov";
      var bs = ov.style;
      bs.setProperty("--brand", BRAND.primary);
      bs.setProperty("--navy1", BRAND.navy1);
      bs.setProperty("--navy2", BRAND.navy2);
      bs.setProperty("--ink", BRAND.ink);
      bs.setProperty("--mute", BRAND.mute);
      bs.setProperty("--line", BRAND.line);

      var box = d.createElement("div");
      box.className = "sdc sdc--" + type;
      box.setAttribute("role", "alertdialog");
      box.setAttribute("aria-modal", "true");

      var ic = d.createElement("div");
      ic.className = "sdc__icon";
      ic.innerHTML = opts.type ? (type === "danger" ? iconSvg("trash") : Q_ICON) : k.icon;

      var body = d.createElement("div");
      body.className = "sdc__body";
      var eb = d.createElement("div");
      eb.className = "sdc__eyebrow";
      eb.textContent = "SIMDOTEK · Konfirmasi";
      var h = d.createElement("p");
      h.className = "sdc__title";
      h.id = "sdc-t-" + Date.now();
      h.textContent = title;
      box.setAttribute("aria-labelledby", h.id);
      body.appendChild(eb);
      body.appendChild(h);
      if (desc) {
        var p = d.createElement("p");
        p.className = "sdc__msg";
        p.textContent = desc;
        body.appendChild(p);
      }

      var foot = d.createElement("div");
      foot.className = "sdc__foot";
      var no = d.createElement("button");
      no.type = "button";
      no.className = "sdc__btn sdc__btn--no";
      no.textContent = opts.cancelText || "Batal";
      var ok = d.createElement("button");
      ok.type = "button";
      ok.className = "sdc__btn sdc__btn--ok";
      ok.textContent = opts.okText || k.ok;
      foot.appendChild(no);
      foot.appendChild(ok);
      body.appendChild(foot);

      box.appendChild(ic);
      box.appendChild(body);
      ov.appendChild(box);

      var lastFocus = d.activeElement;
      var done = false;
      function finish(v) {
        if (done) return;
        done = true;
        d.removeEventListener("keydown", onKey, true);
        ov.classList.remove("is-in");
        setTimeout(function () { if (ov.parentNode) ov.parentNode.removeChild(ov); }, REDUCED ? 0 : 200);
        try { if (lastFocus && lastFocus.focus) lastFocus.focus(); } catch (e) { /* abaikan */ }
        resolve(v);
      }
      function onKey(e) {
        if (e.key === "Escape") { e.preventDefault(); e.stopPropagation(); finish(false); }
        else if (e.key === "Enter" && d.activeElement !== no) { e.preventDefault(); e.stopPropagation(); finish(true); }
        else if (e.key === "Tab") {   // fokus tetap di dalam jendela
          e.preventDefault();
          (d.activeElement === ok ? no : ok).focus();
        }
      }
      no.addEventListener("click", function () { finish(false); });
      ok.addEventListener("click", function () { finish(true); });
      ov.addEventListener("mousedown", function (e) { if (e.target === ov) finish(false); });
      d.addEventListener("keydown", onKey, true);

      d.body.appendChild(ov);
      raf(function () { raf(function () { ov.classList.add("is-in"); }); });
      (type === "danger" ? no : ok).focus();   // hapus/tolak: Enter tidak langsung menghapus
    });
  }
  w.simConfirm = confirmBox;

  /* ---------- API publik ---------- */
  w.showToast = function (a1, a2, a3, a4, a5) {
    if (a1 && typeof a1 === "object") return show(a1);
    var o = { message: a1, type: a2 };
    if (typeof a3 === "number") {
      o.duration = a3;
      if (a4 && typeof a4 === "object") o.action = a4;
    } else {
      if (a3 != null) o.title = a3;
      if (a4 != null) o.duration = a4;
      if (a5 && typeof a5 === "object") o.action = a5;
    }
    return show(o);
  };

  w.clearAllToasts = clearAll;

  function sim(type) {
    return function (title, message, opts) {
      return show(extend({ type: type, title: title, message: message }, opts && typeof opts === "object" ? opts : {}));
    };
  }
  w.SimToast = { show: show, success: sim("success"), warning: sim("warning"), error: sim("error"), info: sim("info"), clear: clearAll };

  function trd(type) {
    return function (message, opts) {
      return show(extend({ type: type, message: message }, opts && typeof opts === "object" ? opts : {}));
    };
  }
  w.TRDToast = {
    __v: 50,
    show: show,
    success: trd("success"),
    error: trd("error"),
    warning: trd("warning"),
    info: trd("info"),
    auto: function (message, opts) {
      return show(extend({ type: guess(message), message: message }, opts && typeof opts === "object" ? opts : {}));
    },
    guess: guess,
    clear: clearAll
  };

  w.alert = function (message) {
    show({ message: message == null ? "" : String(message) });
  };

  d.addEventListener("keydown", function (e) {
    if (e.key !== "Escape") return;
    var l = liveList();
    if (l.length) close(l[l.length - 1]);
  });

  d.addEventListener("visibilitychange", function () {
    var l = liveList();
    for (var i = 0; i < l.length; i++) { if (d.hidden) pause(l[i]); else resume(l[i]); }
  });

  if (w.addEventListener) {
    w.addEventListener("scroll", schedulePlace, true);
    w.addEventListener("resize", schedulePlace);
  }

  if (d.readyState === "loading") d.addEventListener("DOMContentLoaded", flush);
  else flush();
})(window, document);