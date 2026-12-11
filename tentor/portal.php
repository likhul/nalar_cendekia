<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = db();

// Dapatkan ID tentor:
// Jika Admin (supervisi): Boleh switch antar tentor lewat parameter ?id=
// Jika Tentor asli: DIKUNCI KETAT ke session tentor miliknya sendiri (tidak bisa intip tentor lain)
$isAdmin = !empty($_SESSION['user_id']);
$isTentorLoggedIn = !empty($_SESSION['tentor_id']);

if ($isAdmin) {
    $tentorId = (int) input('id');
    if ($tentorId <= 0 && $isTentorLoggedIn) {
        $tentorId = (int) $_SESSION['tentor_id'];
    }
    if ($tentorId <= 0) {
        $tentorId = (int) $pdo->query("SELECT id FROM tentor WHERE status = 'aktif' ORDER BY id ASC LIMIT 1")->fetchColumn();
    }
} else {
    if (!$isTentorLoggedIn) {
        redirect('tentor/login.php');
    }
    // Kunci mati ke session tentor yang sedang login
    $tentorId = (int) $_SESSION['tentor_id'];
}

$stmtT = $pdo->prepare("SELECT * FROM tentor WHERE id = ?");
$stmtT->execute([$tentorId]);
$currentTentor = $stmtT->fetch();

if (!$currentTentor) {
    if (!$isAdmin) {
        unset($_SESSION['tentor_id']);
        redirect('tentor/login.php');
    }
    echo "Data tentor tidak ditemukan.";
    exit;
}

// List semua tentor aktif HANYA dimuat jika yang membuka adalah Admin
$allTentors = $isAdmin ? $pdo->query("SELECT id, kode_tentor, nama, gelar FROM tentor WHERE status = 'aktif' ORDER BY nama")->fetchAll() : [];

