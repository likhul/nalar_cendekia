<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

$pdo = db();

// Self-healing migration jika tabel materi_belajar belum siap
try {
    $pdo->query("SELECT 1 FROM materi_belajar LIMIT 1");
} catch (Throwable $e) {
    @include_once __DIR__ . '/../database/migrate.php';
}

$fJenjang = (int) input('jenjang_id');
$fMapel   = (int) input('mata_pelajaran_id');
$q        = trim(input('q'));

$where  = [];
$params = [];

if ($fJenjang > 0) {
    $where[] = 'm.jenjang_id = :jenjang_id';
    $params['jenjang_id'] = $fJenjang;
}
if ($fMapel > 0) {
    $where[] = 'm.mata_pelajaran_id = :mapel_id';
    $params['mapel_id'] = $fMapel;
}
if ($q !== '') {
    $where[] = '(m.judul LIKE :q1 OR m.deskripsi LIKE :q2 OR mp.nama LIKE :q3)';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $params['q1'] = $params['q2'] = $params['q3'] = $like;
}

$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("
    SELECT m.*, mp.nama AS nama_mapel, j.kode AS jenjang_kode, j.nama AS jenjang_nama
    FROM materi_belajar m
    JOIN mata_pelajaran mp ON mp.id = m.mata_pelajaran_id
    JOIN jenjang_pendidikan j ON j.id = m.jenjang_id
    $w
    ORDER BY j.urutan, mp.nama, m.id DESC
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

// List Jenjang & Mapel untuk dropdown
$jenjangList = $pdo->query("SELECT id, kode, nama FROM jenjang_pendidikan ORDER BY urutan")->fetchAll();
$mapelList   = $pdo->query("SELECT id, jenjang_id, nama FROM mata_pelajaran WHERE aktif = 1 ORDER BY jenjang_id, nama")->fetchAll();

$pageTitle  = 'Modul & Materi Belajar';
$activeMenu = 'materi';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <h1 class="h4 fw-bold mb-1">Modul &amp; Materi Digital</h1>
    <p class="small text-muted mb-0">Bank soal, ringkasan rumus, dan modul ajar digital untuk akses bimbingan belajar.</p>
  </div>
  <?php if (is_admin()): ?>
  <button class="btn btn-sm btn-primary fw-semibold" type="button" data-bs-toggle="modal" data-bs-target="#tambahModal">
    <i class="bi bi-cloud-arrow-up me-1"></i>Tambah Modul Materi
  </button>
  <?php endif; ?>
</div>

<!-- Filter Pencarian -->
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body p-3">
    <form method="get" class="row g-2 align-items-center" data-loading>
      <div class="col-12 col-md-4">
        <input type="search" class="form-control form-control-sm" name="q" value="<?= e($q) ?>" placeholder="Cari judul modul, mapel...">
      </div>
      <div class="col-6 col-md-3">
        <select class="form-select form-select-sm" name="jenjang_id" onchange="this.form.submit()">
          <option value="">Semua Jenjang</option>
          <?php foreach ($jenjangList as $jn): ?>
            <option value="<?= (int)$jn['id'] ?>" <?= $fJenjang === (int)$jn['id'] ? 'selected' : '' ?>><?= e($jn['kode']) ?> - <?= e($jn['nama']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-3">
        <select class="form-select form-select-sm" name="mata_pelajaran_id" onchange="this.form.submit()">
          <option value="">Semua Mapel</option>
          <?php foreach ($mapelList as $mp): ?>
            <option value="<?= (int)$mp['id'] ?>" <?= $fMapel === (int)$mp['id'] ? 'selected' : '' ?>><?= e($mp['nama']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-2 d-flex gap-1">
        <button class="btn btn-sm btn-primary w-100" type="submit"><i class="bi bi-search me-1"></i>Filter</button>
        <?php if ($q !== '' || $fJenjang > 0 || $fMapel > 0): ?>
          <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('materi/index.php')) ?>" title="Reset">Reset</a>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>

<!-- Tabel Daftar Modul Materi -->
<div class="card border-0 shadow-sm">
  <div class="card-body p-0">
    <?php if (!$rows): ?>
      <div class="empty-state py-4 text-center">
        <i class="bi bi-journal-x display-6 text-muted mb-2"></i>
        <div class="small text-muted">Belum ada modul materi belajar. Klik tombol "Tambah Modul Materi" untuk mengunggah link materi.</div>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table table-hover align-middle mb-0 small">
          <thead class="table-light">
            <tr>
              <th style="min-width: 200px;">Judul Modul / Ringkasan</th>
              <th>Mata Pelajaran</th>
              <th>Jenjang</th>
              <th>Format</th>
              <th>Tanggal Rilis</th>
              <th class="text-end" style="min-width: 120px;">Aksi</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($rows as $r): ?>
            <?php
              $badgeTipe = $r['tipe'] === 'pdf' ? 'bg-danger-subtle text-danger' : ($r['tipe'] === 'drive' ? 'bg-primary-subtle text-primary' : 'bg-info-subtle text-info');
              $iconTipe  = $r['tipe'] === 'pdf' ? 'bi-filetype-pdf' : ($r['tipe'] === 'drive' ? 'bi-google-drive' : 'bi-link-45deg');
            ?>
            <tr>
              <td>
                <div class="fw-bold"><?= e($r['judul']) ?></div>
                <div class="text-muted text-truncate" style="max-width: 320px; font-size: 0.72rem;"><?= e((string)$r['deskripsi'] ?: 'Tidak ada deskripsi tambahan') ?></div>
              </td>
              <td><span class="badge bg-secondary-subtle text-secondary"><?= e($r['nama_mapel']) ?></span></td>
              <td><?= e($r['jenjang_kode']) ?></td>
              <td>
                <span class="badge <?= $badgeTipe ?>"><i class="bi <?= $iconTipe ?> me-1"></i><?= strtoupper($r['tipe']) ?></span>
              </td>
              <td><?= e(date('d M Y', strtotime($r['dibuat_pada']))) ?></td>
              <td class="text-end text-nowrap">
                <a href="<?= e($r['url_file']) ?>" target="_blank" class="btn btn-xs btn-outline-primary py-1 px-2" title="Buka Materi">
                  <i class="bi bi-box-arrow-up-right me-1"></i>Buka
                </a>
                <?php if (is_admin()): ?>
                <button type="button" class="btn btn-xs btn-outline-secondary py-1 px-2 ms-1"
                        data-bs-toggle="modal" data-bs-target="#editModal"
                        data-id="<?= (int)$r['id'] ?>"
                        data-judul="<?= e($r['judul']) ?>"
                        data-jenjang="<?= (int)$r['jenjang_id'] ?>"
                        data-mapel="<?= (int)$r['mata_pelajaran_id'] ?>"
                        data-tipe="<?= e($r['tipe']) ?>"
                        data-url="<?= e($r['url_file']) ?>"
                        data-deskripsi="<?= e((string)$r['deskripsi']) ?>"
                        title="Edit">
                  <i class="bi bi-pencil"></i>
                </button>
                <form method="post" action="<?= e(url('materi/proses.php')) ?>" class="d-inline ms-1"
                      data-confirm="Hapus modul materi ini?" data-loading>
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

<!-- Modal Tambah Modul Materi -->
<div class="modal fade" id="tambahModal" tabindex="-1" aria-labelledby="tambahJudul" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= e(url('materi/proses.php')) ?>" class="modal-content border-0 shadow">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="tambah">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold" id="tambahJudul"><i class="bi bi-cloud-arrow-up me-2 text-primary"></i>Tambah Modul Belajar Digital</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body small">
        <div class="mb-3">
          <label class="form-label fw-semibold">Judul Modul / Ringkasan <span class="text-danger">*</span></label>
          <input type="text" class="form-control form-control-sm" name="judul" placeholder="Contoh: Modul Rumus Cepat Matematika &amp; Trik Soal" required>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label fw-semibold">Jenjang <span class="text-danger">*</span></label>
            <select class="form-select form-select-sm" name="jenjang_id" id="tambahJenjang" required>
              <option value="">Pilih</option>
              <?php foreach ($jenjangList as $jn): ?>
                <option value="<?= (int)$jn['id'] ?>"><?= e($jn['kode']) ?> - <?= e($jn['nama']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label fw-semibold">Mata Pelajaran <span class="text-danger">*</span></label>
            <select class="form-select form-select-sm" name="mata_pelajaran_id" id="tambahMapel" required>
              <option value="">Pilih</option>
              <?php foreach ($mapelList as $mp): ?>
                <option value="<?= (int)$mp['id'] ?>" data-jenjang="<?= (int)$mp['jenjang_id'] ?>"><?= e($mp['nama']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-5">
            <label class="form-label fw-semibold">Tipe Sumber</label>
            <select class="form-select form-select-sm" name="tipe" required>
              <option value="drive">Google Drive</option>
              <option value="pdf">PDF File / Cloud</option>
              <option value="link">Tautan Web</option>
            </select>
          </div>
          <div class="col-7">
            <label class="form-label fw-semibold">Tautan / URL File <span class="text-danger">*</span></label>
            <input type="url" class="form-control form-control-sm" name="url_file" placeholder="https://drive.google.com/..." required>
          </div>
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold">Deskripsi / Bab Materi</label>
          <textarea class="form-control form-control-sm" name="deskripsi" rows="2" placeholder="Contoh: Bab 1-3 Aljabar &amp; Geometri dasar"></textarea>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-sm btn-primary fw-semibold"><i class="bi bi-check-lg me-1"></i>Simpan Modul</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Edit Modul Materi -->
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editJudul" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= e(url('materi/proses.php')) ?>" class="modal-content border-0 shadow">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="edit">
      <input type="hidden" name="id" id="editId">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold" id="editJudul"><i class="bi bi-pencil-square me-2 text-primary"></i>Edit Modul Belajar</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body small">
        <div class="mb-3">
          <label class="form-label fw-semibold">Judul Modul / Ringkasan <span class="text-danger">*</span></label>
          <input type="text" class="form-control form-control-sm" name="judul" id="editJudulInput" required>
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
            <label class="form-label fw-semibold">Mata Pelajaran <span class="text-danger">*</span></label>
            <select class="form-select form-select-sm" name="mata_pelajaran_id" id="editMapel" required>
              <?php foreach ($mapelList as $mp): ?>
                <option value="<?= (int)$mp['id'] ?>"><?= e($mp['nama']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-5">
            <label class="form-label fw-semibold">Tipe Sumber</label>
            <select class="form-select form-select-sm" name="tipe" id="editTipe" required>
              <option value="drive">Google Drive</option>
              <option value="pdf">PDF File / Cloud</option>
              <option value="link">Tautan Web</option>
            </select>
          </div>
          <div class="col-7">
            <label class="form-label fw-semibold">Tautan / URL File <span class="text-danger">*</span></label>
            <input type="url" class="form-control form-control-sm" name="url_file" id="editUrl" required>
          </div>
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold">Deskripsi / Bab Materi</label>
          <textarea class="form-control form-control-sm" name="deskripsi" id="editDeskripsi" rows="2"></textarea>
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
      document.getElementById('editJudulInput').value = b.getAttribute('data-judul');
      document.getElementById('editJenjang').value = b.getAttribute('data-jenjang');
      document.getElementById('editMapel').value = b.getAttribute('data-mapel');
      document.getElementById('editTipe').value = b.getAttribute('data-tipe');
      document.getElementById('editUrl').value = b.getAttribute('data-url');
      document.getElementById('editDeskripsi').value = b.getAttribute('data-deskripsi');
    });
  }
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
