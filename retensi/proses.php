<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/crm_queries.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('retensi/index.php');
}
csrf_verify();

$aksi = input('aksi');
$pdo = db();
$uid = (int) $currentUser['id'];
$qs = preg_match('/^[A-Za-z0-9=&_%.\-]*$/', input('kembali_qs')) ? input('kembali_qs') : '';
$back = 'retensi/index.php' . ($qs !== '' ? '?' . $qs : '');

$stmt = $pdo->prepare('SELECT id, nama_siswa, status FROM pelanggan WHERE id = ?');
$stmt->execute([(int) input('pelanggan_id')]);
$s = $stmt->fetch();
if (!$s) {
    set_flash('danger', 'Siswa tidak ditemukan.');
    redirect($back);
}

if ($aksi === 'tindak_lanjut') {
    $jenis = input('jenis');
    $catatan = input('catatan');
    if (!in_array($jenis, ['WhatsApp', 'Telepon', 'Langsung', 'Media Sosial', 'Pertanyaan'], true) || mb_strlen($catatan, 'UTF-8') < 3 || mb_strlen($catatan, 'UTF-8') > 1000) {
        set_flash('danger', 'Pilih cara menghubungi dan isi catatan (3-1000 karakter).');
        redirect($back);
    }
    $pdo->prepare('INSERT INTO interaksi (pelanggan_id, tanggal, jenis, catatan, dicatat_oleh) VALUES (?, NOW(), ?, ?, ?)')->execute([$s['id'], $jenis, $catatan, $uid]);
    set_flash('success', 'Tindak lanjut untuk ' . $s['nama_siswa'] . ' tercatat.');
    redirect($back);
}

if ($aksi === 'berhenti') {
    $alasan = input('alasan_berhenti');
    $catatan = input('catatan');
    if (!in_array($alasan, ALASAN_BERHENTI, true) || mb_strlen($catatan, 'UTF-8') > 500) {
        set_flash('danger', 'Alasan atau catatan tidak valid.');
        redirect($back);
    }
    if ($s['status'] !== 'aktif') {
        set_flash('warning', $s['nama_siswa'] . ' sudah berstatus tidak aktif.');
        redirect($back);
    }
    try {
        $pdo->beginTransaction();
        set_status_siswa($pdo, (int) $s['id'], 'tidak_aktif', $uid, $alasan, $catatan ?: null);
        $pdo->commit();
    } catch (PDOException $ex) {
        $pdo->rollBack();
        error_log($ex->getMessage());
        set_flash('danger', 'Gagal menyimpan. Silakan coba lagi.');
        redirect($back);
    }
    set_flash('success', $s['nama_siswa'] . ' dinyatakan berhenti dan masuk daftar Winback.');
    redirect($back);
}

abort(400, 'Aksi tidak dikenal.');