<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/kuis_helper.php';

$pdo = db();
kuis_ensure_tables($pdo);

$kuisId = (int) input('id');
$stmtK = $pdo->prepare("
    SELECT k.*, mp.nama AS nama_mapel, j.kode AS jenjang_kode, j.nama AS jenjang_nama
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

$stmtS = $pdo->prepare("SELECT * FROM kuis_soal WHERE kuis_id = ? ORDER BY urutan ASC, id ASC");
$stmtS->execute([$kuisId]);
$soalList = $stmtS->fetchAll();

$pageTitle  = 'Kelola Soal — ' . $kuis['judul'];
$activeMenu = 'kuis';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <div class="d-flex align-items-center gap-2 mb-1">
      <a href="<?= e(url('kuis/index.php')) ?>" class="btn btn-xs btn-outline-secondary"><i class="bi bi-arrow-left"></i></a>
      <h1 class="h4 fw-bold mb-0"><?= e($kuis['judul']) ?></h1>
    </div>
    <p class="small text-muted mb-0">
      <span class="badge bg-primary-subtle text-primary me-1"><?= e($kuis['jenjang_kode']) ?></span>
      <b><?= e($kuis['nama_mapel']) ?></b> &middot;
      Durasi: <b><?= (int)$kuis['durasi_menit'] ?> menit</b> &middot;
      KKM Lulus: <b><?= (int)$kuis['nilai_lulus'] ?></b> &middot;
      Total: <b><?= count($soalList) ?> soal</b>
    </p>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= e(url('kuis/hasil.php?id=' . $kuisId)) ?>" class="btn btn-sm btn-outline-success">
      <i class="bi bi-award me-1"></i>Lihat Hasil &amp; Sertifikat
    </a>
  </div>
</div>

<div class="row g-3">
  <!-- Daftar Soal -->
  <div class="col-lg-7">
    <div class="card border-0 shadow-sm">
      <div class="card-header bg-transparent d-flex justify-content-between align-items-center py-2">
        <span class="fw-bold small"><i class="bi bi-list-ol me-1 text-primary"></i>Daftar Soal Pilihan Ganda (<?= count($soalList) ?>)</span>
      </div>
      <div class="card-body">
        <?php if (!$soalList): ?>
          <div class="empty-state py-4">
            <i class="bi bi-journal-plus fs-2 d-block mb-2 text-muted"></i>
            Belum ada soal di kuis ini. Tambahkan soal melalui formulir di samping.
          </div>
        <?php else: ?>
          <div class="d-flex flex-column gap-3">
            <?php foreach ($soalList as $idx => $s): ?>
              <div class="border rounded-3 p-3 bg-body-tertiary bg-opacity-50">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                  <div class="fw-bold small">
                    <span class="badge bg-primary me-1">#<?= $idx + 1 ?></span>
                    <?= nl2br(e($s['pertanyaan'])) ?>
                  </div>
                  <?php if (is_admin()): ?>
                  <form method="post" action="<?= e(url('kuis/proses.php')) ?>" data-confirm="Hapus soal #<?= $idx + 1 ?>?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="hapus_soal">
                    <input type="hidden" name="kuis_id" value="<?= $kuisId ?>">
                    <input type="hidden" name="soal_id" value="<?= (int)$s['id'] ?>">
                    <button type="submit" class="btn btn-xs btn-outline-danger" title="Hapus soal"><i class="bi bi-trash"></i></button>
                  </form>
                  <?php endif; ?>
                </div>
                <div class="row g-1 small mb-2">
                  <?php foreach (['A' => 'opsi_a', 'B' => 'opsi_b', 'C' => 'opsi_c', 'D' => 'opsi_d'] as $huruf => $col): ?>
                    <?php $isBenar = ($s['jawaban_benar'] === $huruf); ?>
                    <div class="col-md-6">
                      <div class="px-2 py-1 rounded border <?= $isBenar ? 'bg-success-subtle border-success text-success-emphasis fw-semibold' : 'bg-white' ?>">
                        <span class="me-1"><?= $huruf ?>.</span><?= e($s[$col]) ?>
                        <?php if ($isBenar): ?><i class="bi bi-check-circle-fill ms-1"></i><?php endif; ?>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
                <?php if (!empty($s['pembahasan'])): ?>
                  <div class="small text-muted border-top pt-2 mt-1" style="font-size: 0.76rem;">
                    <i class="bi bi-lightbulb text-warning me-1"></i><b>Pembahasan:</b> <?= e($s['pembahasan']) ?>
                  </div>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Form Tambah Soal -->
  <div class="col-lg-5">
    <?php if (is_admin()): ?>
    <div class="card border-0 shadow-sm sticky-top" style="top: 76px;">
      <div class="card-header bg-transparent py-2">
        <span class="fw-bold small"><i class="bi bi-plus-circle me-1 text-primary"></i>Tambah Soal Baru</span>
      </div>
      <div class="card-body small">
        <form method="post" action="<?= e(url('kuis/proses.php')) ?>" data-loading>
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="tambah_soal">
          <input type="hidden" name="kuis_id" value="<?= $kuisId ?>">

          <div class="mb-2">
            <label class="form-label fw-semibold mb-1">Pertanyaan <span class="text-danger">*</span></label>
            <textarea class="form-control form-control-sm" name="pertanyaan" rows="3" placeholder="Tulis pertanyaan soal di sini..." required></textarea>
          </div>

          <div class="mb-2">
            <label class="form-label fw-semibold mb-1">Opsi A <span class="text-danger">*</span></label>
            <input type="text" class="form-control form-control-sm" name="opsi_a" required maxlength="255">
          </div>
          <div class="mb-2">
            <label class="form-label fw-semibold mb-1">Opsi B <span class="text-danger">*</span></label>
            <input type="text" class="form-control form-control-sm" name="opsi_b" required maxlength="255">
          </div>
          <div class="mb-2">
            <label class="form-label fw-semibold mb-1">Opsi C <span class="text-danger">*</span></label>
            <input type="text" class="form-control form-control-sm" name="opsi_c" required maxlength="255">
          </div>
          <div class="mb-2">
            <label class="form-label fw-semibold mb-1">Opsi D <span class="text-danger">*</span></label>
            <input type="text" class="form-control form-control-sm" name="opsi_d" required maxlength="255">
          </div>

          <div class="mb-2">
            <label class="form-label fw-semibold mb-1">Kunci Jawaban Benar <span class="text-danger">*</span></label>
            <select class="form-select form-select-sm no-ac" name="jawaban_benar" required>
              <option value="A">A</option>
              <option value="B">B</option>
              <option value="C">C</option>
              <option value="D">D</option>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label fw-semibold mb-1">Pembahasan (Opsional)</label>
            <textarea class="form-control form-control-sm" name="pembahasan" rows="2" placeholder="Penjelasan singkat yang ditampilkan ke siswa setelah submit..."></textarea>
          </div>

          <button type="submit" class="btn btn-sm btn-primary w-100 fw-semibold">
            <i class="bi bi-save me-1"></i>Simpan Soal
          </button>
        </form>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
