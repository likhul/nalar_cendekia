<?php
declare(strict_types=1);

// Query CRM yang dipakai bersama beberapa modul (dashboard, retensi, winback, segmentasi)

const ALASAN_BERHENTI = ['Lulus atau naik jenjang', 'Jadwal sekolah bentrok', 'Biaya', 'Kurang cocok dengan program', 'Pindah tempat tinggal', 'Lainnya', 'Belum diketahui'];

/**
 * Memantau seluruh siswa aktif dan menilai tingkat risikonya. Aturan dibaca dari tabel pengaturan.
 * level 'berisiko'  : tidak hadir lebih dari risiko_hari_tanpa_hadir hari (atau belum pernah hadir),
 *                     atau telat/belum bayar >= risiko_telat_bayar kali dalam risiko_periode_bulan bulan terakhir.
 * level 'perhatian' : belum berisiko tetapi absen lebih dari setengah batas, pernah telat bayar,
 *                     alpa dalam 30 hari, atau punya keluhan yang belum selesai.
 * level 'aman'      : selain itu.
 * Setiap baris memuat 'alasan' (array teks) dan 'hari_absen' (null jika belum pernah hadir).
 */
function pantau_siswa(): array
{
    $hari  = pengaturan_int('risiko_hari_tanpa_hadir', 14);
    $telat = pengaturan_int('risiko_telat_bayar', 2);
    $bulan = max(1, pengaturan_int('risiko_periode_bulan', 3));
    $awal  = date('Y-m-01', strtotime('first day of -' . ($bulan - 1) . ' months'));

    $stmt = db()->prepare("SELECT p.id, p.nama_siswa, p.jenjang, p.nama_wali, p.no_telepon, p.tanggal_daftar, m.nomor_member, l.nama_level,
          (SELECT MAX(pr.tanggal) FROM presensi pr WHERE pr.pelanggan_id = p.id AND pr.status = 'hadir') AS terakhir_hadir,
          (SELECT COUNT(*) FROM presensi pr WHERE pr.pelanggan_id = p.id AND pr.status = 'hadir' AND pr.tanggal >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)) AS hadir_30,
          (SELECT COUNT(*) FROM presensi pr WHERE pr.pelanggan_id = p.id AND pr.status = 'alpa' AND pr.tanggal >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)) AS alpa_30,
          (SELECT COUNT(*) FROM pembayaran b WHERE b.pelanggan_id = p.id AND b.periode >= :awal
              AND ((b.status = 'lunas' AND b.tanggal_bayar > b.jatuh_tempo) OR (b.status = 'belum_bayar' AND b.jatuh_tempo < CURDATE()))) AS telat_bayar,
          (SELECT MAX(i.tanggal) FROM interaksi i WHERE i.pelanggan_id = p.id) AS kontak_terakhir,
          (SELECT COUNT(*) FROM keluhan k WHERE k.pelanggan_id = p.id AND k.status <> 'Selesai') AS keluhan_terbuka
        FROM pelanggan p
        LEFT JOIN membership m ON m.pelanggan_id = p.id
        LEFT JOIN level_member l ON l.id = m.level_id
        WHERE p.status = 'aktif'");
    $stmt->execute(['awal' => $awal]);
    $rows = $stmt->fetchAll();

    $today = new DateTime('today');
    foreach ($rows as &$r) {
        $r['hari_absen'] = $r['terakhir_hadir'] === null ? null : (int) $today->diff(new DateTime($r['terakhir_hadir']))->days;
        // Lama tanpa kehadiran dihitung dari kehadiran terakhir, atau dari tanggal daftar jika belum pernah hadir
        $lama = $r['hari_absen'] ?? (int) $today->diff(new DateTime($r['tanggal_daftar']))->days;
        $teksAbsen = $r['hari_absen'] === null ? 'Belum pernah hadir' : 'Tidak hadir ' . $r['hari_absen'] . ' hari';
        $nTelat = (int) $r['telat_bayar'];

        $r['alasan'] = [];
        if ($lama > $hari || $nTelat >= $telat) {
            $r['level'] = 'berisiko';
            if ($lama > $hari) $r['alasan'][] = $teksAbsen;
            if ($nTelat >= $telat) $r['alasan'][] = 'Telat/belum bayar ' . $nTelat . 'x';
        } else {
            if ($lama > intdiv($hari, 2)) $r['alasan'][] = $teksAbsen;
            if ($nTelat >= 1) $r['alasan'][] = 'Telat/belum bayar ' . $nTelat . 'x';
            if ((int) $r['alpa_30'] >= 1) $r['alasan'][] = 'Alpa ' . (int) $r['alpa_30'] . 'x (30 hari)';
            if ((int) $r['keluhan_terbuka'] >= 1) $r['alasan'][] = 'Keluhan belum selesai ' . (int) $r['keluhan_terbuka'] . 'x';
            $r['level'] = $r['alasan'] ? 'perhatian' : 'aman';
        }
    }
    unset($r);

    $urut = ['berisiko' => 0, 'perhatian' => 1, 'aman' => 2];
    usort($rows, static function (array $a, array $b) use ($urut): int {
        return [$urut[$a['level']], -(int) $a['telat_bayar'], $a['hari_absen'] === null ? 0 : 1, -(int) $a['hari_absen'], $a['nama_siswa']]
           <=> [$urut[$b['level']], -(int) $b['telat_bayar'], $b['hari_absen'] === null ? 0 : 1, -(int) $b['hari_absen'], $b['nama_siswa']];
    });
    return $rows;
}

