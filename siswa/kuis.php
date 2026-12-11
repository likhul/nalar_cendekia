<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../includes/kuis_helper.php';

kuis_ensure_tables($pdo);

$kuisId  = (int) input('id');
$hasilId = (int) input('hasil_id');
$isBaru  = input('baru') === '1';

/* ══════════════════════════════════════════════════════════════
   1. PROSES SUBMIT JAWABAN KUIS (POST)
   ══════════════════════════════════════════════════════════════ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && input('aksi') === 'submit_kuis') {
    csrf_verify();
    $postKuisId = (int) input('kuis_id');

    $stmtK = $pdo->prepare("
        SELECT k.*, mp.nama AS nama_mapel, j.kode AS jenjang_kode
        FROM kuis k
        JOIN mata_pelajaran mp ON mp.id = k.mata_pelajaran_id
        JOIN jenjang_pendidikan j ON j.id = k.jenjang_id
        WHERE k.id = ? AND k.aktif = 1
    ");
    $stmtK->execute([$postKuisId]);
    $kuis = $stmtK->fetch();

    if (!$kuis) {
        set_flash('danger', 'Kuis tidak ditemukan atau sudah tidak aktif.');
        redirect('siswa/index.php' . ($isPreview ? '?id=' . $siswaId : ''));
    }

    $stmtS = $pdo->prepare("SELECT * FROM kuis_soal WHERE kuis_id = ? ORDER BY urutan ASC, id ASC");
    $stmtS->execute([$postKuisId]);
    $soalList = $stmtS->fetchAll();

    if (!$soalList) {
        set_flash('warning', 'Kuis ini belum memiliki soal.');
        redirect('siswa/index.php' . ($isPreview ? '?id=' . $siswaId : ''));
    }

    $jawabanUser = $_POST['jawaban'] ?? [];
    if (!is_array($jawabanUser)) {
        $jawabanUser = [];
    }

    $total = count($soalList);
    $benar = 0;
    $rekaman = [];

    foreach ($soalList as $s) {
        $sid = (int) $s['id'];
        $pilih = strtoupper(trim((string) ($jawabanUser[$sid] ?? '')));
        if (!in_array($pilih, ['A', 'B', 'C', 'D'], true)) {
            $pilih = '';
        }
        $isBenar = ($pilih === $s['jawaban_benar']);
        if ($isBenar) {
            $benar++;
        }
        $rekaman[$sid] = $pilih;
    }

    $nilai = round(($benar / $total) * 100, 2);
    $lulus = ($nilai >= (float) $kuis['nilai_lulus']) ? 1 : 0;

    $stmtIns = $pdo->prepare("
        INSERT INTO kuis_hasil (kuis_id, pelanggan_id, total_soal, jumlah_benar, nilai, lulus, jawaban_json)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmtIns->execute([
        $postKuisId,
        $siswaId,
        $total,
        $benar,
        $nilai,
        $lulus,
        json_encode($rekaman),
    ]);
    $newHasilId = (int) $pdo->lastInsertId();

    // Sinkronisasi otomatis ke Riwayat Akademik siswa
    kuis_sync_riwayat_akademik($pdo, $siswaId, $kuis, $nilai, $benar, $total);

    // Jika lulus KKM, otomatis terbitkan Sertifikat Kelulusan
    if ($lulus === 1) {
        sertifikat_terbitkan($pdo, $siswaId, $kuis, $newHasilId, $nilai);
    }

    $qPreview = $isPreview ? '&id=' . $siswaId : '';
    redirect('siswa/kuis.php?hasil_id=' . $newHasilId . '&baru=1' . $qPreview);
}

/* ══════════════════════════════════════════════════════════════
   2. MODE REVIEW HASIL KUIS (?hasil_id=...)
   ══════════════════════════════════════════════════════════════ */
$mode = 'kerjakan';
$hasil = null;
$sertifikat = null;
$jawabanUserMap = [];

