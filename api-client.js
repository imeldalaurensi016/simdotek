/* =====================================================
   API CLIENT — SIMDOTEK
   Dipakai oleh dashboard & menu project divisi:
   Produksi, Nesting, Electrical, QC.
===================================================== */
(function (w) {
    "use strict";

    var cache = { projects: [], loaded: false, error: null };
    var inflight = null;

    var BULAN = ["Januari", "Februari", "Maret", "April", "Mei", "Juni",
        "Juli", "Agustus", "September", "Oktober", "November", "Desember"];

    function esc(str) {
        var d = document.createElement("div");
        d.textContent = (str === null || str === undefined) ? "" : str;
        return d.innerHTML;
    }

    function formatDate(mysqlDate) {
        if (!mysqlDate) return "-";
        var d = new Date(String(mysqlDate).replace(" ", "T"));
        if (isNaN(d.getTime())) return String(mysqlDate);
        return d.getDate() + " " + BULAN[d.getMonth()] + " " + d.getFullYear() +
            " • " + String(d.getHours()).padStart(2, "0") + ":" +
            String(d.getMinutes()).padStart(2, "0");
    }

    function goLogin() {
        try { sessionStorage.clear(); } catch (e) { }
        w.location.replace("index.html");
    }

    function requireRole(role) {
        var ok = sessionStorage.getItem("trd_logged_in") === "true" &&
            sessionStorage.getItem("trd_user_role") === role;
        if (!ok) w.location.replace("index.html");
        return ok;
    }

    function logout(extraKeys) {
        fetch("auth/logout.php", { method: "POST", credentials: "same-origin" })
            .catch(function () { })
            .then(function () {
                ["trd_logged_in", "trd_user_role", "trd_user_email"]
                    .concat(extraKeys || [])
                    .forEach(function (k) { sessionStorage.removeItem(k); });
                w.location.replace("index.html");
            });
    }

    async function fetchJSON(url, opts) {
        opts = Object.assign({ credentials: "same-origin", cache: "no-store" }, opts || {});
        var res = await fetch(url, opts);
        var data = null;
        try { data = await res.json(); } catch (e) { }
        if (res.status === 401) {
            goLogin();
            throw new Error("Sesi login berakhir. Silakan login kembali.");
        }
        if (!res.ok || !data || data.success === false) {
            throw new Error((data && data.message) || ("Request gagal (HTTP " + res.status + ")."));
        }
        return data;
    }

    function normalize(p) {
        p.kok = Array.isArray(p.kok) ? p.kok : [];
        p.nesting = Array.isArray(p.nesting) ? p.nesting : [];
        p.time_schedule = Array.isArray(p.time_schedule) ? p.time_schedule : [];
        p.s_curve = Array.isArray(p.s_curve) ? p.s_curve : [];
        p.drawings = Array.isArray(p.drawings) ? p.drawings : [];

        // Drawing AKTIF yang file-nya boleh dibuka role ini
        // (server sudah mengosongkan pdf_path / dwg_path untuk slot yang tidak boleh)
        p.activeDrawings = p.drawings
            .map(function (g) { return g && g.active; })
            .filter(function (d) { return d && (d.pdf_path || d.dwg_path); });

        // jumlah drawing di kartu project = drawing aktif + file pintasan Folder Drafter
        p.drawingCount = p.activeDrawings.length + (Number(p.shortcut_drawing_count) || 0);

        p.activeKok = p.kok[0] || null;
        p.activeNesting = p.nesting[0] || null;
        p.activeTs = p.time_schedule[0] || null;
        p.activeSCurve = p.s_curve[0] || null;
        return p;
    }

    function loadProjects() {
        if (inflight) return inflight;
        inflight = fetchJSON("project/list.php")
            .then(function (r) {
                cache.projects = (r.data || []).map(normalize);
                cache.loaded = true;
                cache.error = null;
                return cache.projects;
            })
            .catch(function (e) { cache.error = e; throw e; })
            .then(function (v) { inflight = null; return v; },
                function (e) { inflight = null; throw e; });
        return inflight;
    }

    function watchProjects(render, opts) {
        opts = opts || {};
        var ms = opts.interval || 15000;

        function tick() {
            return loadProjects()
                .then(function () { render(cache.projects); })
                .catch(function (e) {
                    console.error("[SIMDOTEK] gagal memuat project:", e);
                    if (typeof opts.onError === "function") opts.onError(e, cache.loaded);
                });
        }

        tick();
        var timer = setInterval(function () { if (!document.hidden) tick(); }, ms);
        document.addEventListener("visibilitychange", function () {
            if (!document.hidden) tick();
        });
        return { refresh: tick, stop: function () { clearInterval(timer); } };
    }

    function getProjects() { return cache.projects; }

    function getProjectByPO(po) {
        for (var i = 0; i < cache.projects.length; i++) {
            if (cache.projects[i].po_number === po) return cache.projects[i];
        }
        return null;
    }

    function showError(containerId, err) {
        var el = document.getElementById(containerId);
        if (!el) return;
        el.innerHTML = '<div class="col-12 text-center text-danger py-5">' +
            '<i class="fa-solid fa-triangle-exclamation me-1"></i>Gagal memuat data: ' +
            esc(err && err.message ? err.message : err) + '</div>';
    }

    var URLS = {
        kok: function (f) { return "KOK/file.php?id=" + encodeURIComponent(f.id); },
        nesting: function (f) { return "nesting/file.php?id=" + encodeURIComponent(f.id); },
        time_schedule: function (f) { return "time_schedule/file.php?id=" + encodeURIComponent(f.id); },
        s_curve: function (f) { return "s_curve/file.php?id=" + encodeURIComponent(f.id); }
    };

    function openFile(kind, file, label) {
        if (!file || !file.id || !URLS[kind]) {
            alert((label || "File") + " belum tersedia.");
            return;
        }
        w.open(URLS[kind](file), "_blank");
    }

    function openDrawing(id, type) {
        if (!id) { alert("Drawing belum tersedia."); return; }
        w.open("drawing/file.php?id=" + encodeURIComponent(id) + "&type=" + type, "_blank");
    }

    function drawingLabel(p) {
        var n = (p.activeDrawings || []).length;
        return n > 0 ? "✓ " + n + " drawing" : "Belum ada";
    }

    function revLabel(row) { return "Rev." + (row.revision_number || 0); }

    var NESTING_STATUS = {
        BELUM_DIKERJAKAN: "Belum Dikerjakan",
        PROSES: "Proses",
        SELESAI: "Selesai"
    };

    function fillFileBox(prefix, file, metaLabel) {
        var nameEl = document.getElementById(prefix + "FileName");
        var metaEl = document.getElementById(prefix + "FileMeta");
        var btnEl = document.getElementById(prefix + "FileBtn");
        if (!nameEl || !metaEl || !btnEl) return;
        if (file) {
            nameEl.textContent = file.file_name || "-";
            metaEl.textContent = metaLabel;
            btnEl.style.display = "";
        } else {
            nameEl.textContent = "Belum ada file";
            metaEl.textContent = "-";
            btnEl.style.display = "none";
        }
    }

    function uploadMeta(label, f) {
        return label + " • diupload " + formatDate(f.uploaded_at) +
            (f.uploaded_by_name ? " oleh " + f.uploaded_by_name : "");
    }

    // Daftar SEMUA drawing aktif. anchorId = id elemen di dalam kotak drawing lama.
    function renderDrawingList(anchorId, rows) {
        var anchor = document.getElementById(anchorId);
        if (!anchor) return;
        var box = anchor.closest(".file-box");
        if (!box) return;
        box.style.display = "none";

        var list = document.getElementById("trdDrawingList");
        if (!list) {
            list = document.createElement("div");
            list.id = "trdDrawingList";
            box.parentNode.insertBefore(list, box.nextSibling);
        }

        if (!rows || rows.length === 0) {
            list.innerHTML = '<div class="file-box"><div class="file-info"><div class="file-icon">' +
                '<i class="fa-solid fa-draw-polygon"></i></div><div>' +
                '<div class="file-name">Belum ada file</div><div class="file-meta">-</div></div></div></div>';
            return;
        }

        list.innerHTML = rows.map(function (d) {
            var badge = d.badge
                ? ' <span style="font-size:10px;font-weight:700;color:#a16207;background:#fff4d6;' +
                'padding:2px 7px;border-radius:10px;">' + (d.badge === "baru" ? "Baru" : "Diperbarui") + '</span>'
                : "";
            var btns = "";
            if (d.pdf_path) {
                btns += '<button class="btn-file" type="button" onclick="trdOpenDrawing(' + Number(d.id) + ',\'pdf\')">' +
                    '<i class="fa-solid fa-eye me-1"></i>PDF</button>';
            }
            if (d.dwg_path) {
                btns += '<button class="btn-file" type="button" onclick="trdOpenDrawing(' + Number(d.id) + ',\'dwg\')">' +
                    '<i class="fa-solid fa-eye me-1"></i>DWG</button>';
            }
            return '<div class="file-box" style="margin-bottom:8px;">' +
                '<div class="file-info"><div class="file-icon"><i class="fa-solid fa-draw-polygon"></i></div>' +
                '<div><div class="file-name">' + esc(d.drawing_number) + badge + '</div>' +
                '<div class="file-meta">' + esc(revLabel(d)) + ' • diupload ' + esc(formatDate(d.uploaded_at)) +
                (d.uploaded_by_name ? ' oleh ' + esc(d.uploaded_by_name) : '') + '</div></div></div>' +
                '<div style="display:flex;gap:6px;flex-wrap:wrap;">' + btns + '</div></div>';
        }).join("");
    }

    /* Status project yang sama di semua role:
       Selesai     = PPIC sudah menekan "Konfirmasi Project Selesai" (projects.finished_at terisi)
       Siap Produksi = status READY, selain itu On Process. */
    function projectFinished(p) { return !!(p && p.finished_at); }
    function projectStatusLabel(p) {
        if (projectFinished(p)) return "Selesai";
        return String((p && p.status) || "").toUpperCase() === "READY" ? "Siap Produksi" : "On Process";
    }

    w.trdProjectFinished = projectFinished;
    w.trdProjectStatusLabel = projectStatusLabel;
    w.escapeHtmlTRD = esc;
    w.trdFormatDate = formatDate;
    w.trdRequireRole = requireRole;
    w.trdLogout = logout;
    w.trdFetchJSON = fetchJSON;
    w.trdLoadProjects = loadProjects;
    w.trdWatchProjects = watchProjects;
    w.trdShowError = showError;
    w.trdOpenFile = openFile;
    w.trdOpenDrawing = openDrawing;
    w.trdDrawingLabel = drawingLabel;
    w.trdRevLabel = revLabel;
    w.trdNestingStatus = NESTING_STATUS;
    w.trdFillFileBox = fillFileBox;
    w.trdUploadMeta = uploadMeta;
    w.trdRenderDrawingList = renderDrawingList;
    w.getProjects = getProjects;
    w.getProjectByPO = getProjectByPO;

})(window);