/** Siswa aktif yang berisiko berhenti (subset pantau_siswa). Opsional dibatasi $limit baris. */
function siswa_berisiko(int $limit = 0): array
{
    $rows = array_values(array_filter(pantau_siswa(), static fn(array $r): bool => $r['level'] === 'berisiko'));
    return $limit > 0 ? array_slice($rows, 0, $limit) : $rows;
}

/** Tautan WhatsApp dari nomor telepon lokal (08xx menjadi 628xx). */
function wa_link(string $telp): string
{
    $d = preg_replace('/\D+/', '', $telp);
    if (str_starts_with($d, '0')) {
        $d = '62' . substr($d, 1);
    }
    return 'https://wa.me/' . $d;
}

/**
 * Mengubah status siswa dan menyelaraskan winback serta membership. Panggil di dalam transaksi.
 * Aktif -> tidak_aktif : buat catatan winback (riwayat tidak dihapus) dan nonaktifkan membership.
 * Tidak_aktif -> aktif : tandai winback terbaru "Kembali Aktif" dan aktifkan lagi membership (saldo poin tetap).
 */
function set_status_siswa(PDO $pdo, int $id, string $baru, int $userId, string $alasan = 'Belum diketahui', ?string $catatan = null): bool
{
    $stmt = $pdo->prepare('SELECT status FROM pelanggan WHERE id = ? FOR UPDATE');
    $stmt->execute([$id]);
    $lama = $stmt->fetchColumn();
    if ($lama === false || $lama === $baru || !in_array($baru, ['aktif', 'tidak_aktif'], true)) {
        return false;
    }
    $pdo->prepare('UPDATE pelanggan SET status = ? WHERE id = ?')->execute([$baru, $id]);
    if ($baru === 'tidak_aktif') {
        $pdo->prepare("INSERT INTO winback (pelanggan_id, tanggal_berhenti, alasan_berhenti, status_tindak_lanjut, catatan, ditangani_oleh) VALUES (?, CURDATE(), ?, 'Belum Dihubungi', ?, ?)")
            ->execute([$id, in_array($alasan, ALASAN_BERHENTI, true) ? $alasan : 'Belum diketahui', $catatan, $userId]);
        $pdo->prepare("UPDATE membership SET status = 'nonaktif' WHERE pelanggan_id = ?")->execute([$id]);
    } else {
        $pdo->prepare("UPDATE winback SET status_tindak_lanjut = 'Kembali Aktif' WHERE pelanggan_id = ? AND status_tindak_lanjut <> 'Kembali Aktif' ORDER BY id DESC LIMIT 1")->execute([$id]);
        $pdo->prepare("UPDATE membership SET status = 'aktif' WHERE pelanggan_id = ?")->execute([$id]);
    }
    return true;
}

