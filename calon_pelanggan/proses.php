<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/form_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('calon_pelanggan/index.php');
}
csrf_verify();

const TAHAP_BEBAS = ['Lead Baru', 'Dihubungi', 'Berminat', 'Pendaftaran', 'Tidak Melanjutkan'];
const SUMBER_LIST = ['Referral', 'Media Sosial', 'Promosi', 'WhatsApp', 'Telepon', 'Kunjungan Langsung'];

function cek_program(string $programId, string $jenjang): string
{
    if ($programId === '') return '';
    $stmt = db()->prepare('SELECT jenjang FROM paket_bimbel WHERE id = ? AND aktif = 1');
    $stmt->execute([(int) $programId]);
    $p = $stmt->fetch();
    if (!$p) {
        try {
            $stmt2 = db()->prepare('SELECT jenjang FROM program_bimbel WHERE id = ? AND aktif = 1');
            $stmt2->execute([(int) $programId]);
            $p = $stmt2->fetch();
        } catch (Throwable $e) {}
    }
    if (!$p) return 'Program tidak ditemukan.';
    return $p['jenjang'] !== $jenjang ? 'Program tidak sesuai dengan jenjang.' : '';
}

function validasi_calon(int $idSendiri): array
{
    $d = [
        'nama_siswa' => input('nama_siswa'), 'nama_wali' => input('nama_wali'), 'no_telepon' => input('no_telepon'),
        'jenjang' => input('jenjang'), 'program_id' => input('program_id'), 'sumber' => input('sumber'),
        'pemberi_id' => input('pemberi_id'), 'catatan' => input('catatan'),
    ];
    $e = [];
    $len = static fn(string $s): int => mb_strlen($s, 'UTF-8');
    if ($len($d['nama_siswa']) < 2 || $len($d['nama_siswa']) > 100) $e['nama_siswa'] = 'Nama calon siswa 2-100 karakter.';
    if ($len($d['nama_wali']) < 2 || $len($d['nama_wali']) > 100) $e['nama_wali'] = 'Nama orang tua/wali 2-100 karakter.';
    if (!preg_match('/^[0-9+\-\s]{8,20}$/', $d['no_telepon'])) $e['no_telepon'] = 'Nomor telepon hanya angka, 8-20 karakter.';
    if (!in_array($d['jenjang'], ['SD', 'SMP', 'SMA'], true)) $e['jenjang'] = 'Pilih jenjang yang valid.';
    if (!in_array($d['sumber'], SUMBER_LIST, true)) $e['sumber'] = 'Pilih sumber informasi yang valid.';
    if ($len($d['catatan']) > 1000) $e['catatan'] = 'Catatan maksimal 1000 karakter.';
    if (!isset($e['jenjang']) && ($msg = cek_program($d['program_id'], $d['jenjang'])) !== '') $e['program_id'] = $msg;
    if ($d['sumber'] === 'Referral' && $d['pemberi_id'] !== '') {
        $stmt = db()->prepare('SELECT COUNT(*) FROM pelanggan WHERE id = ?');
        $stmt->execute([(int) $d['pemberi_id']]);
        if ((int) $stmt->fetchColumn() === 0) $e['pemberi_id'] = 'Siswa yang merekomendasikan tidak ditemukan.';
    }
    if (!isset($e['nama_siswa']) && !isset($e['no_telepon'])) {
        $stmt = db()->prepare("SELECT COUNT(*) FROM calon_pelanggan WHERE nama_siswa = ? AND no_telepon = ? AND id <> ? AND status NOT IN ('Tidak Melanjutkan','Berhasil Mendaftar')");
        $stmt->execute([$d['nama_siswa'], $d['no_telepon'], $idSendiri]);
        $dupCalon = (int) $stmt->fetchColumn();
        $stmt = db()->prepare('SELECT COUNT(*) FROM pelanggan WHERE nama_siswa = ? AND no_telepon = ?');
        $stmt->execute([$d['nama_siswa'], $d['no_telepon']]);
        if ($dupCalon > 0) $e['nama_siswa'] = 'Calon siswa ini sudah ada di pipeline.';
        elseif ((int) $stmt->fetchColumn() > 0) $e['nama_siswa'] = 'Siswa dengan nama dan telepon yang sama sudah terdaftar.';
    }
    return [$d, $e];
}

