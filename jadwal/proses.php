<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('jadwal/index.php');
}
csrf_verify();
require_admin();

$aksi = input('aksi');
$pdo  = db();

/* ══ 1. TAMBAH JADWAL ══ */
if ($aksi === 'tambah') {
    $pendaftaranId = (int) input('pendaftaran_id');
    $mapelId       = (int) input('mata_pelajaran_id');
    $hari          = (int) input('hari');
    $jamMulai      = input('jam_mulai');
    $jamSelesai    = input('jam_selesai');
    $ruang         = trim(input('ruang')) ?: null;
    $pengajar      = trim(input('pengajar')) ?: null;

    $tentorId = null;
    if ($pengajar) {
        $stTTR = $pdo->prepare("SELECT id FROM tentor WHERE nama = ? OR CONCAT(nama, ', ', gelar) = ? OR ? LIKE CONCAT('%', nama, '%') LIMIT 1");
        $stTTR->execute([$pengajar, $pengajar, $pengajar]);
        $tentorId = $stTTR->fetchColumn() ?: null;
    }

    $back = 'jadwal/index.php' . ($pendaftaranId > 0 ? '?pendaftaran_id=' . $pendaftaranId : '');

    if ($pendaftaranId <= 0 || $mapelId <= 0) {
        set_flash('danger', 'Pendaftaran dan mata pelajaran wajib dipilih.');
        redirect($back);
    }
    if ($hari < 1 || $hari > 7) {
        set_flash('danger', 'Pilihan hari tidak valid.');
        redirect($back);
    }
    if ($jamMulai === '' || $jamSelesai === '' || $jamSelesai <= $jamMulai) {
        set_flash('danger', 'Jam mulai dan jam selesai tidak valid (jam selesai harus lebih lambat dari jam mulai).');
        redirect($back);
    }

    // Pastikan pendaftaran aktif dan mapel tersebut diambil
    $stmt = $pdo->prepare('
        SELECT d.id, d.status, pl.nama_siswa
        FROM pendaftaran d
        JOIN pelanggan pl ON pl.id = d.pelanggan_id
        JOIN pendaftaran_mapel pdm ON pdm.pendaftaran_id = d.id AND pdm.mata_pelajaran_id = ?
        WHERE d.id = ?
    ');
    $stmt->execute([$mapelId, $pendaftaranId]);
    $cek = $stmt->fetch();
    if (!$cek) {
        set_flash('danger', 'Mata pelajaran tidak ditemukan pada pendaftaran siswa yang dipilih.');
        redirect($back);
    }

    try {
        $pdo->prepare('
            INSERT INTO jadwal (pendaftaran_id, mata_pelajaran_id, hari, jam_mulai, jam_selesai, ruang, pengajar, tentor_id, aktif)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)
        ')->execute([$pendaftaranId, $mapelId, $hari, $jamMulai, $jamSelesai, $ruang, $pengajar, $tentorId]);

        set_flash('success', 'Jadwal belajar untuk ' . e($cek['nama_siswa']) . ' berhasil ditambahkan.');
        redirect('jadwal/index.php?hari=' . $hari);
    } catch (Throwable $ex) {
        error_log($ex->getMessage());
        set_flash('danger', 'Gagal menyimpan jadwal: ' . $ex->getMessage());
        redirect($back);
    }
}

/* ══ 2. EDIT JADWAL ══ */
if ($aksi === 'edit') {
    $id         = (int) input('id');
    $hari       = (int) input('hari');
    $jamMulai   = input('jam_mulai');
    $jamSelesai = input('jam_selesai');
    $ruang      = trim(input('ruang')) ?: null;
    $pengajar   = trim(input('pengajar')) ?: null;
    $aktif      = input('aktif') === '1' ? 1 : 0;

    $tentorId = null;
    if ($pengajar) {
        $stTTR = $pdo->prepare("SELECT id FROM tentor WHERE nama = ? OR CONCAT(nama, ', ', gelar) = ? OR ? LIKE CONCAT('%', nama, '%') LIMIT 1");
        $stTTR->execute([$pengajar, $pengajar, $pengajar]);
        $tentorId = $stTTR->fetchColumn() ?: null;
    }

    $back = 'jadwal/index.php';

    if ($id <= 0) {
        set_flash('danger', 'ID jadwal tidak valid.');
        redirect($back);
    }
    if ($hari < 1 || $hari > 7) {
        set_flash('danger', 'Pilihan hari tidak valid.');
        redirect($back);
    }
    if ($jamMulai === '' || $jamSelesai === '' || $jamSelesai <= $jamMulai) {
        set_flash('danger', 'Jam mulai dan jam selesai tidak valid.');
        redirect($back);
    }

    $stmt = $pdo->prepare('SELECT id FROM jadwal WHERE id = ?');
    $stmt->execute([$id]);
    if (!$stmt->fetch()) {
        set_flash('danger', 'Data jadwal tidak ditemukan.');
        redirect($back);
    }

    try {
        $pdo->prepare('
            UPDATE jadwal
            SET hari = ?, jam_mulai = ?, jam_selesai = ?, ruang = ?, pengajar = ?, tentor_id = ?, aktif = ?
            WHERE id = ?
        ')->execute([$hari, $jamMulai, $jamSelesai, $ruang, $pengajar, $tentorId, $aktif, $id]);

        set_flash('success', 'Jadwal belajar berhasil diperbarui.');
        redirect('jadwal/index.php?hari=' . $hari);
    } catch (Throwable $ex) {
        error_log($ex->getMessage());
        set_flash('danger', 'Gagal memperbarui jadwal.');
        redirect($back);
    }
}

/* ══ 3. HAPUS JADWAL ══ */
if ($aksi === 'hapus') {
    $id = (int) input('id');
    $stmt = $pdo->prepare('SELECT id FROM jadwal WHERE id = ?');
    $stmt->execute([$id]);
    if (!$stmt->fetch()) {
        set_flash('danger', 'Data jadwal tidak ditemukan.');
        redirect('jadwal/index.php');
    }

    // Cegah hapus jika sudah ada data presensi yang mengacu ke jadwal ini
    try {
        $stmtCek = $pdo->prepare('SELECT COUNT(*) FROM presensi WHERE jadwal_id = ?');
        $stmtCek->execute([$id]);
        if ((int) $stmtCek->fetchColumn() > 0) {
            set_flash('danger', 'Jadwal ini sudah memiliki riwayat presensi. Nonaktifkan jadwal ini alih-alih menghapusnya agar riwayat kehadiran tetap akurat.');
            redirect('jadwal/index.php');
        }
    } catch (Throwable $e) {
        // Abaikan jika tabel/kolom presensi.jadwal_id belum terpasang
    }

    $pdo->prepare('DELETE FROM jadwal WHERE id = ?')->execute([$id]);
    set_flash('success', 'Jadwal belajar berhasil dihapus.');
    redirect('jadwal/index.php');
}

abort(400, 'Aksi tidak dikenal.');
