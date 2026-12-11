<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/crm_queries.php';
require_once __DIR__ . '/../includes/poin_functions.php';

$pdo = db();

/* ── Filter tanggal ── */
$bulanIni  = date('Y-m');
$tahunIni  = (int) date('Y');
$namaBulan = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];

$filterBulan = input('bulan', $bulanIni);           // format Y-m
$filterTahun = (int) input('tahun', (string) $tahunIni);
$tab         = input('tab', 'keuangan');

// Validasi filter
if (!preg_match('/^\d{4}-\d{2}$/', $filterBulan)) $filterBulan = $bulanIni;
if ($filterTahun < 2020 || $filterTahun > 2050)    $filterTahun = $tahunIni;

$periodeAwal = $filterBulan . '-01';
$periodeTeks = $namaBulan[(int) substr($filterBulan, 5, 2)] . ' ' . substr($filterBulan, 0, 4);

/* ══════════════════════════════════════════════
   LAPORAN KEUANGAN (tab=keuangan)
══════════════════════════════════════════════ */
// Ringkasan bulan dipilih
$keu = $pdo->prepare("
    SELECT
        COUNT(*)                                                               AS total_tagihan,
        COALESCE(SUM(status = 'lunas'), 0)                                     AS lunas,
        COALESCE(SUM(status = 'belum_bayar'), 0)                               AS belum_bayar,
        COALESCE(SUM(CASE WHEN status = 'lunas' THEN jumlah_bayar END), 0)     AS terkumpul,
        COALESCE(SUM(CASE WHEN status = 'belum_bayar' THEN jumlah_tagihan END),0) AS piutang,
        COALESCE(SUM(diskon_persen > 0 AND status = 'lunas'), 0)               AS pakai_diskon,
        COALESCE(SUM(CASE WHEN status='lunas' AND diskon_persen > 0 THEN (jumlah_tagihan - jumlah_bayar) END),0) AS total_diskon,
        COALESCE(SUM(status = 'lunas' AND tanggal_bayar <= jatuh_tempo), 0)    AS bayar_tepat,
        COALESCE(SUM(status = 'lunas' AND tanggal_bayar  > jatuh_tempo), 0)    AS bayar_telat,
        COALESCE(SUM(status = 'belum_bayar' AND jatuh_tempo < CURDATE()), 0)   AS lewat_tempo
    FROM pembayaran WHERE periode = ?
");
$keu->execute([$periodeAwal]);
$keuData = $keu->fetch();

// Pembayaran per program bulan dipilih
$keuProgram = $pdo->prepare("
    SELECT COALESCE(pb.nama_paket, 'Bimbel Reguler') AS nama_program, COALESCE(pb.jenjang, p.jenjang) AS jenjang,
           COUNT(py.id) AS total,
           SUM(py.status = 'lunas') AS lunas,
           COALESCE(SUM(CASE WHEN py.status='lunas' THEN py.jumlah_bayar END),0) AS terkumpul
    FROM pembayaran py
    JOIN pelanggan p  ON p.id  = py.pelanggan_id
    LEFT JOIN paket_bimbel pb ON pb.id = p.program_id
    WHERE py.periode = ?
    GROUP BY pb.id, pb.nama_paket, pb.jenjang, p.jenjang
    ORDER BY terkumpul DESC
");
$keuProgram->execute([$periodeAwal]);
$keuProgramData = $keuProgram->fetchAll();

// Tren pendapatan 12 bulan terakhir
$tren12 = [];
for ($i = 11; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("first day of -$i months"));
    $tren12[] = $ym;
}
$awal12 = $tren12[0] . '-01';
$qTren = $pdo->prepare("SELECT DATE_FORMAT(periode,'%Y-%m') AS ym, SUM(jumlah_bayar) AS total FROM pembayaran WHERE status='lunas' AND periode >= ? GROUP BY ym");
$qTren->execute([$awal12]);
$trenRaw = $qTren->fetchAll(PDO::FETCH_KEY_PAIR);
$trenLabels  = array_map(fn($v) => $namaBulan[(int)substr($v,5,2)] . ' ' . substr($v,2,2), $tren12);
$trenValues  = array_map(fn($v) => (float)($trenRaw[$v] ?? 0), $tren12);

// Rincian pembayaran bulan dipilih
$rincianBayar = $pdo->prepare("
    SELECT p.nama_siswa, p.jenjang, COALESCE(pb.nama_paket, 'Bimbel Reguler') AS nama_program, py.jumlah_tagihan,
           py.diskon_persen, py.jumlah_bayar, py.status, py.metode,
           py.tanggal_bayar, py.jatuh_tempo
    FROM pembayaran py
    JOIN pelanggan p ON p.id = py.pelanggan_id
    LEFT JOIN paket_bimbel pb ON pb.id = p.program_id
    WHERE py.periode = ?
    ORDER BY py.status ASC, py.jatuh_tempo ASC, p.nama_siswa ASC
");
$rincianBayar->execute([$periodeAwal]);
$rincianBayarData = $rincianBayar->fetchAll();

/* ══════════════════════════════════════════════
   LAPORAN PRESENSI (tab=presensi)
══════════════════════════════════════════════ */
$presRing = $pdo->prepare("
    SELECT
        COUNT(*)                                   AS total_catatan,
        COALESCE(SUM(status='hadir'),0)            AS hadir,
        COALESCE(SUM(status='izin'),0)             AS izin,
        COALESCE(SUM(status='sakit'),0)            AS sakit,
        COALESCE(SUM(status='alpa'),0)             AS alpa,
        COALESCE(SUM(metode='scan'),0)             AS via_scan
    FROM presensi WHERE tanggal >= ? AND tanggal < DATE_ADD(?, INTERVAL 1 MONTH)
");
$presRing->execute([$periodeAwal, $periodeAwal]);
$presData = $presRing->fetch();

// Kehadiran per siswa bulan dipilih
$presPerSiswa = $pdo->prepare("
    SELECT p.nama_siswa, p.jenjang, COALESCE(pb.nama_paket, 'Bimbel Reguler') AS nama_program,
           SUM(pr.status='hadir') AS hadir,
           SUM(pr.status='izin')  AS izin,
           SUM(pr.status='sakit') AS sakit,
           SUM(pr.status='alpa')  AS alpa,
           COUNT(pr.id)           AS total
    FROM presensi pr
    JOIN pelanggan p ON p.id = pr.pelanggan_id
    LEFT JOIN paket_bimbel pb ON pb.id = p.program_id
    WHERE pr.tanggal >= ? AND pr.tanggal < DATE_ADD(?, INTERVAL 1 MONTH)
    GROUP BY p.id, p.nama_siswa, p.jenjang, pb.nama_paket
    ORDER BY hadir DESC, p.nama_siswa
");
$presPerSiswa->execute([$periodeAwal, $periodeAwal]);
$presPerSiswaData = $presPerSiswa->fetchAll();

// Tren kehadiran 6 bulan
$tren6 = [];
for ($i = 5; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("first day of -$i months"));
    $tren6[] = $ym;
}
$awal6 = $tren6[0] . '-01';
$qPres6 = $pdo->prepare("SELECT DATE_FORMAT(tanggal,'%Y-%m') AS ym, status, COUNT(*) AS n FROM presensi WHERE tanggal >= ? GROUP BY ym, status");
$qPres6->execute([$awal6]);
$pres6Raw = [];
foreach ($qPres6->fetchAll() as $r) { $pres6Raw[$r['ym']][$r['status']] = (int)$r['n']; }
$presLabels6  = array_map(fn($v) => $namaBulan[(int)substr($v,5,2)] . ' ' . substr($v,2,2), $tren6);
$presHadir6   = array_map(fn($v) => (int)($pres6Raw[$v]['hadir'] ?? 0), $tren6);
$presAlpa6    = array_map(fn($v) => (int)($pres6Raw[$v]['alpa']  ?? 0), $tren6);

/* ══════════════════════════════════════════════
   LAPORAN MEMBERSHIP & POIN (tab=membership)
══════════════════════════════════════════════ */
$memRing = $pdo->query("
    SELECT
        COUNT(*)                                              AS total_member,
        SUM(m.status='aktif')                                AS aktif,
        SUM(m.status='nonaktif')                             AS nonaktif,
        COALESCE(SUM(m.saldo_poin),0)                        AS total_saldo,
        COALESCE(SUM(m.total_diperoleh),0)                   AS total_diperoleh
    FROM membership m
")->fetch();

$memLevel = $pdo->query("
    SELECT lm.nama_level, lm.min_poin, lm.diskon_persen,
           COUNT(m.id) AS total,
           SUM(m.status='aktif') AS aktif,
           COALESCE(SUM(m.saldo_poin),0) AS total_saldo
    FROM level_member lm
    LEFT JOIN membership m ON m.level_id = lm.id
    GROUP BY lm.id, lm.nama_level, lm.min_poin, lm.diskon_persen
    ORDER BY lm.min_poin
")->fetchAll();

$transaksiPoin = $pdo->prepare("
    SELECT po.jenis, COUNT(*) AS n, SUM(CASE WHEN po.jumlah > 0 THEN po.jumlah ELSE 0 END) AS masuk,
           SUM(CASE WHEN po.jumlah < 0 THEN ABS(po.jumlah) ELSE 0 END) AS keluar
    FROM poin po
    JOIN membership m ON m.id = po.membership_id
    WHERE po.created_at >= ? AND po.created_at < DATE_ADD(?, INTERVAL 1 MONTH)
    GROUP BY po.jenis ORDER BY n DESC
");
$transaksiPoin->execute([$periodeAwal, $periodeAwal]);
$transaksiPoinData = $transaksiPoin->fetchAll();

$topMember = $pdo->query("
    SELECT p.nama_siswa, lm.nama_level, m.saldo_poin, m.total_diperoleh, m.nomor_member
    FROM membership m
    JOIN pelanggan p ON p.id = m.pelanggan_id
    JOIN level_member lm ON lm.id = m.level_id
    WHERE m.status = 'aktif'
    ORDER BY m.total_diperoleh DESC LIMIT 10
")->fetchAll();

/* ══════════════════════════════════════════════
   LAPORAN AKUISISI (tab=akuisisi)
══════════════════════════════════════════════ */
$akuRing = $pdo->query("
    SELECT
        COUNT(*)                                                            AS total_calon,
        SUM(status NOT IN ('Berhasil Mendaftar','Tidak Melanjutkan'))       AS aktif_pipeline,
        SUM(status = 'Berhasil Mendaftar')                                  AS konversi,
        SUM(status = 'Tidak Melanjutkan')                                   AS gugur
    FROM calon_pelanggan
")->fetch();

$akuSumber = $pdo->query("
    SELECT sumber, COUNT(*) AS total,
           SUM(status='Berhasil Mendaftar') AS konversi
    FROM calon_pelanggan
    GROUP BY sumber ORDER BY total DESC
")->fetchAll();

$akuFunnel = $pdo->query("
    SELECT status, COUNT(*) AS n FROM calon_pelanggan GROUP BY status ORDER BY FIELD(status,'Lead Baru','Dihubungi','Berminat','Pendaftaran','Berhasil Mendaftar','Tidak Melanjutkan')
")->fetchAll(PDO::FETCH_KEY_PAIR);

$akuBulan = [];
for ($i = 5; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("first day of -$i months"));
    $akuBulan[] = $ym;
}
$awalAku = $akuBulan[0] . '-01';
$qAku = $pdo->prepare("SELECT DATE_FORMAT(created_at,'%Y-%m') AS ym, COUNT(*) AS n FROM calon_pelanggan WHERE created_at >= ? GROUP BY ym");
$qAku->execute([$awalAku]);
$akuBulanRaw = $qAku->fetchAll(PDO::FETCH_KEY_PAIR);
$qAkuKon = $pdo->prepare("SELECT DATE_FORMAT(created_at,'%Y-%m') AS ym, COUNT(*) AS n FROM pelanggan WHERE tanggal_daftar >= ? GROUP BY ym");
$qAkuKon->execute([$awalAku]);
$akuKonRaw = $qAkuKon->fetchAll(PDO::FETCH_KEY_PAIR);
$akuLabels  = array_map(fn($v) => $namaBulan[(int)substr($v,5,2)] . ' ' . substr($v,2,2), $akuBulan);
$akuLeads   = array_map(fn($v) => (int)($akuBulanRaw[$v] ?? 0), $akuBulan);
$akuSiswa   = array_map(fn($v) => (int)($akuKonRaw[$v]  ?? 0), $akuBulan);

$konversiRate = $akuRing['total_calon'] > 0
    ? round($akuRing['konversi'] / $akuRing['total_calon'] * 100, 1)
    : 0;

/* ══════════════════════════════════════════════
   LAPORAN RETENSI (tab=retensi)
══════════════════════════════════════════════ */
$allSiswa = pantau_siswa();
$retRing = [
    'aman'     => count(array_filter($allSiswa, fn($r) => $r['level'] === 'aman')),
    'perhatian'=> count(array_filter($allSiswa, fn($r) => $r['level'] === 'perhatian')),
    'berisiko' => count(array_filter($allSiswa, fn($r) => $r['level'] === 'berisiko')),
];

$winbackStat = $pdo->query("
    SELECT status_tindak_lanjut, COUNT(*) AS n FROM winback GROUP BY status_tindak_lanjut ORDER BY n DESC
")->fetchAll(PDO::FETCH_KEY_PAIR);

$winbackBulan = $pdo->prepare("
    SELECT DATE_FORMAT(tanggal_berhenti,'%Y-%m') AS ym, COUNT(*) AS n
    FROM winback WHERE tanggal_berhenti >= ?
    GROUP BY ym ORDER BY ym
");
$winbackBulan->execute([$awal6]);
$wbRaw = $winbackBulan->fetchAll(PDO::FETCH_KEY_PAIR);
$wbValues = array_map(fn($v) => (int)($wbRaw[$v] ?? 0), $tren6);

$keluhanStat = $pdo->query("
    SELECT kategori, COUNT(*) AS total,
           SUM(status='Selesai') AS selesai,
           SUM(status='Diproses') AS diproses,
           SUM(status='Baru') AS baru
    FROM keluhan GROUP BY kategori ORDER BY total DESC
")->fetchAll();

/* ── Helper ── */
function pct(int $a, int $b): string { return $b > 0 ? round($a/$b*100,1).'%' : '-'; }

// Chart data JSON
$chartData = [
    'tren'   => ['labels' => $trenLabels,  'values' => $trenValues],
    'pres6'  => ['labels' => $presLabels6, 'hadir' => $presHadir6, 'alpa' => $presAlpa6],
    'aku'    => ['labels' => $akuLabels,   'leads' => $akuLeads, 'siswa' => $akuSiswa],
    'ret'    => ['aman' => $retRing['aman'], 'perhatian' => $retRing['perhatian'], 'berisiko' => $retRing['berisiko']],
    'wb'     => ['labels' => $presLabels6, 'values' => $wbValues],
    'memLevel' => [
        'labels' => array_column($memLevel, 'nama_level'),
        'data'   => array_map(fn($r) => (int)$r['aktif'], $memLevel),
    ],
];

$pageTitle  = 'Laporan';
$activeMenu = 'laporan';
$extraCss   = ['assets/css/dashboard.css', 'assets/css/laporan.css'];
$extraJs    = [
    'https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js',
    'assets/js/laporan.js',
];
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head mb-3">
  <h1 class="h4 fw-bold mb-1">Laporan &amp; Analisis Performa</h1>
  <p class="small text-muted mb-0">Analisis komprehensif keuangan, tingkat presensi, retensi siswa, dan akuisisi bimbingan belajar.</p>
</div>

<!-- Filter Periode -->
<div class="card">
  <div class="card-body py-3">
    <form id="filterForm" method="get" class="d-flex flex-wrap align-items-end gap-3">
      <input type="hidden" name="tab" id="tabHidden" value="<?= e($tab) ?>">
      <div>
        <label class="form-label small fw-bold mb-1" for="filterBulan">Periode Bulan</label>
        <input type="month" id="filterBulan" name="bulan" class="form-control" value="<?= e($filterBulan) ?>">
      </div>
      <div>
        <label class="form-label small fw-bold mb-1" for="filterTahun">Tahun Laporan</label>
        <select id="filterTahun" name="tahun" class="form-select">
          <?php for ($y = $tahunIni; $y >= 2020; $y--): ?>
            <option value="<?= $y ?>" <?= $y === $filterTahun ? 'selected' : '' ?>><?= $y ?></option>
          <?php endfor; ?>
        </select>
      </div>
      <button type="submit" class="btn btn-primary"><i class="bi bi-funnel me-1"></i>Terapkan Filter</button>
      <a href="?tab=<?= e($tab) ?>" class="btn btn-outline-secondary"><i class="bi bi-arrow-counterclockwise me-1"></i>Reset</a>
      <button type="button" class="btn btn-outline-success ms-auto" id="btnCetakLaporan"><i class="bi bi-printer me-1"></i>Cetak Laporan</button>
    </form>
  </div>
</div>

<!-- Tab Navigasi -->
<div class="tab-nav-wrap">
  <nav class="tab-nav" role="tablist" aria-label="Jenis laporan">
    <?php
    $tabs = [
      'keuangan'   => ['bi-cash-coin',          'Keuangan'],
      'presensi'   => ['bi-calendar-check',      'Presensi'],
      'membership' => ['bi-credit-card-2-front', 'Membership & Poin'],
      'akuisisi'   => ['bi-person-plus',         'Akuisisi'],
      'retensi'    => ['bi-heart-pulse',         'Retensi'],
    ];
    foreach ($tabs as $key => [$ico, $label]):
    ?>
      <a href="?tab=<?= $key ?>&bulan=<?= e($filterBulan) ?>&tahun=<?= $filterTahun ?>"
         class="tab-nav-item<?= $tab === $key ? ' active' : '' ?>"
         id="tab-<?= $key ?>" role="tab">
        <i class="bi <?= $ico ?>"></i><?= $label ?>
      </a>
    <?php endforeach; ?>
  </nav>
</div>

<!-- ═══════════════════════════════════════
     TAB: KEUANGAN
═══════════════════════════════════════ -->
<?php if ($tab === 'keuangan'): ?>
<div class="lap-section" id="lap-keuangan">
  <div class="lap-section-title"><i class="bi bi-cash-coin"></i>Laporan Keuangan — <?= e($periodeTeks) ?></div>

  <!-- KPI Cards -->
  <div class="stat-grid">
    <?php
    $totalTagihan = (int)$keuData['total_tagihan'];
    $lunas        = (int)$keuData['lunas'];
    $kpiCards = [
      ['Terkumpul bulan ini', rupiah($keuData['terkumpul']), 'dari ' . $totalTagihan . ' tagihan', 'bi-cash-stack', 'green'],
      ['Piutang beredar', rupiah($keuData['piutang']), (int)$keuData['belum_bayar'] . ' siswa belum bayar', 'bi-hourglass-split', 'red'],
      ['Tingkat pembayaran', pct($lunas, $totalTagihan), $lunas . ' dari ' . $totalTagihan . ' lunas', 'bi-percent', 'blue'],
      ['Bayar tepat waktu', pct((int)$keuData['bayar_tepat'], $lunas), (int)$keuData['bayar_tepat'] . ' dari ' . $lunas . ' lunas', 'bi-clock-history', 'sun'],
      ['Diskon diberikan', rupiah($keuData['total_diskon']), (int)$keuData['pakai_diskon'] . ' transaksi', 'bi-tag', 'gray'],
      ['Lewat jatuh tempo', (int)$keuData['lewat_tempo'], 'tagihan menunggak', 'bi-exclamation-triangle', 'red'],
    ];
    foreach ($kpiCards as [$label, $nilai, $sub, $ico, $tone]):
    ?>
      <div class="card stat-card tone-<?= $tone ?>">
        <span class="stat-icon"><i class="bi <?= $ico ?>"></i></span>
        <span class="stat-label"><?= $label ?></span>
        <b class="stat-value"><?= e((string)$nilai) ?></b>
        <span class="stat-sub"><?= e($sub) ?></span>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- Grafik Tren 12 Bulan -->
  <div class="row g-3">
    <div class="col-lg-8">
      <div class="card h-100"><div class="card-body">
        <h2 class="h5">Tren Pendapatan SPP (12 Bulan)</h2>
        <p class="small text-muted mb-2">Total pembayaran lunas per bulan.</p>
        <div class="chart-box"><canvas id="chartTren" aria-label="Grafik tren pendapatan"></canvas></div>
      </div></div>
    </div>
    <div class="col-lg-4">
      <div class="card h-100"><div class="card-body">
        <h2 class="h5">Pembayaran per Program</h2>
        <div class="mt-2">
          <?php if ($keuProgramData): ?>
            <div class="table-wrap">
              <table class="table table-pro align-middle mb-0">
                <thead><tr><th>Program</th><th>Jenjang</th><th class="text-end">Lunas</th><th class="text-end">Terkumpul</th></tr></thead>
                <tbody>
                  <?php foreach ($keuProgramData as $rp): ?>
                    <tr>
                      <td><b><?= e($rp['nama_program']) ?></b></td>
                      <td><span class="pill"><?= e($rp['jenjang']) ?></span></td>
                      <td class="text-end"><?= (int)$rp['lunas'] ?>/<?= (int)$rp['total'] ?></td>
                      <td class="text-end"><b><?= rupiah($rp['terkumpul']) ?></b></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php else: ?>
            <div class="empty-state"><i class="bi bi-inbox"></i>Tidak ada data periode ini.</div>
          <?php endif; ?>
        </div>
      </div></div>
    </div>
  </div>

  <!-- Rincian Tagihan -->
  <div class="card">
    <div class="card-body">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h5 mb-0">Rincian Tagihan — <?= e($periodeTeks) ?></h2>
        <div class="d-flex gap-2">
          <input type="search" class="form-control form-control-sm" id="searchKeu" placeholder="Cari siswa…" style="width:200px">
        </div>
      </div>
      <?php if ($rincianBayarData): ?>
        <div class="table-wrap">
          <table class="table table-pro align-middle" id="tblKeuangan">
            <thead>
              <tr>
                <th>Siswa</th><th>Program</th><th>Jenjang</th>
                <th class="text-end">Tagihan</th><th class="text-end">Diskon</th>
                <th class="text-end">Dibayar</th><th>Metode</th>
                <th>Tgl Bayar</th><th>Status</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($rincianBayarData as $r): ?>
                <tr>
                  <td><b><?= e($r['nama_siswa']) ?></b></td>
                  <td><?= e($r['nama_program']) ?></td>
                  <td><span class="pill"><?= e($r['jenjang']) ?></span></td>
                  <td class="text-end"><?= rupiah($r['jumlah_tagihan']) ?></td>
                  <td class="text-end text-muted"><?= $r['diskon_persen'] > 0 ? format_persen($r['diskon_persen']).'%' : '-' ?></td>
                  <td class="text-end"><b><?= $r['status'] === 'lunas' ? rupiah($r['jumlah_bayar']) : '-' ?></b></td>
                  <td><?= $r['metode'] ? e(ucfirst($r['metode'])) : '-' ?></td>
                  <td><?= $r['tanggal_bayar'] ? e(tanggal_id($r['tanggal_bayar'])) : '-' ?></td>
                  <td>
                    <?php if ($r['status'] === 'lunas'): ?>
                      <span class="pill good"><i class="bi bi-check-circle"></i>Lunas</span>
                    <?php elseif ($r['jatuh_tempo'] < date('Y-m-d')): ?>
                      <span class="pill bad"><i class="bi bi-exclamation-circle"></i>Telat</span>
                    <?php else: ?>
                      <span class="pill"><i class="bi bi-clock"></i>Belum Bayar</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <div class="empty-state"><i class="bi bi-inbox"></i>Belum ada tagihan periode <?= e($periodeTeks) ?>.</div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- ═══════════════════════════════════════
     TAB: PRESENSI
═══════════════════════════════════════ -->
<?php if ($tab === 'presensi'): ?>
<div class="lap-section" id="lap-presensi">
  <div class="lap-section-title"><i class="bi bi-calendar-check"></i>Laporan Presensi — <?= e($periodeTeks) ?></div>

  <?php
  $totalPres   = (int)$presData['total_catatan'];
  $hadirPres   = (int)$presData['hadir'];
  $persenHadir = $totalPres > 0 ? round($hadirPres / $totalPres * 100) : 0;
  ?>
  <div class="stat-grid">
    <?php
    $presKpi = [
      ['Total catatan', $totalPres, 'rekap absensi bulan ini', 'bi-journal-check', 'blue'],
      ['Hadir', $hadirPres, pct($hadirPres, $totalPres), 'bi-check2-circle', 'green'],
      ['Izin', (int)$presData['izin'], pct((int)$presData['izin'], $totalPres), 'bi-envelope-check', 'sun'],
      ['Sakit', (int)$presData['sakit'], pct((int)$presData['sakit'], $totalPres), 'bi-bandaid', 'gray'],
      ['Alpa', (int)$presData['alpa'], pct((int)$presData['alpa'], $totalPres), 'bi-x-circle', 'red'],
      ['Via Scan QR', (int)$presData['via_scan'], 'scan kartu member', 'bi-qr-code-scan', 'blue'],
    ];
    foreach ($presKpi as [$label, $nilai, $sub, $ico, $tone]):
    ?>
      <div class="card stat-card tone-<?= $tone ?>">
        <span class="stat-icon"><i class="bi <?= $ico ?>"></i></span>
        <span class="stat-label"><?= $label ?></span>
        <b class="stat-value"><?= e((string)$nilai) ?></b>
        <span class="stat-sub"><?= e($sub) ?></span>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- Progress bar kehadiran -->
  <div class="card"><div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <h2 class="h5 mb-0">Tingkat Kehadiran</h2>
      <b class="fs-4" style="font-family:var(--f-display)"><?= $persenHadir ?>%</b>
    </div>
    <div class="progress mb-2" role="progressbar" aria-valuenow="<?= $persenHadir ?>" aria-valuemin="0" aria-valuemax="100">
      <div class="progress-bar" style="width:<?= $persenHadir ?>%"></div>
    </div>
    <div class="pres-bar-stack">
      <?php foreach (['hadir' => ['good','Hadir'], 'izin' => ['info','Izin'], 'sakit' => ['','Sakit'], 'alpa' => ['bad','Alpa']] as $k => [$tone, $lbl]): ?>
        <div class="pres-bar-item">
          <span class="pill <?= $tone ?>"><?= $lbl ?></span>
          <div class="pres-bar-track">
            <div class="pres-bar-fill pres-<?= $k ?>" style="width:<?= pct((int)($presData[$k]??0), max($totalPres,1)) ?>"></div>
          </div>
          <span class="pres-bar-num"><?= (int)($presData[$k]??0) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </div></div>

  <!-- Grafik Tren Presensi 6 Bulan -->
  <div class="card"><div class="card-body">
    <h2 class="h5">Tren Presensi (6 Bulan Terakhir)</h2>
    <p class="small text-muted mb-2">Perbandingan Hadir vs Alpa per bulan.</p>
    <div class="chart-box"><canvas id="chartPresensi" aria-label="Grafik tren presensi"></canvas></div>
  </div></div>

  <!-- Rincian Per Siswa -->
  <div class="card"><div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h2 class="h5 mb-0">Kehadiran Per Siswa — <?= e($periodeTeks) ?></h2>
      <input type="search" class="form-control form-control-sm" id="searchPres" placeholder="Cari siswa…" style="width:200px">
    </div>
    <?php if ($presPerSiswaData): ?>
      <div class="table-wrap">
        <table class="table table-pro align-middle" id="tblPresensi">
          <thead>
            <tr><th>Siswa</th><th>Jenjang</th><th>Program</th>
                <th class="text-end">Hadir</th><th class="text-end">Izin</th>
                <th class="text-end">Sakit</th><th class="text-end">Alpa</th>
                <th class="text-end">Total</th><th>% Hadir</th></tr>
          </thead>
          <tbody>
            <?php foreach ($presPerSiswaData as $r):
              $pct = $r['total'] > 0 ? round($r['hadir']/$r['total']*100) : 0;
              $tone = $pct >= 80 ? 'good' : ($pct >= 60 ? 'info' : 'bad');
            ?>
              <tr>
                <td><b><?= e($r['nama_siswa']) ?></b></td>
                <td><span class="pill"><?= e($r['jenjang']) ?></span></td>
                <td><?= e($r['nama_program']) ?></td>
                <td class="text-end text-success fw-bold"><?= (int)$r['hadir'] ?></td>
                <td class="text-end"><?= (int)$r['izin'] ?></td>
                <td class="text-end"><?= (int)$r['sakit'] ?></td>
                <td class="text-end text-danger"><?= (int)$r['alpa'] ?></td>
                <td class="text-end"><?= (int)$r['total'] ?></td>
                <td><span class="pill <?= $tone ?>"><?= $pct ?>%</span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <div class="empty-state"><i class="bi bi-calendar-x"></i>Belum ada catatan presensi bulan ini.</div>
    <?php endif; ?>
  </div></div>
</div>
<?php endif; ?>

<!-- ═══════════════════════════════════════
     TAB: MEMBERSHIP & POIN
═══════════════════════════════════════ -->
<?php if ($tab === 'membership'): ?>
<div class="lap-section" id="lap-membership">
  <div class="lap-section-title"><i class="bi bi-credit-card-2-front"></i>Laporan Membership & Nalar Poin</div>

  <div class="stat-grid">
    <?php
    $memKpi = [
      ['Total member', (int)$memRing['total_member'], (int)$memRing['aktif'].' aktif', 'bi-credit-card-2-front', 'blue'],
      ['Member aktif', (int)$memRing['aktif'], pct((int)$memRing['aktif'],(int)$memRing['total_member']), 'bi-patch-check', 'green'],
      ['Total saldo poin', number_format((int)$memRing['total_saldo'],0,',','.'), 'milik seluruh member', 'bi-stars', 'sun'],
      ['Total poin diperoleh', number_format((int)$memRing['total_diperoleh'],0,',','.'), 'sejak awal program', 'bi-graph-up-arrow', 'blue'],
    ];
    foreach ($memKpi as [$label, $nilai, $sub, $ico, $tone]):
    ?>
      <div class="card stat-card tone-<?= $tone ?>">
        <span class="stat-icon"><i class="bi <?= $ico ?>"></i></span>
        <span class="stat-label"><?= $label ?></span>
        <b class="stat-value"><?= e((string)$nilai) ?></b>
        <span class="stat-sub"><?= e($sub) ?></span>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="row g-3">
    <!-- Level Member -->
    <div class="col-lg-5">
      <div class="card h-100"><div class="card-body">
        <h2 class="h5">Distribusi Level Member</h2>
        <div class="chart-box mb-3"><canvas id="chartMemLevel" aria-label="Distribusi level member"></canvas></div>
        <div class="table-wrap">
          <table class="table table-pro align-middle mb-0">
            <thead><tr><th>Level</th><th class="text-end">Aktif</th><th class="text-end">Total Saldo</th><th class="text-end">Diskon</th></tr></thead>
            <tbody>
              <?php foreach ($memLevel as $lv):
                $tone = match($lv['nama_level']) { 'Gold' => 'gold', 'Silver' => 'silver', default => 'bronze' };
              ?>
                <tr>
                  <td><span class="pill <?= $tone ?>"><?= e($lv['nama_level']) ?></span></td>
                  <td class="text-end"><b><?= (int)$lv['aktif'] ?></b></td>
                  <td class="text-end"><?= number_format((int)$lv['total_saldo'],0,',','.') ?> poin</td>
                  <td class="text-end"><?= format_persen($lv['diskon_persen']) ?>%</td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div></div>
    </div>

    <!-- Top 10 Member -->
    <div class="col-lg-7">
      <div class="card h-100"><div class="card-body">
        <h2 class="h5">Top 10 Member (Total Poin Diperoleh)</h2>
        <?php if ($topMember): ?>
          <div class="table-wrap mt-2">
            <table class="table table-pro align-middle mb-0">
              <thead><tr><th>#</th><th>Siswa</th><th>Nomor Member</th><th>Level</th><th class="text-end">Saldo</th><th class="text-end">Total</th></tr></thead>
              <tbody>
                <?php foreach ($topMember as $i => $r):
                  $tone = match($r['nama_level']) { 'Gold' => 'gold', 'Silver' => 'silver', default => 'bronze' };
                ?>
                  <tr>
                    <td class="text-muted fw-bold"><?= $i + 1 ?></td>
                    <td><b><?= e($r['nama_siswa']) ?></b></td>
                    <td><code><?= e($r['nomor_member']) ?></code></td>
                    <td><span class="pill <?= $tone ?>"><?= e($r['nama_level']) ?></span></td>
                    <td class="text-end"><?= number_format((int)$r['saldo_poin'],0,',','.') ?></td>
                    <td class="text-end"><b><?= number_format((int)$r['total_diperoleh'],0,',','.') ?></b></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php else: ?>
          <div class="empty-state"><i class="bi bi-credit-card"></i>Belum ada member aktif.</div>
        <?php endif; ?>
      </div></div>
    </div>
  </div>

  <!-- Transaksi Poin Bulan Ini -->
  <div class="card"><div class="card-body">
    <h2 class="h5">Transaksi Poin — <?= e($periodeTeks) ?></h2>
    <?php if ($transaksiPoinData): ?>
      <div class="table-wrap mt-2">
        <table class="table table-pro align-middle">
          <thead><tr><th>Jenis</th><th class="text-end">Jumlah Transaksi</th><th class="text-end">Poin Masuk</th><th class="text-end">Poin Keluar</th></tr></thead>
          <tbody>
            <?php
            $jenisLabel = [
              'bonus_daftar' => 'Bonus Daftar', 'hadir' => 'Kehadiran', 'bayar' => 'Pembayaran Tepat Waktu',
              'referral' => 'Referral', 'tukar' => 'Penukaran', 'penyesuaian' => 'Penyesuaian Admin',
            ];
            foreach ($transaksiPoinData as $r):
            ?>
              <tr>
                <td><b><?= e($jenisLabel[$r['jenis']] ?? ucfirst($r['jenis'])) ?></b></td>
                <td class="text-end"><?= (int)$r['n'] ?></td>
                <td class="text-end text-success fw-bold"><?= $r['masuk'] > 0 ? '+'.number_format((int)$r['masuk'],0,',','.') : '-' ?></td>
                <td class="text-end text-danger"><?= $r['keluar'] > 0 ? '-'.number_format((int)$r['keluar'],0,',','.') : '-' ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <div class="empty-state"><i class="bi bi-stars"></i>Tidak ada transaksi poin periode <?= e($periodeTeks) ?>.</div>
    <?php endif; ?>
  </div></div>
</div>
<?php endif; ?>

<!-- ═══════════════════════════════════════
     TAB: AKUISISI
═══════════════════════════════════════ -->
<?php if ($tab === 'akuisisi'): ?>
<div class="lap-section" id="lap-akuisisi">
  <div class="lap-section-title"><i class="bi bi-person-plus"></i>Laporan Akuisisi Calon Siswa</div>

  <div class="stat-grid">
    <?php
    $akuKpi = [
      ['Total calon siswa', (int)$akuRing['total_calon'], 'sepanjang waktu', 'bi-people', 'blue'],
      ['Aktif di pipeline', (int)$akuRing['aktif_pipeline'], 'sedang diproses', 'bi-funnel', 'sun'],
      ['Berhasil konversi', (int)$akuRing['konversi'], 'menjadi siswa', 'bi-patch-check', 'green'],
      ['Tingkat konversi', $konversiRate.'%', 'dari total calon', 'bi-graph-up-arrow', 'blue'],
      ['Tidak melanjutkan', (int)$akuRing['gugur'], 'drop-off', 'bi-person-dash', 'red'],
    ];
    foreach ($akuKpi as [$label, $nilai, $sub, $ico, $tone]):
    ?>
      <div class="card stat-card tone-<?= $tone ?>">
        <span class="stat-icon"><i class="bi <?= $ico ?>"></i></span>
        <span class="stat-label"><?= $label ?></span>
        <b class="stat-value"><?= e((string)$nilai) ?></b>
        <span class="stat-sub"><?= e($sub) ?></span>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="row g-3">
    <!-- Grafik Leads 6 Bulan -->
    <div class="col-lg-8">
      <div class="card h-100"><div class="card-body">
        <h2 class="h5">Lead vs Konversi (6 Bulan Terakhir)</h2>
        <p class="small text-muted mb-2">Calon siswa masuk vs yang berhasil menjadi siswa resmi.</p>
        <div class="chart-box"><canvas id="chartAkuisisi" aria-label="Grafik akuisisi"></canvas></div>
      </div></div>
    </div>

    <!-- Funnel Pipeline -->
    <div class="col-lg-4">
      <div class="card h-100"><div class="card-body">
        <h2 class="h5">Pipeline Funnel</h2>
        <div class="mt-3">
          <?php
          $funnelOrder = ['Lead Baru','Dihubungi','Berminat','Pendaftaran','Berhasil Mendaftar','Tidak Melanjutkan'];
          $funnelMax = max(1, ...array_values($akuFunnel));
          $funnelColors = ['bi-circle','bi-telephone','bi-heart','bi-clipboard','bi-check-circle','bi-x-circle'];
          $funnelTones  = ['blue','blue','sun','blue','green','red'];
          foreach ($funnelOrder as $i => $fs):
            $n = (int)($akuFunnel[$fs] ?? 0);
            $pct = round($n / $funnelMax * 100);
          ?>
            <div class="funnel-row mb-3">
              <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="small fw-bold"><i class="bi <?= $funnelColors[$i] ?> me-1 text-<?= $funnelTones[$i] === 'sun' ? 'warning' : $funnelTones[$i] ?>"></i><?= e($fs) ?></span>
                <b><?= $n ?></b>
              </div>
              <div class="progress"><div class="progress-bar bg-<?= $funnelTones[$i] === 'green' ? 'success' : ($funnelTones[$i] === 'red' ? 'danger' : 'primary') ?>" style="width:<?= $pct ?>%"></div></div>
            </div>
          <?php endforeach; ?>
        </div>
      </div></div>
    </div>
  </div>

  <!-- Sumber Calon Siswa -->
  <div class="card"><div class="card-body">
    <h2 class="h5">Efektivitas Sumber Calon Siswa</h2>
    <?php if ($akuSumber): ?>
      <div class="table-wrap mt-2">
        <table class="table table-pro align-middle">
          <thead><tr><th>Sumber</th><th class="text-end">Total Leads</th><th class="text-end">Berhasil Konversi</th><th class="text-end">Tingkat Konversi</th></tr></thead>
          <tbody>
            <?php foreach ($akuSumber as $s):
              $rate = $s['total'] > 0 ? round($s['konversi']/$s['total']*100,1) : 0;
              $tone = $rate >= 70 ? 'good' : ($rate >= 40 ? 'info' : 'bad');
            ?>
              <tr>
                <td><b><?= e($s['sumber']) ?></b></td>
                <td class="text-end"><?= (int)$s['total'] ?></td>
                <td class="text-end text-success fw-bold"><?= (int)$s['konversi'] ?></td>
                <td class="text-end"><span class="pill <?= $tone ?>"><?= $rate ?>%</span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <div class="empty-state"><i class="bi bi-funnel"></i>Belum ada data calon siswa.</div>
    <?php endif; ?>
  </div></div>
</div>
<?php endif; ?>

<!-- ═══════════════════════════════════════
     TAB: RETENSI
═══════════════════════════════════════ -->
<?php if ($tab === 'retensi'): ?>
<div class="lap-section" id="lap-retensi">
  <div class="lap-section-title"><i class="bi bi-heart-pulse"></i>Laporan Retensi & Churn</div>

  <div class="stat-grid">
    <?php
    $totalAktif = array_sum($retRing);
    $retKpi = [
      ['Siswa aman', $retRing['aman'], pct($retRing['aman'], $totalAktif), 'bi-emoji-smile', 'green'],
      ['Perlu perhatian', $retRing['perhatian'], pct($retRing['perhatian'], $totalAktif), 'bi-emoji-neutral', 'sun'],
      ['Berisiko berhenti', $retRing['berisiko'], pct($retRing['berisiko'], $totalAktif), 'bi-exclamation-triangle', 'red'],
      ['Siswa keluar (total)', (int)($winbackStat['Belum Dihubungi']??0)+(int)($winbackStat['Sudah Dihubungi']??0)+(int)($winbackStat['Tidak Berminat']??0)+(int)($winbackStat['Kembali Aktif']??0), 'di pipeline winback', 'bi-person-dash', 'gray'],
      ['Berhasil kembali', (int)($winbackStat['Kembali Aktif'] ?? 0), 'reaktivasi berhasil', 'bi-arrow-counterclockwise', 'green'],
    ];
    foreach ($retKpi as [$label, $nilai, $sub, $ico, $tone]):
    ?>
      <div class="card stat-card tone-<?= $tone ?>">
        <span class="stat-icon"><i class="bi <?= $ico ?>"></i></span>
        <span class="stat-label"><?= $label ?></span>
        <b class="stat-value"><?= e((string)$nilai) ?></b>
        <span class="stat-sub"><?= e($sub) ?></span>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="row g-3">
    <!-- Grafik Status Siswa -->
    <div class="col-lg-5">
      <div class="card h-100"><div class="card-body">
        <h2 class="h5">Distribusi Status Risiko Siswa</h2>
        <div class="chart-box"><canvas id="chartRetensi" aria-label="Grafik distribusi retensi"></canvas></div>
        <div class="mt-3">
          <?php foreach (['aman' => ['good','Aman'], 'perhatian' => ['info','Perlu Perhatian'], 'berisiko' => ['bad','Berisiko']] as $k => [$tone, $lbl]): ?>
            <div class="d-flex justify-content-between align-items-center mb-2">
              <span class="pill <?= $tone ?>"><?= $lbl ?></span>
              <div style="flex:1;margin:0 10px;height:8px;background:var(--paper2);border:1px solid var(--line);border-radius:99px;overflow:hidden">
                <div style="height:100%;width:<?= pct($retRing[$k],$totalAktif) ?>;background:var(--<?= $k==='aman'?'leaf':($k==='perhatian'?'sun':'coral') ?>)"></div>
              </div>
              <b><?= $retRing[$k] ?></b>
            </div>
          <?php endforeach; ?>
        </div>
      </div></div>
    </div>

    <!-- Tren Siswa Keluar -->
    <div class="col-lg-7">
      <div class="card h-100"><div class="card-body">
        <h2 class="h5">Tren Siswa Keluar (6 Bulan Terakhir)</h2>
        <p class="small text-muted mb-2">Jumlah siswa yang masuk pipeline winback per bulan.</p>
        <div class="chart-box"><canvas id="chartWinback" aria-label="Grafik winback"></canvas></div>
      </div></div>
    </div>
  </div>

  <!-- Status Winback -->
  <div class="row g-3">
    <div class="col-lg-6">
      <div class="card h-100"><div class="card-body">
        <h2 class="h5">Status Tindak Lanjut Winback</h2>
        <?php if ($winbackStat): ?>
          <div class="mt-3">
            <?php
            $wbTone = ['Belum Dihubungi'=>'','Sudah Dihubungi'=>'info','Tidak Berminat'=>'bad','Kembali Aktif'=>'good'];
            $wbTotal = max(1, array_sum(array_map('intval', $winbackStat)));
            foreach ($winbackStat as $status => $n): ?>
              <div class="d-flex align-items-center gap-2 mb-2">
                <span class="pill <?= $wbTone[$status] ?? '' ?>" style="min-width:140px"><?= e($status) ?></span>
                <div style="flex:1;height:10px;background:var(--paper2);border:1px solid var(--line);border-radius:99px;overflow:hidden">
                  <div style="height:100%;width:<?= pct((int)$n,$wbTotal) ?>;background:var(--blue)"></div>
                </div>
                <b style="min-width:30px;text-align:right"><?= (int)$n ?></b>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div class="empty-state"><i class="bi bi-arrow-counterclockwise"></i>Belum ada data winback.</div>
        <?php endif; ?>
      </div></div>
    </div>

    <div class="col-lg-6">
      <div class="card h-100"><div class="card-body">
        <h2 class="h5">Keluhan Berdasarkan Kategori</h2>
        <?php if ($keluhanStat): ?>
          <div class="table-wrap mt-2">
            <table class="table table-pro align-middle mb-0">
              <thead><tr><th>Kategori</th><th class="text-end">Total</th><th class="text-end">Baru</th><th class="text-end">Diproses</th><th class="text-end">Selesai</th></tr></thead>
              <tbody>
                <?php foreach ($keluhanStat as $r): ?>
                  <tr>
                    <td><b><?= e($r['kategori']) ?></b></td>
                    <td class="text-end"><?= (int)$r['total'] ?></td>
                    <td class="text-end"><span class="<?= (int)$r['baru'] > 0 ? 'text-danger fw-bold' : 'text-muted' ?>"><?= (int)$r['baru'] ?></span></td>
                    <td class="text-end text-warning fw-bold"><?= (int)$r['diproses'] ?></td>
                    <td class="text-end text-success fw-bold"><?= (int)$r['selesai'] ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php else: ?>
          <div class="empty-state"><i class="bi bi-headset"></i>Belum ada data keluhan.</div>
        <?php endif; ?>
      </div></div>
    </div>
  </div>

  <!-- Daftar Siswa Berisiko -->
  <?php $berisiko = array_filter($allSiswa, fn($r) => $r['level'] === 'berisiko'); ?>
  <?php if ($berisiko): ?>
  <div class="card"><div class="card-body">
    <h2 class="h5">Daftar Siswa Berisiko Berhenti</h2>
    <div class="table-wrap mt-2">
      <table class="table table-pro align-middle">
        <thead><tr><th>Siswa</th><th>Jenjang</th><th>Alasan Risiko</th><th>Terakhir Hadir</th><th>Kontak</th></tr></thead>
        <tbody>
          <?php foreach ($berisiko as $s): ?>
            <tr>
              <td><b><?= e($s['nama_siswa']) ?></b><div class="small text-muted"><?= e($s['nama_wali']) ?></div></td>
              <td><span class="pill"><?= e($s['jenjang']) ?></span></td>
              <td><?php foreach ($s['alasan'] as $a): ?><span class="pill bad me-1 mb-1"><?= e($a) ?></span><?php endforeach; ?></td>
              <td class="small"><?= $s['terakhir_hadir'] ? e(tanggal_id($s['terakhir_hadir'])) : '<span class="text-muted">Belum pernah hadir</span>' ?></td>
              <td><a href="<?= e(wa_link_pesan($s['no_telepon'], "Halo Ayah/Bunda " . ($s['nama_wali'] ?: 'Wali Murid') . " 👋✨\nSalam hangat dari Bimbel Nalar Cendekia terkait evaluasi kehadiran ananda *" . $s['nama_siswa'] . "*. Apakah ada kendala yang bisa kami bantu? 😊📚")) ?>" class="btn btn-sm btn-outline-success" target="_blank" rel="noopener" title="Chat WhatsApp Wali"><i class="bi bi-whatsapp"></i></a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div></div>
  <?php endif; ?>
</div>
<?php endif; ?>

<!-- JSON data untuk Charts -->
<script type="application/json" id="chartData"><?= json_encode($chartData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
