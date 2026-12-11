<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/crm_queries.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('layanan/index.php');
}
csrf_verify();

$pdo = db();
$uid = (int) $currentUser['id'];
$qs = preg_match('/^[A-Za-z0-9=&_%.\-]*$/', input('kembali_qs')) ? input('kembali_qs') : '';
$back = 'layanan/index.php' . ($qs !== '' ? '?' . $qs : '');
$aksi = input('aksi');

function gagal(string $pesan, string $back): void
{
    set_flash('danger', $pesan);
    redirect($back);
}
function valid_tanggal(string $s): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $s);
    return $d !== false && $d->format('Y-m-d') === $s && $s <= date('Y-m-d');
}

if ($aksi === 'tambah') {
    $tgl = input('tanggal');
    $kategori = input('kategori');
    $deskripsi = input('deskripsi');
    $stmt = $pdo->prepare('SELECT id, nama_siswa FROM pelanggan WHERE id = ?');
    $stmt->execute([(int) input('pelanggan_id')]);
    $s = $stmt->fetch();
    if (!$s) gagal('Siswa tidak ditemukan.', $back);
    if (!valid_tanggal($tgl)) gagal('Tanggal tidak valid atau melewati hari ini.', $back);
    if (!in_array($kategori, KATEGORI_KELUHAN, true)) gagal('Pilih kategori keluhan.', $back);
    if (mb_strlen($deskripsi, 'UTF-8') < 5 || mb_strlen($deskripsi, 'UTF-8') > 2000) gagal('Deskripsi wajib diisi (5-2000 karakter).', $back);
    try {
        $pdo->beginTransaction();
        buat_keluhan($pdo, (int) $s['id'], $tgl, $kategori, $deskripsi, $uid);
        $pdo->commit();
    } catch (PDOException $ex) {
        $pdo->rollBack();
        error_log($ex->getMessage());
        gagal('Keluhan gagal disimpan. Silakan coba lagi.', $back);
    }
    set_flash('success', 'Keluhan ' . $s['nama_siswa'] . ' tercatat dengan status Baru.');
    redirect($back);
}

if ($aksi === 'tangani') {
    $status = input('status');
    $tl = input('tindak_lanjut');
    $stmt = $pdo->prepare('SELECT status FROM keluhan WHERE id = ?');
    $stmt->execute([(int) input('id')]);
    $lama = $stmt->fetchColumn();
    if ($lama === false) gagal('Keluhan tidak ditemukan.', $back);
    if (!in_array($status, ['Baru', 'Diproses', 'Selesai'], true)) gagal('Status tidak valid.', $back);
    if (mb_strlen($tl, 'UTF-8') > 2000) gagal('Catatan tindak lanjut maksimal 2000 karakter.', $back);
    if ($status === 'Selesai' && mb_strlen($tl, 'UTF-8') < 3) gagal('Isi catatan tindak lanjut sebelum menandai selesai.', $back);
    if ($lama === 'Selesai' && $status !== 'Selesai' && !is_admin()) gagal('Hanya admin yang dapat membuka kembali keluhan yang sudah selesai.', $back);
    $pdo->prepare('UPDATE keluhan SET status = ?, tindak_lanjut = ?, ditangani_oleh = ? WHERE id = ?')->execute([$status, $tl ?: null, $uid, (int) input('id')]);
    set_flash('success', 'Keluhan diperbarui menjadi ' . $status . '.');
    redirect($back);
}

abort(400, 'Aksi tidak dikenal.');