<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/kuis_helper.php';

$pdo = db();
kuis_ensure_tables($pdo);

$fJenjang = (int) input('jenjang_id');
$fMapel   = (int) input('mata_pelajaran_id');
$q        = trim(input('q'));

$where  = [];
$params = [];

if ($fJenjang > 0) {
    $where[] = 'k.jenjang_id = :jenjang_id';
    $params['jenjang_id'] = $fJenjang;
}
if ($fMapel > 0) {
    $where[] = 'k.mata_pelajaran_id = :mapel_id';
    $params['mapel_id'] = $fMapel;
}
if ($q !== '') {
    $where[] = '(k.judul LIKE :q1 OR k.deskripsi LIKE :q2 OR mp.nama LIKE :q3)';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $params['q1'] = $params['q2'] = $params['q3'] = $like;
}

$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("
    SELECT k.*,
           mp.nama AS nama_mapel,
           j.kode AS jenjang_kode,
           j.nama AS jenjang_nama,
           (SELECT COUNT(*) FROM kuis_soal ks WHERE ks.kuis_id = k.id) AS jml_soal,
           (SELECT COUNT(*) FROM kuis_hasil kh WHERE kh.kuis_id = k.id) AS jml_pengerjaan,
           (SELECT COUNT(*) FROM sertifikat s WHERE s.kuis_id = k.id) AS jml_sertifikat
    FROM kuis k
    JOIN mata_pelajaran mp ON mp.id = k.mata_pelajaran_id
    JOIN jenjang_pendidikan j ON j.id = k.jenjang_id
    $w
    ORDER BY k.aktif DESC, k.id DESC
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

// KPI Ringkasan
$kpiKuis       = (int) $pdo->query("SELECT COUNT(*) FROM kuis")->fetchColumn();
$kpiSoal       = (int) $pdo->query("SELECT COUNT(*) FROM kuis_soal")->fetchColumn();
$kpiPengerjaan = (int) $pdo->query("SELECT COUNT(*) FROM kuis_hasil")->fetchColumn();
$kpiSertifikat = (int) $pdo->query("SELECT COUNT(*) FROM sertifikat")->fetchColumn();

// List Jenjang & Mapel untuk dropdown
$jenjangList = $pdo->query("SELECT id, kode, nama FROM jenjang_pendidikan ORDER BY urutan")->fetchAll();
$mapelList   = $pdo->query("SELECT id, jenjang_id, nama FROM mata_pelajaran WHERE aktif = 1 ORDER BY jenjang_id, nama")->fetchAll();

$pageTitle  = 'Kuis Interaktif & Sertifikat';
$activeMenu = 'kuis';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <h1 class="h4 fw-bold mb-1">Kuis Interaktif &amp; Sertifikat Kelulusan</h1>
    <p class="small text-muted mb-0">Kelola bank soal pilihan ganda per mata pelajaran. Siswa yang lulus otomatis mendapatkan sertifikat resmi ber-QR validasi.</p>
  </div>
  <?php if (is_admin()): ?>
  <button class="btn btn-sm btn-primary fw-semibold" type="button" data-bs-toggle="modal" data-bs-target="#tambahKuisModal">
    <i class="bi bi-plus-lg me-1"></i>Buat Kuis Baru
  </button>
  <?php endif; ?>
</div>

<!-- KPI Ringkasan -->
<section class="stat-grid mb-3">
  <div class="card stat-card py-2 px-3">
    <span class="stat-label">Total Kuis</span>
    <b class="stat-value text-primary"><?= $kpiKuis ?></b>
    <span class="stat-sub">Paket evaluasi online</span>
  </div>
  <div class="card stat-card py-2 px-3">
    <span class="stat-label">Bank Soal</span>
    <b class="stat-value text-info-emphasis"><?= $kpiSoal ?></b>
    <span class="stat-sub">Butir soal pilihan ganda</span>
  </div>
  <div class="card stat-card py-2 px-3">
    <span class="stat-label">Total Pengerjaan</span>
    <b class="stat-value text-warning-emphasis"><?= $kpiPengerjaan ?></b>
    <span class="stat-sub">Riwayat submit siswa</span>
  </div>
  <div class="card stat-card py-2 px-3">
    <span class="stat-label">Sertifikat Terbit</span>
    <b class="stat-value text-success"><?= $kpiSertifikat ?></b>
    <span class="stat-sub">Otomatis saat lulus KKM</span>
  </div>
</section>

<!-- Filter Pencarian -->
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body p-3">
    <form method="get" class="row g-2 align-items-center" data-loading>
      <div class="col-12 col-md-4">
        <input type="search" class="form-control form-control-sm" name="q" value="<?= e($q) ?>" placeholder="Cari judul kuis, mata pelajaran...">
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
          <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('kuis/index.php')) ?>">Reset</a>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>

