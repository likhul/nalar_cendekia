<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/form_helpers.php';
require_once __DIR__ . '/../includes/poin_functions.php';
require_admin();

$levels = db()->query('SELECT * FROM level_member ORDER BY min_poin')->fetchAll();
$state = form_state();
$val = static fn(string $k, $default) => old_val($k, (string) $default);
$inv = static fn(string $k) => form_error($k) !== '' ? ' is-invalid' : '';
$fb = static fn(string $k, string $d) => '<div class="invalid-feedback">' . e(form_error($k) ?: $d) . '</div>';

$poinFields = [
    ['poin_bonus_daftar', 'Bonus pendaftaran membership', 'poin'], ['poin_hadir', 'Setiap kehadiran', 'poin'],
    ['poin_bayar_tepat_waktu', 'Pembayaran tepat waktu', 'poin'], ['poin_referral', 'Referral terverifikasi', 'poin'],
];
$aturanFields = [
    ['tanggal_jatuh_tempo', 'Tanggal jatuh tempo bulanan', 'tanggal (1-28)', 1, 28],
    ['risiko_hari_tanpa_hadir', 'Berisiko jika tidak hadir lebih dari', 'hari', 1, 365],
    ['risiko_telat_bayar', 'Berisiko jika telat/belum bayar minimal', 'kali', 1, 12],
    ['risiko_periode_bulan', 'Periode pemeriksaan keterlambatan bayar', 'bulan terakhir', 1, 12],
];

$pageTitle = 'Pengaturan';
$activeMenu = 'pengaturan';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head mb-3">
  <h1 class="h4 fw-bold mb-1">Pengaturan Konfigurasi Sistem</h1>
  <p class="small text-muted mb-0">Atur bobot reward poin, batas level keanggotaan, diskon SPP, dan parameter deteksi risiko churn.</p>
</div>
<form method="post" action="<?= e(url('pengaturan/proses.php')) ?>" class="needs-validation" data-loading novalidate>
  <?= csrf_field() ?>
  <div class="row g-3">
    <div class="col-lg-6"><div class="card h-100"><div class="card-body">
      <h2 class="h5">Nilai poin</h2>
      <div class="row g-3">
        <?php foreach ($poinFields as [$k, $label, $sat]): ?>
          <div class="col-sm-6"><label class="form-label fw-semibold small" for="<?= $k ?>"><?= e($label) ?></label>
            <div class="input-group"><input type="number" class="form-control<?= $inv($k) ?>" id="<?= $k ?>" name="<?= $k ?>" min="0" max="1000" step="1" value="<?= e($val($k, pengaturan($k))) ?>" required><span class="input-group-text"><?= $sat ?></span></div>
            <?= $fb($k, 'Isi angka 0-1000.') ?></div>
        <?php endforeach; ?>
      </div>
    </div></div></div>

    <div class="col-lg-6"><div class="card h-100"><div class="card-body">
      <h2 class="h5">Level membership</h2>
      <div class="table-wrap"><table class="table table-pro align-middle">
        <thead><tr><th>Level</th><th>Mulai dari poin</th><th>Diskon biaya bulanan</th></tr></thead><tbody>
        <?php foreach ($levels as $i => $l): $id = (int) $l['id']; ?>
          <tr><td><span class="pill <?= e(strtolower($l['nama_level'])) ?>"><?= e($l['nama_level']) ?></span></td>
            <td><?php if ($i === 0): ?><input type="number" class="form-control" value="0" disabled><?php else: ?>
              <input type="number" class="form-control<?= $inv('min_' . $id) ?>" name="min_<?= $id ?>" min="1" max="99999" step="1" value="<?= e($val('min_' . $id, $l['min_poin'])) ?>" required><?= $fb('min_' . $id, 'Harus lebih besar dari level sebelumnya.') ?><?php endif; ?></td>
            <td><div class="input-group"><input type="number" class="form-control<?= $inv('diskon_' . $id) ?>" name="diskon_<?= $id ?>" min="0" max="100" step="0.5" value="<?= e($val('diskon_' . $id, $l['diskon_persen'] + 0)) ?>" required><span class="input-group-text">%</span></div><?= $fb('diskon_' . $id, 'Isi 0-100.') ?></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
      <p class="small text-muted mb-0">Level dihitung dari total poin yang pernah diperoleh. Setelah disimpan, level semua member dihitung ulang.</p>
    </div></div></div>

    <div class="col-12"><div class="card"><div class="card-body">
      <h2 class="h5">Aturan umum</h2>
      <div class="row g-3">
        <div class="col-md-6 col-lg-4"><label class="form-label fw-semibold small" for="nama_usaha">Nama usaha</label>
          <input type="text" class="form-control<?= $inv('nama_usaha') ?>" id="nama_usaha" name="nama_usaha" maxlength="100" value="<?= e($val('nama_usaha', pengaturan('nama_usaha'))) ?>" required><?= $fb('nama_usaha', 'Nama usaha 2-100 karakter.') ?></div>
        <?php foreach ($aturanFields as [$k, $label, $sat, $min, $max]): ?>
          <div class="col-md-6 col-lg-4"><label class="form-label fw-semibold small" for="<?= $k ?>"><?= e($label) ?></label>
            <div class="input-group"><input type="number" class="form-control<?= $inv($k) ?>" id="<?= $k ?>" name="<?= $k ?>" min="<?= $min ?>" max="<?= $max ?>" step="1" value="<?= e($val($k, pengaturan($k))) ?>" required><span class="input-group-text"><?= e($sat) ?></span></div>
            <?= $fb($k, "Isi angka $min-$max.") ?></div>
        <?php endforeach; ?>
      </div>
    </div></div></div>
  </div>
  <div class="mt-3"><button class="btn btn-primary" type="submit"><i class="bi bi-check-lg me-1"></i>Simpan pengaturan</button></div>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
