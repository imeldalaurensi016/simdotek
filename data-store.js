/* =====================================================
   DATA STORE TERPUSAT — SIMDOTEK
   Semua menu (PPIC, Drafter, SPV, Nesting, Electrical, QC)
   baca & tulis dari satu sumber ini (localStorage browser).

   CATATAN PENTING:
   localStorage cuma bisa nyimpen teks, jadi isi file asli
   (PDF/DWG/XLSX dsb) TIDAK ikut tersimpan permanen — yang
   disimpan cuma nama file, ukuran, waktu upload, dan siapa
   yang upload. Kalau nanti butuh file aslinya beneran
   tersimpan & bisa didownload lagi setelah refresh, itu
   perlu backend/database (langkah berikutnya).
===================================================== */

const TRD_STORAGE_KEY = "trd_projects";


/* ================================
   HELPERS
================================ */

function formatUploadedAtID(date) {

    const bulan = [
        "Januari", "Februari", "Maret", "April",
        "Mei", "Juni", "Juli", "Agustus",
        "September", "Oktober", "November", "Desember"
    ];

    const d = date || new Date();

    const jam =
        String(d.getHours()).padStart(2, "0") +
        ":" +
        String(d.getMinutes()).padStart(2, "0");

    return (
        d.getDate() + " " +
        bulan[d.getMonth()] + " " +
        d.getFullYear() + " • " + jam
    );

}


function generateFileId() {
    return Date.now() + Math.floor(Math.random() * 1000);
}


/* ================================
   AMBIL SEMUA PROJECT
================================ */

function getProjects() {

    const data =
        localStorage.getItem(TRD_STORAGE_KEY);

    if (!data) {
        return [];
    }

    try {
        return JSON.parse(data);
    } catch (error) {
        console.error(
            "Data project tidak valid:",
            error
        );

        return [];
    }
}


/* ================================
   SIMPAN PROJECT
================================ */

function saveProjects(projects) {

    localStorage.setItem(
        TRD_STORAGE_KEY,
        JSON.stringify(projects)
    );

}


/* ================================
   TAMBAH PROJECT (oleh PPIC)
================================ */

function addProject(project) {

    const projects =
        getProjects();

    const newProject = {

        id: Date.now(),

        po_number:
            project.po_number || "",

        project_name:
            project.project_name || "",

        customer_name:
            project.customer_name || "",

        project_date:
            project.project_date || "",

        target_production:
            project.target_production || "",

        status:
            project.status || "ON_PROCESS",

        // riwayat dokumen — array, terbaru di index 0
        kok: [],
        nesting: [],
        drawings: [],       // dikelompokkan per drawing_number
        time_schedule: [],

        created_at:
            new Date().toISOString(),
        updated_at:
            new Date().toISOString()

    };


    projects.unshift(newProject);

    saveProjects(projects);

    return newProject;
}


/* ================================
   CARI PROJECT BERDASARKAN PO
================================ */

function getProjectByPO(po) {

    const projects =
        getProjects();

    return projects.find(
        project =>
            project.po_number === po
    );

}


/* ================================
   UPDATE PROJECT (field umum)
================================ */

function updateProject(
    po,
    updateData
) {

    const projects =
        getProjects();

    const index =
        projects.findIndex(
            project =>
                project.po_number === po
        );

    if (index === -1) {
        return false;
    }

    projects[index] = {

        ...projects[index],

        ...updateData,

        updated_at:
            new Date().toISOString()

    };

    saveProjects(projects);

    return projects[index];
}


/* ================================
   KOK — diupload oleh PPIC
   File aktif = index 0, sisanya riwayat (LOCKED)
================================ */

function addKOKFile(po, fileMeta, uploadedBy) {

    const project = getProjectByPO(po);

    if (!project) {
        return false;
    }

    const history =
        (project.kok || []).map(f => ({ ...f, status: "LOCKED" }));

    const newFile = {
        id: generateFileId(),
        name: fileMeta.name,
        size: fileMeta.size || 0,
        uploadedAt: formatUploadedAtID(new Date()),
        uploadedBy: uploadedBy || "PPIC",
        status: "ACTIVE"
    };

    return updateProject(po, {
        kok: [newFile, ...history]
    });

}


/* ================================
   NESTING — diupload oleh PPIC
================================ */

function addNestingFile(po, fileMeta, uploadedBy) {

    const project = getProjectByPO(po);

    if (!project) {
        return false;
    }

    const history =
        (project.nesting || []).map(f => ({ ...f, status: "LOCKED" }));

    const newFile = {
        id: generateFileId(),
        name: fileMeta.name,
        size: fileMeta.size || 0,
        uploadedAt: formatUploadedAtID(new Date()),
        uploadedBy: uploadedBy || "PPIC",
        status: "ACTIVE"
    };

    return updateProject(po, {
        nesting: [newFile, ...history]
    });

}


