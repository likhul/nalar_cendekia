<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

$pdo = db();

$fJenjang   = (int) input('jenjang');
$jenjangList = $pdo->query('SELECT id, kode, nama FROM jenjang_pendidikan ORDER BY urutan')->fetchAll();

$where  = $fJenjang > 0 ? 'WHERE pb.jenjang_id = :jid' : '';
$params = $fJenjang > 0 ? ['jid' => $fJenjang] : [];
$stmt   = $pdo->prepare("
    SELECT pb.id, pb.nama_paket, pb.harga_paket, pb.aktif, pb.deskripsi,
           j.kode AS jenjang_kode, j.nama AS jenjang_nama, j.id AS jenjang_id,
           (SELECT COUNT(*) FROM paket_mapel pm WHERE pm.paket_id = pb.id) AS jml_mapel,
           (SELECT COUNT(*) FROM pelanggan p  WHERE p.program_id  = pb.id) AS jml_siswa
    FROM paket_bimbel pb
    JOIN jenjang_pendidikan j ON j.id = pb.jenjang_id
    $where
    ORDER BY j.urutan, pb.nama_paket
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

$pageTitle  = 'Paket Bimbel';
$activeMenu = 'paket_bimbel';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <h1 class="h4 fw-bold mb-1">Paket Bimbingan Belajar</h1>
    <p class="small text-muted mb-0">Kelola paket bimbingan belajar, biaya bulanan, dan mata pelajaran yang tercakup.</p>
  </div>
  <?php if (is_admin()): ?>
  <button class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1" type="button" data-bs-toggle="modal" data-bs-target="#tambahModal">
    <i class="bi bi-plus-lg"></i> Tambah Paket
  </button>
  <?php endif; ?>
</div>

<!-- Filter jenjang -->
<div class="d-flex flex-wrap gap-2 mb-3">
  <a href="<?= e(url('paket_bimbel/index.php')) ?>"
     class="btn btn-sm <?= $fJenjang === 0 ? 'btn-primary' : 'btn-outline-secondary' ?>">Semua</a>
  <?php foreach ($jenjangList as $jl): ?>
  <a href="<?= e(url('paket_bimbel/index.php?jenjang=' . (int) $jl['id'])) ?>"
     class="btn btn-sm <?= $fJenjang === (int) $jl['id'] ? 'btn-primary' : 'btn-outline-secondary' ?>">
    <?= e($jl['kode']) ?>
  </a>
  <?php endforeach; ?>
</div>

<div class="card"><div class="card-body">
  <?php if (!$rows): ?>
    <div class="empty-state"><i class="bi bi-box-seam"></i>Belum ada paket bimbel.</div>
  <?php else: ?>
  <div class="table-wrap"><table class="table table-pro align-middle">
    <thead><tr>
      <th>Nama Paket</th>
      <th>Jenjang</th>
      <th class="text-end">Harga / Bulan</th>
      <th class="text-center">Mata Pelajaran</th>
      <th class="text-center">Siswa Aktif</th>
      <th class="text-center">Status</th>
      <th class="text-end">Aksi</th>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr class="<?= (int) $r['aktif'] ? '' : 'opacity-50' ?>">
        <td>
          <a href="<?= e(url('paket_bimbel/detail.php?id=' . (int) $r['id'])) ?>" class="fw-semibold text-decoration-none">
            <?= e($r['nama_paket']) ?>
          </a>
          <?php if ($r['deskripsi']): ?>
            <div class="text-muted small"><?= e(mb_substr($r['deskripsi'], 0, 60, 'UTF-8')) . (mb_strlen($r['deskripsi'], 'UTF-8') > 60 ? '…' : '') ?></div>
          <?php endif; ?>
        </td>
        <td><span class="badge bg-primary"><?= e($r['jenjang_kode']) ?></span></td>
        <td class="text-end fw-semibold"><?= e(rupiah($r['harga_paket'])) ?></td>
        <td class="text-center">
          <a href="<?= e(url('paket_bimbel/detail.php?id=' . (int) $r['id'])) ?>"
             class="badge <?= (int) $r['jml_mapel'] > 0 ? 'bg-info text-dark' : 'bg-secondary-subtle text-secondary' ?> text-decoration-none">
            <?= (int) $r['jml_mapel'] ?> mapel
          </a>
        </td>
        <td class="text-center">
          <span class="badge bg-secondary-subtle text-secondary"><?= (int) $r['jml_siswa'] ?></span>
        </td>
        <td class="text-center">
          <?= (int) $r['aktif']
            ? '<span class="badge bg-success-subtle text-success">Aktif</span>'
            : '<span class="badge bg-secondary-subtle text-secondary">Nonaktif</span>' ?>
        </td>
        <td class="text-end text-nowrap">
          <a href="<?= e(url('paket_bimbel/detail.php?id=' . (int) $r['id'])) ?>"
             class="btn btn-sm btn-outline-secondary" title="Detail"><i class="bi bi-eye"></i></a>
          <?php if (is_admin()): ?>
          <button type="button" class="btn btn-sm btn-outline-primary"
            data-bs-toggle="modal" data-bs-target="#editModal"
            data-id="<?= (int) $r['id'] ?>"
            data-nama="<?= e($r['nama_paket']) ?>"
            data-jenjang_id="<?= (int) $r['jenjang_id'] ?>"
            data-harga="<?= (int) $r['harga_paket'] ?>"
            data-deskripsi="<?= e((string) $r['deskripsi']) ?>"
            data-aktif="<?= (int) $r['aktif'] ?>"
            title="Edit"><i class="bi bi-pencil"></i>
          </button>
          <?php $bisaHapus = ((int) $r['jml_siswa'] === 0); ?>
          <form method="post" action="<?= e(url('paket_bimbel/proses.php')) ?>" class="d-inline"
            <?= $bisaHapus ? 'data-confirm="Hapus paket ' . e($r['nama_paket']) . '? Mata pelajaran yang tercakup juga akan dihapus dari paket ini." data-loading' : '' ?>>
            <?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
            <button class="btn btn-sm btn-outline-danger" type="submit" title="Hapus"
              <?= !$bisaHapus ? 'disabled title="Paket masih dipakai oleh ' . (int) $r['jml_siswa'] . ' siswa"' : '' ?>>
              <i class="bi bi-trash"></i>
            </button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div></div>

<?php if (is_admin()): ?>
<!-- Modal Tambah -->
<div class="modal fade" id="tambahModal" tabindex="-1" aria-labelledby="tbJudul" aria-hidden="true"><div class="modal-dialog modal-dialog-centered">
  <form method="post" action="<?= e(url('paket_bimbel/proses.php')) ?>" class="modal-content needs-validation" data-loading novalidate>
    <?= csrf_field() ?><input type="hidden" name="aksi" value="tambah">
    <div class="modal-header border-0 pb-0"><h2 class="modal-title h5" id="tbJudul">Tambah Paket Bimbel</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
    <div class="modal-body"><div class="row g-3">
      <div class="col-md-5">
        <label class="form-label fw-semibold small" for="tbJenjang">Jenjang <span class="text-danger">*</span></label>
        <select class="form-select" id="tbJenjang" name="jenjang_id" required>
          <option value="">— Pilih —</option>
          <?php foreach ($jenjangList as $jl): ?>
          <option value="<?= (int) $jl['id'] ?>" <?= $fJenjang === (int) $jl['id'] ? 'selected' : '' ?>><?= e($jl['kode']) ?> — <?= e($jl['nama']) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="invalid-feedback">Pilih jenjang.</div>
      </div>
      <div class="col-md-7">
        <label class="form-label fw-semibold small" for="tbNama">Nama Paket <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="tbNama" name="nama_paket" maxlength="100" required placeholder="Paket Akademik SMA">
        <div class="invalid-feedback">Nama paket wajib diisi.</div>
      </div>
      <div class="col-md-6">
        <label class="form-label fw-semibold small" for="tbHarga">Harga / Bulan <span class="text-danger">*</span></label>
        <div class="input-group">
          <span class="input-group-text">Rp</span>
          <input type="number" class="form-control" id="tbHarga" name="harga_paket" min="0" step="1000" required placeholder="500000">
        </div>
        <div class="invalid-feedback">Harga wajib diisi.</div>
      </div>
      <div class="col-12">
        <label class="form-label fw-semibold small" for="tbDesk">Deskripsi</label>
        <textarea class="form-control" id="tbDesk" name="deskripsi" rows="2" maxlength="500" placeholder="Opsional — deskripsi singkat paket"></textarea>
      </div>
    </div></div>
    <div class="modal-footer border-0 pt-0"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary" type="submit">Simpan</button></div>
  </form>
</div></div>

<!-- Modal Edit -->
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="edJudul" aria-hidden="true"><div class="modal-dialog modal-dialog-centered">
  <form method="post" action="<?= e(url('paket_bimbel/proses.php')) ?>" class="modal-content needs-validation" data-loading novalidate>
    <?= csrf_field() ?><input type="hidden" name="aksi" value="edit"><input type="hidden" name="id" id="edId">
    <div class="modal-header border-0 pb-0"><h2 class="modal-title h5" id="edJudul">Edit Paket Bimbel</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
    <div class="modal-body"><div class="row g-3">
      <div class="col-md-5">
        <label class="form-label fw-semibold small" for="edJenjang">Jenjang <span class="text-danger">*</span></label>
        <select class="form-select" id="edJenjang" name="jenjang_id" required>
          <option value="">— Pilih —</option>
          <?php foreach ($jenjangList as $jl): ?>
          <option value="<?= (int) $jl['id'] ?>"><?= e($jl['kode']) ?> — <?= e($jl['nama']) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="invalid-feedback">Pilih jenjang.</div>
      </div>
      <div class="col-md-7">
        <label class="form-label fw-semibold small" for="edNama">Nama Paket <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="edNama" name="nama_paket" maxlength="100" required>
        <div class="invalid-feedback">Nama paket wajib diisi.</div>
      </div>
      <div class="col-md-6">
        <label class="form-label fw-semibold small" for="edHarga">Harga / Bulan <span class="text-danger">*</span></label>
        <div class="input-group">
          <span class="input-group-text">Rp</span>
          <input type="number" class="form-control" id="edHarga" name="harga_paket" min="0" step="1000" required>
        </div>
        <div class="invalid-feedback">Harga wajib diisi.</div>
      </div>
      <div class="col-12">
        <label class="form-label fw-semibold small" for="edDesk">Deskripsi</label>
        <textarea class="form-control" id="edDesk" name="deskripsi" rows="2" maxlength="500"></textarea>
      </div>
      <div class="col-12">
        <div class="form-check form-switch">
          <input class="form-check-input" type="checkbox" id="edAktif" name="aktif" value="1">
          <label class="form-check-label fw-semibold small" for="edAktif">Paket aktif (tersedia untuk pendaftaran)</label>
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
      document.getElementById('edHarga').value    = b.dataset.harga;
      document.getElementById('edDesk').value     = b.dataset.deskripsi;
      document.getElementById('edAktif').checked  = b.dataset.aktif === '1';
      document.getElementById('edJenjang').value  = b.dataset.jenjang_id;
    });
  }
});
</script>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
