<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/form_helpers.php';

$idCalon = (int) input('id');
$stmt = db()->prepare('SELECT * FROM calon_pelanggan WHERE id = ?');
$stmt->execute([$idCalon]);
$data = $stmt->fetch();
if (!$data) {
    set_flash('danger', 'Data calon siswa tidak ditemukan.');
    redirect('calon_pelanggan/index.php');
}
if ($data['status'] === 'Berhasil Mendaftar') {
    set_flash('warning', 'Calon siswa yang sudah mendaftar diubah melalui menu Data Siswa.');
    redirect('calon_pelanggan/detail.php?id=' . $idCalon);
}
$stmt = db()->prepare('SELECT pemberi_id FROM referral WHERE calon_id = ? ORDER BY id DESC LIMIT 1');
$stmt->execute([$idCalon]);
$data['pemberi_id'] = (string) ($stmt->fetchColumn() ?: '');

$stmt = db()->prepare('SELECT id, nama_paket, jenjang FROM paket_bimbel WHERE aktif = 1 OR id = ? ORDER BY jenjang, nama_paket');
$stmt->execute([(int) $data['program_id']]);
$programs  = $stmt->fetchAll();
$siswaList = db()->query('SELECT id, nama_siswa, jenjang FROM pelanggan ORDER BY nama_siswa')->fetchAll();
$mode = 'edit';

$pageTitle = 'Edit Calon Siswa';
$activeMenu = 'calon_pelanggan';
$extraJs = ['assets/js/pelanggan.js', 'assets/js/calon.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head mb-3">
  <h1 class="h4 fw-bold mb-1">Edit Prospek &middot; <?= e($data['nama_siswa']) ?></h1>
  <p class="small text-muted mb-0">Perbarui kontak wali, minat jenjang, dan catatan follow-up calon siswa.</p>
</div>
<div class="card"><div class="card-body"><?php require __DIR__ . '/form.php'; ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
