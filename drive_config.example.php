<?php
/**
 * CONTOH pengaturan Google Drive untuk lampiran Work Order.
 * Salin file ini menjadi "drive_config.php" (folder yang sama), lalu isi kedua nilainya.
 * Selama drive_config.php belum ada / masih kosong, lampiran tetap disimpan di server
 * (uploads/workorder/att/) seperti sekarang.
 *
 * Cara mendapatkan nilainya: lihat petunjuk di config/drive_apps_script.gs
 */
define("WO_DRIVE_SCRIPT_URL", "https://script.google.com/macros/s/ISI_ID_DEPLOYMENT/exec");
define("WO_DRIVE_SECRET", "ISI_KODE_RAHASIA_YANG_SAMA_DENGAN_DI_APPS_SCRIPT");
