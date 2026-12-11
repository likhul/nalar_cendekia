<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/poin_functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('aktivitas/presensi.php');
}
csrf_verify();

/** Menjawab sebagai JSON (AJAX/scan) atau flash + redirect (formulir biasa). */
function respon(bool $ok, string $pesan, string $redirect, array $extra = []): void
{
    if (is_ajax()) {
        json_response(array_merge(['ok' => $ok, 'message' => $pesan], $extra), $ok ? 200 : 422);
    }
    set_flash($ok ? 'success' : 'danger', $pesan);
    redirect($redirect);
}

function tanggal_valid(string $s): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $s);
    return $d !== false && $d->format('Y-m-d') === $s && $s <= date('Y-m-d');
}

/** Query string kembali (hanya karakter aman) agar filter halaman tetap terjaga. */
function qs_kembali(): string
{
    $qs = input('kembali_qs');
    return preg_match('/^[A-Za-z0-9=&_%.\-]*$/', $qs) ? $qs : '';
}

$aksi = input('aksi');
$pdo = db();
$uid = (int) $currentUser['id'];

if ($aksi === 'presensi') {
    $pid = (int) input('pelanggan_id');
    $jadwalId = (int) input('jadwal_id') ?: null;
    $status = input('status') ?: 'hadir';
    $metode = input('metode') === 'scan' ? 'scan' : 'manual';
    $tgl = input('tanggal') ?: date('Y-m-d');
    $catatan = input('catatan');
    $back = 'aktivitas/presensi.php' . (qs_kembali() !== '' ? '?' . qs_kembali() : '?tanggal=' . urlencode($tgl));

    if (!in_array($status, ['hadir', 'izin', 'sakit', 'alpa'], true)) respon(false, 'Status presensi tidak valid.', $back);
    if (!tanggal_valid($tgl)) respon(false, 'Tanggal presensi tidak valid atau melewati hari ini.', $back);
    if (mb_strlen($catatan, 'UTF-8') > 255) respon(false, 'Catatan maksimal 255 karakter.', $back);

    $stmt = $pdo->prepare('SELECT id, nama_siswa, status, tanggal_daftar FROM pelanggan WHERE id = ?');
    $stmt->execute([$pid]);
    $s = $stmt->fetch();
    if (!$s) respon(false, 'Siswa tidak ditemukan.', $back);
    if ($s['status'] !== 'aktif') respon(false, $s['nama_siswa'] . ' berstatus tidak aktif, presensi tidak dapat dicatat.', $back);
    if ($tgl < $s['tanggal_daftar']) respon(false, 'Tanggal presensi lebih awal dari tanggal pendaftaran siswa.', $back);

    $poin = 0;
    try {
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO presensi (pelanggan_id, jadwal_id, tanggal, status, metode, catatan, dicatat_oleh) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$pid, $jadwalId, $tgl, $status, $metode, $catatan ?: null, $uid]);
        $presensiId = (int) $pdo->lastInsertId();
        if ($status === 'hadir') {
            $m = $pdo->prepare("SELECT id FROM membership WHERE pelanggan_id = ? AND status = 'aktif'");
            $m->execute([$pid]);
            $memberId = $m->fetchColumn();
            $nilai = pengaturan_int('poin_hadir', 1);
            if ($memberId && $nilai > 0) {
                catat_poin($pdo, (int) $memberId, 'hadir', $nilai, ['presensi_id' => $presensiId, 'keterangan' => 'Hadir ' . $tgl, 'user_id' => $uid]);
                $poin = $nilai;
            }
        }
        $pdo->commit();
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($ex->getCode() === '23000') respon(false, 'Presensi ' . $s['nama_siswa'] . ' pada ' . tanggal_id($tgl) . ' sudah tercatat.', $back);
        error_log($ex->getMessage());
        respon(false, 'Presensi gagal disimpan. Silakan coba lagi.', $back);
    }
    respon(true, 'Presensi ' . $s['nama_siswa'] . ' (' . $status . ') tercatat' . ($poin > 0 ? ', +' . $poin . ' poin.' : '.'), $back, ['poin' => $poin]);
}

