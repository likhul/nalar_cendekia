<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('riwayat_akademik/index.php');
}
csrf_verify();
require_admin();

$aksi = input('aksi');
$pdo  = db();
$uid  = (int) ($currentUser['id'] ?? 0);

/* ══ 1. INPUT NILAI / EVALUASI AKADEMIK ══ */
if ($aksi === 'tambah') {
    $pendaftaranId = (int) input('pendaftaran_id');
    $mapelId       = (int) input('mata_pelajaran_id');
    $periodeRaw    = input('periode');
    $nilaiRaw      = input('nilai');
    $catatan       = trim(input('catatan')) ?: null;

    $back = 'riwayat_akademik/index.php' . ($periodeRaw !== '' ? '?periode=' . urlencode($periodeRaw) : '');

    if ($pendaftaranId <= 0 || $mapelId <= 0) {
        set_flash('danger', 'Siswa dan mata pelajaran wajib dipilih.');
        redirect($back);
    }

    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periodeRaw)) {
        set_flash('danger', 'Format bulan periode evaluasi tidak valid.');
        redirect($back);
    }
    $periode = $periodeRaw . '-01';

    if ($nilaiRaw === '' || !is_numeric($nilaiRaw)) {
        set_flash('danger', 'Nilai evaluasi harus berupa angka.');
        redirect($back);
    }
    $nilai = round((float) $nilaiRaw, 2);
    if ($nilai < 0 || $nilai > 100) {
        set_flash('danger', 'Skor nilai harus berada di antara 0 dan 100.');
        redirect($back);
    }

    // Ambil pelanggan_id dari pendaftaran
    $stmt = $pdo->prepare('
        SELECT d.pelanggan_id, pl.nama_siswa
        FROM pendaftaran d
        JOIN pelanggan pl ON pl.id = d.pelanggan_id
        JOIN pendaftaran_mapel pdm ON pdm.pendaftaran_id = d.id AND pdm.mata_pelajaran_id = ?
        WHERE d.id = ?
    ');
    $stmt->execute([$mapelId, $pendaftaranId]);
    $cek = $stmt->fetch();
    if (!$cek) {
        set_flash('danger', 'Mata pelajaran tidak sesuai dengan pendaftaran siswa yang dipilih.');
        redirect($back);
    }
    $pelangganId = (int) $cek['pelanggan_id'];

    try {
        $stmtIns = $pdo->prepare('
            INSERT INTO riwayat_akademik (pelanggan_id, pendaftaran_id, mata_pelajaran_id, periode, nilai, catatan, dicatat_oleh)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                nilai        = VALUES(nilai),
                catatan      = VALUES(catatan),
                dicatat_oleh = VALUES(dicatat_oleh)
        ');
        $stmtIns->execute([$pelangganId, $pendaftaranId, $mapelId, $periode, $nilai, $catatan, $uid ?: null]);

        set_flash('success', 'Nilai akademik untuk ' . e($cek['nama_siswa']) . ' (' . e(date('M Y', strtotime($periode))) . ') berhasil disimpan.');
        redirect('riwayat_akademik/index.php?periode=' . urlencode($periodeRaw));
    } catch (Throwable $ex) {
        error_log($ex->getMessage());
        set_flash('danger', 'Gagal menyimpan nilai evaluasi: ' . $ex->getMessage());
        redirect($back);
    }
}

/* ══ 2. EDIT NILAI / EVALUASI ══ */
if ($aksi === 'edit') {
    $id       = (int) input('id');
    $nilaiRaw = input('nilai');
    $catatan  = trim(input('catatan')) ?: null;

    $back = 'riwayat_akademik/index.php';

    if ($id <= 0) {
        set_flash('danger', 'ID data tidak valid.');
        redirect($back);
    }
    if ($nilaiRaw === '' || !is_numeric($nilaiRaw)) {
        set_flash('danger', 'Nilai evaluasi harus berupa angka.');
        redirect($back);
    }
    $nilai = round((float) $nilaiRaw, 2);
    if ($nilai < 0 || $nilai > 100) {
        set_flash('danger', 'Skor nilai harus berada di antara 0 dan 100.');
        redirect($back);
    }

    $stmt = $pdo->prepare('SELECT id, periode FROM riwayat_akademik WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        set_flash('danger', 'Data riwayat akademik tidak ditemukan.');
        redirect($back);
    }

    try {
        $pdo->prepare('
            UPDATE riwayat_akademik
            SET nilai = ?, catatan = ?, dicatat_oleh = ?
            WHERE id = ?
        ')->execute([$nilai, $catatan, $uid ?: null, $id]);

        $periodeMonth = date('Y-m', strtotime($row['periode']));
        set_flash('success', 'Nilai dan catatan evaluasi berhasil diperbarui.');
        redirect('riwayat_akademik/index.php?periode=' . urlencode($periodeMonth));
    } catch (Throwable $ex) {
        error_log($ex->getMessage());
        set_flash('danger', 'Gagal memperbarui data riwayat akademik.');
        redirect($back);
    }
}

/* ══ 3. HAPUS NILAI ══ */
if ($aksi === 'hapus') {
    $id = (int) input('id');
    $stmt = $pdo->prepare('SELECT id, periode FROM riwayat_akademik WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        set_flash('danger', 'Data nilai tidak ditemukan.');
        redirect('riwayat_akademik/index.php');
    }

    $pdo->prepare('DELETE FROM riwayat_akademik WHERE id = ?')->execute([$id]);
    $periodeMonth = date('Y-m', strtotime($row['periode']));
    set_flash('success', 'Data evaluasi nilai berhasil dihapus.');
    redirect('riwayat_akademik/index.php?periode=' . urlencode($periodeMonth));
}

abort(400, 'Aksi tidak dikenal.');
