<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/poin_functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('pendaftaran/index.php');
}
csrf_verify();

$aksi = input('aksi');
$pdo  = db();
$uid  = (int) ($currentUser['id'] ?? 0);

/* ══ 1. TAMBAH PENDAFTARAN (DRAF) ══ */
if ($aksi === 'tambah') {
    $pelangganId    = (int) input('pelanggan_id');
    $paketIdInput   = trim(input('paket_id'));
    $isSatuan       = ($paketIdInput === 'satuan' || $paketIdInput === '0' || $paketIdInput === '');
    $paketId        = $isSatuan ? null : (int) $paketIdInput;
    $tanggalMulai   = input('tanggal_mulai');
    $tanggalSelesai = input('tanggal_selesai') ?: null;
    $catatan        = input('catatan') ?: null;
    $mapelTambahan  = $_POST['mapel_tambahan'] ?? [];

    $back = 'pendaftaran/form.php' . ($pelangganId > 0 ? '?pelanggan_id=' . $pelangganId : '');

    // Validasi siswa
    $stmt = $pdo->prepare('SELECT id, nama_siswa, status, jenjang_id, jenjang FROM pelanggan WHERE id = ?');
    $stmt->execute([$pelangganId]);
    $siswa = $stmt->fetch();
    if (!$siswa) {
        set_flash('danger', 'Siswa tidak ditemukan.');
        redirect($back);
    }
    if ($siswa['status'] !== 'aktif') {
        set_flash('danger', 'Pendaftaran hanya dapat dibuat untuk siswa berstatus aktif.');
        redirect($back);
    }

    $jenjangId = (int) $siswa['jenjang_id'];
    if ($jenjangId <= 0 && !empty($siswa['jenjang'])) {
        $stmtJ = $pdo->prepare('SELECT id FROM jenjang_pendidikan WHERE kode COLLATE utf8mb4_general_ci = ?');
        $stmtJ->execute([$siswa['jenjang']]);
        $jenjangId = (int) $stmtJ->fetchColumn();
    }

    if ($isSatuan) {
        // Mode Non-Paket / Les Satuan
        $paket = null;
        $hargaPaketSnapshot = 0;
        $mapelIncluded = [];

        // Wajib pilih minimal 1 mata pelajaran
        if (empty($mapelTambahan)) {
            set_flash('danger', 'Untuk pilihan Les Satuan (Non-Paket), silakan centang minimal 1 mata pelajaran.');
            redirect($back);
        }
    } else {
        // Mode Paket Bimbel
        $stmt = $pdo->prepare('SELECT id, jenjang_id, nama_paket, harga_paket, aktif FROM paket_bimbel WHERE id = ?');
        $stmt->execute([$paketId]);
        $paket = $stmt->fetch();
        if (!$paket || !(int) $paket['aktif']) {
            set_flash('danger', 'Paket bimbel tidak ditemukan atau sedang dinonaktifkan.');
            redirect($back);
        }

        // Pastikan jenjang sesuai
        $jenjangId = (int) ($siswa['jenjang_id'] ?: $paket['jenjang_id']);
        if ((int) $paket['jenjang_id'] !== $jenjangId) {
            set_flash('danger', 'Paket bimbel tidak sesuai dengan jenjang pendidikan siswa.');
            redirect($back);
        }

        $hargaPaketSnapshot = (int) $paket['harga_paket'];

        // Ambil mata pelajaran yang termasuk dalam paket (included, is_paket = 1)
        $stmt = $pdo->prepare('SELECT mata_pelajaran_id FROM paket_mapel WHERE paket_id = ?');
        $stmt->execute([$paketId]);
        $mapelIncluded = $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    // Validasi tanggal
    $dMulai = DateTime::createFromFormat('Y-m-d', $tanggalMulai);
    if (!$dMulai || $dMulai->format('Y-m-d') !== $tanggalMulai) {
        set_flash('danger', 'Format tanggal mulai tidak valid.');
        redirect($back);
    }
    if ($tanggalSelesai) {
        $dSelesai = DateTime::createFromFormat('Y-m-d', $tanggalSelesai);
        if (!$dSelesai || $dSelesai->format('Y-m-d') !== $tanggalSelesai || $tanggalSelesai < $tanggalMulai) {
            set_flash('danger', 'Tanggal selesai tidak valid atau lebih awal dari tanggal mulai.');
            redirect($back);
        }
    }

    // Ambil mata pelajaran yang termasuk dalam paket (included, is_paket = 1)
    // Ambil data mata pelajaran tambahan yang dipilih
    $mapelTambahanIds = array_map('intval', (array) $mapelTambahan);
    // Hapus mapel yang sebetulnya sudah included di paket agar tidak ditagih ganda
    $mapelTambahanValid = array_diff($mapelTambahanIds, $mapelIncluded);

    $totalBiayaTambahan = 0;
    $detailTambahan = [];
    if (!empty($mapelTambahanValid)) {
        $inClause = implode(',', array_fill(0, count($mapelTambahanValid), '?'));
        $stmt = $pdo->prepare("SELECT id, nama, biaya_tambahan FROM mata_pelajaran WHERE id IN ($inClause) AND jenjang_id = ? AND aktif = 1");
        $stmt->execute([...array_values($mapelTambahanValid), $jenjangId]);
        $detailTambahan = $stmt->fetchAll();
        foreach ($detailTambahan as $dt) {
            $totalBiayaTambahan += (int) $dt['biaya_tambahan'];
        }
    }

    // Harga paket sudah ditetapkan di atas (0 untuk satuan, dari paket untuk paket bimbel)
    // Tidak perlu di-override lagi di sini (bug fix: $paket bisa null saat satuan)

    try {
        $pdo->beginTransaction();

        // 1. Simpan header pendaftaran
        $stmt = $pdo->prepare('
            INSERT INTO pendaftaran (
                pelanggan_id, paket_id, jenjang_id, harga_paket_snapshot, total_mapel_tambahan,
                tanggal_mulai, tanggal_selesai, status, catatan, dibuat_oleh
            ) VALUES (?, ?, ?, ?, ?, ?, ?, "draft", ?, ?)
        ');
        $stmt->execute([
            $pelangganId, $paketId, $jenjangId, $hargaPaketSnapshot, $totalBiayaTambahan,
            $tanggalMulai, $tanggalSelesai, $catatan, $uid ?: null
        ]);
        $pendaftaranId = (int) $pdo->lastInsertId();

        // 2. Simpan mata pelajaran paket (is_paket = 1, biaya = 0)
        if (!empty($mapelIncluded)) {
            $insMapel = $pdo->prepare('
                INSERT INTO pendaftaran_mapel (pendaftaran_id, mata_pelajaran_id, is_paket, biaya_snapshot)
                VALUES (?, ?, 1, 0)
            ');
            foreach ($mapelIncluded as $mid) {
                $insMapel->execute([$pendaftaranId, (int) $mid]);
            }
        }

        // 3. Simpan mata pelajaran tambahan (is_paket = 0, biaya = snapshot)
        if (!empty($detailTambahan)) {
            $insTambahan = $pdo->prepare('
                INSERT INTO pendaftaran_mapel (pendaftaran_id, mata_pelajaran_id, is_paket, biaya_snapshot)
                VALUES (?, ?, 0, ?)
            ');
            foreach ($detailTambahan as $dt) {
                $insTambahan->execute([$pendaftaranId, (int) $dt['id'], (int) $dt['biaya_tambahan']]);
            }
        }

        $pdo->commit();
        set_flash('success', 'Draf pendaftaran ' . e($siswa['nama_siswa']) . ' berhasil dibuat. Silakan konfirmasi untuk mengaktifkan.');
        redirect('pendaftaran/detail.php?id=' . $pendaftaranId);
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log($ex->getMessage());
        set_flash('danger', 'Gagal menyimpan pendaftaran: ' . $ex->getMessage());
        redirect($back);
    }
}

/* ══ 2. AKTIFKAN PENDAFTARAN ══ */
if ($aksi === 'aktifkan') {
    $id = (int) input('id');
    $buatMember = input('buat_member') === '1';
    $buatTagihan = input('buat_tagihan') === '1';

    $stmt = $pdo->prepare('
        SELECT d.*, p.nama_siswa, p.status AS status_siswa, pb.nama_paket
        FROM pendaftaran d
        JOIN pelanggan p ON p.id = d.pelanggan_id
        LEFT JOIN paket_bimbel pb ON pb.id = d.paket_id
        WHERE d.id = ?
    ');
    $stmt->execute([$id]);
    $d = $stmt->fetch();
    if (!$d) {
        set_flash('danger', 'Data pendaftaran tidak ditemukan.');
        redirect('pendaftaran/index.php');
    }
    if ($d['status'] === 'aktif') {
        set_flash('info', 'Pendaftaran ini sudah berstatus aktif.');
        redirect('pendaftaran/detail.php?id=' . $id);
    }

    try {
        $pdo->beginTransaction();

        // Tandai pendaftaran aktif lama milik siswa menjadi selesai (jika ada)
        $pdo->prepare('UPDATE pendaftaran SET status = "selesai" WHERE pelanggan_id = ? AND status = "aktif" AND id <> ?')
            ->execute([(int) $d['pelanggan_id'], $id]);

        // Aktifkan pendaftaran ini
        $pdo->prepare('UPDATE pendaftaran SET status = "aktif" WHERE id = ?')
            ->execute([$id]);

        // Hubungkan pendaftaran aktif ke data siswa
        $pdo->prepare('UPDATE pelanggan SET pendaftaran_aktif_id = ?, program_id = ?, jenjang_id = ? WHERE id = ?')
            ->execute([$id, $d['paket_id'] ? (int) $d['paket_id'] : null, (int) $d['jenjang_id'], (int) $d['pelanggan_id']]);

        // Jika diminta buat membership dan siswa belum punya membership
        if ($buatMember) {
            $cekM = $pdo->prepare('SELECT id FROM membership WHERE pelanggan_id = ?');
            $cekM->execute([(int) $d['pelanggan_id']]);
            if (!$cekM->fetchColumn()) {
                $tahun = date('Y');
                $stmtM = $pdo->prepare('SELECT nomor_member FROM membership WHERE nomor_member LIKE ? ORDER BY nomor_member DESC LIMIT 1 FOR UPDATE');
                $stmtM->execute(['NC-' . $tahun . '-%']);
                $last = $stmtM->fetchColumn();
                $urut = $last ? (int) substr((string) $last, -4) + 1 : 1;
                $nomor = sprintf('NC-%s-%04d', $tahun, $urut);

                $awal = level_untuk_poin($pdo, 0);
                $pdo->prepare("INSERT INTO membership (pelanggan_id, nomor_member, level_id, status, tanggal_daftar) VALUES (?, ?, ?, 'aktif', CURDATE())")
                    ->execute([(int) $d['pelanggan_id'], $nomor, (int) $awal['id']]);
                $memberId = (int) $pdo->lastInsertId();

                $bonus = pengaturan_int('poin_bonus_daftar', 10);
                if ($bonus > 0) {
                    catat_poin($pdo, $memberId, 'bonus_daftar', $bonus, [
                        'kunci_unik' => 'BONUS_DAFTAR',
                        'keterangan' => 'Bonus pendaftaran membership',
                        'user_id'    => $uid,
                    ]);
                }
            }
        }

        // Jika diminta buat tagihan awal bulan ini
        if ($buatTagihan) {
            $periode = date('Y-m-01');
            $cekTagihan = $pdo->prepare('SELECT id FROM pembayaran WHERE pelanggan_id = ? AND periode = ?');
            $cekTagihan->execute([(int) $d['pelanggan_id'], $periode]);
            if (!$cekTagihan->fetchColumn()) {
                $totalTagihan = (int) $d['harga_paket_snapshot'] + (int) $d['total_mapel_tambahan'];
                $diskonPersen = diskon_member($pdo, (int) $d['pelanggan_id']);
                $tglJt = sprintf('%s-%02d', date('Y-m'), min(28, max(1, pengaturan_int('tanggal_jatuh_tempo', 10))));

                $pdo->prepare('
                    INSERT INTO pembayaran (pelanggan_id, pendaftaran_id, periode, jatuh_tempo, jumlah_tagihan, diskon_persen, status, dicatat_oleh)
                    VALUES (?, ?, ?, ?, ?, ?, "belum_bayar", ?)
                ')->execute([
                    (int) $d['pelanggan_id'], $id, $periode, $tglJt, $totalTagihan, $diskonPersen, $uid ?: null
                ]);
            }
        }

        $pdo->commit();
        set_flash('success', 'Pendaftaran ' . e($d['nama_siswa']) . ' berhasil diaktifkan.');
        redirect('pendaftaran/detail.php?id=' . $id);
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log($ex->getMessage());
        set_flash('danger', 'Gagal mengaktifkan pendaftaran: ' . $ex->getMessage());
        redirect('pendaftaran/detail.php?id=' . $id);
    }
}

/* ══ 3. SELESAIKAN PENDAFTARAN ══ */
if ($aksi === 'selesai') {
    $id = (int) input('id');
    $stmt = $pdo->prepare('SELECT d.*, p.nama_siswa FROM pendaftaran d JOIN pelanggan p ON p.id = d.pelanggan_id WHERE d.id = ?');
    $stmt->execute([$id]);
    $d = $stmt->fetch();
    if (!$d) {
        set_flash('danger', 'Data pendaftaran tidak ditemukan.');
        redirect('pendaftaran/index.php');
    }

    try {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE pendaftaran SET status = "selesai" WHERE id = ?')->execute([$id]);
        $pdo->prepare('UPDATE pelanggan SET pendaftaran_aktif_id = NULL WHERE pendaftaran_aktif_id = ?')->execute([$id]);
        $pdo->commit();
        set_flash('success', 'Status pendaftaran diubah menjadi Selesai.');
        redirect('pendaftaran/detail.php?id=' . $id);
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log($ex->getMessage());
        set_flash('danger', 'Gagal mengubah status pendaftaran.');
        redirect('pendaftaran/detail.php?id=' . $id);
    }
}

/* ══ 4. BATALKAN PENDAFTARAN ══ */
if ($aksi === 'batal') {
    $id = (int) input('id');
    $stmt = $pdo->prepare('SELECT d.*, p.nama_siswa FROM pendaftaran d JOIN pelanggan p ON p.id = d.pelanggan_id WHERE d.id = ?');
    $stmt->execute([$id]);
    $d = $stmt->fetch();
    if (!$d) {
        set_flash('danger', 'Data pendaftaran tidak ditemukan.');
        redirect('pendaftaran/index.php');
    }

    try {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE pendaftaran SET status = "batal" WHERE id = ?')->execute([$id]);
        $pdo->prepare('UPDATE pelanggan SET pendaftaran_aktif_id = NULL WHERE pendaftaran_aktif_id = ?')->execute([$id]);
        $pdo->commit();
        set_flash('success', 'Pendaftaran berhasil dibatalkan.');
        redirect('pendaftaran/detail.php?id=' . $id);
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log($ex->getMessage());
        set_flash('danger', 'Gagal membatalkan pendaftaran.');
        redirect('pendaftaran/detail.php?id=' . $id);
    }
}

/* ══ 5. HAPUS PENDAFTARAN (HANYA DRAF ATAU BATAL) ══ */
if ($aksi === 'hapus') {
    require_admin();
    $id = (int) input('id');
    $stmt = $pdo->prepare('SELECT d.*, p.nama_siswa FROM pendaftaran d JOIN pelanggan p ON p.id = d.pelanggan_id WHERE d.id = ?');
    $stmt->execute([$id]);
    $d = $stmt->fetch();
    if (!$d) {
        set_flash('danger', 'Data pendaftaran tidak ditemukan.');
        redirect('pendaftaran/index.php');
    }
    if ($d['status'] === 'aktif') {
        set_flash('danger', 'Pendaftaran aktif tidak dapat dihapus langsung. Selesaikan atau batalkan terlebih dahulu.');
        redirect('pendaftaran/detail.php?id=' . $id);
    }

    // Periksa apakah sudah ada jadwal atau pembayaran yang mengacu
    $stmtCek = $pdo->prepare('
        SELECT (SELECT COUNT(*) FROM pembayaran WHERE pendaftaran_id = ?)
             + (SELECT COUNT(*) FROM jadwal     WHERE pendaftaran_id = ?)
             + (SELECT COUNT(*) FROM riwayat_akademik WHERE pendaftaran_id = ?)
    ');
    $stmtCek->execute([$id, $id, $id]);
    if ((int) $stmtCek->fetchColumn() > 0) {
        set_flash('danger', 'Pendaftaran ini memiliki riwayat transaksi/jadwal/nilai, sehingga tidak dapat dihapus. Silakan batalkan statusnya.');
        redirect('pendaftaran/detail.php?id=' . $id);
    }

    $pdo->prepare('DELETE FROM pendaftaran WHERE id = ?')->execute([$id]);
    set_flash('success', 'Pendaftaran ' . e($d['nama_siswa']) . ' berhasil dihapus.');
    redirect('pendaftaran/index.php');
}

abort(400, 'Aksi tidak dikenal.');
