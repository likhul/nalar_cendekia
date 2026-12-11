<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/crm_queries.php';
require_once __DIR__ . '/../includes/poin_functions.php';

$pdo = db();
$hitung = static fn(string $sql): int => (int) $pdo->query($sql)->fetchColumn();

/* ---- Statistik Utama ---- */
$totalSiswa    = $hitung('SELECT COUNT(*) FROM pelanggan');
$siswaAktif    = $hitung("SELECT COUNT(*) FROM pelanggan WHERE status = 'aktif'");
$siswaNonaktif = $hitung("SELECT COUNT(*) FROM pelanggan WHERE status = 'tidak_aktif'");
$totalProspek  = $hitung('SELECT COUNT(*) FROM calon_pelanggan');
$calonProses   = $hitung("SELECT COUNT(*) FROM calon_pelanggan WHERE status NOT IN ('Berhasil Mendaftar','Tidak Melanjutkan')");
$totalMember   = $hitung('SELECT COUNT(*) FROM membership');
$memberAktif   = $hitung("SELECT COUNT(*) FROM membership WHERE status = 'aktif'");
$totalPoin     = $hitung('SELECT COALESCE(SUM(jumlah), 0) FROM poin WHERE jumlah > 0');
$berisiko      = siswa_berisiko();
$jmlBerisiko   = count($berisiko);

$level = $pdo->query(
    "SELECT l.nama_level, COUNT(m.id) AS jumlah
       FROM level_member l
       LEFT JOIN membership m ON m.level_id = l.id AND m.status = 'aktif'
      GROUP BY l.id, l.nama_level, l.min_poin
      ORDER BY l.min_poin"
)->fetchAll(PDO::FETCH_KEY_PAIR);

$diskon = $pdo->query('SELECT nama_level, diskon_persen FROM level_member')->fetchAll(PDO::FETCH_KEY_PAIR);

/* ---- Grafik pendaftaran 6 bulan terakhir ---- */
$namaBulan = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$ym = [];
for ($i = 5; $i >= 0; $i--) {
    $ym[] = date('Y-m', strtotime("first day of -$i months"));
}
$awal = $ym[0] . '-01';

$q = $pdo->prepare("SELECT DATE_FORMAT(tanggal_daftar, '%Y-%m') AS ym, COUNT(*) FROM pelanggan WHERE tanggal_daftar >= ? GROUP BY ym");
$q->execute([$awal]);
$siswaPerBulan = $q->fetchAll(PDO::FETCH_KEY_PAIR);

$q = $pdo->prepare("SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) FROM calon_pelanggan WHERE created_at >= ? GROUP BY ym");
$q->execute([$awal]);
$calonPerBulan = $q->fetchAll(PDO::FETCH_KEY_PAIR);

$dashData = [
    'bulan' => array_map(static fn($v) => $namaBulan[(int) substr($v, 5, 2)] . ' ' . substr($v, 2, 2), $ym),
    'siswa' => array_map(static fn($v) => (int) ($siswaPerBulan[$v] ?? 0), $ym),
    'calon' => array_map(static fn($v) => (int) ($calonPerBulan[$v] ?? 0), $ym),
    'level' => ['labels' => array_keys($level), 'data' => array_map('intval', array_values($level))],
];

/* ---- Ringkasan presensi dan pembayaran bulan berjalan ---- */
$ps = $pdo->query("SELECT status, COUNT(*) FROM presensi WHERE tanggal >= DATE_FORMAT(CURDATE(), '%Y-%m-01') GROUP BY status")
          ->fetchAll(PDO::FETCH_KEY_PAIR);
$hadir = (int) ($ps['hadir'] ?? 0);
$totalPresensi = array_sum(array_map('intval', $ps));
$persenHadir = $totalPresensi > 0 ? (int) round($hadir / $totalPresensi * 100) : 0;

