<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/form_helpers.php';
require_once __DIR__ . '/../includes/poin_functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('nalar_poin/index.php');
}
csrf_verify();

$aksi = input('aksi');
$pdo = db();
$uid = (int) $currentUser['id'];

/** Mengambil member aktif atau mengembalikan pesan error. */
function member_aktif(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT m.id, m.saldo_poin, m.status, m.nomor_member, p.nama_siswa FROM membership m JOIN pelanggan p ON p.id = m.pelanggan_id WHERE m.id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: [];
}

if ($aksi === 'tukar' || $aksi === 'penyesuaian') {
    if ($aksi === 'penyesuaian') require_admin();
    $memberId = (int) input('membership_id');
    $jumlah = input('jumlah');
    $ket = input('keterangan');
    $e = [];
    $m = member_aktif($pdo, $memberId);
    if (!$m) $e['membership_id'] = 'Member tidak ditemukan.';
    elseif ($m['status'] !== 'aktif') $e['membership_id'] = 'Membership nonaktif, poin tidak dapat diproses.';
    if (!preg_match('/^-?[1-9][0-9]{0,5}$/', $jumlah) || ($aksi === 'tukar' && (int) $jumlah < 1)) $e['jumlah'] = $aksi === 'tukar' ? 'Jumlah poin harus bilangan bulat positif.' : 'Jumlah poin harus bilangan bulat, boleh negatif, bukan nol.';
    if (mb_strlen($ket, 'UTF-8') < 3 || mb_strlen($ket, 'UTF-8') > 255) $e['keterangan'] = 'Keterangan wajib diisi (3-255 karakter).';
    $n = (int) $jumlah;
    if (!$e && $aksi === 'tukar' && $n > (int) $m['saldo_poin']) $e['jumlah'] = 'Saldo poin hanya ' . (int) $m['saldo_poin'] . '.';
    if (!$e && $aksi === 'penyesuaian' && (int) $m['saldo_poin'] + $n < 0) $e['jumlah'] = 'Pengurangan melebihi saldo poin (' . (int) $m['saldo_poin'] . ').';
    if ($e) { set_form_state($e, ['membership_id' => (string) $memberId, 'jumlah' => $jumlah, 'keterangan' => $ket, 'form' => $aksi]); redirect('nalar_poin/tukar_poin.php'); }

    try {
        $pdo->beginTransaction();
        $jenis = $aksi === 'tukar' ? 'tukar' : 'penyesuaian';
        catat_poin($pdo, $memberId, $jenis, $aksi === 'tukar' ? -$n : $n, ['keterangan' => $ket, 'user_id' => $uid]);
        $pdo->commit();
    } catch (RuntimeException | PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        set_flash('danger', $ex instanceof RuntimeException ? $ex->getMessage() : 'Transaksi poin gagal. Silakan coba lagi.');
        if ($ex instanceof PDOException) error_log($ex->getMessage());
        redirect('nalar_poin/tukar_poin.php');
    }
    set_flash('success', $aksi === 'tukar' ? $m['nama_siswa'] . ' menukar ' . $n . ' poin.' : 'Penyesuaian ' . ($n > 0 ? '+' : '') . $n . ' poin untuk ' . $m['nama_siswa'] . ' tersimpan.');
    redirect('nalar_poin/riwayat.php?membership_id=' . $memberId);
}

if ($aksi === 'verifikasi_referral' || $aksi === 'tolak_referral') {
    require_admin();
    $id = (int) input('id');
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT r.*, m.id AS member_id, m.status AS member_status, b.nama_siswa AS nama_baru
                                 FROM referral r LEFT JOIN membership m ON m.pelanggan_id = r.pemberi_id LEFT JOIN pelanggan b ON b.id = r.pelanggan_baru_id
                                WHERE r.id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $r = $stmt->fetch();
        if (!$r || $r['status'] !== 'menunggu') {
            $pdo->rollBack();
            set_flash('danger', 'Referral tidak ditemukan atau sudah diproses.');
            redirect('nalar_poin/index.php');
        }
        if ($aksi === 'tolak_referral') {
            $pdo->prepare("UPDATE referral SET status = 'ditolak', diverifikasi_oleh = ?, tanggal_verifikasi = NOW() WHERE id = ?")->execute([$uid, $id]);
            $pdo->commit();
            set_flash('success', 'Referral ditolak.');
            redirect('nalar_poin/index.php');
        }
        if ($r['pelanggan_baru_id'] === null) {
            $pdo->rollBack();
            set_flash('danger', 'Referral belum dapat diverifikasi karena calon siswa belum resmi mendaftar.');
            redirect('nalar_poin/index.php');
        }
        if ($r['member_id'] === null || $r['member_status'] !== 'aktif') {
            $pdo->rollBack();
            set_flash('danger', 'Pemberi referral belum menjadi member aktif, sehingga poin belum bisa diberikan.');
            redirect('nalar_poin/index.php');
        }
        $poin = pengaturan_int('poin_referral', 10);
        $pdo->prepare("UPDATE referral SET status = 'terverifikasi', diverifikasi_oleh = ?, tanggal_verifikasi = NOW() WHERE id = ?")->execute([$uid, $id]);
        if ($poin > 0) {
            catat_poin($pdo, (int) $r['member_id'], 'referral', $poin, ['referral_id' => $id, 'keterangan' => 'Referral terverifikasi: ' . $r['nama_baru'], 'user_id' => $uid]);
        }
        $pdo->commit();
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log($ex->getMessage());
        set_flash('danger', 'Verifikasi gagal. Silakan coba lagi.');
        redirect('nalar_poin/index.php');
    }
    set_flash('success', 'Referral terverifikasi dan ' . $poin . ' poin diberikan.');
    redirect('nalar_poin/index.php');
}

abort(400, 'Aksi tidak dikenal.');