// 1. Ambil kelas yang dibina oleh tentor ini
$stmtKelas = $pdo->prepare("
    SELECT k.*, jn.kode AS jenjang_kode,
           (SELECT COUNT(*) FROM kelas_siswa ks WHERE ks.kelas_id = k.id AND ks.status = 'aktif') AS jml_siswa
    FROM kelas k
    JOIN jenjang_pendidikan jn ON jn.id = k.jenjang_id
    WHERE k.tentor_id = ? AND k.aktif = 1
    ORDER BY k.nama_kelas
");
$stmtKelas->execute([$tentorId]);
$kelasList = $stmtKelas->fetchAll();

// Jika belum ada kelas yang terikat langsung, ambil seluruh kelas aktif agar tentor tetap bisa kelola sesi
if (empty($kelasList)) {
    $kelasList = $pdo->query("
        SELECT k.*, jn.kode AS jenjang_kode,
               (SELECT COUNT(*) FROM kelas_siswa ks WHERE ks.kelas_id = k.id AND ks.status = 'aktif') AS jml_siswa
        FROM kelas k
        JOIN jenjang_pendidikan jn ON jn.id = k.jenjang_id
        WHERE k.aktif = 1
        ORDER BY k.nama_kelas
    ")->fetchAll();
}

// 2. Ambil data siswa per kelas untuk checklist presensi dan pencocokan QR scan
$siswaByKelas = [];
$stmtSiswa = $pdo->query("
    SELECT ks.kelas_id, p.id AS pelanggan_id, p.nama_siswa, p.jenjang, p.no_telepon, m.nomor_member
    FROM kelas_siswa ks
    JOIN pelanggan p ON p.id = ks.pelanggan_id
    LEFT JOIN membership m ON m.pelanggan_id = p.id
    WHERE ks.status = 'aktif'
    ORDER BY p.nama_siswa
");
foreach ($stmtSiswa->fetchAll() as $s) {
    $siswaByKelas[(int)$s['kelas_id']][] = $s;
}

// 3. Riwayat jurnal mengajar tentor ini
$stmtJurnal = $pdo->prepare("
    SELECT jm.*, k.nama_kelas, jn.kode AS jenjang_kode
    FROM jurnal_mengajar jm
    LEFT JOIN kelas k ON k.id = jm.kelas_id
    LEFT JOIN jenjang_pendidikan jn ON jn.id = k.jenjang_id
    WHERE jm.tentor_id = ?
    ORDER BY jm.tanggal DESC, jm.jam_mulai DESC
    LIMIT 20
");
$stmtJurnal->execute([$tentorId]);
$jurnalList = $stmtJurnal->fetchAll();

// 4. Riwayat Slip Honorarium tentor ini
$stmtHonor = $pdo->prepare("
    SELECT * FROM honor_tentor
    WHERE tentor_id = ?
    ORDER BY periode_bulan DESC
");
$stmtHonor->execute([$tentorId]);
$honorList = $stmtHonor->fetchAll();

// KPI Sesi bulan ini
$blnIni = date('Y-m');
$stmtKpi = $pdo->prepare("SELECT COUNT(*) FROM jurnal_mengajar WHERE tentor_id = ? AND DATE_FORMAT(tanggal, '%Y-%m') = ?");
$stmtKpi->execute([$tentorId, $blnIni]);
$totalSesiBlnIni = (int) $stmtKpi->fetchColumn();
$estimasiHonor = $totalSesiBlnIni * (int)$currentTentor['tarif_per_sesi'];

$namaHari = ['', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
$tabActive = input('tab');
if (!in_array($tabActive, ['tulis', 'jurnal', 'honor'], true)) {
    $tabActive = 'tulis';
}
?>
<!doctype html>
<html lang="id" data-bs-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no, maximum-scale=1">
  <title>Dashboard Tentor — <?= e($currentTentor['nama']) ?> | Nalar Cendekia CRM</title>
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
  <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(url('assets/css/components.css')) ?>">
  <link rel="stylesheet" href="<?= e(url('assets/css/dashboard.css')) ?>">
  <style>
    .portal-shell {
      min-height: 100vh;
      background-color: var(--bg);
      display: flex;
      flex-direction: column;
    }
    .portal-header {
      background: var(--paper);
      border-bottom: 1px solid var(--line);
      padding: 10px 16px;
    }
    .touch-btn {
      min-height: 44px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
    }
    /* Scanner QR Box */
    .scanner-wrap {
      position: relative;
      background: #000;
      border-radius: 12px;
      overflow: hidden;
      margin-bottom: 14px;
      box-shadow: 0 4px 14px rgba(0,0,0,0.25);
    }
    .scanner-viewfinder {
      position: relative;
      width: 100%;
      height: 240px;
      display: flex;
      align-items: center;
      justify-content: center;
      overflow: hidden;
    }
    #videoScanner {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }
    .scanner-overlay {
      position: absolute;
      inset: 0;
      pointer-events: none;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    .scanner-target {
      width: 170px;
      height: 170px;
      border: 2px solid rgba(59, 130, 246, 0.85);
      border-radius: 12px;
      position: relative;
      box-shadow: 0 0 0 9999px rgba(0, 0, 0, 0.45);
    }
    .scanner-target::after {
      content: '';
      position: absolute;
      top: 0; left: 0; right: 0;
      height: 2px;
      background: linear-gradient(90deg, transparent, #38BDF8, #22C55E, transparent);
      animation: scanLaser 1.8s infinite ease-in-out;
    }
    @keyframes scanLaser {
      0% { top: 0%; opacity: 0.3; }
      50% { top: 96%; opacity: 1; }
      100% { top: 0%; opacity: 0.3; }
    }
    .scanner-alert {
      position: absolute;
      bottom: 10px;
      left: 10px;
      right: 10px;
      z-index: 10;
      border-radius: 8px;
      font-size: 0.8rem;
      padding: 8px 12px;
    }
    /* Animasi Baris Siswa Terpindai */
    .scan-highlight {
      animation: highlightGlow 1.2s ease;
    }
    @keyframes highlightGlow {
      0% { background-color: var(--leaf-soft) !important; transform: scale(1.02); }
      50% { background-color: #BBF7D0 !important; }
      100% { background-color: transparent !important; transform: scale(1); }
    }
  </style>
</head>
<body class="portal-shell">

<!-- Header Portal Tentor (Tema Konsisten dengan Admin CRM) -->
<header class="portal-header sticky-top">
  <div class="container d-flex justify-content-between align-items-center" style="max-width: 820px;">
    <a href="<?= e(url('tentor/portal.php')) ?>" class="brand text-decoration-none d-flex align-items-center gap-2">
      <div class="brand-mark bg-primary text-white"><i class="bi bi-mortarboard-fill fs-5"></i></div>
      <div>
        <b class="text-dark">Nalar Cendekia</b>
        <span class="small text-muted d-block" style="font-size: 0.72rem;">Portal Tentor &amp; Pengajar</span>
      </div>
    </a>

    <div class="d-flex align-items-center gap-2">
      <?php if ($isAdmin): ?>
        <!-- Selector Ganti Akun Tentor (HANYA MUNCUL DI AKUN ADMIN / SUPERVISOR) -->
        <form method="get" class="d-inline">
          <div class="input-group input-group-sm">
            <span class="input-group-text bg-warning-subtle text-warning-emphasis border-secondary-subtle small py-0 px-2 fw-semibold" style="font-size: 0.68rem;" title="Mode Pengawasan Admin CRM">
              <i class="bi bi-shield-lock me-1"></i>Admin
            </span>
            <select name="id" class="form-select form-select-sm bg-body-tertiary text-dark border small" style="font-size: 0.75rem;" onchange="this.form.submit()">
              <?php foreach ($allTentors as $at): ?>
                <option value="<?= (int)$at['id'] ?>" <?= (int)$at['id'] === $tentorId ? 'selected' : '' ?>>
                  <?= e($at['nama']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </form>
      <?php else: ?>
        <!-- Identitas Akun Tentor Terkunci (Privat & Aman) -->
        <div class="d-flex align-items-center gap-2 px-2 py-1 bg-body-tertiary border rounded-pill shadow-xs" style="font-size: 0.78rem;">
          <span class="avatar-circle bg-primary-subtle text-primary fw-bold" style="width: 24px; height: 24px; font-size: 0.75rem;">
            <?= mb_strtoupper(mb_substr($currentTentor['nama'], 0, 1)) ?>
          </span>
          <span class="fw-semibold text-dark me-1"><?= e($currentTentor['nama']) ?></span>
        </div>
      <?php endif; ?>

      <!-- Tombol Ganti Tema Dark / Light Mode -->
      <button class="icon-btn btn btn-sm btn-outline-secondary" id="themeToggle" type="button" aria-label="Ganti tema">
        <i class="bi bi-moon-stars"></i>
      </button>

      <?php if (!empty($_SESSION['user_id'])): ?>
        <a href="<?= e(url('dashboard/index.php')) ?>" class="btn btn-sm btn-outline-primary py-1 px-2" title="Kembali ke CRM Admin" style="font-size: 0.75rem;">
          <i class="bi bi-speedometer2"></i>
        </a>
      <?php endif; ?>
      <button type="button" class="btn btn-sm btn-outline-danger py-1 px-2" data-bs-toggle="modal" data-bs-target="#modalLogoutTentor" title="Keluar dari Portal Tentor" style="font-size: 0.75rem;">
        <i class="bi bi-box-arrow-right"></i>
      </button>
    </div>
  </div>
</header>

<main class="container py-3 flex-grow-1" style="max-width: 820px;">

  <!-- Flash Message -->
  <?php $fmsg = get_flash(); if ($fmsg): ?>
    <div class="alert alert-<?= $fmsg['type'] === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show small py-2 shadow-sm" role="alert">
      <i class="bi <?= $fmsg['type'] === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> me-1"></i><?= e($fmsg['message']) ?>
      <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
    </div>
  <?php endif; ?>

  <!-- Profil Tentor Header Card (Tema Slate & Navy) -->
  <div class="card p-3 mb-3 bg-paper border" style="box-shadow: var(--shadow);">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
      <div class="d-flex align-items-center gap-3">
        <div class="avatar-circle bg-primary-subtle text-primary fw-bold" style="width: 48px; height: 48px; font-size: 1.25rem;">
          <?= mb_strtoupper(mb_substr($currentTentor['nama'], 0, 1)) ?>
        </div>
        <div class="flex-grow-1 min-w-0">
          <div class="fw-bold text-dark fs-6 text-truncate">
            <?= e($currentTentor['nama']) ?><?= $currentTentor['gelar'] ? ', ' . e($currentTentor['gelar']) : '' ?>
          </div>
          <div class="small text-muted d-flex flex-wrap align-items-center gap-2 mt-1">
            <span class="badge bg-light text-secondary border font-monospace"><?= e($currentTentor['kode_tentor']) ?></span>
            <span>&bull; <?= e($currentTentor['spesialisasi'] ?: 'Tentor Pengajar') ?></span>
          </div>
        </div>
      </div>
      <div>
        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1" style="font-size: 0.72rem;">
          <i class="bi bi-dot"></i>Tentor Aktif
        </span>
      </div>
    </div>
  </div>

  <!-- KPI Ringkasan Sesi & Honor (Komponen Metric-Card Selaras dengan Admin) -->
  <div class="row g-2 mb-3">
    <div class="col-4">
      <div class="metric-card p-3">
        <div class="metric-header">
          <span class="metric-title" style="font-size: 0.7rem;">Sesi Bulan Ini</span>
          <div class="metric-icon" style="width: 30px; height: 30px; font-size: 0.95rem;"><i class="bi bi-mortarboard"></i></div>
        </div>
        <div class="metric-body mt-1">
          <div class="metric-value text-primary fs-5 mb-0"><?= $totalSesiBlnIni ?> Sesi</div>
          <div class="small text-muted" style="font-size: 0.68rem;"><?= date('F Y') ?></div>
        </div>
      </div>
    </div>
    <div class="col-4">
      <div class="metric-card p-3">
        <div class="metric-header">
          <span class="metric-title" style="font-size: 0.7rem;">Tarif / Sesi</span>
          <div class="metric-icon icon-green" style="width: 30px; height: 30px; font-size: 0.95rem;"><i class="bi bi-tag"></i></div>
        </div>
        <div class="metric-body mt-1">
          <div class="metric-value text-success fs-6 mb-0">Rp <?= number_format((int)$currentTentor['tarif_per_sesi'], 0, ',', '.') ?></div>
          <div class="small text-muted" style="font-size: 0.68rem;">Tarif resmi</div>
        </div>
      </div>
    </div>
    <div class="col-4">
      <div class="metric-card p-3">
        <div class="metric-header">
          <span class="metric-title" style="font-size: 0.7rem;">Estimasi Honor</span>
          <div class="metric-icon icon-amber" style="width: 30px; height: 30px; font-size: 0.95rem;"><i class="bi bi-wallet2"></i></div>
        </div>
        <div class="metric-body mt-1">
          <div class="metric-value text-dark fs-6 mb-0">Rp <?= number_format($estimasiHonor, 0, ',', '.') ?></div>
          <div class="small text-muted" style="font-size: 0.68rem;">Riil jurnal sesi</div>
        </div>
      </div>
    </div>
  </div>

  <!-- Tab Navigasi Dashboard Tentor (Pills Selaras Tema Admin) -->
  <ul class="nav nav-pills nav-fill bg-paper p-1 rounded-3 border shadow-sm mb-3 small fw-bold" id="portalTabs">
    <li class="nav-item">
      <button class="nav-link py-2 <?= $tabActive === 'tulis' ? 'active' : '' ?>" id="btn-tab-tulis" data-bs-toggle="pill" data-bs-target="#pane-tulis" type="button">
        <i class="bi bi-qr-code-scan me-1"></i>Sesi &amp; Presensi
      </button>
    </li>
    <li class="nav-item">
      <button class="nav-link py-2 <?= $tabActive === 'jurnal' ? 'active' : '' ?>" id="btn-tab-jurnal" data-bs-toggle="pill" data-bs-target="#pane-jurnal" type="button">
        <i class="bi bi-clock-history me-1"></i>Riwayat Jurnal (<?= count($jurnalList) ?>)
      </button>
    </li>
    <li class="nav-item">
      <button class="nav-link py-2 <?= $tabActive === 'honor' ? 'active' : '' ?>" id="btn-tab-honor" data-bs-toggle="pill" data-bs-target="#pane-honor" type="button">
        <i class="bi bi-cash-stack me-1"></i>Honor Saya
      </button>
    </li>
  </ul>

  <div class="tab-content" id="portalTabsContent">

    <!-- TAB 1: FORM INPUT JURNAL & SCANNER QR -->
    <div class="tab-pane fade <?= $tabActive === 'tulis' ? 'show active' : '' ?>" id="pane-tulis">
      <div class="card p-3 bg-paper border" style="box-shadow: var(--shadow);">
        
        <form method="post" action="<?= e(url('tentor/jurnal_proses.php')) ?>" id="formJurnal">
          <input type="hidden" name="aksi" value="simpan_jurnal">
          <input type="hidden" name="tentor_id" value="<?= $tentorId ?>">

          <!-- 1. Pilih Kelas Bimbingan -->
          <div class="mb-3">
            <label class="form-label fw-bold small text-dark mb-1">
              <i class="bi bi-people-fill text-primary me-1"></i>Pilih Rombel / Kelas Belajar <span class="text-danger">*</span>
            </label>
            <select name="kelas_id" id="selectKelas" class="form-select" required>
              <option value="">-- Pilih Rombel Kelas --</option>
              <?php foreach ($kelasList as $k): ?>
                <option value="<?= (int)$k['id'] ?>" data-jml="<?= (int)$k['jml_siswa'] ?>">
                  <?= e($k['nama_kelas']) ?> (<?= e($k['jenjang_kode']) ?>) &bull; <?= (int)$k['jml_siswa'] ?> Siswa
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <!-- 2. WIDGET SCANNER QR KAMERA TENTOR -->
          <div class="mb-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <span class="small fw-bold text-dark">
                <i class="bi bi-camera-video-fill text-primary me-1"></i>Presensi Siswa di Kelas
              </span>
              <span class="badge bg-primary-subtle text-primary border" id="counterHadirBadge">0 Siswa Hadir</span>
            </div>

            <!-- Tombol Buka Kamera Scanner -->
            <button type="button" class="btn btn-outline-primary w-100 fw-bold py-2 mb-2 d-flex align-items-center justify-content-center gap-2" id="btnToggleCamera">
              <i class="bi bi-qr-code-scan fs-5"></i> <span id="btnCameraText">Buka Kamera Scan QR Siswa</span>
            </button>

            <!-- Box Tampilan Kamera Scanner -->
            <div id="scannerContainer" class="scanner-wrap d-none">
              <div class="scanner-viewfinder">
                <video id="videoScanner" playsinline muted></video>
                <div class="scanner-overlay">
                  <div class="scanner-target"></div>
                </div>
                <div id="scannerFeedback" class="scanner-alert alert alert-info text-center d-none shadow-sm mb-0">
                  Arahkan kamera ke QR Code kartu member siswa
                </div>
              </div>
              <canvas id="scannerCanvas" class="d-none"></canvas>
              <div class="p-2 bg-dark text-white-50 text-center small d-flex justify-content-between align-items-center px-3" style="font-size: 0.72rem;">
                <span><i class="bi bi-info-circle me-1"></i>Scan kartu member atau QR HP siswa</span>
                <button type="button" class="btn btn-xs btn-outline-light py-0 px-2" id="btnCloseScanner">Tutup Kamera</button>
              </div>
            </div>

            <!-- Header Checklist Siswa & Tombol Cepat Hadir Semua -->
            <div class="d-flex justify-content-between align-items-center mb-1">
              <span class="small text-muted" style="font-size: 0.75rem;">Daftar Siswa Rombel Ini:</span>
              <button type="button" class="btn btn-xs btn-outline-success py-0 px-2" id="btnHadirSemua" style="font-size: 0.72rem;">
                <i class="bi bi-check-all me-1"></i>Hadir Semua (Backup)
              </button>
            </div>

            <!-- Container List Siswa Per Kelas -->
            <div id="containerPresensi" class="p-2 border rounded bg-light" style="max-height: 280px; overflow-y: auto;">
              <div class="text-center py-4 text-muted small" id="pesanPilihKelas">
                <i class="bi bi-people d-block fs-3 opacity-50 mb-1"></i>
                Silakan pilih kelas bimbingan di atas untuk memuat daftar siswa.
              </div>

              <!-- Daftar Siswa Per Kelas (Hidden Templates) -->
              <?php foreach ($kelasList as $k):
                $kId = (int)$k['id'];
                $siswas = $siswaByKelas[$kId] ?? [];
              ?>
                <div class="list-siswa-kelas d-none" id="list_kelas_<?= $kId ?>" data-total="<?= count($siswas) ?>">
                  <?php if (empty($siswas)): ?>
                    <div class="text-center py-3 text-muted small">Belum ada siswa yang terdaftar di rombel kelas ini.</div>
                  <?php else: ?>
                    <?php foreach ($siswas as $idx => $sw): ?>
                      <div class="d-flex justify-content-between align-items-center py-2 px-2 border-bottom rounded row-siswa"
                           id="row_siswa_<?= (int)$sw['pelanggan_id'] ?>"
                           data-id="<?= (int)$sw['pelanggan_id'] ?>"
                           data-nama="<?= e($sw['nama_siswa']) ?>"
                           data-member="<?= e($sw['nomor_member']) ?>"
                           data-phone="<?= e($sw['no_telepon']) ?>">
                        <div class="small me-2 min-w-0">
                          <div class="fw-bold text-dark text-truncate">
                            <span class="status-indicator me-1" id="ind_<?= (int)$sw['pelanggan_id'] ?>"><i class="bi bi-circle text-muted"></i></span>
                            <?= ($idx + 1) ?>. <?= e($sw['nama_siswa']) ?>
                          </div>
                          <span class="text-muted font-monospace" style="font-size: 0.7rem;">
                            <?= e($sw['nomor_member'] ?: 'No Member -') ?>
                          </span>
                        </div>
                        <div class="btn-group btn-group-sm flex-shrink-0" role="group">
                          <input type="radio" class="btn-check chk-status chk-hadir"
                                 name="presensi[<?= (int)$sw['pelanggan_id'] ?>]"
                                 id="pr_h_<?= $kId ?>_<?= (int)$sw['pelanggan_id'] ?>"
                                 value="hadir">
                          <label class="btn btn-outline-success py-0 px-2" for="pr_h_<?= $kId ?>_<?= (int)$sw['pelanggan_id'] ?>" style="font-size: 0.72rem;">Hadir</label>

                          <input type="radio" class="btn-check chk-status"
                                 name="presensi[<?= (int)$sw['pelanggan_id'] ?>]"
                                 id="pr_i_<?= $kId ?>_<?= (int)$sw['pelanggan_id'] ?>"
                                 value="izin">
                          <label class="btn btn-outline-info py-0 px-2" for="pr_i_<?= $kId ?>_<?= (int)$sw['pelanggan_id'] ?>" style="font-size: 0.72rem;">Izin</label>

                          <input type="radio" class="btn-check chk-status"
                                 name="presensi[<?= (int)$sw['pelanggan_id'] ?>]"
                                 id="pr_s_<?= $kId ?>_<?= (int)$sw['pelanggan_id'] ?>"
                                 value="sakit">
                          <label class="btn btn-outline-warning py-0 px-2" for="pr_s_<?= $kId ?>_<?= (int)$sw['pelanggan_id'] ?>" style="font-size: 0.72rem;">Sakit</label>

                          <input type="radio" class="btn-check chk-status"
                                 name="presensi[<?= (int)$sw['pelanggan_id'] ?>]"
                                 id="pr_a_<?= $kId ?>_<?= (int)$sw['pelanggan_id'] ?>"
                                 value="alpa" checked>
                          <label class="btn btn-outline-danger py-0 px-2" for="pr_a_<?= $kId ?>_<?= (int)$sw['pelanggan_id'] ?>" style="font-size: 0.72rem;">Alpa</label>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- 3. Tanggal & Jam Sesi -->
          <div class="row g-2 mb-3">
            <div class="col-6">
              <label class="form-label fw-semibold small mb-1">Tanggal Sesi</label>
              <input type="date" name="tanggal" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-3">
              <label class="form-label fw-semibold small mb-1">Mulai</label>
              <input type="time" name="jam_mulai" class="form-control form-control-sm" value="<?= date('H:i') ?>" required>
            </div>
            <div class="col-3">
              <label class="form-label fw-semibold small mb-1">Selesai</label>
              <input type="time" name="jam_selesai" class="form-control form-control-sm" value="<?= date('H:i', strtotime('+90 minutes')) ?>" required>
            </div>
          </div>

          <!-- 4. Materi Pembahasan Pokok -->
          <div class="mb-3">
            <label class="form-label fw-bold small text-dark mb-1">
              <i class="bi bi-book-half text-primary me-1"></i>Materi &amp; Topik yang Diajarkan <span class="text-danger">*</span>
            </label>
            <input type="text" name="materi" class="form-control form-control-sm" placeholder="Contoh: Bab 4 Stoikiometri & Latihan 15 Soal UTBK" required>
          </div>

          <!-- 5. Catatan Kendala / Siswa -->
          <div class="mb-3">
            <label class="form-label fw-semibold small text-muted mb-1">Catatan Evaluasi / Perkembangan Kelas (Opsional)</label>
            <textarea name="catatan" rows="2" class="form-control form-control-sm" placeholder="Contoh: Siswa aktif berdiskusi. Perlu penguatan pada konsep rumus cepat."></textarea>
          </div>

          <button type="submit" class="btn btn-primary w-100 fw-bold touch-btn shadow-sm">
            <i class="bi bi-check2-circle fs-5 me-1"></i>Simpan Sesi &amp; Jurnal Kelas
          </button>
        </form>
      </div>
    </div>

    <!-- TAB 2: RIWAYAT JURNAL MENGAJAR -->
    <div class="tab-pane fade <?= $tabActive === 'jurnal' ? 'show active' : '' ?>" id="pane-jurnal">
      <div class="card p-3 bg-paper border" style="box-shadow: var(--shadow);">
        <h2 class="h6 fw-bold text-dark mb-3 d-flex align-items-center gap-2">
          <i class="bi bi-clock-history text-primary"></i>Riwayat Sesi Mengajar Kak <?= e($currentTentor['nama']) ?>
        </h2>

        <?php if (empty($jurnalList)): ?>
          <div class="text-center py-4 text-muted small">
            <i class="bi bi-journal-x fs-2 d-block mb-1 opacity-50"></i>
            Belum ada sesi jurnal mengajar yang dicatat.
          </div>
        <?php else: ?>
          <div class="list-group list-group-flush">
            <?php foreach ($jurnalList as $jm): ?>
              <div class="list-group-item px-0 py-3 border-bottom">
                <div class="d-flex justify-content-between align-items-start mb-1">
                  <div>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size: 0.7rem;">
                      <i class="bi bi-calendar-event me-1"></i><?= date('d M Y', strtotime($jm['tanggal'])) ?>
                    </span>
                    <?php if ($jm['jam_mulai']): ?>
                      <span class="text-muted small ms-1" style="font-size: 0.72rem;">
                        <?= substr($jm['jam_mulai'], 0, 5) ?> - <?= substr($jm['jam_selesai'], 0, 5) ?>
                      </span>
                    <?php endif; ?>
                  </div>
                  <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.7rem;">
                    <i class="bi bi-check-circle me-1"></i><?= (int)$jm['jml_siswa_hadir'] ?>/<?= (int)$jm['jml_siswa_total'] ?> Hadir
                  </span>
                </div>

                <div class="fw-bold text-dark mb-1" style="font-size: 0.9rem;">
                  <?= e($jm['materi']) ?>
                </div>

                <div class="small text-muted mb-1" style="font-size: 0.75rem;">
                  <i class="bi bi-people me-1"></i><?= e($jm['nama_kelas'] ?: 'Kelas Kelompok') ?>
                  <?php if ($jm['jenjang_kode']): ?>
                    (<?= e($jm['jenjang_kode']) ?>)
                  <?php endif; ?>
                </div>

                <?php if ($jm['catatan']): ?>
                  <div class="p-2 bg-light rounded text-secondary mt-2 small" style="font-size: 0.75rem;">
                    <i class="bi bi-chat-left-text me-1 text-primary"></i><?= nl2br(e($jm['catatan'])) ?>
                  </div>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- TAB 3: REKAP HONOR SAYA -->
    <div class="tab-pane fade <?= $tabActive === 'honor' ? 'show active' : '' ?>" id="pane-honor">
      <div class="card p-3 bg-paper border" style="box-shadow: var(--shadow);">
        <h2 class="h6 fw-bold text-dark mb-1 d-flex align-items-center gap-2">
          <i class="bi bi-wallet2 text-success"></i>Rekapitulasi Honor &amp; Slip Gaji
        </h2>
        <p class="small text-muted mb-3">Transparansi honorarium mengajar berdasarkan riil sesi jurnal yang tersimpan di sistem.</p>

        <div class="p-3 bg-light rounded border mb-3">
          <div class="d-flex justify-content-between align-items-center mb-1">
            <span class="small text-muted">Tarif Bimbingan Resmi</span>
            <span class="fw-bold text-dark">Rp <?= number_format((int)$currentTentor['tarif_per_sesi'], 0, ',', '.') ?> / sesi</span>
          </div>
          <div class="d-flex justify-content-between align-items-center mb-1">
            <span class="small text-muted">Total Sesi Bulan Ini (<?= date('F Y') ?>)</span>
            <span class="fw-bold text-primary"><?= $totalSesiBlnIni ?> Sesi</span>
          </div>
          <hr class="my-2">
          <div class="d-flex justify-content-between align-items-center">
            <span class="small fw-bold text-dark">Estimasi Berjalan</span>
            <span class="h6 fw-bold text-success mb-0">Rp <?= number_format($estimasiHonor, 0, ',', '.') ?></span>
          </div>
        </div>

        <h3 class="h6 fw-bold text-dark mb-2">Riwayat Slip Honor Resmi</h3>
        <?php if (empty($honorList)): ?>
          <div class="text-center py-4 text-muted small">
            <i class="bi bi-receipt fs-2 d-block mb-1 opacity-50"></i>
            Belum ada slip honor yang diterbitkan oleh admin bimbel.
          </div>
        <?php else: ?>
          <div class="list-group list-group-flush">
            <?php foreach ($honorList as $hn): ?>
              <div class="list-group-item px-0 py-3 border-bottom d-flex justify-content-between align-items-center">
                <div>
                  <div class="fw-bold text-dark small"><?= e($hn['kode_slip']) ?></div>
                  <div class="text-muted" style="font-size: 0.72rem;">
                    Periode <?= date('F Y', strtotime($hn['periode_bulan'] . '-01')) ?> &bull; <?= (int)$hn['total_sesi'] ?> Sesi
                  </div>
                  <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.68rem;">
                    <?= strtoupper($hn['status']) ?> &bull; <?= e($hn['metode_bayar']) ?>
                  </span>
                </div>
                <div class="text-end">
                  <div class="fw-bold text-success fs-6">
                    Rp <?= number_format((int)$hn['total_diterima'], 0, ',', '.') ?>
                  </div>
                  <a href="<?= e(url('tentor/slip.php?id=' . (int)$hn['id'])) ?>" target="_blank" class="btn btn-xs btn-outline-primary py-0 px-2 mt-1" style="font-size: 0.72rem;">
                    <i class="bi bi-printer me-1"></i>Lihat Slip
                  </a>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

  </div>

  <div class="text-center mt-4 small text-muted">
    &copy; <?= date('Y') ?> Bimbel Nalar Cendekia &bull; Sistem Akademik Terpadu
  </div>

  <!-- Modal Konfirmasi Keluar Portal Tentor (Custom Bubble Modal) -->
  <div class="modal fade" id="modalLogoutTentor" tabindex="-1" aria-labelledby="modalLogoutTentorJudul" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 380px;">
      <div class="modal-content border-0 shadow-lg text-center p-3" style="border-radius: 16px;">
        <div class="modal-body py-3">
          <div class="rounded-circle bg-danger-subtle text-danger d-inline-flex align-items-center justify-content-center mb-3" style="width: 60px; height: 60px; font-size: 1.75rem;">
            <i class="bi bi-box-arrow-right"></i>
          </div>
          <h5 class="fw-bold text-dark mb-2" id="modalLogoutTentorJudul">Konfirmasi Keluar</h5>
          <p class="small text-muted mb-0">Apakah Kak <strong><?= e($currentTentor['nama']) ?></strong> ingin mengakhiri sesi dan keluar dari Portal Tentor?</p>
        </div>
        <div class="d-flex gap-2 justify-content-center pt-2">
          <button type="button" class="btn btn-sm btn-outline-secondary px-3 py-2 fw-semibold" data-bs-dismiss="modal">
            Batal
          </button>
          <a href="<?= e(url('tentor/logout.php')) ?>" class="btn btn-sm btn-danger px-4 py-2 fw-semibold shadow-sm">
            <i class="bi bi-box-arrow-right me-1"></i>Ya, Keluar
          </a>
        </div>
      </div>
    </div>
  </div>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url('assets/js/autocomplete.js')) ?>"></script>
<!-- jsQR Library untuk pemindaian QR Code kamera -->
<script src="<?= e(url('assets/js/vendor/jsQR.js')) ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var selKelas = document.getElementById('selectKelas');
  var pesanPilih = document.getElementById('pesanPilihKelas');
  var btnHadir = document.getElementById('btnHadirSemua');
  var counterBadge = document.getElementById('counterHadirBadge');

  // Scanner Elements
  var btnToggleCam = document.getElementById('btnToggleCamera');
  var btnCamText   = document.getElementById('btnCameraText');
  var btnCloseCam  = document.getElementById('btnCloseScanner');
  var scanBox      = document.getElementById('scannerContainer');
  var video        = document.getElementById('videoScanner');
  var canvas       = document.getElementById('scannerCanvas');
  var ctx          = canvas.getContext('2d', { willReadFrequently: true });
  var feedback     = document.getElementById('scannerFeedback');

  var stream = null;
  var scanning = false;
  var lastCode = '';
  var lastScanTime = 0;

  // Sound Synthesizer BEEP (Web Audio API)
  function playBeep(success) {
    try {
      var actx = new (window.AudioContext || window.webkitAudioContext)();
      var osc = actx.createOscillator();
      var gain = actx.createGain();
      osc.type = success ? 'sine' : 'sawtooth';
      osc.frequency.setValueAtTime(success ? 880 : 330, actx.currentTime);
      gain.gain.setValueAtTime(0.18, actx.currentTime);
      gain.gain.exponentialRampToValueAtTime(0.001, actx.currentTime + (success ? 0.18 : 0.3));
      osc.connect(gain);
      gain.connect(actx.destination);
      osc.start();
      osc.stop(actx.currentTime + (success ? 0.18 : 0.3));
    } catch (e) {}
  }

  // Update Tampilan Rombel Siswa
  function updateKelasView() {
    var kId = selKelas.value;
    document.querySelectorAll('.list-siswa-kelas').forEach(function (el) {
      el.classList.add('d-none');
    });

    if (kId) {
      pesanPilih.classList.add('d-none');
      var target = document.getElementById('list_kelas_' + kId);
      if (target) {
        target.classList.remove('d-none');
        updateCounter();
      }
    } else {
      pesanPilih.classList.remove('d-none');
      counterBadge.textContent = '0 Siswa Hadir';
    }
  }

  // Hitung jumlah hadir
  function updateCounter() {
    var kId = selKelas.value;
    if (!kId) return;
    var target = document.getElementById('list_kelas_' + kId);
    if (!target) return;

    var total = target.querySelectorAll('.row-siswa').length;
    var hadir = 0;
    target.querySelectorAll('.chk-hadir:checked').forEach(function () {
      hadir++;
    });
    counterBadge.textContent = hadir + ' / ' + total + ' Hadir';

    // Update indicator dot
    target.querySelectorAll('.row-siswa').forEach(function (row) {
      var pId = row.getAttribute('data-id');
      var ind = document.getElementById('ind_' + pId);
      var rHadir = row.querySelector('.chk-hadir');
      if (ind && rHadir) {
        if (rHadir.checked) {
          ind.innerHTML = '<i class="bi bi-check-circle-fill text-success"></i>';
        } else {
          ind.innerHTML = '<i class="bi bi-circle text-muted"></i>';
        }
      }
    });
  }

  selKelas.addEventListener('change', updateKelasView);

  // Auto-select jika cuma ada 1 pilihan
  if (selKelas.options.length === 2) {
    selKelas.selectedIndex = 1;
    updateKelasView();
  }

  // Listen radio change untuk update counter
  document.addEventListener('change', function (e) {
    if (e.target.classList.contains('chk-status')) {
      updateCounter();
    }
  });

  // Tombol Hadir Semua (Backup)
  btnHadir.addEventListener('click', function () {
    var kId = selKelas.value;
    if (!kId) {
      alert('Pilih kelas terlebih dahulu.');
      return;
    }
    var target = document.getElementById('list_kelas_' + kId);
    if (target) {
      target.querySelectorAll('.chk-hadir').forEach(function (radio) {
        radio.checked = true;
      });
      updateCounter();
    }
  });

  // -------------------------------------------------------------
  // LOGIKA SCANNER KAMERA QR TENTOR
  // -------------------------------------------------------------
  function showFeedback(text, isSuccess) {
    feedback.textContent = text;
    feedback.className = 'scanner-alert alert ' + (isSuccess ? 'alert-success' : 'alert-warning') + ' text-center shadow-sm';
    feedback.classList.remove('d-none');
    setTimeout(function () {
      feedback.classList.add('d-none');
    }, 2800);
  }

  function startScanner() {
    if (!selKelas.value) {
      alert('Pilih rombel kelas terlebih dahulu sebelum menyalakan scanner.');
      selKelas.focus();
      return;
    }

    scanBox.classList.remove('d-none');
    btnCamText.textContent = 'Kamera Aktif (Memindai...)';
    btnToggleCam.classList.replace('btn-outline-primary', 'btn-primary');

    navigator.mediaDevices.getUserMedia({
      video: { facingMode: { ideal: 'environment' } }
    }).then(function (s) {
      stream = s;
      video.srcObject = s;
      video.setAttribute('playsinline', true);
      video.play();
      scanning = true;
      requestAnimationFrame(scanLoop);
    }).catch(function (err) {
      alert('Tidak dapat mengakses kamera: ' + err.message + '. Pastikan izin kamera aktif pada browser HP Anda.');
      stopScanner();
    });
  }

  function stopScanner() {
    scanning = false;
    if (stream) {
      stream.getTracks().forEach(function (track) { track.stop(); });
      stream = null;
    }
    scanBox.classList.add('d-none');
    btnCamText.textContent = 'Buka Kamera Scan QR Siswa';
    btnToggleCam.classList.replace('btn-primary', 'btn-outline-primary');
  }

  function scanLoop() {
    if (!scanning) return;

    if (video.readyState === video.HAVE_ENOUGH_DATA) {
      canvas.width = video.videoWidth;
      canvas.height = video.videoHeight;
      ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
      var img = ctx.getImageData(0, 0, canvas.width, canvas.height);
      var code = jsQR(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' });

      var now = Date.now();
      if (code && code.data && (code.data !== lastCode || (now - lastScanTime) > 3000)) {
        lastCode = code.data;
        lastScanTime = now;
        processQRCode(code.data.trim());
      }
    }
    requestAnimationFrame(scanLoop);
  }

  function processQRCode(qrData) {
    var kId = selKelas.value;
    if (!kId) return;

    var targetContainer = document.getElementById('list_kelas_' + kId);
    if (!targetContainer) return;

    // Cari siswa berdasarkan nomor_member atau no_telepon atau nama
    var rows = targetContainer.querySelectorAll('.row-siswa');
    var found = false;

    rows.forEach(function (row) {
      var memberNum = (row.getAttribute('data-member') || '').trim();
      var phoneNum  = (row.getAttribute('data-phone') || '').trim();
      var namaSiswa = row.getAttribute('data-nama') || '';

      if (qrData === memberNum || (phoneNum && qrData === phoneNum) || qrData.indexOf(memberNum) !== -1) {
        found = true;
        var rHadir = row.querySelector('.chk-hadir');
        if (rHadir) {
          rHadir.checked = true;
          playBeep(true);
          showFeedback('✅ ' + namaSiswa + ' (' + memberNum + ') Tercatat Hadir!', true);

          // Efek visual glow
          row.classList.add('scan-highlight');
          setTimeout(function () { row.classList.remove('scan-highlight'); }, 1200);

          // Scroll ke baris siswa
          row.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
          updateCounter();
        }
      }
    });

    if (!found) {
      playBeep(false);
      showFeedback('⚠️ Kartu terdeteksi [' + qrData + '] bukan siswa kelas ini!', false);
    }
  }

  btnToggleCam.addEventListener('click', function () {
    if (scanning) {
      stopScanner();
    } else {
      startScanner();
    }
  });

  btnCloseCam.addEventListener('click', stopScanner);

});

// Toggle Dark / Light Theme
(function () {
  var btn = document.getElementById('themeToggle');
  function updateIcon() {
    if (!btn) return;
    var dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
    btn.innerHTML = dark ? '<i class="bi bi-sun"></i>' : '<i class="bi bi-moon-stars"></i>';
  }
  updateIcon();
  if (btn) {
    btn.addEventListener('click', function () {
      var cur = document.documentElement.getAttribute('data-bs-theme');
      var next = cur === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-bs-theme', next);
      try { localStorage.setItem('nc-theme', next); } catch (e) {}
      updateIcon();
    });
  }
})();
</script>
</body>
</html>