$by = $pdo->query(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(status = 'lunas'), 0) AS lunas,
            COALESCE(SUM(status = 'belum_bayar'), 0) AS belum,
            COALESCE(SUM(status = 'lunas' AND tanggal_bayar > jatuh_tempo), 0) AS lunas_telat,
            COALESCE(SUM(status = 'belum_bayar' AND jatuh_tempo < CURDATE()), 0) AS lewat_tempo,
            COALESCE(SUM(CASE WHEN status = 'lunas' THEN jumlah_bayar END), 0) AS terkumpul
       FROM pembayaran WHERE periode = DATE_FORMAT(CURDATE(), '%Y-%m-01')"
)->fetch();

/* ---- Aktivitas terbaru ---- */
$aktivitas = $pdo->query(
    "SELECT * FROM (
        SELECT 'presensi' AS jenis, pr.created_at AS waktu,
               CONCAT(p.nama_siswa, ' tercatat ', pr.status, ' pada presensi') COLLATE utf8mb4_general_ci AS teks
          FROM presensi pr JOIN pelanggan p ON p.id = pr.pelanggan_id
        UNION ALL
        SELECT 'pembayaran', b.updated_at,
               CONCAT(p.nama_siswa, ' membayar tagihan SPP ', DATE_FORMAT(b.periode, '%m/%Y')) COLLATE utf8mb4_general_ci
          FROM pembayaran b JOIN pelanggan p ON p.id = b.pelanggan_id WHERE b.status = 'lunas'
        UNION ALL
        SELECT 'calon', c.created_at, CONCAT('Prospek baru: ', c.nama_siswa, ' (', c.sumber, ')') COLLATE utf8mb4_general_ci
          FROM calon_pelanggan c
        UNION ALL
        SELECT 'keluhan', k.created_at, CONCAT('Keluhan ', k.kategori, ' dari ', p.nama_siswa) COLLATE utf8mb4_general_ci
          FROM keluhan k JOIN pelanggan p ON p.id = k.pelanggan_id
        UNION ALL
        SELECT 'interaksi', i.tanggal, CONCAT(i.jenis, ': ', COALESCE(p.nama_siswa, c.nama_siswa)) COLLATE utf8mb4_general_ci
          FROM interaksi i
          LEFT JOIN pelanggan p ON p.id = i.pelanggan_id
          LEFT JOIN calon_pelanggan c ON c.id = i.calon_id
        UNION ALL
        SELECT 'jurnal', jm.dibuat_pada, CONCAT('Sesi: ', jm.materi COLLATE utf8mb4_general_ci, ' oleh ', COALESCE(t.nama COLLATE utf8mb4_general_ci, 'Tentor'))
          FROM jurnal_mengajar jm
          LEFT JOIN tentor t ON t.id = jm.tentor_id
     ) a ORDER BY waktu DESC LIMIT 7"
)->fetchAll();

$ikon = [
    'presensi'   => 'bi-calendar-check',
    'pembayaran' => 'bi-cash-coin',
    'calon'      => 'bi-person-plus',
    'keluhan'    => 'bi-exclamation-circle',
    'interaksi'  => 'bi-chat-dots',
    'jurnal'     => 'bi-journal-check',
];

$pageTitle  = 'Dashboard';
$activeMenu = 'dashboard';
$extraCss   = ['assets/css/dashboard.css'];
$extraJs    = ['https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js', 'assets/js/dashboard.js'];
require __DIR__ . '/../includes/header.php';
?>

<!-- Header & Quick Actions -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div class="page-head mb-0">
    <h1 class="h4 fw-bold mb-1">Dashboard Operasional</h1>
    <p class="text-muted small mb-0">Ringkasan siswa, performa pendaftaran, absensi, dan keuangan per <?= e(tanggal_id(date('Y-m-d'))) ?>.</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1" href="<?= e(url('pelanggan/tambah.php')) ?>">
      <i class="bi bi-person-plus"></i> Siswa Baru
    </a>
    <a class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" href="<?= e(url('aktivitas/presensi.php')) ?>">
      <i class="bi bi-calendar-check"></i> Presensi Hari Ini
    </a>
  </div>
</div>

