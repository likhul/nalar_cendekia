<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/crm_queries.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('touchpoint/index.php');
}
csrf_verify();

$pdo = db();
$uid = (int) $currentUser['id'];
$qs = preg_match('/^[A-Za-z0-9=&_%.\-]*$/', input('kembali_qs')) ? input('kembali_qs') : '';
$back = 'touchpoint/index.php' . ($qs !== '' ? '?' . $qs : '');

function gagal(string $pesan, string $back): void
{
    set_flash('danger', $pesan);
    redirect($back);
}

if (input('aksi') !== 'tambah') {
    abort(400, 'Aksi tidak dikenal.');
}

$subjek = input('subjek');
$jenis = input('jenis');
$catatan = input('catatan');
$kategori = input('kategori');
$waktu = DateTime::createFromFormat('Y-m-d\TH:i', input('tanggal'));

if (!in_array($subjek, ['siswa', 'calon'], true)) gagal('Pilih jenis pelanggan: siswa atau calon siswa.', $back);
if (!in_array($jenis, JENIS_INTERAKSI, true)) gagal('Jenis interaksi tidak valid.', $back);
if (!$waktu || $waktu->format('Y-m-d\TH:i') !== input('tanggal') || $waktu > new DateTime('+1 minute')) gagal('Tanggal dan jam tidak valid atau melewati waktu sekarang.', $back);
$minCatatan = $jenis === 'Keluhan' ? 5 : 3;
if (mb_strlen($catatan, 'UTF-8') < $minCatatan || mb_strlen($catatan, 'UTF-8') > 1000) gagal('Catatan wajib diisi (' . $minCatatan . '-1000 karakter).', $back);

$pelangganId = null;
$calonId = null;
if ($subjek === 'siswa') {
    $stmt = $pdo->prepare('SELECT id, nama_siswa FROM pelanggan WHERE id = ?');
    $stmt->execute([(int) input('pelanggan_id')]);
    $s = $stmt->fetch();
    if (!$s) gagal('Siswa tidak ditemukan.', $back);
    $pelangganId = (int) $s['id'];
} else {
    $stmt = $pdo->prepare("SELECT id, nama_siswa FROM calon_pelanggan WHERE id = ? AND status <> 'Berhasil Mendaftar'");
    $stmt->execute([(int) input('calon_id')]);
    $s = $stmt->fetch();
    if (!$s) gagal('Calon siswa tidak ditemukan atau sudah menjadi siswa. Pilih dari daftar siswa.', $back);
    $calonId = (int) $s['id'];
}

$buatKeluhan = $jenis === 'Keluhan' && $subjek === 'siswa';
if ($buatKeluhan && !in_array($kategori, KATEGORI_KELUHAN, true)) gagal('Pilih kategori keluhan.', $back);

try {
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO interaksi (pelanggan_id, calon_id, tanggal, jenis, catatan, dicatat_oleh) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$pelangganId, $calonId, $waktu->format('Y-m-d H:i:s'), $jenis, $catatan, $uid]);
    if ($buatKeluhan) {
        buat_keluhan($pdo, $pelangganId, $waktu->format('Y-m-d'), $kategori, $catatan, $uid, false);
    }
    $pdo->commit();
} catch (PDOException $ex) {
    $pdo->rollBack();
    error_log($ex->getMessage());
    gagal('Interaksi gagal disimpan. Silakan coba lagi.', $back);
}
set_flash('success', 'Interaksi dengan ' . $s['nama_siswa'] . ' tercatat' . ($buatKeluhan ? ' dan keluhan dibuat di menu Layanan.' : '.'));
redirect($back);