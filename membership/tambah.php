<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/form_helpers.php';

$kandidat = db()->query("SELECT p.id, p.nama_siswa, p.jenjang FROM pelanggan p LEFT JOIN membership m ON m.pelanggan_id = p.id
                         WHERE m.id IS NULL AND p.status = 'aktif' ORDER BY p.nama_siswa")->fetchAll();
$dipilih = old_val('pelanggan_id', (string) (int) input('pelanggan_id'));
$bonus = pengaturan_int('poin_bonus_daftar', 10);

$pageTitle = 'Daftar Member';
$activeMenu = 'membership';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head mb-3">
  <h1 class="h4 fw-bold mb-1">Daftarkan Member Baru</h1>
  <p class="small text-muted mb-0">Siswa aktif akan memperoleh nomor kartu member unik dan bonus <?= $bonus ?> Nalar Poin pendaftaran.</p>
</div>
<div class="row g-3">
  <div class="col-lg-7"><div class="card"><div class="card-body">
    <?php if (!$kandidat): ?>
      <div class="empty-state"><i class="bi bi-check2-circle"></i>Semua siswa aktif sudah menjadi member.</div>
    <?php else: ?>
    <form method="post" action="<?= e(url('membership/proses.php')) ?>" class="needs-validation" data-loading novalidate>
      <?= csrf_field() ?><input type="hidden" name="aksi" value="daftar">
      <div class="mb-3">
        <label class="form-label fw-semibold small" for="pelanggan_id">Siswa</label>
        <select class="form-select ts-select<?= form_error('pelanggan_id') ? ' is-invalid' : '' ?>" id="pelanggan_id" name="pelanggan_id" required>
          <option value="">Cari atau pilih siswa</option>
          <?php foreach ($kandidat as $k): ?>
            <option value="<?= (int) $k['id'] ?>" <?= $dipilih === (string) $k['id'] ? 'selected' : '' ?>><?= e($k['nama_siswa']) ?> (<?= e($k['jenjang']) ?>)</option>
          <?php endforeach; ?>
        </select>
        <div class="invalid-feedback"><?= e(form_error('pelanggan_id') ?: 'Pilih siswa.') ?></div>
      </div>
      <div class="mb-4">
        <label class="form-label fw-semibold small" for="tanggal_daftar">Tanggal bergabung</label>
        <input type="date" class="form-control<?= form_error('tanggal_daftar') ? ' is-invalid' : '' ?>" id="tanggal_daftar" name="tanggal_daftar" max="<?= date('Y-m-d') ?>" value="<?= e(old_val('tanggal_daftar', date('Y-m-d'))) ?>" required>
        <div class="invalid-feedback"><?= e(form_error('tanggal_daftar') ?: 'Tanggal tidak valid.') ?></div>
      </div>
      <div class="d-flex gap-2">
        <button class="btn btn-primary" type="submit"><i class="bi bi-credit-card-2-front me-1"></i>Daftarkan member</button>
        <a class="btn btn-outline-secondary" href="<?= e(url('membership/index.php')) ?>">Batal</a>
      </div>
    </form>
    <?php endif; ?>
  </div></div></div>
  <div class="col-lg-5"><div class="card h-100"><div class="card-body">
    <h2 class="h5">Yang didapat siswa</h2>
    <ul class="mb-0 small">
      <li>Nomor member otomatis, formatnya NC-tahun-urutan.</li>
      <li>Level awal Bronze dan bisa naik sesuai poin.</li>
      <li>Bonus <b><?= $bonus ?> poin</b> saat pertama kali mendaftar.</li>
      <li>Kartu digital berQR Code yang bisa dicetak.</li>
    </ul>
  </div></div></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
