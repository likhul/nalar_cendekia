<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/form_helpers.php';
require_once __DIR__ . '/../includes/crm_queries.php';

$pdo = db();
$id = (int) input('id');
$stmt = $pdo->prepare('SELECT c.*, pr.nama_paket FROM calon_pelanggan c LEFT JOIN paket_bimbel pr ON pr.id = c.program_id WHERE c.id = ?');
$stmt->execute([$id]);
$c = $stmt->fetch();
if (!$c) {
    set_flash('danger', 'Data calon siswa tidak ditemukan.');
    redirect('calon_pelanggan/index.php');
}

$stmt = $pdo->prepare('SELECT r.*, p.nama_siswa AS pemberi FROM referral r JOIN pelanggan p ON p.id = r.pemberi_id WHERE r.calon_id = ? ORDER BY r.id DESC LIMIT 1');
$stmt->execute([$id]);
$ref = $stmt->fetch();

$stmt = $pdo->prepare('SELECT * FROM interaksi WHERE calon_id = ? ORDER BY tanggal DESC, id DESC');
$stmt->execute([$id]);
$interaksi = $stmt->fetchAll();

$final = $c['status'] === 'Berhasil Mendaftar';
$bisaKonversi = in_array($c['status'], ['Berminat', 'Pendaftaran'], true) && $c['pelanggan_id'] === null;
$programs = [];
if ($bisaKonversi) {
    $stmt = $pdo->prepare('SELECT id, nama_paket, harga_paket FROM paket_bimbel WHERE aktif = 1 AND jenjang = ? ORDER BY nama_paket');
    $stmt->execute([$c['jenjang']]);
    $programs = $stmt->fetchAll();
}

$urutan = ['Lead Baru', 'Dihubungi', 'Berminat', 'Pendaftaran', 'Berhasil Mendaftar'];
$posisi = array_search($c['status'], $urutan, true);
$kelasRef = ['menunggu' => 'info', 'terverifikasi' => 'good', 'ditolak' => 'bad'];

$pageTitle = 'Detail Calon Siswa';
$activeMenu = 'calon_pelanggan';
$extraCss = ['assets/css/acquisition.css'];
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <div class="d-flex align-items-center gap-2">
      <span class="avatar-circle avatar-lead" style="width: 40px; height: 40px; font-size: 0.9rem;"><?= e(mb_strtoupper(mb_substr($c['nama_siswa'], 0, 2))) ?></span>
      <div>
        <h1 class="h4 fw-bold mb-0"><?= e($c['nama_siswa']) ?></h1>
        <p class="small text-muted mb-0"><?= e($c['jenjang']) ?> &middot; <?= e($c['nama_paket'] ?? 'Program belum dipilih') ?> &middot; masuk <?= e(tanggal_id($c['created_at'])) ?></p>
      </div>
    </div>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('calon_pelanggan/index.php')) ?>"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
    <?php if (!empty($c['no_telepon'])): ?>
      <a class="btn btn-sm btn-outline-success" href="<?= e(wa_link_pesan($c['no_telepon'], "Halo Ayah/Bunda " . ($c['nama_wali'] ?: 'Wali Murid') . " 👋✨\nSalam hangat dari Bimbel Nalar Cendekia. Terkait pendaftaran / informasi bimbingan belajar ananda *" . $c['nama_siswa'] . "*, ada yang bisa kami bantu? 😊📚")) ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-whatsapp me-1"></i>Chat WA</a>
    <?php endif; ?>
    <?php if (!$final): ?><a class="btn btn-sm btn-primary" href="<?= e(url('calon_pelanggan/edit.php?id=' . $id)) ?>"><i class="bi bi-pencil me-1"></i>Edit</a><?php endif; ?>
    <?php if (is_admin() && !$final): ?>
    <form method="post" action="<?= e(url('calon_pelanggan/proses.php')) ?>" data-confirm="Hapus calon siswa <?= e($c['nama_siswa']) ?>? Tindakan ini tidak dapat dibatalkan." data-loading class="d-inline">
      <?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= $id ?>">
      <button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-trash me-1"></i>Hapus</button>
    </form>
    <?php endif; ?>
  </div>
</div>

