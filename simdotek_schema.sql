-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 03, 2026 at 03:02 AM
-- Server version: 11.7.2-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `simdotek`
--

-- --------------------------------------------------------

--
-- Table structure for table `app_settings`
--

CREATE TABLE `app_settings` (
  `setting_key` varchar(80) NOT NULL,
  `setting_value` longtext DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `berita_acara`
--

CREATE TABLE `berita_acara` (
  `id` int(11) NOT NULL,
  `doc_no` varchar(60) NOT NULL,
  `seq` int(11) NOT NULL,
  `doc_year` int(11) NOT NULL,
  `jenis` varchar(5) NOT NULL DEFAULT 'BA',
  `hal` varchar(255) NOT NULL,
  `tanggal` date NOT NULL,
  `nama_project` varchar(255) NOT NULL,
  `section_name` varchar(255) DEFAULT NULL,
  `alasan` text DEFAULT NULL,
  `items` longtext DEFAULT NULL,
  `baris` int(11) NOT NULL DEFAULT 8,
  `penutup` text DEFAULT NULL,
  `kota` varchar(80) NOT NULL DEFAULT 'Gresik',
  `signers` longtext DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_by_name` varchar(150) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `drafter_folder_dirs`
--

CREATE TABLE `drafter_folder_dirs` (
  `id` int(11) NOT NULL,
  `folder_name` varchar(120) NOT NULL,
  `rel_path` varchar(500) NOT NULL DEFAULT '',
  `path_hash` char(40) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `drafter_folder_files`
--

CREATE TABLE `drafter_folder_files` (
  `id` int(11) NOT NULL,
  `folder_name` varchar(120) NOT NULL,
  `rel_path` varchar(500) NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `stored_name` varchar(80) NOT NULL,
  `ext` varchar(12) NOT NULL,
  `size_bytes` bigint(20) NOT NULL DEFAULT 0,
  `path_hash` char(40) NOT NULL,
  `uploaded_by` int(11) DEFAULT NULL,
  `uploaded_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `drafter_folder_links`
--

CREATE TABLE `drafter_folder_links` (
  `id` int(11) NOT NULL,
  `src_type` enum('file','folder') NOT NULL,
  `src_ref` varchar(620) NOT NULL,
  `dest_folder` varchar(120) NOT NULL,
  `dest_path` varchar(500) NOT NULL DEFAULT '',
  `uniq_key` char(40) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `drafter_folder_pintasan`
--

CREATE TABLE `drafter_folder_pintasan` (
  `id` int(11) NOT NULL,
  `dest_folder` varchar(120) NOT NULL,
  `dest_path` varchar(500) NOT NULL DEFAULT '',
  `link_type` enum('file','folder') NOT NULL,
  `link_ref` varchar(700) NOT NULL,
  `uniq_key` char(40) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `drawings`
--

CREATE TABLE `drawings` (
  `id` int(10) UNSIGNED NOT NULL,
  `project_id` int(10) UNSIGNED NOT NULL,
  `drawing_number` varchar(150) NOT NULL,
  `revision_number` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `pdf_path` varchar(500) DEFAULT NULL,
  `dwg_path` varchar(500) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `uploaded_by` int(10) UNSIGNED DEFAULT NULL,
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `folder_name` varchar(255) DEFAULT NULL,
  `folder_id` int(10) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `drawing_comments`
--

CREATE TABLE `drawing_comments` (
  `id` int(11) NOT NULL,
  `project_id` int(11) NOT NULL,
  `drawing_number` varchar(190) NOT NULL,
  `revision_number` int(11) DEFAULT NULL,
  `comment` text NOT NULL,
  `created_by` int(11) NOT NULL,
  `created_by_name` varchar(150) DEFAULT NULL,
  `created_by_role` varchar(30) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `drawing_folders`
--

CREATE TABLE `drawing_folders` (
  `id` int(10) UNSIGNED NOT NULL,
  `project_id` int(10) UNSIGNED NOT NULL,
  `parent_id` int(10) UNSIGNED DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `path` varchar(255) NOT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `drawing_shortcuts`
--

CREATE TABLE `drawing_shortcuts` (
  `id` int(11) NOT NULL,
  `project_id` int(11) NOT NULL,
  `target_type` enum('drawing','folder') NOT NULL,
  `target_ref` varchar(120) NOT NULL,
  `dest_folder_id` int(11) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `drawing_shortcut_links`
--

CREATE TABLE `drawing_shortcut_links` (
  `id` int(11) NOT NULL,
  `project_id` int(11) NOT NULL,
  `target_type` enum('drawing','folder') NOT NULL,
  `target_project_id` int(11) DEFAULT NULL,
  `target_ref` varchar(255) NOT NULL,
  `dest_folder` varchar(255) NOT NULL,
  `uniq_key` char(40) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `drawing_shortcut_store`
--

CREATE TABLE `drawing_shortcut_store` (
  `id` int(11) NOT NULL,
  `project_id` int(11) NOT NULL,
  `store_type` enum('file','folder') NOT NULL,
  `store_ref` varchar(600) NOT NULL,
  `dest_folder` varchar(255) NOT NULL,
  `uniq_key` char(40) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `electrical_folder_dirs`
--

CREATE TABLE `electrical_folder_dirs` (
  `id` int(11) NOT NULL,
  `folder_name` varchar(120) NOT NULL,
  `rel_path` varchar(500) NOT NULL DEFAULT '',
  `path_hash` char(40) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `electrical_folder_files`
--

CREATE TABLE `electrical_folder_files` (
  `id` int(11) NOT NULL,
  `folder_name` varchar(120) NOT NULL,
  `rel_path` varchar(500) NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `stored_name` varchar(80) NOT NULL,
  `ext` varchar(12) NOT NULL,
  `size_bytes` bigint(20) NOT NULL DEFAULT 0,
  `path_hash` char(40) NOT NULL,
  `uploaded_by` int(11) DEFAULT NULL,
  `uploaded_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `electrical_folder_pintasan`
--

CREATE TABLE `electrical_folder_pintasan` (
  `id` int(11) NOT NULL,
  `dest_folder` varchar(120) NOT NULL,
  `dest_path` varchar(500) NOT NULL DEFAULT '',
  `link_type` enum('file','folder') NOT NULL,
  `link_ref` varchar(700) NOT NULL,
  `uniq_key` char(40) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `electrical_shortcut_store`
--

CREATE TABLE `electrical_shortcut_store` (
  `id` int(11) NOT NULL,
  `project_id` int(11) NOT NULL,
  `store_type` enum('file','folder') NOT NULL,
  `store_ref` varchar(600) NOT NULL,
  `dest_folder` varchar(255) NOT NULL,
  `uniq_key` char(40) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `email_outbox`
--

CREATE TABLE `email_outbox` (
  `id` int(10) UNSIGNED NOT NULL,
  `work_order_id` int(10) UNSIGNED DEFAULT NULL,
  `event_key` varchar(40) NOT NULL,
  `to_email` varchar(190) NOT NULL,
  `cc_email` varchar(190) DEFAULT NULL,
  `subject` varchar(255) NOT NULL,
  `body_html` mediumtext NOT NULL,
  `body_text` text NOT NULL,
  `status` enum('SENT','FAILED','SKIPPED') NOT NULL,
  `attempts` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `last_error` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `sent_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `engineer_files`
--

CREATE TABLE `engineer_files` (
  `id` int(10) UNSIGNED NOT NULL,
  `project_id` int(10) UNSIGNED NOT NULL,
  `title` varchar(200) NOT NULL,
  `note` varchar(500) DEFAULT NULL,
  `pdf_path` varchar(255) DEFAULT NULL,
  `pdf_name` varchar(255) DEFAULT NULL,
  `dwg_path` varchar(255) DEFAULT NULL,
  `dwg_name` varchar(255) DEFAULT NULL,
  `status` enum('BARU','DIPROSES','SELESAI') NOT NULL DEFAULT 'BARU',
  `uploaded_by` int(10) UNSIGNED DEFAULT NULL,
  `uploaded_at` datetime NOT NULL DEFAULT current_timestamp(),
  `taken_by` int(10) UNSIGNED DEFAULT NULL,
  `taken_at` datetime DEFAULT NULL,
  `done_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `form_permintaan_barang`
--

CREATE TABLE `form_permintaan_barang` (
  `id` int(11) NOT NULL,
  `doc_no` varchar(60) NOT NULL,
  `seq` int(11) NOT NULL,
  `doc_year` int(11) NOT NULL,
  `kategori` varchar(20) NOT NULL DEFAULT 'PROJECT',
  `urgensi` varchar(20) NOT NULL DEFAULT 'NORMAL',
  `departemen` varchar(120) NOT NULL,
  `nama_project` varchar(255) DEFAULT NULL,
  `tanggal_form` date NOT NULL,
  `tanggal_permintaan` date DEFAULT NULL,
  `eta_supply` date DEFAULT NULL,
  `items` longtext DEFAULT NULL,
  `baris` int(11) NOT NULL DEFAULT 4,
  `created_by` int(11) DEFAULT NULL,
  `created_by_name` varchar(150) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `kok_files`
--

CREATE TABLE `kok_files` (
  `id` int(10) UNSIGNED NOT NULL,
  `project_id` int(10) UNSIGNED NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_path` varchar(500) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `uploaded_by` int(10) UNSIGNED DEFAULT NULL,
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `konsep_files`
--

CREATE TABLE `konsep_files` (
  `id` int(10) UNSIGNED NOT NULL,
  `project_id` int(10) UNSIGNED NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_path` varchar(500) NOT NULL,
  `note` varchar(255) DEFAULT NULL,
  `uploaded_by` int(10) UNSIGNED DEFAULT NULL,
  `uploaded_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `login_attempts`
--

CREATE TABLE `login_attempts` (
  `id` int(10) UNSIGNED NOT NULL,
  `username` varchar(100) NOT NULL,
  `ip` varchar(45) NOT NULL,
  `at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `nesting_files`
--

CREATE TABLE `nesting_files` (
  `id` int(10) UNSIGNED NOT NULL,
  `project_id` int(10) UNSIGNED NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_path` varchar(500) NOT NULL,
  `status` enum('BELUM_DIKERJAKAN','PROSES','SELESAI') NOT NULL DEFAULT 'BELUM_DIKERJAKAN',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `uploaded_by` int(10) UNSIGNED DEFAULT NULL,
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(10) UNSIGNED NOT NULL,
  `project_id` int(10) UNSIGNED DEFAULT NULL,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `role` varchar(20) DEFAULT NULL,
  `message` varchar(500) NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `type` varchar(30) DEFAULT NULL,
  `title` varchar(150) DEFAULT NULL,
  `actor` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notification_reads`
--

CREATE TABLE `notification_reads` (
  `notification_id` int(10) UNSIGNED NOT NULL,
  `role` varchar(30) NOT NULL,
  `read_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `packing_progress`
--

CREATE TABLE `packing_progress` (
  `id` int(11) NOT NULL,
  `project_id` int(11) NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `rev_no` int(11) NOT NULL DEFAULT 0,
  `finish_pct` decimal(9,6) NOT NULL DEFAULT 0.000000,
  `scurve_col` varchar(5) DEFAULT NULL,
  `scurve_week` varchar(30) DEFAULT NULL,
  `scurve_at` datetime DEFAULT NULL,
  `uploaded_by` int(11) DEFAULT NULL,
  `uploaded_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `packing_progress_versions`
--

CREATE TABLE `packing_progress_versions` (
  `id` int(11) NOT NULL,
  `report_id` int(11) NOT NULL,
  `rev_no` int(11) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `finish_pct` decimal(9,6) NOT NULL DEFAULT 0.000000,
  `saved_by` int(11) DEFAULT NULL,
  `saved_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `password_requests`
--

CREATE TABLE `password_requests` (
  `id` int(10) UNSIGNED NOT NULL,
  `account` varchar(30) NOT NULL,
  `account_name` varchar(100) NOT NULL,
  `note` varchar(255) DEFAULT NULL,
  `status` enum('PENDING','DONE','REJECTED') NOT NULL DEFAULT 'PENDING',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `handled_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `projects`
--

CREATE TABLE `projects` (
  `id` int(10) UNSIGNED NOT NULL,
  `po_number` varchar(100) NOT NULL,
  `project_name` varchar(255) NOT NULL,
  `customer_name` varchar(255) DEFAULT NULL,
  `project_date` date DEFAULT NULL,
  `target_production` varchar(100) DEFAULT NULL,
  `status` enum('ON_PROCESS','READY') NOT NULL DEFAULT 'ON_PROCESS',
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `drawing_status` varchar(20) NOT NULL DEFAULT 'BELUM_LENGKAP',
  `drawing_status_at` datetime DEFAULT NULL,
  `drawing_status_by_name` varchar(100) DEFAULT NULL,
  `finished_at` datetime DEFAULT NULL,
  `finished_by_name` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `project_flow`
--

CREATE TABLE `project_flow` (
  `project_id` int(11) NOT NULL,
  `work_order_id` int(11) NOT NULL,
  `so_number` varchar(60) NOT NULL,
  `linked_by` int(11) DEFAULT NULL,
  `linked_by_name` varchar(150) DEFAULT NULL,
  `linked_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `instruction_status` varchar(12) NOT NULL DEFAULT 'MENUNGGU',
  `instruction_note` varchar(1000) DEFAULT NULL,
  `instruction_file_id` int(11) DEFAULT NULL,
  `instruction_by` int(11) DEFAULT NULL,
  `instruction_by_name` varchar(150) DEFAULT NULL,
  `instruction_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `qc_completions`
--

CREATE TABLE `qc_completions` (
  `id` int(10) UNSIGNED NOT NULL,
  `project_id` int(10) UNSIGNED NOT NULL,
  `completion_status` enum('selesai','selesai_dengan_komentar','belum_selesai') NOT NULL,
  `completion_note` text DEFAULT NULL,
  `confirmed_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `qc_drawing_checks`
--

CREATE TABLE `qc_drawing_checks` (
  `id` int(10) UNSIGNED NOT NULL,
  `project_id` int(10) UNSIGNED NOT NULL,
  `drawing_id` int(10) UNSIGNED NOT NULL,
  `checked_by` int(10) UNSIGNED DEFAULT NULL,
  `checked_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `qc_drawing_done`
--

CREATE TABLE `qc_drawing_done` (
  `id` int(10) UNSIGNED NOT NULL,
  `project_id` int(10) UNSIGNED NOT NULL,
  `drawings_hash` char(32) NOT NULL,
  `done_by` int(10) UNSIGNED DEFAULT NULL,
  `done_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `qc_folder_files`
--

CREATE TABLE `qc_folder_files` (
  `id` int(11) NOT NULL,
  `title` varchar(200) NOT NULL,
  `folder_name` varchar(200) DEFAULT NULL,
  `rel_path` varchar(500) DEFAULT NULL,
  `po_no` varchar(100) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `original_name` varchar(255) NOT NULL,
  `stored_name` varchar(255) NOT NULL,
  `file_ext` varchar(10) NOT NULL,
  `file_size` bigint(20) NOT NULL DEFAULT 0,
  `uploaded_by` int(11) DEFAULT NULL,
  `uploaded_by_name` varchar(150) DEFAULT NULL,
  `status` enum('TERSIMPAN','TERKIRIM') NOT NULL DEFAULT 'TERSIMPAN',
  `sent_at` datetime DEFAULT NULL,
  `sent_note` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `share_token` char(32) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `qc_folder_peti`
--

CREATE TABLE `qc_folder_peti` (
  `id` int(11) NOT NULL,
  `po_no` varchar(100) NOT NULL,
  `no_peti` varchar(150) DEFAULT NULL,
  `no_seri` varchar(150) DEFAULT NULL,
  `updated_by_name` varchar(150) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `qc_folder_photos`
--

CREATE TABLE `qc_folder_photos` (
  `id` int(11) NOT NULL,
  `po_no` varchar(100) NOT NULL,
  `original_name` varchar(255) NOT NULL,
  `stored_name` varchar(100) NOT NULL,
  `file_ext` varchar(10) NOT NULL,
  `file_size` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `uploaded_by` int(11) DEFAULT NULL,
  `uploaded_by_name` varchar(150) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `qc_packing_pdf`
--

CREATE TABLE `qc_packing_pdf` (
  `id` int(11) NOT NULL,
  `po_no` varchar(100) NOT NULL,
  `target` varchar(10) NOT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `work_order_id` int(11) DEFAULT NULL,
  `original_name` varchar(255) NOT NULL,
  `stored_name` varchar(100) NOT NULL,
  `file_size` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `photo_count` int(11) NOT NULL DEFAULT 0,
  `note` varchar(500) DEFAULT NULL,
  `sent_by` int(11) DEFAULT NULL,
  `sent_by_name` varchar(150) DEFAULT NULL,
  `sent_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `qc_revisions`
--

CREATE TABLE `qc_revisions` (
  `id` int(10) UNSIGNED NOT NULL,
  `project_id` int(10) UNSIGNED NOT NULL,
  `document_source` varchar(30) NOT NULL DEFAULT 'ppic',
  `document_type` varchar(30) NOT NULL,
  `target_role` varchar(20) DEFAULT NULL,
  `revision_note` text NOT NULL,
  `file_path` varchar(500) NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `uploaded_by` int(10) UNSIGNED DEFAULT NULL,
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `revisi_desain`
--

CREATE TABLE `revisi_desain` (
  `id` int(11) NOT NULL,
  `doc_no` varchar(30) DEFAULT NULL,
  `email` varchar(190) NOT NULL,
  `nama_pemohon` varchar(190) NOT NULL,
  `nama_produk` varchar(255) NOT NULL,
  `bagian_produk` varchar(255) NOT NULL,
  `permasalahan` text NOT NULL,
  `tindakan` text NOT NULL,
  `keterangan` text DEFAULT NULL,
  `ttd_pemohon` mediumtext NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'MENUNGGU_QC',
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `qc_name` varchar(190) DEFAULT NULL,
  `ttd_qc` mediumtext DEFAULT NULL,
  `qc_signed_at` datetime DEFAULT NULL,
  `qc_signed_by` int(11) DEFAULT NULL,
  `reject_note` text DEFAULT NULL,
  `rejected_at` datetime DEFAULT NULL,
  `rejected_by` int(11) DEFAULT NULL,
  `rejected_by_name` varchar(190) DEFAULT NULL,
  `revisi_dari` int(11) DEFAULT NULL,
  `resubmitted_to` int(11) DEFAULT NULL,
  `rev_no` int(11) NOT NULL DEFAULT 0,
  `resubmitted_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `revisi_desain_history`
--

CREATE TABLE `revisi_desain_history` (
  `id` int(11) NOT NULL,
  `rd_id` int(11) NOT NULL,
  `rev_no` int(11) NOT NULL DEFAULT 0,
  `email` varchar(190) DEFAULT NULL,
  `nama_pemohon` varchar(190) DEFAULT NULL,
  `nama_produk` varchar(255) DEFAULT NULL,
  `bagian_produk` varchar(255) DEFAULT NULL,
  `permasalahan` text DEFAULT NULL,
  `tindakan` text DEFAULT NULL,
  `keterangan` text DEFAULT NULL,
  `submitted_at` datetime DEFAULT NULL,
  `reject_note` text DEFAULT NULL,
  `rejected_at` datetime DEFAULT NULL,
  `rejected_by_name` varchar(190) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `revisi_desain_signature`
--

CREATE TABLE `revisi_desain_signature` (
  `user_id` int(11) NOT NULL,
  `ttd` mediumtext NOT NULL,
  `updated_at` datetime NOT NULL,
  `name` varchar(190) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `stock_items`
--

CREATE TABLE `stock_items` (
  `id` int(10) UNSIGNED NOT NULL,
  `code` varchar(100) NOT NULL,
  `name` varchar(200) NOT NULL,
  `unit` varchar(30) NOT NULL DEFAULT 'pcs',
  `stock` decimal(12,2) NOT NULL DEFAULT 0.00,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `stock_movements`
--

CREATE TABLE `stock_movements` (
  `id` int(10) UNSIGNED NOT NULL,
  `item_id` int(10) UNSIGNED NOT NULL,
  `type` enum('MASUK','KELUAR') NOT NULL,
  `qty` decimal(12,2) NOT NULL,
  `stock_after` decimal(12,2) NOT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `project_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `s_curve_files`
--

CREATE TABLE `s_curve_files` (
  `id` int(10) UNSIGNED NOT NULL,
  `project_id` int(10) UNSIGNED NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_path` varchar(500) NOT NULL,
  `file_type` enum('spreadsheet','image','pdf') NOT NULL DEFAULT 'spreadsheet',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `uploaded_by` int(10) UNSIGNED DEFAULT NULL,
  `uploaded_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `time_schedules`
--

CREATE TABLE `time_schedules` (
  `id` int(10) UNSIGNED NOT NULL,
  `project_id` int(10) UNSIGNED NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_path` varchar(500) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `uploaded_by` int(10) UNSIGNED DEFAULT NULL,
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `username` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('ppic','drafter','spv','nesting','electrical','qc','engineer') NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--



-- --------------------------------------------------------

--
-- Table structure for table `warehouse_reports`
--

CREATE TABLE `warehouse_reports` (
  `id` int(10) UNSIGNED NOT NULL,
  `project_id` int(10) UNSIGNED NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `note` varchar(255) DEFAULT NULL,
  `uploaded_by` int(10) UNSIGNED DEFAULT NULL,
  `uploaded_at` datetime NOT NULL DEFAULT current_timestamp(),
  `rev_no` int(11) NOT NULL DEFAULT 0,
  `updated_by` int(10) UNSIGNED DEFAULT NULL,
  `updated_by_role` varchar(20) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `update_note` varchar(255) DEFAULT NULL,
  `done_at` datetime DEFAULT NULL,
  `done_by` int(10) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `warehouse_report_versions`
--

CREATE TABLE `warehouse_report_versions` (
  `id` int(10) UNSIGNED NOT NULL,
  `report_id` int(10) UNSIGNED NOT NULL,
  `rev_no` int(11) NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `note` varchar(255) DEFAULT NULL,
  `uploaded_by` int(10) UNSIGNED DEFAULT NULL,
  `uploaded_role` varchar(20) DEFAULT NULL,
  `uploaded_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `work_orders`
--

CREATE TABLE `work_orders` (
  `id` int(11) NOT NULL,
  `wo_number` varchar(30) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `created_by_name` varchar(150) DEFAULT NULL,
  `requester_email` varchar(190) NOT NULL,
  `boss_email` varchar(190) NOT NULL,
  `pemohon` varchar(190) NOT NULL,
  `nama_pemohon` varchar(190) NOT NULL,
  `unit_category` varchar(255) NOT NULL,
  `request_type` varchar(255) NOT NULL,
  `output_type` varchar(255) NOT NULL,
  `title` varchar(255) DEFAULT NULL,
  `deadline` date DEFAULT NULL,
  `answers` longtext DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'MENUNGGU_ENGINEER',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `submitted_at` datetime DEFAULT NULL,
  `review_deadline` datetime DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `reviewed_by_name` varchar(150) DEFAULT NULL,
  `return_reason` varchar(500) DEFAULT NULL,
  `return_type` varchar(10) DEFAULT NULL,
  `engineer_note` varchar(500) DEFAULT NULL,
  `resubmit_count` int(11) NOT NULL DEFAULT 0,
  `finished_at` datetime DEFAULT NULL,
  `track_code` char(12) DEFAULT NULL,
  `drawing_approved_at` datetime DEFAULT NULL,
  `drawing_approved_by_name` varchar(150) DEFAULT NULL,
  `drawing_approve_closed` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `work_order_comments`
--

CREATE TABLE `work_order_comments` (
  `id` int(11) NOT NULL,
  `work_order_id` int(11) NOT NULL,
  `file_id` int(11) NOT NULL,
  `comment` varchar(1000) NOT NULL,
  `created_by` int(11) NOT NULL,
  `created_by_name` varchar(150) DEFAULT NULL,
  `created_by_role` varchar(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `work_order_files`
--

CREATE TABLE `work_order_files` (
  `id` int(11) NOT NULL,
  `work_order_id` int(11) NOT NULL,
  `kind` varchar(20) NOT NULL DEFAULT 'PENAWARAN',
  `title` varchar(200) NOT NULL,
  `folder` varchar(255) DEFAULT NULL,
  `revision_no` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `note` varchar(500) DEFAULT NULL,
  `pdf_path` varchar(255) DEFAULT NULL,
  `pdf_name` varchar(255) DEFAULT NULL,
  `dwg_path` varchar(255) DEFAULT NULL,
  `dwg_name` varchar(255) DEFAULT NULL,
  `uploaded_by` int(11) NOT NULL,
  `uploaded_by_name` varchar(150) DEFAULT NULL,
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `work_order_revisions`
--

CREATE TABLE `work_order_revisions` (
  `id` int(11) NOT NULL,
  `work_order_id` int(11) NOT NULL,
  `rev_no` int(11) NOT NULL DEFAULT 0,
  `pdf_path` varchar(255) DEFAULT NULL,
  `pdf_name` varchar(255) DEFAULT NULL,
  `answers_snapshot` longtext DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'MENUNGGU_ENGINEER',
  `submitted_by` int(11) DEFAULT NULL,
  `submitted_by_name` varchar(150) DEFAULT NULL,
  `submitted_at` datetime NOT NULL,
  `decision_note` varchar(500) DEFAULT NULL,
  `decided_by_name` varchar(150) DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `return_type` varchar(10) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `work_order_revreq`
--

CREATE TABLE `work_order_revreq` (
  `id` int(11) NOT NULL,
  `work_order_id` int(11) NOT NULL,
  `note` varchar(1000) NOT NULL,
  `created_by` int(11) NOT NULL,
  `created_by_name` varchar(150) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `resolved_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `wo_rate_log`
--

CREATE TABLE `wo_rate_log` (
  `id` int(11) NOT NULL,
  `ip` varchar(45) NOT NULL,
  `action` varchar(20) NOT NULL,
  `at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `app_settings`
--
ALTER TABLE `app_settings`
  ADD PRIMARY KEY (`setting_key`);

--
-- Indexes for table `berita_acara`
--
ALTER TABLE `berita_acara`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_year_seq` (`doc_year`,`seq`),
  ADD KEY `idx_tanggal` (`tanggal`);

--
-- Indexes for table `drafter_folder_dirs`
--
ALTER TABLE `drafter_folder_dirs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_dir` (`path_hash`),
  ADD KEY `idx_dir_folder` (`folder_name`);

--
-- Indexes for table `drafter_folder_files`
--
ALTER TABLE `drafter_folder_files`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_path` (`path_hash`),
  ADD KEY `idx_folder` (`folder_name`);

--
-- Indexes for table `drafter_folder_links`
--
ALTER TABLE `drafter_folder_links`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_df_link` (`uniq_key`),
  ADD KEY `idx_df_link_dest` (`dest_folder`);

--
-- Indexes for table `drafter_folder_pintasan`
--
ALTER TABLE `drafter_folder_pintasan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_folder_link` (`uniq_key`),
  ADD KEY `idx_link_dest` (`dest_folder`);

--
-- Indexes for table `drawings`
--
ALTER TABLE `drawings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_drawings_project_id` (`project_id`),
  ADD KEY `idx_drawings_number_revision` (`project_id`,`drawing_number`,`revision_number`),
  ADD KEY `fk_drawings_uploaded_by` (`uploaded_by`),
  ADD KEY `idx_drawings_folder` (`project_id`,`folder_name`),
  ADD KEY `idx_drawings_folder_id` (`folder_id`);

--
-- Indexes for table `drawing_comments`
--
ALTER TABLE `drawing_comments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_dc_project` (`project_id`,`drawing_number`(100));

--
-- Indexes for table `drawing_folders`
--
ALTER TABLE `drawing_folders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_folder_path` (`project_id`,`path`),
  ADD KEY `idx_folder_parent` (`parent_id`);

--
-- Indexes for table `drawing_shortcuts`
--
ALTER TABLE `drawing_shortcuts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_shortcut` (`project_id`,`target_type`,`target_ref`,`dest_folder_id`),
  ADD KEY `idx_dest` (`project_id`,`dest_folder_id`);

--
-- Indexes for table `drawing_shortcut_links`
--
ALTER TABLE `drawing_shortcut_links`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_link` (`project_id`,`uniq_key`),
  ADD KEY `idx_dest` (`project_id`,`dest_folder`(100)),
  ADD KEY `idx_target` (`target_project_id`,`target_type`,`target_ref`(100));

--
-- Indexes for table `drawing_shortcut_store`
--
ALTER TABLE `drawing_shortcut_store`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_store_link` (`project_id`,`uniq_key`),
  ADD KEY `idx_store_dest` (`project_id`,`dest_folder`(100));

--
-- Indexes for table `electrical_folder_dirs`
--
ALTER TABLE `electrical_folder_dirs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_dir` (`path_hash`),
  ADD KEY `idx_dir_folder` (`folder_name`);

--
-- Indexes for table `electrical_folder_files`
--
ALTER TABLE `electrical_folder_files`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_path` (`path_hash`),
  ADD KEY `idx_folder` (`folder_name`);

--
-- Indexes for table `electrical_folder_pintasan`
--
ALTER TABLE `electrical_folder_pintasan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_folder_link` (`uniq_key`),
  ADD KEY `idx_link_dest` (`dest_folder`);

--
-- Indexes for table `electrical_shortcut_store`
--
ALTER TABLE `electrical_shortcut_store`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_store_link` (`project_id`,`uniq_key`),
  ADD KEY `idx_store_dest` (`project_id`,`dest_folder`(100));

--
-- Indexes for table `email_outbox`
--
ALTER TABLE `email_outbox`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_wo_event` (`work_order_id`,`event_key`),
  ADD KEY `idx_status` (`status`,`created_at`);

--
-- Indexes for table `engineer_files`
--
ALTER TABLE `engineer_files`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_eng_project` (`project_id`),
  ADD KEY `idx_eng_status` (`status`);

--
-- Indexes for table `form_permintaan_barang`
--
ALTER TABLE `form_permintaan_barang`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_fpb_year_seq` (`doc_year`,`seq`),
  ADD KEY `idx_fpb_tanggal` (`tanggal_form`);

--
-- Indexes for table `kok_files`
--
ALTER TABLE `kok_files`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_kok_files_project_id` (`project_id`),
  ADD KEY `fk_kok_files_uploaded_by` (`uploaded_by`);

--
-- Indexes for table `konsep_files`
--
ALTER TABLE `konsep_files`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_project` (`project_id`);

--
-- Indexes for table `login_attempts`
--
ALTER TABLE `login_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_ip` (`username`,`ip`,`at`),
  ADD KEY `idx_ip` (`ip`,`at`);

--
-- Indexes for table `nesting_files`
--
ALTER TABLE `nesting_files`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_nesting_files_project_id` (`project_id`),
  ADD KEY `fk_nesting_files_uploaded_by` (`uploaded_by`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_notifications_project_id` (`project_id`),
  ADD KEY `idx_notifications_user_id` (`user_id`),
  ADD KEY `idx_notifications_created_at` (`created_at`);

--
-- Indexes for table `notification_reads`
--
ALTER TABLE `notification_reads`
  ADD PRIMARY KEY (`notification_id`,`role`);

--
-- Indexes for table `packing_progress`
--
ALTER TABLE `packing_progress`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_pp_project` (`project_id`);

--
-- Indexes for table `packing_progress_versions`
--
ALTER TABLE `packing_progress_versions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ppv_report` (`report_id`);

--
-- Indexes for table `password_requests`
--
ALTER TABLE `password_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_status_created` (`status`,`created_at`),
  ADD KEY `idx_account` (`account`);

--
-- Indexes for table `projects`
--
ALTER TABLE `projects`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_projects_po_number` (`po_number`),
  ADD KEY `fk_projects_created_by` (`created_by`);

--
-- Indexes for table `project_flow`
--
ALTER TABLE `project_flow`
  ADD PRIMARY KEY (`project_id`),
  ADD UNIQUE KEY `uq_wo` (`work_order_id`),
  ADD KEY `idx_instr` (`instruction_status`);

--
-- Indexes for table `qc_completions`
--
ALTER TABLE `qc_completions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_project` (`project_id`,`id`);

--
-- Indexes for table `qc_drawing_checks`
--
ALTER TABLE `qc_drawing_checks`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_project_drawing` (`project_id`,`drawing_id`);

--
-- Indexes for table `qc_drawing_done`
--
ALTER TABLE `qc_drawing_done`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_project` (`project_id`,`id`);

--
-- Indexes for table `qc_folder_files`
--
ALTER TABLE `qc_folder_files`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_qff_token` (`share_token`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_po` (`po_no`),
  ADD KEY `idx_qc_folder_name` (`folder_name`);

--
-- Indexes for table `qc_folder_peti`
--
ALTER TABLE `qc_folder_peti`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_qc_peti_po` (`po_no`);

--
-- Indexes for table `qc_folder_photos`
--
ALTER TABLE `qc_folder_photos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_qc_photo_po` (`po_no`);

--
-- Indexes for table `qc_packing_pdf`
--
ALTER TABLE `qc_packing_pdf`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_qpp_po` (`po_no`),
  ADD KEY `idx_qpp_cust` (`customer_id`,`target`),
  ADD KEY `idx_qpp_wo` (`work_order_id`,`target`);

--
-- Indexes for table `qc_revisions`
--
ALTER TABLE `qc_revisions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_qcrev_project` (`project_id`);

--
-- Indexes for table `revisi_desain`
--
ALTER TABLE `revisi_desain`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_status` (`status`);

--
-- Indexes for table `revisi_desain_history`
--
ALTER TABLE `revisi_desain_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_rd` (`rd_id`);

--
-- Indexes for table `revisi_desain_signature`
--
ALTER TABLE `revisi_desain_signature`
  ADD PRIMARY KEY (`user_id`);

--
-- Indexes for table `stock_items`
--
ALTER TABLE `stock_items`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_code` (`code`);

--
-- Indexes for table `stock_movements`
--
ALTER TABLE `stock_movements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_item` (`item_id`),
  ADD KEY `idx_created` (`created_at`),
  ADD KEY `idx_sm_project` (`project_id`);

--
-- Indexes for table `s_curve_files`
--
ALTER TABLE `s_curve_files`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_project` (`project_id`),
  ADD KEY `idx_active` (`project_id`,`is_active`);

--
-- Indexes for table `time_schedules`
--
ALTER TABLE `time_schedules`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_time_schedules_project_id` (`project_id`),
  ADD KEY `fk_time_schedules_uploaded_by` (`uploaded_by`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_users_username` (`username`);

--
-- Indexes for table `warehouse_reports`
--
ALTER TABLE `warehouse_reports`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_wr_project` (`project_id`);

--
-- Indexes for table `warehouse_report_versions`
--
ALTER TABLE `warehouse_report_versions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_report` (`report_id`,`rev_no`);

--
-- Indexes for table `work_orders`
--
ALTER TABLE `work_orders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_track_code` (`track_code`),
  ADD KEY `idx_created_by` (`created_by`),
  ADD KEY `idx_status` (`status`);

--
-- Indexes for table `work_order_comments`
--
ALTER TABLE `work_order_comments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_wo` (`work_order_id`),
  ADD KEY `idx_file` (`file_id`);

--
-- Indexes for table `work_order_files`
--
ALTER TABLE `work_order_files`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_wo` (`work_order_id`);

--
-- Indexes for table `work_order_revisions`
--
ALTER TABLE `work_order_revisions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_wo_rev` (`work_order_id`,`rev_no`),
  ADD KEY `idx_wo` (`work_order_id`);

--
-- Indexes for table `work_order_revreq`
--
ALTER TABLE `work_order_revreq`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_wo` (`work_order_id`);

--
-- Indexes for table `wo_rate_log`
--
ALTER TABLE `wo_rate_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ip_action` (`ip`,`action`,`at`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `berita_acara`
--
ALTER TABLE `berita_acara`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `drafter_folder_dirs`
--
ALTER TABLE `drafter_folder_dirs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `drafter_folder_files`
--
ALTER TABLE `drafter_folder_files`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `drafter_folder_links`
--
ALTER TABLE `drafter_folder_links`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `drafter_folder_pintasan`
--
ALTER TABLE `drafter_folder_pintasan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `drawings`
--
ALTER TABLE `drawings`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `drawing_comments`
--
ALTER TABLE `drawing_comments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `drawing_folders`
--
ALTER TABLE `drawing_folders`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `drawing_shortcuts`
--
ALTER TABLE `drawing_shortcuts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `drawing_shortcut_links`
--
ALTER TABLE `drawing_shortcut_links`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `drawing_shortcut_store`
--
ALTER TABLE `drawing_shortcut_store`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `electrical_folder_dirs`
--
ALTER TABLE `electrical_folder_dirs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `electrical_folder_files`
--
ALTER TABLE `electrical_folder_files`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `electrical_folder_pintasan`
--
ALTER TABLE `electrical_folder_pintasan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `electrical_shortcut_store`
--
ALTER TABLE `electrical_shortcut_store`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `email_outbox`
--
ALTER TABLE `email_outbox`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `engineer_files`
--
ALTER TABLE `engineer_files`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `form_permintaan_barang`
--
ALTER TABLE `form_permintaan_barang`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `kok_files`
--
ALTER TABLE `kok_files`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `konsep_files`
--
ALTER TABLE `konsep_files`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `login_attempts`
--
ALTER TABLE `login_attempts`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `nesting_files`
--
ALTER TABLE `nesting_files`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- AUTO_INCREMENT for table `packing_progress`
--
ALTER TABLE `packing_progress`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `packing_progress_versions`
--
ALTER TABLE `packing_progress_versions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `password_requests`
--
ALTER TABLE `password_requests`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `projects`
--
ALTER TABLE `projects`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `qc_completions`
--
ALTER TABLE `qc_completions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `qc_drawing_checks`
--
ALTER TABLE `qc_drawing_checks`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `qc_drawing_done`
--
ALTER TABLE `qc_drawing_done`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `qc_folder_files`
--
ALTER TABLE `qc_folder_files`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `qc_folder_peti`
--
ALTER TABLE `qc_folder_peti`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `qc_folder_photos`
--
ALTER TABLE `qc_folder_photos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `qc_packing_pdf`
--
ALTER TABLE `qc_packing_pdf`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `qc_revisions`
--
ALTER TABLE `qc_revisions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `revisi_desain`
--
ALTER TABLE `revisi_desain`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `revisi_desain_history`
--
ALTER TABLE `revisi_desain_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `stock_items`
--
ALTER TABLE `stock_items`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `stock_movements`
--
ALTER TABLE `stock_movements`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `s_curve_files`
--
ALTER TABLE `s_curve_files`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `time_schedules`
--
ALTER TABLE `time_schedules`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `warehouse_reports`
--
ALTER TABLE `warehouse_reports`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `warehouse_report_versions`
--
ALTER TABLE `warehouse_report_versions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `work_orders`
--
ALTER TABLE `work_orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `work_order_comments`
--
ALTER TABLE `work_order_comments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `work_order_files`
--
ALTER TABLE `work_order_files`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `work_order_revisions`
--
ALTER TABLE `work_order_revisions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `work_order_revreq`
--
ALTER TABLE `work_order_revreq`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `wo_rate_log`
--
ALTER TABLE `wo_rate_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `drawings`
--
ALTER TABLE `drawings`
  ADD CONSTRAINT `fk_drawings_folder` FOREIGN KEY (`folder_id`) REFERENCES `drawing_folders` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_drawings_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_drawings_uploaded_by` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `drawing_folders`
--
ALTER TABLE `drawing_folders`
  ADD CONSTRAINT `fk_dfolders_parent` FOREIGN KEY (`parent_id`) REFERENCES `drawing_folders` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_dfolders_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `engineer_files`
--
ALTER TABLE `engineer_files`
  ADD CONSTRAINT `fk_eng_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `kok_files`
--
ALTER TABLE `kok_files`
  ADD CONSTRAINT `fk_kok_files_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_kok_files_uploaded_by` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `nesting_files`
--
ALTER TABLE `nesting_files`
  ADD CONSTRAINT `fk_nesting_files_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_nesting_files_uploaded_by` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `fk_notifications_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `notification_reads`
--
ALTER TABLE `notification_reads`
  ADD CONSTRAINT `fk_reads_notification` FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `projects`
--
ALTER TABLE `projects`
  ADD CONSTRAINT `fk_projects_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `qc_revisions`
--
ALTER TABLE `qc_revisions`
  ADD CONSTRAINT `fk_qcrev_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `stock_movements`
--
ALTER TABLE `stock_movements`
  ADD CONSTRAINT `fk_stock_item` FOREIGN KEY (`item_id`) REFERENCES `stock_items` (`id`);

--
-- Constraints for table `time_schedules`
--
ALTER TABLE `time_schedules`
  ADD CONSTRAINT `fk_time_schedules_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_time_schedules_uploaded_by` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
