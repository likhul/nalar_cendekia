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