<div class="card"><div class="card-body">
  <?php if ($c['status'] === 'Tidak Melanjutkan'): ?>
    <span class="pill bad"><i class="bi bi-x-circle"></i> Tidak melanjutkan</span>
  <?php else: ?>
    <div class="stepper" aria-label="Tahap pipeline">
      <?php foreach ($urutan as $i => $t): ?>
        <div class="step <?= $i < $posisi ? 'done' : ($i === $posisi ? 'now' : '') ?>"><?= e($t) ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php if (!$final): ?>
    <form method="post" action="<?= e(url('calon_pelanggan/proses.php')) ?>" class="row g-2 align-items-end mt-2" data-loading>
      <?= csrf_field() ?><input type="hidden" name="aksi" value="status"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="col-sm-6 col-lg-4">
        <label class="form-label small fw-semibold mb-1" for="status">Pindahkan ke tahap</label>
        <select class="form-select" id="status" name="status">
          <?php foreach (['Lead Baru', 'Dihubungi', 'Berminat', 'Pendaftaran', 'Tidak Melanjutkan'] as $t): ?>
            <option <?= $c['status'] === $t ? 'selected' : '' ?>><?= e($t) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Simpan tahap</button></div>
    </form>
  <?php else: ?>
    <p class="mt-3 mb-0">Calon siswa ini sudah resmi terdaftar.
      <?php if ($c['pelanggan_id']): ?><a class="fw-bold" href="<?= e(url('pelanggan/detail.php?id=' . (int) $c['pelanggan_id'])) ?>">Lihat data siswa</a><?php endif; ?></p>
  <?php endif; ?>
</div></div>

<section class="row g-3">
  <div class="col-lg-5">
    <div class="card h-100"><div class="card-body">
      <h2 class="h5">Data calon siswa</h2>
      <dl class="detail-list">
        <dt>Orang tua/wali</dt><dd><?= e($c['nama_wali']) ?></dd>
        <dt>Telepon</dt><dd><?= e($c['no_telepon']) ?> <a class="small ms-1 text-success text-decoration-none" href="<?= e(wa_link_pesan($c['no_telepon'], "Halo Ayah/Bunda " . ($c['nama_wali'] ?: 'Wali Murid') . " 👋✨\nSalam hangat dari Bimbel Nalar Cendekia. Terkait info bimbingan belajar ananda *" . $c['nama_siswa'] . "*, ada yang bisa kami bantu? 😊")) ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-whatsapp"></i> WhatsApp</a></dd>
        <dt>Sumber</dt><dd><span class="pill info"><?= e($c['sumber']) ?></span></dd>
        <?php if ($ref): ?>
          <dt>Referral</dt><dd>Dari <?= e($ref['pemberi']) ?> <span class="pill <?= e($kelasRef[$ref['status']]) ?> ms-1"><?= e(ucfirst($ref['status'])) ?></span></dd>
        <?php endif; ?>
        <dt>Catatan</dt><dd><?= nl2br(e($c['catatan'] ?: '-')) ?></dd>
      </dl>
    </div></div>
  </div>
  <div class="col-lg-7">
    <div class="card h-100"><div class="card-body">
      <h2 class="h5">Riwayat interaksi</h2>
      <?php if (!$final): ?>
      <form method="post" action="<?= e(url('calon_pelanggan/proses.php')) ?>" class="row g-2 mb-3 needs-validation" data-loading novalidate>
        <?= csrf_field() ?><input type="hidden" name="aksi" value="interaksi"><input type="hidden" name="id" value="<?= $id ?>">
        <div class="col-sm-4">
          <select class="form-select" name="jenis" aria-label="Jenis interaksi" required>
            <?php foreach (['WhatsApp', 'Telepon', 'Langsung', 'Media Sosial', 'Pertanyaan'] as $j): ?><option><?= $j ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-sm-8"><input type="text" class="form-control" name="catatan" maxlength="1000" minlength="3" placeholder="Catatan singkat komunikasi" aria-label="Catatan" required></div>
        <div class="col-12"><button class="btn btn-sm btn-outline-primary" type="submit"><i class="bi bi-plus-lg me-1"></i>Catat interaksi</button></div>
      </form>
      <?php endif; ?>
      <?php if (!$interaksi): ?><div class="empty-state"><i class="bi bi-chat-dots"></i>Belum ada interaksi tercatat.</div>
      <?php else: ?>
      <div class="table-wrap"><table class="table table-pro"><thead><tr><th>Waktu</th><th>Jenis</th><th>Catatan</th></tr></thead><tbody>
        <?php foreach ($interaksi as $i): ?>
          <tr><td class="text-nowrap"><?= e(tanggal_id($i['tanggal'], true)) ?></td><td><?= e($i['jenis']) ?></td><td><?= e($i['catatan']) ?></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
      <?php endif; ?>
    </div></div>
  </div>
