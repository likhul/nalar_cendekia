<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

$pdo = db();

// Self-healing migration jika tabel kelas belum ada
try {
    $pdo->query("SELECT 1 FROM kelas LIMIT 1");
} catch (Throwable $e) {
    @include_once __DIR__ . '/../database/migrate.php';
}

$fJenjang = (int) input('jenjang_id');
$q        = trim(input('q'));

$where  = [];
$params = [];

if ($fJenjang > 0) {
    $where[] = 'k.jenjang_id = :jenjang_id';
    $params['jenjang_id'] = $fJenjang;
}
if ($q !== '') {
    $where[] = '(k.nama_kelas LIKE :q1 OR k.tentor LIKE :q2 OR k.ruang LIKE :q3)';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $params['q1'] = $params['q2'] = $params['q3'] = $like;
}

$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("
    SELECT k.*, j.kode AS jenjang_kode, j.nama AS jenjang_nama,
           t.id AS tentor_id_ref, t.kode_tentor,
           (SELECT COUNT(*) FROM kelas_siswa ks WHERE ks.kelas_id = k.id AND ks.status = 'aktif') AS jml_siswa
    FROM kelas k
    JOIN jenjang_pendidikan j ON j.id = k.jenjang_id
    LEFT JOIN tentor t ON t.id = k.tentor_id
    $w
    ORDER BY k.aktif DESC, j.urutan, k.nama_kelas
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

// List Jenjang untuk filter & form
$jenjangList = $pdo->query("SELECT id, kode, nama FROM jenjang_pendidikan ORDER BY urutan")->fetchAll();

// List Tentor Aktif untuk pilihan tentor pembimbing
$tentorList = $pdo->query("SELECT id, kode_tentor, nama, gelar FROM tentor WHERE status = 'aktif' ORDER BY nama")->fetchAll();

// KPI Ringkasan
$kpiTotalKelas = count($rows);
$kpiTotalSiswa = array_sum(array_column($rows, 'jml_siswa'));
$kpiKapasitas  = array_sum(array_column($rows, 'kapasitas'));

$pageTitle  = 'Manajemen Rombel Kelas';
$activeMenu = 'kelas';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <h1 class="h4 fw-bold mb-1">Rombel Kelas Belajar</h1>
    <p class="small text-muted mb-0">Kelola rombongan belajar, kapasitas kelas, tentor pembimbing, dan absensi sesi kelompok.</p>
  </div>
  <?php if (is_admin()): ?>
  <button class="btn btn-sm btn-primary fw-semibold" type="button" data-bs-toggle="modal" data-bs-target="#tambahModal">
    <i class="bi bi-plus-lg me-1"></i>Buat Rombel Baru
  </button>
  <?php endif; ?>
</div>

<!-- KPI Cards Ringkas & Responsif -->
<section class="stat-grid mb-3">
  <div class="card stat-card py-2 px-3">
    <span class="stat-label small">Total Rombel</span>
    <b class="stat-value h5 mb-0 text-primary"><?= $kpiTotalKelas ?></b>
    <span class="stat-sub small text-muted">Kelas terdaftar</span>
  </div>
  <div class="card stat-card py-2 px-3">
    <span class="stat-label small">Siswa Terplotting</span>
    <b class="stat-value h5 mb-0 text-success"><?= $kpiTotalSiswa ?></b>
    <span class="stat-sub small text-muted">Dari total <?= $kpiKapasitas ?> kursi</span>
  </div>
  <div class="card stat-card py-2 px-3">
    <span class="stat-label small">Tingkat Keterisian</span>
    <b class="stat-value h5 mb-0 text-warning-emphasis">
      <?= $kpiKapasitas > 0 ? round(($kpiTotalSiswa / $kpiKapasitas) * 100) : 0 ?>%
    </b>
    <span class="stat-sub small text-muted">Kapasitas rombel</span>
  </div>
</section>

<!-- Filter Pencarian -->
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body p-3">
    <form method="get" class="row g-2 align-items-center" data-loading>
      <div class="col-12 col-md-4">
        <input type="search" class="form-control form-control-sm" name="q" value="<?= e($q) ?>" placeholder="Cari nama rombel, tentor, ruang...">
      </div>
      <div class="col-6 col-md-3">
        <select class="form-select form-select-sm" name="jenjang_id" onchange="this.form.submit()">
          <option value="">Semua Jenjang</option>
          <?php foreach ($jenjangList as $jn): ?>
            <option value="<?= (int)$jn['id'] ?>" <?= $fJenjang === (int)$jn['id'] ? 'selected' : '' ?>><?= e($jn['kode']) ?> - <?= e($jn['nama']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-2 d-flex gap-1">
        <button class="btn btn-sm btn-primary w-100" type="submit"><i class="bi bi-search me-1"></i>Filter</button>
        <?php if ($q !== '' || $fJenjang > 0): ?>
          <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('kelas/index.php')) ?>" title="Reset">Reset</a>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>

<!-- Daftar Rombel Kelas -->
<div class="card border-0 shadow-sm">
  <div class="card-body p-0">
    <?php if (!$rows): ?>
      <div class="empty-state py-4 text-center">
        <i class="bi bi-people display-6 text-muted mb-2"></i>
        <div class="small text-muted">Belum ada rombel kelas yang cocok. Klik tombol "Buat Rombel Baru" untuk menambahkan.</div>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table table-hover align-middle mb-0 small">
          <thead class="table-light">
            <tr>
              <th style="min-width: 180px;">Nama Rombel / Kelas</th>
              <th>Jenjang</th>
              <th>Tentor Pembimbing</th>
              <th>Ruang</th>
              <th class="text-center">Kapasitas Siswa</th>
              <th>Status</th>
              <th class="text-end" style="min-width: 140px;">Aksi</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($rows as $r): ?>
            <?php
              $persen = (int)$r['kapasitas'] > 0 ? round(((int)$r['jml_siswa'] / (int)$r['kapasitas']) * 100) : 0;
              $badgeKapasitas = $persen >= 100 ? 'bg-danger' : ($persen >= 75 ? 'bg-warning text-dark' : 'bg-primary');
            ?>
            <tr>
              <td>
                <a href="<?= e(url('kelas/detail.php?id=' . (int)$r['id'])) ?>" class="fw-bold text-decoration-none text-primary">
                  <?= e($r['nama_kelas']) ?>
                </a>
                <div class="text-muted" style="font-size: 0.72rem;">TA: <?= e($r['tahun_ajaran']) ?></div>
              </td>
              <td><span class="badge bg-secondary-subtle text-secondary"><?= e($r['jenjang_kode']) ?></span></td>
              <td>
                <?php if (!empty($r['tentor_id_ref'])): ?>
                  <a href="<?= e(url('tentor/detail.php?id=' . (int)$r['tentor_id_ref'])) ?>" class="text-decoration-none fw-semibold text-dark hover-primary d-inline-flex align-items-center gap-1">
                    <i class="bi bi-person-workspace text-primary"></i> <?= e($r['tentor']) ?>
                  </a>
                <?php else: ?>
                  <span class="text-muted"><?= e($r['tentor'] ?: 'Belum ditetapkan') ?></span>
                <?php endif; ?>
              </td>
              <td><?= e($r['ruang'] ?: '-') ?></td>
              <td class="text-center">
                <span class="badge <?= $badgeKapasitas ?>">
                  <?= (int)$r['jml_siswa'] ?> / <?= (int)$r['kapasitas'] ?>
                </span>
              </td>
              <td>
                <?= (int)$r['aktif'] ? '<span class="badge bg-success-subtle text-success">Aktif</span>' : '<span class="badge bg-secondary-subtle text-secondary">Nonaktif</span>' ?>
              </td>
              <td class="text-end text-nowrap">
                <a href="<?= e(url('kelas/detail.php?id=' . (int)$r['id'])) ?>" class="btn btn-xs btn-primary py-1 px-2" title="Kelola Siswa & Presensi">
                  <i class="bi bi-person-check me-1"></i>Kelola
                </a>
                <?php if (is_admin()): ?>
                <button type="button" class="btn btn-xs btn-outline-secondary py-1 px-2 ms-1"
                        data-bs-toggle="modal" data-bs-target="#editModal"
                        data-id="<?= (int)$r['id'] ?>"
                        data-nama="<?= e($r['nama_kelas']) ?>"
                        data-jenjang="<?= (int)$r['jenjang_id'] ?>"
                        data-tentor-id="<?= (int)($r['tentor_id'] ?? 0) ?>"
                        data-tentor="<?= e((string)$r['tentor']) ?>"
                        data-ruang="<?= e((string)$r['ruang']) ?>"
                        data-kapasitas="<?= (int)$r['kapasitas'] ?>"
                        data-tahun="<?= e($r['tahun_ajaran']) ?>"
                        data-aktif="<?= (int)$r['aktif'] ?>"
                        title="Edit">
                  <i class="bi bi-pencil"></i>
                </button>
                <form method="post" action="<?= e(url('kelas/proses.php')) ?>" class="d-inline ms-1"
                      data-confirm="Hapus rombel kelas ini? Data plotting siswa di kelas ini juga akan terhapus." data-loading>
                  <?= csrf_field() ?>
                  <input type="hidden" name="aksi" value="hapus">
                  <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <button class="btn btn-xs btn-outline-danger py-1 px-2" type="submit" title="Hapus">
                    <i class="bi bi-trash"></i>
                  </button>
                </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- Modal Tambah Kelas -->
<div class="modal fade" id="tambahModal" tabindex="-1" aria-labelledby="tambahJudul" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= e(url('kelas/proses.php')) ?>" class="modal-content border-0 shadow">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="tambah">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold" id="tambahJudul"><i class="bi bi-people-fill me-2 text-primary"></i>Buat Rombel Kelas Baru</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body small">
        <div class="mb-3">
          <label class="form-label fw-semibold">Nama Kelas / Rombel <span class="text-danger">*</span></label>
          <input type="text" class="form-control form-control-sm" name="nama_kelas" placeholder="Contoh: 12 SMA - Pejuang UTBK SNBT" required>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label fw-semibold">Jenjang <span class="text-danger">*</span></label>
            <select class="form-select form-select-sm" name="jenjang_id" required>
              <option value="">Pilih</option>
              <?php foreach ($jenjangList as $jn): ?>
                <option value="<?= (int)$jn['id'] ?>"><?= e($jn['kode']) ?> - <?= e($jn['nama']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label fw-semibold">Kapasitas Maksimal</label>
            <input type="number" class="form-control form-control-sm" name="kapasitas" value="15" min="1" max="50" required>
          </div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label fw-semibold">Tentor Pembimbing</label>
            <select class="form-select form-select-sm" name="tentor_id">
              <option value="">-- Pilih Tentor (Opsional) --</option>
              <?php foreach ($tentorList as $t): ?>
                <option value="<?= (int)$t['id'] ?>"><?= e($t['nama']) ?><?= $t['gelar'] ? ', ' . e($t['gelar']) : '' ?> (<?= e($t['kode_tentor']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label fw-semibold">Ruangan</label>
            <input type="text" class="form-control form-control-sm" name="ruang" placeholder="Contoh: Ruang Bima (Lt. 2)">
          </div>
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold">Tahun Ajaran</label>
          <input type="text" class="form-control form-control-sm" name="tahun_ajaran" value="2026/2027">
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-sm btn-primary fw-semibold"><i class="bi bi-check-lg me-1"></i>Simpan Rombel</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Edit Kelas -->
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editJudul" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= e(url('kelas/proses.php')) ?>" class="modal-content border-0 shadow">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="edit">
      <input type="hidden" name="id" id="editId">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold" id="editJudul"><i class="bi bi-pencil-square me-2 text-primary"></i>Edit Data Rombel Kelas</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body small">
        <div class="mb-3">
          <label class="form-label fw-semibold">Nama Kelas / Rombel <span class="text-danger">*</span></label>
          <input type="text" class="form-control form-control-sm" name="nama_kelas" id="editNama" required>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label fw-semibold">Jenjang <span class="text-danger">*</span></label>
            <select class="form-select form-select-sm" name="jenjang_id" id="editJenjang" required>
              <?php foreach ($jenjangList as $jn): ?>
                <option value="<?= (int)$jn['id'] ?>"><?= e($jn['kode']) ?> - <?= e($jn['nama']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label fw-semibold">Kapasitas Maksimal</label>
            <input type="number" class="form-control form-control-sm" name="kapasitas" id="editKapasitas" min="1" max="50" required>
          </div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label fw-semibold">Tentor Pembimbing</label>
            <select class="form-select form-select-sm" name="tentor_id" id="editTentorId">
              <option value="">-- Pilih Tentor (Opsional) --</option>
              <?php foreach ($tentorList as $t): ?>
                <option value="<?= (int)$t['id'] ?>"><?= e($t['nama']) ?><?= $t['gelar'] ? ', ' . e($t['gelar']) : '' ?> (<?= e($t['kode_tentor']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label fw-semibold">Ruangan</label>
            <input type="text" class="form-control form-control-sm" name="ruang" id="editRuang">
          </div>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-6">
            <label class="form-label fw-semibold">Tahun Ajaran</label>
            <input type="text" class="form-control form-control-sm" name="tahun_ajaran" id="editTahun">
          </div>
          <div class="col-6">
            <label class="form-label fw-semibold">Status Kelas</label>
            <select class="form-select form-select-sm" name="aktif" id="editAktif">
              <option value="1">Aktif</option>
              <option value="0">Nonaktif</option>
            </select>
          </div>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-sm btn-primary fw-semibold"><i class="bi bi-check-lg me-1"></i>Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var editModal = document.getElementById('editModal');
  if (editModal) {
    editModal.addEventListener('show.bs.modal', function (event) {
      var b = event.relatedTarget;
      document.getElementById('editId').value = b.getAttribute('data-id');
      document.getElementById('editNama').value = b.getAttribute('data-nama');
      document.getElementById('editJenjang').value = b.getAttribute('data-jenjang');
      document.getElementById('editTentorId').value = b.getAttribute('data-tentor-id') || '';
      document.getElementById('editRuang').value = b.getAttribute('data-ruang');
      document.getElementById('editKapasitas').value = b.getAttribute('data-kapasitas');
      document.getElementById('editTahun').value = b.getAttribute('data-tahun');
      document.getElementById('editAktif').value = b.getAttribute('data-aktif');
    });
  }
});
</script>

</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
