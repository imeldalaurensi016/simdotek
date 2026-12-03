/* =====================================================
   S-CURVE PREVIEW — SIMDOTEK
   Tampilan S-Curve langsung di halaman, sama seperti di PPIC & Produksi:
   banner project + KPI (Target, Progres Aktual, Deviasi) + grafik Kurva S
   (Rencana vs Realisasi). File bukan template S-Curve -> tabel Excel-nya.
   Gambar / PDF ditampilkan apa adanya.

   Butuh: SheetJS (XLSX) dan Chart.js dimuat lebih dulu.

   SCurvePreview.render({
       el:      elemen tempat tampilan,
       sheetEl: (opsional) elemen pilihan sheet,
       url:     link file (mis. "s_curve/file.php?id=5"),
       file:    {id, file_name, file_type}
   });
===================================================== */
(function (w, d) {
    "use strict";

    var CSS = [
        ".scp-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-bottom:16px}",
        ".scp-kpi{background:linear-gradient(145deg,#f8fbff,#fff);border:1px solid #dbe4ee;border-radius:12px;padding:14px 16px;text-align:center;box-shadow:0 2px 8px rgba(0,27,72,.03)}",
        ".scp-kpi-label{font-size:10.5px;font-weight:700;color:#64748b;letter-spacing:.5px;text-transform:uppercase}",
        ".scp-kpi-val{font-size:22px;font-weight:700;margin-top:4px;font-family:'Inter',sans-serif}",
        ".scp-chart{background:#fff;border:1px solid #dbe4ee;border-radius:12px;padding:18px;margin-bottom:4px;box-shadow:0 2px 10px rgba(0,27,72,.03)}",
        ".scp-banner{padding:10px 14px;background:#f0f7ff;border:1px solid #bfdbfe;border-radius:8px;font-size:11px;color:#1e3a8a;margin-bottom:14px;text-align:left}",
        ".scp-table-wrap{max-height:500px;overflow:auto;border:1px solid #dbe4ee;border-radius:8px;background:#fff;text-align:left}",
        ".scp-table-wrap table{width:100%;border-collapse:collapse;font-size:11px;font-family:'Inter',-apple-system,sans-serif;background:#fff}",
        ".scp-table-wrap th,.scp-table-wrap td{padding:6px 10px;border:1px solid #cbd5e1;white-space:nowrap;color:#1e293b}",
        ".scp-table-wrap tr:hover td{background:#f0f7ff}"
    ].join("\n");
    var cssDone = false;
    function injectCSS() {
        if (cssDone) return;
        var st = d.createElement("style"); st.id = "scp-style"; st.appendChild(d.createTextNode(CSS));
        (d.head || d.documentElement).appendChild(st); cssDone = true;
    }

    function esc(v) {
        return String(v == null ? "" : v).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;").replace(/'/g, "&#039;");
    }
    function extOf(f) { return String((f && f.file_name) || "").split(".").pop().toLowerCase(); }

    /* Sel Excel -> angka persen 0..100 (sama dengan PPIC / Produksi) */
    function cellToPct(cell) {
        if (!cell) return null;
        if (typeof cell.v === "number") {
            var pctFmt = String(cell.z || "").indexOf("%") >= 0 || String(cell.w || "").indexOf("%") >= 0;
            if (pctFmt) return cell.v * 100;
            return Math.abs(cell.v) <= 1 ? cell.v * 100 : cell.v;
        }
        var s = String(cell.w != null ? cell.w : (cell.v != null ? cell.v : "")).trim();
        var n = parseFloat(s.replace(/[^0-9.-]/g, ""));
        if (isNaN(n)) return null;
        if (s.indexOf("%") >= 0) return n;
        return Math.abs(n) <= 1 ? n * 100 : n;
    }

    /* Baca template S-Curve: baris minggu (W1, W2, ...), Kumulatif Rencana & Aktual, KPI di header */
    function extract(ws) {
        if (!ws) return null;
        var range = w.XLSX.utils.decode_range(ws["!ref"] || "A1:Z60");
        var grid = [], rows = [], R, C;
        for (R = range.s.r; R <= range.e.r; ++R) {
            var g = [], t = [];
            for (C = range.s.c; C <= range.e.c; ++C) {
                var cell = ws[w.XLSX.utils.encode_cell({ c: C, r: R })];
                g.push(cell || null);
                t.push(cell ? (cell.w !== undefined ? cell.w : (cell.v !== undefined ? cell.v : "")) : "");
            }
            grid.push(g); rows.push(t);
        }

        var planRow = -1, actRow = -1, weekRow = -1, monthRow = -1, r, c;
        for (r = 0; r < rows.length; r++) {
            var line = rows[r].map(function (x) { return String(x).toLowerCase(); }).join(" ");
            if (planRow === -1 && line.indexOf("kumulatif") >= 0 && line.indexOf("rencana") >= 0) planRow = r;
            if (actRow === -1 && line.indexOf("kumulatif") >= 0 && line.indexOf("aktual") >= 0) actRow = r;
            if (weekRow === -1 && rows[r].filter(function (x) { return /^w\d+$/i.test(String(x).trim()); }).length >= 3) { weekRow = r; monthRow = r - 1; }
        }
        if (weekRow === -1 || (planRow === -1 && actRow === -1)) return null;

        var labels = [], plan = [], act = [], month = "";
        var round2 = function (v) { return Math.round(v * 100) / 100; };
        for (c = 0; c < rows[weekRow].length; c++) {
            if (monthRow >= 0 && rows[monthRow][c]) {
                var mStr = String(rows[monthRow][c]).trim();
                if (mStr.length >= 3 && !/^[0-9]+$/.test(mStr)) { var m = mStr.replace(/[^A-Za-z]/g, "").substring(0, 3); if (m) month = m; }
            }
            var wv = String(rows[weekRow][c] || "").trim();
            if (!/^w\d+$/i.test(wv)) continue;
            labels.push((month ? month + " " : "") + wv.toUpperCase());
            var p = planRow >= 0 ? cellToPct(grid[planRow][c]) : null; plan.push(p === null ? null : round2(p));
            var a = actRow >= 0 ? cellToPct(grid[actRow][c]) : null; act.push(a === null ? null : round2(a));
        }

        var target = "100.00%", actual = "0.00%", dev = "0.00%", title = "", poDate = "", finish = "";
        var below = function (rr, cc) { return grid[rr + 1] ? cellToPct(grid[rr + 1][cc]) : null; };
        for (r = 0; r < Math.min(rows.length, 10); r++) {
            var ln = rows[r].map(function (x) { return String(x); }).join(" ").trim();
            if (r === 0 && rows[r][0]) title = String(rows[r][0]).trim();
            if (/TANGGAL PO|PO\s*:/i.test(ln)) poDate = ln;
            if (/TARGET FINISH/i.test(ln)) finish = ln;
            for (c = 0; c < rows[r].length; c++) {
                var txt = String(rows[r][c]).trim().toUpperCase(), v;
                if (txt === "TARGET") { v = below(r, c); if (v !== null) target = v.toFixed(2) + "%"; }
                else if (txt === "AKTUAL") { v = below(r, c); if (v !== null) actual = v.toFixed(2) + "%"; }
                else if (txt.indexOf("DEVIASI") === 0) { v = below(r, c); if (v !== null) dev = (v > 0 ? "+" : "") + v.toFixed(2) + "%"; }
            }
        }
        if (actual === "0.00%") {
            var nz = act.filter(function (x) { return x !== null && x > 0; });
            if (nz.length) actual = nz[nz.length - 1].toFixed(2) + "%";
        }
        return { labels: labels, plan: plan, act: act, target: target, actual: actual, dev: dev, title: title, poDate: poDate, finish: finish };
    }

    function chart(canvasId, s) {
        var cv = d.getElementById(canvasId);
        if (!cv || typeof w.Chart === "undefined") return;
        if (w["chart_" + canvasId]) { try { w["chart_" + canvasId].destroy(); } catch (e) { } }
        w["chart_" + canvasId] = new w.Chart(cv, {
            type: "line",
            data: {
                labels: s.labels,
                datasets: [
                    { label: "Kumulatif Rencana (%)", data: s.plan, borderColor: "#023E8A", backgroundColor: "rgba(2,62,138,0.08)", borderWidth: 2.5, tension: 0.35, fill: true,
                      pointBackgroundColor: "#001B48", pointBorderColor: "#ffffff", pointBorderWidth: 2, pointRadius: 4, pointHoverRadius: 6 },
                    { label: "Kumulatif Aktual (%)", data: s.act, borderColor: "#059669", backgroundColor: "rgba(5,150,105,0.08)", borderWidth: 2.5, tension: 0.35, fill: false,
                      pointBackgroundColor: "#047857", pointBorderColor: "#ffffff", pointBorderWidth: 2, pointRadius: 5, pointHoverRadius: 7 }
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                interaction: { mode: "index", intersect: false },
                plugins: {
                    legend: { position: "top", labels: { boxWidth: 10, usePointStyle: true, font: { family: "Poppins", size: 11, weight: "600" } } },
                    tooltip: { callbacks: { label: function (ctx) { return " " + ctx.dataset.label + ": " + (ctx.raw != null ? ctx.raw + "%" : "-"); } } }
                },
                scales: {
                    x: { grid: { color: "rgba(0,0,0,0.04)" }, ticks: { font: { size: 9.5, family: "Inter" } } },
                    y: { min: 0, suggestedMax: 100, grid: { color: "rgba(0,0,0,0.04)" }, ticks: { font: { size: 10, family: "Inter" }, callback: function (v) { return v + "%"; } } }
                }
            }
        });
    }

    function renderSheet(wb, name, el) {
        var ws = wb.Sheets[name];
        if (!ws) { el.innerHTML = '<div class="text-muted text-center py-3">Sheet tidak ditemukan.</div>'; return; }
        var s = extract(ws);
        if (s && s.labels.length) {
            var late = s.dev.charAt(0) === "-";
            var devCls = late ? "text-danger" : (s.dev === "0.00%" ? "text-secondary" : "text-success");
            var devBadge = late
                ? '<span class="badge bg-danger-subtle text-danger ms-1" style="font-size:10px">Terlambat</span>'
                : '<span class="badge bg-success-subtle text-success ms-1" style="font-size:10px">On Track</span>';
            var cid = "scpCanvas_" + el.id;
            el.innerHTML =
                ((s.title || s.poDate)
                    ? '<div class="scp-banner">' + (s.title ? '<div class="fw-bold mb-1"><i class="fa-solid fa-folder-open me-1"></i> ' + esc(s.title) + '</div>' : '') +
                      '<div class="text-muted" style="font-size:10px">' + esc(s.poDate) + (s.finish ? ' &bull; ' + esc(s.finish) : '') + '</div></div>'
                    : '') +
                '<div class="scp-kpis">' +
                  '<div class="scp-kpi"><div class="scp-kpi-label"><i class="fa-solid fa-bullseye me-1"></i> Target Selesai</div><div class="scp-kpi-val text-primary">' + esc(s.target) + '</div></div>' +
                  '<div class="scp-kpi"><div class="scp-kpi-label"><i class="fa-solid fa-circle-check me-1"></i> Progres Aktual</div><div class="scp-kpi-val text-success">' + esc(s.actual) + '</div></div>' +
                  '<div class="scp-kpi"><div class="scp-kpi-label"><i class="fa-solid fa-chart-simple me-1"></i> Deviasi</div><div class="scp-kpi-val ' + devCls + '">' + esc(s.dev) + ' ' + devBadge + '</div></div>' +
                '</div>' +
                '<div class="scp-chart"><div class="d-flex justify-content-between align-items-center mb-2">' +
                  '<div class="fw-bold" style="font-size:12px;color:#0f172a"><i class="fa-solid fa-chart-line me-1" style="color:#0466C8"></i> Grafik Kurva S (Rencana vs Realisasi)</div>' +
                  '<span class="badge bg-light text-secondary border" style="font-size:10px">Persentase Kumulatif</span></div>' +
                  '<div style="position:relative;height:320px;width:100%"><canvas id="' + cid + '"></canvas></div></div>';
            setTimeout(function () { chart(cid, s); }, 50);
            return;
        }
        // bukan template S-Curve: tampilkan tabelnya supaya tidak kosong
        el.innerHTML = '<div class="scp-table-wrap">' + w.XLSX.utils.sheet_to_html(ws, { editable: false }) + '</div>';
    }

    async function render(o) {
        injectCSS();
        var el = o.el, sheetEl = o.sheetEl, f = o.file || {}, ext = extOf(f);
        if (!el) return;
        if (sheetEl) sheetEl.innerHTML = "";

        if (["png", "jpg", "jpeg"].indexOf(ext) > -1 || f.file_type === "image") {
            el.innerHTML = '<div style="padding:10px"><img src="' + esc(o.url) + '" alt="Preview S-Curve" class="img-fluid" ' +
                'style="max-width:100%;max-height:520px;border-radius:10px;box-shadow:0 4px 18px rgba(0,27,72,.12);border:1px solid #e1e7f2"></div>';
            return;
        }
        if (ext === "pdf") {
            el.innerHTML = '<iframe src="' + esc(o.url) + '" style="width:100%;height:500px;border:none;border-radius:8px"></iframe>';
            return;
        }

        el.innerHTML = '<div class="text-muted text-center py-4"><i class="fa-solid fa-spinner fa-spin me-1"></i> Membaca data S-Curve...</div>';
        try {
            if (typeof w.XLSX === "undefined") throw new Error("Library spreadsheet (SheetJS) belum termuat.");
            var res = await fetch(o.url, { credentials: "same-origin", cache: "no-store" });
            if (!res.ok) throw new Error("Gagal mengunduh file S-Curve (HTTP " + res.status + ").");
            var wb = w.XLSX.read(new Uint8Array(await res.arrayBuffer()), { type: "array", cellFormula: true, cellHTML: true, cellNF: true, cellText: true, cellDates: true });
            if (!wb.SheetNames || !wb.SheetNames.length) { el.innerHTML = '<div class="text-muted text-center py-3">Spreadsheet tidak memiliki lembar kerja.</div>'; return; }

            if (sheetEl) {
                if (wb.SheetNames.length > 1) {
                    var sel = d.createElement("select");
                    sel.className = "form-select form-select-sm d-inline-block w-auto";
                    wb.SheetNames.forEach(function (n) { var op = d.createElement("option"); op.value = n; op.textContent = "Sheet: " + n; sel.appendChild(op); });
                    sel.addEventListener("change", function () { renderSheet(wb, sel.value, el); });
                    sheetEl.appendChild(sel);
                } else {
                    sheetEl.innerHTML = '<span class="badge bg-light text-secondary border">Sheet: ' + esc(wb.SheetNames[0]) + '</span>';
                }
            }
            renderSheet(wb, wb.SheetNames[0], el);
        } catch (err) {
            el.innerHTML = '<div class="text-danger text-center py-3"><i class="fa-solid fa-triangle-exclamation me-1"></i> Gagal menampilkan S-Curve: ' + esc(err.message) + '</div>';
        }
    }

    w.SCurvePreview = { render: render, extract: extract };
})(window, document);
