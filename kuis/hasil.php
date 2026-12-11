<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/kuis_helper.php';

$pdo = db();
kuis_ensure_tables($pdo);

$kuisId = (int) input('id');
$stmtK = $pdo->prepare("
    SELECT k.*, mp.nama AS nama_mapel, j.kode AS jenjang_kode
    FROM kuis k
    JOIN mata_pelajaran mp ON mp.id = k.mata_pelajaran_id
    JOIN jenjang_pendidikan j ON j.id = k.jenjang_id
    WHERE k.id = ?
");
$stmtK->execute([$kuisId]);
$kuis = $stmtK->fetch();

if (!$kuis) {
    set_flash('danger', 'Kuis tidak ditemukan.');
    redirect('kuis/index.php');
}

$stmtH = $pdo->prepare("
    SELECT kh.*, p.nama_siswa, p.jenjang, s.kode_sertifikat
    FROM kuis_hasil kh
    JOIN pelanggan p ON p.id = kh.pelanggan_id
    LEFT JOIN sertifikat s ON s.pelanggan_id = kh.pelanggan_id AND s.kuis_id = kh.kuis_id
    WHERE kh.kuis_id = ?
    ORDER BY kh.dikerjakan_pada DESC, kh.id DESC
");
$stmtH->execute([$kuisId]);
$hasilList = $stmtH->fetchAll();

$totalSubmit = count($hasilList);
$totalLulus  = count(array_filter($hasilList, fn($h) => (int)$h['lulus'] === 1));
$rataNilai   = $totalSubmit > 0 ? round(array_sum(array_map(fn($h) => (float)$h['nilai'], $hasilList)) / $totalSubmit, 1) : 0;

$pageTitle  = 'Hasil Kuis & Sertifikat — ' . $kuis['judul'];
$activeMenu = 'kuis';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <div class="d-flex align-items-center gap-2 mb-1">
      <a href="<?= e(url('kuis/index.php')) ?>" class="btn btn-xs btn-outline-secondary"><i class="bi bi-arrow-left"></i></a>
      <h1 class="h4 fw-bold mb-0">Hasil Kuis: <?= e($kuis['judul']) ?></h1>
    </div>
    <p class="small text-muted mb-0">
      <span class="badge bg-primary-subtle text-primary me-1"><?= e($kuis['jenjang_kode']) ?></span>
      <b><?= e($kuis['nama_mapel']) ?></b> &middot; KKM Lulus: <b><?= (int)$kuis['nilai_lulus'] ?></b>
    </p>
  </div>
  <a href="<?= e(url('kuis/soal.php?id=' . $kuisId)) ?>" class="btn btn-sm btn-outline-primary">
    <i class="bi bi-list-check me-1"></i>Kelola Soal
  </a>
</div>

<section class="stat-grid mb-3">
  <div class="card stat-card py-2 px-3">
    <span class="stat-label">Total Pengerjaan</span>
    <b class="stat-value text-primary"><?= $totalSubmit ?></b>
    <span class="stat-sub">Riwayat submit siswa</span>
  </div>
  <div class="card stat-card py-2 px-3">
    <span class="stat-label">Lulus KKM (&ge; <?= (int)$kuis['nilai_lulus'] ?>)</span>
    <b class="stat-value text-success"><?= $totalLulus ?></b>
    <span class="stat-sub">Berhak sertifikat</span>
  </div>
  <div class="card stat-card py-2 px-3">
    <span class="stat-label">Rata-rata Skor</span>
    <b class="stat-value text-info-emphasis"><?= $rataNilai ?></b>
    <span class="stat-sub">Dari skala 100</span>
  </div>
</section>

<div class="card border-0 shadow-sm">
  <div class="card-body p-0">
    <?php if (!$hasilList): ?>
      <div class="empty-state py-5">
        <i class="bi bi-clipboard-data fs-2 d-block mb-2 text-muted"></i>
        Belum ada siswa yang mengerjakan kuis ini. Siswa dapat mengerjakannya melalui Portal Siswa.
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
          <thead class="table-light">
            <tr>
              <th>Siswa</th>
              <th class="text-center">Benar / Total</th>
              <th class="text-center">Nilai</th>
              <th class="text-center">Status</th>
              <th>Waktu Pengerjaan</th>
              <th class="text-end">Sertifikat</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($hasilList as $h): ?>
              <tr>
                <td>
                  <a href="<?= e(url('pelanggan/detail.php?id=' . (int)$h['pelanggan_id'])) ?>" class="fw-bold text-decoration-none text-dark">
                    <?= e($h['nama_siswa']) ?>
                  </a>
                  <span class="badge bg-secondary-subtle text-secondary ms-1"><?= e($h['jenjang']) ?></span>
                </td>
                <td class="text-center"><?= (int)$h['jumlah_benar'] ?> / <?= (int)$h['total_soal'] ?></td>
                <td class="text-center fw-bold fs-6 <?= (int)$h['lulus'] === 1 ? 'text-success' : 'text-danger' ?>">
                  <?= number_format((float)$h['nilai'], 1) ?>
                </td>
                <td class="text-center">
                  <?php if ((int)$h['lulus'] === 1): ?>
                    <span class="pill good"><i class="bi bi-check-circle-fill me-1"></i>Lulus</span>
                  <?php else: ?>
                    <span class="pill bad">Belum Lulus</span>
                  <?php endif; ?>
                </td>
                <td class="text-muted"><?= e(tanggal_id((string)$h['dikerjakan_pada'], true)) ?></td>
                <td class="text-end">
                  <?php if (!empty($h['kode_sertifikat'])): ?>
                    <a href="<?= e(url('sertifikat/cetak.php?kode=' . urlencode($h['kode_sertifikat']))) ?>" target="_blank" class="btn btn-xs btn-success">
                      <i class="bi bi-award-fill me-1"></i>Cetak Sertifikat
                    </a>
                  <?php else: ?>
                    <span class="text-muted">-</span>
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

<?php require __DIR__ . '/../includes/footer.php'; ?>
