<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('tentor/honor.php');
}

csrf_verify();

$aksi = input('aksi');

// ------------------------------------------------------------
// 1. GENERATE / SIMPAN SLIP HONOR TENTOR
// ------------------------------------------------------------
if ($aksi === 'simpan_slip') {
    $tentorId     = (int) input('tentor_id');
    $periodeBulan = trim(input('periode_bulan'));
    $totalSesi    = (int) input('total_sesi');
    $tarifPerSesi = (int) input('tarif_per_sesi');
    $bonus        = (int) input('bonus');
    $potongan     = (int) input('potongan');
    $metodeBayar  = trim(input('metode_bayar')) ?: 'Transfer Bank';
    $catatan      = trim(input('catatan'));
    $status       = input('status') ?: 'dibayar';
    $tglBayar     = input('tanggal_bayar') ?: date('Y-m-d');

    if ($tentorId <= 0 || !preg_match('/^\d{4}-\d{2}$/', $periodeBulan)) {
        flash('error', 'Data tentor atau format periode bulan tidak valid.');
        redirect('tentor/honor.php');
    }

    $totalHonorSesi = $totalSesi * $tarifPerSesi;
    $totalDiterima  = max(0, $totalHonorSesi + $bonus - $potongan);

    // Cek apakah slip untuk periode ini sudah pernah dibuat
    $stmtCek = $pdo->prepare("SELECT id, kode_slip FROM honor_tentor WHERE tentor_id = ? AND periode_bulan = ?");
    $stmtCek->execute([$tentorId, $periodeBulan]);
    $ada = $stmtCek->fetch();

    try {
        if ($ada) {
            $stmtUpd = $pdo->prepare("
                UPDATE honor_tentor
                SET total_sesi = ?, tarif_per_sesi = ?, total_honor_sesi = ?, bonus = ?, potongan = ?, total_diterima = ?,
                    status = ?, tanggal_bayar = ?, metode_bayar = ?, catatan = ?
                WHERE id = ?
            ");
            $stmtUpd->execute([
                $totalSesi,
                $tarifPerSesi,
                $totalHonorSesi,
                $bonus,
                $potongan,
                $totalDiterima,
                $status,
                $tglBayar,
                $metodeBayar,
                $catatan ?: null,
                $ada['id']
            ]);
            $slipId = (int) $ada['id'];
            flash('success', "Slip honor {$ada['kode_slip']} berhasil diperbarui.");
        } else {
            // Generate kode unik
            $prefix = 'HON-' . str_replace('-', '', $periodeBulan) . '-';
            $nextSeq = (int) $pdo->query("SELECT COUNT(*) FROM honor_tentor WHERE periode_bulan = " . $pdo->quote($periodeBulan))->fetchColumn() + 1;
            $kodeSlip = $prefix . str_pad((string)$nextSeq, 3, '0', STR_PAD_LEFT);

            $stmtIns = $pdo->prepare("
                INSERT INTO honor_tentor (kode_slip, tentor_id, periode_bulan, total_sesi, tarif_per_sesi, total_honor_sesi, bonus, potongan, total_diterima, status, tanggal_bayar, metode_bayar, catatan)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmtIns->execute([
                $kodeSlip,
                $tentorId,
                $periodeBulan,
                $totalSesi,
                $tarifPerSesi,
                $totalHonorSesi,
                $bonus,
                $potongan,
                $totalDiterima,
                $status,
                $tglBayar,
                $metodeBayar,
                $catatan ?: null
            ]);
            $slipId = (int) $pdo->lastInsertId();
            flash('success', "Slip honor {$kodeSlip} berhasil diterbitkan.");
        }

        redirect('tentor/slip.php?id=' . $slipId);
    } catch (Throwable $e) {
        flash('error', 'Gagal memproses slip honor: ' . $e->getMessage());
        redirect('tentor/honor.php?periode=' . $periodeBulan);
    }
}

// ------------------------------------------------------------
// 2. HAPUS SLIP
// ------------------------------------------------------------
if ($aksi === 'hapus_slip') {
    $id = (int) input('id');
    if ($id > 0) {
        $pdo->prepare("DELETE FROM honor_tentor WHERE id = ?")->execute([$id]);
        flash('success', 'Slip honor berhasil dihapus.');
    }
    redirect('tentor/honor.php');
}

flash('error', 'Aksi tidak valid.');
redirect('tentor/honor.php');
