<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('siswa/index.php');
}
csrf_verify();

$aksi = input('aksi');
$pdo  = db();

// Pastikan tabel penunjang sudah tersedia (self-healing)
$pdo->exec("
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");

/* ══ 1. PENGAJUAN IZIN SISWA ══ */
if ($aksi === 'ajukan_izin') {
    $tanggal    = input('tanggal');
    $alasan     = input('alasan') ?: 'izin';
    $keterangan = trim(input('keterangan'));

    if ($tanggal === '' || $keterangan === '') {
        set_flash('danger', 'Tanggal dan alasan/keterangan izin wajib diisi.');
        redirect('siswa/index.php');
    }

    if (!in_array($alasan, ['sakit', 'izin', 'keluarga', 'lainnya'], true)) {
        $alasan = 'izin';
    }

    $stmt = $pdo->prepare('
        INSERT INTO pengajuan_izin (pelanggan_id, tanggal, alasan, keterangan, status)
        VALUES (?, ?, ?, ?, "menunggu")
    ');
    $stmt->execute([$siswaId, $tanggal, $alasan, $keterangan]);

    set_flash('success', 'Permohonan izin untuk tanggal ' . tanggal_id($tanggal) . ' berhasil diajukan ke admin.');
    redirect('siswa/index.php');
}

/* ══ 2. KONFIRMASI PEMBAYARAN TRANSFER ══ */
if ($aksi === 'konfirmasi_bayar') {
    $pembayaranId = (int) input('pembayaran_id');
    $bankTujuan   = trim(input('bank_tujuan'));
    $namaPengirim = trim(input('nama_pengirim'));
    $tanggalBayar = input('tanggal_bayar') ?: date('Y-m-d');
    $nominal      = (int) input('nominal');
    $catatan      = trim(input('catatan')) ?: null;

    if ($pembayaranId <= 0 || $bankTujuan === '' || $namaPengirim === '' || $nominal <= 0) {
        set_flash('danger', 'Semua data konfirmasi transfer wajib diisi.');
        redirect('siswa/index.php');
    }

    // Pastikan tagihan milik siswa ini
    $stmtCek = $pdo->prepare('SELECT id, jumlah_tagihan FROM pembayaran WHERE id = ? AND pelanggan_id = ?');
    $stmtCek->execute([$pembayaranId, $siswaId]);
    if (!$stmtCek->fetch()) {
        set_flash('danger', 'Tagihan pembayaran tidak ditemukan.');
        redirect('siswa/index.php');
    }

    $stmt = $pdo->prepare('
        INSERT INTO konfirmasi_bayar (pembayaran_id, pelanggan_id, bank_tujuan, nama_pengirim, tanggal_bayar, nominal, catatan, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, "menunggu")
    ');
    $stmt->execute([$pembayaranId, $siswaId, $bankTujuan, $namaPengirim, $tanggalBayar, $nominal, $catatan]);

    set_flash('success', 'Konfirmasi transfer pembayaran sebesar ' . rupiah($nominal) . ' berhasil dikirim. Admin akan segera memverifikasi.');
    redirect('siswa/index.php');
}

/* ══ 3. PENUKARAN NALAR POIN ══ */
if ($aksi === 'tukar_poin') {
    $namaHadiah  = trim(input('nama_hadiah'));
    $poinDipakai = (int) input('poin_dipakai');

    if (!$membership || (int) $membership['saldo_poin'] < $poinDipakai || $poinDipakai <= 0 || $namaHadiah === '') {
        set_flash('danger', 'Saldo Nalar Poin tidak mencukupi untuk menukar hadiah ini.');
        redirect('siswa/index.php');
    }

    $stmt = $pdo->prepare('
        INSERT INTO penukaran_poin (membership_id, pelanggan_id, nama_hadiah, poin_dipakai, status)
        VALUES (?, ?, ?, ?, "menunggu")
    ');
    $stmt->execute([(int) $membership['id'], $siswaId, $namaHadiah, $poinDipakai]);

    set_flash('success', 'Pengajuan penukaran ' . e($namaHadiah) . ' (' . $poinDipakai . ' poin) berhasil diajukan. Silakan ambil merchandise di meja staf.');
    redirect('siswa/index.php');
}

abort(400, 'Aksi tidak dikenal.');
