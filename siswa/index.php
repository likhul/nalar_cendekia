<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../includes/kuis_helper.php';
kuis_ensure_tables($pdo);

// Ambil pendaftaran aktif
$stmtDaftar = $pdo->prepare('
    SELECT d.*, pb.nama_paket
    FROM pendaftaran d
    LEFT JOIN paket_bimbel pb ON pb.id = d.paket_id
    WHERE d.pelanggan_id = ? AND d.status = "aktif"
    ORDER BY d.id DESC LIMIT 1
');
$stmtDaftar->execute([$siswaId]);
$pendaftaranAktif = $stmtDaftar->fetch();

// Ambil mata pelajaran yang diambil
$mapelDiambil = [];
$jadwalList = [];
if ($pendaftaranAktif) {
    $stmtM = $pdo->prepare('
        SELECT pm.*, mp.nama
        FROM pendaftaran_mapel pm
        JOIN mata_pelajaran mp ON mp.id = pm.mata_pelajaran_id
        WHERE pm.pendaftaran_id = ?
        ORDER BY pm.is_paket DESC, mp.nama
    ');
    $stmtM->execute([(int) $pendaftaranAktif['id']]);
    $mapelDiambil = $stmtM->fetchAll();

    $stmtJ = $pdo->prepare('
        SELECT j.*, mp.nama AS nama_mapel
        FROM jadwal j
        JOIN mata_pelajaran mp ON mp.id = j.mata_pelajaran_id
        WHERE j.pendaftaran_id = ? AND j.aktif = 1
        ORDER BY j.hari, j.jam_mulai
    ');
    $stmtJ->execute([(int) $pendaftaranAktif['id']]);
    $jadwalList = $stmtJ->fetchAll();
}

// Rekap Presensi
$stmtP = $pdo->prepare('SELECT status, COUNT(*) AS jml FROM presensi WHERE pelanggan_id = ? GROUP BY status');
$stmtP->execute([$siswaId]);
$rekapPresensi = $stmtP->fetchAll(PDO::FETCH_KEY_PAIR);
$totalHadir = (int) ($rekapPresensi['hadir'] ?? 0);
$totalIzin  = (int) ($rekapPresensi['izin'] ?? 0);
$totalSakit = (int) ($rekapPresensi['sakit'] ?? 0);
$totalAlpa  = (int) ($rekapPresensi['alpa'] ?? 0);
$totalPresensi = $totalHadir + $totalIzin + $totalSakit + $totalAlpa;
$persenHadir = $totalPresensi > 0 ? (int) round(($totalHadir / $totalPresensi) * 100) : 0;

// Riwayat 5 Presensi Sesi Terakhir (termasuk catatan materi tentor)
$stmtRiwayatPr = $pdo->prepare('
    SELECT pr.*, DATE_FORMAT(pr.tanggal, "%d %b %Y") as tgl_fmt
    FROM presensi pr
    WHERE pr.pelanggan_id = ?
    ORDER BY pr.tanggal DESC, pr.id DESC
    LIMIT 5
');
$stmtRiwayatPr->execute([$siswaId]);
$riwayatPresensi = $stmtRiwayatPr->fetchAll();

// Evaluasi Nilai Akademik
$stmtNilai = $pdo->prepare('
    SELECT ra.*, mp.nama AS nama_mapel
    FROM riwayat_akademik ra
    JOIN mata_pelajaran mp ON mp.id = ra.mata_pelajaran_id
    WHERE ra.pelanggan_id = ?
    ORDER BY ra.periode DESC, mp.nama LIMIT 6
');
$stmtNilai->execute([$siswaId]);
$nilaiList = $stmtNilai->fetchAll();

// Tagihan dan Pembayaran
$stmtBayar = $pdo->prepare('SELECT * FROM pembayaran WHERE pelanggan_id = ? ORDER BY periode DESC LIMIT 4');
$stmtBayar->execute([$siswaId]);
$tagihanList = $stmtBayar->fetchAll();

// Riwayat Transaksi Poin
$riwayatPoin = [];
if ($membership) {
    $stmtPoin = $pdo->prepare('SELECT * FROM poin WHERE membership_id = ? ORDER BY id DESC LIMIT 5');
    $stmtPoin->execute([(int) $membership['id']]);
    $riwayatPoin = $stmtPoin->fetchAll();
}

// Rombel Kelas yang Diikuti Siswa
$rombelSiswa = null;
try {
    $stmtRombel = $pdo->prepare('
        SELECT k.*, j.kode AS jenjang_kode,
               t.id AS tentor_id, t.nama AS tentor_nama, t.gelar AS tentor_gelar, t.no_telepon AS tentor_wa, t.spesialisasi AS tentor_spesialisasi
        FROM kelas_siswa ks
        JOIN kelas k ON k.id = ks.kelas_id
        JOIN jenjang_pendidikan j ON j.id = k.jenjang_id
        LEFT JOIN tentor t ON t.id = k.tentor_id
        WHERE ks.pelanggan_id = ? AND ks.status = "aktif"
        LIMIT 1
    ');
    $stmtRombel->execute([$siswaId]);
    $rombelSiswa = $stmtRombel->fetch();

    $latestJurnal = null;
    if ($rombelSiswa) {
        $stmtLJ = $pdo->prepare('
            SELECT * FROM jurnal_mengajar
            WHERE kelas_id = ?
            ORDER BY tanggal DESC, jam_mulai DESC
            LIMIT 1
        ');
        $stmtLJ->execute([(int)$rombelSiswa['id']]);
        $latestJurnal = $stmtLJ->fetch();
    }
} catch (Throwable $e) {}

// Modul Materi Belajar Sesuai Jenjang
$materiList = [];
try {
    $stmtMateri = $pdo->prepare('
        SELECT m.*, mp.nama AS nama_mapel
        FROM materi_belajar m
        JOIN mata_pelajaran mp ON mp.id = m.mata_pelajaran_id
        JOIN jenjang_pendidikan j ON j.id = m.jenjang_id
        WHERE j.kode = ?
        ORDER BY m.id DESC LIMIT 5
    ');
    $stmtMateri->execute([$siswa['jenjang']]);
    $materiList = $stmtMateri->fetchAll();
} catch (Throwable $e) {}

// Kuis Interaktif Sesuai Jenjang & Sertifikat Kelulusan Siswa
$kuisList = [];
$sertifikatList = [];
try {
    $stmtKuis = $pdo->prepare('
        SELECT k.*,
               mp.nama AS nama_mapel,
               (SELECT COUNT(*) FROM kuis_soal ks WHERE ks.kuis_id = k.id) AS jml_soal,
               (SELECT MAX(kh.nilai) FROM kuis_hasil kh WHERE kh.kuis_id = k.id AND kh.pelanggan_id = ?) AS nilai_terbaik,
               (SELECT kh2.id FROM kuis_hasil kh2 WHERE kh2.kuis_id = k.id AND kh2.pelanggan_id = ? ORDER BY kh2.id DESC LIMIT 1) AS hasil_terakhir_id,
               (SELECT s.kode_sertifikat FROM sertifikat s WHERE s.kuis_id = k.id AND s.pelanggan_id = ? LIMIT 1) AS kode_sertifikat
        FROM kuis k
        JOIN mata_pelajaran mp ON mp.id = k.mata_pelajaran_id
        JOIN jenjang_pendidikan j ON j.id = k.jenjang_id
        WHERE k.aktif = 1 AND j.kode = ?
        HAVING jml_soal > 0
        ORDER BY k.id DESC
    ');
    $stmtKuis->execute([$siswaId, $siswaId, $siswaId, $siswa['jenjang']]);
    $kuisList = $stmtKuis->fetchAll();

    $stmtCert = $pdo->prepare('
        SELECT * FROM sertifikat
        WHERE pelanggan_id = ?
        ORDER BY diterbitkan_pada DESC, id DESC
    ');
    $stmtCert->execute([$siswaId]);
    $sertifikatList = $stmtCert->fetchAll();
} catch (Throwable $e) {}

// Data Grafik Tren Nilai Belajar (Chart.js)
$chartLabels = [];
$chartValues = [];
try {
    $stmtChart = $pdo->prepare('
        SELECT DATE_FORMAT(periode, "%b %y") AS label_periode,
               periode,
               ROUND(AVG(nilai), 1) AS rata_nilai
        FROM riwayat_akademik
        WHERE pelanggan_id = ? AND nilai IS NOT NULL
        GROUP BY periode
        ORDER BY periode ASC
        LIMIT 6
    ');
    $stmtChart->execute([$siswaId]);
    $chartRows = $stmtChart->fetchAll();
    if ($chartRows) {
        $chartLabels = array_column($chartRows, 'label_periode');
        $chartValues = array_column($chartRows, 'rata_nilai');
    }
} catch (Throwable $e) {}

$namaHari = ['', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
$kelasPresensi = ['hadir' => 'good', 'izin' => 'info', 'sakit' => 'info', 'alpa' => 'bad'];

$latestTagihan = $tagihanList[0] ?? null;
$isLunas = !empty($latestTagihan) && $latestTagihan['status'] === 'lunas';

$pageTitle = 'Dashboard Siswa — ' . $siswa['nama_siswa'];
$extraCss = ['assets/css/membership.css'];
$extraJs  = ['assets/js/vendor/qrcode.js', 'assets/js/kartu.js'];
?>
<!doctype html>
<html lang="id" data-bs-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
  <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/img/favicon.svg')) ?>">
  <script>
    (function () {
      var t = null;
      try { t = localStorage.getItem('nc-theme'); } catch (e) {}
      if (!t) { t = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'; }
      document.documentElement.setAttribute('data-bs-theme', t);
    })();
  </script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(url('assets/css/components.css')) ?>">
  <link rel="stylesheet" href="<?= e(url('assets/css/dashboard.css')) ?>">
  <link rel="stylesheet" href="<?= e(url('assets/css/membership.css')) ?>">
  <style>
    .portal-shell { min-height: 100vh; background-color: var(--bg); display: flex; flex-direction: column; }
    .portal-nav { background: var(--paper); border-bottom: 1px solid var(--line); padding: 12px 24px; }
    @media print {
      body * { visibility: hidden !important; }
      #raporPrintArea, #raporPrintArea * { visibility: visible !important; }
      #raporPrintArea { position: absolute; left: 0; top: 0; width: 100%; padding: 20px; background: #fff !important; color: #111827 !important; }
      .no-print, .btn, .btn-close, .modal-header, .modal-footer { display: none !important; }
    }
    .portal-container { max-width: 1180px; margin: 0 auto; padding: 24px 16px; width: 100%; }
  </style>
</head>
<body class="portal-shell">

  <!-- Navbar Atas Portal Pelajar (Konsisten Tema Admin) -->
  <header class="portal-nav sticky-top">
    <div class="d-flex justify-content-between align-items-center">
      <a href="<?= e(url('siswa/index.php')) ?>" class="brand text-decoration-none d-flex align-items-center gap-2">
        <div class="brand-mark bg-primary text-white"><i class="bi bi-mortarboard-fill fs-5"></i></div>
        <div>
          <b class="text-dark">Nalar Cendekia</b>
          <span class="small text-muted d-block" style="font-size: 0.72rem;">Portal Siswa &amp; Orang Tua</span>
        </div>
      </a>

      <div class="d-flex align-items-center gap-2">
        <?php if (!empty($isPreview)): ?>
          <span class="badge bg-warning text-dark d-none d-md-inline-block">
            <i class="bi bi-eye me-1"></i>Mode Pratinjau Admin
          </span>
          <a href="<?= e(url('pelanggan/detail.php?id=' . $siswaId)) ?>" class="btn btn-sm btn-outline-primary">
            Kembali ke Admin
          </a>
        <?php endif; ?>

        <!-- Tombol Ganti Tema Dark/Light -->
        <button class="icon-btn btn btn-sm btn-outline-secondary" id="themeToggle" type="button" aria-label="Ganti tema">
          <i class="bi bi-moon-stars"></i>
        </button>

        <!-- Menu Siswa -->
        <div class="dropdown">
          <button class="user-btn dropdown-toggle d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
            <span class="avatar-circle bg-primary-subtle text-primary fw-bold" style="width: 32px; height: 32px; font-size: 0.85rem;"><?= e(strtoupper(substr($siswa['nama_siswa'], 0, 1))) ?></span>
            <span class="d-none d-sm-inline fw-semibold text-dark small"><?= e($siswa['nama_siswa']) ?></span>
          </button>
          <ul class="dropdown-menu dropdown-menu-end shadow border">
            <li class="px-3 py-2">
              <div class="fw-bold text-dark"><?= e($siswa['nama_siswa']) ?></div>
              <div class="small text-muted"><?= e($siswa['jenjang']) ?> &middot; <?= e($siswa['sekolah'] ?: 'Bimbel Nalar') ?></div>
            </li>
            <li><hr class="dropdown-divider"></li>
            <li>
              <button type="button" class="dropdown-item text-danger" data-bs-toggle="modal" data-bs-target="#modalLogoutSiswa">
                <i class="bi bi-box-arrow-right me-2"></i>Keluar dari Portal
              </button>
            </li>
          </ul>
        </div>
      </div>
    </div>
  </header>

  <!-- Konten Utama Dashboard Pelajar -->
  <main class="portal-container flex-grow-1">

    <!-- Header Sambutan & Layanan Cepat (Selaras Executive Admin) -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
      <div class="page-head mb-0">
        <div class="d-flex align-items-center gap-2 mb-1">
          <span class="badge bg-primary-subtle text-primary border border-primary-subtle fw-semibold px-2 py-1" style="font-size: 0.72rem;">
            Jenjang <?= e($siswa['jenjang']) ?>
          </span>
          <span class="badge bg-success-subtle text-success border border-success-subtle fw-semibold px-2 py-1" style="font-size: 0.72rem;">
            <i class="bi bi-dot"></i>Siswa Aktif
          </span>
        </div>
        <h1 class="h4 fw-bold mb-1 text-dark">Halo, <?= e($siswa['nama_siswa']) ?>! 👋</h1>
        <p class="text-muted small mb-0">Pantau kehadiran, pencapaian poin, jadwal belajar, dan tagihan kursus ananda.</p>
      </div>

      <div class="d-flex flex-wrap gap-2">
        <button class="btn btn-sm btn-outline-primary fw-semibold" data-bs-toggle="modal" data-bs-target="#modalIzin">
          <i class="bi bi-envelope-plus me-1"></i>Ajukan Izin
        </button>
        <button class="btn btn-sm btn-outline-success fw-semibold" data-bs-toggle="modal" data-bs-target="#modalKonfirmasi">
          <i class="bi bi-credit-card me-1"></i>Konfirmasi Bayar
        </button>
        <?php if ($membership): ?>
          <button class="btn btn-sm btn-outline-warning text-dark fw-semibold" data-bs-toggle="modal" data-bs-target="#modalTukarPoin">
            <i class="bi bi-gift-fill me-1"></i>Tukar Poin
          </button>
        <?php endif; ?>
        <button class="btn btn-sm btn-outline-secondary fw-semibold" data-bs-toggle="modal" data-bs-target="#modalRapor">
          <i class="bi bi-file-earmark-text me-1"></i>Rapor Digital
        </button>
      </div>
    </div>

    <!-- Executive Top-Line Metric Cards (Tema Dashboard Admin) -->
    <div class="stat-grid-4 mb-4">
      <!-- 1. Kelas Belajar -->
      <div class="metric-card">
        <div class="metric-header">
          <span class="metric-title">Rombel Belajar</span>
          <div class="metric-icon"><i class="bi bi-people-fill"></i></div>
        </div>
        <div class="metric-body">
          <div class="metric-value fs-5 text-primary text-truncate"><?= e(($rombelSiswa['nama_kelas'] ?? '') ?: 'Reguler Bimbel') ?></div>
          <div class="metric-subtitle small text-muted"><?= e(($rombelSiswa['ruang'] ?? '') ?: 'Ruang Reguler') ?></div>
        </div>
      </div>

      <!-- 2. Nalar Poin -->
      <div class="metric-card">
        <div class="metric-header">
          <span class="metric-title">Saldo Nalar Poin</span>
          <div class="metric-icon icon-amber"><i class="bi bi-stars"></i></div>
        </div>
        <div class="metric-body">
          <div class="metric-value fs-4 text-warning-emphasis"><?= (int)($membership['saldo_poin'] ?? 0) ?> <span class="fs-6 fw-normal text-muted">Poin</span></div>
          <div class="metric-subtitle small text-muted">Level: <strong><?= e($membership['nama_level'] ?? 'Member Regular') ?></strong></div>
        </div>
      </div>

      <!-- 3. Kehadiran -->
      <div class="metric-card">
        <div class="metric-header">
          <span class="metric-title">Presensi Kehadiran</span>
          <div class="metric-icon icon-green"><i class="bi bi-calendar-check"></i></div>
        </div>
        <div class="metric-body">
          <div class="metric-value fs-4 text-success"><?= $persenHadir ?>%</div>
          <div class="metric-subtitle small text-muted"><?= $totalHadir ?> dari <?= $totalPresensi ?> Sesi Hadir</div>
        </div>
      </div>

      <!-- 4. Status Tagihan SPP -->
      <div class="metric-card">
        <div class="metric-header">
          <span class="metric-title">Status Tagihan SPP</span>
          <div class="metric-icon <?= $isLunas ? 'icon-green' : 'icon-red' ?>">
            <i class="bi <?= $isLunas ? 'bi-check2-circle' : 'bi-credit-card-2-front' ?>"></i>
          </div>
        </div>
        <div class="metric-body">
          <div class="metric-value fs-5 <?= $isLunas ? 'text-success' : 'text-danger' ?>">
            <?= $isLunas ? 'Lunas' : 'Belum Lunas' ?>
          </div>
          <div class="metric-subtitle small text-muted">Periode <?= date('F Y') ?></div>
        </div>
      </div>
    </div>

    <?php $flash = get_flash(); if ($flash): ?>
      <div class="alert alert-<?= e($flash['type'] ?? $flash['tipe'] ?? 'info') ?> alert-dismissible fade show shadow-sm mb-4" role="alert">
        <i class="bi bi-info-circle-fill me-2"></i><?= e($flash['message'] ?? $flash['pesan'] ?? '') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    <?php endif; ?>

    <div class="row g-4">
      <!-- KOLOM KIRI: Kartu Member QR & Layanan Paket -->
      <div class="col-lg-5">

        <!-- 1. Kartu Member Digital dengan QR Code -->
        <div class="card mb-4 bg-paper border" style="box-shadow: var(--shadow); border-radius: 12px;">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
              <h2 class="h6 fw-bold mb-0"><i class="bi bi-qr-code-scan me-2 text-primary"></i>Kartu Pelajar &amp; Presensi</h2>
              <button class="btn btn-sm btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>
            </div>

            <?php if ($membership): ?>
              <div class="card-stage mb-3">
                <div class="member-card" id="kartu" style="max-width: 100%;">
                  <div class="mc-top">
                    <div class="mc-brand">
                      <span class="mc-mark">N</span>
                      <span><b>Nalar Cendekia</b><small>Kartu Pelajar &amp; Poin</small></span>
                    </div>
                    <span class="mc-level mc-<?= e(strtolower($membership['nama_level'])) ?>">
                      <?= e($membership['nama_level']) ?>
                    </span>
                  </div>
                  <div class="mc-body">
                    <div class="mc-info">
                      <div class="mc-name"><?= e($siswa['nama_siswa']) ?></div>
                      <div class="mc-line"><span>Jenjang</span><b><?= e($siswa['jenjang']) ?></b></div>
                      <div class="mc-line"><span>Poin</span><b><?= (int) $membership['saldo_poin'] ?> Poin</b></div>
                      <div class="mc-number"><?= e($membership['nomor_member']) ?></div>
                    </div>
                    <div class="mc-qr" data-qr="<?= e($membership['nomor_member']) ?>"></div>
                  </div>
                </div>
              </div>

              <!-- Progress Level Member -->
              <?php if ($nextLevel):
                $butuh = (int)$nextLevel['min_poin'] - (int)$membership['total_diperoleh'];
                $pct = (int) min(100, round((int)$membership['total_diperoleh'] / max(1, (int)$nextLevel['min_poin']) * 100));
              ?>
                <div class="bg-body-tertiary p-2 rounded small mb-2">
                  <div class="d-flex justify-content-between mb-1">
                    <span>Menuju <strong><?= e($nextLevel['nama_level']) ?></strong></span>
                    <span class="text-primary fw-bold"><?= $butuh ?> Poin Lagi</span>
                  </div>
                  <div class="progress" style="height: 6px;">
                    <div class="progress-bar bg-warning" style="width: <?= $pct ?>%"></div>
                  </div>
                </div>
              <?php else: ?>
                <div class="alert alert-success py-1 small mb-2"><i class="bi bi-trophy-fill me-1"></i>Selamat! Anda berada di level tertinggi (<?= e($membership['nama_level']) ?>).</div>
              <?php endif; ?>

              <div class="d-flex justify-content-between small text-muted">
                <span>Diskon Kursus: <strong><?= format_persen($membership['diskon_persen']) ?>%</strong></span>
                <span>Tunjukkan QR saat datang ke bimbel</span>
              </div>
            <?php else: ?>
              <div class="empty-state py-4">
                <i class="bi bi-credit-card-2-front"></i>
                <div>Belum terdaftar dalam kartu membership Nalar Poin.</div>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <?php if ($membership): ?>
        <!-- Kotak Program Ajak Teman (Referral) -->
        <div class="card mb-4 bg-primary-subtle text-primary border" style="box-shadow: var(--shadow); border-radius: 12px;">
          <div class="card-body p-3">
            <div class="d-flex align-items-center justify-content-between mb-2">
              <div class="fw-bold small text-uppercase"><i class="bi bi-people-fill me-1"></i>Ajak Teman (Kode Referral)</div>
              <span class="badge bg-primary text-white">+<?= pengaturan_int('poin_referral', 10) ?> Poin</span>
            </div>
            <p class="small mb-2 text-dark">
              Bagikan Nomor Member Anda sebagai <strong>Kode Referral</strong> ke teman yang ingin les di Bimbel Nalar Cendekia. Dapatkan bonus poin saat teman Anda resmi mendaftar!
            </p>
            <div class="input-group input-group-sm">
              <span class="input-group-text bg-white fw-bold">Kode</span>
              <input type="text" class="form-control bg-white fw-bold text-primary" value="<?= e($membership['nomor_member']) ?>" id="refCodeVal" readonly>
              <button class="btn btn-primary" type="button" onclick="navigator.clipboard.writeText('<?= e($membership['nomor_member']) ?>'); alert('Kode referral <?= e($membership['nomor_member']) ?> berhasil disalin!');">
                <i class="bi bi-copy me-1"></i>Salin
              </button>
              <?php
                $waShareText = "Hai teman-teman! 👋✨\n\nYuk ikutan les bareng aku di *Bimbel Nalar Cendekia*! Tentornya asyik, materi belajarnya gampang dipahami, dan ada kartu member digitalnya juga lho 🎓📚\n\nPas kamu daftar nanti, pakai nomor memberku ini ya sebagai kode referral:\n👉 *" . $membership['nomor_member'] . "*\n\nBisa langsung daftar atau tanya-tanya di sini: https://nalarcendekia.sch.id\nYuk belajar bareng biar makin jago! 🚀";
              ?>
              <a href="https://wa.me/?text=<?= rawurlencode($waShareText) ?>" target="_blank" class="btn btn-success" title="Bagikan ke WhatsApp Teman">
                <i class="bi bi-whatsapp me-1"></i>Share WA
              </a>
            </div>
          </div>
        </div>
        <?php endif; ?>

        <!-- Rombel Kelas & Tentor Pembimbing Siswa -->
        <?php if ($rombelSiswa):
          $tentorDisplayName = $rombelSiswa['tentor_nama'] ?: ($rombelSiswa['tentor'] ?: 'Tentor Nalar');
          if ($rombelSiswa['tentor_gelar']) $tentorDisplayName .= ', ' . $rombelSiswa['tentor_gelar'];
        ?>
        <div class="card mb-3 bg-paper border border-start border-4 border-primary" style="box-shadow: var(--shadow); border-radius: 12px;">
          <div class="card-body p-3">
            <div class="d-flex justify-content-between align-items-start mb-2">
              <div>
                <span class="badge bg-primary-subtle text-primary fw-semibold" style="font-size: 0.72rem;">Rombel Kelas Belajar</span>
                <h3 class="h6 fw-bold mb-0 mt-1 text-dark"><?= e($rombelSiswa['nama_kelas']) ?></h3>
              </div>
              <span class="badge bg-light text-secondary border font-monospace"><?= e($rombelSiswa['jenjang_kode']) ?></span>
            </div>
            <div class="small text-muted mb-2">
              <i class="bi bi-geo-alt text-danger me-1"></i><?= e($rombelSiswa['ruang'] ?: 'Ruang Belum Ditentukan') ?> &bull; TA <?= e($rombelSiswa['tahun_ajaran']) ?>
            </div>
            <div class="d-flex align-items-center justify-content-between p-2 rounded bg-light border">
              <div class="d-flex align-items-center gap-2">
                <div class="rounded-circle bg-primary-subtle text-primary fw-bold d-flex align-items-center justify-content-center" style="width: 32px; height: 32px; font-size: 0.85rem;">
                  <i class="bi bi-person-workspace"></i>
                </div>
                <div>
                  <div class="fw-bold text-dark" style="font-size: 0.82rem;"><?= e($tentorDisplayName) ?></div>
                  <div class="text-muted" style="font-size: 0.7rem;">Tentor Pembimbing Kelas</div>
                </div>
              </div>
              <?php if (!empty($rombelSiswa['tentor_wa'])):
                $tentorWa = preg_replace('/[^0-9]/', '', (string)$rombelSiswa['tentor_wa']);
                if (str_starts_with($tentorWa, '0')) $tentorWa = '62' . substr($tentorWa, 1);
              ?>
                <a href="https://wa.me/<?= e($tentorWa) ?>?text=<?= urlencode('Halo Kak ' . ($rombelSiswa['tentor_nama'] ?: 'Tentor') . ' 👋 Saya ' . $siswa['nama_siswa'] . ' dari kelas ' . $rombelSiswa['nama_kelas'] . '. Maaf mengganggu waktunya Kak, saya mau konsultasi tentang materi belajar, apakah Kakak ada waktu luang? Terima kasih ya Kak! 😊🙏') ?>"
                   target="_blank" class="btn btn-xs btn-outline-success py-1 px-2 d-inline-flex align-items-center gap-1" style="font-size: 0.72rem;">
                  <i class="bi bi-whatsapp"></i> Tanya Tentor
                </a>
              <?php endif; ?>
            </div>

            <?php if (!empty($latestJurnal)): ?>
              <div class="mt-2 pt-2 border-top">
                <div class="d-flex justify-content-between align-items-center mb-1">
                  <span class="text-muted" style="font-size: 0.7rem;"><i class="bi bi-clock-history me-1 text-primary"></i>Materi Bimbingan Terakhir:</span>
                  <span class="badge bg-light text-secondary border font-monospace" style="font-size: 0.65rem;"><?= date('d M Y', strtotime($latestJurnal['tanggal'])) ?></span>
                </div>
                <div class="fw-semibold text-dark" style="font-size: 0.78rem;">
                  <?= e($latestJurnal['materi']) ?>
                </div>
                <?php if ($latestJurnal['catatan']): ?>
                  <div class="text-muted mt-1 fst-italic" style="font-size: 0.7rem;">
                    &ldquo;<?= e($latestJurnal['catatan']) ?>&rdquo;
                  </div>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
        <?php endif; ?>

        <!-- 2. Paket Bimbel & Mapel yang Diambil -->
        <div class="card mb-4 bg-paper border" style="box-shadow: var(--shadow); border-radius: 12px;">
          <div class="card-body">
            <h2 class="h6 fw-bold mb-3"><i class="bi bi-journal-bookmark me-2 text-primary"></i>Program Belajar yang Diikuti</h2>
            <?php if ($pendaftaranAktif): ?>
              <div class="d-flex justify-content-between align-items-center p-2 rounded bg-primary-subtle text-primary mb-3">
                <div>
                  <div class="fw-bold"><?= e($pendaftaranAktif['nama_paket'] ?: 'Non-Paket / Les Satuan') ?></div>
                  <small class="opacity-75">Masa Berlaku: <?= e(tanggal_id($pendaftaranAktif['tanggal_mulai'])) ?></small>
                </div>
                <span class="badge bg-primary">Aktif</span>
              </div>

              <div class="table-wrap"><table class="table table-sm align-middle mb-0">
                <thead><tr><th>Mata Pelajaran</th><th class="text-end">Tipe</th></tr></thead>
                <tbody>
                <?php foreach ($mapelDiambil as $m): ?>
                  <tr>
                    <td class="fw-semibold small"><?= e($m['nama']) ?></td>
                    <td class="text-end">
                      <?= (int)$m['is_paket']
                        ? '<span class="badge bg-success-subtle text-success small">Paket</span>'
                        : '<span class="badge bg-info-subtle text-info small">Tambahan</span>' ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table></div>
            <?php else: ?>
              <div class="empty-state py-3"><i class="bi bi-box"></i>Belum ada paket pendaftaran aktif.</div>
            <?php endif; ?>
          </div>
        </div>

        <!-- 3. Status Tagihan Pembayaran -->
        <div class="card bg-paper border" style="box-shadow: var(--shadow); border-radius: 12px;">
          <div class="card-body">
            <h2 class="h6 fw-bold mb-3"><i class="bi bi-receipt me-2 text-primary"></i>Informasi Tagihan &amp; Biaya</h2>
            <?php if (!$tagihanList): ?>
              <div class="empty-state py-3"><i class="bi bi-check-circle"></i>Belum ada tagihan biaya.</div>
            <?php else: ?>
              <div class="list-group list-group-flush small">
                <?php foreach ($tagihanList as $tb): ?>
                  <div class="list-group-item px-0 py-2 d-flex justify-content-between align-items-center">
                    <div>
                      <div class="fw-bold">Periode <?= e(date('F Y', strtotime($tb['periode']))) ?></div>
                      <small class="text-muted">Jatuh tempo: <?= e(tanggal_id($tb['jatuh_tempo'])) ?></small>
                    </div>
                    <div class="text-end">
                      <div class="fw-bold"><?= e(rupiah($tb['jumlah_bayar'] ?? $tb['jumlah_tagihan'])) ?></div>
                      <span class="badge bg-<?= $tb['status'] === 'lunas' ? 'success' : 'danger' ?>-subtle text-<?= $tb['status'] === 'lunas' ? 'success' : 'danger' ?>">
                        <?= $tb['status'] === 'lunas' ? 'Lunas' : 'Belum Lunas' ?>
                      </span>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
              <div class="alert alert-secondary py-2 small mt-3 mb-0">
                <i class="bi bi-info-circle me-1"></i>Konfirmasi pembayaran via WhatsApp ke admin: <strong>0812-3456-7890</strong>
              </div>
            <?php endif; ?>
          </div>
        </div>

      </div>

      <!-- KOLOM KANAN: Jadwal Belajar, Evaluasi Nilai, dan Presensi -->
      <div class="col-lg-7">

        <!-- 1. Jadwal Belajar Pekan Ini -->
        <div class="card mb-4 bg-paper border" style="box-shadow: var(--shadow); border-radius: 12px;">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
              <h2 class="h6 fw-bold mb-0"><i class="bi bi-calendar3 me-2 text-primary"></i>Jadwal Belajar Bimbingan</h2>
              <span class="badge bg-secondary"><?= count($jadwalList) ?> Sesi / Pekan</span>
            </div>

            <?php if (!$jadwalList): ?>
              <div class="empty-state py-3"><i class="bi bi-calendar-x"></i>Belum ada jadwal belajar yang ditetapkan.</div>
            <?php else: ?>
              <div class="row g-2">
                <?php foreach ($jadwalList as $j): ?>
                  <div class="col-md-6">
                    <div class="p-3 border rounded-3 bg-body-tertiary h-100">
                      <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="badge bg-primary"><?= $namaHari[(int)$j['hari']] ?? '-' ?></span>
                        <span class="small fw-bold text-muted"><?= substr($j['jam_mulai'], 0, 5) ?> - <?= substr($j['jam_selesai'], 0, 5) ?></span>
                      </div>
                      <div class="fw-bold fs-6 mb-1"><?= e($j['nama_mapel']) ?></div>
                      <div class="small text-muted">
                        <div><i class="bi bi-geo-alt me-1"></i>Ruang: <?= e($j['ruang'] ?: 'TBA') ?></div>
                        <div><i class="bi bi-person me-1"></i>Tutor: <?= e($j['pengajar'] ?: 'Tentor Nalar') ?></div>
                      </div>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- 2. Evaluasi Akademik & Nilai -->
        <div class="card mb-4 bg-paper border" style="box-shadow: var(--shadow); border-radius: 12px;">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
              <h2 class="h6 fw-bold mb-0"><i class="bi bi-award me-2 text-primary"></i>Hasil Evaluasi &amp; Catatan Belajar</h2>
              <button class="btn btn-sm btn-outline-primary py-1 px-2" data-bs-toggle="modal" data-bs-target="#modalRapor">
                <i class="bi bi-printer me-1"></i>Buka Rapor
              </button>
            </div>

            <!-- Grafik Tren Perkembangan Skor Belajar (Chart.js) -->
            <?php if (!empty($chartLabels)): ?>
            <div class="p-3 border rounded-3 bg-body-tertiary mb-3">
              <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="small fw-bold text-muted text-uppercase" style="font-size: 0.72rem;">
                  <i class="bi bi-graph-up me-1 text-primary"></i>Tren Skor Rata-rata dari Waktu ke Waktu
                </span>
                <span class="badge bg-primary-subtle text-primary" style="font-size: 0.7rem;">Nilai Ujian / TO</span>
              </div>
              <div style="position: relative; height: 160px; width: 100%;">
                <canvas id="trendChart"></canvas>
              </div>
            </div>
            <?php endif; ?>

            <?php if (!$nilaiList): ?>
              <div class="empty-state py-3"><i class="bi bi-journal-check"></i>Belum ada data evaluasi nilai yang dicatat tentor.</div>
            <?php else: ?>
              <div class="table-wrap"><table class="table table-hover align-middle mb-0">
                <thead><tr>
                  <th>Periode</th>
                  <th>Mata Pelajaran</th>
                  <th class="text-center">Skor</th>
                  <th>Catatan Tentor</th>
                </tr></thead>
                <tbody>
                <?php foreach ($nilaiList as $nl): ?>
                <?php
                  $val = (float)($nl['nilai'] ?? 0);
                  $color = $val >= 85 ? 'success' : ($val >= 70 ? 'primary' : ($val >= 60 ? 'warning text-dark' : 'danger'));
                ?>
                  <tr>
                    <td class="small fw-semibold text-nowrap"><?= e(date('M Y', strtotime($nl['periode']))) ?></td>
                    <td class="small fw-bold"><?= e($nl['nama_mapel']) ?></td>
                    <td class="text-center">
                      <span class="badge bg-<?= $color ?> fs-6 fw-bold"><?= number_format($val, 1) ?></span>
                    </td>
                    <td class="small text-muted"><?= nl2br(e((string)$nl['catatan'] ?: 'Pemahaman materi cukup baik.')) ?></td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table></div>
            <?php endif; ?>
          </div>
        </div>

        <!-- 2b. Modul Materi & Bank Soal Belajar Digital -->
        <div class="card mb-4 bg-paper border" style="box-shadow: var(--shadow); border-radius: 12px;">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
              <h2 class="h6 fw-bold mb-0"><i class="bi bi-journal-bookmark-fill me-2 text-primary"></i>Modul &amp; Bank Soal Belajar</h2>
              <span class="badge bg-secondary"><?= count($materiList) ?> Modul</span>
            </div>
            <?php if (!$materiList): ?>
              <div class="empty-state py-3"><i class="bi bi-journal-x"></i>Belum ada modul materi digital untuk jenjang Anda.</div>
            <?php else: ?>
              <div class="list-group list-group-flush small">
                <?php foreach ($materiList as $mat): ?>
                  <div class="list-group-item px-0 py-2 d-flex justify-content-between align-items-center">
                    <div>
                      <div class="fw-bold"><?= e($mat['judul']) ?></div>
                      <div class="text-muted" style="font-size: 0.72rem;">
                        <span class="badge bg-secondary-subtle text-secondary me-1"><?= e($mat['nama_mapel']) ?></span>
                        <?= e((string)$mat['deskripsi'] ?: 'Modul rumus & latihan soal') ?>
                      </div>
                    </div>
                    <a href="<?= e($mat['url_file']) ?>" target="_blank" class="btn btn-xs btn-outline-primary py-1 px-2 text-nowrap ms-2">
                      <i class="bi bi-box-arrow-up-right me-1"></i>Buka
                    </a>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- 2c. Kuis Interaktif & Sertifikat Kelulusan -->
        <div class="card mb-4 bg-paper border" style="box-shadow: var(--shadow); border-radius: 12px;" id="bagianKuis">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
              <h2 class="h6 fw-bold mb-0"><i class="bi bi-patch-question-fill me-2 text-primary"></i>Kuis Interaktif &amp; Sertifikat</h2>
              <div class="d-flex gap-1">
                <span class="badge bg-primary-subtle text-primary"><?= count($kuisList) ?> Kuis</span>
                <?php if ($sertifikatList): ?>
                  <span class="badge bg-success-subtle text-success"><i class="bi bi-award-fill me-1"></i><?= count($sertifikatList) ?> Sertifikat</span>
                <?php endif; ?>
              </div>
            </div>

            <?php if (!$kuisList): ?>
              <div class="empty-state py-3"><i class="bi bi-patch-question"></i>Belum ada kuis interaktif aktif untuk jenjang <?= e($siswa['jenjang']) ?>.</div>
            <?php else: ?>
              <div class="list-group list-group-flush small">
                <?php foreach ($kuisList as $kz):
                  $sudahKerja = $kz['nilai_terbaik'] !== null;
                  $lulusKuis  = $sudahKerja && (float)$kz['nilai_terbaik'] >= (float)$kz['nilai_lulus'];
                  $qPrev      = $isPreview ? '&id=' . $siswaId : '';
                ?>
                  <div class="list-group-item px-0 py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="flex-grow-1 min-w-0">
                      <div class="fw-bold d-flex align-items-center flex-wrap gap-1">
                        <span><?= e($kz['judul']) ?></span>
                        <?php if ($lulusKuis): ?>
                          <span class="badge bg-success-subtle text-success" style="font-size: 0.65rem;"><i class="bi bi-check-circle-fill me-1"></i>Lulus (<?= number_format((float)$kz['nilai_terbaik'], 0) ?>)</span>
                        <?php elseif ($sudahKerja): ?>
                          <span class="badge bg-warning-subtle text-warning-emphasis" style="font-size: 0.65rem;">Skor: <?= number_format((float)$kz['nilai_terbaik'], 0) ?> (KKM <?= (int)$kz['nilai_lulus'] ?>)</span>
                        <?php else: ?>
                          <span class="badge bg-secondary-subtle text-secondary" style="font-size: 0.65rem;">Belum dikerjakan</span>
                        <?php endif; ?>
                      </div>
                      <div class="text-muted" style="font-size: 0.72rem;">
                        <span class="badge bg-secondary-subtle text-secondary me-1"><?= e($kz['nama_mapel']) ?></span>
                        <i class="bi bi-list-ol"></i> <?= (int)$kz['jml_soal'] ?> soal &middot;
                        <i class="bi bi-clock"></i> <?= (int)$kz['durasi_menit'] ?> menit &middot;
                        KKM <?= (int)$kz['nilai_lulus'] ?>
                      </div>
                    </div>
                    <div class="d-flex flex-wrap gap-1">
                      <?php if (!empty($kz['kode_sertifikat'])): ?>
                        <a href="<?= e(url('sertifikat/cetak.php?kode=' . urlencode($kz['kode_sertifikat']))) ?>" target="_blank" class="btn btn-xs btn-success py-1 px-2 text-nowrap fw-semibold">
                          <i class="bi bi-award-fill me-1"></i>Sertifikat
                        </a>
                      <?php endif; ?>
                      <?php if (!empty($kz['hasil_terakhir_id'])): ?>
                        <a href="<?= e(url('siswa/kuis.php?hasil_id=' . (int)$kz['hasil_terakhir_id'] . $qPrev)) ?>" class="btn btn-xs btn-outline-secondary py-1 px-2 text-nowrap">
                          <i class="bi bi-eye me-1"></i>Hasil
                        </a>
                      <?php endif; ?>
                      <a href="<?= e(url('siswa/kuis.php?id=' . (int)$kz['id'] . $qPrev)) ?>" class="btn btn-xs btn-primary py-1 px-2 text-nowrap fw-semibold">
                        <i class="bi bi-play-fill me-1"></i><?= $sudahKerja ? 'Ulangi' : 'Mulai Kuis' ?>
                      </a>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>

            <?php if ($sertifikatList): ?>
              <div class="mt-3 pt-3 border-top">
                <div class="fw-bold small text-success mb-2"><i class="bi bi-trophy-fill me-1"></i>Sertifikat Kelulusan yang Diraih</div>
                <div class="d-flex flex-wrap gap-2">
                  <?php foreach ($sertifikatList as $cert): ?>
                    <a href="<?= e(url('sertifikat/cetak.php?kode=' . urlencode($cert['kode_sertifikat']))) ?>" target="_blank" class="btn btn-sm btn-outline-success d-inline-flex align-items-center gap-2 text-start" style="border-radius: 10px;">
                      <i class="bi bi-patch-check-fill fs-5"></i>
                      <div style="line-height: 1.2;">
                        <div class="fw-bold" style="font-size: 0.76rem;"><?= e($cert['judul_kompetensi']) ?></div>
                        <div class="text-muted" style="font-size: 0.66rem;"><?= e($cert['kode_sertifikat']) ?> &middot; Nilai <?= number_format((float)$cert['nilai'], 0) ?></div>
                      </div>
                    </a>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- 3. Rekap Kehadiran (Presensi) -->
        <div class="card bg-paper border" style="box-shadow: var(--shadow); border-radius: 12px;">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
              <h2 class="h6 fw-bold mb-0"><i class="bi bi-calendar-check me-2 text-primary"></i>Kehadiran Belajar</h2>
              <span class="badge bg-success-subtle text-success fs-6"><?= $persenHadir ?>% Kehadiran</span>
            </div>

            <div class="row g-2 text-center mb-3">
              <div class="col-3">
                <div class="p-2 border rounded bg-success-subtle">
                  <div class="h5 fw-bold text-success mb-0"><?= $totalHadir ?></div>
                  <div class="small" style="font-size: 0.7rem;">Hadir</div>
                </div>
              </div>
              <div class="col-3">
                <div class="p-2 border rounded bg-info-subtle">
                  <div class="h5 fw-bold text-info mb-0"><?= $totalIzin ?></div>
                  <div class="small" style="font-size: 0.7rem;">Izin</div>
                </div>
              </div>
              <div class="col-3">
                <div class="p-2 border rounded bg-warning-subtle">
                  <div class="h5 fw-bold text-warning-emphasis mb-0"><?= $totalSakit ?></div>
                  <div class="small" style="font-size: 0.7rem;">Sakit</div>
                </div>
              </div>
              <div class="col-3">
                <div class="p-2 border rounded bg-danger-subtle">
                  <div class="h5 fw-bold text-danger mb-0"><?= $totalAlpa ?></div>
                  <div class="small" style="font-size: 0.7rem;">Alpa</div>
                </div>
              </div>
            </div>

            <div class="progress mb-2" style="height: 8px;">
              <div class="progress-bar bg-success" style="width: <?= $persenHadir ?>%"></div>
            </div>
            <div class="small text-muted mb-2">
              Total catatan sesi bimbingan: <strong><?= $totalPresensi ?> pertemuan</strong>.
            </div>

            <?php if (!empty($riwayatPresensi)): ?>
              <hr class="my-2">
              <div class="small fw-semibold text-muted mb-2"><i class="bi bi-clock-history me-1"></i>Riwayat Sesi Bimbingan Terbaru:</div>
              <div class="list-group list-group-flush small">
                <?php foreach ($riwayatPresensi as $rp):
                  $badgeSt = match($rp['status']) {
                    'hadir' => 'bg-success-subtle text-success border border-success-subtle',
                    'izin'  => 'bg-info-subtle text-info border border-info-subtle',
                    'sakit' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                    default => 'bg-danger-subtle text-danger border border-danger-subtle',
                  };
                ?>
                  <div class="list-group-item px-0 py-2 d-flex justify-content-between align-items-center">
                    <div class="min-w-0 me-2">
                      <div class="d-flex align-items-center gap-1 mb-1">
                        <span class="badge <?= $badgeSt ?> text-capitalize px-2" style="font-size: 0.68rem;">
                          <?= e($rp['status']) ?>
                        </span>
                        <span class="text-muted font-monospace" style="font-size: 0.68rem;"><?= $rp['tgl_fmt'] ?></span>
                      </div>
                      <div class="text-dark fw-medium text-truncate" style="font-size: 0.78rem;">
                        <?= e($rp['catatan'] ?: 'Sesi Kelas Reguler') ?>
                      </div>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>

      </div>
    </div>

  </main>

  <footer class="text-center py-3 text-muted small border-top bg-body-tertiary mt-5 no-print">
    &copy; <?= date('Y') ?> <?= e(APP_NAME) ?> &middot; Portal Siswa &amp; Orang Tua Bimbingan Belajar
  </footer>

  <!-- ══ MODAL 1: PENGAJUAN IZIN BELAJAR ══ -->
  <div class="modal fade" id="modalIzin" tabindex="-1" aria-labelledby="modalIzinLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form method="post" action="<?= e(url('siswa/proses.php')) ?>" class="modal-content border-0 shadow">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="ajukan_izin">
        <div class="modal-header border-0 pb-0">
          <h5 class="modal-title fw-bold" id="modalIzinLabel"><i class="bi bi-calendar-event me-2 text-primary"></i>Pengajuan Izin Tidak Masuk Belajar</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <p class="small text-muted mb-3">Informasikan kepada staf &amp; tentor bimbingan belajar jika ananda berhalangan hadir pada jadwal les.</p>
          <div class="mb-3">
            <label class="form-label fw-semibold small">Tanggal Izin <span class="text-danger">*</span></label>
            <input type="date" class="form-control" name="tanggal" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required>
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold small">Kategori Alasan <span class="text-danger">*</span></label>
            <select class="form-select" name="alasan" required>
              <option value="sakit">Sakit (Dalam perawatan / istirahat)</option>
              <option value="izin" selected>Izin Keperluan Sekolah / Ujian</option>
              <option value="keluarga">Acara / Urusan Keluarga</option>
              <option value="lainnya">Lainnya</option>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold small">Keterangan Tambahan <span class="text-danger">*</span></label>
            <textarea class="form-control" name="keterangan" rows="3" placeholder="Contoh: Mengikuti tryout di sekolah sampai sore hari atau demam." required></textarea>
          </div>
        </div>
        <div class="modal-footer border-0 pt-0">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary fw-semibold"><i class="bi bi-send me-1"></i>Kirim Pengajuan Izin</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ══ MODAL 2: KONFIRMASI PEMBAYARAN TRANSFER ══ -->
  <div class="modal fade" id="modalKonfirmasi" tabindex="-1" aria-labelledby="modalKonfirmasiLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form method="post" action="<?= e(url('siswa/proses.php')) ?>" class="modal-content border-0 shadow">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="konfirmasi_bayar">
        <div class="modal-header border-0 pb-0">
          <h5 class="modal-title fw-bold" id="modalKonfirmasiLabel"><i class="bi bi-wallet2 me-2 text-success"></i>Konfirmasi Pembayaran Transfer</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <p class="small text-muted mb-3">Kirim rincian bukti transfer agar admin keuangan segera mencatat pembayaran dan mengupdate status kartu.</p>
          
          <div class="mb-3">
            <label class="form-label fw-semibold small">Pilih Tagihan <span class="text-danger">*</span></label>
            <select class="form-select" name="pembayaran_id" id="konfPembayaranId" required>
              <?php if (!$tagihanList): ?>
                <option value="">Tidak ada data tagihan</option>
              <?php else: ?>
                <?php foreach ($tagihanList as $tb): ?>
                  <option value="<?= (int)$tb['id'] ?>" data-nominal="<?= (int)$tb['jumlah_tagihan'] ?>">
                    Periode <?= e(date('F Y', strtotime($tb['periode']))) ?> &middot; <?= rupiah($tb['jumlah_tagihan']) ?> (<?= $tb['status'] === 'lunas' ? 'Sudah Lunas' : 'Belum Lunas' ?>)
                  </option>
                <?php endforeach; ?>
              <?php endif; ?>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label fw-semibold small">Rekening Bank Tujuan Bimbel <span class="text-danger">*</span></label>
            <select class="form-select" name="bank_tujuan" required>
              <option value="BCA - 8730912831 (Nalar Cendekia)">BCA - 873-091-2831 a.n Bimbel Nalar Cendekia</option>
              <option value="Mandiri - 137001928111 (Nalar Cendekia)">Mandiri - 137-00-1928-111 a.n Nalar Cendekia</option>
              <option value="BRI - 00210109823150 (Nalar Cendekia)">BRI - 0021-01-098231-50 a.n Nalar Cendekia</option>
              <option value="QRIS Nalar Cendekia">QRIS Bimbel Nalar Cendekia</option>
            </select>
          </div>

          <div class="row g-2 mb-3">
            <div class="col-md-7">
              <label class="form-label fw-semibold small">Nama Pemilik Rekening Pengirim <span class="text-danger">*</span></label>
              <input type="text" class="form-control" name="nama_pengirim" placeholder="Contoh: Budi Santoso" value="<?= e($siswa['nama_wali'] ?: '') ?>" required>
            </div>
            <div class="col-md-5">
              <label class="form-label fw-semibold small">Tanggal Transfer <span class="text-danger">*</span></label>
              <input type="date" class="form-control" name="tanggal_bayar" max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required>
            </div>
          </div>

          <div class="mb-3">
            <label class="form-label fw-semibold small">Nominal Ditransfer (Rp) <span class="text-danger">*</span></label>
            <input type="number" class="form-control fw-bold" name="nominal" id="konfNominal" placeholder="350000" min="1000" required>
          </div>

          <div class="mb-3">
            <label class="form-label fw-semibold small">Catatan / No. Referensi Transfer</label>
            <input type="text" class="form-control" name="catatan" placeholder="Contoh: Bukti transfer m-banking jam 10:15">
          </div>
        </div>
        <div class="modal-footer border-0 pt-0">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-success fw-semibold"><i class="bi bi-check-circle me-1"></i>Kirim Konfirmasi</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ══ MODAL 3: KATALOG TUKAR NALAR POIN ══ -->
  <div class="modal fade" id="modalTukarPoin" tabindex="-1" aria-labelledby="modalTukarPoinLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
      <form method="post" action="<?= e(url('siswa/proses.php')) ?>" id="formTukarPoin" class="modal-content border-0 shadow">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="tukar_poin">
        <input type="hidden" name="nama_hadiah" id="tukarNamaHadiah" value="">
        <input type="hidden" name="poin_dipakai" id="tukarPoinDipakai" value="0">

        <div class="modal-header border-0 pb-0">
          <div>
            <h5 class="modal-title fw-bold" id="modalTukarPoinLabel"><i class="bi bi-gift-fill me-2 text-warning"></i>Katalog Hadiah Nalar Poin</h5>
            <div class="small text-muted">Saldo poin Anda saat ini: <strong class="text-primary"><?= (int)($membership['saldo_poin'] ?? 0) ?> Poin</strong></div>
          </div>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <p class="small text-muted mb-3">Tukarkan poin keaktifan dan kehadiran belajarmu dengan merchandise atau keuntungan eksklusif di meja staf Bimbel Nalar Cendekia.</p>

          <?php
            $katalog = [
              ['nama' => 'Buku Modul Latihan & Rumus Cepat', 'poin' => 20, 'icon' => 'bi-book-half', 'warna' => 'primary', 'desc' => 'Modul materi ringkas mata pelajaran pilihan.'],
              ['nama' => 'Tumbler Eksklusif Nalar Cendekia', 'poin' => 50, 'icon' => 'bi-cup-straw', 'warna' => 'info', 'desc' => 'Botol minum ramah lingkungan official bimbel.'],
              ['nama' => 'Voucher Potongan SPP Rp 50.000', 'poin' => 100, 'icon' => 'bi-ticket-perforated-fill', 'warna' => 'success', 'desc' => 'Dipotong langsung pada tagihan SPP bulan berikutnya.'],
              ['nama' => 'Kaos Polo Official Siswa Berprestasi', 'poin' => 150, 'icon' => 'bi-star-fill', 'warna' => 'warning', 'desc' => 'Merchandise eksklusif member aktif berprestasi.']
            ];
            $saldoPoin = (int)($membership['saldo_poin'] ?? 0);
          ?>

          <div class="row g-3">
            <?php foreach ($katalog as $hadiah): ?>
              <?php $cukup = $saldoPoin >= $hadiah['poin']; ?>
              <div class="col-md-6">
                <div class="p-3 border rounded-3 h-100 d-flex flex-column justify-content-between bg-body-tertiary">
                  <div class="d-flex align-items-start gap-3 mb-2">
                    <div class="p-2 rounded bg-<?= $hadiah['warna'] ?>-subtle text-<?= $hadiah['warna'] ?> fs-3">
                      <i class="bi <?= $hadiah['icon'] ?>"></i>
                    </div>
                    <div>
                      <div class="fw-bold fs-6"><?= e($hadiah['nama']) ?></div>
                      <div class="small text-muted"><?= e($hadiah['desc']) ?></div>
                      <div class="badge bg-warning text-dark mt-1"><?= $hadiah['poin'] ?> Nalar Poin</div>
                    </div>
                  </div>
                  <div class="mt-2 text-end">
                    <?php if ($cukup): ?>
                      <button type="button" class="btn btn-sm btn-primary fw-semibold btn-pilih-hadiah"
                              data-nama="<?= e($hadiah['nama']) ?>" data-poin="<?= $hadiah['poin'] ?>">
                        <i class="bi bi-bag-check me-1"></i>Pilih &amp; Tukar
                      </button>
                    <?php else: ?>
                      <span class="badge bg-secondary-subtle text-secondary small">Butuh <?= $hadiah['poin'] - $saldoPoin ?> Poin Lagi</span>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="modal-footer border-0 pt-0">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ══ MODAL 4: CETAK RAPOR DIGITAL SISWA (A4 READY) ══ -->
  <div class="modal fade" id="modalRapor" tabindex="-1" aria-labelledby="modalRaporLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
      <div class="modal-content border-0 shadow">
        <div class="modal-header border-bottom no-print">
          <h5 class="modal-title fw-bold" id="modalRaporLabel"><i class="bi bi-file-earmark-text me-2 text-primary"></i>Lembar Rapor Hasil Belajar Siswa</h5>
          <div class="d-flex gap-2">
            <button type="button" class="btn btn-sm btn-primary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak Rapor (A4)</button>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
        </div>
        <div class="modal-body p-4" id="raporPrintArea">
          <!-- Kop Surat Bimbel -->
          <div class="border-bottom border-dark border-2 pb-3 mb-4 text-center">
            <h3 class="fw-bold mb-1" style="font-family: serif; letter-spacing: 0.05em; color: #1E3A8A;">BIMBINGAN BELAJAR NALAR CENDEKIA</h3>
            <p class="small text-muted mb-0">Jl. Cendekia No. 45, Kota Yogyakarta &middot; Telepon: (0274) 556789 &middot; WhatsApp: 0812-3456-7890</p>
            <p class="small text-muted mb-0">Website: https://nalarcendekia.sch.id &middot; NPSN Bimbel: NC-BMB-2024</p>
            <div class="fw-bold mt-2 text-uppercase" style="letter-spacing: 0.1em; font-size: 0.95rem; border-top: 1px solid #1E3A8A; display: inline-block; padding-top: 4px;">
              Laporan Capaian &amp; Hasil Evaluasi Perkembangan Belajar
            </div>
          </div>

          <!-- Identitas Siswa -->
          <div class="row mb-4 small">
            <div class="col-6">
              <table class="table table-sm table-borderless mb-0">
                <tr><td style="width: 130px;" class="fw-semibold text-muted">Nama Siswa</td><td>: <strong><?= e($siswa['nama_siswa']) ?></strong></td></tr>
                <tr><td class="fw-semibold text-muted">Nomor Member</td><td>: <?= e($membership['nomor_member'] ?? '-') ?></td></tr>
                <tr><td class="fw-semibold text-muted">Jenjang / Kelas</td><td>: <?= e($siswa['jenjang']) ?> (<?= e($siswa['sekolah'] ?: 'Bimbel Nalar') ?>)</td></tr>
              </table>
            </div>
            <div class="col-6">
              <table class="table table-sm table-borderless mb-0">
                <tr><td style="width: 130px;" class="fw-semibold text-muted">Paket Bimbingan</td><td>: <strong><?= e(!empty($pendaftaranAktif['nama_paket']) ? $pendaftaranAktif['nama_paket'] : 'Les Satuan (Non-Paket)') ?></strong></td></tr>
                <tr><td class="fw-semibold text-muted">Periode Evaluasi</td><td>: <?= e(date('F Y')) ?></td></tr>
                <tr><td class="fw-semibold text-muted">Kehadiran</td><td>: <strong><?= $persenHadir ?>%</strong> (<?= $totalHadir ?> Hadir dari <?= $totalPresensi ?> Sesi)</td></tr>
              </table>
            </div>
          </div>

          <!-- Tabel Evaluasi Mata Pelajaran -->
          <h6 class="fw-bold text-uppercase small text-muted mb-2">I. Hasil Evaluasi Nilai Akademik</h6>
          <table class="table table-bordered align-middle mb-4">
            <thead class="table-light text-center small fw-bold">
              <tr>
                <th style="width: 40px;">No</th>
                <th>Mata Pelajaran</th>
                <th style="width: 90px;">Skor</th>
                <th style="width: 120px;">Predikat</th>
                <th>Catatan Perkembangan &amp; Rekomendasi Tentor</th>
              </tr>
            </thead>
            <tbody>
            <?php if (!$nilaiList): ?>
              <tr><td colspan="5" class="text-center text-muted py-3">Belum ada rekap nilai pada periode ini.</td></tr>
            <?php else: ?>
              <?php
                $no = 1;
                $totalSkor = 0;
                foreach ($nilaiList as $nl):
                  $score = (float)($nl['nilai'] ?? 0);
                  $totalSkor += $score;
                  if ($score >= 85) { $pred = 'A (Sangat Baik)'; }
                  elseif ($score >= 70) { $pred = 'B (Baik)'; }
                  elseif ($score >= 60) { $pred = 'C (Cukup)'; }
                  else { $pred = 'D (Perlu Bimbingan)'; }
              ?>
                <tr>
                  <td class="text-center"><?= $no++ ?></td>
                  <td class="fw-bold"><?= e($nl['nama_mapel']) ?></td>
                  <td class="text-center fw-bold fs-6"><?= number_format($score, 1) ?></td>
                  <td class="text-center small fw-semibold"><?= $pred ?></td>
                  <td class="small"><?= nl2br(e((string)$nl['catatan'] ?: 'Pemahaman konsep dasar baik, pertahankan konsistensi latihan soal.')) ?></td>
                </tr>
              <?php endforeach; ?>
              <tr class="table-light fw-bold">
                <td colspan="2" class="text-end">RATA-RATA NILAI KESELURUHAN:</td>
                <td class="text-center text-primary fs-6"><?= number_format($totalSkor / max(1, count($nilaiList)), 1) ?></td>
                <td colspan="2" class="small text-muted">Evaluasi bimbingan semester berjalan.</td>
              </tr>
            <?php endif; ?>
            </tbody>
          </table>

          <!-- II. Catatan & Tanda Tangan -->
          <div class="row mt-5 pt-3 small text-center">
            <div class="col-4">
              <div>Mengetahui,</div>
              <div class="text-muted">Orang Tua / Wali Murid</div>
              <div style="height: 60px;"></div>
              <div class="fw-bold border-top border-dark d-inline-block px-3">( <?= e($siswa['nama_wali'] ?: '................................') ?> )</div>
            </div>
            <div class="col-4">
              <div>Yogyakarta, <?= tanggal_id(date('Y-m-d')) ?></div>
              <div class="text-muted">Tentor Pembimbing</div>
              <div style="height: 60px;"></div>
              <div class="fw-bold border-top border-dark d-inline-block px-3">( Tentor Nalar Cendekia )</div>
            </div>
            <div class="col-4">
              <div>Kepala Cabang,</div>
              <div class="text-muted">Bimbel Nalar Cendekia</div>
              <div style="height: 60px;"></div>
              <div class="fw-bold border-top border-dark d-inline-block px-3">( Dr. H. Cendekia, M.Pd. )</div>
            </div>
          </div>

        </div>
        <div class="modal-footer border-0 pt-0 no-print">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
          <button type="button" class="btn btn-primary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak Rapor Ini</button>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="<?= e(url('assets/js/autocomplete.js')) ?>"></script>
  <script src="<?= e(url('assets/js/vendor/qrcode.js')) ?>"></script>
  <script src="<?= e(url('assets/js/kartu.js')) ?>"></script>
  <script>
    // Tema gelap/terang toggle
    (function () {
      var btn = document.getElementById('themeToggle');
      function updateIcon() {
        if (!btn) return;
        var dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
        btn.innerHTML = '<i class="bi ' + (dark ? 'bi-sun' : 'bi-moon-stars') + '"></i>';
      }
      if (btn) {
        updateIcon();
        btn.addEventListener('click', function () {
          var next = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
          document.documentElement.setAttribute('data-bs-theme', next);
          try { localStorage.setItem('nc-theme', next); } catch (e) {}
          updateIcon();
        });
      }

      // Handler Pilih Hadiah Poin
      var formTukar = document.getElementById('formTukarPoin');
      var inputNamaHadiah = document.getElementById('tukarNamaHadiah');
      var inputPoinDipakai = document.getElementById('tukarPoinDipakai');
      document.querySelectorAll('.btn-pilih-hadiah').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var nama = this.getAttribute('data-nama');
          var poin = this.getAttribute('data-poin');
          if (confirm('Tukarkan ' + poin + ' Nalar Poin untuk "' + nama + '"?')) {
            inputNamaHadiah.value = nama;
            inputPoinDipakai.value = poin;
            formTukar.submit();
          }
        });
      });

      // Handler Otomatis Nominal Tagihan di Modal Konfirmasi
      var selectBayar = document.getElementById('konfPembayaranId');
      var inputNominal = document.getElementById('konfNominal');
      function syncNominal() {
        if (!selectBayar || !inputNominal) return;
        var opt = selectBayar.options[selectBayar.selectedIndex];
        if (opt && opt.getAttribute('data-nominal')) {
          inputNominal.value = opt.getAttribute('data-nominal');
        }
      }
      if (selectBayar) {
        selectBayar.addEventListener('change', syncNominal);
        syncNominal();
      }

      // Inisialisasi Chart.js Tren Skor Belajar
      var canvasChart = document.getElementById('trendChart');
      if (canvasChart && typeof Chart !== 'undefined') {
        var labels = <?= json_encode($chartLabels, JSON_UNESCAPED_UNICODE) ?>;
        var values = <?= json_encode($chartValues, JSON_NUMERIC_CHECK) ?>;
        new Chart(canvasChart, {
          type: 'line',
          data: {
            labels: labels,
            datasets: [{
              label: 'Skor Rata-rata',
              data: values,
              borderColor: '#2F5FD0',
              backgroundColor: 'rgba(47, 95, 208, 0.08)',
              borderWidth: 2.5,
              tension: 0.35,
              fill: true,
              pointBackgroundColor: '#2F5FD0',
              pointRadius: 4,
              pointHoverRadius: 6
            }]
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
              legend: { display: false },
              tooltip: {
                callbacks: {
                  label: function (ctx) { return 'Skor: ' + ctx.parsed.y + ' / 100'; }
                }
              }
            },
            scales: {
              y: {
                min: 40,
                max: 100,
                ticks: { stepSize: 15, font: { size: 10 } },
                grid: { color: 'rgba(0,0,0,0.05)' }
              },
              x: {
                ticks: { font: { size: 10 } },
                grid: { display: false }
              }
            }
          }
        });
      }
    })();
  </script>

<!-- Modal Konfirmasi Keluar Portal Siswa -->
<div class="modal fade" id="modalLogoutSiswa" tabindex="-1" aria-labelledby="modalLogoutSiswaJudul" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered" style="max-width: 380px;">
    <div class="modal-content border-0 shadow-lg text-center p-3" style="border-radius: 16px;">
      <div class="modal-body py-3">
        <div class="rounded-circle bg-danger-subtle text-danger d-inline-flex align-items-center justify-content-center mb-3" style="width: 60px; height: 60px; font-size: 1.75rem;">
          <i class="bi bi-box-arrow-right"></i>
        </div>
        <h5 class="fw-bold text-dark mb-2" id="modalLogoutSiswaJudul">Konfirmasi Keluar</h5>
        <p class="small text-muted mb-0">Apakah <strong><?= e($siswa['nama_siswa']) ?></strong> ingin keluar dari Portal Siswa?</p>
      </div>
      <div class="d-flex gap-2 justify-content-center pt-2">
        <button type="button" class="btn btn-sm btn-outline-secondary px-3 py-2 fw-semibold" data-bs-dismiss="modal">
          Batal
        </button>
        <a href="<?= e(url('siswa/logout.php')) ?>" class="btn btn-sm btn-danger px-4 py-2 fw-semibold shadow-sm">
          <i class="bi bi-box-arrow-right me-1"></i>Ya, Keluar
        </a>
      </div>
    </div>
  </div>
</div>

</body>
</html>
