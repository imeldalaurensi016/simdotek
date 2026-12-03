/* =====================================================
   PROFILE ACCOUNT — SIMDOTEK
   Dipakai semua halaman *-profile.html.
   - Guard: hanya role yang sesuai yang boleh membuka halaman.
   - Identitas (nama, username, role) diambil dari sesi login,
     bukan teks statis.
   - Admin yang sedang "berperan" sebagai role lain ditandai jelas.
   - Kartu "Password": hanya Admin yang boleh ganti password; user lain
     mengirim permintaan ke Admin.
   Pemakaian: SimdotekProfile.init("ppic", { logout: true });
===================================================== */
(function (w) {
    "use strict";

    var LABELS = {
        ppic: "PPIC", drafter: "Drafter", engineer: "Engineer",
        produksi: "Produksi", qc: "QC", warehouse: "Warehouse", customer: "Customer"
    };

    function goLogin() {
        try { sessionStorage.clear(); } catch (e) { }
        w.location.replace("index.html");
    }

    function setAll(attr, value) {
        document.querySelectorAll('[data-pf="' + attr + '"]').forEach(function (el) {
            el.textContent = value;
        });
    }


    /* ---------- Kartu "Password" ----------
       Hanya Admin yang dapat mengganti password. User lain mengirim
       permintaan ke Admin lewat auth/request_password.php. */
    function mk(tag, text, css) {
        var e = document.createElement(tag);
        if (text !== undefined) e.textContent = text;
        if (css) e.style.cssText = css;
        return e;
    }

    function mountPasswordCard(isAdmin) {
        var main = document.querySelector("main");
        if (!main || document.getElementById("pwReqCard")) return;

        var card = mk("section", undefined, "margin-top:24px");
        card.className = "section-card mb-4";
        card.id = "pwReqCard";

        var head = mk("div"); head.className = "section-header";
        var hw = mk("div");
        var t = mk("div"); t.className = "section-title";
        var ic = mk("i"); ic.className = "fa-solid fa-key";
        t.appendChild(ic); t.appendChild(document.createTextNode(" Password"));
        var sub = mk("div", isAdmin ? "Pengaturan password dilakukan di Panel Admin"
                                    : "Password hanya dapat diganti oleh Administrator");
        sub.className = "section-subtitle";
        hw.appendChild(t); hw.appendChild(sub); head.appendChild(hw); card.appendChild(head);

        var body = mk("div", undefined, "padding:6px 24px 22px");
        var p = mk("p", undefined, "font-size:13px;color:#56637a;margin:0 0 12px");
        body.appendChild(p);

        if (isAdmin) {
            p.textContent = "Anda masuk sebagai Administrator. Ganti password akun mana pun, dan lihat permintaan dari user, di Panel Admin.";
            var a = mk("a", "Buka Panel Admin", "display:inline-block;background:#0466C8;color:#fff;border-radius:9px;font-size:12.5px;font-weight:600;padding:10px 16px;text-decoration:none");
            a.href = "admin-dashboard.html";
            body.appendChild(a);
            card.appendChild(body); main.appendChild(card);
            return;
        }

        p.textContent = "Ingin mengganti password? Kirim permintaan ke Admin. Admin akan mengatur password baru dan menyampaikannya kepada Anda.";
        var note = mk("textarea", undefined, "width:100%;min-height:70px;border:1px solid #d5ddea;border-radius:9px;padding:10px 12px;font-size:13px;resize:vertical;font-family:inherit");
        note.maxLength = 255; note.placeholder = "Catatan untuk Admin (opsional), mis. lupa password";
        var btn = mk("button", "Kirim Permintaan ke Admin", "margin-top:10px;background:#0466C8;color:#fff;border:0;border-radius:9px;font-size:12.5px;font-weight:600;padding:10px 16px;cursor:pointer");
        btn.type = "button";
        var status = mk("div", undefined, "margin-top:10px;font-size:12.5px;font-weight:600;color:#3b4759");
        body.appendChild(note); body.appendChild(btn); body.appendChild(status);
        card.appendChild(body); main.appendChild(card);

        function setBusy(on) { btn.disabled = on; btn.style.opacity = on ? ".55" : "1"; btn.style.cursor = on ? "not-allowed" : "pointer"; }
        function show(row) {
            note.disabled = false; setBusy(false);
            if (!row) { status.textContent = ""; return; }
            if (row.status === "PENDING") {
                status.textContent = "Permintaan terkirim (" + row.created_at + ") dan menunggu Admin.";
                note.disabled = true; setBusy(true);
            } else if (row.status === "DONE") {
                status.textContent = "Permintaan terakhir sudah diproses Admin (" + (row.handled_at || row.created_at) + "). Tanyakan password baru ke Admin.";
            } else {
                status.textContent = "Permintaan terakhir ditolak Admin. Hubungi Admin secara langsung.";
            }
        }
        function call(opts) {
            return fetch("auth/request_password.php", Object.assign({ credentials: "same-origin", cache: "no-store" }, opts || {}))
                .then(function (r) {
                    if (r.status === 401) { goLogin(); throw new Error("401"); }
                    return r.json().catch(function () { return null; }).then(function (j) { return { ok: r.ok, j: j }; });
                });
        }

        call().then(function (x) { if (x.ok && x.j && x.j.success) show(x.j.data); }).catch(function () { });

        btn.addEventListener("click", function () {
            setBusy(true);
            var fd = new FormData(); fd.append("note", note.value);
            call({ method: "POST", body: fd }).then(function (x) {
                if (x.ok && x.j && x.j.success) {
                    note.value = "";
                    return call().then(function (y) { show(y.j && y.j.data); status.textContent = x.j.message + " " + status.textContent; });
                }
                setBusy(false);
                status.textContent = (x.j && x.j.message) || "Gagal mengirim permintaan.";
            }).catch(function () { setBusy(false); status.textContent = "Gagal menghubungi server."; });
        });
    }

    function init(expectedRole, opts) {
        opts = opts || {};
        var ss = sessionStorage;
        var ok = ss.getItem("trd_logged_in") === "true" &&
                 ss.getItem("trd_user_role") === expectedRole;
        if (!ok) { goLogin(); return false; }

        var name     = ss.getItem("trd_user_name") || LABELS[expectedRole];
        var username = ss.getItem("trd_user_username") || expectedRole;
        var division = ss.getItem("trd_user_division") || expectedRole;

        var roleLabel = LABELS[expectedRole] || expectedRole;
        var initial = null;
        if (division === "electrical") { roleLabel = "Electrical (menu Drafter)"; initial = "E"; }
        if (division === "pc") { roleLabel = "Production Control (Quality Assurance)"; initial = "PC"; }
        else if (division === "qc") { roleLabel = "Quality Control (Quality Assurance)"; initial = "QC"; }
        if (division === "admin") { roleLabel = "Administrator (sebagai " + roleLabel + ")"; initial = "A"; }

        setAll("name", name);
        setAll("username", username);
        setAll("role", roleLabel);
        if (initial) setAll("initial", initial);

        mountPasswordCard(division === "admin");

        if (opts.logout) {
            document.querySelectorAll(".logout-link, #logoutBtn").forEach(function (el) {
                el.addEventListener("click", function (ev) {
                    ev.preventDefault();
                    fetch("auth/logout.php", { method: "POST", credentials: "same-origin" })
                        .catch(function () { })
                        .then(goLogin);
                });
            });
        }
        return true;
    }

    w.SimdotekProfile = { init: init };
})(window);