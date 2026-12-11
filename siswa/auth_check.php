<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/poin_functions.php';

$pdo = db();
$siswaId = (int) ($_SESSION['siswa_id'] ?? 0);
$isPreview = false;

// Jika admin sedang login dan ingin melihat pratinjau dashboard siswa tertentu
if ($siswaId <= 0 && !empty($_SESSION['user_id']) && !empty($_GET['id'])) {
    $siswaId = (int) $_GET['id'];
    $isPreview = true;
}

if ($siswaId <= 0) {
    redirect('siswa/login.php');
}

// Ambil data siswa
$stmt = $pdo->prepare('
    SELECT p.*, pb.nama_paket, pb.harga_paket,
           j.kode AS jenjang_kode, j.nama AS jenjang_nama
    FROM pelanggan p
    LEFT JOIN paket_bimbel pb ON pb.id = p.program_id
    LEFT JOIN jenjang_pendidikan j ON j.id = p.jenjang_id
    WHERE p.id = ?
');
$stmt->execute([$siswaId]);
$siswa = $stmt->fetch();

if (!$siswa) {
    unset($_SESSION['siswa_id']);
    redirect('siswa/login.php');
}

// Ambil data membership Nalar Poin jika ada
$stmtM = $pdo->prepare('
    SELECT m.*, l.nama_level, l.diskon_persen, l.min_poin
    FROM membership m
    JOIN level_member l ON l.id = m.level_id
    WHERE m.pelanggan_id = ?
');
$stmtM->execute([$siswaId]);
$membership = $stmtM->fetch();

// Level berikutnya
$nextLevel = false;
if ($membership) {
    $stmtNL = $pdo->prepare('SELECT nama_level, min_poin FROM level_member WHERE min_poin > ? ORDER BY min_poin LIMIT 1');
    $stmtNL->execute([(int) $membership['total_diperoleh']]);
    $nextLevel = $stmtNL->fetch();
}
