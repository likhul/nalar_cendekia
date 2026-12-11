<?php
// Partial formulir calon siswa (tambah.php dan edit.php)
// Variabel: $mode, $data, $programs, $siswaList, $idCalon
$v = static fn(string $k) => old_val($k, $data[$k] ?? '');
$inv = static fn(string $k) => form_error($k) !== '' ? ' is-invalid' : '';
$fb = static fn(string $k, string $default) => '<div class="invalid-feedback">' . e(form_error($k) ?: $default) . '</div>';
$sumberList = ['Referral', 'Media Sosial', 'Promosi', 'WhatsApp', 'Telepon', 'Kunjungan Langsung'];
?>
<form method="post" action="<?= e(url('calon_pelanggan/proses.php')) ?>" class="needs-validation" data-loading novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="aksi" value="<?= e($mode) ?>">
  <?php if ($mode === 'edit'): ?><input type="hidden" name="id" value="<?= (int) $idCalon ?>"><?php endif; ?>
  <div class="row g-3">
    <div class="col-md-6">
      <label class="form-label fw-semibold small" for="nama_siswa">Nama calon siswa</label>
      <input type="text" class="form-control<?= $inv('nama_siswa') ?>" id="nama_siswa" name="nama_siswa" maxlength="100" value="<?= e($v('nama_siswa')) ?>" required>
      <?= $fb('nama_siswa', 'Nama calon siswa wajib diisi.') ?>
    </div>
    <div class="col-md-6">
      <label class="form-label fw-semibold small" for="nama_wali">Nama orang tua/wali</label>
      <input type="text" class="form-control<?= $inv('nama_wali') ?>" id="nama_wali" name="nama_wali" maxlength="100" value="<?= e($v('nama_wali')) ?>" required>
      <?= $fb('nama_wali', 'Nama orang tua/wali wajib diisi.') ?>
    </div>
    <div class="col-md-4">
      <label class="form-label fw-semibold small" for="no_telepon">No. telepon / WhatsApp</label>
      <input type="tel" class="form-control<?= $inv('no_telepon') ?>" id="no_telepon" name="no_telepon" maxlength="20" placeholder="08xxxxxxxxxx" value="<?= e($v('no_telepon')) ?>" required>
      <?= $fb('no_telepon', 'Nomor telepon wajib diisi (8-20 digit).') ?>
    </div>
    <div class="col-md-3">
      <label class="form-label fw-semibold small" for="jenjang">Jenjang</label>
      <select class="form-select<?= $inv('jenjang') ?>" id="jenjang" name="jenjang" required>
        <option value="">Pilih</option>
        <?php foreach (['SD', 'SMP', 'SMA'] as $j): ?><option value="<?= $j ?>" <?= $v('jenjang') === $j ? 'selected' : '' ?>><?= $j ?></option><?php endforeach; ?>
      </select>
      <?= $fb('jenjang', 'Pilih jenjang.') ?>
    </div>
    <div class="col-md-5">
      <label class="form-label fw-semibold small" for="program_id">Program yang diminati</label>
      <select class="form-select<?= $inv('program_id') ?>" id="program_id" name="program_id">
        <option value="">Belum dipilih</option>
        <?php foreach ($programs as $p): ?>
          <option value="<?= (int) $p['id'] ?>" data-jenjang="<?= e($p['jenjang']) ?>" <?= $v('program_id') === (string) $p['id'] ? 'selected' : '' ?>><?= e($p['nama_paket']) ?> (<?= e($p['jenjang']) ?>)</option>
        <?php endforeach; ?>
      </select>
      <?= $fb('program_id', 'Program tidak valid.') ?>
    </div>
    <div class="col-md-5">
      <label class="form-label fw-semibold small" for="sumber">Sumber informasi</label>
      <select class="form-select<?= $inv('sumber') ?>" id="sumber" name="sumber" required>
        <option value="">Pilih</option>
        <?php foreach ($sumberList as $s): ?><option value="<?= e($s) ?>" <?= $v('sumber') === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
      </select>
      <?= $fb('sumber', 'Pilih sumber informasi.') ?>
    </div>
    <div class="col-md-7" id="grupPemberi" hidden>
      <label class="form-label fw-semibold small" for="pemberi_id">Direkomendasikan oleh (siswa)</label>
      <select class="form-select<?= $inv('pemberi_id') ?>" id="pemberi_id" name="pemberi_id">
        <option value="">Tidak diketahui</option>
        <?php foreach ($siswaList as $s): ?>
          <option value="<?= (int) $s['id'] ?>" <?= $v('pemberi_id') === (string) $s['id'] ? 'selected' : '' ?>><?= e($s['nama_siswa']) ?> (<?= e($s['jenjang']) ?>)</option>
        <?php endforeach; ?>
      </select>
      <div class="form-text">Referral tercatat berstatus menunggu dan diverifikasi admin sebelum poin diberikan.</div>
      <?= $fb('pemberi_id', 'Siswa tidak ditemukan.') ?>
    </div>
    <div class="col-12">
      <label class="form-label fw-semibold small" for="catatan">Catatan</label>
      <textarea class="form-control<?= $inv('catatan') ?>" id="catatan" name="catatan" rows="3" maxlength="1000"><?= e($v('catatan')) ?></textarea>
      <?= $fb('catatan', 'Catatan maksimal 1000 karakter.') ?>
    </div>
  </div>
  <div class="d-flex gap-2 mt-4">
    <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Simpan</button>
    <a class="btn btn-outline-secondary" href="<?= e(url($mode === 'edit' ? 'calon_pelanggan/detail.php?id=' . (int) $idCalon : 'calon_pelanggan/index.php')) ?>">Batal</a>
  </div>
</form>