<!-- Daftar Kuis -->
<div class="card border-0 shadow-sm">
  <div class="card-body p-0">
    <?php if (!$rows): ?>
      <div class="empty-state py-5">
        <i class="bi bi-patch-question fs-2 d-block mb-2 text-muted"></i>
        Belum ada kuis yang dibuat. Klik <b>Buat Kuis Baru</b> untuk mulai menambahkan evaluasi interaktif.
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
          <thead class="table-light">
            <tr>
              <th>Judul Kuis &amp; Deskripsi</th>
              <th>Jenjang / Mapel</th>
              <th class="text-center">Soal</th>
              <th class="text-center">Durasi / KKM</th>
              <th class="text-center">Pengerjaan &amp; Sertifikat</th>
              <th class="text-center">Status</th>
              <th class="text-end" style="min-width: 240px;">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td>
                  <div class="fw-bold text-dark"><?= e($r['judul']) ?></div>
                  <?php if ($r['deskripsi']): ?>
                    <div class="text-muted" style="font-size: 0.74rem; max-width: 340px;"><?= e(mb_strimwidth((string)$r['deskripsi'], 0, 95, '...')) ?></div>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="badge bg-primary-subtle text-primary me-1"><?= e($r['jenjang_kode']) ?></span>
                  <span class="fw-semibold"><?= e($r['nama_mapel']) ?></span>
                </td>
                <td class="text-center">
                  <span class="badge <?= (int)$r['jml_soal'] > 0 ? 'bg-info-subtle text-info-emphasis' : 'bg-warning-subtle text-warning-emphasis' ?>">
                    <?= (int)$r['jml_soal'] ?> Soal
                  </span>
                </td>
                <td class="text-center">
                  <div><i class="bi bi-clock text-muted me-1"></i><?= (int)$r['durasi_menit'] ?> mnt</div>
                  <div class="text-muted" style="font-size: 0.72rem;">KKM: <b><?= (int)$r['nilai_lulus'] ?></b></div>
                </td>
                <td class="text-center">
                  <div><b><?= (int)$r['jml_pengerjaan'] ?></b> dikerjakan</div>
                  <div class="text-success" style="font-size: 0.72rem;"><i class="bi bi-award-fill me-1"></i><?= (int)$r['jml_sertifikat'] ?> sertifikat</div>
                </td>
                <td class="text-center">
                  <?php if ((int)$r['aktif'] === 1): ?>
                    <span class="pill good">Aktif</span>
                  <?php else: ?>
                    <span class="pill">Nonaktif</span>
                  <?php endif; ?>
                </td>
                <td class="text-end">
                  <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                    <a href="<?= e(url('kuis/soal.php?id=' . (int)$r['id'])) ?>" class="btn btn-xs btn-primary" title="Kelola Soal Pilihan Ganda">
                      <i class="bi bi-list-check me-1"></i>Soal
                    </a>
                    <a href="<?= e(url('kuis/hasil.php?id=' . (int)$r['id'])) ?>" class="btn btn-xs btn-outline-success" title="Lihat Hasil Siswa & Sertifikat">
                      <i class="bi bi-award me-1"></i>Hasil
                    </a>
                    <?php if (is_admin()): ?>
                      <form method="post" action="<?= e(url('kuis/proses.php')) ?>" class="d-inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="toggle_aktif">
                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                        <button type="submit" class="btn btn-xs btn-outline-secondary" title="<?= (int)$r['aktif'] === 1 ? 'Nonaktifkan kuis' : 'Aktifkan kuis' ?>">
                          <i class="bi <?= (int)$r['aktif'] === 1 ? 'bi-pause-circle' : 'bi-play-circle' ?>"></i>
                        </button>
                      </form>
                      <form method="post" action="<?= e(url('kuis/proses.php')) ?>" class="d-inline" data-confirm="Hapus kuis '<?= e($r['judul']) ?>' beserta seluruh soal dan riwayat pengerjaannya?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="hapus_kuis">
                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                        <button type="submit" class="btn btn-xs btn-outline-danger" title="Hapus Kuis">
                          <i class="bi bi-trash"></i>
                        </button>
                      </form>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php if (is_admin()): ?>
