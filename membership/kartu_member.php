<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

$id = (int) input('id');
$stmt = db()->prepare('SELECT m.*, p.nama_siswa, p.jenjang, l.nama_level, l.diskon_persen
                         FROM membership m JOIN pelanggan p ON p.id = m.pelanggan_id JOIN level_member l ON l.id = m.level_id WHERE m.id = ?');
$stmt->execute([$id]);
$m = $stmt->fetch();
if (!$m) {
    set_flash('danger', 'Membership tidak ditemukan.');
    redirect('membership/index.php');
}
$aktif = $m['status'] === 'aktif';

$pageTitle = 'Kartu Member';
$activeMenu = 'membership';
$extraCss = ['assets/css/membership.css'];
$extraJs = ['assets/js/vendor/qrcode.js', 'assets/js/kartu.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
  <div class="page-head mb-0">
    <h1 class="h4 fw-bold mb-1">Kartu Anggota Member</h1>
    <p class="small text-muted mb-0">Cetak kartu digital atau gunakan QR Code untuk presensi cepat siswa.</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-secondary" href="<?= e(url('membership/index.php')) ?>"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
    <a class="btn btn-outline-primary" href="<?= e(url('pelanggan/detail.php?id=' . (int) $m['pelanggan_id'])) ?>">Data siswa</a>
    <button class="btn btn-primary" type="button" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak kartu</button>
  </div>
</div>

<div class="card-stage">
  <div class="member-card" id="kartu">
    <div class="mc-top">
      <div class="mc-brand"><span class="mc-mark">N</span><span><b>Nalar Cendekia</b><small>Kartu Member Nalar Poin</small></span></div>
      <span class="mc-level mc-<?= e(strtolower($m['nama_level'])) ?>"><?= e($m['nama_level']) ?></span>
    </div>
    <div class="mc-body">
      <div class="mc-info">
        <div class="mc-name"><?= e($m['nama_siswa']) ?></div>
        <div class="mc-line"><span>Jenjang</span><b><?= e($m['jenjang']) ?></b></div>
        <div class="mc-line"><span>Poin</span><b><?= (int) $m['saldo_poin'] ?></b></div>
        <div class="mc-number"><?= e($m['nomor_member']) ?></div>
      </div>
      <div class="mc-qr" data-qr="<?= e($m['nomor_member']) ?>" aria-label="QR Code <?= e($m['nomor_member']) ?>"></div>
    </div>
  </div>
</div>

<div class="card no-print"><div class="card-body d-flex flex-wrap align-items-center gap-3">
  <span>Status membership: <span class="pill <?= $aktif ? 'good' : 'bad' ?>"><?= $aktif ? 'Aktif' : 'Nonaktif' ?></span></span>
  <span class="small text-muted">Bergabung <?= e(tanggal_id($m['tanggal_daftar'])) ?> &middot; diskon bulanan <?= e(rtrim(rtrim(number_format((float) $m['diskon_persen'], 2, ',', ''), '0'), ',')) ?>%</span>
  <span class="small text-muted ms-auto">QR Code berisi nomor member: <b><?= e($m['nomor_member']) ?></b></span>
</div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
