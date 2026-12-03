# Fitur Notifikasi (Lonceng) — Sudah Terhubung ke Database

## Yang perlu kamu lakukan sebelum dipakai

1. **Isi kredensial database** di `config/database.php` (host, username,
   password, nama database). File ini sebelumnya tidak ada di zip kamu,
   jadi aku buatkan template-nya.

2. **Jalankan migrasi SQL** di `sql/notifications.sql` — buka lewat
   phpMyAdmin atau `mysql -u root -p nama_database < sql/notifications.sql`.
   Ini membuat 2 tabel baru: `notifications` dan `notification_reads`.
   Tabel `projects`, `drawings`, `kok_files`, `nesting_files` yang sudah
   ada tidak diubah sama sekali.

## Apa yang berubah

### Backend (PHP)
- `config/notification_helper.php` — fungsi `create_notification()`, dipanggil
  otomatis setiap ada aktivitas baru.
- `notifications/list.php` — endpoint untuk mengambil notifikasi sesuai role
  yang sedang login (`?role=drafter`).
- `notifications/mark_read.php` — endpoint untuk menandai notifikasi
  sudah dibaca.
- Trigger notifikasi dipasang di:
  - `project/create.php` → notif "Project Baru"
  - `drawing/upload.php` → notif "Drawing Baru/Direvisi"
  - `KOK/upload.php` → notif "KOK Baru"
  - `nesting/upload.php` → notif "Nesting Baru"
  - `nesting/update_status.php` → notif "Status Nesting Diperbarui"

### Frontend (semua 23 halaman .html)
- `notifications/notification-manager.js` — 1 file JS terpadu, otomatis:
  - Ambil data notifikasi tiap 15 detik dari backend (sesuai role login)
  - Update angka badge merah di lonceng
  - Render isi dropdown saat lonceng diklik
  - Tandai baca saat notifikasi diklik, lalu arahkan ke project terkait
- `notifications/notification-style.css` — tampilan lonceng & dropdown,
  dipasang seragam di semua halaman (sebelumnya ada 3 versi tampilan
  berbeda-beda).
- File draft lama `time_schedule/js/nontification-manager.js` (belum
  pernah dipasang, masih pakai localStorage) sudah dihapus/digantikan.

## Siapa dapat notifikasi apa

| Event | Dikirim oleh | Diterima oleh |
|---|---|---|
| Project baru | PPIC | Drafter, SPV, Nesting, Electrical, QC |
| Drawing baru/revisi | Drafter | PPIC, SPV, Nesting, QC |
| KOK baru | PPIC | Drafter, SPV, Nesting, Electrical |
| Nesting baru / status berubah | PPIC / Nesting | PPIC, SPV |

Role yang menerima ditentukan dari `sessionStorage` (`trd_user_role`) saat
login — sesuai sistem login yang sudah ada di `index.html`.

## Catatan penting

- Karena sistem login masih prototipe (akun hardcode di `index.html`,
  belum ada tabel `users` dengan autentikasi asli), status "sudah
  dibaca" dilacak **per role**, bukan per akun individu. Kalau nanti
  sistem login sudah pakai akun sungguhan, tabel `notification_reads`
  bisa diubah gampang: tambah kolom `user_id` selain `role`.
- Time Schedule (`time_schedule/`) belum ada endpoint upload
  (`time_schedule/upload.php` tidak ditemukan di zip), jadi belum ada
  trigger notifikasi untuk Time Schedule. Kalau nanti endpoint itu dibuat,
  tinggal contoh pola yang sama seperti di `KOK/upload.php`.
