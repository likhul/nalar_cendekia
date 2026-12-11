<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('jenjang_pendidikan/index.php');
}
csrf_verify();
require_admin();

$aksi = input('aksi');
$pdo  = db();
$back = 'jenjang_pendidikan/index.php';

/* ── Helper validasi ── */
function validasi_jenjang(bool $edit): array
{
    $d = [
        'kode'   => strtoupper(trim(input('kode'))),
        'nama'   => trim(input('nama')),
        'urutan' => (int) input('urutan'),
    ];
    $e = [];
    if ($d['kode'] === '' || mb_strlen($d['kode'], 'UTF-8') > 10) {
        $e['kode'] = 'Kode wajib diisi, maksimal 10 karakter.';
    }
    if (mb_strlen($d['nama'], 'UTF-8') < 2 || mb_strlen($d['nama'], 'UTF-8') > 60) {
        $e['nama'] = 'Nama wajib diisi, 2–60 karakter.';
    }
    if ($d['urutan'] < 1 || $d['urutan'] > 99) {
        $e['urutan'] = 'Urutan harus antara 1 dan 99.';
    }
    return [$d, $e];
}

/* ══ TAMBAH ══ */
if ($aksi === 'tambah') {
    [$d, $e] = validasi_jenjang(false);
    if ($e) {
        set_flash('danger', implode(' ', $e));
        redirect($back);
    }
    // Cek duplikat kode
    $cek = $pdo->prepare('SELECT COUNT(*) FROM jenjang_pendidikan WHERE kode = ?');
    $cek->execute([$d['kode']]);
    if ((int) $cek->fetchColumn() > 0) {
        set_flash('danger', 'Kode jenjang "' . $d['kode'] . '" sudah digunakan.');
        redirect($back);
    }
    $pdo->prepare('INSERT INTO jenjang_pendidikan (kode, nama, urutan) VALUES (?, ?, ?)')
        ->execute([$d['kode'], $d['nama'], $d['urutan']]);
    set_flash('success', 'Jenjang "' . $d['nama'] . '" berhasil ditambahkan.');
    redirect($back);
}

/* ══ EDIT ══ */
if ($aksi === 'edit') {
    $id = (int) input('id');
    $lama = $pdo->prepare('SELECT kode FROM jenjang_pendidikan WHERE id = ?');
    $lama->execute([$id]);
    $row = $lama->fetch();
    if (!$row) {
        set_flash('danger', 'Jenjang tidak ditemukan.');
        redirect($back);
    }
    [$d, $e] = validasi_jenjang(true);
    if ($e) {
        set_flash('danger', implode(' ', $e));
        redirect($back);
    }
    // Cek duplikat kode (selain dirinya sendiri)
    if ($d['kode'] !== $row['kode']) {
        $cek = $pdo->prepare('SELECT COUNT(*) FROM jenjang_pendidikan WHERE kode = ? AND id <> ?');
        $cek->execute([$d['kode'], $id]);
        if ((int) $cek->fetchColumn() > 0) {
            set_flash('danger', 'Kode jenjang "' . $d['kode'] . '" sudah digunakan.');
            redirect($back);
        }
    }
    $pdo->prepare('UPDATE jenjang_pendidikan SET kode = ?, nama = ?, urutan = ? WHERE id = ?')
        ->execute([$d['kode'], $d['nama'], $d['urutan'], $id]);
    set_flash('success', 'Jenjang berhasil diperbarui.');
    redirect($back);
}

/* ══ HAPUS ══ */
if ($aksi === 'hapus') {
    $id = (int) input('id');
    $row = $pdo->prepare('SELECT nama FROM jenjang_pendidikan WHERE id = ?');
    $row->execute([$id]);
    $j = $row->fetch();
    if (!$j) {
        set_flash('danger', 'Jenjang tidak ditemukan.');
        redirect($back);
    }
    // Cegah hapus jika masih ada paket atau mata pelajaran
    $pakai = $pdo->prepare('
        SELECT (SELECT COUNT(*) FROM paket_bimbel    WHERE jenjang_id = ?)
             + (SELECT COUNT(*) FROM mata_pelajaran  WHERE jenjang_id = ?)
    ');
    $pakai->execute([$id, $id]);
    if ((int) $pakai->fetchColumn() > 0) {
        set_flash('danger', 'Jenjang "' . $j['nama'] . '" tidak dapat dihapus karena masih ada paket bimbel atau mata pelajaran yang menggunakannya.');
        redirect($back);
    }
    $pdo->prepare('DELETE FROM jenjang_pendidikan WHERE id = ?')->execute([$id]);
    set_flash('success', 'Jenjang "' . $j['nama'] . '" berhasil dihapus.');
    redirect($back);
}

abort(400, 'Aksi tidak dikenal.');