if ($hasilId > 0) {
    $stmtH = $pdo->prepare("
        SELECT kh.*, k.judul, k.deskripsi, k.durasi_menit, k.nilai_lulus,
               mp.nama AS nama_mapel, j.kode AS jenjang_kode
        FROM kuis_hasil kh
        JOIN kuis k ON k.id = kh.kuis_id
        JOIN mata_pelajaran mp ON mp.id = k.mata_pelajaran_id
        JOIN jenjang_pendidikan j ON j.id = k.jenjang_id
        WHERE kh.id = ? AND kh.pelanggan_id = ?
    ");
    $stmtH->execute([$hasilId, $siswaId]);
    $hasil = $stmtH->fetch();

    if (!$hasil) {
        set_flash('danger', 'Riwayat hasil kuis tidak ditemukan.');
        redirect('siswa/index.php');
    }

    $mode = 'hasil';
    $kuis = $hasil;
    $kuisId = (int) $hasil['kuis_id'];
    $jawabanUserMap = json_decode((string) ($hasil['jawaban_json'] ?? '{}'), true) ?: [];

    // Cek sertifikat untuk kuis ini
    $stmtCert = $pdo->prepare("SELECT * FROM sertifikat WHERE pelanggan_id = ? AND kuis_id = ? LIMIT 1");
    $stmtCert->execute([$siswaId, $kuisId]);
    $sertifikat = $stmtCert->fetch() ?: null;
} else {
    $stmtK = $pdo->prepare("
        SELECT k.*, mp.nama AS nama_mapel, j.kode AS jenjang_kode
        FROM kuis k
        JOIN mata_pelajaran mp ON mp.id = k.mata_pelajaran_id
        JOIN jenjang_pendidikan j ON j.id = k.jenjang_id
        WHERE k.id = ? AND k.aktif = 1
    ");
    $stmtK->execute([$kuisId]);
    $kuis = $stmtK->fetch();

    if (!$kuis) {
        set_flash('danger', 'Kuis tidak ditemukan atau sudah tidak aktif.');
        redirect('siswa/index.php');
    }
}

$stmtS = $pdo->prepare("SELECT * FROM kuis_soal WHERE kuis_id = ? ORDER BY urutan ASC, id ASC");
$stmtS->execute([$kuisId]);
$soalList = $stmtS->fetchAll();

if (!$soalList) {
    set_flash('warning', 'Kuis ini belum memiliki soal. Silakan hubungi admin/tentor.');
    redirect('siswa/index.php');
}

$pageTitle = ($mode === 'hasil' ? 'Hasil Kuis — ' : 'Kuis Interaktif — ') . $kuis['judul'];
?>
<!doctype html>
<html lang="id" data-bs-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
  <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/img/favicon.svg')) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(url('assets/css/components.css')) ?>">
  <style>
    body { background: var(--bg, #f8fafc); font-family: 'Plus Jakarta Sans', sans-serif; }
    .quiz-option-label {
      display: flex;
      align-items: flex-start;
      gap: 10px;
      padding: 12px 14px;
      border: 1.5px solid var(--line, #e2e8f0);
      border-radius: 10px;
      cursor: pointer;
      transition: all 0.15s ease;
      background: var(--paper, #ffffff);
    }
    .quiz-option-label:hover {
      border-color: #2563eb;
      background: rgba(37, 99, 235, 0.04);
    }
    .quiz-option-input:checked + .quiz-option-label {
      border-color: #2563eb;
      background: rgba(37, 99, 235, 0.08);
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    }
    .quiz-option-badge {
      width: 26px;
      height: 26px;
      border-radius: 50%;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-weight: 700;
      font-size: 0.78rem;
      background: #f1f5f9;
      color: #334155;
      flex-shrink: 0;
    }
    .quiz-option-input:checked + .quiz-option-label .quiz-option-badge {
      background: #2563eb;
      color: #ffffff;
    }
    .sticky-quiz-bar {
      position: sticky;
      top: 0;
      z-index: 1020;
      background: rgba(255, 255, 255, 0.94);
      backdrop-filter: blur(8px);
      border-bottom: 1px solid var(--line, #e2e8f0);
    }
  </style>
</head>
<body>

<div class="sticky-quiz-bar py-2 px-3 shadow-sm">
  <div class="container" style="max-width: 860px;">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div class="d-flex align-items-center gap-2">
        <a href="<?= e(url('siswa/index.php')) ?>" class="btn btn-sm btn-outline-secondary" title="Kembali ke Dashboard Siswa">
          <i class="bi bi-arrow-left"></i>
        </a>
        <div>
          <div class="fw-bold small"><?= e($kuis['judul']) ?></div>
          <div class="text-muted" style="font-size: 0.72rem;">
            <span class="badge bg-primary-subtle text-primary me-1"><?= e($kuis['jenjang_kode']) ?></span>
            <?= e($kuis['nama_mapel']) ?> &middot; KKM: <?= (int)$kuis['nilai_lulus'] ?>
          </div>
        </div>
      </div>

      <?php if ($mode === 'kerjakan'): ?>
        <div class="d-flex align-items-center gap-2">
          <span class="badge bg-light text-dark border py-2 px-2" id="quizProgressBadge">
            <i class="bi bi-check2-square text-primary me-1"></i>0 / <?= count($soalList) ?> terjawab
          </span>
          <span class="badge bg-primary py-2 px-3 fs-6 font-monospace" id="quizTimer">
            <i class="bi bi-stopwatch me-1"></i><span id="timerText"><?= str_pad((string)$kuis['durasi_menit'], 2, '0', STR_PAD_LEFT) ?>:00</span>
          </span>
        </div>
      <?php else: ?>
        <a href="<?= e(url('siswa/index.php')) ?>" class="btn btn-sm btn-primary fw-semibold">
          <i class="bi bi-house me-1"></i>Dashboard Siswa
        </a>
      <?php endif; ?>
    </div>
  </div>
</div>

<main class="container py-4" style="max-width: 860px;">

  <?php if ($mode === 'hasil'): ?>
    <!-- BANNER HASIL KUIS -->
    <?php $isLulus = ((int)$hasil['lulus'] === 1); ?>
    <div class="card border-0 shadow-sm mb-4 overflow-hidden" style="border-radius: 16px;">
      <div class="p-4 text-center <?= $isLulus ? 'bg-success bg-opacity-10' : 'bg-danger bg-opacity-10' ?>">
        <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-2 <?= $isLulus ? 'bg-success text-white' : 'bg-danger text-white' ?>" style="width: 64px; height: 64px; font-size: 2rem;">
          <i class="bi <?= $isLulus ? 'bi-trophy-fill' : 'bi-emoji-neutral' ?>"></i>
        </div>
        <h1 class="h4 fw-bold mb-1 <?= $isLulus ? 'text-success' : 'text-danger' ?>">
          <?= $isLulus ? 'Selamat! Anda Lulus Kuis 🎉' : 'Belum Mencapai KKM, Tetap Semangat!' ?>
        </h1>
        <p class="small text-muted mb-3">
          Nilai Anda otomatis tersimpan ke <b>Riwayat Akademik</b> mata pelajaran <b><?= e($hasil['nama_mapel']) ?></b>.
        </p>

        <div class="d-flex justify-content-center flex-wrap gap-3 mb-3">
          <div class="bg-white rounded-3 px-4 py-2 border shadow-sm">
            <div class="text-muted" style="font-size: 0.7rem;">SKOR AKHIR</div>
            <div class="h2 fw-extrabold mb-0 <?= $isLulus ? 'text-success' : 'text-danger' ?>"><?= number_format((float)$hasil['nilai'], 1) ?></div>
          </div>
          <div class="bg-white rounded-3 px-4 py-2 border shadow-sm">
            <div class="text-muted" style="font-size: 0.7rem;">JAWABAN BENAR</div>
            <div class="h2 fw-extrabold mb-0 text-primary"><?= (int)$hasil['jumlah_benar'] ?> <span class="fs-6 text-muted">/ <?= (int)$hasil['total_soal'] ?></span></div>
          </div>
          <div class="bg-white rounded-3 px-4 py-2 border shadow-sm">
            <div class="text-muted" style="font-size: 0.7rem;">PREDIKAT</div>
            <div class="h6 fw-bold mb-0 mt-2 text-dark"><?= e(sertifikat_predikat((float)$hasil['nilai'])) ?></div>
          </div>
        </div>

        <div class="d-flex justify-content-center flex-wrap gap-2">
          <?php if ($isLulus && $sertifikat): ?>
            <a href="<?= e(url('sertifikat/cetak.php?kode=' . urlencode($sertifikat['kode_sertifikat']))) ?>" target="_blank" class="btn btn-success fw-bold px-4 shadow-sm">
              <i class="bi bi-award-fill me-1"></i>Unduh / Cetak Sertifikat Resmi
            </a>
          <?php endif; ?>
          <a href="<?= e(url('siswa/kuis.php?id=' . $kuisId)) ?>" class="btn btn-outline-primary fw-semibold">
            <i class="bi bi-arrow-repeat me-1"></i>Kerjakan Ulang
          </a>
          <a href="<?= e(url('siswa/index.php')) ?>" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i>Kembali ke Dashboard
          </a>
        </div>
      </div>
    </div>

    <!-- REVIEW JAWABAN & PEMBAHASAN -->
    <h2 class="h6 fw-bold mb-3"><i class="bi bi-journal-check me-2 text-primary"></i>Review Jawaban &amp; Pembahasan</h2>
    <div class="d-flex flex-column gap-3">
      <?php foreach ($soalList as $idx => $s):
        $sid = (int) $s['id'];
        $pilih = (string) ($jawabanUserMap[$sid] ?? '');
        $benar = ($pilih === $s['jawaban_benar']);
      ?>
        <div class="card border-0 shadow-sm" style="border-radius: 12px;">
          <div class="card-body p-3">
            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
              <div class="fw-bold small">
                <span class="badge <?= $benar ? 'bg-success' : 'bg-danger' ?> me-1">Soal #<?= $idx + 1 ?></span>
                <?= nl2br(e($s['pertanyaan'])) ?>
              </div>
              <span class="badge <?= $benar ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?> text-nowrap">
                <?= $benar ? '<i class="bi bi-check-circle-fill me-1"></i>Benar' : '<i class="bi bi-x-circle-fill me-1"></i>Salah' ?>
              </span>
            </div>

            <div class="row g-2 small mb-2">
              <?php foreach (['A' => 'opsi_a', 'B' => 'opsi_b', 'C' => 'opsi_c', 'D' => 'opsi_d'] as $huruf => $col):
                $isKunci = ($s['jawaban_benar'] === $huruf);
                $isPilih = ($pilih === $huruf);
                $cls = 'bg-light border';
                if ($isKunci) $cls = 'bg-success-subtle border-success text-success-emphasis fw-semibold';
                elseif ($isPilih && !$isKunci) $cls = 'bg-danger-subtle border-danger text-danger-emphasis';
              ?>
                <div class="col-md-6">
                  <div class="p-2 rounded border <?= $cls ?>">
                    <b><?= $huruf ?>.</b> <?= e($s[$col]) ?>
                    <?php if ($isKunci): ?><span class="badge bg-success ms-1" style="font-size: 0.62rem;">Kunci</span><?php endif; ?>
                    <?php if ($isPilih && !$isKunci): ?><span class="badge bg-danger ms-1" style="font-size: 0.62rem;">Pilihanmu</span><?php endif; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>

            <?php if (!empty($s['pembahasan'])): ?>
              <div class="alert alert-light border mb-0 py-2 px-3 small">
                <i class="bi bi-lightbulb-fill text-warning me-1"></i><b>Pembahasan:</b> <?= e($s['pembahasan']) ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

  <?php else: ?>
    <!-- MODE MENGERJAKAN KUIS -->
    <?php if (!empty($kuis['deskripsi'])): ?>
      <div class="alert alert-primary border-0 shadow-sm small mb-4" style="border-radius: 12px;">
        <i class="bi bi-info-circle-fill me-1"></i> <?= e($kuis['deskripsi']) ?>
      </div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('siswa/kuis.php')) ?>" id="formKuis">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="submit_kuis">
      <input type="hidden" name="kuis_id" value="<?= $kuisId ?>">

      <div class="d-flex flex-column gap-3 mb-4">
        <?php foreach ($soalList as $idx => $s): $sid = (int) $s['id']; ?>
          <div class="card border-0 shadow-sm" style="border-radius: 14px;">
            <div class="card-body p-3 p-md-4">
              <div class="fw-bold mb-3">
                <span class="badge bg-primary me-2">Soal <?= $idx + 1 ?></span>
                <?= nl2br(e($s['pertanyaan'])) ?>
              </div>
              <div class="d-flex flex-column gap-2">
                <?php foreach (['A' => 'opsi_a', 'B' => 'opsi_b', 'C' => 'opsi_c', 'D' => 'opsi_d'] as $huruf => $col): ?>
                  <div>
                    <input type="radio" class="btn-check quiz-option-input" name="jawaban[<?= $sid ?>]" id="s<?= $sid ?>_<?= $huruf ?>" value="<?= $huruf ?>" autocomplete="off">
                    <label class="quiz-option-label small" for="s<?= $sid ?>_<?= $huruf ?>">
                      <span class="quiz-option-badge"><?= $huruf ?></span>
                      <span><?= e($s[$col]) ?></span>
                    </label>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="card border-0 shadow-sm" style="border-radius: 14px;">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div class="small text-muted">
            Pastikan seluruh soal sudah terjawab sebelum menekan tombol kumpulkan.
          </div>
          <button type="submit" class="btn btn-primary fw-bold px-4" id="btnSubmitKuis">
            <i class="bi bi-send-check me-1"></i>Kumpulkan Jawaban
          </button>
        </div>
      </div>
    </form>

    <script>
    (function () {
      var totalSoal = <?= count($soalList) ?>;
      var form = document.getElementById('formKuis');
      var progBadge = document.getElementById('quizProgressBadge');
      var timerText = document.getElementById('timerText');
      var timerBadge = document.getElementById('quizTimer');
      var sisaDetik = <?= (int)$kuis['durasi_menit'] * 60 ?>;
      var sudahSubmit = false;

      function updateProgress() {
        var names = new Set();
        form.querySelectorAll('input[type="radio"]:checked').forEach(function (r) {
          names.add(r.name);
        });
        progBadge.innerHTML = '<i class="bi bi-check2-square text-primary me-1"></i>' + names.size + ' / ' + totalSoal + ' terjawab';
      }

      form.addEventListener('change', updateProgress);

      form.addEventListener('submit', function (e) {
        if (sudahSubmit) return;
        var names = new Set();
        form.querySelectorAll('input[type="radio"]:checked').forEach(function (r) { names.add(r.name); });
        if (names.size < totalSoal && sisaDetik > 0) {
          if (!confirm('Baru ' + names.size + ' dari ' + totalSoal + ' soal yang terjawab. Yakin ingin mengumpulkan sekarang?')) {
            e.preventDefault();
            return;
          }
        }
        sudahSubmit = true;
      });

      var interval = setInterval(function () {
        sisaDetik--;
        if (sisaDetik <= 0) {
          clearInterval(interval);
          timerText.textContent = '00:00';
          if (!sudahSubmit) {
            sudahSubmit = true;
            alert('Waktu pengerjaan habis! Jawaban Anda otomatis dikumpulkan.');
            form.submit();
          }
          return;
        }
        var m = Math.floor(sisaDetik / 60);
        var d = sisaDetik % 60;
        timerText.textContent = String(m).padStart(2, '0') + ':' + String(d).padStart(2, '0');
        if (sisaDetik <= 60) {
          timerBadge.classList.remove('bg-primary');
          timerBadge.classList.add('bg-danger');
        }
      }, 1000);
    })();
    </script>
  <?php endif; ?>

</main>
</body>
</html>
