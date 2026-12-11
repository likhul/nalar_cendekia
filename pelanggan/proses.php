<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/form_helpers.php';
require_once __DIR__ . '/../includes/crm_queries.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('pelanggan/index.php');
}
csrf_verify();

/** Validasi input siswa. Mengembalikan [data, errors]. */
function validasi_pelanggan(bool $edit, int $idSendiri): array
{
    $d = [
        'nama_siswa'     => input('nama_siswa'),
        'jenjang'        => input('jenjang'),
        'sekolah'        => input('sekolah'),
        'nama_wali'      => input('nama_wali'),
        'hubungan_wali'  => input('hubungan_wali'),
        'no_telepon'     => input('no_telepon'),
        'alamat'         => input('alamat'),
        'program_id'     => input('program_id'),
        'tanggal_daftar' => input('tanggal_daftar'),
        'status'         => $edit ? input('status') : 'aktif',
    ];
    $e = [];
    $len = static fn(string $s): int => mb_strlen($s, 'UTF-8');

    if ($len($d['nama_siswa']) < 2 || $len($d['nama_siswa']) > 100) $e['nama_siswa'] = 'Nama siswa 2-100 karakter.';
    if (!in_array($d['jenjang'], ['SD', 'SMP', 'SMA'], true)) $e['jenjang'] = 'Pilih jenjang yang valid.';
    if ($len($d['sekolah']) > 100) $e['sekolah'] = 'Nama sekolah maksimal 100 karakter.';
    if ($len($d['nama_wali']) < 2 || $len($d['nama_wali']) > 100) $e['nama_wali'] = 'Nama orang tua/wali 2-100 karakter.';
    if (!in_array($d['hubungan_wali'], ['Ayah', 'Ibu', 'Wali'], true)) $e['hubungan_wali'] = 'Pilih hubungan yang valid.';
    if (!preg_match('/^[0-9+\-\s]{8,20}$/', $d['no_telepon'])) $e['no_telepon'] = 'Nomor telepon hanya angka, 8-20 karakter.';
    if ($len($d['alamat']) > 255) $e['alamat'] = 'Alamat maksimal 255 karakter.';
    if (!in_array($d['status'], ['aktif', 'tidak_aktif'], true)) $e['status'] = 'Status tidak valid.';

    $tgl = DateTime::createFromFormat('Y-m-d', $d['tanggal_daftar']);
    if (!$tgl || $tgl->format('Y-m-d') !== $d['tanggal_daftar'] || $d['tanggal_daftar'] > date('Y-m-d')) {
        $e['tanggal_daftar'] = 'Tanggal daftar tidak valid atau melewati hari ini.';
    }

    if ($d['program_id'] !== '' && !isset($e['jenjang'])) {
        $stmt = db()->prepare('SELECT jenjang FROM paket_bimbel WHERE id = ? AND (aktif = 1 OR id = (SELECT program_id FROM pelanggan WHERE id = ?))');
        $stmt->execute([(int) $d['program_id'], $idSendiri]);
        $prog = $stmt->fetch();
        if (!$prog) {
            $e['program_id'] = 'Program tidak ditemukan.';
        } elseif ($prog['jenjang'] !== $d['jenjang']) {
            $e['program_id'] = 'Program tidak sesuai dengan jenjang siswa.';
        }
    }

    if (!isset($e['nama_siswa'], $e['no_telepon'])) {
        $stmt = db()->prepare('SELECT COUNT(*) FROM pelanggan WHERE nama_siswa = ? AND no_telepon = ? AND id <> ?');
        $stmt->execute([$d['nama_siswa'], $d['no_telepon'], $idSendiri]);
        if ((int) $stmt->fetchColumn() > 0) $e['nama_siswa'] = 'Siswa dengan nama dan nomor telepon yang sama sudah terdaftar.';
    }
    return [$d, $e];
}

$aksi = input('aksi');
$pdo = db();

