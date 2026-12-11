<?php
// Partial formulir siswa dipakai tambah.php dan edit.php.
// Variabel: $mode ('tambah'|'edit'), $data (nilai awal), $programs, $idSiswa
$v = static fn(string $k) => old_val($k, $data[$k] ?? '');
$inv = static fn(string $k) => form_error($k) !== '' ? ' is-invalid' : '';
$fb = static fn(string $k, string $default) => '<div class="invalid-feedback">' . e(form_error($k) ?: $default) . '</div>';
?>
<form method="post" action="<?= e(url('pelanggan/proses.php')) ?>" class="needs-validation" data-loading novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="aksi" value="<?= e($mode) ?>">
  <?php if ($mode === 'edit'): ?><input type="hidden" name="id" value="<?= (int) $idSiswa ?>"><?php endif; ?>

  <div class="row g-3">
    <div class="col-12"><h2 class="h6 text-uppercase text-muted mb-0">Data siswa</h2></div>
    <div class="col-md-6">
      <label class="form-label fw-semibold small" for="nama_siswa">Nama siswa</label>
      <input type="text" class="form-control<?= $inv('nama_siswa') ?>" id="nama_siswa" name="nama_siswa" maxlength="100" value="<?= e($v('nama_siswa')) ?>" required>
      <?= $fb('nama_siswa', 'Nama siswa wajib diisi.') ?>
    </div>
    <div class="col-md-3">
      <label class="form-label fw-semibold small" for="jenjang">Jenjang</label>
      <select class="form-select<?= $inv('jenjang') ?>" id="jenjang" name="jenjang" required>
        <option value="">Pilih</option>
        <?php foreach (['SD', 'SMP', 'SMA'] as $j): ?>
          <option value="<?= $j ?>" <?= $v('jenjang') === $j ? 'selected' : '' ?>><?= $j ?></option>
        <?php endforeach; ?>
      </select>
      <?= $fb('jenjang', 'Pilih jenjang.') ?>
    </div>
    <div class="col-md-3">
      <label class="form-label fw-semibold small" for="tanggal_daftar">Tanggal daftar</label>
      <input type="date" class="form-control<?= $inv('tanggal_daftar') ?>" id="tanggal_daftar" name="tanggal_daftar" max="<?= date('Y-m-d') ?>" value="<?= e($v('tanggal_daftar') ?: date('Y-m-d')) ?>" required>
      <?= $fb('tanggal_daftar', 'Tanggal daftar tidak valid.') ?>
    </div>
    <div class="col-md-6">
      <label class="form-label fw-semibold small" for="sekolah">Sekolah</label>
      <input type="text" class="form-control<?= $inv('sekolah') ?>" id="sekolah" name="sekolah" maxlength="100" value="<?= e($v('sekolah')) ?>">
      <?= $fb('sekolah', 'Nama sekolah terlalu panjang.') ?>
    </div>
    <div class="col-md-6">
      <label class="form-label fw-semibold small" for="program_id">Program bimbel</label>
      <select class="form-select<?= $inv('program_id') ?>" id="program_id" name="program_id">
        <option value="">Belum dipilih</option>
        <?php foreach ($programs as $p): ?>
          <option value="<?= (int) $p['id'] ?>" data-jenjang="<?= e($p['jenjang']) ?>" <?= $v('program_id') === (string) $p['id'] ? 'selected' : '' ?>>
            <?= e($p['nama_paket']) ?> (<?= e($p['jenjang']) ?>, <?= e(rupiah($p['harga_paket'])) ?>/bulan)
          </option>
        <?php endforeach; ?>
      </select>
      <?= $fb('program_id', 'Program tidak valid.') ?>
    </div>

    <div class="col-12 mt-4"><h2 class="h6 text-uppercase text-muted mb-0">Orang tua / wali</h2></div>
    <div class="col-md-5">
      <label class="form-label fw-semibold small" for="nama_wali">Nama orang tua/wali</label>
      <input type="text" class="form-control<?= $inv('nama_wali') ?>" id="nama_wali" name="nama_wali" maxlength="100" value="<?= e($v('nama_wali')) ?>" required>
      <?= $fb('nama_wali', 'Nama orang tua/wali wajib diisi.') ?>
    </div>
    <div class="col-md-3">
      <label class="form-label fw-semibold small" for="hubungan_wali">Hubungan</label>
      <select class="form-select<?= $inv('hubungan_wali') ?>" id="hubungan_wali" name="hubungan_wali" required>
        <?php foreach (['Ayah', 'Ibu', 'Wali'] as $h): ?>
          <option value="<?= $h ?>" <?= ($v('hubungan_wali') ?: 'Ibu') === $h ? 'selected' : '' ?>><?= $h ?></option>
        <?php endforeach; ?>
      </select>
      <?= $fb('hubungan_wali', 'Pilih hubungan.') ?>
    </div>
    <div class="col-md-4">
      <label class="form-label fw-semibold small" for="no_telepon">No. telepon / WhatsApp</label>
      <input type="tel" class="form-control<?= $inv('no_telepon') ?>" id="no_telepon" name="no_telepon" maxlength="20" placeholder="08xxxxxxxxxx" value="<?= e($v('no_telepon')) ?>" required>
      <?= $fb('no_telepon', 'Nomor telepon wajib diisi (8-20 digit).') ?>
    </div>
    <div class="col-12">
      <label class="form-label fw-semibold small" for="alamat">Alamat</label>
      <input type="text" class="form-control<?= $inv('alamat') ?>" id="alamat" name="alamat" maxlength="255" value="<?= e($v('alamat')) ?>">
      <?= $fb('alamat', 'Alamat terlalu panjang.') ?>
    </div>

    <?php if ($mode === 'tambah'): ?>
    <div class="col-12 mt-3"><h2 class="h6 text-uppercase text-muted mb-0">Rekomendasi / Referral (Opsional)</h2></div>
    <div class="col-md-6">
      <label class="form-label fw-semibold small" for="kode_referral">Nomor Member Teman Perekomendasi</label>
      <input type="text" class="form-control" id="kode_referral" name="kode_referral" placeholder="Contoh: NC-2026-0001 atau No. HP Teman" value="<?= e($v('kode_referral')) ?>">
      <div class="form-text">Jika diajak oleh siswa bimbel yang sudah terdaftar, masukkan nomor membernya di sini agar teman tersebut mendapat reward poin referral.</div>
    </div>
    <?php endif; ?>

    <?php if ($mode === 'edit'): ?>
    <div class="col-md-4">
      <label class="form-label fw-semibold small" for="status">Status siswa</label>
      <select class="form-select<?= $inv('status') ?>" id="status" name="status" required>
        <option value="aktif" <?= $v('status') === 'aktif' ? 'selected' : '' ?>>Aktif</option>
        <option value="tidak_aktif" <?= $v('status') === 'tidak_aktif' ? 'selected' : '' ?>>Tidak aktif</option>
      </select>
      <div class="form-text">Mengubah ke Tidak aktif otomatis masuk daftar Winback.</div>
      <?= $fb('status', 'Pilih status.') ?>
    </div>
    <?php endif; ?>
  </div>

  <div class="d-flex gap-2 mt-4">
    <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Simpan</button>
    <a class="btn btn-outline-secondary" href="<?= e(url($mode === 'edit' ? 'pelanggan/detail.php?id=' . (int) $idSiswa : 'pelanggan/index.php')) ?>">Batal</a>
  </div>
</form>
