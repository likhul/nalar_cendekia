<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

$pdo = db();
$id  = (int) input('id');

// Ambil data paket
$stmt = $pdo->prepare('
    SELECT pb.*, j.kode AS jenjang_kode, j.nama AS jenjang_nama
    FROM paket_bimbel pb
    JOIN jenjang_pendidikan j ON j.id = pb.jenjang_id
    WHERE pb.id = ?
');
$stmt->execute([$id]);
$paket = $stmt->fetch();
if (!$paket) {
    set_flash('danger', 'Paket tidak ditemukan.');
    redirect('paket_bimbel/index.php');
}

// Mata pelajaran yang sudah tercakup dalam paket ini
$mapelPaket = $pdo->prepare('
    SELECT mp.id, mp.nama, mp.biaya_tambahan, mp.aktif
    FROM paket_mapel pm
    JOIN mata_pelajaran mp ON mp.id = pm.mata_pelajaran_id
    WHERE pm.paket_id = ?
    ORDER BY mp.urutan, mp.nama
');
$mapelPaket->execute([$id]);
$mapelPaket = $mapelPaket->fetchAll();
$idMapelPaket = array_column($mapelPaket, 'id');

// Mata pelajaran sesuai jenjang yang BELUM masuk paket ini (untuk dropdown tambah)
$mapelTersedia = $pdo->prepare('
    SELECT mp.id, mp.nama, mp.biaya_tambahan
    FROM mata_pelajaran mp
    WHERE mp.jenjang_id = ? AND mp.aktif = 1
      AND mp.id NOT IN (SELECT mata_pelajaran_id FROM paket_mapel WHERE paket_id = ?)
    ORDER BY mp.urutan, mp.nama
');
$mapelTersedia->execute([(int) $paket['jenjang_id'], $id]);
$mapelTersedia = $mapelTersedia->fetchAll();

// Statistik penggunaan paket
$stat = $pdo->prepare('
    SELECT
      (SELECT COUNT(*) FROM pelanggan   WHERE program_id  = ?) AS jml_siswa,
      (SELECT COUNT(*) FROM pendaftaran WHERE paket_id    = ? AND status = "aktif") AS jml_daftar_aktif
');
$stat->execute([$id, $id]);
$stat = $stat->fetch();

$pageTitle  = 'Detail Paket — ' . $paket['nama_paket'];
$activeMenu = 'paket_bimbel';
require __DIR__ . '/../includes/header.php';
?>
<!-- Header paket -->
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <a href="<?= e(url('paket_bimbel/index.php')) ?>" class="text-muted small text-decoration-none">
      <i class="bi bi-arrow-left me-1"></i>Kembali ke daftar paket
    </a>
    <div class="page-head mt-1">
      <h1><?= e($paket['nama_paket']) ?> <span class="badge bg-primary fs-6"><?= e($paket['jenjang_kode']) ?></span></h1>
      <?php if ($paket['deskripsi']): ?>
        <p><?= e($paket['deskripsi']) ?></p>
      <?php endif; ?>
    </div>
  </div>
  <?php if (is_admin()): ?>
  <div class="d-flex gap-2">
    <button type="button" class="btn btn-outline-primary btn-sm"
      data-bs-toggle="modal" data-bs-target="#editPaketModal">
      <i class="bi bi-pencil me-1"></i>Edit paket
    </button>
  </div>
  <?php endif; ?>
</div>

<!-- KPI paket -->
<section class="stat-grid mb-4">
  <div class="card stat-card">
    <span class="stat-label">Harga Paket / Bulan</span>
    <b class="stat-value"><?= e(rupiah($paket['harga_paket'])) ?></b>
  </div>
  <div class="card stat-card">
    <span class="stat-label">Mata Pelajaran Included</span>
    <b class="stat-value"><?= count($mapelPaket) ?></b>
  </div>
  <div class="card stat-card">
    <span class="stat-label">Siswa Aktif (lama)</span>
    <b class="stat-value"><?= (int) $stat['jml_siswa'] ?></b>
    <span class="stat-sub">via program_id</span>
  </div>
  <div class="card stat-card">
    <span class="stat-label">Pendaftaran Aktif</span>
    <b class="stat-value"><?= (int) $stat['jml_daftar_aktif'] ?></b>
    <span class="stat-sub">via modul pendaftaran</span>
  </div>
</section>

<!-- Daftar mata pelajaran dalam paket -->
<div class="card mb-4">
  <div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h2 class="h6 mb-0 fw-bold">Mata Pelajaran Tercakup dalam Paket</h2>
      <?php if (is_admin() && $mapelTersedia): ?>
      <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#tambahMapelModal">
        <i class="bi bi-plus-lg me-1"></i>Tambahkan mapel
      </button>
      <?php endif; ?>
    </div>
    <?php if (!$mapelPaket): ?>
      <div class="empty-state py-3"><i class="bi bi-book"></i>Belum ada mata pelajaran yang dicakup paket ini. Tambahkan agar tidak ditagih ulang saat siswa mendaftar.</div>
    <?php else: ?>
    <div class="table-wrap"><table class="table table-pro align-middle">
      <thead><tr>
        <th>Mata Pelajaran</th>
        <th class="text-end">Biaya Tambahan (jika di luar paket)</th>
        <th class="text-center">Status Mapel</th>
        <?php if (is_admin()): ?><th class="text-end">Hapus dari Paket</th><?php endif; ?>
      </tr></thead>
      <tbody>
      <?php foreach ($mapelPaket as $mp): ?>
        <tr>
          <td class="fw-semibold"><?= e($mp['nama']) ?></td>
          <td class="text-end text-muted small">
            <?= (int) $mp['biaya_tambahan'] > 0 ? e(rupiah($mp['biaya_tambahan'])) . '/bln' : '—' ?>
            <span class="ms-1 badge bg-success-subtle text-success">Gratis (included)</span>
          </td>
          <td class="text-center">
            <?= (int) $mp['aktif']
              ? '<span class="badge bg-success-subtle text-success">Aktif</span>'
              : '<span class="badge bg-secondary-subtle text-secondary">Nonaktif</span>' ?>
          </td>
          <?php if (is_admin()): ?>
          <td class="text-end">
            <form method="post" action="<?= e(url('paket_bimbel/proses.php')) ?>"
              data-confirm="Hapus <?= e($mp['nama']) ?> dari paket ini?" data-loading>
              <?= csrf_field() ?>
              <input type="hidden" name="aksi" value="hapus_mapel">
              <input type="hidden" name="paket_id" value="<?= $id ?>">
              <input type="hidden" name="mapel_id" value="<?= (int) $mp['id'] ?>">
              <button class="btn btn-sm btn-outline-danger" type="submit" title="Hapus dari paket">
                <i class="bi bi-x-lg"></i>
              </button>
            </form>
          </td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
</div>

<?php if (is_admin()): ?>
<!-- Modal Tambah Mapel ke Paket -->
<?php if ($mapelTersedia): ?>
<div class="modal fade" id="tambahMapelModal" tabindex="-1" aria-labelledby="tmJudul" aria-hidden="true"><div class="modal-dialog modal-dialog-centered">
  <form method="post" action="<?= e(url('paket_bimbel/proses.php')) ?>" class="modal-content needs-validation" data-loading novalidate>
    <?= csrf_field() ?><input type="hidden" name="aksi" value="tambah_mapel"><input type="hidden" name="paket_id" value="<?= $id ?>">
    <div class="modal-header border-0 pb-0"><h2 class="modal-title h5" id="tmJudul">Tambah Mapel ke Paket</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
    <div class="modal-body">
      <p class="text-muted small">Mata pelajaran yang dipilih akan tercakup dalam harga paket — tidak ditagih lagi sebagai tambahan.</p>
      <div class="row g-2">
        <?php foreach ($mapelTersedia as $mt): ?>
        <div class="col-12">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="mapel_ids[]"
              id="mt<?= (int) $mt['id'] ?>" value="<?= (int) $mt['id'] ?>">
            <label class="form-check-label" for="mt<?= (int) $mt['id'] ?>">
              <span class="fw-semibold"><?= e($mt['nama']) ?></span>
              <?php if ((int) $mt['biaya_tambahan'] > 0): ?>
                <span class="text-muted small ms-1">(biaya tambahan: <?= e(rupiah($mt['biaya_tambahan'])) ?>/bln — akan jadi gratis)</span>
              <?php endif; ?>
            </label>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="modal-footer border-0 pt-0"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary" type="submit">Tambahkan ke paket</button></div>
  </form>
</div></div>
<?php endif; ?>

<!-- Modal Edit Paket (inline, sama dengan yang ada di index) -->
<div class="modal fade" id="editPaketModal" tabindex="-1" aria-labelledby="epJudul" aria-hidden="true"><div class="modal-dialog modal-dialog-centered">
  <form method="post" action="<?= e(url('paket_bimbel/proses.php')) ?>" class="modal-content needs-validation" data-loading novalidate>
    <?= csrf_field() ?><input type="hidden" name="aksi" value="edit"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="modal-header border-0 pb-0"><h2 class="modal-title h5" id="epJudul">Edit Paket</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
    <div class="modal-body"><div class="row g-3">
      <div class="col-12">
        <label class="form-label fw-semibold small" for="epNama">Nama Paket <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="epNama" name="nama_paket" maxlength="100" required value="<?= e($paket['nama_paket']) ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label fw-semibold small" for="epHarga">Harga / Bulan <span class="text-danger">*</span></label>
        <div class="input-group">
          <span class="input-group-text">Rp</span>
          <input type="number" class="form-control" id="epHarga" name="harga_paket" min="0" step="1000" required value="<?= (int) $paket['harga_paket'] ?>">
        </div>
        <div class="form-text text-warning"><i class="bi bi-exclamation-triangle me-1"></i>Perubahan harga tidak mempengaruhi pendaftaran yang sudah ada (snapshot tersimpan).</div>
      </div>
      <div class="col-12">
        <label class="form-label fw-semibold small" for="epDesk">Deskripsi</label>
        <textarea class="form-control" id="epDesk" name="deskripsi" rows="2" maxlength="500"><?= e((string) $paket['deskripsi']) ?></textarea>
      </div>
      <div class="col-12">
        <div class="form-check form-switch">
          <input class="form-check-input" type="checkbox" id="epAktif" name="aktif" value="1" <?= (int) $paket['aktif'] ? 'checked' : '' ?>>
          <label class="form-check-label fw-semibold small" for="epAktif">Paket aktif</label>
        </div>
      </div>
    </div></div>
    <div class="modal-footer border-0 pt-0"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary" type="submit">Simpan perubahan</button></div>
  </form>
</div></div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