/**
 * Tujuh segmen pelanggan beserta jumlah dan contoh anggota (diambil langsung dari database).
 * Satu siswa dapat masuk lebih dari satu segmen (misalnya Bronze dan Berisiko berhenti).
 * Kunci tiap segmen: key, nama, jumlah, sampel [nama, url], link, level (khusus segmen level member).
 */
function segmen_pelanggan(int $sampel = 5): array
{
    $pdo = db();
    $hasil = [];

    $stmt = $pdo->query("SELECT id, nama_siswa FROM calon_pelanggan WHERE status NOT IN ('Berhasil Mendaftar','Tidak Melanjutkan') ORDER BY updated_at DESC, id DESC");
    $rows = $stmt->fetchAll();
    $hasil[] = ['key' => 'calon', 'nama' => 'Calon siswa', 'jumlah' => count($rows), 'link' => 'calon_pelanggan/index.php',
        'sampel' => array_map(static fn($r) => ['nama' => $r['nama_siswa'], 'url' => url('calon_pelanggan/detail.php?id=' . $r['id'])], array_slice($rows, 0, $sampel))];

    $rows = $pdo->query("SELECT p.id, p.nama_siswa FROM pelanggan p LEFT JOIN membership m ON m.pelanggan_id = p.id
                          WHERE p.status = 'aktif' AND (m.id IS NULL OR m.status <> 'aktif') ORDER BY p.nama_siswa")->fetchAll();
    $hasil[] = ['key' => 'reguler', 'nama' => 'Siswa reguler', 'jumlah' => count($rows), 'link' => 'pelanggan/index.php?status=aktif&member=tidak',
        'sampel' => array_map(static fn($r) => ['nama' => $r['nama_siswa'], 'url' => url('pelanggan/detail.php?id=' . $r['id'])], array_slice($rows, 0, $sampel))];

    foreach ($pdo->query('SELECT id, nama_level FROM level_member ORDER BY min_poin')->fetchAll() as $lv) {
        $stmt = $pdo->prepare("SELECT p.id, p.nama_siswa FROM membership m JOIN pelanggan p ON p.id = m.pelanggan_id
                                WHERE m.level_id = ? AND m.status = 'aktif' AND p.status = 'aktif' ORDER BY m.total_diperoleh DESC, p.nama_siswa");
        $stmt->execute([(int) $lv['id']]);
        $rows = $stmt->fetchAll();
        $hasil[] = ['key' => 'level', 'level' => $lv['nama_level'], 'nama' => 'Member ' . $lv['nama_level'], 'jumlah' => count($rows),
            'link' => 'membership/index.php?status=aktif&level=' . (int) $lv['id'],
            'sampel' => array_map(static fn($r) => ['nama' => $r['nama_siswa'], 'url' => url('pelanggan/detail.php?id=' . $r['id'])], array_slice($rows, 0, $sampel))];
    }

    $rows = siswa_berisiko();
    $hasil[] = ['key' => 'berisiko', 'nama' => 'Siswa berisiko berhenti', 'jumlah' => count($rows), 'link' => 'retensi/index.php?level=berisiko',
        'sampel' => array_map(static fn($r) => ['nama' => $r['nama_siswa'], 'url' => url('pelanggan/detail.php?id=' . $r['id'])], array_slice($rows, 0, $sampel))];

    $rows = $pdo->query("SELECT id, nama_siswa FROM pelanggan WHERE status = 'tidak_aktif' ORDER BY id DESC")->fetchAll();
    $hasil[] = ['key' => 'mantan', 'nama' => 'Mantan siswa', 'jumlah' => count($rows), 'link' => 'winback/index.php',
        'sampel' => array_map(static fn($r) => ['nama' => $r['nama_siswa'], 'url' => url('pelanggan/detail.php?id=' . $r['id'])], array_slice($rows, 0, $sampel))];

    return $hasil;
}

/**
 * Posisi pelanggan saat ini pada 6 tahap perjalanan (setiap orang hanya di satu tahap).
 * Calon siswa: Lead Baru/Dihubungi = Awareness, Berminat = Interest, Pendaftaran = Registration.
 * Siswa aktif : Retention  = member aktif dengan >= 2 pembayaran lunas (periode berbeda),
 *               Loyalty    = member aktif dengan total poin melebihi bonus pendaftaran,
 *               Active Student = selain itu.
 * 'keluar' berisi calon yang tidak melanjutkan dan mantan siswa (di luar perjalanan).
 */
function tahap_journey(): array
{
    $pdo = db();
    $bonus = pengaturan_int('poin_bonus_daftar', 10);
    $tahap = ['Awareness' => [], 'Interest' => [], 'Registration' => [], 'Active Student' => [], 'Loyalty' => [], 'Retention' => []];
    $peta = ['Lead Baru' => 'Awareness', 'Dihubungi' => 'Awareness', 'Berminat' => 'Interest', 'Pendaftaran' => 'Registration'];

    $stmt = $pdo->query("SELECT id, nama_siswa, status FROM calon_pelanggan WHERE status IN ('Lead Baru','Dihubungi','Berminat','Pendaftaran') ORDER BY updated_at DESC, id DESC");
    foreach ($stmt->fetchAll() as $c) {
        $tahap[$peta[$c['status']]][] = ['nama' => $c['nama_siswa'], 'info' => 'Calon, ' . $c['status'], 'url' => url('calon_pelanggan/detail.php?id=' . $c['id'])];
    }

    $stmt = $pdo->query("SELECT p.id, p.nama_siswa, (m.id IS NOT NULL AND m.status = 'aktif') AS member_aktif, COALESCE(m.total_diperoleh, 0) AS total_poin,
            (SELECT COUNT(DISTINCT b.periode) FROM pembayaran b WHERE b.pelanggan_id = p.id AND b.status = 'lunas') AS lunas
          FROM pelanggan p LEFT JOIN membership m ON m.pelanggan_id = p.id WHERE p.status = 'aktif' ORDER BY p.nama_siswa");
    foreach ($stmt->fetchAll() as $s) {
        if ($s['member_aktif'] && (int) $s['lunas'] >= 2) { $k = 'Retention'; }
        elseif ($s['member_aktif'] && (int) $s['total_poin'] > $bonus) { $k = 'Loyalty'; }
        else { $k = 'Active Student'; }
        $tahap[$k][] = ['nama' => $s['nama_siswa'], 'info' => 'Siswa aktif', 'url' => url('pelanggan/detail.php?id=' . $s['id'])];
    }

    return ['tahap' => $tahap, 'keluar' => [
        'calon' => (int) $pdo->query("SELECT COUNT(*) FROM calon_pelanggan WHERE status = 'Tidak Melanjutkan'")->fetchColumn(),
        'mantan' => (int) $pdo->query("SELECT COUNT(*) FROM pelanggan WHERE status = 'tidak_aktif'")->fetchColumn(),
    ]];
}

const KATEGORI_KELUHAN = ['Pengajar', 'Jadwal', 'Biaya dan Pembayaran', 'Fasilitas', 'Poin dan Membership', 'Lainnya'];
const JENIS_INTERAKSI = ['WhatsApp', 'Langsung', 'Media Sosial', 'Telepon', 'Pertanyaan', 'Keluhan'];

/**
 * Membuat keluhan baru (status Baru). Bila $catatInteraksi true, otomatis dicatat juga sebagai interaksi
 * jenis Keluhan agar muncul di riwayat touchpoint pelanggan. Panggil di dalam transaksi.
 * Mengembalikan id keluhan.
 */
function buat_keluhan(PDO $pdo, int $pelangganId, string $tanggal, string $kategori, string $deskripsi, int $userId, bool $catatInteraksi = true): int
{
    $pdo->prepare("INSERT INTO keluhan (pelanggan_id, tanggal, kategori, deskripsi, status) VALUES (?, ?, ?, ?, 'Baru')")
        ->execute([$pelangganId, $tanggal, $kategori, $deskripsi]);
    $id = (int) $pdo->lastInsertId();
    if ($catatInteraksi) {
        $waktu = $tanggal === date('Y-m-d') ? date('Y-m-d H:i:s') : $tanggal . ' 12:00:00';
        $pdo->prepare("INSERT INTO interaksi (pelanggan_id, tanggal, jenis, catatan, dicatat_oleh) VALUES (?, ?, 'Keluhan', ?, ?)")
            ->execute([$pelangganId, $waktu, mb_substr('Keluhan ' . $kategori . ': ' . $deskripsi, 0, 1000, 'UTF-8'), $userId]);
    }
    return $id;
}