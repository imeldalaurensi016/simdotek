/* ---- Auto-muat toast.js (cukup sekali di sini, otomatis berlaku di semua halaman) ---- */
(function () {
    // cadangan sampai toast.js termuat (toast.js menggantinya dengan jendela konfirmasi bergaya SIMDOTEK)
    if (!window.simConfirm) window.simConfirm = function (m) { return Promise.resolve(window.confirm(m)); };
    if (window.TRDToast || document.getElementById("trd-toast-loader")) return;
    var cs = document.currentScript;
    if (!cs || !cs.src) return;
    // toast.js ada di folder utama; kalau file ini ada di subfolder (notifications/) naik 1 level
    var url = new URL(cs.getAttribute("data-toast") || (/\/notifications\/[^\/]*$/.test(cs.src) ? "../toast.js" : "toast.js"), cs.src).href;
    if (document.readyState === "loading" && !cs.async && !cs.defer) {
        // dimuat sinkron: TRDToast & alert() sudah siap sebelum script halaman berikutnya jalan
        document.write('<script id="trd-toast-loader" src="' + url + '"><\/script>');
    } else {
        var s = document.createElement("script");
        s.id = "trd-toast-loader";
        s.src = url;
        (document.head || document.documentElement).appendChild(s);
    }
})();

(function () {
    function cariLonceng() {
        const el = document.querySelector(
            ".fa-bell, .notif-bell, .notification-bell, #notifBell, .bell"
        );
        if (!el) return null;
        return el.closest(".icon-btn, button, a") || el.parentElement;
    }

    function pasangJam() {
        if (document.getElementById("headerClock")) return;

        const lama = document.getElementById("sidebarClock");
        if (lama) lama.remove();

        const lonceng = cariLonceng();
        if (!lonceng) {
            console.warn("Lonceng tidak ditemukan, cek selector di cariLonceng()");
            return;
        }

        const clock = document.createElement("div");
        clock.id = "headerClock";
        clock.className = "header-clock";
        // jam analog kecil (jarum jam/menit/detik digerakkan di updateJam) + jam digital & tanggal
        clock.innerHTML = `
            <div class="hc-icon hc-analog" aria-hidden="true">
                <span class="hc-tick t12"></span><span class="hc-tick t3"></span><span class="hc-tick t6"></span><span class="hc-tick t9"></span>
                <span class="hc-hand hc-h" id="hcHandH"></span>
                <span class="hc-hand hc-m" id="hcHandM"></span>
                <span class="hc-hand hc-s" id="hcHandS"></span>
                <span class="hc-pin"></span>
            </div>
            <div class="hc-info">
                <div class="hc-time">
                    <span id="hcHM">00:00</span><span class="hc-sec" id="hcSec">:00</span>
                </div>
                <div class="hc-date" id="hcDate">Memuat...</div>
            </div>
        `;

        lonceng.insertAdjacentElement("beforebegin", clock);

        const parent = clock.parentElement;
        if (parent) {
            parent.style.display = "flex";
            parent.style.alignItems = "center";
            parent.style.gap = "16px";
        }

        const pad = (n) => String(n).padStart(2, "0");

        function updateJam() {
            const now = new Date();
            document.getElementById("hcHM").textContent =
                pad(now.getHours()) + ":" + pad(now.getMinutes());
            document.getElementById("hcSec").textContent = ":" + pad(now.getSeconds());
            document.getElementById("hcDate").textContent =
                now.toLocaleDateString("id-ID", {
                    weekday: "short", day: "numeric", month: "short", year: "numeric"
                });

            const s = now.getSeconds(), m = now.getMinutes() + s / 60, h = (now.getHours() % 12) + m / 60;
            document.getElementById("hcHandH").style.transform = "rotate(" + (h * 30) + "deg)";
            document.getElementById("hcHandM").style.transform = "rotate(" + (m * 6) + "deg)";
            document.getElementById("hcHandS").style.transform = "rotate(" + (s * 6) + "deg)";
        }

        updateJam();
        setInterval(updateJam, 1000);
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", pasangJam);
    } else {
        pasangJam();
    }
})();