<!-- Modal Buat Kuis Baru -->
<div class="modal fade" id="tambahKuisModal" tabindex="-1" aria-labelledby="tambahKuisJudul" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= e(url('kuis/proses.php')) ?>" class="modal-content border-0 shadow" data-loading>
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="tambah_kuis">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold" id="tambahKuisJudul"><i class="bi bi-patch-question me-2 text-primary"></i>Buat Kuis Interaktif Baru</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body small">
        <div class="mb-3">
          <label class="form-label fw-semibold">Judul Kuis / Evaluasi <span class="text-danger">*</span></label>
          <input type="text" class="form-control form-control-sm" name="judul" placeholder="Contoh: Kuis Pemahaman Aljabar &amp; Persamaan Linear" required maxlength="150">
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label fw-semibold">Jenjang <span class="text-danger">*</span></label>
            <select class="form-select form-select-sm no-ac" name="jenjang_id" id="kuisJenjang" required>
              <option value="">Pilih Jenjang</option>
              <?php foreach ($jenjangList as $jn): ?>
                <option value="<?= (int)$jn['id'] ?>"><?= e($jn['kode']) ?> - <?= e($jn['nama']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label fw-semibold">Mata Pelajaran <span class="text-danger">*</span></label>
            <select class="form-select form-select-sm no-ac" name="mata_pelajaran_id" id="kuisMapel" required>
              <option value="">Pilih Mapel</option>
              <?php foreach ($mapelList as $mp): ?>
                <option value="<?= (int)$mp['id'] ?>" data-jenjang="<?= (int)$mp['jenjang_id'] ?>"><?= e($mp['nama']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label fw-semibold">Durasi Pengerjaan (Menit) <span class="text-danger">*</span></label>
            <input type="number" class="form-control form-control-sm" name="durasi_menit" value="15" min="1" max="180" required>
          </div>
          <div class="col-6">
            <label class="form-label fw-semibold">Nilai Minimum Lulus (KKM) <span class="text-danger">*</span></label>
            <input type="number" class="form-control form-control-sm" name="nilai_lulus" value="75" min="1" max="100" required>
            <div class="form-text" style="font-size: 0.7rem;">Sertifikat otomatis terbit jika nilai &ge; KKM.</div>
          </div>
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold">Deskripsi / Petunjuk Pengerjaan</label>
          <textarea class="form-control form-control-sm" name="deskripsi" rows="2" placeholder="Jelaskan cakupan materi kuis dan ketentuan kelulusan..."></textarea>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-sm btn-primary fw-semibold">Simpan &amp; Tambah Soal</button>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var selJ = document.getElementById('kuisJenjang');
  var selM = document.getElementById('kuisMapel');
  if (selJ && selM) {
    var allOpts = Array.from(selM.querySelectorAll('option[data-jenjang]'));
    selJ.addEventListener('change', function () {
      var jid = this.value;
      selM.value = '';
      allOpts.forEach(function (opt) {
        opt.hidden = (jid !== '' && opt.getAttribute('data-jenjang') !== jid);
      });
    });
  }
});
</script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