if ($aksi === 'buat_tagihan') {
    $periode = input('periode');
    $back = 'aktivitas/pembayaran.php?periode=' . urlencode($periode);
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode) || $periode > date('Y-m') || $periode < date('Y-m', strtotime('first day of -12 months'))) {
        respon(false, 'Periode tidak valid. Pilih bulan ini atau maksimal 12 bulan ke belakang.', 'aktivitas/pembayaran.php');
    }
    $tglJt = sprintf('%s-%02d', $periode, min(28, max(1, pengaturan_int('tanggal_jatuh_tempo', 10))));
    $akhir = date('Y-m-t', strtotime($periode . '-01'));
    $stmt = $pdo->prepare("INSERT INTO pembayaran (pelanggan_id, pendaftaran_id, periode, jatuh_tempo, jumlah_tagihan, diskon_persen, status, dicatat_oleh)
        SELECT p.id,
               d.id,
               :periode,
               :jt,
               COALESCE(d.harga_paket_snapshot + d.total_mapel_tambahan, pr.harga_paket, 0),
               COALESCE(l.diskon_persen, 0),
               'belum_bayar',
               :uid
          FROM pelanggan p
          LEFT JOIN pendaftaran d ON d.id = p.pendaftaran_aktif_id AND d.status = 'aktif'
          LEFT JOIN paket_bimbel pr ON pr.id = COALESCE(d.paket_id, p.program_id)
          LEFT JOIN membership m ON m.pelanggan_id = p.id AND m.status = 'aktif'
          LEFT JOIN level_member l ON l.id = m.level_id
         WHERE p.status = 'aktif' AND p.tanggal_daftar <= :akhir
           AND (d.id IS NOT NULL OR pr.id IS NOT NULL)
           AND NOT EXISTS (SELECT 1 FROM pembayaran b WHERE b.pelanggan_id = p.id AND b.periode = :periode2)");
    $stmt->execute(['periode' => $periode . '-01', 'jt' => $tglJt, 'uid' => $uid, 'akhir' => $akhir, 'periode2' => $periode . '-01']);
    $n = $stmt->rowCount();
    respon(true, $n > 0 ? $n . ' tagihan periode ' . $periode . ' berhasil dibuat.' : 'Semua siswa aktif sudah memiliki tagihan periode ' . $periode . '.', $back);
}

if ($aksi === 'bayar') {
    $id = (int) input('id');
    $metode = input('metode');
    $tglBayar = input('tanggal_bayar') ?: date('Y-m-d');
    $back = 'aktivitas/pembayaran.php' . (qs_kembali() !== '' ? '?' . qs_kembali() : '');
    if (!in_array($metode, ['tunai', 'transfer', 'qris'], true)) respon(false, 'Pilih metode pembayaran.', $back);
    if (!tanggal_valid($tglBayar)) respon(false, 'Tanggal bayar tidak valid atau melewati hari ini.', $back);

    $pesanPoin = '';
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT b.*, p.nama_siswa FROM pembayaran b JOIN pelanggan p ON p.id = b.pelanggan_id WHERE b.id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $b = $stmt->fetch();
        if (!$b || $b['status'] !== 'belum_bayar') {
            $pdo->rollBack();
            respon(false, 'Tagihan tidak ditemukan atau sudah lunas.', $back);
        }
        $jumlah = (float) $b['jumlah_tagihan'] - round((float) $b['jumlah_tagihan'] * (float) $b['diskon_persen'] / 100);
        $tepat = $tglBayar <= $b['jatuh_tempo'];
        $pdo->prepare("UPDATE pembayaran SET status = 'lunas', tanggal_bayar = ?, jumlah_bayar = ?, metode = ?, dicatat_oleh = ? WHERE id = ?")
            ->execute([$tglBayar, $jumlah, $metode, $uid, $id]);

        if (!$tepat) {
            $pesanPoin = ' Terlambat, tidak mendapat poin.';
        } else {
            $m = $pdo->prepare("SELECT id FROM membership WHERE pelanggan_id = ? AND status = 'aktif'");
            $m->execute([(int) $b['pelanggan_id']]);
            $memberId = $m->fetchColumn();
            $nilai = pengaturan_int('poin_bayar_tepat_waktu', 5);
            if ($memberId && $nilai > 0) {
                catat_poin($pdo, (int) $memberId, 'bayar', $nilai, ['pembayaran_id' => $id, 'keterangan' => 'Bayar tepat waktu ' . substr((string) $b['periode'], 0, 7), 'user_id' => $uid]);
                $pesanPoin = ' Tepat waktu, +' . $nilai . ' poin.';
            } else {
                $pesanPoin = ' Tepat waktu (bukan member aktif, tanpa poin).';
            }
        }
        $pdo->commit();
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log($ex->getMessage());
        respon(false, 'Pembayaran gagal disimpan. Silakan coba lagi.', $back);
    }
    respon(true, 'Pembayaran ' . $b['nama_siswa'] . ' ' . rupiah($jumlah) . ' tercatat.' . $pesanPoin, $back);
}

abort(400, 'Aksi tidak dikenal.');
