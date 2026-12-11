<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/form_helpers.php';

$idSiswa = (int) input('id');
$stmt = db()->prepare('SELECT * FROM pelanggan WHERE id = ?');
$stmt->execute([$idSiswa]);
$data = $stmt->fetch();
if (!$data) {
    set_flash('danger', 'Data siswa tidak ditemukan.');
    redirect('pelanggan/index.php');
}

$stmt = db()->prepare('SELECT id, nama_paket, jenjang, harga_paket FROM paket_bimbel WHERE aktif = 1 OR id = ? ORDER BY jenjang, nama_paket');
$stmt->execute([(int) $data['program_id']]);
$programs = $stmt->fetchAll();
$mode = 'edit';

$pageTitle = 'Edit Siswa';
$activeMenu = 'pelanggan';
$extraJs = ['assets/js/pelanggan.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head mb-3">
  <h1 class="h4 fw-bold mb-1">Edit Siswa &middot; <?= e($data['nama_siswa']) ?></h1>
  <p class="small text-muted mb-0">Perbarui profil siswa, sekolah, dan nomor kontak orang tua/wali.</p>
</div>
<div class="card"><div class="card-body"><?php require __DIR__ . '/form.php'; ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
