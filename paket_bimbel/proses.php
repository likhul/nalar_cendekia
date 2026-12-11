<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('paket_bimbel/index.php');
}
csrf_verify();
require_admin();

$aksi = input('aksi');
$pdo  = db();

/* ── Helper: validasi paket ── */
function validasi_paket(): array
{
    $d = [
        'jenjang_id'  => (int) input('jenjang_id'),
        'nama_paket'  => trim(input('nama_paket')),
        'harga_paket' => max(0, (int) input('harga_paket')),
        'deskripsi'   => trim(input('deskripsi')),
        'aktif'       => input('aktif') === '1' ? 1 : 0,
    ];
    $e = [];
    if ($d['jenjang_id'] <= 0) {
        $e['jenjang_id'] = 'Pilih jenjang pendidikan.';
    } else {
        $j = db()->prepare('SELECT kode FROM jenjang_pendidikan WHERE id = ?');
        $j->execute([$d['jenjang_id']]);
        $row = $j->fetch();
        if (!$row) {
            $e['jenjang_id'] = 'Jenjang tidak ditemukan.';
        } else {
            $d['jenjang'] = $row['kode']; // simpan kode VARCHAR untuk kompatibilitas kode lama
        }
    }
    if (mb_strlen($d['nama_paket'], 'UTF-8') < 3 || mb_strlen($d['nama_paket'], 'UTF-8') > 100) {
        $e['nama_paket'] = 'Nama paket wajib diisi, 3–100 karakter.';
    }
    if (mb_strlen($d['deskripsi'], 'UTF-8') > 500) {
        $e['deskripsi'] = 'Deskripsi maksimal 500 karakter.';
    }
    return [$d, $e];
}

/* ══ TAMBAH PAKET ══ */
if ($aksi === 'tambah') {
    [$d, $e] = validasi_paket();
    if ($e) {
        set_flash('danger', implode(' ', $e));
        redirect('paket_bimbel/index.php');
    }
    // Cek duplikat nama dalam jenjang yang sama
    $cek = $pdo->prepare('SELECT COUNT(*) FROM paket_bimbel WHERE jenjang_id = ? AND nama_paket = ?');
    $cek->execute([$d['jenjang_id'], $d['nama_paket']]);
    if ((int) $cek->fetchColumn() > 0) {
        set_flash('danger', 'Paket "' . $d['nama_paket'] . '" sudah ada pada jenjang yang dipilih.');
        redirect('paket_bimbel/index.php');
    }
    $pdo->prepare('INSERT INTO paket_bimbel (jenjang_id, jenjang, nama_paket, harga_paket, deskripsi, aktif) VALUES (?, ?, ?, ?, ?, 1)')
        ->execute([$d['jenjang_id'], $d['jenjang'], $d['nama_paket'], $d['harga_paket'], $d['deskripsi'] ?: null]);
    $newId = (int) $pdo->lastInsertId();
    set_flash('success', 'Paket "' . $d['nama_paket'] . '" berhasil ditambahkan. Tambahkan mata pelajaran yang tercakup.');
    redirect('paket_bimbel/detail.php?id=' . $newId);
}

/* ══ EDIT PAKET ══ */
if ($aksi === 'edit') {
    $id = (int) input('id');
    $lama = $pdo->prepare('SELECT nama_paket FROM paket_bimbel WHERE id = ?');
    $lama->execute([$id]);
    if (!$lama->fetch()) {
        set_flash('danger', 'Paket tidak ditemukan.');
        redirect('paket_bimbel/index.php');
    }
    [$d, $e] = validasi_paket();
    if ($e) {
        set_flash('danger', implode(' ', $e));
        redirect('paket_bimbel/detail.php?id=' . $id);
    }
    // Cek duplikat nama (selain dirinya)
    $cek = $pdo->prepare('SELECT COUNT(*) FROM paket_bimbel WHERE jenjang_id = ? AND nama_paket = ? AND id <> ?');
    $cek->execute([$d['jenjang_id'], $d['nama_paket'], $id]);
    if ((int) $cek->fetchColumn() > 0) {
        set_flash('danger', 'Paket "' . $d['nama_paket'] . '" sudah ada pada jenjang yang dipilih.');
        redirect('paket_bimbel/detail.php?id=' . $id);
    }
    // Update — juga perbarui jenjang VARCHAR agar kode lama tetap benar
    $pdo->prepare('UPDATE paket_bimbel SET jenjang_id=?, jenjang=?, nama_paket=?, harga_paket=?, deskripsi=?, aktif=? WHERE id=?')
        ->execute([$d['jenjang_id'], $d['jenjang'], $d['nama_paket'], $d['harga_paket'], $d['deskripsi'] ?: null, $d['aktif'], $id]);
    set_flash('success', 'Paket berhasil diperbarui.');
    redirect('paket_bimbel/detail.php?id=' . $id);
}