<!-- Executive Top-Line KPI (Domain-Structured 4 Core Metrics) -->
<section class="stat-grid-4" aria-label="Ringkasan Utama Bisnis">
  <!-- 1. Siswa Aktif -->
  <a href="<?= e(url('pelanggan/index.php?status=aktif')) ?>" class="metric-card">
    <div class="metric-header">
      <span class="metric-title">Siswa Aktif</span>
      <span class="metric-icon icon-green"><i class="bi bi-people-fill"></i></span>
    </div>
    <div class="metric-body">
      <span class="metric-value"><?= $siswaAktif ?></span>
      <div class="metric-sub">
        <span>Dari <?= $totalSiswa ?> total terdaftar</span>
        <span class="pill good"><?= $totalSiswa > 0 ? round(($siswaAktif / $totalSiswa) * 100) : 0 ?>% Aktif</span>
      </div>
    </div>
  </a>

  <!-- 2. Pipeline Prospek -->
  <a href="<?= e(url('calon_pelanggan/index.php')) ?>" class="metric-card">
    <div class="metric-header">
      <span class="metric-title">Pipeline Calon Siswa</span>
      <span class="metric-icon"><i class="bi bi-funnel-fill"></i></span>
    </div>
    <div class="metric-body">
      <span class="metric-value"><?= $calonProses ?></span>
      <div class="metric-sub">
        <span><?= $totalProspek ?> total calon siswa</span>
        <span class="pill info">Dalam Proses</span>
      </div>
    </div>
  </a>

  <!-- 3. SPP Terkumpul Bulan Ini -->
  <a href="<?= e(url('aktivitas/pembayaran.php')) ?>" class="metric-card">
    <div class="metric-header">
      <span class="metric-title">SPP Bulan Berjalan</span>
      <span class="metric-icon icon-amber"><i class="bi bi-wallet2"></i></span>
    </div>
    <div class="metric-body">
      <span class="metric-value" style="font-size: 1.4rem;"><?= e(rupiah($by['terkumpul'])) ?></span>
      <div class="metric-sub">
        <span><?= (int)$by['lunas'] ?> Lunas &middot; <?= (int)$by['belum'] ?> Belum</span>
        <?php if ((int)$by['lewat_tempo'] > 0): ?>
          <span class="pill bad"><?= (int)$by['lewat_tempo'] ?> Telat</span>
        <?php else: ?>
          <span class="pill good">Lancar</span>
        <?php endif; ?>
      </div>
    </div>
  </a>

  <!-- 4. Siswa Berisiko Churn -->
  <a href="<?= e(url('retensi/index.php')) ?>" class="metric-card">
    <div class="metric-header">
      <span class="metric-title">Perlu Perhatian</span>
      <span class="metric-icon <?= $jmlBerisiko > 0 ? 'icon-red' : 'icon-green' ?>"><i class="bi bi-shield-exclamation"></i></span>
    </div>
    <div class="metric-body">
      <span class="metric-value <?= $jmlBerisiko > 0 ? 'text-danger' : 'text-success' ?>"><?= $jmlBerisiko ?></span>
      <div class="metric-sub">
        <span>Siswa indikasi churn</span>
        <span class="pill <?= $jmlBerisiko > 0 ? 'bad' : 'good' ?>"><?= $jmlBerisiko > 0 ? 'Tindak Lanjut' : 'Kondisi Baik' ?></span>
      </div>
    </div>
  </a>
</section>

