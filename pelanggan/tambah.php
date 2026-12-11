<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/form_helpers.php';

$programs = db()->query("SELECT id, nama_paket, jenjang, harga_paket FROM paket_bimbel WHERE aktif = 1 ORDER BY jenjang, nama_paket")->fetchAll();
$mode = 'tambah';
$data = [];

$pageTitle = 'Tambah Siswa';
$activeMenu = 'pelanggan';
$extraJs = ['assets/js/pelanggan.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head mb-3">
  <h1 class="h4 fw-bold mb-1">Tambah Siswa Baru</h1>
  <p class="small text-muted mb-0">Catat identitas siswa, jenjang sekolah, dan data kontak orang tua/wali.</p>
</div>
<div class="card"><div class="card-body"><?php require __DIR__ . '/form.php'; ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
