<?php
declare(strict_types=1);

// Auto-migration web runner untuk Nalar Cendekia CRM
require_once __DIR__ . '/../config/database.php';

header('Content-Type: text/html; charset=utf-8');
$pdo = db();

$logs = [];
$errors = [];

function jalankan(PDO $pdo, string $label, string $sql, array &$logs, array &$errors): void
{
    try {
        $pdo->exec($sql);
        $logs[] = ['ok' => true, 'label' => $label];
    } catch (Throwable $e) {
        $errors[] = ['label' => $label, 'msg' => $e->getMessage()];
    }
}

// 1. Jenjang Pendidikan
jalankan($pdo, "Buat tabel jenjang_pendidikan", "
    CREATE TABLE IF NOT EXISTS `jenjang_pendidikan` (
        `id`      TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
        `kode`    VARCHAR(10)      NOT NULL,
        `nama`    VARCHAR(50)      NOT NULL,
        `urutan`  TINYINT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_jenjang_kode` (`kode`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", $logs, $errors);

jalankan($pdo, "Seed data dasar jenjang (SD, SMP, SMA)", "
    INSERT IGNORE INTO `jenjang_pendidikan` (`kode`, `nama`, `urutan`) VALUES
        ('SD',  'Sekolah Dasar',            1),
        ('SMP', 'Sekolah Menengah Pertama', 2),
        ('SMA', 'Sekolah Menengah Atas',    3)
", $logs, $errors);

// 2. Mata Pelajaran
jalankan($pdo, "Buat tabel mata_pelajaran", "
    CREATE TABLE IF NOT EXISTS `mata_pelajaran` (
        `id`              SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
        `jenjang_id`      TINYINT UNSIGNED  NOT NULL,
        `nama`            VARCHAR(100)      NOT NULL,
        `biaya_tambahan`  INT UNSIGNED      NOT NULL DEFAULT 0,
        `aktif`           TINYINT(1)        NOT NULL DEFAULT 1,
        `urutan`          TINYINT UNSIGNED  NOT NULL DEFAULT 0,
        `dibuat_pada`     TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_mapel_jenjang` (`jenjang_id`),
        CONSTRAINT `fk_mapel_jenjang` FOREIGN KEY (`jenjang_id`)
            REFERENCES `jenjang_pendidikan` (`id`) ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", $logs, $errors);

// 3. Paket Bimbel
jalankan($pdo, "Buat tabel paket_bimbel", "
    CREATE TABLE IF NOT EXISTS `paket_bimbel` (
        `id`          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
        `jenjang_id`  TINYINT UNSIGNED  NOT NULL,
        `jenjang`     VARCHAR(10)       NOT NULL,
        `nama_paket`  VARCHAR(100)      NOT NULL,
        `deskripsi`   TEXT              NULL,
        `harga_paket` INT UNSIGNED      NOT NULL DEFAULT 0,
        `aktif`       TINYINT(1)        NOT NULL DEFAULT 1,
        `dibuat_pada` TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `diubah_pada` TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_paket_jenjang` (`jenjang_id`),
        KEY `idx_paket_aktif`   (`aktif`),
        CONSTRAINT `fk_paket_jenjang` FOREIGN KEY (`jenjang_id`)
            REFERENCES `jenjang_pendidikan` (`id`) ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", $logs, $errors);

// 4. Detail Mapel Paket
jalankan($pdo, "Buat tabel paket_mapel", "
    CREATE TABLE IF NOT EXISTS `paket_mapel` (
        `id`               INT UNSIGNED      NOT NULL AUTO_INCREMENT,
        `paket_id`         SMALLINT UNSIGNED NOT NULL,
        `mata_pelajaran_id`SMALLINT UNSIGNED NOT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_paket_mapel` (`paket_id`, `mata_pelajaran_id`),
        CONSTRAINT `fk_pm_paket` FOREIGN KEY (`paket_id`)
            REFERENCES `paket_bimbel` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT `fk_pm_mapel` FOREIGN KEY (`mata_pelajaran_id`)
            REFERENCES `mata_pelajaran` (`id`) ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", $logs, $errors);

// 5. Pendaftaran Layanan
jalankan($pdo, "Buat tabel pendaftaran", "
    CREATE TABLE IF NOT EXISTS `pendaftaran` (
        `id`                   INT UNSIGNED      NOT NULL AUTO_INCREMENT,
        `pelanggan_id`         INT UNSIGNED      NOT NULL,
        `paket_id`             SMALLINT UNSIGNED NULL,
        `jenjang_id`           TINYINT UNSIGNED  NOT NULL,
        `harga_paket_snapshot` INT UNSIGNED      NOT NULL,
        `total_mapel_tambahan` INT UNSIGNED      NOT NULL DEFAULT 0,
        `tanggal_mulai`        DATE              NOT NULL,
        `tanggal_selesai`      DATE              NULL,
        `status`               ENUM('draft','aktif','selesai','batal') NOT NULL DEFAULT 'draft',
        `catatan`              TEXT              NULL,
        `dibuat_oleh`          INT UNSIGNED      NULL,
        `dibuat_pada`          TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `diubah_pada`          TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_daftar_pelanggan` (`pelanggan_id`),
        KEY `idx_daftar_status`    (`status`),
        KEY `idx_daftar_paket`     (`paket_id`),
        CONSTRAINT `fk_daftar_pelanggan` FOREIGN KEY (`pelanggan_id`)
            REFERENCES `pelanggan` (`id`) ON UPDATE CASCADE,
        CONSTRAINT `fk_daftar_paket` FOREIGN KEY (`paket_id`)
            REFERENCES `paket_bimbel` (`id`) ON UPDATE CASCADE,
        CONSTRAINT `fk_daftar_jenjang` FOREIGN KEY (`jenjang_id`)
            REFERENCES `jenjang_pendidikan` (`id`) ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", $logs, $errors);

// 6. Mapel yang Diambil Siswa
jalankan($pdo, "Buat tabel pendaftaran_mapel", "
    CREATE TABLE IF NOT EXISTS `pendaftaran_mapel` (
        `id`                 INT UNSIGNED      NOT NULL AUTO_INCREMENT,
        `pendaftaran_id`     INT UNSIGNED      NOT NULL,
        `mata_pelajaran_id`  SMALLINT UNSIGNED NOT NULL,
        `is_paket`           TINYINT(1)        NOT NULL DEFAULT 0,
        `biaya_snapshot`     INT UNSIGNED      NOT NULL DEFAULT 0,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_pdaftar_mapel` (`pendaftaran_id`, `mata_pelajaran_id`),
        CONSTRAINT `fk_pdm_pendaftaran` FOREIGN KEY (`pendaftaran_id`)
            REFERENCES `pendaftaran` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT `fk_pdm_mapel` FOREIGN KEY (`mata_pelajaran_id`)
            REFERENCES `mata_pelajaran` (`id`) ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", $logs, $errors);

// 7. Jadwal Belajar
jalankan($pdo, "Buat tabel jadwal", "
    CREATE TABLE IF NOT EXISTS `jadwal` (
        `id`                 INT UNSIGNED      NOT NULL AUTO_INCREMENT,
        `pendaftaran_id`     INT UNSIGNED      NOT NULL,
        `mata_pelajaran_id`  SMALLINT UNSIGNED NOT NULL,
        `hari`               TINYINT UNSIGNED  NOT NULL COMMENT '1=Senin 7=Minggu',
        `jam_mulai`          TIME              NOT NULL,
        `jam_selesai`        TIME              NOT NULL,
        `ruang`              VARCHAR(50)       NULL,
        `pengajar`           VARCHAR(100)      NULL,
        `aktif`              TINYINT(1)        NOT NULL DEFAULT 1,
        `dibuat_pada`        TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_jadwal_pendaftaran` (`pendaftaran_id`),
        KEY `idx_jadwal_hari`        (`hari`, `aktif`),
        CONSTRAINT `fk_jadwal_pendaftaran` FOREIGN KEY (`pendaftaran_id`)
            REFERENCES `pendaftaran` (`id`) ON UPDATE CASCADE,
        CONSTRAINT `fk_jadwal_mapel` FOREIGN KEY (`mata_pelajaran_id`)
            REFERENCES `mata_pelajaran` (`id`) ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", $logs, $errors);

// 8. Riwayat Akademik
jalankan($pdo, "Buat tabel riwayat_akademik", "
    CREATE TABLE IF NOT EXISTS `riwayat_akademik` (
        `id`                 INT UNSIGNED      NOT NULL AUTO_INCREMENT,
        `pelanggan_id`       INT UNSIGNED      NOT NULL,
        `pendaftaran_id`     INT UNSIGNED      NOT NULL,
        `mata_pelajaran_id`  SMALLINT UNSIGNED NOT NULL,
        `periode`            DATE              NOT NULL,
        `nilai`              DECIMAL(5,2)      NULL,
        `catatan`            TEXT              NULL,
        `dicatat_oleh`       INT UNSIGNED      NULL,
        `dicatat_pada`       TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `diubah_pada`        TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_akademik` (`pendaftaran_id`, `mata_pelajaran_id`, `periode`),
        KEY `idx_akademik_pelanggan` (`pelanggan_id`),
        CONSTRAINT `fk_akademik_pelanggan` FOREIGN KEY (`pelanggan_id`)
            REFERENCES `pelanggan` (`id`) ON UPDATE CASCADE,
        CONSTRAINT `fk_akademik_pendaftaran` FOREIGN KEY (`pendaftaran_id`)
            REFERENCES `pendaftaran` (`id`) ON UPDATE CASCADE,
        CONSTRAINT `fk_akademik_mapel` FOREIGN KEY (`mata_pelajaran_id`)
            REFERENCES `mata_pelajaran` (`id`) ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", $logs, $errors);

// 9. Kolom Tambahan (ALTER)
function cekKolom(PDO $pdo, string $tabel, string $kolom): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
    ");
    $stmt->execute([$tabel, $kolom]);
    return (int) $stmt->fetchColumn() > 0;
}

if (!cekKolom($pdo, 'pelanggan', 'jenjang_id')) {
    jalankan($pdo, "Tambah kolom jenjang_id ke pelanggan", "
        ALTER TABLE `pelanggan` ADD COLUMN `jenjang_id` TINYINT UNSIGNED NULL AFTER `jenjang`,
        ADD CONSTRAINT `fk_pel_jenjang` FOREIGN KEY (`jenjang_id`) REFERENCES `jenjang_pendidikan`(`id`) ON UPDATE CASCADE
    ", $logs, $errors);
} else {
    $logs[] = ['ok' => true, 'label' => 'Kolom pelanggan.jenjang_id sudah ada'];
}

if (!cekKolom($pdo, 'pelanggan', 'pendaftaran_aktif_id')) {
    jalankan($pdo, "Tambah kolom pendaftaran_aktif_id ke pelanggan", "
        ALTER TABLE `pelanggan` ADD COLUMN `pendaftaran_aktif_id` INT UNSIGNED NULL AFTER `program_id`,
        ADD CONSTRAINT `fk_pel_pendaftaran` FOREIGN KEY (`pendaftaran_aktif_id`) REFERENCES `pendaftaran`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
    ", $logs, $errors);
} else {
    $logs[] = ['ok' => true, 'label' => 'Kolom pelanggan.pendaftaran_aktif_id sudah ada'];
}

if (!cekKolom($pdo, 'presensi', 'jadwal_id')) {
    jalankan($pdo, "Tambah kolom jadwal_id ke presensi", "
        ALTER TABLE `presensi` ADD COLUMN `jadwal_id` INT UNSIGNED NULL AFTER `pelanggan_id`,
        ADD CONSTRAINT `fk_presensi_jadwal` FOREIGN KEY (`jadwal_id`) REFERENCES `jadwal`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
    ", $logs, $errors);
} else {
    $logs[] = ['ok' => true, 'label' => 'Kolom presensi.jadwal_id sudah ada'];
}

if (!cekKolom($pdo, 'pembayaran', 'pendaftaran_id')) {
    jalankan($pdo, "Tambah kolom pendaftaran_id ke pembayaran", "
        ALTER TABLE `pembayaran` ADD COLUMN `pendaftaran_id` INT UNSIGNED NULL AFTER `pelanggan_id`,
        ADD CONSTRAINT `fk_bayar_pendaftaran` FOREIGN KEY (`pendaftaran_id`) REFERENCES `pendaftaran`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
    ", $logs, $errors);
} else {
    $logs[] = ['ok' => true, 'label' => 'Kolom pembayaran.pendaftaran_id sudah ada'];
}

// 10. View Kalkulasi Tagihan
jalankan($pdo, "Buat VIEW v_tagihan_pendaftaran", "
    CREATE OR REPLACE VIEW `v_tagihan_pendaftaran` AS
    SELECT
        d.id                                AS pendaftaran_id,
        d.pelanggan_id,
        d.paket_id,
        d.harga_paket_snapshot,
        d.total_mapel_tambahan,
        (d.harga_paket_snapshot + d.total_mapel_tambahan) AS total_sebelum_diskon,
        COALESCE(l.diskon_persen, 0)        AS diskon_persen,
        ROUND(
            (d.harga_paket_snapshot + d.total_mapel_tambahan)
            * (1 - COALESCE(l.diskon_persen, 0) / 100)
        )                                   AS total_setelah_diskon
    FROM pendaftaran d
    LEFT JOIN membership m  ON m.pelanggan_id = d.pelanggan_id AND m.status = 'aktif'
    LEFT JOIN level_member l ON l.id = m.level_id
    WHERE d.status = 'aktif'
", $logs, $errors);

// 11. Pengajuan Izin Siswa
jalankan($pdo, "Buat tabel pengajuan_izin", "
    CREATE TABLE IF NOT EXISTS `pengajuan_izin` (
        `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `pelanggan_id`   INT UNSIGNED NOT NULL,
        `tanggal`        DATE NOT NULL,
        `alasan`         ENUM('sakit', 'izin', 'keluarga', 'lainnya') NOT NULL DEFAULT 'izin',
        `keterangan`     TEXT NOT NULL,
        `status`         ENUM('menunggu', 'disetujui', 'ditolak') NOT NULL DEFAULT 'menunggu',
        `dibuat_pada`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `catatan_admin`  VARCHAR(255) NULL,
        PRIMARY KEY (`id`),
        KEY `idx_izin_pelanggan` (`pelanggan_id`),
        KEY `idx_izin_status` (`status`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", $logs, $errors);

// 12. Konfirmasi Pembayaran Siswa
jalankan($pdo, "Buat tabel konfirmasi_bayar", "
    CREATE TABLE IF NOT EXISTS `konfirmasi_bayar` (
        `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `pembayaran_id`  INT UNSIGNED NOT NULL,
        `pelanggan_id`   INT UNSIGNED NOT NULL,
        `bank_tujuan`    VARCHAR(50) NOT NULL,
        `nama_pengirim`  VARCHAR(100) NOT NULL,
        `tanggal_bayar`  DATE NOT NULL,
        `nominal`        INT UNSIGNED NOT NULL,
        `catatan`        VARCHAR(255) NULL,
        `status`         ENUM('menunggu', 'diverifikasi', 'ditolak') NOT NULL DEFAULT 'menunggu',
        `dibuat_pada`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_konfirmasi_status` (`status`),
        KEY `idx_konfirmasi_bayar` (`pembayaran_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", $logs, $errors);

// 13. Penukaran Nalar Poin
jalankan($pdo, "Buat tabel penukaran_poin", "
    CREATE TABLE IF NOT EXISTS `penukaran_poin` (
        `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `membership_id`  INT UNSIGNED NOT NULL,
        `pelanggan_id`   INT UNSIGNED NOT NULL,
        `nama_hadiah`    VARCHAR(100) NOT NULL,
        `poin_dipakai`   INT UNSIGNED NOT NULL,
        `status`         ENUM('menunggu', 'disetujui', 'selesai', 'dibatalkan') NOT NULL DEFAULT 'menunggu',
        `dibuat_pada`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_tukar_status` (`status`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", $logs, $errors);

// 14. Rombel / Kelas Belajar
jalankan($pdo, "Buat tabel kelas (Rombel Belajar)", "
    CREATE TABLE IF NOT EXISTS `kelas` (
        `id`             INT UNSIGNED     NOT NULL AUTO_INCREMENT,
        `nama_kelas`     VARCHAR(100)     NOT NULL,
        `jenjang_id`     TINYINT UNSIGNED NOT NULL,
        `paket_id`       SMALLINT UNSIGNED NULL,
        `tentor`         VARCHAR(100)     NULL,
        `ruang`          VARCHAR(50)      NULL,
        `kapasitas`      TINYINT UNSIGNED NOT NULL DEFAULT 15,
        `tahun_ajaran`   VARCHAR(20)      NOT NULL DEFAULT '2026/2027',
        `aktif`          TINYINT(1)       NOT NULL DEFAULT 1,
        `dibuat_pada`    TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_kelas_jenjang` (`jenjang_id`),
        CONSTRAINT `fk_kelas_jenjang` FOREIGN KEY (`jenjang_id`) REFERENCES `jenjang_pendidikan` (`id`) ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", $logs, $errors);

// 15. Anggota Siswa dalam Kelas (kelas_siswa)
jalankan($pdo, "Buat tabel kelas_siswa (Plotting Rombel)", "
    CREATE TABLE IF NOT EXISTS `kelas_siswa` (
        `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `kelas_id`       INT UNSIGNED NOT NULL,
        `pelanggan_id`   INT UNSIGNED NOT NULL,
        `tanggal_masuk`  DATE         NOT NULL,
        `status`         ENUM('aktif', 'pindah', 'keluar') NOT NULL DEFAULT 'aktif',
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_kelas_siswa` (`kelas_id`, `pelanggan_id`),
        KEY `idx_ks_pelanggan` (`pelanggan_id`),
        CONSTRAINT `fk_ks_kelas` FOREIGN KEY (`kelas_id`) REFERENCES `kelas` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT `fk_ks_pelanggan` FOREIGN KEY (`pelanggan_id`) REFERENCES `pelanggan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", $logs, $errors);

// 16. Modul Materi & Bank Soal Belajar (materi_belajar)
jalankan($pdo, "Buat tabel materi_belajar (E-Modul Digital)", "
    CREATE TABLE IF NOT EXISTS `materi_belajar` (
        `id`                 INT UNSIGNED     NOT NULL AUTO_INCREMENT,
        `mata_pelajaran_id`  SMALLINT UNSIGNED NOT NULL,
        `jenjang_id`         TINYINT UNSIGNED  NOT NULL,
        `judul`              VARCHAR(150)     NOT NULL,
        `deskripsi`          TEXT             NULL,
        `tipe`               ENUM('pdf', 'drive', 'link') NOT NULL DEFAULT 'drive',
        `url_file`           VARCHAR(255)     NOT NULL,
        `diunduh`            INT UNSIGNED     NOT NULL DEFAULT 0,
        `dibuat_pada`        TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_materi_mapel` (`mata_pelajaran_id`),
        KEY `idx_materi_jenjang` (`jenjang_id`),
        CONSTRAINT `fk_materi_mapel` FOREIGN KEY (`mata_pelajaran_id`) REFERENCES `mata_pelajaran` (`id`) ON UPDATE CASCADE,
        CONSTRAINT `fk_materi_jenjang` FOREIGN KEY (`jenjang_id`) REFERENCES `jenjang_pendidikan` (`id`) ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", $logs, $errors);

// Kolom kelas_id pada jadwal jika belum ada
if (!cekKolom($pdo, 'jadwal', 'kelas_id')) {
    jalankan($pdo, "Tambah kolom kelas_id ke jadwal", "
        ALTER TABLE `jadwal` ADD COLUMN `kelas_id` INT UNSIGNED NULL AFTER `pendaftaran_id`,
        ADD CONSTRAINT `fk_jadwal_kelas` FOREIGN KEY (`kelas_id`) REFERENCES `kelas`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
    ", $logs, $errors);
}

// Ensure calon_id is nullable on referral
try {
    $pdo->exec("ALTER TABLE `referral` MODIFY COLUMN `calon_id` INT UNSIGNED NULL");
} catch (Throwable $e) {}

// Seed Data Contoh Kelas Belajar jika kosong
$cekKelas = (int) $pdo->query("SELECT COUNT(*) FROM kelas")->fetchColumn();
if ($cekKelas === 0) {
    jalankan($pdo, "Seed Contoh Rombel Kelas Belajar", "
        INSERT IGNORE INTO `kelas` (`nama_kelas`, `jenjang_id`, `tentor`, `ruang`, `kapasitas`, `tahun_ajaran`, `aktif`) VALUES
        ('12 SMA - Reguler Saintek A', 3, 'Kak Budi, S.Si', 'Ruang Bima (Lt. 2)', 15, '2026/2027', 1),
        ('12 SMA - Pejuang UTBK SNBT', 3, 'Kak Sarah, M.Pd', 'Ruang Arjuna (Lt. 1)', 12, '2026/2027', 1),
        ('9 SMP - Intensif ASPD & UN', 2, 'Kak Dimas, S.Pd', 'Ruang Nakula (Lt. 1)', 15, '2026/2027', 1),
        ('6 SD - Juara Prestasi', 1, 'Kak Dewi, S.Pd', 'Ruang Sadewa (Lt. 2)', 10, '2026/2027', 1)
    ", $logs, $errors);
}

// Seed Data Contoh Modul Materi Belajar jika kosong
$cekMateri = (int) $pdo->query("SELECT COUNT(*) FROM materi_belajar")->fetchColumn();
if ($cekMateri === 0) {
    // Ambil beberapa mapel pertama
    $firstMapel = $pdo->query("SELECT id, jenjang_id FROM mata_pelajaran ORDER BY id LIMIT 3")->fetchAll();
    if ($firstMapel) {
        $m1 = $firstMapel[0];
        $m2 = $firstMapel[1] ?? $m1;
        jalankan($pdo, "Seed Contoh Modul Belajar Digital", "
            INSERT IGNORE INTO `materi_belajar` (`mata_pelajaran_id`, `jenjang_id`, `judul`, `deskripsi`, `tipe`, `url_file`, `diunduh`) VALUES
            ({$m1['id']}, {$m1['jenjang_id']}, 'Kumpulan Rumus Praktis & Trik Cepat', 'Ringkasan rumus dasar dan trik penyelesaian soal hitungan dalam 30 detik.', 'drive', 'https://drive.google.com', 24),
            ({$m2['id']}, {$m2['jenjang_id']}, 'Paket Latihan Soal Evaluasi & Pembahasan', 'Modul 50 butir latihan soal ujian beserta pembahasan terperinci.', 'pdf', 'https://drive.google.com', 18)
        ", $logs, $errors);
    }
}

// 17. Master Data Tentor (Pengajar Bimbel)
jalankan($pdo, "Buat tabel tentor (Data Pengajar)", "
    CREATE TABLE IF NOT EXISTS `tentor` (
        `id`             INT UNSIGNED     NOT NULL AUTO_INCREMENT,
        `kode_tentor`    VARCHAR(20)      NOT NULL UNIQUE,
        `nama`           VARCHAR(100)     NOT NULL,
        `gelar`          VARCHAR(50)      NULL,
        `no_telepon`     VARCHAR(25)      NOT NULL,
        `email`          VARCHAR(100)     NULL,
        `spesialisasi`   VARCHAR(150)     NULL,
        `tarif_per_sesi` INT UNSIGNED     NOT NULL DEFAULT 60000,
        `status`         ENUM('aktif', 'cuti', 'nonaktif') NOT NULL DEFAULT 'aktif',
        `catatan`        TEXT             NULL,
        `dibuat_pada`    TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_tentor_status` (`status`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", $logs, $errors);

// 18. Relasi Tentor dengan Mata Pelajaran (tentor_mapel)
jalankan($pdo, "Buat tabel tentor_mapel (Bidang Studi Tentor)", "
    CREATE TABLE IF NOT EXISTS `tentor_mapel` (
        `id`                 INT UNSIGNED      NOT NULL AUTO_INCREMENT,
        `tentor_id`          INT UNSIGNED      NOT NULL,
        `mata_pelajaran_id`  SMALLINT UNSIGNED NOT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_tentor_mapel` (`tentor_id`, `mata_pelajaran_id`),
        KEY `idx_tm_mapel` (`mata_pelajaran_id`),
        CONSTRAINT `fk_tm_tentor` FOREIGN KEY (`tentor_id`) REFERENCES `tentor` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT `fk_tm_mapel` FOREIGN KEY (`mata_pelajaran_id`) REFERENCES `mata_pelajaran` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", $logs, $errors);

// Kolom tentor_id pada kelas jika belum ada
if (!cekKolom($pdo, 'kelas', 'tentor_id')) {
    jalankan($pdo, "Tambah kolom tentor_id ke kelas", "
        ALTER TABLE `kelas` ADD COLUMN `tentor_id` INT UNSIGNED NULL AFTER `paket_id`,
        ADD CONSTRAINT `fk_kelas_tentor` FOREIGN KEY (`tentor_id`) REFERENCES `tentor`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
    ", $logs, $errors);
}

// Kolom tentor_id pada jadwal jika belum ada
if (!cekKolom($pdo, 'jadwal', 'tentor_id')) {
    jalankan($pdo, "Tambah kolom tentor_id ke jadwal", "
        ALTER TABLE `jadwal` ADD COLUMN `tentor_id` INT UNSIGNED NULL AFTER `pengajar`,
        ADD CONSTRAINT `fk_jadwal_tentor` FOREIGN KEY (`tentor_id`) REFERENCES `tentor`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
    ", $logs, $errors);
}

// Seed Data Contoh Tentor jika masih kosong
$cekTentor = (int) $pdo->query("SELECT COUNT(*) FROM tentor")->fetchColumn();
if ($cekTentor === 0) {
    jalankan($pdo, "Seed Contoh Master Data Tentor", "
        INSERT IGNORE INTO `tentor` (`id`, `kode_tentor`, `nama`, `gelar`, `no_telepon`, `email`, `spesialisasi`, `tarif_per_sesi`, `status`, `catatan`) VALUES
        (1, 'TTR-001', 'Kak Budi Santoso', 'S.Si', '081234567801', 'budi.santoso@nalarcendekia.id', 'Matematika Peminatan & Fisika SMA', 75000, 'aktif', 'Spesialis UTBK Saintek & Olimpiade Sains'),
        (2, 'TTR-002', 'Kak Sarah Maulida', 'M.Pd', '081234567802', 'sarah.maulida@nalarcendekia.id', 'TPS UTBK SNBT & Penalaran Kritis', 75000, 'aktif', 'Berpengalaman 6 tahun mengajar penalaran umum dan skolastik'),
        (3, 'TTR-003', 'Kak Dimas Pratama', 'S.Pd', '081234567803', 'dimas.pratama@nalarcendekia.id', 'IPA Terpadu & Matematika SMP', 60000, 'aktif', 'Fokus persiapan ASPD & Ujian Sekolah SMP'),
        (4, 'TTR-004', 'Kak Dewi Lestari', 'S.Pd', '081234567804', 'dewi.lestari@nalarcendekia.id', 'Matematika Dasar & Calistung Prestasi SD', 50000, 'aktif', 'Pendekatan ramah anak, interaktif, dan gamifikasi belajar')
    ", $logs, $errors);

    // Hubungkan tentor_mapel dengan mapel yang tersedia
    try {
        $pdo->exec("
            INSERT IGNORE INTO `tentor_mapel` (`tentor_id`, `mata_pelajaran_id`) VALUES
            (1, 4), (1, 5),
            (2, 6), (2, 3),
            (3, 2), (3, 1),
            (4, 1), (4, 2)
        ");
    } catch (Throwable $e) {}

    // Sambungkan tentor_id ke kelas yang sudah ada
    try {
        $pdo->exec("UPDATE `kelas` SET `tentor_id` = 1 WHERE `id` = 1 AND `tentor_id` IS NULL");
        $pdo->exec("UPDATE `kelas` SET `tentor_id` = 2 WHERE `id` = 2 AND `tentor_id` IS NULL");
        $pdo->exec("UPDATE `kelas` SET `tentor_id` = 3 WHERE `id` = 3 AND `tentor_id` IS NULL");
        $pdo->exec("UPDATE `kelas` SET `tentor_id` = 4 WHERE `id` = 4 AND `tentor_id` IS NULL");
    } catch (Throwable $e) {}
}

// 19. Jurnal Mengajar Harian Tentor
jalankan($pdo, "Buat tabel jurnal_mengajar", "
    CREATE TABLE IF NOT EXISTS `jurnal_mengajar` (
        `id`                 INT UNSIGNED      NOT NULL AUTO_INCREMENT,
        `tentor_id`          INT UNSIGNED      NOT NULL,
        `kelas_id`           INT UNSIGNED      NULL,
        `jadwal_id`          INT UNSIGNED      NULL,
        `tanggal`            DATE              NOT NULL,
        `jam_mulai`          TIME              NULL,
        `jam_selesai`        TIME              NULL,
        `materi`             VARCHAR(255)      NOT NULL,
        `catatan`            TEXT              NULL,
        `jml_siswa_hadir`    TINYINT UNSIGNED  NOT NULL DEFAULT 0,
        `jml_siswa_total`    TINYINT UNSIGNED  NOT NULL DEFAULT 0,
        `status`             ENUM('draft', 'selesai') NOT NULL DEFAULT 'selesai',
        `dibuat_pada`        TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_jm_tentor` (`tentor_id`),
        KEY `idx_jm_kelas` (`kelas_id`),
        KEY `idx_jm_tanggal` (`tanggal`),
        CONSTRAINT `fk_jm_tentor` FOREIGN KEY (`tentor_id`) REFERENCES `tentor` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT `fk_jm_kelas` FOREIGN KEY (`kelas_id`) REFERENCES `kelas` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", $logs, $errors);

// 20. Slip & Rekap Honorarium Tentor (Payroll Sederhana)
jalankan($pdo, "Buat tabel honor_tentor", "
    CREATE TABLE IF NOT EXISTS `honor_tentor` (
        `id`                 INT UNSIGNED      NOT NULL AUTO_INCREMENT,
        `kode_slip`          VARCHAR(30)       NOT NULL UNIQUE,
        `tentor_id`          INT UNSIGNED      NOT NULL,
        `periode_bulan`      VARCHAR(7)        NOT NULL,
        `total_sesi`         INT UNSIGNED      NOT NULL DEFAULT 0,
        `tarif_per_sesi`     INT UNSIGNED      NOT NULL DEFAULT 0,
        `total_honor_sesi`   INT UNSIGNED      NOT NULL DEFAULT 0,
        `bonus`              INT UNSIGNED      NOT NULL DEFAULT 0,
        `potongan`           INT UNSIGNED      NOT NULL DEFAULT 0,
        `total_diterima`     INT UNSIGNED      NOT NULL DEFAULT 0,
        `status`             ENUM('draft', 'disetujui', 'dibayar') NOT NULL DEFAULT 'dibayar',
        `tanggal_bayar`      DATE              NULL,
        `metode_bayar`       VARCHAR(50)       NULL DEFAULT 'Transfer Bank',
        `catatan`            TEXT              NULL,
        `dibuat_pada`        TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_honor_tentor` (`tentor_id`),
        KEY `idx_honor_periode` (`periode_bulan`),
        CONSTRAINT `fk_honor_tentor` FOREIGN KEY (`tentor_id`) REFERENCES `tentor` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", $logs, $errors);

// Seed Data Contoh Jurnal Mengajar jika kosong
$cekJurnal = (int) $pdo->query("SELECT COUNT(*) FROM jurnal_mengajar")->fetchColumn();
if ($cekJurnal === 0) {
    $tglKemarin = date('Y-m-d', strtotime('-1 day'));
    $tglDuaHari = date('Y-m-d', strtotime('-3 days'));
    jalankan($pdo, "Seed Contoh Jurnal Mengajar Harian Tentor", "
        INSERT IGNORE INTO `jurnal_mengajar` (`tentor_id`, `kelas_id`, `tanggal`, `jam_mulai`, `jam_selesai`, `materi`, `catatan`, `jml_siswa_hadir`, `jml_siswa_total`, `status`) VALUES
        (1, 1, '{$tglKemarin}', '15:30:00', '17:00:00', 'Persamaan Kuadrat & Trik Cepat UTBK', 'Siswa aktif berdiskusi. Pembahasan 12 butir soal selesai tuntas.', 12, 12, 'selesai'),
        (2, 2, '{$tglKemarin}', '16:00:00', '17:30:00', 'Penalaran Induktif & Deduktif SNBT', 'Seluruh siswa hadir, pemahaman logika dasar meningkat.', 10, 10, 'selesai'),
        (3, 3, '{$tglDuaHari}', '14:00:00', '15:30:00', 'Hukum Newton & Penerapan Gerak Lurus', 'Latihan soal ASPD tingkat lanjut, perlu latihan tambahan di gaya gesek.', 8, 8, 'selesai')
    ", $logs, $errors);
}

// Seed Data Contoh Slip Honor jika kosong
$cekHonor = (int) $pdo->query("SELECT COUNT(*) FROM honor_tentor")->fetchColumn();
if ($cekHonor === 0) {
    $blnLalu = date('Y-m', strtotime('-1 month'));
    $tglBlnLalu = date('Y-m-25', strtotime('-1 month'));
    jalankan($pdo, "Seed Contoh Slip Honor Tentor Periode Lalu", "
        INSERT IGNORE INTO `honor_tentor` (`kode_slip`, `tentor_id`, `periode_bulan`, `total_sesi`, `tarif_per_sesi`, `total_honor_sesi`, `bonus`, `potongan`, `total_diterima`, `status`, `tanggal_bayar`, `metode_bayar`, `catatan`) VALUES
        ('HON-" . str_replace('-', '', $blnLalu) . "-001', 1, '{$blnLalu}', 12, 75000, 900000, 50000, 0, 950000, 'dibayar', '{$tglBlnLalu}', 'Transfer BCA', 'Honor mengajar kelas 12 Saintek reguler + bonus keaktifan presensi.'),
        ('HON-" . str_replace('-', '', $blnLalu) . "-002', 2, '{$blnLalu}', 10, 75000, 750000, 0, 0, 750000, 'dibayar', '{$tglBlnLalu}', 'Transfer Mandiri', 'Honor bimbingan TPS UTBK SNBT.')
    ", $logs, $errors);
}

?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Migrasi Database — Nalar Cendekia CRM</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    body { background-color: #f8fafc; font-family: system-ui, -apple-system, sans-serif; }
    .card { border-radius: 14px; box-shadow: 0 4px 16px rgba(0,0,0,0.06); border: none; }
  </style>
</head>
<body class="py-5">
<div class="container" style="max-width: 680px;">
  <div class="card p-4">
    <div class="text-center mb-4">
      <div class="d-inline-flex align-items-center justify-content-center bg-success text-white rounded-circle mb-3" style="width: 56px; height: 56px;">
        <i class="bi bi-database-check fs-2"></i>
      </div>
      <h1 class="h4 fw-bold">Migrasi Database CRM Selesai</h1>
      <p class="text-muted small">Semua tabel baru untuk Paket Bimbel, Mata Pelajaran Tambahan, Pendaftaran, Jadwal, dan Riwayat Akademik telah disiapkan.</p>
    </div>

    <?php if (!empty($errors)): ?>
      <div class="alert alert-danger mb-3">
        <strong>Ada kendala pada beberapa item:</strong>
        <ul class="mb-0 mt-2 small">
          <?php foreach ($errors as $err): ?>
            <li><b><?= htmlspecialchars($err['label']) ?>:</b> <?= htmlspecialchars($err['msg']) ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <h2 class="h6 fw-bold mb-2">Riwayat Eksekusi:</h2>
    <div class="list-group list-group-flush mb-4 small">
      <?php foreach ($logs as $log): ?>
        <div class="list-group-item px-0 py-1 d-flex align-items-center text-success">
          <i class="bi bi-check-circle-fill me-2"></i>
          <span class="text-dark"><?= htmlspecialchars($log['label']) ?></span>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="d-grid gap-2">
      <a href="../jadwal/index.php" class="btn btn-primary fw-semibold">
        <i class="bi bi-arrow-right me-1"></i>Buka Jadwal Belajar Sekarang
      </a>
      <a href="../dashboard/index.php" class="btn btn-outline-secondary">
        Kembali ke Dashboard
      </a>
    </div>
  </div>
</div>
</body>
</html>
