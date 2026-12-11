<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/crm_queries.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('winback/index.php');
}
csrf_verify();

$aksi = input('aksi');
$pdo = db();
$uid = (int) $currentUser['id'];
$id = (int) input('id');
$back = 'winback/detail.php?id=' . $id;

$stmt = $pdo->prepare('SELECT w.*, p.nama_siswa, p.status AS siswa_status FROM winback w JOIN pelanggan p ON p.id = w.pelanggan_id WHERE w.id = ?');
$stmt->execute([$id]);
$w = $stmt->fetch();
if (!$w) {
    set_flash('danger', 'Data winback tidak ditemukan.');
    redirect('winback/index.php');
}
if ($w['status_tindak_lanjut'] === 'Kembali Aktif') {
    set_flash('warning', 'Siswa ini sudah kembali aktif, catatan winback hanya untuk riwayat.');
    redirect($back);
}

if ($aksi === 'update') {
    $alasan = input('alasan_berhenti');
    $status = input('status_tindak_lanjut');
    $catatan = input('catatan');
    if (!in_array($alasan, ALASAN_BERHENTI, true) || !in_array($status, ['Belum Dihubungi', 'Sudah Dihubungi', 'Tidak Berminat'], true) || mb_strlen($catatan, 'UTF-8') > 1000) {
        set_flash('danger', 'Data tidak valid. Periksa alasan, status, dan panjang catatan (maks. 1000 karakter).');
        redirect($back);
    }
    $pdo->prepare('UPDATE winback SET alasan_berhenti = ?, status_tindak_lanjut = ?, catatan = ?, ditangani_oleh = ? WHERE id = ?')
        ->execute([$alasan, $status, $catatan ?: null, $uid, $id]);
    set_flash('success', 'Tindak lanjut winback diperbarui.');
    redirect($back);
}

if ($aksi === 'komunikasi') {
    $jenis = input('jenis');
    $catatan = input('catatan');
    if (!in_array($jenis, ['WhatsApp', 'Telepon', 'Langsung', 'Media Sosial', 'Pertanyaan'], true) || mb_strlen($catatan, 'UTF-8') < 3 || mb_strlen($catatan, 'UTF-8') > 1000) {
        set_flash('danger', 'Pilih jenis komunikasi dan isi catatan (3-1000 karakter).');
        redirect($back);
    }
    try {
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO interaksi (pelanggan_id, tanggal, jenis, catatan, dicatat_oleh) VALUES (?, NOW(), ?, ?, ?)')->execute([(int) $w['pelanggan_id'], $jenis, $catatan, $uid]);
        $pdo->prepare("UPDATE winback SET status_tindak_lanjut = 'Sudah Dihubungi', ditangani_oleh = ? WHERE id = ? AND status_tindak_lanjut = 'Belum Dihubungi'")->execute([$uid, $id]);
        $pdo->commit();
    } catch (PDOException $ex) {
        $pdo->rollBack();
        error_log($ex->getMessage());
        set_flash('danger', 'Gagal menyimpan. Silakan coba lagi.');
        redirect($back);
    }
    set_flash('success', 'Komunikasi tercatat.');
    redirect($back);
}

if ($aksi === 'aktifkan') {
    if ($w['siswa_status'] !== 'tidak_aktif') {
        set_flash('warning', $w['nama_siswa'] . ' sudah berstatus aktif.');
        redirect($back);
    }
    try {
        $pdo->beginTransaction();
        set_status_siswa($pdo, (int) $w['pelanggan_id'], 'aktif', $uid);
        $pdo->commit();
    } catch (PDOException $ex) {
        $pdo->rollBack();
        error_log($ex->getMessage());
        set_flash('danger', 'Gagal mengaktifkan siswa. Silakan coba lagi.');
        redirect($back);
    }
    set_flash('success', $w['nama_siswa'] . ' kembali aktif. Selamat datang kembali!');
    redirect($back);
}

abort(400, 'Aksi tidak dikenal.');