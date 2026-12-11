-- ============================================================
-- migration_v2.sql
-- Nalar Cendekia CRM — Fase 2: Paket Bimbel & Mata Pelajaran
-- Jalankan sekali pada database nalar_cendekia_crm.
-- Semua perubahan ADDITIVE (tidak menghapus kolom/tabel lama).
-- ============================================================

SET NAMES utf8mb4;
SET foreign_key_checks = 0;

-- ------------------------------------------------------------
-- 1. JENJANG PENDIDIKAN
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `jenjang_pendidikan` (
    `id`      TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `kode`    VARCHAR(10)      NOT NULL,  -- misal: SD, SMP, SMA
    `nama`    VARCHAR(50)      NOT NULL,
    `urutan`  TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_jenjang_kode` (`kode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed data jenjang (hanya jika tabel masih kosong)
INSERT IGNORE INTO `jenjang_pendidikan` (`kode`, `nama`, `urutan`) VALUES
    ('SD',  'Sekolah Dasar',           1),
    ('SMP', 'Sekolah Menengah Pertama',2),
    ('SMA', 'Sekolah Menengah Atas',   3);

-- ------------------------------------------------------------
-- 2. MATA PELAJARAN
--    jenjang_id  : FK ke jenjang_pendidikan
--    biaya_tambahan : harga jika diambil sebagai mata pelajaran
--                     tambahan di luar paket (0 = gratis)
-- ------------------------------------------------------------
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3. PAKET BIMBEL
--    Kolom `jenjang` VARCHAR dipertahankan agar kode lama
--    (calon_pelanggan, pelanggan, proses.php) tidak pecah.
--    Kolom `jenjang_id` INT ditambahkan untuk modul baru.
--    Trigger di bawah menjaga keduanya tetap sinkron.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `paket_bimbel` (
    `id`          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `jenjang_id`  TINYINT UNSIGNED  NOT NULL,
    `jenjang`     VARCHAR(10)       NOT NULL,   -- disinkron via trigger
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Trigger: sinkronkan kolom jenjang VARCHAR saat INSERT
DROP TRIGGER IF EXISTS `trg_paket_insert_sync_jenjang`;
DELIMITER $$
CREATE TRIGGER `trg_paket_insert_sync_jenjang`
BEFORE INSERT ON `paket_bimbel`
FOR EACH ROW
BEGIN
    IF NEW.jenjang = '' THEN
        SELECT kode INTO NEW.jenjang FROM jenjang_pendidikan WHERE id = NEW.jenjang_id;
    END IF;
END$$
DELIMITER ;

-- Trigger: sinkronkan kolom jenjang VARCHAR saat UPDATE
DROP TRIGGER IF EXISTS `trg_paket_update_sync_jenjang`;
DELIMITER $$
CREATE TRIGGER `trg_paket_update_sync_jenjang`
BEFORE UPDATE ON `paket_bimbel`
FOR EACH ROW
BEGIN
    IF NEW.jenjang_id <> OLD.jenjang_id THEN
        SELECT kode INTO NEW.jenjang FROM jenjang_pendidikan WHERE id = NEW.jenjang_id;
    END IF;
END$$
DELIMITER ;

-- ------------------------------------------------------------
-- 4. DETAIL MATA PELAJARAN PAKET (mata pelajaran yang SUDAH
--    termasuk dalam harga paket — tidak ditagih lagi)
-- ------------------------------------------------------------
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 5. PENDAFTARAN LAYANAN
--    Satu siswa dapat memiliki lebih dari satu pendaftaran
--    (misalnya pindah paket atau perpanjangan periode).
--    Status: draft → aktif → selesai | batal
--    harga_paket_snapshot : harga paket saat daftar (tidak
--      berubah walaupun harga paket diperbarui admin).
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `pendaftaran` (
    `id`                   INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    `pelanggan_id`         INT UNSIGNED      NOT NULL,
    `paket_id`             SMALLINT UNSIGNED NOT NULL,
    `jenjang_id`           TINYINT UNSIGNED  NOT NULL,
    `harga_paket_snapshot` INT UNSIGNED      NOT NULL,
    `total_mapel_tambahan` INT UNSIGNED      NOT NULL DEFAULT 0,  -- total biaya mapel tambahan/bulan
    `tanggal_mulai`        DATE              NOT NULL,
    `tanggal_selesai`      DATE              NULL,     -- NULL = tidak terbatas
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 6. MATA PELAJARAN YANG DIAMBIL SISWA (per pendaftaran)
--    is_paket = 1  : sudah termasuk paket (tidak ditagih lagi)
--    is_paket = 0  : mata pelajaran tambahan (ditagih terpisah)
--    biaya_snapshot: harga saat daftar (tidak berubah)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `pendaftaran_mapel` (
    `id`                 INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    `pendaftaran_id`     INT UNSIGNED      NOT NULL,
    `mata_pelajaran_id`  SMALLINT UNSIGNED NOT NULL,
    `is_paket`           TINYINT(1)        NOT NULL DEFAULT 0,  -- 1=include paket
    `biaya_snapshot`     INT UNSIGNED      NOT NULL DEFAULT 0,  -- 0 jika is_paket=1
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_pdaftar_mapel` (`pendaftaran_id`, `mata_pelajaran_id`),
    CONSTRAINT `fk_pdm_pendaftaran` FOREIGN KEY (`pendaftaran_id`)
        REFERENCES `pendaftaran` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_pdm_mapel` FOREIGN KEY (`mata_pelajaran_id`)
        REFERENCES `mata_pelajaran` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 7. JADWAL BELAJAR
--    Terhubung ke pendaftaran dan mata pelajaran tertentu.
--    hari: 1=Senin ... 7=Minggu (ISO weekday)
-- ------------------------------------------------------------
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 8. RIWAYAT AKADEMIK
--    Nilai per mata pelajaran per periode (bulan/semester).
--    Terhubung ke pendaftaran dan mata pelajaran spesifik.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `riwayat_akademik` (
    `id`                 INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    `pelanggan_id`       INT UNSIGNED      NOT NULL,
    `pendaftaran_id`     INT UNSIGNED      NOT NULL,
    `mata_pelajaran_id`  SMALLINT UNSIGNED NOT NULL,
    `periode`            DATE              NOT NULL COMMENT 'First day of month: YYYY-MM-01',
    `nilai`              DECIMAL(5,2)      NULL,      -- 0–100, NULL jika belum diisi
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 9. ALTER TABEL LAMA (additive — kolom nullable)
-- ------------------------------------------------------------

-- 9a. pelanggan: tambah jenjang_id (FK baru, tidak wajib diisi segera)
SET @col_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'pelanggan'
      AND COLUMN_NAME  = 'jenjang_id'
);
SET @sql = IF(@col_exists = 0,
    'ALTER TABLE `pelanggan` ADD COLUMN `jenjang_id` TINYINT UNSIGNED NULL AFTER `jenjang`,
     ADD CONSTRAINT `fk_pel_jenjang` FOREIGN KEY (`jenjang_id`) REFERENCES `jenjang_pendidikan`(`id`) ON UPDATE CASCADE',
    'SELECT ''jenjang_id already exists on pelanggan'''
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 9b. pelanggan: tambah pendaftaran_aktif_id (shortcut ke pendaftaran aktif terkini)
SET @col_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'pelanggan'
      AND COLUMN_NAME  = 'pendaftaran_aktif_id'
);
SET @sql = IF(@col_exists = 0,
    'ALTER TABLE `pelanggan` ADD COLUMN `pendaftaran_aktif_id` INT UNSIGNED NULL AFTER `program_id`,
     ADD CONSTRAINT `fk_pel_pendaftaran` FOREIGN KEY (`pendaftaran_aktif_id`) REFERENCES `pendaftaran`(`id`) ON DELETE SET NULL ON UPDATE CASCADE',
    'SELECT ''pendaftaran_aktif_id already exists on pelanggan'''
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 9c. presensi: tambah jadwal_id
SET @col_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'presensi'
      AND COLUMN_NAME  = 'jadwal_id'
);
SET @sql = IF(@col_exists = 0,
    'ALTER TABLE `presensi` ADD COLUMN `jadwal_id` INT UNSIGNED NULL AFTER `pelanggan_id`,
     ADD CONSTRAINT `fk_presensi_jadwal` FOREIGN KEY (`jadwal_id`) REFERENCES `jadwal`(`id`) ON DELETE SET NULL ON UPDATE CASCADE',
    'SELECT ''jadwal_id already exists on presensi'''
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 9d. pembayaran: tambah pendaftaran_id
SET @col_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'pembayaran'
      AND COLUMN_NAME  = 'pendaftaran_id'
);
SET @sql = IF(@col_exists = 0,
    'ALTER TABLE `pembayaran` ADD COLUMN `pendaftaran_id` INT UNSIGNED NULL AFTER `pelanggan_id`,
     ADD CONSTRAINT `fk_bayar_pendaftaran` FOREIGN KEY (`pendaftaran_id`) REFERENCES `pendaftaran`(`id`) ON DELETE SET NULL ON UPDATE CASCADE',
    'SELECT ''pendaftaran_id already exists on pembayaran'''
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ------------------------------------------------------------
-- 10. VIEW: tagihan bulanan per pendaftaran aktif
--     (memudahkan kalkulasi buat_tagihan di aktivitas/proses.php)
-- ------------------------------------------------------------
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
WHERE d.status = 'aktif';

-- ============================================================
-- 14. Tabel kelas (Rombel / Kelas Belajar)
-- ============================================================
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 15. Tabel kelas_siswa (Plotting Siswa Rombel)
-- ============================================================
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 16. Tabel materi_belajar (E-Modul & Bank Soal Digital)
-- ============================================================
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 17. Tabel tentor (Master Data Pengajar / Tentor)
-- ============================================================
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 18. Tabel tentor_mapel (Bidang Studi Pengajar)
-- ============================================================
CREATE TABLE IF NOT EXISTS `tentor_mapel` (
    `id`                 INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    `tentor_id`          INT UNSIGNED      NOT NULL,
    `mata_pelajaran_id`  SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_tentor_mapel` (`tentor_id`, `mata_pelajaran_id`),
    KEY `idx_tm_mapel` (`mata_pelajaran_id`),
    CONSTRAINT `fk_tm_tentor` FOREIGN KEY (`tentor_id`) REFERENCES `tentor` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_tm_mapel` FOREIGN KEY (`mata_pelajaran_id`) REFERENCES `mata_pelajaran` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 19. Tabel jurnal_mengajar (Jurnal Pembahasan & Sesi Kelas)
-- ============================================================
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 20. Tabel honor_tentor (Slip & Payroll Sederhana Tentor)
-- ============================================================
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET foreign_key_checks = 1;

-- ============================================================
-- Selesai. Tabel baru: jenjang_pendidikan, mata_pelajaran,
-- paket_bimbel, paket_mapel, pendaftaran, pendaftaran_mapel,
-- jadwal, riwayat_akademik.
-- View baru: v_tagihan_pendaftaran.
-- Kolom baru: pelanggan.jenjang_id, pelanggan.pendaftaran_aktif_id,
--             presensi.jadwal_id, pembayaran.pendaftaran_id.
-- ============================================================
