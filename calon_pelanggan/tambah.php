<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/form_helpers.php';

$programs  = db()->query('SELECT id, nama_paket, jenjang FROM paket_bimbel WHERE aktif = 1 ORDER BY jenjang, nama_paket')->fetchAll();
$siswaList = db()->query('SELECT id, nama_siswa, jenjang FROM pelanggan ORDER BY nama_siswa')->fetchAll();
$mode = 'tambah';
$data = [];

$pageTitle = 'Tambah Calon Siswa';
$activeMenu = 'calon_pelanggan';
$extraJs = ['assets/js/pelanggan.js', 'assets/js/calon.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head mb-3">
  <h1 class="h4 fw-bold mb-1">Tambah Calon Siswa (Prospek)</h1>
  <p class="small text-muted mb-0">Catat prospek calon siswa baru untuk dimasukkan ke dalam pipeline follow-up.</p>
</div>
<div class="card"><div class="card-body"><?php require __DIR__ . '/form.php'; ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
