<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/poin_functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('kelas/index.php');
}
csrf_verify();

$aksi = input('aksi');
$pdo  = db();
$uid  = (int) ($currentUser['id'] ?? 0);

// Self-healing migration jika tabel kelas belum siap
try {
    $pdo->query("SELECT 1 FROM kelas LIMIT 1");
} catch (Throwable $e) {
    @include_once __DIR__ . '/../database/migrate.php';
}

/* ══ 1. TAMBAH KELAS ══ */
if ($aksi === 'tambah') {
    require_admin();
    $namaKelas   = trim(input('nama_kelas'));
    $jenjangId   = (int) input('jenjang_id');
    $tentorId    = (int) input('tentor_id');
    $tentor      = trim(input('tentor')) ?: null;
    $ruang       = trim(input('ruang')) ?: null;
    $kapasitas   = max(1, (int) input('kapasitas', '15'));
    $tahunAjaran = trim(input('tahun_ajaran')) ?: '2026/2027';

    if ($namaKelas === '' || $jenjangId <= 0) {
        set_flash('danger', 'Nama kelas dan jenjang pendidikan wajib diisi.');
        redirect('kelas/index.php');
    }

    if ($tentorId > 0) {
        $stT = $pdo->prepare("SELECT CONCAT(nama, IF(gelar IS NOT NULL AND gelar != '', CONCAT(', ', gelar), '')) FROM tentor WHERE id = ?");
        $stT->execute([$tentorId]);
        $tNama = $stT->fetchColumn();
        if ($tNama) {
            $tentor = (string)$tNama;
        }
    } else {
        $tentorId = null;
    }

    $stmt = $pdo->prepare('
        INSERT INTO kelas (nama_kelas, jenjang_id, tentor_id, tentor, ruang, kapasitas, tahun_ajaran, aktif)
        VALUES (?, ?, ?, ?, ?, ?, ?, 1)
    ');
    $stmt->execute([$namaKelas, $jenjangId, $tentorId, $tentor, $ruang, $kapasitas, $tahunAjaran]);

    set_flash('success', 'Rombel ' . e($namaKelas) . ' berhasil dibuat.');
    redirect('kelas/detail.php?id=' . (int)$pdo->lastInsertId());
}

/* ══ 2. EDIT KELAS ══ */
if ($aksi === 'edit') {
    require_admin();
    $id          = (int) input('id');
    $namaKelas   = trim(input('nama_kelas'));
    $jenjangId   = (int) input('jenjang_id');
    $tentorId    = (int) input('tentor_id');
    $tentor      = trim(input('tentor')) ?: null;
    $ruang       = trim(input('ruang')) ?: null;
    $kapasitas   = max(1, (int) input('kapasitas', '15'));
    $tahunAjaran = trim(input('tahun_ajaran')) ?: '2026/2027';
    $aktif       = input('aktif') === '1' ? 1 : 0;

    if ($id <= 0 || $namaKelas === '' || $jenjangId <= 0) {
        set_flash('danger', 'Data kelas tidak lengkap.');
        redirect('kelas/index.php');
    }

    if ($tentorId > 0) {
        $stT = $pdo->prepare("SELECT CONCAT(nama, IF(gelar IS NOT NULL AND gelar != '', CONCAT(', ', gelar), '')) FROM tentor WHERE id = ?");
        $stT->execute([$tentorId]);
        $tNama = $stT->fetchColumn();
        if ($tNama) {
            $tentor = (string)$tNama;
        }
    } else {
        $tentorId = null;
    }

    $stmt = $pdo->prepare('
        UPDATE kelas
        SET nama_kelas = ?, jenjang_id = ?, tentor_id = ?, tentor = ?, ruang = ?, kapasitas = ?, tahun_ajaran = ?, aktif = ?
        WHERE id = ?
    ');
    $stmt->execute([$namaKelas, $jenjangId, $tentorId, $tentor, $ruang, $kapasitas, $tahunAjaran, $aktif, $id]);

    set_flash('success', 'Data rombel ' . e($namaKelas) . ' berhasil diperbarui.');
    redirect('kelas/detail.php?id=' . $id);
}

/* ══ 3. HAPUS KELAS ══ */
if ($aksi === 'hapus') {
    require_admin();
    $id = (int) input('id');
    $pdo->prepare('DELETE FROM kelas WHERE id = ?')->execute([$id]);
    set_flash('success', 'Rombel kelas berhasil dihapus.');
    redirect('kelas/index.php');
}

/* ══ 4. PLOTTING SISWA KE KELAS ══ */
if ($aksi === 'tambah_siswa') {
    $kelasId     = (int) input('kelas_id');
    $pelangganId = (int) input('pelanggan_id');

    if ($kelasId <= 0 || $pelangganId <= 0) {
        set_flash('danger', 'Pilih siswa yang akan dimasukkan ke rombel.');
        redirect('kelas/detail.php?id=' . $kelasId);
    }

    // Cek kapasitas kelas
    $stmtK = $pdo->prepare('SELECT kapasitas, (SELECT COUNT(*) FROM kelas_siswa WHERE kelas_id = k.id AND status = "aktif") AS terisi FROM kelas k WHERE id = ?');
    $stmtK->execute([$kelasId]);
    $kInfo = $stmtK->fetch();
    if ($kInfo && (int)$kInfo['terisi'] >= (int)$kInfo['kapasitas']) {
        set_flash('warning', 'Kapasitas kelas sudah penuh (' . (int)$kInfo['terisi'] . '/' . (int)$kInfo['kapasitas'] . ' siswa).');
        redirect('kelas/detail.php?id=' . $kelasId);
    }

    $stmt = $pdo->prepare('
        INSERT INTO kelas_siswa (kelas_id, pelanggan_id, tanggal_masuk, status)
        VALUES (?, ?, CURDATE(), "aktif")
        ON DUPLICATE KEY UPDATE status = "aktif"
    ');
    $stmt->execute([$kelasId, $pelangganId]);

    set_flash('success', 'Siswa berhasil dimasukkan ke rombel kelas.');
    redirect('kelas/detail.php?id=' . $kelasId);
}

/* ══ 5. KELUARKAN SISWA DARI KELAS ══ */
if ($aksi === 'hapus_siswa') {
    $kelasId     = (int) input('kelas_id');
    $pelangganId = (int) input('pelanggan_id');

    $pdo->prepare('DELETE FROM kelas_siswa WHERE kelas_id = ? AND pelanggan_id = ?')
        ->execute([$kelasId, $pelangganId]);

    set_flash('success', 'Siswa berhasil dikeluarkan dari rombel kelas.');
    redirect('kelas/detail.php?id=' . $kelasId);
}

/* ══ 6. PRESENSI MASAL SESI KELAS (BULK ATTENDANCE) ══ */
if ($aksi === 'presensi_masal') {
    $kelasId = (int) input('kelas_id');
    $tanggal = input('tanggal') ?: date('Y-m-d');
    $statuses = (array) ($_POST['status_presensi'] ?? []);
    $catatans = (array) ($_POST['catatan_presensi'] ?? []);

    if ($kelasId <= 0 || empty($statuses)) {
        set_flash('danger', 'Data presensi sesi kelas tidak ditemukan.');
        redirect('kelas/detail.php?id=' . $kelasId);
    }

    $poinHadir = pengaturan_int('poin_hadir', 1);
    $totalDicatat = 0;

    try {
        $pdo->beginTransaction();

        foreach ($statuses as $pidStr => $st) {
            $pid = (int) $pidStr;
            if ($pid <= 0 || !in_array($st, ['hadir', 'izin', 'sakit', 'alpa'], true)) {
                continue;
            }
            $cat = trim((string)($catatans[$pid] ?? '')) ?: null;

            // Cek apakah sudah ada presensi pada tanggal ini untuk siswa ini
            $stmtCek = $pdo->prepare('SELECT id FROM presensi WHERE pelanggan_id = ? AND tanggal = ?');
            $stmtCek->execute([$pid, $tanggal]);
            $adaId = $stmtCek->fetchColumn();

            if ($adaId) {
                // Update
                $pdo->prepare('UPDATE presensi SET status = ?, catatan = ?, metode = "manual", dicatat_oleh = ? WHERE id = ?')
                    ->execute([$st, $cat, $uid, (int)$adaId]);
                $presensiId = (int)$adaId;
            } else {
                // Insert
                $pdo->prepare('INSERT INTO presensi (pelanggan_id, tanggal, status, metode, catatan, dicatat_oleh) VALUES (?, ?, ?, "manual", ?, ?)')
                    ->execute([$pid, $tanggal, $st, $cat, $uid]);
                $presensiId = (int)$pdo->lastInsertId();
            }

            // Tambah poin jika hadir & member aktif (hanya jika belum dapat poin hari ini)
            if ($st === 'hadir' && $poinHadir > 0) {
                $m = $pdo->prepare("SELECT id FROM membership WHERE pelanggan_id = ? AND status = 'aktif'");
                $m->execute([$pid]);
                $memberId = $m->fetchColumn();
                if ($memberId) {
                    $kunciUnik = 'HADIR_' . $pid . '_' . $tanggal;
                    $stmtPoinCek = $pdo->prepare('SELECT COUNT(*) FROM poin WHERE membership_id = ? AND kunci_unik = ?');
                    $stmtPoinCek->execute([(int)$memberId, $kunciUnik]);
                    if ((int)$stmtPoinCek->fetchColumn() === 0) {
                        catat_poin($pdo, (int)$memberId, 'hadir', $poinHadir, [
                            'presensi_id' => $presensiId,
                            'kunci_unik'  => $kunciUnik,
                            'keterangan'  => 'Hadir sesi kelas ' . $tanggal,
                            'user_id'     => $uid
                        ]);
                    }
                }
            }
            $totalDicatat++;
        }

        $pdo->commit();
        set_flash('success', "Presensi massal berhasil disimpan untuk $totalDicatat siswa.");
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log($ex->getMessage());
        set_flash('danger', 'Gagal menyimpan presensi: ' . $ex->getMessage());
    }

    redirect('kelas/detail.php?id=' . $kelasId . '&tab=presensi');
}

abort(400, 'Aksi tidak dikenal.');
