/* =====================================================================
   PATCH drafter-project-detail.html  -  folder baru tidak tampil
   Ganti fungsi loadFolders() dan newFolder() yang lama dengan dua ini.
   ===================================================================== */

async function loadFolders(){
  try{
    const res = await fetch("drawing/folder_list.php?project_id="+encodeURIComponent(project.id));
    const raw = await res.text();
    let json;
    try{ json = JSON.parse(raw); }
    catch(_){
      console.error("folder_list.php bukan JSON (HTTP "+res.status+"):", raw.slice(0,500));
      showToast("folder_list.php error (HTTP "+res.status+"). Buka Console (F12) untuk detailnya.");
      folders = []; return;
    }
    if(!json.success){
      console.error("folder_list.php:", json);
      showToast("Gagal memuat folder: "+(json.message || "tidak diketahui"));
      folders = []; return;
    }
    // terima beberapa kemungkinan nama field path dari server
    folders = (json.data || [])
      .map(f=>Object.assign({}, f, {path: f.path ?? f.folder_path ?? f.full_path ?? f.name}))
      .filter(f=>f.path);
    console.log("folder dari server:", folders);
  }catch(e){
    console.error(e);
    showToast("Tidak bisa menghubungi folder_list.php (file belum ada?).");
    folders = [];
  }
}

async function newFolder(){
  const parent = (driveKey && driveKey!==NONE_KEY && driveKey.indexOf("batch:")!==0) ? driveKey : "";
  const name = prompt("Nama folder baru"+(parent ? " di \""+parent+"\"" : "")+":");
  if(name === null || !name.trim()) return;
  const clean = name.trim();
  const fd = new FormData(); fd.append("project_id", project.id); fd.append("parent", parent); fd.append("name", clean);
  const j = await postForm("drawing/folder_create.php", fd);
  if(!j) return;
  console.log("folder_create.php membalas:", j);

  await loadFolders();

  // Cek: apakah folder yang baru dibuat benar-benar dikembalikan oleh folder_list.php?
  const expected = parent ? parent+"/"+clean : clean;
  const ada = folders.some(f=>lc(f.path) === lc(expected));
  if(!ada){
    // tampilkan sementara supaya terlihat, tapi beri tahu bahwa server tidak menyimpannya / tidak menampilkannya
    folders.push({path: expected, created_at: new Date().toISOString().slice(0,19).replace("T"," ")});
    showToast("Folder tampil sementara saja: folder_list.php tidak mengembalikannya (hilang kalau halaman di-refresh).");
  } else {
    showToast("Folder dibuat.");
  }
  openPath(expected);
  renderActive();
}