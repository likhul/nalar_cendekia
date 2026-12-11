<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/form_helpers.php';

$members = db()->query("SELECT m.id, m.nomor_member, m.saldo_poin, p.nama_siswa FROM membership m JOIN pelanggan p ON p.id = m.pelanggan_id WHERE m.status = 'aktif' ORDER BY p.nama_siswa")->fetchAll();
$state = form_state();
$formAktif = $state['old']['form'] ?? 'tukar';
$pre = (string) (int) input('membership_id');
$val = static fn(string $form, string $k) => $formAktif === $form ? old_val($k) : '';
$err = static fn(string $form, string $k) => $formAktif === $form ? form_error($k) : '';

$pageTitle = 'Tukar Poin';
$activeMenu = 'nalar_poin';
$extraJs = ['assets/js/poin.js'];
require __DIR__ . '/../includes/header.php';

function form_poin(string $form, array $members, string $pre, callable $val, callable $err): void { ?>
  <form method="post" action="<?= e(url('nalar_poin/proses.php')) ?>" class="needs-validation form-poin" data-loading novalidate>
    <?= csrf_field() ?><input type="hidden" name="aksi" value="<?= e($form) ?>">
    <div class="mb-3">
      <label class="form-label fw-semibold small" for="m_<?= $form ?>">Member</label>
      <select class="form-select ts-select<?= $err($form, 'membership_id') ? ' is-invalid' : '' ?>" id="m_<?= $form ?>" name="membership_id" required data-saldo-select>
        <option value="">Cari atau pilih member</option>
        <?php $sel = $val($form, 'membership_id') ?: $pre; foreach ($members as $m): ?>
          <option value="<?= (int) $m['id'] ?>" data-saldo="<?= (int) $m['saldo_poin'] ?>" <?= $sel === (string) $m['id'] ? 'selected' : '' ?>><?= e($m['nama_siswa']) ?> (<?= e($m['nomor_member']) ?>, <?= (int) $m['saldo_poin'] ?> poin)</option>
        <?php endforeach; ?>
      </select>
      <div class="invalid-feedback"><?= e($err($form, 'membership_id') ?: 'Pilih member.') ?></div>
    </div>
    <div class="mb-3">
      <label class="form-label fw-semibold small" for="j_<?= $form ?>">Jumlah poin</label>
      <input type="number" step="1" class="form-control<?= $err($form, 'jumlah') ? ' is-invalid' : '' ?>" id="j_<?= $form ?>" name="jumlah" value="<?= e($val($form, 'jumlah')) ?>" <?= $form === 'tukar' ? 'min="1"' : '' ?> required data-jumlah>
      <div class="form-text" data-saldo-info><?= $form === 'tukar' ? 'Pilih member untuk melihat saldo.' : 'Isi angka negatif untuk mengurangi poin.' ?></div>
      <div class="invalid-feedback"><?= e($err($form, 'jumlah') ?: 'Isi jumlah poin.') ?></div>
    </div>
    <div class="mb-3">
      <label class="form-label fw-semibold small" for="k_<?= $form ?>"><?= $form === 'tukar' ? 'Ditukar dengan' : 'Alasan penyesuaian' ?></label>
      <input type="text" class="form-control<?= $err($form, 'keterangan') ? ' is-invalid' : '' ?>" id="k_<?= $form ?>" name="keterangan" maxlength="255" minlength="3" value="<?= e($val($form, 'keterangan')) ?>" required>
      <div class="invalid-feedback"><?= e($err($form, 'keterangan') ?: 'Keterangan wajib diisi.') ?></div>
    </div>
    <button class="btn btn-primary" type="submit"><?= $form === 'tukar' ? 'Tukar poin' : 'Simpan penyesuaian' ?></button>
  </form>
<?php } ?>
<div class="page-head mb-3">
  <h1 class="h4 fw-bold mb-1">Penukaran &amp; Koreksi Poin</h1>
  <p class="small text-muted mb-0">Redeem reward merchandise/diskon siswa atau lakukan penyesuaian saldo poin oleh admin.</p>
</div>
<div class="row g-3">
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <h2 class="h5">Penukaran poin</h2>
    <?php form_poin('tukar', $members, $pre, $val, $err); ?>
  </div></div></div>
  <?php if (is_admin()): ?>
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <h2 class="h5">Penyesuaian poin (admin)</h2>
    <p class="small text-muted">Untuk koreksi atau pemberian poin khusus. Selalu catat alasannya.</p>
    <?php form_poin('penyesuaian', $members, $pre, $val, $err); ?>
  </div></div></div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
