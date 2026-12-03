/* =====================================================
   FOLDER DRAFTER / FOLDER ELECTRICAL — SIMDOTEK
   Drafter & Electrical memakai halaman yang sama (menu Drafter), tetapi foldernya terpisah:
   akun Electrical otomatis membuka "Folder Electrical" (server yang menentukan, lihat
   drafter_folder/common.php). Script ini hanya menyesuaikan TULISAN di halaman,
   termasuk tulisan yang dibuat JavaScript belakangan (MutationObserver).
   Pasang di halaman-halaman Drafter: <script src="folder-space.js"></script>
===================================================== */
(function (w, d) {
    "use strict";

    var div = "", chosen = "";
    try {
        div = sessionStorage.getItem("trd_user_division") || "";
        chosen = sessionStorage.getItem("trd_folder_space") || "";   // pilihan Admin di halaman folder
    } catch (e) { }

    var space = (div === "electrical" || (div === "admin" && chosen === "electrical")) ? "electrical" : "drafter";
    w.SIMDOTEK_FOLDER_SPACE = space;
    w.SIMDOTEK_FOLDER_LABEL = space === "electrical" ? "Folder Electrical" : "Folder Drafter";
    if (space !== "electrical") return;

    var RULES = [
        [/Folder Drafter/g, "Folder Electrical"],
        [/hanya untuk Drafter/g, "hanya untuk Electrical"],
        [/folder kerja drafter/g, "folder kerja electrical"]
    ];
    function swap(s) {
        for (var i = 0; i < RULES.length; i++) s = s.replace(RULES[i][0], RULES[i][1]);
        return s;
    }
    function needs(s) { return s && s.indexOf("rafter") !== -1; }
    // [data-fs-keep] = label asli yang TIDAK boleh diganti (mis. pintasan dari Folder Drafter milik divisi lain)
    function kept(node) {
        var el = node.nodeType === 1 ? node : node.parentElement;
        return !!(el && el.closest && el.closest("[data-fs-keep]"));
    }

    function fix(root) {
        if (!root || kept(root)) return;
        if (root.nodeType === 3) {
            if (needs(root.nodeValue)) { var v = swap(root.nodeValue); if (v !== root.nodeValue) root.nodeValue = v; }
            return;
        }
        if (root.nodeType !== 1 || root.tagName === "SCRIPT" || root.tagName === "STYLE") return;
        ["title", "placeholder", "aria-label"].forEach(function (a) {
            var v = root.getAttribute && root.getAttribute(a);
            if (needs(v)) root.setAttribute(a, swap(v));
        });
        var tw = d.createTreeWalker(root, NodeFilter.SHOW_TEXT, null);
        var n;
        while ((n = tw.nextNode())) {
            if (needs(n.nodeValue) && !kept(n)) { var nv = swap(n.nodeValue); if (nv !== n.nodeValue) n.nodeValue = nv; }
        }
        if (root.querySelectorAll) {
            root.querySelectorAll("[title],[placeholder],[aria-label]").forEach(function (el) {
                ["title", "placeholder", "aria-label"].forEach(function (a) {
                    var v = el.getAttribute(a);
                    if (needs(v)) el.setAttribute(a, swap(v));
                });
            });
        }
    }

    function start() {
        if (needs(d.title)) d.title = swap(d.title);
        fix(d.body);
        new MutationObserver(function (list) {
            list.forEach(function (m) {
                if (m.type === "characterData") fix(m.target);
                else m.addedNodes.forEach(fix);
            });
        }).observe(d.body, { childList: true, subtree: true, characterData: true });
    }

    if (d.body) start(); else d.addEventListener("DOMContentLoaded", start);
})(window, document);