<!-- Row 2: Charts & Membership Intelligence -->
<section class="row g-3 mb-4">
  <div class="col-lg-8">
    <div class="card h-100">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-1">
          <h2 class="h6 fw-bold mb-0">Tren Pertumbuhan Siswa &amp; Calon (6 Bulan Terakhir)</h2>
          <span class="badge bg-secondary-subtle text-secondary small">Akumulasi Bulanan</span>
        </div>
        <p class="small text-muted mb-3">Perbandingan jumlah pendaftaran resmi siswa vs prospek calon siswa baru masuk.</p>
        <div class="chart-box">
          <canvas id="chartDaftar" aria-label="Grafik pendaftaran"></canvas>
        </div>
      </div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-1">
          <h2 class="h6 fw-bold mb-0">Loyalitas Nalar Poin</h2>
          <a class="small text-primary fw-semibold text-decoration-none" href="<?= e(url('poin/index.php')) ?>">Kelola Poin</a>
        </div>
        <p class="small text-muted mb-3"><?= $memberAktif ?> member aktif dari <?= $totalMember ?> terdaftar.</p>

        <!-- Level Distribution List -->
        <div class="level-list mb-3">
          <div class="level-row bronze">
            <span class="level-badge"><i class="bi bi-award-fill text-warning"></i> Bronze</span>
            <span class="text-muted small">Diskon <?= format_persen($diskon['Bronze'] ?? 0) ?>%</span>
            <span class="fw-bold"><?= (int)($level['Bronze'] ?? 0) ?> Siswa</span>
          </div>
          <div class="level-row silver">
            <span class="level-badge"><i class="bi bi-award-fill text-secondary"></i> Silver</span>
            <span class="text-muted small">Diskon <?= format_persen($diskon['Silver'] ?? 0) ?>%</span>
            <span class="fw-bold"><?= (int)($level['Silver'] ?? 0) ?> Siswa</span>
          </div>
          <div class="level-row gold">
            <span class="level-badge"><i class="bi bi-award-fill text-warning"></i> Gold</span>
            <span class="text-muted small">Diskon <?= format_persen($diskon['Gold'] ?? 0) ?>%</span>
            <span class="fw-bold"><?= (int)($level['Gold'] ?? 0) ?> Siswa</span>
          </div>
        </div>

        <div class="p-2 bg-light rounded text-center small text-muted">
          Total poin aktif beredar: <b class="text-dark"><?= number_format($totalPoin, 0, ',', '.') ?> Poin</b>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Row 3: Follow-Up Action & Activity Timeline -->
<section class="row g-3 mb-4">
  <!-- Follow Up List -->
  <div class="col-lg-7">
    <div class="card h-100">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <div>
            <h2 class="h6 fw-bold mb-0">Perlu Tindak Lanjut Segera</h2>
            <p class="small text-muted mb-0">Siswa dengan risiko berhenti (absen beruntun / SPP tertunda).</p>
          </div>
          <?php if (is_file(ROOT_PATH . '/retensi/index.php')): ?>
            <a class="btn btn-xs btn-outline-primary" href="<?= e(url('retensi/index.php')) ?>">Lihat Semua</a>
          <?php endif; ?>
        </div>

        <?php if (!$berisiko): ?>
          <div class="empty-state py-4"><i class="bi bi-check2-circle text-success mb-2"></i>Semua siswa dalam kondisi aktif dan lancar.</div>
        <?php else: ?>
          <div class="table-wrap">
            <table class="table table-pro align-middle mb-0">
              <thead>
                <tr>
                  <th>Siswa</th>
                  <th>Alasan Risiko</th>
                  <th class="text-end">Kontak Orang Tua</th>
                </tr>
              </thead>
              <tbody>
              <?php foreach (array_slice($berisiko, 0, 5) as $s): ?>
                <tr>
                  <td>
                    <div class="d-flex align-items-center gap-2">
                      <span class="avatar-circle"><?= e(mb_strtoupper(mb_substr($s['nama_siswa'], 0, 2))) ?></span>
                      <div>
                        <a class="fw-bold text-decoration-none text-dark hover-primary" href="<?= e(url('pelanggan/detail.php?id=' . (int) $s['id'])) ?>">
                          <?= e($s['nama_siswa']) ?>
                        </a>
                        <div class="small text-muted"><?= e($s['jenjang']) ?></div>
                      </div>
                    </div>
                  </td>
                  <td>
                    <?php foreach ($s['alasan'] as $a): ?>
                      <span class="pill bad me-1 mb-1"><?= e($a) ?></span>
                    <?php endforeach; ?>
                  </td>
                  <td class="text-end text-nowrap">
                    <div class="small fw-semibold"><?= e($s['nama_wali']) ?></div>
                    <a class="btn btn-xs btn-outline-success mt-1 d-inline-flex align-items-center gap-1" href="<?= e(wa_link_pesan($s['no_telepon'], "Halo Ayah/Bunda " . ($s['nama_wali'] ?: 'Wali Murid') . " 👋✨\nSalam hangat dari Bimbel Nalar Cendekia terkait ananda *" . $s['nama_siswa'] . "*. Apakah ada kendala belajar yang bisa kami bantu? 😊📚")) ?>" target="_blank" rel="noopener noreferrer">
                      <i class="bi bi-whatsapp"></i> Chat WA
                    </a>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php if ($jmlBerisiko > 5): ?>
            <p class="small text-muted mt-2 mb-0">dan <?= $jmlBerisiko - 5 ?> siswa lainnya pada daftar retensi.</p>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Activity Timeline -->
  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-body">
        <h2 class="h6 fw-bold mb-1">Aktivitas Terkini</h2>
        <p class="small text-muted mb-3">Catatan interaksi, pembayaran SPP, dan absensi terbaru.</p>

        <?php if (!$aktivitas): ?>
          <div class="empty-state py-4"><i class="bi bi-clock-history mb-2"></i>Belum ada aktivitas tercatat.</div>
        <?php else: ?>
          <ul class="activity-list">
            <?php foreach ($aktivitas as $a): ?>
              <li>
                <span class="act-icon"><i class="bi <?= e($ikon[$a['jenis']] ?? 'bi-dot') ?>"></i></span>
                <div class="act-content">
                  <div class="act-text"><?= e($a['teks']) ?></div>
                  <div class="act-time"><?= e(tanggal_id($a['waktu'], true)) ?></div>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<!-- Row 4: Monthly Operational Summary (Presensi & Pembayaran) -->
