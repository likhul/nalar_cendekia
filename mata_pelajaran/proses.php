<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('mata_pelajaran/index.php');
}
csrf_verify();
require_admin();

$aksi = input('aksi');
$pdo  = db();

/* ── Validasi ── */
function validasi_mapel(): array
{
    $d = [
        'jenjang_id'     => (int) input('jenjang_id'),
        'nama'           => trim(input('nama')),
        'biaya_tambahan' => max(0, (int) input('biaya_tambahan')),
        'urutan'         => min(99, max(0, (int) input('urutan'))),
        'aktif'          => input('aktif') === '1' ? 1 : 0,
    ];
    $e = [];
    if ($d['jenjang_id'] <= 0) {
        $e['jenjang_id'] = 'Pilih jenjang pendidikan.';
    } else {
        $cek = db()->prepare('SELECT COUNT(*) FROM jenjang_pendidikan WHERE id = ?');
        $cek->execute([$d['jenjang_id']]);
        if ((int) $cek->fetchColumn() === 0) $e['jenjang_id'] = 'Jenjang tidak ditemukan.';
    }
    if (mb_strlen($d['nama'], 'UTF-8') < 2 || mb_strlen($d['nama'], 'UTF-8') > 100) {
        $e['nama'] = 'Nama wajib diisi, 2–100 karakter.';
    }
    return [$d, $e];
}

$back = 'mata_pelajaran/index.php';

/* ══ TAMBAH ══ */
if ($aksi === 'tambah') {
    [$d, $e] = validasi_mapel();
    if ($e) {
        set_flash('danger', implode(' ', $e));
        redirect($back);
    }
    // Cek duplikat nama dalam jenjang yang sama
    $cek = $pdo->prepare('SELECT COUNT(*) FROM mata_pelajaran WHERE jenjang_id = ? AND nama = ?');
    $cek->execute([$d['jenjang_id'], $d['nama']]);
    if ((int) $cek->fetchColumn() > 0) {
        set_flash('danger', 'Mata pelajaran "' . $d['nama'] . '" sudah ada pada jenjang yang dipilih.');
        redirect($back);
    }
    $pdo->prepare('INSERT INTO mata_pelajaran (jenjang_id, nama, biaya_tambahan, urutan, aktif) VALUES (?, ?, ?, ?, 1)')
        ->execute([$d['jenjang_id'], $d['nama'], $d['biaya_tambahan'], $d['urutan']]);
    set_flash('success', 'Mata pelajaran "' . $d['nama'] . '" berhasil ditambahkan.');
    redirect($back . '?jenjang=' . $d['jenjang_id']);
}

/* ══ EDIT ══ */
if ($aksi === 'edit') {
    $id = (int) input('id');
    $lama = $pdo->prepare('SELECT jenjang_id, nama, biaya_tambahan FROM mata_pelajaran WHERE id = ?');
    $lama->execute([$id]);
    $row = $lama->fetch();
    if (!$row) {
        set_flash('danger', 'Mata pelajaran tidak ditemukan.');
        redirect($back);
    }

    [$d, $e] = validasi_mapel();
    if ($e) {
        set_flash('danger', implode(' ', $e));
        redirect($back);
    }

    // Cek duplikat nama (selain dirinya)
    $cek = $pdo->prepare('SELECT COUNT(*) FROM mata_pelajaran WHERE jenjang_id = ? AND nama = ? AND id <> ?');
    $cek->execute([$d['jenjang_id'], $d['nama'], $id]);
    if ((int) $cek->fetchColumn() > 0) {
        set_flash('danger', 'Mata pelajaran "' . $d['nama'] . '" sudah ada pada jenjang yang dipilih.');
        redirect($back);
    }

    // Jika biaya berubah, perbarui juga snapshot yang belum ada pendaftaran aktif
    // (snapshot di pendaftaran_mapel yang sudah ada TIDAK diubah — harga riwayat terlindungi)
    $pdo->prepare('UPDATE mata_pelajaran SET jenjang_id = ?, nama = ?, biaya_tambahan = ?, urutan = ?, aktif = ? WHERE id = ?')
        ->execute([$d['jenjang_id'], $d['nama'], $d['biaya_tambahan'], $d['urutan'], $d['aktif'], $id]);

    set_flash('success', 'Mata pelajaran berhasil diperbarui.');
    redirect($back . '?jenjang=' . $d['jenjang_id']);
}

/* ══ HAPUS ══ */
if ($aksi === 'hapus') {
    $id = (int) input('id');
    $row = $pdo->prepare('SELECT nama FROM mata_pelajaran WHERE id = ?');
    $row->execute([$id]);
    $mp = $row->fetch();
    if (!$mp) {
        set_flash('danger', 'Mata pelajaran tidak ditemukan.');
        redirect($back);
    }
    // Cegah hapus jika dipakai di paket atau pendaftaran
    $pakai = $pdo->prepare('
        SELECT (SELECT COUNT(*) FROM paket_mapel        WHERE mata_pelajaran_id = ?)
             + (SELECT COUNT(*) FROM pendaftaran_mapel  WHERE mata_pelajaran_id = ?)
             + (SELECT COUNT(*) FROM jadwal             WHERE mata_pelajaran_id = ?)
             + (SELECT COUNT(*) FROM riwayat_akademik   WHERE mata_pelajaran_id = ?)
    ');
    $pakai->execute([$id, $id, $id, $id]);
    if ((int) $pakai->fetchColumn() > 0) {
        set_flash('danger', 'Mata pelajaran "' . $mp['nama'] . '" tidak dapat dihapus karena sudah dipakai di paket, pendaftaran, jadwal, atau riwayat akademik.');
        redirect($back);
    }
    $pdo->prepare('DELETE FROM mata_pelajaran WHERE id = ?')->execute([$id]);
    set_flash('success', 'Mata pelajaran "' . $mp['nama'] . '" berhasil dihapus.');
    redirect($back);
}

abort(400, 'Aksi tidak dikenal.');