/** Menjaga data referral selaras dengan sumber dan pemberi rekomendasi. */
function sinkron_referral(PDO $pdo, int $calonId, string $sumber, string $pemberi): void
{
    $stmt = $pdo->prepare('SELECT id, status, pelanggan_baru_id FROM referral WHERE calon_id = ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$calonId]);
    $cur = $stmt->fetch();
    if ($sumber === 'Referral' && $pemberi !== '') {
        if (!$cur) {
            $pdo->prepare('INSERT INTO referral (pemberi_id, calon_id) VALUES (?, ?)')->execute([(int) $pemberi, $calonId]);
        } elseif ($cur['status'] === 'menunggu') {
            $pdo->prepare('UPDATE referral SET pemberi_id = ? WHERE id = ?')->execute([(int) $pemberi, $cur['id']]);
        }
    } elseif ($cur && $cur['status'] === 'menunggu' && $cur['pelanggan_baru_id'] === null) {
        $pdo->prepare('DELETE FROM referral WHERE id = ?')->execute([$cur['id']]);
    }
}

function ambil_calon(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT * FROM calon_pelanggan WHERE id = ?');
    $stmt->execute([$id]);
    $c = $stmt->fetch();
    if (!$c) {
        set_flash('danger', 'Data calon siswa tidak ditemukan.');
        redirect('calon_pelanggan/index.php');
    }
    return $c;
}

$aksi = input('aksi');
$pdo = db();
$kembali = input('kembali') === 'index' ? 'calon_pelanggan/index.php' : null;

if ($aksi === 'tambah') {
    [$d, $e] = validasi_calon(0);
    if ($e) { set_form_state($e, $d); redirect('calon_pelanggan/tambah.php'); }
    try {
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO calon_pelanggan (nama_siswa, nama_wali, no_telepon, jenjang, program_id, sumber, status, catatan, created_by) VALUES (?, ?, ?, ?, ?, ?, 'Lead Baru', ?, ?)")
            ->execute([$d['nama_siswa'], $d['nama_wali'], $d['no_telepon'], $d['jenjang'], $d['program_id'] !== '' ? (int) $d['program_id'] : null, $d['sumber'], $d['catatan'] ?: null, (int) $currentUser['id']]);
        $id = (int) $pdo->lastInsertId();
        sinkron_referral($pdo, $id, $d['sumber'], $d['pemberi_id']);
        $pdo->commit();
    } catch (PDOException $ex) {
        $pdo->rollBack(); error_log($ex->getMessage());
        set_flash('danger', 'Data gagal disimpan. Silakan coba lagi.');
        redirect('calon_pelanggan/tambah.php');
    }
    set_flash('success', 'Calon siswa berhasil ditambahkan ke pipeline.');
    redirect('calon_pelanggan/detail.php?id=' . $id);
}

if ($aksi === 'edit') {
    $id = (int) input('id');
    $c = ambil_calon($pdo, $id);
    if ($c['status'] === 'Berhasil Mendaftar') { abort(403, 'Calon siswa yang sudah mendaftar tidak dapat diubah di sini.'); }
    [$d, $e] = validasi_calon($id);
    if ($e) { set_form_state($e, $d); redirect('calon_pelanggan/edit.php?id=' . $id); }
    try {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE calon_pelanggan SET nama_siswa=?, nama_wali=?, no_telepon=?, jenjang=?, program_id=?, sumber=?, catatan=? WHERE id=?')
            ->execute([$d['nama_siswa'], $d['nama_wali'], $d['no_telepon'], $d['jenjang'], $d['program_id'] !== '' ? (int) $d['program_id'] : null, $d['sumber'], $d['catatan'] ?: null, $id]);
        sinkron_referral($pdo, $id, $d['sumber'], $d['pemberi_id']);
        $pdo->commit();
    } catch (PDOException $ex) {
        $pdo->rollBack(); error_log($ex->getMessage());
        set_flash('danger', 'Data gagal disimpan. Silakan coba lagi.');
        redirect('calon_pelanggan/edit.php?id=' . $id);
    }
    set_flash('success', 'Data calon siswa berhasil diperbarui.');
    redirect('calon_pelanggan/detail.php?id=' . $id);
}

if ($aksi === 'status') {
    $id = (int) input('id');
    $c = ambil_calon($pdo, $id);
    $baru = input('status');
    if ($c['status'] === 'Berhasil Mendaftar') { set_flash('danger', 'Calon siswa yang sudah mendaftar tidak dapat diubah tahapnya.'); }
    elseif (!in_array($baru, TAHAP_BEBAS, true)) { set_flash('danger', 'Tahap tidak valid. Tahap "Berhasil Mendaftar" hanya lewat konversi.'); }
    else {
        $pdo->prepare('UPDATE calon_pelanggan SET status = ? WHERE id = ?')->execute([$baru, $id]);
        set_flash('success', $c['nama_siswa'] . ' dipindahkan ke tahap ' . $baru . '.');
    }
    redirect($kembali ?? 'calon_pelanggan/detail.php?id=' . $id);
}

if ($aksi === 'interaksi') {
    $id = (int) input('id');
    $c = ambil_calon($pdo, $id);
    $jenis = input('jenis');
    $catatan = input('catatan');
    if ($c['status'] === 'Berhasil Mendaftar') { set_flash('danger', 'Calon siswa sudah menjadi siswa. Catat interaksi dari data siswa.'); }
    elseif (!in_array($jenis, ['WhatsApp', 'Langsung', 'Media Sosial', 'Telepon', 'Pertanyaan'], true) || mb_strlen($catatan, 'UTF-8') < 3 || mb_strlen($catatan, 'UTF-8') > 1000) {
        set_flash('danger', 'Pilih jenis interaksi dan isi catatan (3-1000 karakter).');
    } else {
        $pdo->prepare('INSERT INTO interaksi (calon_id, tanggal, jenis, catatan, dicatat_oleh) VALUES (?, NOW(), ?, ?, ?)')
            ->execute([$id, $jenis, $catatan, (int) $currentUser['id']]);
        set_flash('success', 'Interaksi berhasil dicatat.');
    }
    redirect('calon_pelanggan/detail.php?id=' . $id);
}

if ($aksi === 'konversi') {
    $id = (int) input('id');
    $c = ambil_calon($pdo, $id);
    $d = ['tanggal_daftar' => input('tanggal_daftar'), 'hubungan_wali' => input('hubungan_wali'), 'sekolah' => input('sekolah'),
          'alamat' => input('alamat'), 'program_id' => input('program_id')];
    $e = [];
    if (!in_array($c['status'], ['Berminat', 'Pendaftaran'], true) || $c['pelanggan_id'] !== null) {
        set_flash('danger', 'Konversi hanya untuk calon siswa pada tahap Berminat atau Pendaftaran.');
        redirect('calon_pelanggan/detail.php?id=' . $id);
    }
    $tgl = DateTime::createFromFormat('Y-m-d', $d['tanggal_daftar']);
    if (!$tgl || $tgl->format('Y-m-d') !== $d['tanggal_daftar'] || $d['tanggal_daftar'] > date('Y-m-d')) $e['tanggal_daftar'] = 'Tanggal daftar tidak valid atau melewati hari ini.';
    if (!in_array($d['hubungan_wali'], ['Ayah', 'Ibu', 'Wali'], true)) $e['hubungan_wali'] = 'Pilih hubungan yang valid.';
    if (mb_strlen($d['sekolah'], 'UTF-8') > 100) $e['sekolah'] = 'Nama sekolah maksimal 100 karakter.';
    if (mb_strlen($d['alamat'], 'UTF-8') > 255) $e['alamat'] = 'Alamat maksimal 255 karakter.';
    if (($msg = cek_program($d['program_id'], $c['jenjang'])) !== '') $e['program_id'] = $msg;
    if (!$e) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM pelanggan WHERE nama_siswa = ? AND no_telepon = ?');
        $stmt->execute([$c['nama_siswa'], $c['no_telepon']]);
        if ((int) $stmt->fetchColumn() > 0) $e['tanggal_daftar'] = 'Siswa dengan nama dan telepon yang sama sudah terdaftar.';
    }
    if ($e) { set_form_state($e, $d); redirect('calon_pelanggan/detail.php?id=' . $id . '#konversi'); }

    try {
        $pdo->beginTransaction();
        $kunci = $pdo->prepare('SELECT status, pelanggan_id FROM calon_pelanggan WHERE id = ? FOR UPDATE');
        $kunci->execute([$id]);
        $now = $kunci->fetch();
        if (!$now || $now['pelanggan_id'] !== null || !in_array($now['status'], ['Berminat', 'Pendaftaran'], true)) {
            $pdo->rollBack();
            set_flash('danger', 'Calon siswa sudah dikonversi atau statusnya berubah.');
            redirect('calon_pelanggan/detail.php?id=' . $id);
        }
        $stmtJ = $pdo->prepare('SELECT id FROM jenjang_pendidikan WHERE kode = ?');
        $stmtJ->execute([$c['jenjang']]);
        $jenjangId = $stmtJ->fetchColumn() ?: null;

        $pdo->prepare("INSERT INTO pelanggan (nama_siswa, jenjang, jenjang_id, sekolah, nama_wali, hubungan_wali, no_telepon, alamat, program_id, tanggal_daftar, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'aktif')")
            ->execute([$c['nama_siswa'], $c['jenjang'], $jenjangId, $d['sekolah'] ?: null, $c['nama_wali'], $d['hubungan_wali'], $c['no_telepon'], $d['alamat'] ?: null,
                       $d['program_id'] !== '' ? (int) $d['program_id'] : null, $d['tanggal_daftar']]);
        $siswaId = (int) $pdo->lastInsertId();
        $pdo->prepare("UPDATE calon_pelanggan SET status = 'Berhasil Mendaftar', pelanggan_id = ? WHERE id = ?")->execute([$siswaId, $id]);
        $pdo->prepare("UPDATE referral SET pelanggan_baru_id = ? WHERE calon_id = ? AND pelanggan_baru_id IS NULL AND status <> 'ditolak'")->execute([$siswaId, $id]);
        $pdo->commit();
    } catch (PDOException $ex) {
        $pdo->rollBack(); error_log($ex->getMessage());
        set_flash('danger', 'Konversi gagal. Silakan coba lagi.');
        redirect('calon_pelanggan/detail.php?id=' . $id);
    }
    set_flash('success', $c['nama_siswa'] . ' resmi terdaftar sebagai siswa.');
    redirect('pelanggan/detail.php?id=' . $siswaId);
}

if ($aksi === 'hapus') {
    require_admin();
    $id = (int) input('id');
    $c = ambil_calon($pdo, $id);
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM interaksi WHERE calon_id = ?');
    $stmt->execute([$id]);
    if ($c['status'] === 'Berhasil Mendaftar') {
        set_flash('danger', 'Calon siswa yang sudah mendaftar tidak dapat dihapus.');
    } elseif ((int) $stmt->fetchColumn() > 0) {
        set_flash('danger', 'Calon siswa sudah memiliki riwayat interaksi. Ubah tahapnya menjadi Tidak Melanjutkan agar riwayat tetap tersimpan.');
    } else {
        $pdo->prepare("DELETE FROM referral WHERE calon_id = ? AND status = 'menunggu' AND pelanggan_baru_id IS NULL")->execute([$id]);
        $pdo->prepare('DELETE FROM calon_pelanggan WHERE id = ?')->execute([$id]);
        set_flash('success', 'Calon siswa ' . $c['nama_siswa'] . ' berhasil dihapus.');
        redirect('calon_pelanggan/index.php');
    }
    redirect('calon_pelanggan/detail.php?id=' . $id);
}

abort(400, 'Aksi tidak dikenal.');
