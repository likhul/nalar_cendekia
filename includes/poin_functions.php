<?php
declare(strict_types=1);

// Inti pengelolaan Nalar Poin. Dipakai membership, presensi, pembayaran, referral, dan penukaran poin.

const JENIS_POIN = ['bonus_daftar', 'hadir', 'bayar', 'referral', 'tukar', 'penyesuaian'];

/** Level tertinggi yang batas poinnya terpenuhi oleh total poin yang pernah diperoleh. */
function level_untuk_poin(PDO $pdo, int $totalDiperoleh): array
{
    $stmt = $pdo->prepare('SELECT * FROM level_member WHERE min_poin <= ? ORDER BY min_poin DESC LIMIT 1');
    $stmt->execute([$totalDiperoleh]);
    $level = $stmt->fetch();
    if (!$level) {
        throw new RuntimeException('Konfigurasi level member tidak ditemukan.');
    }
    return $level;
}

/**
 * Mencatat satu transaksi poin, lalu memperbarui saldo, total diperoleh, dan level member.
 * WAJIB dipanggil di dalam transaksi database milik pemanggil.
 * $jumlah positif = tambah, negatif = pakai (saldo tidak boleh negatif).
 * $ref: presensi_id, pembayaran_id, referral_id, kunci_unik, keterangan, user_id (semua opsional).
 * Poin ganda ditolak oleh UNIQUE key database (PDOException kode 23000).
 */
function catat_poin(PDO $pdo, int $membershipId, string $jenis, int $jumlah, array $ref = []): void
{
    if (!in_array($jenis, JENIS_POIN, true) || $jumlah === 0) {
        throw new InvalidArgumentException('Jenis atau jumlah poin tidak valid.');
    }
    $stmt = $pdo->prepare('SELECT saldo_poin, total_diperoleh FROM membership WHERE id = ? FOR UPDATE');
    $stmt->execute([$membershipId]);
    $m = $stmt->fetch();
    if (!$m) {
        throw new RuntimeException('Membership tidak ditemukan.');
    }
    $saldo = (int) $m['saldo_poin'] + $jumlah;
    if ($saldo < 0) {
        throw new RuntimeException('Saldo poin tidak mencukupi.');
    }
    $total = (int) $m['total_diperoleh'] + max(0, $jumlah);

    $pdo->prepare('INSERT INTO poin (membership_id, jenis, jumlah, presensi_id, pembayaran_id, referral_id, kunci_unik, keterangan, dicatat_oleh)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$membershipId, $jenis, $jumlah, $ref['presensi_id'] ?? null, $ref['pembayaran_id'] ?? null, $ref['referral_id'] ?? null,
                   $ref['kunci_unik'] ?? null, $ref['keterangan'] ?? null, $ref['user_id'] ?? null]);

    $level = level_untuk_poin($pdo, $total);
    $pdo->prepare('UPDATE membership SET saldo_poin = ?, total_diperoleh = ?, level_id = ? WHERE id = ?')
        ->execute([$saldo, $total, (int) $level['id'], $membershipId]);
}

const LABEL_JENIS_POIN = [
    'bonus_daftar' => 'Bonus pendaftaran', 'hadir' => 'Kehadiran', 'bayar' => 'Bayar tepat waktu',
    'referral' => 'Referral', 'tukar' => 'Penukaran poin', 'penyesuaian' => 'Penyesuaian admin',
];

/** 7,50 menjadi "7,5"; 5,00 menjadi "5". */
function format_persen($persen): string
{
    return rtrim(rtrim(number_format((float) $persen, 2, ',', ''), '0'), ',');
}

/** Diskon biaya bulanan (persen) sesuai level member aktif; 0 jika bukan member aktif. */
function diskon_member(PDO $pdo, int $pelangganId): float
{
    $stmt = $pdo->prepare("SELECT l.diskon_persen FROM membership m JOIN level_member l ON l.id = m.level_id WHERE m.pelanggan_id = ? AND m.status = 'aktif'");
    $stmt->execute([$pelangganId]);
    return (float) ($stmt->fetchColumn() ?: 0);
}

/** Tagihan bulanan siswa: biaya program dikurangi diskon level. Null jika siswa belum punya program. */
function hitung_tagihan(PDO $pdo, int $pelangganId): ?array
{
    $stmt = $pdo->prepare('SELECT pr.harga_paket FROM pelanggan p JOIN paket_bimbel pr ON pr.id = p.program_id WHERE p.id = ?');
    $stmt->execute([$pelangganId]);
    $biaya = $stmt->fetchColumn();
    if ($biaya === false) {
        return null;
    }
    $persen = diskon_member($pdo, $pelangganId);
    $potongan = round((float) $biaya * $persen / 100);
    return ['biaya' => (float) $biaya, 'diskon_persen' => $persen, 'potongan' => $potongan, 'bayar' => (float) $biaya - $potongan];
}

/**
 * Otomatis menambah Nalar Poin untuk kehadiran siswa aktif pada sesi bimbingan.
 * Dipanggil dari presensi mandiri QR tentor, scan lobi, atau admin.
 */
function tambah_poin_presensi(PDO $pdo, int $pelangganId, string $tanggal, ?int $presensiId = null): bool
{
    $stmtM = $pdo->prepare("SELECT id FROM membership WHERE pelanggan_id = ? AND status = 'aktif'");
    $stmtM->execute([$pelangganId]);
    $memberId = (int) $stmtM->fetchColumn();
    if ($memberId <= 0) {
        return false;
    }

    $kunciUnik = 'hadir:' . $memberId . ':' . $tanggal;
    $stmtCek = $pdo->prepare("SELECT id FROM poin WHERE membership_id = ? AND kunci_unik = ?");
    $stmtCek->execute([$memberId, $kunciUnik]);
    if ($stmtCek->fetchColumn()) {
        return false; // Poin hari ini sudah pernah didapat
    }

    $nilaiPoin = 1;
    if (function_exists('pengaturan_int')) {
        $nilaiPoin = max(1, pengaturan_int('poin_hadir', 1));
    }

    try {
        catat_poin($pdo, $memberId, 'hadir', $nilaiPoin, [
            'presensi_id' => $presensiId,
            'kunci_unik'  => $kunciUnik,
            'keterangan'  => 'Kehadiran sesi ' . $tanggal,
        ]);
        return true;
    } catch (Throwable $e) {
        error_log('Gagal menambah poin kehadiran: ' . $e->getMessage());
        return false;
    }
}
