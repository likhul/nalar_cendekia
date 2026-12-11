<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

$pdo = db();

// Ambil semua jenjang dengan jumlah paket dan mapel yang mereferensikan
$rows = $pdo->query("
    SELECT j.id, j.kode, j.nama, j.urutan,
           (SELECT COUNT(*) FROM paket_bimbel pb WHERE pb.jenjang_id = j.id) AS jumlah_paket,
           (SELECT COUNT(*) FROM mata_pelajaran mp WHERE mp.jenjang_id = j.id) AS jumlah_mapel
    FROM jenjang_pendidikan j
    ORDER BY j.urutan
")->fetchAll();

$pageTitle  = 'Jenjang Pendidikan';
$activeMenu = 'jenjang_pendidikan';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <h1 class="h4 fw-bold mb-1">Jenjang Pendidikan</h1>
    <p class="small text-muted mb-0">Kelola master data jenjang pendidikan (SD, SMP, SMA) sebagai dasar paket bimbel dan mata pelajaran.</p>
  </div>
  <?php if (is_admin()): ?>
  <button class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1" type="button" data-bs-toggle="modal" data-bs-target="#tambahModal">
    <i class="bi bi-plus-lg"></i> Tambah Jenjang
  </button>
  <?php endif; ?>
</div>

<div class="card"><div class="card-body">
  <?php if (!$rows): ?>
    <div class="empty-state"><i class="bi bi-layers"></i>Belum ada data jenjang pendidikan.</div>
  <?php else: ?>
  <div class="table-wrap"><table class="table table-pro align-middle">
    <thead><tr><th>ID</th><th>Kode</th><th>Nama</th><th class="text-center">Urutan</th><th class="text-center">Paket</th><th class="text-center">Mata Pelajaran</th><?php if (is_admin()): ?><th class="text-end">Aksi</th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="text-muted small"><?= (int) $r['id'] ?></td>
        <td><span class="badge bg-primary fs-6"><?= e($r['kode']) ?></span></td>
        <td class="fw-semibold"><?= e($r['nama']) ?></td>
        <td class="text-center"><?= (int) $r['urutan'] ?></td>
        <td class="text-center">
          <?php if ((int) $r['jumlah_paket'] > 0): ?>
            <a href="<?= e(url('paket_bimbel/index.php?jenjang=' . (int) $r['id'])) ?>" class="badge bg-info text-dark text-decoration-none">
              <?= (int) $r['jumlah_paket'] ?> paket
            </a>
          <?php else: ?>
            <span class="text-muted">0</span>
          <?php endif; ?>
        </td>
        <td class="text-center">
          <?php if ((int) $r['jumlah_mapel'] > 0): ?>
            <a href="<?= e(url('mata_pelajaran/index.php?jenjang=' . (int) $r['id'])) ?>" class="badge bg-secondary text-decoration-none">
              <?= (int) $r['jumlah_mapel'] ?> mapel
            </a>
          <?php else: ?>
            <span class="text-muted">0</span>
          <?php endif; ?>
        </td>
        <?php if (is_admin()): ?>
        <td class="text-end text-nowrap">
          <button type="button" class="btn btn-sm btn-outline-primary"
            data-bs-toggle="modal" data-bs-target="#editModal"
            data-id="<?= (int) $r['id'] ?>"
            data-kode="<?= e($r['kode']) ?>"
            data-nama="<?= e($r['nama']) ?>"
            data-urutan="<?= (int) $r['urutan'] ?>"
            title="Edit">
            <i class="bi bi-pencil"></i>
          </button>
          <?php $bisaHapus = ((int) $r['jumlah_paket'] === 0 && (int) $r['jumlah_mapel'] === 0); ?>
          <form method="post" action="<?= e(url('jenjang_pendidikan/proses.php')) ?>" class="d-inline"
            <?php if ($bisaHapus): ?>data-confirm="Hapus jenjang <?= e($r['nama']) ?>? Tindakan ini tidak dapat dibatalkan." data-loading<?php endif; ?>>
            <?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
            <button class="btn btn-sm btn-outline-danger" type="submit" title="Hapus"
              <?php if (!$bisaHapus): ?>disabled title="Tidak bisa dihapus karena masih ada paket atau mata pelajaran yang merujuk jenjang ini"<?php endif; ?>>
              <i class="bi bi-trash"></i>
            </button>
          </form>
        </td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div></div>

<?php if (is_admin()): ?>
<!-- Modal Tambah -->
<div class="modal fade" id="tambahModal" tabindex="-1" aria-labelledby="tbJudul" aria-hidden="true"><div class="modal-dialog modal-dialog-centered">
  <form method="post" action="<?= e(url('jenjang_pendidikan/proses.php')) ?>" class="modal-content needs-validation" data-loading novalidate>
    <?= csrf_field() ?><input type="hidden" name="aksi" value="tambah">
    <div class="modal-header border-0 pb-0"><h2 class="modal-title h5" id="tbJudul">Tambah Jenjang</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
    <div class="modal-body"><div class="row g-3">
      <div class="col-md-4">
        <label class="form-label fw-semibold small" for="tbKode">Kode <span class="text-danger">*</span></label>
        <input type="text" class="form-control text-uppercase" id="tbKode" name="kode" maxlength="10" required placeholder="SMA">
        <div class="invalid-feedback">Kode wajib diisi (maks 10 karakter).</div>
      </div>
      <div class="col-md-8">
        <label class="form-label fw-semibold small" for="tbNama">Nama <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="tbNama" name="nama" maxlength="60" required placeholder="Sekolah Menengah Atas">
        <div class="invalid-feedback">Nama wajib diisi (maks 60 karakter).</div>
      </div>
      <div class="col-md-4">
        <label class="form-label fw-semibold small" for="tbUrutan">Urutan <span class="text-danger">*</span></label>
        <input type="number" class="form-control" id="tbUrutan" name="urutan" min="1" max="99" required placeholder="4">
        <div class="invalid-feedback">Urutan wajib diisi (1-99).</div>
      </div>
    </div></div>
    <div class="modal-footer border-0 pt-0"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary" type="submit">Simpan</button></div>
  </form>
</div></div>

<!-- Modal Edit -->
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="edJudul" aria-hidden="true"><div class="modal-dialog modal-dialog-centered">
  <form method="post" action="<?= e(url('jenjang_pendidikan/proses.php')) ?>" class="modal-content needs-validation" data-loading novalidate>
    <?= csrf_field() ?><input type="hidden" name="aksi" value="edit"><input type="hidden" name="id" id="edId">
    <div class="modal-header border-0 pb-0"><h2 class="modal-title h5" id="edJudul">Edit Jenjang</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
    <div class="modal-body"><div class="row g-3">
      <div class="col-md-4">
        <label class="form-label fw-semibold small" for="edKode">Kode <span class="text-danger">*</span></label>
        <input type="text" class="form-control text-uppercase" id="edKode" name="kode" maxlength="10" required>
        <div class="invalid-feedback">Kode wajib diisi (maks 10 karakter).</div>
      </div>
      <div class="col-md-8">
        <label class="form-label fw-semibold small" for="edNama">Nama <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="edNama" name="nama" maxlength="60" required>
        <div class="invalid-feedback">Nama wajib diisi (maks 60 karakter).</div>
      </div>
      <div class="col-md-4">
        <label class="form-label fw-semibold small" for="edUrutan">Urutan <span class="text-danger">*</span></label>
        <input type="number" class="form-control" id="edUrutan" name="urutan" min="1" max="99" required>
        <div class="invalid-feedback">Urutan wajib diisi (1-99).</div>
      </div>
    </div></div>
    <div class="modal-footer border-0 pt-0"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary" type="submit">Simpan perubahan</button></div>
  </form>
</div></div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var editModal = document.getElementById('editModal');
  if (editModal) {
    editModal.addEventListener('show.bs.modal', function (e) {
      var btn = e.relatedTarget;
      document.getElementById('edId').value     = btn.dataset.id;
      document.getElementById('edKode').value   = btn.dataset.kode;
      document.getElementById('edNama').value   = btn.dataset.nama;
      document.getElementById('edUrutan').value = btn.dataset.urutan;
    });
  }
});
</script>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
