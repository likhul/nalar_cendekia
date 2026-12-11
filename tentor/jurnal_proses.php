<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('tentor/portal.php');
}

$aksi = input('aksi');

// ------------------------------------------------------------
// 1. SIMPAN JURNAL & PRESENSI KELAS
// ------------------------------------------------------------
if ($aksi === 'simpan_jurnal') {
    // Keamanan: Jika bukan admin, paksa ID tentor dari session yang sah
    if (empty($_SESSION['user_id'])) {
        if (empty($_SESSION['tentor_id'])) {
            redirect('tentor/login.php');
        }
        $tentorId = (int) $_SESSION['tentor_id'];
    } else {
        $tentorId = (int) input('tentor_id');
    }

    $kelasId    = (int) input('kelas_id');
    $tanggal    = input('tanggal') ?: date('Y-m-d');
    $jamMulai   = input('jam_mulai') ?: date('H:i');
    $jamSelesai = input('jam_selesai') ?: date('H:i', strtotime('+90 minutes'));
    $materi     = trim(input('materi'));
    $catatan    = trim(input('catatan'));
    $presensi   = $_POST['presensi'] ?? []; // Array [pelanggan_id => 'hadir'|'izin'|'sakit'|'alpa']

    if ($tentorId <= 0 || $materi === '') {
        flash('error', 'Tentor dan materi pembahasan bimbingan wajib diisi.');
        redirect('tentor/portal.php?id=' . $tentorId);
    }

    $totalSiswa = count($presensi);
    $totalHadir = 0;
    foreach ($presensi as $st) {
        if ($st === 'hadir') {
            $totalHadir++;
        }
    }

    try {
        $pdo->beginTransaction();

        // 1. Simpan ke jurnal_mengajar
        $stmtJ = $pdo->prepare("
            INSERT INTO jurnal_mengajar (tentor_id, kelas_id, tanggal, jam_mulai, jam_selesai, materi, catatan, jml_siswa_hadir, jml_siswa_total, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'selesai')
        ");
        $stmtJ->execute([
            $tentorId,
            $kelasId > 0 ? $kelasId : null,
            $tanggal,
            $jamMulai,
            $jamSelesai,
            $materi,
            $catatan ?: null,
            $totalHadir,
            $totalSiswa,
        ]);
        $jurnalId = (int) $pdo->lastInsertId();

        // 2. Simpan presensi riil siswa ke tabel presensi (CRM)
        if (!empty($presensi)) {
            $stmtCekPr = $pdo->prepare("SELECT id FROM presensi WHERE pelanggan_id = ? AND tanggal = ?");
            $stmtInsPr = $pdo->prepare("INSERT INTO presensi (pelanggan_id, tanggal, status, catatan) VALUES (?, ?, ?, ?)");
            $stmtUpdPr = $pdo->prepare("UPDATE presensi SET status = ?, catatan = ? WHERE id = ?");

            // Ambil point function jika ada
            if (file_exists(__DIR__ . '/../includes/poin_functions.php')) {
                require_once __DIR__ . '/../includes/poin_functions.php';
            }

            foreach ($presensi as $pelangganId => $statusPresensi) {
                $pId = (int) $pelangganId;
                if ($pId <= 0) continue;

                $stVal = in_array($statusPresensi, ['hadir', 'izin', 'sakit', 'alpa'], true) ? $statusPresensi : 'hadir';
                $catatanPr = 'Sesi: ' . $materi . ($kelasId > 0 ? ' (Rombel ID #' . $kelasId . ')' : '');

                $stmtCekPr->execute([$pId, $tanggal]);
                $adaId = $stmtCekPr->fetchColumn();

                if ($adaId) {
                    $prId = (int) $adaId;
                    $stmtUpdPr->execute([$stVal, $catatanPr, $prId]);
                } else {
                    $stmtInsPr->execute([$pId, $tanggal, $stVal, $catatanPr]);
                    $prId = (int) $pdo->lastInsertId();
                }

                // Tambah Nalar Poin jika statusnya hadir
                if ($stVal === 'hadir' && function_exists('tambah_poin_presensi')) {
                    try {
                        tambah_poin_presensi($pdo, $pId, $tanggal, $prId);
                    } catch (Throwable $e) {}
                }
            }
        }

        $pdo->commit();
        flash('success', "Jurnal mengajar dan presensi {$totalHadir}/{$totalSiswa} siswa berhasil disimpan!");
        redirect('tentor/portal.php?id=' . $tentorId . '&tab=jurnal');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash('error', 'Gagal menyimpan jurnal mengajar: ' . $e->getMessage());
        redirect('tentor/portal.php?id=' . $tentorId);
    }
}

flash('error', 'Aksi tidak valid.');
redirect('tentor/portal.php');
