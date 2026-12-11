-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Waktu pembuatan: 11 Des 2026 pada 08.41
-- Versi server: 10.4.32-MariaDB
-- Versi PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `nalar_cendekia_crm`
--

-- --------------------------------------------------------

--
-- Struktur dari tabel `calon_pelanggan`
--

CREATE TABLE `calon_pelanggan` (
  `id` int(10) UNSIGNED NOT NULL,
  `nama_siswa` varchar(100) NOT NULL,
  `nama_wali` varchar(100) NOT NULL,
  `no_telepon` varchar(20) NOT NULL,
  `jenjang` enum('SD','SMP','SMA') NOT NULL,
  `program_id` int(10) UNSIGNED DEFAULT NULL,
  `sumber` enum('Referral','Media Sosial','Promosi','WhatsApp','Telepon','Kunjungan Langsung') NOT NULL,
  `status` enum('Lead Baru','Dihubungi','Berminat','Pendaftaran','Berhasil Mendaftar','Tidak Melanjutkan') NOT NULL DEFAULT 'Lead Baru',
  `catatan` text DEFAULT NULL,
  `pelanggan_id` int(10) UNSIGNED DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `calon_pelanggan`
--

INSERT INTO `calon_pelanggan` (`id`, `nama_siswa`, `nama_wali`, `no_telepon`, `jenjang`, `program_id`, `sumber`, `status`, `catatan`, `pelanggan_id`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 'Rafi Pratama', 'Dedi Pratama', '081322220001', 'SMA', 3, 'Referral', 'Berhasil Mendaftar', 'Sudah ikut kelas percobaan, menunggu keputusan orang tua', 13, 1, '2026-11-14 06:32:56', '2026-11-22 06:48:47'),
(2, 'Nayla Azzahra', 'Winda Lestari', '081322220002', 'SMP', 2, 'Media Sosial', 'Dihubungi', 'Bertanya lewat Instagram', NULL, 1, '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(3, 'Kenzo Alamsyah', 'Yusuf Alamsyah', '081322220003', 'SD', 1, 'WhatsApp', 'Lead Baru', NULL, NULL, 1, '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(4, 'Salsabila Rahma', 'Hendra Saputra', '081211110002', 'SMA', 3, 'Referral', 'Berhasil Mendaftar', 'Direkomendasikan Anindya Putri', 2, 1, '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(5, 'Dimas Prakoso', 'Eko Prakoso', '081322220005', 'SMP', 2, 'Kunjungan Langsung', 'Berhasil Mendaftar', 'Kelas percobaan terjadwal', 15, 1, '2026-11-14 06:32:56', '2026-11-22 14:49:43'),
(6, 'Aulia Kirana', 'Sinta Kirana', '081322220006', 'SD', 1, 'Media Sosial', 'Tidak Melanjutkan', 'Memilih bimbel lain', NULL, 1, '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(7, 'Farhan Maulana', 'Rahmat Maulana', '081322220007', 'SMA', 4, 'Telepon', 'Berhasil Mendaftar', 'Formulir pendaftaran diproses', 14, 1, '2026-11-14 06:32:56', '2026-11-22 14:49:01'),
(8, 'Tiara Lestari', 'Sri Wahyuni', '081211110003', 'SMP', 2, 'Referral', 'Berhasil Mendaftar', 'Direkomendasikan Salsabila Rahma', 3, 1, '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(9, 'Solikhul Hadi', 'Bambang', '082278934353', 'SMA', 1, 'Media Sosial', 'Berhasil Mendaftar', NULL, 12, 1, '2026-11-21 13:07:14', '2026-11-21 13:09:53');

-- --------------------------------------------------------

--
-- Struktur dari tabel `honor_tentor`
--

CREATE TABLE `honor_tentor` (
  `id` int(10) UNSIGNED NOT NULL,
  `kode_slip` varchar(30) NOT NULL,
  `tentor_id` int(10) UNSIGNED NOT NULL,
  `periode_bulan` varchar(7) NOT NULL,
  `total_sesi` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `tarif_per_sesi` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `total_honor_sesi` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `bonus` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `potongan` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `total_diterima` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `status` enum('draft','disetujui','dibayar') NOT NULL DEFAULT 'dibayar',
  `tanggal_bayar` date DEFAULT NULL,
  `metode_bayar` varchar(50) DEFAULT 'Transfer Bank',
  `catatan` text DEFAULT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `honor_tentor`
--

INSERT INTO `honor_tentor` (`id`, `kode_slip`, `tentor_id`, `periode_bulan`, `total_sesi`, `tarif_per_sesi`, `total_honor_sesi`, `bonus`, `potongan`, `total_diterima`, `status`, `tanggal_bayar`, `metode_bayar`, `catatan`, `dibuat_pada`) VALUES
(1, 'HON-202610-001', 1, '2026-10', 12, 75000, 900000, 50000, 0, 950000, 'dibayar', '2026-10-25', 'Transfer BCA', 'Honor mengajar kelas 12 Saintek reguler + bonus keaktifan presensi.', '2026-11-17 15:30:07'),
(2, 'HON-202610-002', 2, '2026-10', 10, 75000, 750000, 0, 0, 750000, 'dibayar', '2026-10-25', 'Transfer Mandiri', 'Honor bimbingan TPS UTBK SNBT.', '2026-11-17 15:30:07'),
(3, 'HON-202611-001', 1, '2026-11', 1, 75000, 75000, 0, 0, 75000, 'disetujui', '2026-11-22', 'Transfer Mandiri', NULL, '2026-11-22 07:29:26');

-- --------------------------------------------------------

--
-- Struktur dari tabel `interaksi`
--

CREATE TABLE `interaksi` (
  `id` int(10) UNSIGNED NOT NULL,
  `pelanggan_id` int(10) UNSIGNED DEFAULT NULL,
  `calon_id` int(10) UNSIGNED DEFAULT NULL,
  `tanggal` datetime NOT NULL,
  `jenis` enum('WhatsApp','Langsung','Media Sosial','Telepon','Pertanyaan','Keluhan') NOT NULL,
  `catatan` text NOT NULL,
  `dicatat_oleh` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `interaksi`
--

INSERT INTO `interaksi` (`id`, `pelanggan_id`, `calon_id`, `tanggal`, `jenis`, `catatan`, `dicatat_oleh`, `created_at`) VALUES
(1, NULL, 2, '2026-11-10 14:20:00', 'Media Sosial', 'Menanyakan jadwal dan biaya program SMP', 1, '2026-11-14 06:32:56'),
(2, NULL, 7, '2026-11-11 09:15:00', 'Telepon', 'Orang tua menanyakan syarat pendaftaran', 1, '2026-11-14 06:32:56'),
(3, 1, NULL, '2026-11-05 16:00:00', 'WhatsApp', 'Mengirim ringkasan kehadiran dan poin bulan Oktober', 1, '2026-11-14 06:32:56'),
(4, 3, NULL, '2026-11-12 10:30:00', 'WhatsApp', 'Mengingatkan pembayaran bulan November', 1, '2026-11-14 06:32:56'),
(5, 7, NULL, '2026-11-08 11:00:00', 'WhatsApp', 'Menawarkan jadwal sore, orang tua akan mempertimbangkan', 1, '2026-11-14 06:32:56'),
(6, 2, NULL, '2026-11-17 21:34:14', 'WhatsApp', 'Sudah dihubungi', 1, '2026-11-17 14:34:14'),
(7, NULL, 9, '2026-11-21 20:07:36', 'WhatsApp', 'berminat', 1, '2026-11-21 13:07:36');

-- --------------------------------------------------------

--
-- Struktur dari tabel `jadwal`
--

CREATE TABLE `jadwal` (
  `id` int(10) UNSIGNED NOT NULL,
  `pendaftaran_id` int(10) UNSIGNED NOT NULL,
  `kelas_id` int(10) UNSIGNED DEFAULT NULL,
  `mata_pelajaran_id` smallint(5) UNSIGNED NOT NULL,
  `hari` tinyint(3) UNSIGNED NOT NULL COMMENT '1=Senin 7=Minggu',
  `jam_mulai` time NOT NULL,
  `jam_selesai` time NOT NULL,
  `ruang` varchar(50) DEFAULT NULL,
  `pengajar` varchar(100) DEFAULT NULL,
  `tentor_id` int(10) UNSIGNED DEFAULT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `jadwal`
--

INSERT INTO `jadwal` (`id`, `pendaftaran_id`, `kelas_id`, `mata_pelajaran_id`, `hari`, `jam_mulai`, `jam_selesai`, `ruang`, `pengajar`, `tentor_id`, `aktif`, `dibuat_pada`) VALUES
(1, 1, NULL, 4, 1, '15:00:00', '16:30:00', 'Arjuna', 'Kak Dewi Lestari, S.Pd', 4, 1, '2026-11-21 13:23:43'),
(2, 11, NULL, 4, 3, '15:00:00', '16:30:00', 'Bima 13', 'Kak Sarah Maulida, M.Pd', 2, 1, '2026-11-22 07:19:55'),
(3, 5, NULL, 1, 6, '15:00:00', '16:30:00', 'Rumah Reza', 'Kak Dewi Lestari, S.Pd', 4, 1, '2026-11-22 07:27:34');

-- --------------------------------------------------------

--
-- Struktur dari tabel `jenjang_pendidikan`
--

CREATE TABLE `jenjang_pendidikan` (
  `id` tinyint(3) UNSIGNED NOT NULL,
  `kode` varchar(10) NOT NULL,
  `nama` varchar(50) NOT NULL,
  `urutan` tinyint(3) UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `jenjang_pendidikan`
--

INSERT INTO `jenjang_pendidikan` (`id`, `kode`, `nama`, `urutan`) VALUES
(1, 'SD', 'Sekolah Dasar', 1),
(2, 'SMP', 'Sekolah Menengah Pertama', 2),
(3, 'SMA', 'Sekolah Menengah Atas', 3);

-- --------------------------------------------------------

--
-- Struktur dari tabel `jurnal_mengajar`
--

CREATE TABLE `jurnal_mengajar` (
  `id` int(10) UNSIGNED NOT NULL,
  `tentor_id` int(10) UNSIGNED NOT NULL,
  `kelas_id` int(10) UNSIGNED DEFAULT NULL,
  `jadwal_id` int(10) UNSIGNED DEFAULT NULL,
  `tanggal` date NOT NULL,
  `jam_mulai` time DEFAULT NULL,
  `jam_selesai` time DEFAULT NULL,
  `materi` varchar(255) NOT NULL,
  `catatan` text DEFAULT NULL,
  `jml_siswa_hadir` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `jml_siswa_total` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `status` enum('draft','selesai') NOT NULL DEFAULT 'selesai',
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `jurnal_mengajar`
--

INSERT INTO `jurnal_mengajar` (`id`, `tentor_id`, `kelas_id`, `jadwal_id`, `tanggal`, `jam_mulai`, `jam_selesai`, `materi`, `catatan`, `jml_siswa_hadir`, `jml_siswa_total`, `status`, `dibuat_pada`) VALUES
(1, 1, 1, NULL, '2026-11-16', '15:30:00', '17:00:00', 'Persamaan Kuadrat & Trik Cepat UTBK', 'Siswa aktif berdiskusi. Pembahasan 12 butir soal selesai tuntas.', 12, 12, 'selesai', '2026-11-17 15:30:07'),
(2, 2, 2, NULL, '2026-11-16', '16:00:00', '17:30:00', 'Penalaran Induktif & Deduktif SNBT', 'Seluruh siswa hadir, pemahaman logika dasar meningkat.', 10, 10, 'selesai', '2026-11-17 15:30:07'),
(3, 3, 3, NULL, '2026-11-14', '14:00:00', '15:30:00', 'Hukum Newton & Penerapan Gerak Lurus', 'Latihan soal ASPD tingkat lanjut, perlu latihan tambahan di gaya gesek.', 8, 8, 'selesai', '2026-11-17 15:30:07'),
(4, 2, 2, NULL, '2026-11-23', '00:05:00', '01:35:00', 'BAB 5', NULL, 2, 4, 'selesai', '2026-11-22 17:05:59');

-- --------------------------------------------------------

--
-- Struktur dari tabel `kelas`
--

CREATE TABLE `kelas` (
  `id` int(10) UNSIGNED NOT NULL,
  `nama_kelas` varchar(100) NOT NULL,
  `jenjang_id` tinyint(3) UNSIGNED NOT NULL,
  `paket_id` smallint(5) UNSIGNED DEFAULT NULL,
  `tentor_id` int(10) UNSIGNED DEFAULT NULL,
  `tentor` varchar(100) DEFAULT NULL,
  `ruang` varchar(50) DEFAULT NULL,
  `kapasitas` tinyint(3) UNSIGNED NOT NULL DEFAULT 15,
  `tahun_ajaran` varchar(20) NOT NULL DEFAULT '2026/2027',
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `kelas`
--

INSERT INTO `kelas` (`id`, `nama_kelas`, `jenjang_id`, `paket_id`, `tentor_id`, `tentor`, `ruang`, `kapasitas`, `tahun_ajaran`, `aktif`, `dibuat_pada`) VALUES
(1, '12 SMA - Reguler Saintek A', 3, NULL, 1, 'Kak Budi, S.Si', 'Ruang Bima (Lt. 2)', 15, '2026/2027', 1, '2026-11-17 15:04:45'),
(2, '12 SMA - Pejuang UTBK SNBT', 3, NULL, 2, 'Kak Sarah, M.Pd', 'Ruang Arjuna (Lt. 1)', 12, '2026/2027', 1, '2026-11-17 15:04:45'),
(3, '9 SMP - Intensif ASPD & UN', 2, NULL, 3, 'Kak Dimas, S.Pd', 'Ruang Nakula (Lt. 1)', 15, '2026/2027', 1, '2026-11-17 15:04:45'),
(4, '6 SD - Juara Prestasi', 1, NULL, 4, 'Kak Dewi, S.Pd', 'Ruang Sadewa (Lt. 2)', 10, '2026/2027', 1, '2026-11-17 15:04:45'),
(5, '12 Matematika', 3, NULL, 1, 'Kak Budi Santoso, S.Si', 'Bima 13', 15, '2026/2027', 1, '2026-11-21 13:25:13');

-- --------------------------------------------------------

--
-- Struktur dari tabel `kelas_siswa`
--

CREATE TABLE `kelas_siswa` (
  `id` int(10) UNSIGNED NOT NULL,
  `kelas_id` int(10) UNSIGNED NOT NULL,
  `pelanggan_id` int(10) UNSIGNED NOT NULL,
  `tanggal_masuk` date NOT NULL,
  `status` enum('aktif','pindah','keluar') NOT NULL DEFAULT 'aktif'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `kelas_siswa`
--

INSERT INTO `kelas_siswa` (`id`, `kelas_id`, `pelanggan_id`, `tanggal_masuk`, `status`) VALUES
(1, 2, 1, '2026-11-21', 'aktif'),
(2, 2, 9, '2026-11-21', 'aktif'),
(3, 2, 2, '2026-11-21', 'aktif'),
(4, 2, 12, '2026-11-21', 'aktif'),
(5, 5, 1, '2026-11-21', 'aktif');

-- --------------------------------------------------------

--
-- Struktur dari tabel `keluhan`
--

CREATE TABLE `keluhan` (
  `id` int(10) UNSIGNED NOT NULL,
  `pelanggan_id` int(10) UNSIGNED NOT NULL,
  `tanggal` date NOT NULL,
  `kategori` enum('Pengajar','Jadwal','Biaya dan Pembayaran','Fasilitas','Poin dan Membership','Lainnya') NOT NULL,
  `deskripsi` text NOT NULL,
  `status` enum('Baru','Diproses','Selesai') NOT NULL DEFAULT 'Baru',
  `tindak_lanjut` text DEFAULT NULL,
  `ditangani_oleh` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `keluhan`
--

INSERT INTO `keluhan` (`id`, `pelanggan_id`, `tanggal`, `kategori`, `deskripsi`, `status`, `tindak_lanjut`, `ditangani_oleh`, `created_at`, `updated_at`) VALUES
(1, 2, '2026-11-06', 'Jadwal', 'Orang tua meminta pindah jadwal ke hari Selasa', 'Diproses', 'Sedang dicek kuota kelas hari Selasa', 1, '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(2, 5, '2026-11-09', 'Pengajar', 'Siswa merasa kesulitan mengikuti penjelasan pengajar matematika', 'Baru', NULL, NULL, '2026-11-14 06:32:56', '2026-11-14 06:32:56');

-- --------------------------------------------------------

--
-- Struktur dari tabel `konfirmasi_bayar`
--

CREATE TABLE `konfirmasi_bayar` (
  `id` int(10) UNSIGNED NOT NULL,
  `pembayaran_id` int(10) UNSIGNED NOT NULL,
  `pelanggan_id` int(10) UNSIGNED NOT NULL,
  `bank_tujuan` varchar(50) NOT NULL,
  `nama_pengirim` varchar(100) NOT NULL,
  `tanggal_bayar` date NOT NULL,
  `nominal` int(10) UNSIGNED NOT NULL,
  `catatan` varchar(255) DEFAULT NULL,
  `status` enum('menunggu','diverifikasi','ditolak') NOT NULL DEFAULT 'menunggu',
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `konfirmasi_bayar`
--

INSERT INTO `konfirmasi_bayar` (`id`, `pembayaran_id`, `pelanggan_id`, `bank_tujuan`, `nama_pengirim`, `tanggal_bayar`, `nominal`, `catatan`, `status`, `dibuat_pada`) VALUES
(1, 13, 12, 'BCA - 8730912831 (Nalar Cendekia)', 'Bambang', '2026-11-21', 1400000, NULL, 'menunggu', '2026-11-21 13:14:42'),
(2, 15, 13, 'BCA - 8730912831 (Nalar Cendekia)', 'Dedi Pratama', '2026-11-22', 1000000, NULL, 'menunggu', '2026-11-22 14:42:04');

-- --------------------------------------------------------

--
-- Struktur dari tabel `kuis`
--

CREATE TABLE `kuis` (
  `id` int(10) UNSIGNED NOT NULL,
  `judul` varchar(150) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `jenjang_id` tinyint(3) UNSIGNED NOT NULL,
  `mata_pelajaran_id` smallint(5) UNSIGNED NOT NULL,
  `durasi_menit` smallint(5) UNSIGNED NOT NULL DEFAULT 15,
  `nilai_lulus` tinyint(3) UNSIGNED NOT NULL DEFAULT 75,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `dibuat_oleh` int(10) UNSIGNED DEFAULT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `kuis`
--

INSERT INTO `kuis` (`id`, `judul`, `deskripsi`, `jenjang_id`, `mata_pelajaran_id`, `durasi_menit`, `nilai_lulus`, `aktif`, `dibuat_oleh`, `dibuat_pada`) VALUES
(1, 'Evaluasi Pemahaman Dasar Matematika', 'Kuis evaluasi interaktif untuk mengukur pemahaman materi inti. Siswa yang meraih nilai minimal 75 berhak mendapatkan Sertifikat Kelulusan resmi.', 1, 1, 15, 75, 1, NULL, '2026-12-11 07:31:58');

-- --------------------------------------------------------

--
-- Struktur dari tabel `kuis_hasil`
--

CREATE TABLE `kuis_hasil` (
  `id` int(10) UNSIGNED NOT NULL,
  `kuis_id` int(10) UNSIGNED NOT NULL,
  `pelanggan_id` int(10) UNSIGNED NOT NULL,
  `total_soal` smallint(5) UNSIGNED NOT NULL,
  `jumlah_benar` smallint(5) UNSIGNED NOT NULL,
  `nilai` decimal(5,2) NOT NULL,
  `lulus` tinyint(1) NOT NULL DEFAULT 0,
  `jawaban_json` text DEFAULT NULL,
  `dikerjakan_pada` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `kuis_soal`
--

CREATE TABLE `kuis_soal` (
  `id` int(10) UNSIGNED NOT NULL,
  `kuis_id` int(10) UNSIGNED NOT NULL,
  `pertanyaan` text NOT NULL,
  `opsi_a` varchar(255) NOT NULL,
  `opsi_b` varchar(255) NOT NULL,
  `opsi_c` varchar(255) NOT NULL,
  `opsi_d` varchar(255) NOT NULL,
  `jawaban_benar` enum('A','B','C','D') NOT NULL,
  `pembahasan` text DEFAULT NULL,
  `urutan` smallint(5) UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `kuis_soal`
--

INSERT INTO `kuis_soal` (`id`, `kuis_id`, `pertanyaan`, `opsi_a`, `opsi_b`, `opsi_c`, `opsi_d`, `jawaban_benar`, `pembahasan`, `urutan`) VALUES
(1, 1, 'Berapakah hasil dari 12 × 8 + 24 ÷ 6?', '96', '100', '104', '120', 'B', 'Kerjakan perkalian dan pembagian terlebih dahulu: (12 × 8) + (24 ÷ 6) = 96 + 4 = 100.', 1),
(2, 1, 'Jika sebuah persegi memiliki keliling 36 cm, berapakah luas persegi tersebut?', '36 cm²', '64 cm²', '81 cm²', '144 cm²', 'C', 'Sisi persegi = 36 ÷ 4 = 9 cm. Maka luas = 9 × 9 = 81 cm².', 2),
(3, 1, 'Manakah pernyataan yang paling tepat mengenai pola belajar yang efektif?', 'Belajar mendadak semalam sebelum ujian', 'Belajar rutin secara bertahap disertai latihan soal dan evaluasi', 'Menghafal seluruh buku tanpa memahami konsep', 'Hanya membaca ringkasan tanpa pernah berlatih soal', 'B', 'Belajar rutin bertahap dengan latihan soal membantu daya ingat jangka panjang dan pemahaman konsep.', 3),
(4, 1, 'Sebuah kelas bimbel terdiri dari 15 siswa. Jika 80% siswa hadir pada pertemuan hari ini, berapa jumlah siswa yang hadir?', '10 siswa', '11 siswa', '12 siswa', '14 siswa', 'C', '80% × 15 = (80/100) × 15 = 12 siswa.', 4);

-- --------------------------------------------------------

--
-- Struktur dari tabel `level_member`
--

CREATE TABLE `level_member` (
  `id` int(10) UNSIGNED NOT NULL,
  `nama_level` varchar(20) NOT NULL,
  `min_poin` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `diskon_persen` decimal(5,2) NOT NULL DEFAULT 0.00,
  `keterangan` varchar(150) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `level_member`
--

INSERT INTO `level_member` (`id`, `nama_level`, `min_poin`, `diskon_persen`, `keterangan`) VALUES
(1, 'Bronze', 0, 0.00, 'Level awal'),
(2, 'Silver', 50, 5.00, 'Diskon biaya bulanan 5%'),
(3, 'Gold', 120, 10.00, 'Diskon biaya bulanan 10%');

-- --------------------------------------------------------

--
-- Struktur dari tabel `mata_pelajaran`
--

CREATE TABLE `mata_pelajaran` (
  `id` smallint(5) UNSIGNED NOT NULL,
  `jenjang_id` tinyint(3) UNSIGNED NOT NULL,
  `nama` varchar(100) NOT NULL,
  `biaya_tambahan` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `urutan` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `mata_pelajaran`
--

INSERT INTO `mata_pelajaran` (`id`, `jenjang_id`, `nama`, `biaya_tambahan`, `aktif`, `urutan`, `dibuat_pada`) VALUES
(1, 1, 'Matematika', 200000, 1, 1, '2026-11-17 14:23:53'),
(2, 1, 'IPA', 200000, 1, 2, '2026-11-17 14:24:08'),
(3, 2, 'Sejarah Indonesia', 300000, 1, 3, '2026-11-17 14:24:32'),
(4, 3, 'Matematika', 400000, 1, 1, '2026-11-17 14:25:01'),
(5, 3, 'IPA', 400000, 1, 2, '2026-11-17 14:26:48'),
(6, 3, 'IPS', 400000, 1, 3, '2026-11-17 14:27:11');

-- --------------------------------------------------------

--
-- Struktur dari tabel `materi_belajar`
--

CREATE TABLE `materi_belajar` (
  `id` int(10) UNSIGNED NOT NULL,
  `mata_pelajaran_id` smallint(5) UNSIGNED NOT NULL,
  `jenjang_id` tinyint(3) UNSIGNED NOT NULL,
  `judul` varchar(150) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `tipe` enum('pdf','drive','link') NOT NULL DEFAULT 'drive',
  `url_file` varchar(255) NOT NULL,
  `diunduh` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `materi_belajar`
--

INSERT INTO `materi_belajar` (`id`, `mata_pelajaran_id`, `jenjang_id`, `judul`, `deskripsi`, `tipe`, `url_file`, `diunduh`, `dibuat_pada`) VALUES
(1, 1, 1, 'Kumpulan Rumus Praktis & Trik Cepat', 'Ringkasan rumus dasar dan trik penyelesaian soal hitungan dalam 30 detik.', 'drive', 'https://drive.google.com', 24, '2026-11-17 15:04:45'),
(2, 2, 1, 'Paket Latihan Soal Evaluasi & Pembahasan', 'Modul 50 butir latihan soal ujian beserta pembahasan terperinci.', 'pdf', 'https://drive.google.com', 18, '2026-11-17 15:04:45');

-- --------------------------------------------------------

--
-- Struktur dari tabel `membership`
--

CREATE TABLE `membership` (
  `id` int(10) UNSIGNED NOT NULL,
  `pelanggan_id` int(10) UNSIGNED NOT NULL,
  `nomor_member` varchar(20) NOT NULL,
  `level_id` int(10) UNSIGNED NOT NULL,
  `total_diperoleh` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `saldo_poin` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `status` enum('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `tanggal_daftar` date NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `membership`
--

INSERT INTO `membership` (`id`, `pelanggan_id`, `nomor_member`, `level_id`, `total_diperoleh`, `saldo_poin`, `status`, `tanggal_daftar`, `created_at`, `updated_at`) VALUES
(1, 1, 'NC-2026-0001', 2, 53, 53, 'aktif', '2026-06-15', '2026-11-14 06:32:56', '2026-11-22 17:05:59'),
(2, 2, 'NC-2026-0002', 1, 33, 33, 'aktif', '2026-09-20', '2026-11-14 06:32:56', '2026-11-17 14:37:24'),
(3, 3, 'NC-2026-0003', 1, 20, 20, 'aktif', '2026-09-25', '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(4, 5, 'NC-2026-0004', 1, 12, 12, 'aktif', '2026-07-10', '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(5, 12, 'NC-2026-0005', 1, 10, 0, 'aktif', '2026-11-21', '2026-11-21 13:10:45', '2026-11-21 13:21:53'),
(6, 7, 'NC-2026-0006', 1, 10, 10, 'aktif', '2026-11-21', '2026-11-21 13:59:44', '2026-11-21 13:59:44'),
(7, 4, 'NC-2026-0007', 1, 10, 10, 'aktif', '2026-11-21', '2026-11-21 14:01:04', '2026-11-21 14:01:04'),
(8, 13, 'NC-2026-0008', 1, 10, 10, 'aktif', '2026-11-22', '2026-11-22 07:16:00', '2026-11-22 07:16:00'),
(9, 9, 'NC-2026-0009', 1, 11, 11, 'aktif', '2026-11-22', '2026-11-22 14:46:34', '2026-11-22 17:05:59'),
(10, 14, 'NC-2026-0010', 1, 10, 10, 'aktif', '2026-11-22', '2026-11-22 14:49:08', '2026-11-22 14:49:08'),
(11, 15, 'NC-2026-0011', 1, 10, 10, 'aktif', '2026-11-22', '2026-11-22 14:52:51', '2026-11-22 14:52:51');

-- --------------------------------------------------------

--
-- Struktur dari tabel `notifikasi_dibaca`
--

CREATE TABLE `notifikasi_dibaca` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `notif_key` varchar(50) NOT NULL,
  `jumlah_terakhir` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `dibaca_pada` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `notifikasi_dibaca`
--

INSERT INTO `notifikasi_dibaca` (`id`, `user_id`, `notif_key`, `jumlah_terakhir`, `dibaca_pada`) VALUES
(1, 1, 'konfirmasi_bayar', 2, '2026-11-22 16:40:10'),
(3, 1, 'tagihan_lewat', 6, '2026-11-22 16:40:17'),
(4, 1, 'keluhan_baru', 1, '2026-11-22 16:37:40'),
(5, 1, 'lead_baru', 1, '2026-11-22 16:37:48'),
(6, 1, 'siswa_berisiko', 3, '2026-11-22 16:37:40');

-- --------------------------------------------------------

--
-- Struktur dari tabel `paket_bimbel`
--

CREATE TABLE `paket_bimbel` (
  `id` smallint(5) UNSIGNED NOT NULL,
  `jenjang_id` tinyint(3) UNSIGNED NOT NULL,
  `jenjang` varchar(10) NOT NULL,
  `nama_paket` varchar(100) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `harga_paket` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp(),
  `diubah_pada` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `paket_bimbel`
--

INSERT INTO `paket_bimbel` (`id`, `jenjang_id`, `jenjang`, `nama_paket`, `deskripsi`, `harga_paket`, `aktif`, `dibuat_pada`, `diubah_pada`) VALUES
(1, 3, 'SMA', 'Saintek', 'Pelajaran Saintek', 1000000, 1, '2026-11-17 14:25:54', '2026-11-17 14:25:54');

-- --------------------------------------------------------

--
-- Struktur dari tabel `paket_mapel`
--

CREATE TABLE `paket_mapel` (
  `id` int(10) UNSIGNED NOT NULL,
  `paket_id` smallint(5) UNSIGNED NOT NULL,
  `mata_pelajaran_id` smallint(5) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `paket_mapel`
--

INSERT INTO `paket_mapel` (`id`, `paket_id`, `mata_pelajaran_id`) VALUES
(1, 1, 4),
(2, 1, 5);

-- --------------------------------------------------------

--
-- Struktur dari tabel `pelanggan`
--

CREATE TABLE `pelanggan` (
  `id` int(10) UNSIGNED NOT NULL,
  `nama_siswa` varchar(100) NOT NULL,
  `jenjang` enum('SD','SMP','SMA') NOT NULL,
  `jenjang_id` tinyint(3) UNSIGNED DEFAULT NULL,
  `sekolah` varchar(100) DEFAULT NULL,
  `nama_wali` varchar(100) NOT NULL,
  `hubungan_wali` enum('Ayah','Ibu','Wali') NOT NULL DEFAULT 'Ibu',
  `no_telepon` varchar(20) NOT NULL,
  `alamat` varchar(255) DEFAULT NULL,
  `program_id` int(10) UNSIGNED DEFAULT NULL,
  `pendaftaran_aktif_id` int(10) UNSIGNED DEFAULT NULL,
  `tanggal_daftar` date NOT NULL,
  `status` enum('aktif','tidak_aktif') NOT NULL DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `pelanggan`
--

INSERT INTO `pelanggan` (`id`, `nama_siswa`, `jenjang`, `jenjang_id`, `sekolah`, `nama_wali`, `hubungan_wali`, `no_telepon`, `alamat`, `program_id`, `pendaftaran_aktif_id`, `tanggal_daftar`, `status`, `created_at`, `updated_at`) VALUES
(1, 'Anindya Putri', 'SMA', 3, 'SMAN 1 Jambi', 'Ratna Dewi', 'Ibu', '081211110001', 'Telanaipura, Kota Jambi', 1, 6, '2026-06-15', 'aktif', '2026-11-14 06:32:56', '2026-11-22 06:43:35'),
(2, 'Salsabila Rahma', 'SMA', 3, 'SMAN 3 Jambi', 'Hendra Saputra', 'Ayah', '081211110002', 'Kotabaru, Kota Jambi', 1, 7, '2026-09-20', 'aktif', '2026-11-14 06:32:56', '2026-11-22 06:43:35'),
(3, 'Tiara Lestari', 'SMP', 2, 'SMPN 5 Jambi', 'Sri Wahyuni', 'Ibu', '081211110003', 'Paal Merah, Kota Jambi', NULL, 13, '2026-09-25', 'aktif', '2026-11-14 06:32:56', '2026-11-22 14:54:18'),
(4, 'Reza Firmansyah', 'SD', 1, 'SDN 47 Jambi', 'Agus Firmansyah', 'Ayah', '081211110004', 'Pasir Putih, Kota Jambi', NULL, 5, '2026-08-03', 'aktif', '2026-11-14 06:32:56', '2026-11-21 14:01:04'),
(5, 'Naufal Hakim', 'SMP', 2, 'SMPN 2 Jambi', 'Lina Marlina', 'Ibu', '081211110005', 'Simpang III Sipin, Kota Jambi', NULL, 10, '2026-07-10', 'aktif', '2026-11-14 06:32:56', '2026-11-22 06:43:35'),
(6, 'Bagas Wicaksono', 'SMA', 3, 'SMAN 4 Jambi', 'Teguh Wicaksono', 'Ayah', '081211110006', 'Mayang Mangurai, Kota Jambi', 3, NULL, '2025-07-14', 'tidak_aktif', '2026-11-14 06:32:56', '2026-11-21 13:51:32'),
(7, 'Citra Maharani', 'SMP', 2, 'SMPN 7 Jambi', 'Fitri Handayani', 'Ibu', '081211110007', 'Handil Jaya, Kota Jambi', NULL, 4, '2025-08-02', 'aktif', '2026-11-14 06:32:56', '2026-11-21 14:11:00'),
(8, 'Darrel Nugraha', 'SD', 1, 'SDN 112 Jambi', 'Bambang Nugraha', 'Ayah', '081211110008', 'Thehok, Kota Jambi', 1, NULL, '2025-09-01', 'tidak_aktif', '2026-11-14 06:32:56', '2026-11-21 13:51:32'),
(9, 'Elisa Putri', 'SMA', 3, 'SMAN 2 Jambi', 'Maya Sari', 'Ibu', '081211110009', 'Sungai Putri, Kota Jambi', 1, 8, '2025-07-20', 'aktif', '2026-11-14 06:32:56', '2026-11-22 06:43:35'),
(10, 'Gilang Ramadhan', 'SMP', 2, 'SMPN 9 Jambi', 'Rudi Hartono', 'Ayah', '081211110010', 'Talang Banjar, Kota Jambi', 2, NULL, '2025-06-30', 'tidak_aktif', '2026-11-14 06:32:56', '2026-11-21 13:51:32'),
(11, 'Hana Safira', 'SD', 1, 'SDN 36 Jambi', 'Nurhayati', 'Ibu', '081211110011', 'Kenali Besar, Kota Jambi', 1, NULL, '2025-10-05', 'tidak_aktif', '2026-11-14 06:32:56', '2026-11-21 13:51:32'),
(12, 'Solikhul Hadi', 'SMA', 3, 'SMAN 2 Tebo', 'Bambang', 'Ayah', '082278934353', 'Jl. Serayu', 1, 1, '2026-11-21', 'aktif', '2026-11-21 13:09:53', '2026-11-22 06:43:35'),
(13, 'Rafi Pratama', 'SMA', 3, 'SMAN 2 Tebo', 'Dedi Pratama', 'Ibu', '081322220001', 'Jl. Serayu', 1, 11, '2026-11-22', 'aktif', '2026-11-22 06:48:47', '2026-11-22 07:16:00'),
(14, 'Farhan Maulana', 'SMA', 3, 'SMAN 5 Tebo', 'Rahmat Maulana', 'Ibu', '081322220007', 'Jl. Serayu', 1, 14, '2026-11-22', 'aktif', '2026-11-22 14:49:01', '2026-11-22 14:57:19'),
(15, 'Dimas Prakoso', 'SMP', 2, 'SMAN 5 Tebo', 'Eko Prakoso', 'Ibu', '081322220005', 'Jl. Serayu', NULL, 12, '2026-11-22', 'aktif', '2026-11-22 14:49:43', '2026-11-22 14:52:50');

-- --------------------------------------------------------

--
-- Struktur dari tabel `pembayaran`
--

CREATE TABLE `pembayaran` (
  `id` int(10) UNSIGNED NOT NULL,
  `pelanggan_id` int(10) UNSIGNED NOT NULL,
  `pendaftaran_id` int(10) UNSIGNED DEFAULT NULL,
  `periode` date NOT NULL COMMENT 'tanggal 1 pada bulan tagihan',
  `jatuh_tempo` date NOT NULL,
  `tanggal_bayar` date DEFAULT NULL,
  `jumlah_tagihan` decimal(12,2) NOT NULL,
  `diskon_persen` decimal(5,2) NOT NULL DEFAULT 0.00,
  `jumlah_bayar` decimal(12,2) DEFAULT NULL,
  `metode` enum('tunai','transfer','qris') DEFAULT NULL,
  `status` enum('belum_bayar','lunas') NOT NULL DEFAULT 'belum_bayar',
  `dicatat_oleh` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `pembayaran`
--

INSERT INTO `pembayaran` (`id`, `pelanggan_id`, `pendaftaran_id`, `periode`, `jatuh_tempo`, `tanggal_bayar`, `jumlah_tagihan`, `diskon_persen`, `jumlah_bayar`, `metode`, `status`, `dicatat_oleh`, `created_at`, `updated_at`) VALUES
(1, 1, NULL, '2026-09-01', '2026-09-10', '2026-09-08', 450000.00, 0.00, 450000.00, 'transfer', 'lunas', 1, '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(2, 1, NULL, '2026-10-01', '2026-10-10', '2026-10-09', 450000.00, 0.00, 450000.00, 'transfer', 'lunas', 1, '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(3, 1, NULL, '2026-11-01', '2026-11-10', '2026-11-10', 450000.00, 5.00, 427500.00, 'qris', 'lunas', 1, '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(4, 2, NULL, '2026-10-01', '2026-10-10', '2026-10-08', 450000.00, 0.00, 450000.00, 'tunai', 'lunas', 1, '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(5, 2, NULL, '2026-11-01', '2026-11-10', '2026-11-12', 450000.00, 0.00, 450000.00, 'tunai', 'lunas', 1, '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(6, 3, NULL, '2026-10-01', '2026-10-10', '2026-10-10', 400000.00, 0.00, 400000.00, 'qris', 'lunas', 1, '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(7, 3, NULL, '2026-11-01', '2026-11-10', NULL, 400000.00, 0.00, NULL, NULL, 'belum_bayar', NULL, '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(8, 4, NULL, '2026-10-01', '2026-10-10', '2026-10-05', 350000.00, 0.00, 350000.00, 'tunai', 'lunas', 1, '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(9, 4, NULL, '2026-11-01', '2026-11-10', '2026-11-04', 350000.00, 0.00, 350000.00, 'tunai', 'lunas', 1, '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(10, 5, NULL, '2026-09-01', '2026-09-10', '2026-09-18', 400000.00, 0.00, 400000.00, 'transfer', 'lunas', 1, '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(11, 5, NULL, '2026-10-01', '2026-10-10', '2026-10-20', 400000.00, 0.00, 400000.00, 'transfer', 'lunas', 1, '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(12, 5, NULL, '2026-11-01', '2026-11-10', NULL, 400000.00, 0.00, NULL, NULL, 'belum_bayar', NULL, '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(13, 12, 1, '2026-11-01', '2026-11-10', '2026-11-21', 1400000.00, 0.00, 1400000.00, 'transfer', 'lunas', 1, '2026-11-21 13:10:45', '2026-11-21 13:15:42'),
(14, 7, 4, '2026-11-01', '2026-11-10', NULL, 300000.00, 0.00, NULL, NULL, 'belum_bayar', 1, '2026-11-21 13:59:44', '2026-11-21 13:59:44'),
(15, 13, 11, '2026-11-01', '2026-11-10', '2026-11-22', 1000000.00, 0.00, 1000000.00, 'transfer', 'lunas', 1, '2026-11-22 07:16:00', '2026-11-22 14:43:01'),
(16, 9, 8, '2026-11-01', '2026-11-10', NULL, 1000000.00, 0.00, NULL, NULL, 'belum_bayar', 1, '2026-11-22 14:45:29', '2026-11-22 14:45:29'),
(17, 15, 12, '2026-11-01', '2026-11-10', NULL, 300000.00, 0.00, NULL, NULL, 'belum_bayar', 1, '2026-11-22 14:52:51', '2026-11-22 14:52:51'),
(18, 14, 14, '2026-11-01', '2026-11-10', NULL, 1000000.00, 0.00, NULL, NULL, 'belum_bayar', 1, '2026-11-22 14:57:19', '2026-11-22 14:57:19');

-- --------------------------------------------------------

--
-- Struktur dari tabel `pendaftaran`
--

CREATE TABLE `pendaftaran` (
  `id` int(10) UNSIGNED NOT NULL,
  `pelanggan_id` int(10) UNSIGNED NOT NULL,
  `paket_id` smallint(5) UNSIGNED DEFAULT NULL,
  `jenjang_id` tinyint(3) UNSIGNED NOT NULL,
  `harga_paket_snapshot` int(10) UNSIGNED NOT NULL,
  `total_mapel_tambahan` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `tanggal_mulai` date NOT NULL,
  `tanggal_selesai` date DEFAULT NULL,
  `status` enum('draft','aktif','selesai','batal') NOT NULL DEFAULT 'draft',
  `catatan` text DEFAULT NULL,
  `dibuat_oleh` int(10) UNSIGNED DEFAULT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp(),
  `diubah_pada` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `pendaftaran`
--

INSERT INTO `pendaftaran` (`id`, `pelanggan_id`, `paket_id`, `jenjang_id`, `harga_paket_snapshot`, `total_mapel_tambahan`, `tanggal_mulai`, `tanggal_selesai`, `status`, `catatan`, `dibuat_oleh`, `dibuat_pada`, `diubah_pada`) VALUES
(1, 12, 1, 3, 1000000, 400000, '2026-11-21', NULL, 'aktif', NULL, 1, '2026-11-21 13:10:20', '2026-11-22 06:43:35'),
(4, 7, NULL, 2, 0, 300000, '2026-11-21', NULL, 'aktif', NULL, 1, '2026-11-21 13:59:33', '2026-11-21 14:11:00'),
(5, 4, NULL, 1, 0, 200000, '2026-11-21', NULL, 'aktif', NULL, 1, '2026-11-21 14:00:58', '2026-11-21 14:01:04'),
(6, 1, 1, 3, 1000000, 0, '2026-11-22', NULL, 'aktif', 'Pendaftaran Program Saintek SMA', NULL, '2026-11-22 06:43:35', '2026-11-22 06:43:35'),
(7, 2, 1, 3, 1000000, 0, '2026-11-22', NULL, 'aktif', 'Pendaftaran Program Saintek SMA', NULL, '2026-11-22 06:43:35', '2026-11-22 06:43:35'),
(8, 9, 1, 3, 1000000, 0, '2026-11-22', NULL, 'aktif', 'Pendaftaran Program Saintek SMA', NULL, '2026-11-22 06:43:35', '2026-11-22 06:43:35'),
(9, 3, NULL, 2, 0, 300000, '2026-11-22', NULL, 'selesai', 'Pendaftaran Les Satuan SMP', NULL, '2026-11-22 06:43:35', '2026-11-22 14:54:18'),
(10, 5, NULL, 2, 0, 300000, '2026-11-22', NULL, 'aktif', 'Pendaftaran Les Satuan SMP', NULL, '2026-11-22 06:43:35', '2026-11-22 06:43:35'),
(11, 13, 1, 3, 1000000, 0, '2026-11-22', '2026-12-22', 'aktif', NULL, 1, '2026-11-22 07:15:47', '2026-11-22 07:16:00'),
(12, 15, NULL, 2, 0, 300000, '2026-11-22', NULL, 'aktif', NULL, 1, '2026-11-22 14:52:45', '2026-11-22 14:52:50'),
(13, 3, NULL, 2, 0, 300000, '2026-11-22', NULL, 'aktif', NULL, 1, '2026-11-22 14:54:09', '2026-11-22 14:54:18'),
(14, 14, 1, 3, 1000000, 0, '2026-11-22', NULL, 'aktif', NULL, 1, '2026-11-22 14:57:13', '2026-11-22 14:57:19');

-- --------------------------------------------------------

--
-- Struktur dari tabel `pendaftaran_mapel`
--

CREATE TABLE `pendaftaran_mapel` (
  `id` int(10) UNSIGNED NOT NULL,
  `pendaftaran_id` int(10) UNSIGNED NOT NULL,
  `mata_pelajaran_id` smallint(5) UNSIGNED NOT NULL,
  `is_paket` tinyint(1) NOT NULL DEFAULT 0,
  `biaya_snapshot` int(10) UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `pendaftaran_mapel`
--

INSERT INTO `pendaftaran_mapel` (`id`, `pendaftaran_id`, `mata_pelajaran_id`, `is_paket`, `biaya_snapshot`) VALUES
(1, 1, 4, 1, 0),
(2, 1, 5, 1, 0),
(3, 1, 6, 0, 400000),
(6, 4, 3, 0, 300000),
(7, 5, 1, 0, 200000),
(8, 6, 4, 1, 0),
(9, 6, 5, 1, 0),
(10, 7, 4, 1, 0),
(11, 7, 5, 1, 0),
(12, 8, 4, 1, 0),
(13, 8, 5, 1, 0),
(14, 9, 3, 0, 300000),
(15, 10, 3, 0, 300000),
(16, 11, 4, 1, 0),
(17, 11, 5, 1, 0),
(18, 12, 3, 0, 300000),
(19, 13, 3, 0, 300000),
(20, 14, 4, 1, 0),
(21, 14, 5, 1, 0);

-- --------------------------------------------------------

--
-- Struktur dari tabel `pengajuan_izin`
--

CREATE TABLE `pengajuan_izin` (
  `id` int(10) UNSIGNED NOT NULL,
  `pelanggan_id` int(10) UNSIGNED NOT NULL,
  `tanggal` date NOT NULL,
  `alasan` enum('sakit','izin','keluarga','lainnya') NOT NULL DEFAULT 'izin',
  `keterangan` text NOT NULL,
  `status` enum('menunggu','disetujui','ditolak') NOT NULL DEFAULT 'menunggu',
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp(),
  `catatan_admin` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `pengaturan`
--

CREATE TABLE `pengaturan` (
  `kunci` varchar(50) NOT NULL,
  `nilai` varchar(255) NOT NULL,
  `keterangan` varchar(255) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `pengaturan`
--

INSERT INTO `pengaturan` (`kunci`, `nilai`, `keterangan`, `updated_at`) VALUES
('nama_usaha', 'Nalar Cendekia', 'Nama usaha pada kartu dan laporan', '2026-11-14 06:32:56'),
('poin_bayar_tepat_waktu', '5', 'Poin per pembayaran tepat waktu', '2026-11-14 06:32:56'),
('poin_bonus_daftar', '10', 'Bonus poin saat pertama kali mendaftar membership', '2026-11-14 06:32:56'),
('poin_hadir', '1', 'Poin per presensi hadir', '2026-11-14 06:32:56'),
('poin_referral', '10', 'Poin per referral terverifikasi', '2026-11-14 06:32:56'),
('risiko_hari_tanpa_hadir', '14', 'Siswa aktif dianggap berisiko jika tidak hadir selama sekian hari', '2026-11-14 06:32:56'),
('risiko_periode_bulan', '3', 'Jumlah bulan terakhir yang diperiksa untuk keterlambatan bayar', '2026-11-14 06:32:56'),
('risiko_telat_bayar', '2', 'Siswa dianggap berisiko jika telat atau belum bayar sekian kali dalam periode di bawah', '2026-11-14 06:32:56'),
('tanggal_jatuh_tempo', '10', 'Tanggal jatuh tempo pembayaran tiap bulan', '2026-11-14 06:32:56');

-- --------------------------------------------------------

--
-- Struktur dari tabel `penukaran_poin`
--

CREATE TABLE `penukaran_poin` (
  `id` int(10) UNSIGNED NOT NULL,
  `membership_id` int(10) UNSIGNED NOT NULL,
  `pelanggan_id` int(10) UNSIGNED NOT NULL,
  `nama_hadiah` varchar(100) NOT NULL,
  `poin_dipakai` int(10) UNSIGNED NOT NULL,
  `status` enum('menunggu','disetujui','selesai','dibatalkan') NOT NULL DEFAULT 'menunggu',
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `poin`
--

CREATE TABLE `poin` (
  `id` int(10) UNSIGNED NOT NULL,
  `membership_id` int(10) UNSIGNED NOT NULL,
  `jenis` enum('bonus_daftar','hadir','bayar','referral','tukar','penyesuaian') NOT NULL,
  `jumlah` int(11) NOT NULL,
  `presensi_id` int(10) UNSIGNED DEFAULT NULL,
  `pembayaran_id` int(10) UNSIGNED DEFAULT NULL,
  `referral_id` int(10) UNSIGNED DEFAULT NULL,
  `kunci_unik` varchar(30) DEFAULT NULL COMMENT 'BONUS_DAFTAR agar bonus hanya sekali',
  `keterangan` varchar(255) DEFAULT NULL,
  `dicatat_oleh` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `poin`
--

INSERT INTO `poin` (`id`, `membership_id`, `jenis`, `jumlah`, `presensi_id`, `pembayaran_id`, `referral_id`, `kunci_unik`, `keterangan`, `dicatat_oleh`, `created_at`) VALUES
(1, 1, 'bonus_daftar', 10, NULL, NULL, NULL, 'BONUS_DAFTAR', 'Bonus pendaftaran membership', 1, '2026-11-14 06:32:56'),
(2, 2, 'bonus_daftar', 10, NULL, NULL, NULL, 'BONUS_DAFTAR', 'Bonus pendaftaran membership', 1, '2026-11-14 06:32:56'),
(3, 3, 'bonus_daftar', 10, NULL, NULL, NULL, 'BONUS_DAFTAR', 'Bonus pendaftaran membership', 1, '2026-11-14 06:32:56'),
(4, 4, 'bonus_daftar', 10, NULL, NULL, NULL, 'BONUS_DAFTAR', 'Bonus pendaftaran membership', 1, '2026-11-14 06:32:56'),
(8, 1, 'hadir', 1, 1, NULL, NULL, NULL, 'Hadir 2026-09-21', 1, '2026-11-14 06:32:56'),
(9, 1, 'hadir', 1, 2, NULL, NULL, NULL, 'Hadir 2026-09-24', 1, '2026-11-14 06:32:56'),
(10, 1, 'hadir', 1, 3, NULL, NULL, NULL, 'Hadir 2026-09-28', 1, '2026-11-14 06:32:56'),
(11, 1, 'hadir', 1, 4, NULL, NULL, NULL, 'Hadir 2026-10-01', 1, '2026-11-14 06:32:56'),
(12, 1, 'hadir', 1, 5, NULL, NULL, NULL, 'Hadir 2026-10-05', 1, '2026-11-14 06:32:56'),
(13, 1, 'hadir', 1, 6, NULL, NULL, NULL, 'Hadir 2026-10-08', 1, '2026-11-14 06:32:56'),
(14, 1, 'hadir', 1, 7, NULL, NULL, NULL, 'Hadir 2026-10-12', 1, '2026-11-14 06:32:56'),
(15, 1, 'hadir', 1, 8, NULL, NULL, NULL, 'Hadir 2026-10-15', 1, '2026-11-14 06:32:56'),
(16, 1, 'hadir', 1, 9, NULL, NULL, NULL, 'Hadir 2026-10-19', 1, '2026-11-14 06:32:56'),
(17, 1, 'hadir', 1, 10, NULL, NULL, NULL, 'Hadir 2026-10-22', 1, '2026-11-14 06:32:56'),
(18, 1, 'hadir', 1, 11, NULL, NULL, NULL, 'Hadir 2026-10-26', 1, '2026-11-14 06:32:56'),
(19, 1, 'hadir', 1, 12, NULL, NULL, NULL, 'Hadir 2026-10-29', 1, '2026-11-14 06:32:56'),
(20, 1, 'hadir', 1, 13, NULL, NULL, NULL, 'Hadir 2026-11-02', 1, '2026-11-14 06:32:56'),
(21, 1, 'hadir', 1, 14, NULL, NULL, NULL, 'Hadir 2026-11-05', 1, '2026-11-14 06:32:56'),
(22, 1, 'hadir', 1, 15, NULL, NULL, NULL, 'Hadir 2026-11-09', 1, '2026-11-14 06:32:56'),
(23, 1, 'hadir', 1, 16, NULL, NULL, NULL, 'Hadir 2026-11-12', 1, '2026-11-14 06:32:56'),
(24, 2, 'hadir', 1, 17, NULL, NULL, NULL, 'Hadir 2026-10-06', 1, '2026-11-14 06:32:56'),
(25, 2, 'hadir', 1, 18, NULL, NULL, NULL, 'Hadir 2026-10-09', 1, '2026-11-14 06:32:56'),
(26, 2, 'hadir', 1, 19, NULL, NULL, NULL, 'Hadir 2026-10-13', 1, '2026-11-14 06:32:56'),
(27, 2, 'hadir', 1, 20, NULL, NULL, NULL, 'Hadir 2026-10-16', 1, '2026-11-14 06:32:56'),
(28, 2, 'hadir', 1, 21, NULL, NULL, NULL, 'Hadir 2026-10-20', 1, '2026-11-14 06:32:56'),
(29, 2, 'hadir', 1, 22, NULL, NULL, NULL, 'Hadir 2026-10-23', 1, '2026-11-14 06:32:56'),
(30, 2, 'hadir', 1, 23, NULL, NULL, NULL, 'Hadir 2026-11-03', 1, '2026-11-14 06:32:56'),
(31, 2, 'hadir', 1, 24, NULL, NULL, NULL, 'Hadir 2026-11-10', 1, '2026-11-14 06:32:56'),
(32, 3, 'hadir', 1, 25, NULL, NULL, NULL, 'Hadir 2026-10-07', 1, '2026-11-14 06:32:56'),
(33, 3, 'hadir', 1, 26, NULL, NULL, NULL, 'Hadir 2026-10-14', 1, '2026-11-14 06:32:56'),
(34, 3, 'hadir', 1, 27, NULL, NULL, NULL, 'Hadir 2026-10-21', 1, '2026-11-14 06:32:56'),
(35, 3, 'hadir', 1, 28, NULL, NULL, NULL, 'Hadir 2026-11-04', 1, '2026-11-14 06:32:56'),
(36, 3, 'hadir', 1, 29, NULL, NULL, NULL, 'Hadir 2026-11-11', 1, '2026-11-14 06:32:56'),
(37, 4, 'hadir', 1, 36, NULL, NULL, NULL, 'Hadir 2026-09-22', 1, '2026-11-14 06:32:56'),
(38, 4, 'hadir', 1, 37, NULL, NULL, NULL, 'Hadir 2026-09-29', 1, '2026-11-14 06:32:56'),
(39, 1, 'bayar', 5, NULL, 1, NULL, NULL, 'Bayar tepat waktu 2026-09', 1, '2026-11-14 06:32:56'),
(40, 1, 'bayar', 5, NULL, 2, NULL, NULL, 'Bayar tepat waktu 2026-10', 1, '2026-11-14 06:32:56'),
(41, 1, 'bayar', 5, NULL, 3, NULL, NULL, 'Bayar tepat waktu 2026-11', 1, '2026-11-14 06:32:56'),
(42, 2, 'bayar', 5, NULL, 4, NULL, NULL, 'Bayar tepat waktu 2026-10', 1, '2026-11-14 06:32:56'),
(43, 3, 'bayar', 5, NULL, 6, NULL, NULL, 'Bayar tepat waktu 2026-10', 1, '2026-11-14 06:32:56'),
(46, 1, 'referral', 10, NULL, NULL, 1, NULL, 'Referral terverifikasi', 1, '2026-11-14 06:32:56'),
(47, 2, 'referral', 10, NULL, NULL, 2, NULL, 'Referral terverifikasi: Tiara Lestari', 1, '2026-11-17 14:37:24'),
(48, 1, 'hadir', 1, 41, NULL, NULL, NULL, 'Hadir 2026-11-21', 1, '2026-11-21 06:11:33'),
(49, 5, 'bonus_daftar', 10, NULL, NULL, NULL, 'BONUS_DAFTAR', 'Bonus pendaftaran membership', 1, '2026-11-21 13:10:45'),
(50, 5, 'penyesuaian', -10, NULL, NULL, NULL, NULL, 'tukar diskon', 1, '2026-11-21 13:21:53'),
(51, 6, 'bonus_daftar', 10, NULL, NULL, NULL, 'BONUS_DAFTAR', 'Bonus pendaftaran membership', 1, '2026-11-21 13:59:44'),
(52, 7, 'bonus_daftar', 10, NULL, NULL, NULL, 'BONUS_DAFTAR', 'Bonus pendaftaran membership', 1, '2026-11-21 14:01:04'),
(53, 8, 'bonus_daftar', 10, NULL, NULL, NULL, 'BONUS_DAFTAR', 'Bonus pendaftaran membership', 1, '2026-11-22 07:16:00'),
(54, 9, 'bonus_daftar', 10, NULL, NULL, NULL, 'BONUS_DAFTAR', 'Bonus pendaftaran membership', 1, '2026-11-22 14:46:34'),
(55, 10, 'bonus_daftar', 10, NULL, NULL, NULL, 'BONUS_DAFTAR', 'Bonus pendaftaran membership', 1, '2026-11-22 14:49:08'),
(56, 11, 'bonus_daftar', 10, NULL, NULL, NULL, 'BONUS_DAFTAR', 'Bonus pendaftaran membership', 1, '2026-11-22 14:52:51'),
(57, 1, 'hadir', 1, 44, NULL, NULL, 'hadir:1:2026-11-23', 'Kehadiran sesi 2026-11-23', NULL, '2026-11-22 17:05:59'),
(58, 9, 'hadir', 1, 45, NULL, NULL, 'hadir:9:2026-11-23', 'Kehadiran sesi 2026-11-23', NULL, '2026-11-22 17:05:59');

-- --------------------------------------------------------

--
-- Struktur dari tabel `presensi`
--

CREATE TABLE `presensi` (
  `id` int(10) UNSIGNED NOT NULL,
  `pelanggan_id` int(10) UNSIGNED NOT NULL,
  `jadwal_id` int(10) UNSIGNED DEFAULT NULL,
  `tanggal` date NOT NULL,
  `status` enum('hadir','izin','sakit','alpa') NOT NULL DEFAULT 'hadir',
  `metode` enum('scan','manual') NOT NULL DEFAULT 'manual',
  `catatan` varchar(255) DEFAULT NULL,
  `dicatat_oleh` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `presensi`
--

INSERT INTO `presensi` (`id`, `pelanggan_id`, `jadwal_id`, `tanggal`, `status`, `metode`, `catatan`, `dicatat_oleh`, `created_at`) VALUES
(1, 1, NULL, '2026-09-21', 'hadir', 'scan', NULL, 1, '2026-11-14 06:32:56'),
(2, 1, NULL, '2026-09-24', 'hadir', 'scan', NULL, 1, '2026-11-14 06:32:56'),
(3, 1, NULL, '2026-09-28', 'hadir', 'scan', NULL, 1, '2026-11-14 06:32:56'),
(4, 1, NULL, '2026-10-01', 'hadir', 'scan', NULL, 1, '2026-11-14 06:32:56'),
(5, 1, NULL, '2026-10-05', 'hadir', 'scan', NULL, 1, '2026-11-14 06:32:56'),
(6, 1, NULL, '2026-10-08', 'hadir', 'scan', NULL, 1, '2026-11-14 06:32:56'),
(7, 1, NULL, '2026-10-12', 'hadir', 'scan', NULL, 1, '2026-11-14 06:32:56'),
(8, 1, NULL, '2026-10-15', 'hadir', 'scan', NULL, 1, '2026-11-14 06:32:56'),
(9, 1, NULL, '2026-10-19', 'hadir', 'scan', NULL, 1, '2026-11-14 06:32:56'),
(10, 1, NULL, '2026-10-22', 'hadir', 'scan', NULL, 1, '2026-11-14 06:32:56'),
(11, 1, NULL, '2026-10-26', 'hadir', 'scan', NULL, 1, '2026-11-14 06:32:56'),
(12, 1, NULL, '2026-10-29', 'hadir', 'scan', NULL, 1, '2026-11-14 06:32:56'),
(13, 1, NULL, '2026-11-02', 'hadir', 'scan', NULL, 1, '2026-11-14 06:32:56'),
(14, 1, NULL, '2026-11-05', 'hadir', 'scan', NULL, 1, '2026-11-14 06:32:56'),
(15, 1, NULL, '2026-11-09', 'hadir', 'scan', NULL, 1, '2026-11-14 06:32:56'),
(16, 1, NULL, '2026-11-12', 'hadir', 'scan', NULL, 1, '2026-11-14 06:32:56'),
(17, 2, NULL, '2026-10-06', 'hadir', 'manual', NULL, 1, '2026-11-14 06:32:56'),
(18, 2, NULL, '2026-10-09', 'hadir', 'manual', NULL, 1, '2026-11-14 06:32:56'),
(19, 2, NULL, '2026-10-13', 'hadir', 'manual', NULL, 1, '2026-11-14 06:32:56'),
(20, 2, NULL, '2026-10-16', 'hadir', 'manual', NULL, 1, '2026-11-14 06:32:56'),
(21, 2, NULL, '2026-10-20', 'hadir', 'manual', NULL, 1, '2026-11-14 06:32:56'),
(22, 2, NULL, '2026-10-23', 'hadir', 'manual', NULL, 1, '2026-11-14 06:32:56'),
(23, 2, NULL, '2026-11-03', 'hadir', 'manual', NULL, 1, '2026-11-14 06:32:56'),
(24, 2, NULL, '2026-11-10', 'hadir', 'manual', NULL, 1, '2026-11-14 06:32:56'),
(25, 3, NULL, '2026-10-07', 'hadir', 'scan', NULL, 1, '2026-11-14 06:32:56'),
(26, 3, NULL, '2026-10-14', 'hadir', 'scan', NULL, 1, '2026-11-14 06:32:56'),
(27, 3, NULL, '2026-10-21', 'hadir', 'scan', NULL, 1, '2026-11-14 06:32:56'),
(28, 3, NULL, '2026-11-04', 'hadir', 'scan', NULL, 1, '2026-11-14 06:32:56'),
(29, 3, NULL, '2026-11-11', 'hadir', 'scan', NULL, 1, '2026-11-14 06:32:56'),
(30, 4, NULL, '2026-10-06', 'hadir', 'manual', NULL, 1, '2026-11-14 06:32:56'),
(31, 4, NULL, '2026-10-13', 'hadir', 'manual', NULL, 1, '2026-11-14 06:32:56'),
(32, 4, NULL, '2026-10-20', 'hadir', 'manual', NULL, 1, '2026-11-14 06:32:56'),
(33, 4, NULL, '2026-10-27', 'hadir', 'manual', NULL, 1, '2026-11-14 06:32:56'),
(34, 4, NULL, '2026-11-03', 'hadir', 'manual', NULL, 1, '2026-11-14 06:32:56'),
(35, 4, NULL, '2026-11-10', 'hadir', 'manual', NULL, 1, '2026-11-14 06:32:56'),
(36, 5, NULL, '2026-09-22', 'hadir', 'manual', NULL, 1, '2026-11-14 06:32:56'),
(37, 5, NULL, '2026-09-29', 'hadir', 'manual', NULL, 1, '2026-11-14 06:32:56'),
(38, 5, NULL, '2026-10-06', 'alpa', 'manual', NULL, 1, '2026-11-14 06:32:56'),
(39, 5, NULL, '2026-10-13', 'alpa', 'manual', NULL, 1, '2026-11-14 06:32:56'),
(40, 5, NULL, '2026-10-20', 'alpa', 'manual', NULL, 1, '2026-11-14 06:32:56'),
(41, 1, NULL, '2026-11-21', 'hadir', 'manual', NULL, 1, '2026-11-21 06:11:33'),
(42, 7, NULL, '2026-11-21', 'sakit', 'manual', NULL, 1, '2026-11-21 06:11:38'),
(43, 9, NULL, '2026-11-21', 'alpa', 'manual', NULL, 1, '2026-11-21 06:11:41'),
(44, 1, NULL, '2026-11-23', 'hadir', 'manual', 'Sesi: BAB 5 (Rombel ID #2)', NULL, '2026-11-22 17:05:59'),
(45, 9, NULL, '2026-11-23', 'hadir', 'manual', 'Sesi: BAB 5 (Rombel ID #2)', NULL, '2026-11-22 17:05:59'),
(46, 2, NULL, '2026-11-23', 'izin', 'manual', 'Sesi: BAB 5 (Rombel ID #2)', NULL, '2026-11-22 17:05:59'),
(47, 12, NULL, '2026-11-23', 'alpa', 'manual', 'Sesi: BAB 5 (Rombel ID #2)', NULL, '2026-11-22 17:05:59');

-- --------------------------------------------------------

--
-- Struktur dari tabel `program_bimbel`
--

CREATE TABLE `program_bimbel` (
  `id` int(10) UNSIGNED NOT NULL,
  `nama_program` varchar(100) NOT NULL,
  `jenjang` enum('SD','SMP','SMA') NOT NULL,
  `biaya_bulanan` decimal(12,2) NOT NULL DEFAULT 0.00,
  `deskripsi` varchar(255) DEFAULT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `program_bimbel`
--

INSERT INTO `program_bimbel` (`id`, `nama_program`, `jenjang`, `biaya_bulanan`, `deskripsi`, `aktif`, `created_at`) VALUES
(1, 'Reguler SD', 'SD', 350000.00, 'Pendampingan dasar dan kebiasaan belajar', 1, '2026-11-14 06:32:56'),
(2, 'Reguler SMP', 'SMP', 400000.00, 'Penguatan mata pelajaran inti dan ujian sekolah', 1, '2026-11-14 06:32:56'),
(3, 'Reguler SMA', 'SMA', 450000.00, 'Pembahasan soal dan pendampingan materi SMA', 1, '2026-11-14 06:32:56'),
(4, 'Intensif Persiapan Kuliah', 'SMA', 600000.00, 'Tryout dan latihan soal masuk perguruan tinggi', 1, '2026-11-14 06:32:56');

-- --------------------------------------------------------

--
-- Struktur dari tabel `referral`
--

CREATE TABLE `referral` (
  `id` int(10) UNSIGNED NOT NULL,
  `pemberi_id` int(10) UNSIGNED NOT NULL COMMENT 'siswa yang merekomendasikan',
  `calon_id` int(10) UNSIGNED DEFAULT NULL,
  `pelanggan_baru_id` int(10) UNSIGNED DEFAULT NULL,
  `status` enum('menunggu','terverifikasi','ditolak') NOT NULL DEFAULT 'menunggu',
  `diverifikasi_oleh` int(10) UNSIGNED DEFAULT NULL,
  `tanggal_verifikasi` datetime DEFAULT NULL,
  `catatan` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `referral`
--

INSERT INTO `referral` (`id`, `pemberi_id`, `calon_id`, `pelanggan_baru_id`, `status`, `diverifikasi_oleh`, `tanggal_verifikasi`, `catatan`, `created_at`) VALUES
(1, 1, 4, 2, 'terverifikasi', 1, '2026-09-21 10:00:00', 'Siswa baru sudah membayar bulan pertama', '2026-11-14 06:32:56'),
(2, 2, 8, 3, 'terverifikasi', 1, '2026-11-17 21:37:24', 'Menunggu verifikasi admin', '2026-11-14 06:32:56');

-- --------------------------------------------------------

--
-- Struktur dari tabel `riwayat_akademik`
--

CREATE TABLE `riwayat_akademik` (
  `id` int(10) UNSIGNED NOT NULL,
  `pelanggan_id` int(10) UNSIGNED NOT NULL,
  `pendaftaran_id` int(10) UNSIGNED NOT NULL,
  `mata_pelajaran_id` smallint(5) UNSIGNED NOT NULL,
  `periode` date NOT NULL,
  `nilai` decimal(5,2) DEFAULT NULL,
  `catatan` text DEFAULT NULL,
  `dicatat_oleh` int(10) UNSIGNED DEFAULT NULL,
  `dicatat_pada` timestamp NOT NULL DEFAULT current_timestamp(),
  `diubah_pada` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `riwayat_akademik`
--

INSERT INTO `riwayat_akademik` (`id`, `pelanggan_id`, `pendaftaran_id`, `mata_pelajaran_id`, `periode`, `nilai`, `catatan`, `dicatat_oleh`, `dicatat_pada`, `diubah_pada`) VALUES
(1, 12, 1, 5, '2026-11-01', 100.00, NULL, 1, '2026-11-21 13:13:33', '2026-11-21 13:13:33');

-- --------------------------------------------------------

--
-- Struktur dari tabel `sertifikat`
--

CREATE TABLE `sertifikat` (
  `id` int(10) UNSIGNED NOT NULL,
  `kode_sertifikat` varchar(40) NOT NULL,
  `pelanggan_id` int(10) UNSIGNED NOT NULL,
  `kuis_id` int(10) UNSIGNED NOT NULL,
  `kuis_hasil_id` int(10) UNSIGNED NOT NULL,
  `judul_kompetensi` varchar(150) NOT NULL,
  `nama_mapel` varchar(100) NOT NULL,
  `nilai` decimal(5,2) NOT NULL,
  `diterbitkan_pada` date NOT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `tentor`
--

CREATE TABLE `tentor` (
  `id` int(10) UNSIGNED NOT NULL,
  `kode_tentor` varchar(20) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `gelar` varchar(50) DEFAULT NULL,
  `no_telepon` varchar(25) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `spesialisasi` varchar(150) DEFAULT NULL,
  `tarif_per_sesi` int(10) UNSIGNED NOT NULL DEFAULT 60000,
  `status` enum('aktif','cuti','nonaktif') NOT NULL DEFAULT 'aktif',
  `catatan` text DEFAULT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `tentor`
--

INSERT INTO `tentor` (`id`, `kode_tentor`, `nama`, `gelar`, `no_telepon`, `email`, `spesialisasi`, `tarif_per_sesi`, `status`, `catatan`, `dibuat_pada`) VALUES
(1, 'TTR-001', 'Kak Budi Santoso', 'S.Si', '081234567801', 'budi.santoso@nalarcendekia.id', 'Matematika Peminatan & Fisika SMA', 75000, 'aktif', 'Spesialis UTBK Saintek & Olimpiade Sains', '2026-11-17 15:12:14'),
(2, 'TTR-002', 'Kak Sarah Maulida', 'M.Pd', '081234567802', 'sarah.maulida@nalarcendekia.id', 'TPS UTBK SNBT & Penalaran Kritis', 75000, 'aktif', 'Berpengalaman 6 tahun mengajar penalaran umum dan skolastik', '2026-11-17 15:12:14'),
(3, 'TTR-003', 'Kak Dimas Pratama', 'S.Pd', '081234567803', 'dimas.pratama@nalarcendekia.id', 'IPA Terpadu & Matematika SMP', 60000, 'aktif', 'Fokus persiapan ASPD & Ujian Sekolah SMP', '2026-11-17 15:12:14'),
(4, 'TTR-004', 'Kak Dewi Lestari', 'S.Pd', '081234567804', 'dewi.lestari@nalarcendekia.id', 'Matematika Dasar & Calistung Prestasi SD', 50000, 'aktif', 'Pendekatan ramah anak, interaktif, dan gamifikasi belajar', '2026-11-17 15:12:14');

-- --------------------------------------------------------

--
-- Struktur dari tabel `tentor_mapel`
--

CREATE TABLE `tentor_mapel` (
  `id` int(10) UNSIGNED NOT NULL,
  `tentor_id` int(10) UNSIGNED NOT NULL,
  `mata_pelajaran_id` smallint(5) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `tentor_mapel`
--

INSERT INTO `tentor_mapel` (`id`, `tentor_id`, `mata_pelajaran_id`) VALUES
(1, 1, 4),
(2, 1, 5),
(4, 2, 3),
(3, 2, 6),
(6, 3, 1),
(5, 3, 2),
(7, 4, 1),
(8, 4, 2);

-- --------------------------------------------------------

--
-- Struktur dari tabel `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `nama` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','staf') NOT NULL DEFAULT 'staf',
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `users`
--

INSERT INTO `users` (`id`, `nama`, `username`, `password`, `role`, `aktif`, `created_at`, `updated_at`) VALUES
(1, 'Administrator', 'admin', '$2y$10$YkxaMUZ0JYpxmiDtrPgYHupk1xIJ8Usuba8mEb.AiPVqwytSZgqSW', 'admin', 1, '2026-11-14 06:32:56', '2026-11-14 06:32:56');

-- --------------------------------------------------------

--
-- Stand-in struktur untuk tampilan `v_tagihan_pendaftaran`
-- (Lihat di bawah untuk tampilan aktual)
--
CREATE TABLE `v_tagihan_pendaftaran` (
`pendaftaran_id` int(10) unsigned
,`pelanggan_id` int(10) unsigned
,`paket_id` smallint(5) unsigned
,`harga_paket_snapshot` int(10) unsigned
,`total_mapel_tambahan` int(10) unsigned
,`total_sebelum_diskon` bigint(11) unsigned
,`diskon_persen` decimal(5,2)
,`total_setelah_diskon` decimal(16,0)
);

-- --------------------------------------------------------

--
-- Struktur dari tabel `winback`
--

CREATE TABLE `winback` (
  `id` int(10) UNSIGNED NOT NULL,
  `pelanggan_id` int(10) UNSIGNED NOT NULL,
  `tanggal_berhenti` date NOT NULL,
  `alasan_berhenti` enum('Lulus atau naik jenjang','Jadwal sekolah bentrok','Biaya','Kurang cocok dengan program','Pindah tempat tinggal','Lainnya','Belum diketahui') NOT NULL DEFAULT 'Belum diketahui',
  `status_tindak_lanjut` enum('Belum Dihubungi','Sudah Dihubungi','Kembali Aktif','Tidak Berminat') NOT NULL DEFAULT 'Belum Dihubungi',
  `catatan` text DEFAULT NULL,
  `ditangani_oleh` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `winback`
--

INSERT INTO `winback` (`id`, `pelanggan_id`, `tanggal_berhenti`, `alasan_berhenti`, `status_tindak_lanjut`, `catatan`, `ditangani_oleh`, `created_at`, `updated_at`) VALUES
(1, 6, '2026-07-31', 'Lulus atau naik jenjang', 'Belum Dihubungi', 'Sudah lulus SMA, tawarkan program persiapan kuliah', NULL, '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(2, 7, '2026-08-31', 'Jadwal sekolah bentrok', 'Kembali Aktif', 'Orang tua minta jadwal sore', 1, '2026-11-14 06:32:56', '2026-11-17 14:33:29'),
(3, 8, '2026-09-30', 'Biaya', 'Sudah Dihubungi', 'Tertarik kembali jika ada diskon member', 1, '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(4, 9, '2026-05-31', 'Kurang cocok dengan program', 'Kembali Aktif', 'Kembali setelah pindah ke program Reguler SMA', 1, '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(5, 10, '2026-08-15', 'Pindah tempat tinggal', 'Tidak Berminat', 'Pindah ke luar kota', 1, '2026-11-14 06:32:56', '2026-11-14 06:32:56'),
(6, 11, '2026-10-15', 'Jadwal sekolah bentrok', 'Belum Dihubungi', NULL, NULL, '2026-11-14 06:32:56', '2026-11-14 06:32:56');

-- --------------------------------------------------------

--
-- Struktur untuk view `v_tagihan_pendaftaran`
--
DROP TABLE IF EXISTS `v_tagihan_pendaftaran`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_tagihan_pendaftaran`  AS SELECT `d`.`id` AS `pendaftaran_id`, `d`.`pelanggan_id` AS `pelanggan_id`, `d`.`paket_id` AS `paket_id`, `d`.`harga_paket_snapshot` AS `harga_paket_snapshot`, `d`.`total_mapel_tambahan` AS `total_mapel_tambahan`, `d`.`harga_paket_snapshot`+ `d`.`total_mapel_tambahan` AS `total_sebelum_diskon`, coalesce(`l`.`diskon_persen`,0) AS `diskon_persen`, round((`d`.`harga_paket_snapshot` + `d`.`total_mapel_tambahan`) * (1 - coalesce(`l`.`diskon_persen`,0) / 100),0) AS `total_setelah_diskon` FROM ((`pendaftaran` `d` left join `membership` `m` on(`m`.`pelanggan_id` = `d`.`pelanggan_id` and `m`.`status` = 'aktif')) left join `level_member` `l` on(`l`.`id` = `m`.`level_id`)) WHERE `d`.`status` = 'aktif' ;

--
-- Indexes for dumped tables
--

--
-- Indeks untuk tabel `calon_pelanggan`
--
ALTER TABLE `calon_pelanggan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_calon_pelanggan` (`pelanggan_id`),
  ADD KEY `idx_calon_status` (`status`),
  ADD KEY `fk_calon_program` (`program_id`),
  ADD KEY `fk_calon_user` (`created_by`);

--
-- Indeks untuk tabel `honor_tentor`
--
ALTER TABLE `honor_tentor`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `kode_slip` (`kode_slip`),
  ADD KEY `idx_honor_tentor` (`tentor_id`),
  ADD KEY `idx_honor_periode` (`periode_bulan`);

--
-- Indeks untuk tabel `interaksi`
--
ALTER TABLE `interaksi`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_interaksi_pelanggan` (`pelanggan_id`,`tanggal`),
  ADD KEY `idx_interaksi_calon` (`calon_id`),
  ADD KEY `fk_interaksi_user` (`dicatat_oleh`);

--
-- Indeks untuk tabel `jadwal`
--
ALTER TABLE `jadwal`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_jadwal_pendaftaran` (`pendaftaran_id`),
  ADD KEY `idx_jadwal_hari` (`hari`,`aktif`),
  ADD KEY `fk_jadwal_mapel` (`mata_pelajaran_id`),
  ADD KEY `fk_jadwal_kelas` (`kelas_id`),
  ADD KEY `fk_jadwal_tentor` (`tentor_id`);

--
-- Indeks untuk tabel `jenjang_pendidikan`
--
ALTER TABLE `jenjang_pendidikan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_jenjang_kode` (`kode`);

--
-- Indeks untuk tabel `jurnal_mengajar`
--
ALTER TABLE `jurnal_mengajar`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_jm_tentor` (`tentor_id`),
  ADD KEY `idx_jm_kelas` (`kelas_id`),
  ADD KEY `idx_jm_tanggal` (`tanggal`);

--
-- Indeks untuk tabel `kelas`
--
ALTER TABLE `kelas`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_kelas_jenjang` (`jenjang_id`),
  ADD KEY `fk_kelas_tentor` (`tentor_id`);

--
-- Indeks untuk tabel `kelas_siswa`
--
ALTER TABLE `kelas_siswa`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_kelas_siswa` (`kelas_id`,`pelanggan_id`),
  ADD KEY `idx_ks_pelanggan` (`pelanggan_id`);

--
-- Indeks untuk tabel `keluhan`
--
ALTER TABLE `keluhan`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_keluhan_status` (`status`),
  ADD KEY `fk_keluhan_pelanggan` (`pelanggan_id`),
  ADD KEY `fk_keluhan_user` (`ditangani_oleh`);

--
-- Indeks untuk tabel `konfirmasi_bayar`
--
ALTER TABLE `konfirmasi_bayar`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_konfirmasi_status` (`status`),
  ADD KEY `idx_konfirmasi_bayar` (`pembayaran_id`);

--
-- Indeks untuk tabel `kuis`
--
ALTER TABLE `kuis`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_kuis_jenjang` (`jenjang_id`),
  ADD KEY `idx_kuis_mapel` (`mata_pelajaran_id`);

--
-- Indeks untuk tabel `kuis_hasil`
--
ALTER TABLE `kuis_hasil`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_kh_kuis` (`kuis_id`),
  ADD KEY `idx_kh_pelanggan` (`pelanggan_id`);

--
-- Indeks untuk tabel `kuis_soal`
--
ALTER TABLE `kuis_soal`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ks_kuis` (`kuis_id`);

--
-- Indeks untuk tabel `level_member`
--
ALTER TABLE `level_member`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_level_nama` (`nama_level`),
  ADD UNIQUE KEY `uq_level_min` (`min_poin`);

--
-- Indeks untuk tabel `mata_pelajaran`
--
ALTER TABLE `mata_pelajaran`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_mapel_jenjang` (`jenjang_id`);

--
-- Indeks untuk tabel `materi_belajar`
--
ALTER TABLE `materi_belajar`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_materi_mapel` (`mata_pelajaran_id`),
  ADD KEY `idx_materi_jenjang` (`jenjang_id`);

--
-- Indeks untuk tabel `membership`
--
ALTER TABLE `membership`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_member_pelanggan` (`pelanggan_id`),
  ADD UNIQUE KEY `uq_member_nomor` (`nomor_member`),
  ADD KEY `fk_member_level` (`level_id`);

--
-- Indeks untuk tabel `notifikasi_dibaca`
--
ALTER TABLE `notifikasi_dibaca`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_user_notif` (`user_id`,`notif_key`);

--
-- Indeks untuk tabel `paket_bimbel`
--
ALTER TABLE `paket_bimbel`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_paket_jenjang` (`jenjang_id`),
  ADD KEY `idx_paket_aktif` (`aktif`);

--
-- Indeks untuk tabel `paket_mapel`
--
ALTER TABLE `paket_mapel`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_paket_mapel` (`paket_id`,`mata_pelajaran_id`),
  ADD KEY `fk_pm_mapel` (`mata_pelajaran_id`);

--
-- Indeks untuk tabel `pelanggan`
--
ALTER TABLE `pelanggan`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_pelanggan_status` (`status`),
  ADD KEY `idx_pelanggan_jenjang` (`jenjang`),
  ADD KEY `fk_pelanggan_program` (`program_id`),
  ADD KEY `fk_pel_jenjang` (`jenjang_id`),
  ADD KEY `fk_pel_pendaftaran` (`pendaftaran_aktif_id`);

--
-- Indeks untuk tabel `pembayaran`
--
ALTER TABLE `pembayaran`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_pembayaran_periode` (`pelanggan_id`,`periode`),
  ADD KEY `idx_pembayaran_status` (`status`),
  ADD KEY `fk_bayar_user` (`dicatat_oleh`),
  ADD KEY `fk_bayar_pendaftaran` (`pendaftaran_id`);

--
-- Indeks untuk tabel `pendaftaran`
--
ALTER TABLE `pendaftaran`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_daftar_pelanggan` (`pelanggan_id`),
  ADD KEY `idx_daftar_status` (`status`),
  ADD KEY `idx_daftar_paket` (`paket_id`),
  ADD KEY `fk_daftar_jenjang` (`jenjang_id`);

--
-- Indeks untuk tabel `pendaftaran_mapel`
--
ALTER TABLE `pendaftaran_mapel`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_pdaftar_mapel` (`pendaftaran_id`,`mata_pelajaran_id`),
  ADD KEY `fk_pdm_mapel` (`mata_pelajaran_id`);

--
-- Indeks untuk tabel `pengajuan_izin`
--
ALTER TABLE `pengajuan_izin`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_izin_pelanggan` (`pelanggan_id`),
  ADD KEY `idx_izin_status` (`status`);

--
-- Indeks untuk tabel `pengaturan`
--
ALTER TABLE `pengaturan`
  ADD PRIMARY KEY (`kunci`);

--
-- Indeks untuk tabel `penukaran_poin`
--
ALTER TABLE `penukaran_poin`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_tukar_status` (`status`);

--
-- Indeks untuk tabel `poin`
--
ALTER TABLE `poin`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_poin_presensi` (`presensi_id`),
  ADD UNIQUE KEY `uq_poin_pembayaran` (`pembayaran_id`),
  ADD UNIQUE KEY `uq_poin_referral` (`referral_id`),
  ADD UNIQUE KEY `uq_poin_kunci` (`membership_id`,`kunci_unik`),
  ADD KEY `idx_poin_member` (`membership_id`,`created_at`),
  ADD KEY `fk_poin_user` (`dicatat_oleh`);

--
-- Indeks untuk tabel `presensi`
--
ALTER TABLE `presensi`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_presensi_harian` (`pelanggan_id`,`tanggal`),
  ADD KEY `idx_presensi_tanggal` (`tanggal`),
  ADD KEY `fk_presensi_user` (`dicatat_oleh`),
  ADD KEY `fk_presensi_jadwal` (`jadwal_id`);

--
-- Indeks untuk tabel `program_bimbel`
--
ALTER TABLE `program_bimbel`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_program_nama` (`nama_program`);

--
-- Indeks untuk tabel `referral`
--
ALTER TABLE `referral`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_referral_baru` (`pelanggan_baru_id`),
  ADD KEY `idx_referral_status` (`status`),
  ADD KEY `fk_ref_pemberi` (`pemberi_id`),
  ADD KEY `fk_ref_calon` (`calon_id`),
  ADD KEY `fk_ref_user` (`diverifikasi_oleh`);

--
-- Indeks untuk tabel `riwayat_akademik`
--
ALTER TABLE `riwayat_akademik`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_akademik` (`pendaftaran_id`,`mata_pelajaran_id`,`periode`),
  ADD KEY `idx_akademik_pelanggan` (`pelanggan_id`),
  ADD KEY `fk_akademik_mapel` (`mata_pelajaran_id`);

--
-- Indeks untuk tabel `sertifikat`
--
ALTER TABLE `sertifikat`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_kode_sertifikat` (`kode_sertifikat`),
  ADD UNIQUE KEY `uq_sertifikat_siswa_kuis` (`pelanggan_id`,`kuis_id`),
  ADD KEY `idx_cert_pelanggan` (`pelanggan_id`);

--
-- Indeks untuk tabel `tentor`
--
ALTER TABLE `tentor`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `kode_tentor` (`kode_tentor`),
  ADD KEY `idx_tentor_status` (`status`);

--
-- Indeks untuk tabel `tentor_mapel`
--
ALTER TABLE `tentor_mapel`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_tentor_mapel` (`tentor_id`,`mata_pelajaran_id`),
  ADD KEY `idx_tm_mapel` (`mata_pelajaran_id`);

--
-- Indeks untuk tabel `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_users_username` (`username`);

--
-- Indeks untuk tabel `winback`
--
ALTER TABLE `winback`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_winback_status` (`status_tindak_lanjut`),
  ADD KEY `fk_winback_pelanggan` (`pelanggan_id`),
  ADD KEY `fk_winback_user` (`ditangani_oleh`);

--
-- AUTO_INCREMENT untuk tabel yang dibuang
--

--
-- AUTO_INCREMENT untuk tabel `calon_pelanggan`
--
ALTER TABLE `calon_pelanggan`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT untuk tabel `honor_tentor`
--
ALTER TABLE `honor_tentor`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT untuk tabel `interaksi`
--
ALTER TABLE `interaksi`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT untuk tabel `jadwal`
--
ALTER TABLE `jadwal`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT untuk tabel `jenjang_pendidikan`
--
ALTER TABLE `jenjang_pendidikan`
  MODIFY `id` tinyint(3) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT untuk tabel `jurnal_mengajar`
--
ALTER TABLE `jurnal_mengajar`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT untuk tabel `kelas`
--
ALTER TABLE `kelas`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT untuk tabel `kelas_siswa`
--
ALTER TABLE `kelas_siswa`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT untuk tabel `keluhan`
--
ALTER TABLE `keluhan`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT untuk tabel `konfirmasi_bayar`
--
ALTER TABLE `konfirmasi_bayar`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT untuk tabel `kuis`
--
ALTER TABLE `kuis`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT untuk tabel `kuis_hasil`
--
ALTER TABLE `kuis_hasil`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `kuis_soal`
--
ALTER TABLE `kuis_soal`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT untuk tabel `level_member`
--
ALTER TABLE `level_member`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT untuk tabel `mata_pelajaran`
--
ALTER TABLE `mata_pelajaran`
  MODIFY `id` smallint(5) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT untuk tabel `materi_belajar`
--
ALTER TABLE `materi_belajar`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT untuk tabel `membership`
--
ALTER TABLE `membership`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT untuk tabel `notifikasi_dibaca`
--
ALTER TABLE `notifikasi_dibaca`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT untuk tabel `paket_bimbel`
--
ALTER TABLE `paket_bimbel`
  MODIFY `id` smallint(5) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT untuk tabel `paket_mapel`
--
ALTER TABLE `paket_mapel`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT untuk tabel `pelanggan`
--
ALTER TABLE `pelanggan`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT untuk tabel `pembayaran`
--
ALTER TABLE `pembayaran`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT untuk tabel `pendaftaran`
--
ALTER TABLE `pendaftaran`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT untuk tabel `pendaftaran_mapel`
--
ALTER TABLE `pendaftaran_mapel`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=22;

--
-- AUTO_INCREMENT untuk tabel `pengajuan_izin`
--
ALTER TABLE `pengajuan_izin`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `penukaran_poin`
--
ALTER TABLE `penukaran_poin`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `poin`
--
ALTER TABLE `poin`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=59;

--
-- AUTO_INCREMENT untuk tabel `presensi`
--
ALTER TABLE `presensi`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=48;

--
-- AUTO_INCREMENT untuk tabel `program_bimbel`
--
ALTER TABLE `program_bimbel`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT untuk tabel `referral`
--
ALTER TABLE `referral`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT untuk tabel `riwayat_akademik`
--
ALTER TABLE `riwayat_akademik`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT untuk tabel `sertifikat`
--
ALTER TABLE `sertifikat`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `tentor`
--
ALTER TABLE `tentor`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT untuk tabel `tentor_mapel`
--
ALTER TABLE `tentor_mapel`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT untuk tabel `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT untuk tabel `winback`
--
ALTER TABLE `winback`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- Ketidakleluasaan untuk tabel pelimpahan (Dumped Tables)
--

--
-- Ketidakleluasaan untuk tabel `calon_pelanggan`
--
ALTER TABLE `calon_pelanggan`
  ADD CONSTRAINT `fk_calon_pelanggan` FOREIGN KEY (`pelanggan_id`) REFERENCES `pelanggan` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_calon_program` FOREIGN KEY (`program_id`) REFERENCES `program_bimbel` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_calon_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `honor_tentor`
--
ALTER TABLE `honor_tentor`
  ADD CONSTRAINT `fk_honor_tentor` FOREIGN KEY (`tentor_id`) REFERENCES `tentor` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `interaksi`
--
ALTER TABLE `interaksi`
  ADD CONSTRAINT `fk_interaksi_calon` FOREIGN KEY (`calon_id`) REFERENCES `calon_pelanggan` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_interaksi_pelanggan` FOREIGN KEY (`pelanggan_id`) REFERENCES `pelanggan` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_interaksi_user` FOREIGN KEY (`dicatat_oleh`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `jadwal`
--
ALTER TABLE `jadwal`
  ADD CONSTRAINT `fk_jadwal_kelas` FOREIGN KEY (`kelas_id`) REFERENCES `kelas` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_jadwal_mapel` FOREIGN KEY (`mata_pelajaran_id`) REFERENCES `mata_pelajaran` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_jadwal_pendaftaran` FOREIGN KEY (`pendaftaran_id`) REFERENCES `pendaftaran` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_jadwal_tentor` FOREIGN KEY (`tentor_id`) REFERENCES `tentor` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `jurnal_mengajar`
--
ALTER TABLE `jurnal_mengajar`
  ADD CONSTRAINT `fk_jm_kelas` FOREIGN KEY (`kelas_id`) REFERENCES `kelas` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_jm_tentor` FOREIGN KEY (`tentor_id`) REFERENCES `tentor` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `kelas`
--
ALTER TABLE `kelas`
  ADD CONSTRAINT `fk_kelas_jenjang` FOREIGN KEY (`jenjang_id`) REFERENCES `jenjang_pendidikan` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_kelas_tentor` FOREIGN KEY (`tentor_id`) REFERENCES `tentor` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `kelas_siswa`
--
ALTER TABLE `kelas_siswa`
  ADD CONSTRAINT `fk_ks_kelas` FOREIGN KEY (`kelas_id`) REFERENCES `kelas` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_ks_pelanggan` FOREIGN KEY (`pelanggan_id`) REFERENCES `pelanggan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `keluhan`
--
ALTER TABLE `keluhan`
  ADD CONSTRAINT `fk_keluhan_pelanggan` FOREIGN KEY (`pelanggan_id`) REFERENCES `pelanggan` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_keluhan_user` FOREIGN KEY (`ditangani_oleh`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `kuis_hasil`
--
ALTER TABLE `kuis_hasil`
  ADD CONSTRAINT `fk_kh_kuis` FOREIGN KEY (`kuis_id`) REFERENCES `kuis` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `kuis_soal`
--
ALTER TABLE `kuis_soal`
  ADD CONSTRAINT `fk_ks_kuis` FOREIGN KEY (`kuis_id`) REFERENCES `kuis` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `mata_pelajaran`
--
ALTER TABLE `mata_pelajaran`
  ADD CONSTRAINT `fk_mapel_jenjang` FOREIGN KEY (`jenjang_id`) REFERENCES `jenjang_pendidikan` (`id`) ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `materi_belajar`
--
ALTER TABLE `materi_belajar`
  ADD CONSTRAINT `fk_materi_jenjang` FOREIGN KEY (`jenjang_id`) REFERENCES `jenjang_pendidikan` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_materi_mapel` FOREIGN KEY (`mata_pelajaran_id`) REFERENCES `mata_pelajaran` (`id`) ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `membership`
--
ALTER TABLE `membership`
  ADD CONSTRAINT `fk_member_level` FOREIGN KEY (`level_id`) REFERENCES `level_member` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_member_pelanggan` FOREIGN KEY (`pelanggan_id`) REFERENCES `pelanggan` (`id`) ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `paket_bimbel`
--
ALTER TABLE `paket_bimbel`
  ADD CONSTRAINT `fk_paket_jenjang` FOREIGN KEY (`jenjang_id`) REFERENCES `jenjang_pendidikan` (`id`) ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `paket_mapel`
--
ALTER TABLE `paket_mapel`
  ADD CONSTRAINT `fk_pm_mapel` FOREIGN KEY (`mata_pelajaran_id`) REFERENCES `mata_pelajaran` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pm_paket` FOREIGN KEY (`paket_id`) REFERENCES `paket_bimbel` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `pelanggan`
--
ALTER TABLE `pelanggan`
  ADD CONSTRAINT `fk_pel_jenjang` FOREIGN KEY (`jenjang_id`) REFERENCES `jenjang_pendidikan` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pel_pendaftaran` FOREIGN KEY (`pendaftaran_aktif_id`) REFERENCES `pendaftaran` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pelanggan_program` FOREIGN KEY (`program_id`) REFERENCES `program_bimbel` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `pembayaran`
--
ALTER TABLE `pembayaran`
  ADD CONSTRAINT `fk_bayar_pelanggan` FOREIGN KEY (`pelanggan_id`) REFERENCES `pelanggan` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_bayar_pendaftaran` FOREIGN KEY (`pendaftaran_id`) REFERENCES `pendaftaran` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_bayar_user` FOREIGN KEY (`dicatat_oleh`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `pendaftaran`
--
ALTER TABLE `pendaftaran`
  ADD CONSTRAINT `fk_daftar_jenjang` FOREIGN KEY (`jenjang_id`) REFERENCES `jenjang_pendidikan` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_daftar_paket` FOREIGN KEY (`paket_id`) REFERENCES `paket_bimbel` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_daftar_pelanggan` FOREIGN KEY (`pelanggan_id`) REFERENCES `pelanggan` (`id`) ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `pendaftaran_mapel`
--
ALTER TABLE `pendaftaran_mapel`
  ADD CONSTRAINT `fk_pdm_mapel` FOREIGN KEY (`mata_pelajaran_id`) REFERENCES `mata_pelajaran` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pdm_pendaftaran` FOREIGN KEY (`pendaftaran_id`) REFERENCES `pendaftaran` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `poin`
--
ALTER TABLE `poin`
  ADD CONSTRAINT `fk_poin_bayar` FOREIGN KEY (`pembayaran_id`) REFERENCES `pembayaran` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_poin_member` FOREIGN KEY (`membership_id`) REFERENCES `membership` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_poin_presensi` FOREIGN KEY (`presensi_id`) REFERENCES `presensi` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_poin_referral` FOREIGN KEY (`referral_id`) REFERENCES `referral` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_poin_user` FOREIGN KEY (`dicatat_oleh`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `presensi`
--
ALTER TABLE `presensi`
  ADD CONSTRAINT `fk_presensi_jadwal` FOREIGN KEY (`jadwal_id`) REFERENCES `jadwal` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_presensi_pelanggan` FOREIGN KEY (`pelanggan_id`) REFERENCES `pelanggan` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_presensi_user` FOREIGN KEY (`dicatat_oleh`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `referral`
--
ALTER TABLE `referral`
  ADD CONSTRAINT `fk_ref_baru` FOREIGN KEY (`pelanggan_baru_id`) REFERENCES `pelanggan` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_ref_calon` FOREIGN KEY (`calon_id`) REFERENCES `calon_pelanggan` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_ref_pemberi` FOREIGN KEY (`pemberi_id`) REFERENCES `pelanggan` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_ref_user` FOREIGN KEY (`diverifikasi_oleh`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `riwayat_akademik`
--
ALTER TABLE `riwayat_akademik`
  ADD CONSTRAINT `fk_akademik_mapel` FOREIGN KEY (`mata_pelajaran_id`) REFERENCES `mata_pelajaran` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_akademik_pelanggan` FOREIGN KEY (`pelanggan_id`) REFERENCES `pelanggan` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_akademik_pendaftaran` FOREIGN KEY (`pendaftaran_id`) REFERENCES `pendaftaran` (`id`) ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `tentor_mapel`
--
ALTER TABLE `tentor_mapel`
  ADD CONSTRAINT `fk_tm_mapel` FOREIGN KEY (`mata_pelajaran_id`) REFERENCES `mata_pelajaran` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_tm_tentor` FOREIGN KEY (`tentor_id`) REFERENCES `tentor` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `winback`
--
ALTER TABLE `winback`
  ADD CONSTRAINT `fk_winback_pelanggan` FOREIGN KEY (`pelanggan_id`) REFERENCES `pelanggan` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_winback_user` FOREIGN KEY (`ditangani_oleh`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