/* ══ HAPUS PAKET ══ */
if ($aksi === 'hapus') {
    $id = (int) input('id');
    $row = $pdo->prepare('SELECT nama_paket FROM paket_bimbel WHERE id = ?');
    $row->execute([$id]);
    $p = $row->fetch();
    if (!$p) {
        set_flash('danger', 'Paket tidak ditemukan.');
        redirect('paket_bimbel/index.php');
    }
    // Cegah hapus jika ada siswa atau pendaftaran aktif
    $pakai = $pdo->prepare('
        SELECT (SELECT COUNT(*) FROM pelanggan   WHERE program_id = ?)
             + (SELECT COUNT(*) FROM pendaftaran WHERE paket_id   = ?)
    ');
    $pakai->execute([$id, $id]);
    if ((int) $pakai->fetchColumn() > 0) {
        set_flash('danger', 'Paket "' . $p['nama_paket'] . '" tidak dapat dihapus karena masih dipakai oleh siswa atau pendaftaran.');
        redirect('paket_bimbel/index.php');
    }
    // paket_mapel terhapus otomatis via ON DELETE CASCADE
    $pdo->prepare('DELETE FROM paket_bimbel WHERE id = ?')->execute([$id]);
    set_flash('success', 'Paket "' . $p['nama_paket'] . '" berhasil dihapus.');
    redirect('paket_bimbel/index.php');
}

/* ══ TAMBAH MAPEL KE PAKET ══ */
if ($aksi === 'tambah_mapel') {
    $paketId  = (int) input('paket_id');
    $mapelIds = $_POST['mapel_ids'] ?? [];

    // Validasi paket ada
    $cekP = $pdo->prepare('SELECT jenjang_id, nama_paket FROM paket_bimbel WHERE id = ?');
    $cekP->execute([$paketId]);
    $p = $cekP->fetch();
    if (!$p) {
        set_flash('danger', 'Paket tidak ditemukan.');
        redirect('paket_bimbel/index.php');
    }
    if (empty($mapelIds)) {
        set_flash('warning', 'Pilih minimal satu mata pelajaran.');
        redirect('paket_bimbel/detail.php?id=' . $paketId);
    }

    $ditambah = 0;
    $ins = $pdo->prepare('INSERT IGNORE INTO paket_mapel (paket_id, mata_pelajaran_id) VALUES (?, ?)');
    foreach ($mapelIds as $mid) {
        $mid = (int) $mid;
        if ($mid <= 0) continue;
        // Pastikan mapel sesuai jenjang paket
        $cekM = $pdo->prepare('SELECT COUNT(*) FROM mata_pelajaran WHERE id = ? AND jenjang_id = ?');
        $cekM->execute([$mid, (int) $p['jenjang_id']]);
        if ((int) $cekM->fetchColumn() === 0) continue;
        $ins->execute([$paketId, $mid]);
        $ditambah += $ins->rowCount();
    }
    set_flash(
        $ditambah > 0 ? 'success' : 'warning',
        $ditambah > 0 ? $ditambah . ' mata pelajaran berhasil ditambahkan ke paket.' : 'Tidak ada mata pelajaran baru yang ditambahkan.'
    );
    redirect('paket_bimbel/detail.php?id=' . $paketId);
}

/* ══ HAPUS MAPEL DARI PAKET ══ */
if ($aksi === 'hapus_mapel') {
    $paketId = (int) input('paket_id');
    $mapelId = (int) input('mapel_id');

    // Pastikan paket ada
    $cekP = $pdo->prepare('SELECT nama_paket FROM paket_bimbel WHERE id = ?');
    $cekP->execute([$paketId]);
    if (!$cekP->fetch()) {
        set_flash('danger', 'Paket tidak ditemukan.');
        redirect('paket_bimbel/index.php');
    }
    $pdo->prepare('DELETE FROM paket_mapel WHERE paket_id = ? AND mata_pelajaran_id = ?')
        ->execute([$paketId, $mapelId]);
    set_flash('success', 'Mata pelajaran berhasil dilepas dari paket.');
    redirect('paket_bimbel/detail.php?id=' . $paketId);
}

abort(400, 'Aksi tidak dikenal.');
