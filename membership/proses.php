<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/form_helpers.php';
require_once __DIR__ . '/../includes/poin_functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('membership/index.php');
}
csrf_verify();

/** Nomor member otomatis: NC-TAHUN-URUTAN (urutan 4 digit per tahun). Panggil di dalam transaksi. */
function buat_nomor_member(PDO $pdo, string $tahun): string
{
    $stmt = $pdo->prepare('SELECT nomor_member FROM membership WHERE nomor_member LIKE ? ORDER BY nomor_member DESC LIMIT 1 FOR UPDATE');
    $stmt->execute(['NC-' . $tahun . '-%']);
    $last = $stmt->fetchColumn();
    $urut = $last ? (int) substr((string) $last, -4) + 1 : 1;
    return sprintf('NC-%s-%04d', $tahun, $urut);
}

$aksi = input('aksi');
$pdo = db();

if ($aksi === 'daftar') {
    $pelangganId = (int) input('pelanggan_id');
    $tanggal = input('tanggal_daftar');
    $e = [];
    $tgl = DateTime::createFromFormat('Y-m-d', $tanggal);
    if (!$tgl || $tgl->format('Y-m-d') !== $tanggal || $tanggal > date('Y-m-d')) $e['tanggal_daftar'] = 'Tanggal tidak valid atau melewati hari ini.';

    $stmt = $pdo->prepare('SELECT p.id, p.nama_siswa, p.status, (SELECT COUNT(*) FROM membership m WHERE m.pelanggan_id = p.id) AS sudah FROM pelanggan p WHERE p.id = ?');
    $stmt->execute([$pelangganId]);
    $s = $stmt->fetch();
    if (!$s) $e['pelanggan_id'] = 'Siswa tidak ditemukan.';
    elseif ($s['status'] !== 'aktif') $e['pelanggan_id'] = 'Hanya siswa aktif yang dapat menjadi member.';
    elseif ((int) $s['sudah'] > 0) $e['pelanggan_id'] = 'Siswa ini sudah terdaftar sebagai member.';
    if ($e) { set_form_state($e, ['pelanggan_id' => (string) $pelangganId, 'tanggal_daftar' => $tanggal]); redirect('membership/tambah.php'); }

    $bonus = pengaturan_int('poin_bonus_daftar', 10);
    for ($coba = 1; $coba <= 2; $coba++) {
        try {
            $pdo->beginTransaction();
            $nomor = buat_nomor_member($pdo, substr($tanggal, 0, 4));
            $awal = level_untuk_poin($pdo, 0);
            $pdo->prepare("INSERT INTO membership (pelanggan_id, nomor_member, level_id, status, tanggal_daftar) VALUES (?, ?, ?, 'aktif', ?)")
                ->execute([$pelangganId, $nomor, (int) $awal['id'], $tanggal]);
            $memberId = (int) $pdo->lastInsertId();
            if ($bonus > 0) {
                catat_poin($pdo, $memberId, 'bonus_daftar', $bonus, ['kunci_unik' => 'BONUS_DAFTAR', 'keterangan' => 'Bonus pendaftaran membership', 'user_id' => (int) $currentUser['id']]);
            }
            $pdo->commit();
            set_flash('success', 'Member berhasil didaftarkan dengan nomor ' . $nomor . '.');
            redirect('membership/kartu_member.php?id=' . $memberId);
        } catch (PDOException $ex) {
            $pdo->rollBack();
            if ($coba === 1 && $ex->getCode() === '23000' && str_contains($ex->getMessage(), 'uq_member_nomor')) continue; // balapan nomor, ulangi
            error_log($ex->getMessage());
            set_flash('danger', 'Pendaftaran member gagal. Mungkin siswa sudah menjadi member.');
            redirect('membership/tambah.php');
        }
    }
}

if ($aksi === 'status') {
    require_admin();
    $id = (int) input('id');
    $baru = input('status');
    if (!in_array($baru, ['aktif', 'nonaktif'], true)) abort(400, 'Status tidak valid.');
    $stmt = $pdo->prepare('UPDATE membership SET status = ? WHERE id = ?');
    $stmt->execute([$baru, $id]);
    set_flash($stmt->rowCount() ? 'success' : 'warning', $stmt->rowCount() ? 'Status membership diperbarui menjadi ' . $baru . '.' : 'Tidak ada perubahan pada membership.');
    redirect(input('kembali') === 'kartu' ? 'membership/kartu_member.php?id=' . $id : 'membership/index.php');
}

abort(400, 'Aksi tidak dikenal.');
