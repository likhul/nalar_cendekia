<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('materi/index.php');
}
csrf_verify();
require_admin();

$aksi = input('aksi');
$pdo  = db();

// Self-healing migration jika tabel materi_belajar belum siap
try {
    $pdo->query("SELECT 1 FROM materi_belajar LIMIT 1");
} catch (Throwable $e) {
    @include_once __DIR__ . '/../database/migrate.php';
}

if ($aksi === 'tambah') {
    $mapelId   = (int) input('mata_pelajaran_id');
    $jenjangId = (int) input('jenjang_id');
    $judul     = trim(input('judul'));
    $deskripsi = trim(input('deskripsi')) ?: null;
    $tipe      = input('tipe') ?: 'drive';
    $urlFile   = trim(input('url_file'));

    if ($mapelId <= 0 || $jenjangId <= 0 || $judul === '' || $urlFile === '') {
        set_flash('danger', 'Judul materi, mata pelajaran, jenjang, dan tautan/file wajib diisi.');
        redirect('materi/index.php');
    }

    if (!in_array($tipe, ['pdf', 'drive', 'link'], true)) {
        $tipe = 'drive';
    }

    $stmt = $pdo->prepare('
        INSERT INTO materi_belajar (mata_pelajaran_id, jenjang_id, judul, deskripsi, tipe, url_file, diunduh)
        VALUES (?, ?, ?, ?, ?, ?, 0)
    ');
    $stmt->execute([$mapelId, $jenjangId, $judul, $deskripsi, $tipe, $urlFile]);

    set_flash('success', 'Modul materi "' . e($judul) . '" berhasil ditambahkan.');
    redirect('materi/index.php');
}

if ($aksi === 'edit') {
    $id        = (int) input('id');
    $mapelId   = (int) input('mata_pelajaran_id');
    $jenjangId = (int) input('jenjang_id');
    $judul     = trim(input('judul'));
    $deskripsi = trim(input('deskripsi')) ?: null;
    $tipe      = input('tipe') ?: 'drive';
    $urlFile   = trim(input('url_file'));

    if ($id <= 0 || $mapelId <= 0 || $jenjangId <= 0 || $judul === '' || $urlFile === '') {
        set_flash('danger', 'Data materi tidak lengkap.');
        redirect('materi/index.php');
    }

    $stmt = $pdo->prepare('
        UPDATE materi_belajar
        SET mata_pelajaran_id = ?, jenjang_id = ?, judul = ?, deskripsi = ?, tipe = ?, url_file = ?
        WHERE id = ?
    ');
    $stmt->execute([$mapelId, $jenjangId, $judul, $deskripsi, $tipe, $urlFile, $id]);

    set_flash('success', 'Modul materi berhasil diperbarui.');
    redirect('materi/index.php');
}

if ($aksi === 'hapus') {
    $id = (int) input('id');
    $pdo->prepare('DELETE FROM materi_belajar WHERE id = ?')->execute([$id]);
    set_flash('success', 'Modul materi berhasil dihapus.');
    redirect('materi/index.php');
}

abort(400, 'Aksi tidak dikenal.');
