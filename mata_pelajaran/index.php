<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

$pdo = db();

// Filter jenjang dari URL (?jenjang=ID)
$fJenjang = (int) input('jenjang');

// Daftar jenjang untuk dropdown filter
$jenjangList = $pdo->query('SELECT id, kode, nama FROM jenjang_pendidikan ORDER BY urutan')->fetchAll();

// Query utama
$where  = $fJenjang > 0 ? 'WHERE mp.jenjang_id = :jid' : '';
$params = $fJenjang > 0 ? ['jid' => $fJenjang] : [];
$stmt   = $pdo->prepare("
    SELECT mp.id, mp.nama, mp.biaya_tambahan, mp.aktif, mp.urutan,
           j.kode AS jenjang_kode, j.nama AS jenjang_nama, j.id AS jenjang_id,
           (SELECT COUNT(*) FROM paket_mapel pm WHERE pm.mata_pelajaran_id = mp.id) AS jml_paket,
           (SELECT COUNT(*) FROM pendaftaran_mapel pdm WHERE pdm.mata_pelajaran_id = mp.id) AS jml_pendaftaran
    FROM mata_pelajaran mp
    JOIN jenjang_pendidikan j ON j.id = mp.jenjang_id
    $where
    ORDER BY j.urutan, mp.urutan, mp.nama
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Jenjang terpilih (untuk judul filter)
$jenjangAktif = null;
if ($fJenjang > 0) {
    foreach ($jenjangList as $jl) {
        if ((int) $jl['id'] === $fJenjang) { $jenjangAktif = $jl; break; }
    }
}

$pageTitle  = 'Mata Pelajaran';
$activeMenu = 'mata_pelajaran';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <h1 class="h4 fw-bold mb-1">Mata Pelajaran</h1>
    <p class="small text-muted mb-0">Kelola daftar mata pelajaran dan biaya tambahan per jenjang pendidikan.</p>
  </div>
  <?php if (is_admin()): ?>
  <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#tambahModal">
    <i class="bi bi-plus-lg me-1"></i>Tambah mata pelajaran
  </button>
  <?php endif; ?>
</div>

<!-- Filter jenjang -->
<div class="d-flex flex-wrap gap-2 mb-3">
  <a href="<?= e(url('mata_pelajaran/index.php')) ?>"
     class="btn btn-sm <?= $fJenjang === 0 ? 'btn-primary' : 'btn-outline-secondary' ?>">Semua</a>
  <?php foreach ($jenjangList as $jl): ?>
  <a href="<?= e(url('mata_pelajaran/index.php?jenjang=' . (int) $jl['id'])) ?>"
     class="btn btn-sm <?= $fJenjang === (int) $jl['id'] ? 'btn-primary' : 'btn-outline-secondary' ?>">
    <?= e($jl['kode']) ?>
  </a>
  <?php endforeach; ?>
</div>

<div class="card"><div class="card-body">
  <?php if (!$rows): ?>
    <div class="empty-state"><i class="bi bi-book"></i>
      <?= $jenjangAktif ? 'Belum ada mata pelajaran untuk jenjang ' . e($jenjangAktif['nama']) . '.' : 'Belum ada mata pelajaran.' ?>
    </div>
  <?php else: ?>
  <div class="table-wrap"><table class="table table-pro align-middle">
    <thead><tr>
      <th>Nama Mata Pelajaran</th>
      <th>Jenjang</th>
      <th class="text-end">Biaya Tambahan</th>
      <th class="text-center">Dalam Paket</th>
      <th class="text-center">Pendaftaran</th>
      <th class="text-center">Status</th>
      <?php if (is_admin()): ?><th class="text-end">Aksi</th><?php endif; ?>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr class="<?= (int) $r['aktif'] ? '' : 'opacity-50' ?>">
        <td class="fw-semibold"><?= e($r['nama']) ?></td>
        <td><span class="badge bg-primary"><?= e($r['jenjang_kode']) ?></span></td>
        <td class="text-end">
          <?= (int) $r['biaya_tambahan'] > 0
            ? '<span class="fw-semibold text-success">' . e(rupiah($r['biaya_tambahan'])) . '/bln</span>'
            : '<span class="text-muted">Gratis</span>' ?>
        </td>
        <td class="text-center">
          <?php if ((int) $r['jml_paket'] > 0): ?>
            <span class="badge bg-info text-dark"><?= (int) $r['jml_paket'] ?> paket</span>
          <?php else: ?>
            <span class="text-muted small">—</span>
          <?php endif; ?>
        </td>
        <td class="text-center">
          <?= (int) $r['jml_pendaftaran'] > 0
            ? '<span class="badge bg-secondary">' . (int) $r['jml_pendaftaran'] . '</span>'
            : '<span class="text-muted small">—</span>' ?>
        </td>
        <td class="text-center">
          <?= (int) $r['aktif']
            ? '<span class="badge bg-success-subtle text-success">Aktif</span>'
            : '<span class="badge bg-secondary-subtle text-secondary">Nonaktif</span>' ?>
        </td>
        <?php if (is_admin()): ?>
        <td class="text-end text-nowrap">
          <button type="button" class="btn btn-sm btn-outline-primary"
            data-bs-toggle="modal" data-bs-target="#editModal"
            data-id="<?= (int) $r['id'] ?>"
            data-nama="<?= e($r['nama']) ?>"
            data-jenjang_id="<?= (int) $r['jenjang_id'] ?>"
            data-biaya="<?= (int) $r['biaya_tambahan'] ?>"
            data-urutan="<?= (int) $r['urutan'] ?>"
            data-aktif="<?= (int) $r['aktif'] ?>"
            title="Edit"><i class="bi bi-pencil"></i>
          </button>
          <?php $bisaHapus = ((int) $r['jml_paket'] === 0 && (int) $r['jml_pendaftaran'] === 0); ?>
          <form method="post" action="<?= e(url('mata_pelajaran/proses.php')) ?>" class="d-inline"
            <?= $bisaHapus ? 'data-confirm="Hapus mata pelajaran ' . e($r['nama']) . '?" data-loading' : '' ?>>
            <?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
            <button class="btn btn-sm btn-outline-danger" type="submit" title="Hapus"
              <?= !$bisaHapus ? 'disabled title="Sudah dipakai di paket atau pendaftaran"' : '' ?>>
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
  <form method="post" action="<?= e(url('mata_pelajaran/proses.php')) ?>" class="modal-content needs-validation" data-loading novalidate>
    <?= csrf_field() ?><input type="hidden" name="aksi" value="tambah">
    <div class="modal-header border-0 pb-0"><h2 class="modal-title h5" id="tbJudul">Tambah Mata Pelajaran</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
    <div class="modal-body"><div class="row g-3">
      <div class="col-12">
        <label class="form-label fw-semibold small" for="tbJenjang">Jenjang <span class="text-danger">*</span></label>
        <select class="form-select" id="tbJenjang" name="jenjang_id" required>
          <option value="">— Pilih jenjang —</option>
          <?php foreach ($jenjangList as $jl): ?>
          <option value="<?= (int) $jl['id'] ?>" <?= $fJenjang === (int) $jl['id'] ? 'selected' : '' ?>><?= e($jl['kode']) ?> — <?= e($jl['nama']) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="invalid-feedback">Pilih jenjang pendidikan.</div>
      </div>
      <div class="col-12">
        <label class="form-label fw-semibold small" for="tbNama">Nama Mata Pelajaran <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="tbNama" name="nama" maxlength="100" required placeholder="Matematika">
        <div class="invalid-feedback">Nama wajib diisi, maksimal 100 karakter.</div>
      </div>
      <div class="col-md-7">
        <label class="form-label fw-semibold small" for="tbBiaya">Biaya Tambahan / Bulan</label>
        <div class="input-group">
          <span class="input-group-text">Rp</span>
          <input type="number" class="form-control" id="tbBiaya" name="biaya_tambahan" min="0" step="1000" value="0" placeholder="0">
        </div>
        <div class="form-text">Isi 0 jika gratis saat diambil sebagai mata pelajaran tambahan.</div>
      </div>
      <div class="col-md-5">
        <label class="form-label fw-semibold small" for="tbUrutan">Urutan</label>
        <input type="number" class="form-control" id="tbUrutan" name="urutan" min="0" max="99" value="0">
      </div>
    </div></div>
    <div class="modal-footer border-0 pt-0"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary" type="submit">Simpan</button></div>
  </form>
</div></div>

<!-- Modal Edit -->
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="edJudul" aria-hidden="true"><div class="modal-dialog modal-dialog-centered">
  <form method="post" action="<?= e(url('mata_pelajaran/proses.php')) ?>" class="modal-content needs-validation" data-loading novalidate>
    <?= csrf_field() ?><input type="hidden" name="aksi" value="edit"><input type="hidden" name="id" id="edId">
    <div class="modal-header border-0 pb-0"><h2 class="modal-title h5" id="edJudul">Edit Mata Pelajaran</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
    <div class="modal-body"><div class="row g-3">
      <div class="col-12">
        <label class="form-label fw-semibold small" for="edJenjang">Jenjang <span class="text-danger">*</span></label>
        <select class="form-select" id="edJenjang" name="jenjang_id" required>
          <option value="">— Pilih jenjang —</option>
          <?php foreach ($jenjangList as $jl): ?>
          <option value="<?= (int) $jl['id'] ?>"><?= e($jl['kode']) ?> — <?= e($jl['nama']) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="invalid-feedback">Pilih jenjang pendidikan.</div>
      </div>
      <div class="col-12">
        <label class="form-label fw-semibold small" for="edNama">Nama Mata Pelajaran <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="edNama" name="nama" maxlength="100" required>
        <div class="invalid-feedback">Nama wajib diisi, maksimal 100 karakter.</div>
      </div>
      <div class="col-md-7">
        <label class="form-label fw-semibold small" for="edBiaya">Biaya Tambahan / Bulan</label>
        <div class="input-group">
          <span class="input-group-text">Rp</span>
          <input type="number" class="form-control" id="edBiaya" name="biaya_tambahan" min="0" step="1000">
        </div>
      </div>
      <div class="col-md-5">
        <label class="form-label fw-semibold small" for="edUrutan">Urutan</label>
        <input type="number" class="form-control" id="edUrutan" name="urutan" min="0" max="99">
      </div>
      <div class="col-12">
        <div class="form-check form-switch">
          <input class="form-check-input" type="checkbox" id="edAktif" name="aktif" value="1">
          <label class="form-check-label fw-semibold small" for="edAktif">Mata pelajaran aktif</label>
        </div>
      </div>
    </div></div>
    <div class="modal-footer border-0 pt-0"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary" type="submit">Simpan perubahan</button></div>
  </form>
</div></div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var edModal = document.getElementById('editModal');
  if (edModal) {
    edModal.addEventListener('show.bs.modal', function (e) {
      var b = e.relatedTarget;
      document.getElementById('edId').value       = b.dataset.id;
      document.getElementById('edNama').value     = b.dataset.nama;
      document.getElementById('edBiaya').value    = b.dataset.biaya;
      document.getElementById('edUrutan').value   = b.dataset.urutan;
      document.getElementById('edAktif').checked  = b.dataset.aktif === '1';
      var sel = document.getElementById('edJenjang');
      sel.value = b.dataset.jenjang_id;
    });
  }
});
</script>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