if ($aksi === 'tambah') {
    [$d, $e] = validasi_pelanggan(false, 0);
    if ($e) {
        set_form_state($e, $d);
        redirect('pelanggan/tambah.php');
    }
    $stmtJ = $pdo->prepare('SELECT id FROM jenjang_pendidikan WHERE kode = ?');
    $stmtJ->execute([$d['jenjang']]);
    $jenjangId = $stmtJ->fetchColumn() ?: null;

    $pdo->prepare('INSERT INTO pelanggan (nama_siswa, jenjang, jenjang_id, sekolah, nama_wali, hubungan_wali, no_telepon, alamat, program_id, tanggal_daftar, status)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$d['nama_siswa'], $d['jenjang'], $jenjangId, $d['sekolah'] ?: null, $d['nama_wali'], $d['hubungan_wali'], $d['no_telepon'],
                   $d['alamat'] ?: null, $d['program_id'] !== '' ? (int) $d['program_id'] : null, $d['tanggal_daftar'], 'aktif']);
    $newSiswaId = (int) $pdo->lastInsertId();

    // Proses referral jika diisi
    $kodeReferral = trim((string) input('kode_referral'));
    if ($kodeReferral !== '') {
        try {
            $pdo->exec("ALTER TABLE `referral` MODIFY COLUMN `calon_id` INT UNSIGNED NULL");
        } catch (Throwable $e) {}

        $cleanRef = preg_replace('/\D+/', '', $kodeReferral);
        $stmtRef = $pdo->prepare('
            SELECT m.pelanggan_id, m.status, p.nama_siswa
            FROM membership m
            JOIN pelanggan p ON p.id = m.pelanggan_id
            WHERE m.nomor_member = :ref OR p.no_telepon LIKE :telp
            LIMIT 1
        ');
        $stmtRef->execute(['ref' => strtoupper($kodeReferral), 'telp' => '%' . ($cleanRef ?: 'XYZ')]);
        $pemberi = $stmtRef->fetch();
        if ($pemberi && (int) $pemberi['pelanggan_id'] !== $newSiswaId) {
            $pdo->prepare("
                INSERT INTO referral (pemberi_id, calon_id, pelanggan_baru_id, status)
                VALUES (?, NULL, ?, 'menunggu')
            ")->execute([(int) $pemberi['pelanggan_id'], $newSiswaId]);
            set_flash('success', 'Siswa berhasil ditambahkan. Referral dari ' . e($pemberi['nama_siswa']) . ' berhasil dicatat dan masuk antrean verifikasi Nalar Poin.');
            redirect('pelanggan/detail.php?id=' . $newSiswaId);
        }
    }

    set_flash('success', 'Siswa berhasil ditambahkan.');
    redirect('pelanggan/detail.php?id=' . $newSiswaId);
}

if ($aksi === 'edit') {
    $id = (int) input('id');
    $cek = $pdo->prepare('SELECT status FROM pelanggan WHERE id = ?');
    $cek->execute([$id]);
    $lama = $cek->fetch();
    if (!$lama) {
        set_flash('danger', 'Data siswa tidak ditemukan.');
        redirect('pelanggan/index.php');
    }
    [$d, $e] = validasi_pelanggan(true, $id);
    if ($e) {
        set_form_state($e, $d);
        redirect('pelanggan/edit.php?id=' . $id);
    }
    try {
        $pdo->beginTransaction();
        $stmtJ = $pdo->prepare('SELECT id FROM jenjang_pendidikan WHERE kode = ?');
        $stmtJ->execute([$d['jenjang']]);
        $jenjangId = $stmtJ->fetchColumn() ?: null;

        $pdo->prepare('UPDATE pelanggan SET nama_siswa=?, jenjang=?, jenjang_id=?, sekolah=?, nama_wali=?, hubungan_wali=?, no_telepon=?, alamat=?, program_id=?, tanggal_daftar=? WHERE id=?')
            ->execute([$d['nama_siswa'], $d['jenjang'], $jenjangId, $d['sekolah'] ?: null, $d['nama_wali'], $d['hubungan_wali'], $d['no_telepon'],
                       $d['alamat'] ?: null, $d['program_id'] !== '' ? (int) $d['program_id'] : null, $d['tanggal_daftar'], $id]);

        set_status_siswa($pdo, $id, $d['status'], (int) $currentUser['id']);
        $pdo->commit();
    } catch (PDOException $ex) {
        $pdo->rollBack();
        error_log($ex->getMessage());
        set_flash('danger', 'Data gagal disimpan. Silakan coba lagi.');
        redirect('pelanggan/edit.php?id=' . $id);
    }
    set_flash('success', 'Data siswa berhasil diperbarui.');
    redirect('pelanggan/detail.php?id=' . $id);
}

if ($aksi === 'hapus') {
    require_admin();
    $id = (int) input('id');
    $cek = $pdo->prepare('SELECT nama_siswa FROM pelanggan WHERE id = ?');
    $cek->execute([$id]);
    $siswa = $cek->fetch();
    if (!$siswa) {
        set_flash('danger', 'Data siswa tidak ditemukan.');
        redirect('pelanggan/index.php');
    }
    $riwayat = $pdo->prepare('SELECT
        (SELECT COUNT(*) FROM membership WHERE pelanggan_id = ?) + (SELECT COUNT(*) FROM presensi WHERE pelanggan_id = ?)
      + (SELECT COUNT(*) FROM pembayaran WHERE pelanggan_id = ?) + (SELECT COUNT(*) FROM winback WHERE pelanggan_id = ?)
      + (SELECT COUNT(*) FROM interaksi WHERE pelanggan_id = ?) + (SELECT COUNT(*) FROM keluhan WHERE pelanggan_id = ?)
      + (SELECT COUNT(*) FROM referral WHERE pemberi_id = ? OR pelanggan_baru_id = ?)');
    $riwayat->execute(array_fill(0, 8, $id));
    if ((int) $riwayat->fetchColumn() > 0) {
        set_flash('danger', 'Siswa tidak dapat dihapus karena sudah memiliki riwayat (membership, presensi, pembayaran, dan lainnya). Ubah statusnya menjadi Tidak aktif agar riwayat tetap tersimpan.');
        redirect('pelanggan/detail.php?id=' . $id);
    }
    $pdo->prepare('DELETE FROM pelanggan WHERE id = ?')->execute([$id]);
    set_flash('success', 'Siswa ' . $siswa['nama_siswa'] . ' berhasil dihapus.');
    redirect('pelanggan/index.php');
}

abort(400, 'Aksi tidak dikenal.');