/* =====================================================
   TAMPILAN HP — tombol ☰ untuk membuka menu samping sebagai laci.
   Pasangannya mobile.css. Cukup dimuat sekali di akhir <body>; di layar lebar tidak terlihat.
===================================================== */
(function () {
  "use strict";

  function setup() {
    var sidebar = document.querySelector(".sidebar");
    var topbar = document.querySelector(".topbar");
    if (!sidebar || !topbar || document.querySelector(".m-nav-toggle")) return;

    var toggle = document.createElement("button");
    toggle.type = "button";
    toggle.className = "m-nav-toggle";
    toggle.setAttribute("aria-label", "Buka menu");
    toggle.innerHTML = '<i class="fa-solid fa-bars"></i>';
    topbar.insertBefore(toggle, topbar.firstChild);

    var close = document.createElement("button");
    close.type = "button";
    close.className = "m-nav-close";
    close.setAttribute("aria-label", "Tutup menu");
    close.innerHTML = '<i class="fa-solid fa-xmark"></i>';
    sidebar.appendChild(close);

    var backdrop = document.createElement("div");
    backdrop.className = "m-nav-backdrop";
    document.body.appendChild(backdrop);

    function open() { document.body.classList.add("m-nav-open"); }
    function shut() { document.body.classList.remove("m-nav-open"); }

    toggle.addEventListener("click", open);
    close.addEventListener("click", shut);
    backdrop.addEventListener("click", shut);
    document.addEventListener("keydown", function (e) { if (e.key === "Escape") shut(); });
    // pindah halaman lewat menu: laci ditutup dulu
    sidebar.addEventListener("click", function (e) { if (e.target.closest("a")) shut(); });
    // layar diputar/dilebarkan ke mode desktop: laci tidak boleh tertinggal terbuka
    window.addEventListener("resize", function () { if (window.innerWidth > 768) shut(); });
  }

  /* Tabel ber-class "m-cards": di HP tiap baris tampil sebagai kartu (lihat mobile.css).
     Tiap sel diberi data-label = judul kolomnya; diulang otomatis setiap isi tabel diganti JS halaman. */
  function labelCards() {
    document.querySelectorAll("table.m-cards").forEach(function (table) {
      var heads = Array.prototype.map.call(table.querySelectorAll("thead th"), function (th) { return th.textContent.trim(); });
      function label() {
        table.querySelectorAll("tbody tr").forEach(function (tr) {
          var col = 0;
          Array.prototype.forEach.call(tr.children, function (td) {
            if (!td.hasAttribute("data-label")) td.setAttribute("data-label", heads[col] || "");
            col += td.colSpan || 1;
          });
        });
      }
      label();
      Array.prototype.forEach.call(table.tBodies, function (tb) {
        new MutationObserver(label).observe(tb, { childList: true });
      });
    });
  }

  function init() { setup(); labelCards(); }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init);
  else init();
})();
