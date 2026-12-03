/**
 * SIMDOTEK — penerima lampiran Work Order ke Google Drive (Google Apps Script).
 * Dipanggil oleh config/drive_helper.php (fungsi wo_drive_upload).
 *
 * CARA PASANG (sekali saja, pakai akun Google kantor):
 *  1. Buat folder di Google Drive, mis. "SIMDOTEK - Lampiran Work Order".
 *     Buka foldernya, salin ID dari alamatnya: https://drive.google.com/drive/folders/<INI_ID_FOLDER>
 *  2. Buka https://script.google.com -> New project -> hapus isinya -> tempel seluruh file ini.
 *  3. Isi FOLDER_ID dan SECRET di bawah (SECRET = kata acak panjang, sama dengan di drive_config.php).
 *  4. Deploy -> New deployment -> type "Web app":
 *       Execute as      : Me (akun pemilik folder)
 *       Who has access  : Anyone
 *     -> Deploy -> izinkan akses -> salin "Web app URL" (berakhiran /exec).
 *  5. Isi URL & SECRET itu di config/drive_config.php (contoh: drive_config.example.php).
 *
 * Kiriman dari server (JSON): { secret, filename, mime, data(base64) }
 * Balasan (JSON)            : { success:true, url } atau { success:false, message }
 */
const FOLDER_ID = "ISI_ID_FOLDER_DRIVE";
const SECRET    = "ISI_KODE_RAHASIA_YANG_SAMA_DENGAN_drive_config.php";

function doPost(e) {
  try {
    const req = JSON.parse(e.postData.contents);
    if (!req || req.secret !== SECRET) return out({ success: false, message: "Kode rahasia salah." });
    if (!req.data) return out({ success: false, message: "File kosong." });

    const blob = Utilities.newBlob(
      Utilities.base64Decode(req.data),
      req.mime || "application/octet-stream",
      String(req.filename || "lampiran")
    );

    // dikelompokkan per bulan supaya folder tidak menumpuk: 2026-11, 2026-12, ...
    const root  = DriveApp.getFolderById(FOLDER_ID);
    const month = Utilities.formatDate(new Date(), "Asia/Jakarta", "yyyy-MM");
    const it    = root.getFoldersByName(month);
    const folder = it.hasNext() ? it.next() : root.createFolder(month);

    const file = folder.createFile(blob);
    // "siapa pun yang punya link boleh melihat" -> link di PDF bisa dibuka tanpa login Google
    file.setSharing(DriveApp.Access.ANYONE_WITH_LINK, DriveApp.Permission.VIEW);

    return out({ success: true, url: file.getUrl(), id: file.getId() });
  } catch (err) {
    return out({ success: false, message: String(err) });
  }
}

function out(obj) {
  return ContentService.createTextOutput(JSON.stringify(obj)).setMimeType(ContentService.MimeType.JSON);
}