</section>

<?php if ($bisaKonversi): ?>
<div class="card" id="konversi"><div class="card-body">
  <h2 class="h5">Konversi menjadi siswa terdaftar</h2>
  <p class="small text-muted">Data dasar diambil dari calon siswa. Lengkapi informasi pendaftaran berikut.</p>
  <form method="post" action="<?= e(url('calon_pelanggan/proses.php')) ?>" class="row g-3 needs-validation" data-loading data-confirm="Jadikan <?= e($c['nama_siswa']) ?> sebagai siswa terdaftar?" novalidate>
    <?= csrf_field() ?><input type="hidden" name="aksi" value="konversi"><input type="hidden" name="id" value="<?= $id ?>">
    <?php $kv = static fn(string $k, string $d = '') => old_val($k, $d); $ki = static fn(string $k) => form_error($k) !== '' ? ' is-invalid' : ''; ?>
    <div class="col-md-4">
      <label class="form-label fw-semibold small" for="tanggal_daftar">Tanggal daftar</label>
      <input type="date" class="form-control<?= $ki('tanggal_daftar') ?>" id="tanggal_daftar" name="tanggal_daftar" max="<?= date('Y-m-d') ?>" value="<?= e($kv('tanggal_daftar', date('Y-m-d'))) ?>" required>
      <div class="invalid-feedback"><?= e(form_error('tanggal_daftar') ?: 'Tanggal daftar tidak valid.') ?></div>
    </div>
    <div class="col-md-4">
      <label class="form-label fw-semibold small" for="hubungan_wali">Hubungan wali (<?= e($c['nama_wali']) ?>)</label>
      <select class="form-select<?= $ki('hubungan_wali') ?>" id="hubungan_wali" name="hubungan_wali" required>
        <?php foreach (['Ibu', 'Ayah', 'Wali'] as $h): ?><option <?= $kv('hubungan_wali', 'Ibu') === $h ? 'selected' : '' ?>><?= $h ?></option><?php endforeach; ?>
      </select>
      <div class="invalid-feedback"><?= e(form_error('hubungan_wali') ?: 'Pilih hubungan.') ?></div>
    </div>
    <div class="col-md-4">
      <label class="form-label fw-semibold small" for="program_id">Program bimbel</label>
      <select class="form-select<?= $ki('program_id') ?>" id="program_id" name="program_id">
        <option value="">Belum dipilih</option>
        <?php $pilih = $kv('program_id', (string) ($c['program_id'] ?? '')); foreach ($programs as $p): ?>
          <option value="<?= (int) $p['id'] ?>" <?= $pilih === (string) $p['id'] ? 'selected' : '' ?>><?= e($p['nama_paket']) ?> (<?= e(rupiah($p['harga_paket'])) ?>)</option>
        <?php endforeach; ?>
      </select>
      <div class="invalid-feedback"><?= e(form_error('program_id') ?: 'Program tidak valid.') ?></div>
    </div>
    <div class="col-md-5">
      <label class="form-label fw-semibold small" for="sekolah">Sekolah</label>
      <input type="text" class="form-control<?= $ki('sekolah') ?>" id="sekolah" name="sekolah" maxlength="100" value="<?= e($kv('sekolah')) ?>">
      <div class="invalid-feedback"><?= e(form_error('sekolah') ?: 'Terlalu panjang.') ?></div>
    </div>
    <div class="col-md-7">
      <label class="form-label fw-semibold small" for="alamat">Alamat</label>
      <input type="text" class="form-control<?= $ki('alamat') ?>" id="alamat" name="alamat" maxlength="255" value="<?= e($kv('alamat')) ?>">
      <div class="invalid-feedback"><?= e(form_error('alamat') ?: 'Terlalu panjang.') ?></div>
    </div>
    <div class="col-12"><button class="btn btn-primary" type="submit"><i class="bi bi-person-check me-1"></i>Konversi menjadi siswa</button></div>
  </form>
</div></div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