/* ================================
   DRAWING — diupload oleh Drafter
   Dikelompokkan per drawing_number, revisi otomatis naik
================================ */

function addDrawingFile(po, drawingNumber, pdfMeta, dwgMeta, uploadedBy) {

    const project = getProjectByPO(po);

    if (!project) {
        return false;
    }

    const drawings = project.drawings || [];

    let group = drawings.find(
        g => g.drawing_number === drawingNumber
    );

    if (!group) {
        group = { drawing_number: drawingNumber, history: [] };
        drawings.push(group);
    }

    const nextRevision = group.history.length + 1;

    group.history = group.history.map(f => ({ ...f, status: "LOCKED" }));

    group.history.unshift({
        id: generateFileId(),
        revision: "Rev." + String(nextRevision).padStart(2, "0"),
        pdf: pdfMeta ? pdfMeta.name : null,
        dwg: dwgMeta ? dwgMeta.name : null,
        uploadedAt: formatUploadedAtID(new Date()),
        uploadedBy: uploadedBy || "Drafter",
        status: "ACTIVE"
    });

    return updateProject(po, { drawings: drawings });

}


/* ================================
   HAPUS PROJECT
   (oleh PPIC atau Drafter)

   Karena semua data turunan (kok, nesting, drawings,
   time_schedule) disimpan MENYATU di dalam satu object
   project, dan SEMUA menu (PPIC, Drafter, SPV, Nesting,
   Electrical, QC) baca dari sumber yang sama
   (TRD_STORAGE_KEY), menghapus project di sini otomatis
   membuat project tsb hilang dari SEMUA menu tersebut —
   tidak perlu hapus manual satu-satu di tiap menu.

   Supaya halaman/tab lain yang sedang terbuka ikut ter-
   update seketika (bukan cuma setelah refresh manual),
   kita broadcast lewat:
   - CustomEvent "trd-project-deleted" -> untuk listener
     di tab yang SAMA.
   - event bawaan browser "storage" -> otomatis terpicu
     di tab/halaman LAIN begitu localStorage berubah.
================================ */

const TRD_PROJECT_DELETED_EVENT = "trd-project-deleted";


function deleteProjectByPO(po, deletedBy) {

    const projects =
        getProjects();

    const index =
        projects.findIndex(
            project => project.po_number === po
        );

    if (index === -1) {
        return false;
    }

    const deletedProject = projects[index];

    projects.splice(index, 1);

    saveProjects(projects);

    try {

        window.dispatchEvent(
            new CustomEvent(TRD_PROJECT_DELETED_EVENT, {
                detail: {
                    po_number: po,
                    project: deletedProject,
                    deletedBy: deletedBy || "unknown"
                }
            })
        );

    } catch (error) {
        // browser lama tanpa CustomEvent, aman diabaikan
    }

    return deletedProject;

}


function deleteProjectById(id, deletedBy) {

    const projects =
        getProjects();

    const target =
        projects.find(
            project => project.id === id
        );

    if (!target) {
        return false;
    }

    return deleteProjectByPO(target.po_number, deletedBy);

}


/* ================================
   SUBSCRIBE PERUBAHAN PROJECT
   Dipakai tiap menu supaya tampilannya otomatis
   refresh begitu ada project yang dihapus — baik
   dihapus dari tab ini sendiri, maupun dari tab/menu
   lain yang kebuka bersamaan.
================================ */

function onProjectsChanged(callback) {

    if (typeof callback !== "function") {
        return;
    }

    // perubahan dari tab lain (native browser event)
    window.addEventListener("storage", function (e) {

        if (e.key === TRD_STORAGE_KEY) {
            callback();
        }

    });

    // perubahan dari tab yang sama (mis. baru saja hapus)
    window.addEventListener(
        TRD_PROJECT_DELETED_EVENT,
        function () {
            callback();
        }
    );

}


/* ================================
   TIME SCHEDULE
================================ */

function addTimeScheduleFile(po, fileMeta, uploadedBy) {

    const project = getProjectByPO(po);

    if (!project) {
        return false;
    }

    const history =
        (project.time_schedule || []).map(f => ({ ...f, status: "LOCKED" }));

    const newFile = {
        id: generateFileId(),
        name: fileMeta.name,
        size: fileMeta.size || 0,
        uploadedAt: formatUploadedAtID(new Date()),
        uploadedBy: uploadedBy || "PPIC",
        status: "ACTIVE"
    };

    return updateProject(po, {
        time_schedule: [newFile, ...history]
    });

}