<section class="row g-3">
  <!-- Presensi Summary -->
  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-1">
          <h2 class="h6 fw-bold mb-0">Presensi Bulan Berjalan</h2>
          <a class="small text-primary fw-semibold text-decoration-none" href="<?= e(url('aktivitas/presensi.php')) ?>">Detail Presensi</a>
        </div>
        <div class="d-flex align-items-baseline gap-2 mt-2">
          <b class="big-num"><?= $persenHadir ?>%</b>
          <span class="text-muted small">tingkat kehadiran siswa (<?= $totalPresensi ?> sesi tercatat)</span>
        </div>
        <div class="progress my-3" role="progressbar" aria-valuenow="<?= $persenHadir ?>" aria-valuemin="0" aria-valuemax="100">
          <div class="progress-bar <?= $persenHadir >= 80 ? 'bg-success' : 'bg-primary' ?>" style="width:<?= $persenHadir ?>%"></div>
        </div>
        <div class="mini-grid">
          <div><b><?= $hadir ?></b><span>Hadir</span></div>
          <div><b><?= (int) ($ps['izin'] ?? 0) ?></b><span>Izin</span></div>
          <div><b><?= (int) ($ps['sakit'] ?? 0) ?></b><span>Sakit</span></div>
          <div><b><?= (int) ($ps['alpa'] ?? 0) ?></b><span>Alpa</span></div>
        </div>
      </div>
    </div>
  </div>

  <!-- Pembayaran Summary -->
  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-1">
          <h2 class="h6 fw-bold mb-0">Pembayaran SPP Bulan Berjalan</h2>
          <a class="small text-primary fw-semibold text-decoration-none" href="<?= e(url('aktivitas/pembayaran.php')) ?>">Detail Tagihan</a>
        </div>
        <div class="d-flex align-items-baseline gap-2 mt-2">
          <b class="big-num text-success"><?= e(rupiah($by['terkumpul'])) ?></b>
          <span class="text-muted small">total dana SPP terkumpul</span>
        </div>
        <div class="mini-grid mt-3">
          <div><b class="text-success"><?= (int) $by['lunas'] ?></b><span>Lunas</span></div>
          <div><b class="text-warning-emphasis"><?= (int) $by['belum'] ?></b><span>Belum Bayar</span></div>
          <div><b class="text-info-emphasis"><?= (int) $by['lunas_telat'] ?></b><span>Lunas Telat</span></div>
          <div><b class="text-danger"><?= (int) $by['lewat_tempo'] ?></b><span>Lewat Tempo</span></div>
        </div>
      </div>
    </div>
  </div>
</section>

<script type="application/json" id="dashData"><?= json_encode($dashData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
