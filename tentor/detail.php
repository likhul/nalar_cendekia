<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

$pdo = db();
$id = (int) input('id');

if ($id <= 0) {
    flash('error', 'Tentor tidak ditemukan.');
    redirect('tentor/index.php');
}

$stmt = $pdo->prepare("SELECT * FROM tentor WHERE id = ?");
$stmt->execute([$id]);
$tentor = $stmt->fetch();

if (!$tentor) {
    flash('error', 'Data tentor tidak ditemukan dalam database.');
    redirect('tentor/index.php');
}

// 1. Ambil daftar kelas yang diajar
$stmtKelas = $pdo->prepare("
    SELECT k.*, jn.kode AS jenjang_kode, jn.nama AS jenjang_nama,
           (SELECT COUNT(*) FROM kelas_siswa ks WHERE ks.kelas_id = k.id AND ks.status = 'aktif') AS jml_siswa
    FROM kelas k
    JOIN jenjang_pendidikan jn ON jn.id = k.jenjang_id
    WHERE k.tentor_id = ?
    ORDER BY k.aktif DESC, jn.urutan, k.nama_kelas
");
$stmtKelas->execute([$id]);
$kelasList = $stmtKelas->fetchAll();

// 2. Ambil daftar mapel yang diampu
$stmtMapel = $pdo->prepare("
    SELECT mp.*, jn.kode AS jenjang_kode, jn.nama AS jenjang_nama
    FROM tentor_mapel tm
    JOIN mata_pelajaran mp ON mp.id = tm.mata_pelajaran_id
    JOIN jenjang_pendidikan jn ON jn.id = mp.jenjang_id
    WHERE tm.tentor_id = ?
    ORDER BY jn.urutan, mp.nama
");
$stmtMapel->execute([$id]);
$mapelList = $stmtMapel->fetchAll();

// 3. Ambil jadwal mengajar mingguan
$stmtJadwal = $pdo->prepare("
    SELECT j.*, mp.nama AS nama_mapel, k.nama_kelas, pl.nama_siswa
    FROM jadwal j
    JOIN mata_pelajaran mp ON mp.id = j.mata_pelajaran_id
    LEFT JOIN kelas k ON k.id = j.kelas_id
    LEFT JOIN pendaftaran d ON d.id = j.pendaftaran_id
    LEFT JOIN pelanggan pl ON pl.id = d.pelanggan_id
    WHERE (j.tentor_id = ? OR j.pengajar LIKE ?) AND j.aktif = 1
    ORDER BY j.hari, j.jam_mulai
");
$stmtJadwal->execute([$id, '%' . $tentor['nama'] . '%']);
$jadwalList = $stmtJadwal->fetchAll();

// 4. Ambil riwayat jurnal mengajar
$stmtJurnal = $pdo->prepare("
    SELECT jm.*, k.nama_kelas, jn.kode AS jenjang_kode
    FROM jurnal_mengajar jm
    LEFT JOIN kelas k ON k.id = jm.kelas_id
    LEFT JOIN jenjang_pendidikan jn ON jn.id = k.jenjang_id
    WHERE jm.tentor_id = ?
    ORDER BY jm.tanggal DESC, jm.jam_mulai DESC
    LIMIT 20
");
$stmtJurnal->execute([$id]);
$jurnalList = $stmtJurnal->fetchAll();

// 5. Ambil histori slip honor
$stmtHonor = $pdo->prepare("
    SELECT * FROM honor_tentor
    WHERE tentor_id = ?
    ORDER BY periode_bulan DESC
");
$stmtHonor->execute([$id]);
$honorList = $stmtHonor->fetchAll();

// Format nomor WhatsApp
$rawWa = preg_replace('/[^0-9]/', '', (string)$tentor['no_telepon']);
if (str_starts_with($rawWa, '0')) {
    $rawWa = '62' . substr($rawWa, 1);
}

$namaLengkap = e($tentor['nama']) . ($tentor['gelar'] ? ', ' . e($tentor['gelar']) : '');
$initial = mb_strtoupper(mb_substr($tentor['nama'], 0, 1));
$namaHari = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

// Hitung estimasi honor bulanan (4 minggu x slot mengajar per minggu x tarif)
$slotPerMinggu = count($jadwalList);
$estimasiBulan = $slotPerMinggu * 4 * (int)$tentor['tarif_per_sesi'];

$pageTitle  = 'Portfolio & Jadwal Tentor — ' . $tentor['nama'];
$activeMenu = 'tentor';
require __DIR__ . '/../includes/header.php';
?>

<!-- Breadcrumb -->
<nav aria-label="breadcrumb" class="mb-3">
  <ol class="breadcrumb small mb-0">
    <li class="breadcrumb-item"><a href="<?= e(url('dashboard/index.php')) ?>">Dashboard</a></li>
    <li class="breadcrumb-item"><a href="<?= e(url('tentor/index.php')) ?>">Data Tentor</a></li>
    <li class="breadcrumb-item active" aria-current="page"><?= e($tentor['nama']) ?></li>
  </ol>
</nav>

<!-- Header Profil Tentor -->
<div class="card border-0 shadow-sm p-3 p-md-4 mb-3">
  <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
    <div class="d-flex align-items-center gap-3">
      <div class="rounded-circle bg-primary-subtle text-primary fw-bold d-flex align-items-center justify-content-center flex-shrink-0" style="width: 58px; height: 58px; font-size: 1.5rem;">
        <?= $initial ?>
      </div>
      <div>
        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
          <h1 class="h5 fw-bold mb-0 text-dark"><?= $namaLengkap ?></h1>
          <span class="badge bg-light text-secondary border font-monospace"><?= e($tentor['kode_tentor']) ?></span>
          <?php if ($tentor['status'] === 'aktif'): ?>
            <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-circle-fill me-1" style="font-size: 0.45rem;"></i>Aktif Mengajar</span>
          <?php elseif ($tentor['status'] === 'cuti'): ?>
            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Cuti Sementara</span>
          <?php else: ?>
            <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">Nonaktif</span>
          <?php endif; ?>
        </div>
        <p class="small text-muted mb-0">
          <?php if ($tentor['spesialisasi']): ?>
            <span class="me-3"><i class="bi bi-award-fill text-warning me-1"></i><?= e($tentor['spesialisasi']) ?></span>
          <?php endif; ?>
          <span class="me-3"><i class="bi bi-cash-stack text-success me-1"></i>Rp <?= number_format((int)$tentor['tarif_per_sesi'], 0, ',', '.') ?> / sesi</span>
          <?php if ($tentor['email']): ?>
            <span class="me-3"><i class="bi bi-envelope me-1"></i><?= e($tentor['email']) ?></span>
          <?php endif; ?>
        </p>
      </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a href="<?= e(url('tentor/honor.php')) ?>" class="btn btn-sm btn-outline-secondary fw-semibold">
        <i class="bi bi-receipt me-1"></i>Rekap Payroll
      </a>
      <a href="https://wa.me/<?= e($rawWa) ?>?text=<?= urlencode('Halo Kak ' . $tentor['nama'] . ' 👋 Salam dari admin Bimbel Nalar Cendekia. Ingin koordinasi terkait jadwal dan kegiatan belajar mengajar. Terima kasih ya Kak! ✨') ?>"
         target="_blank" class="btn btn-sm btn-success fw-semibold">
        <i class="bi bi-whatsapp me-1"></i>Chat WA
      </a>
      <a href="<?= e(url('tentor/index.php')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i>Kembali
      </a>
    </div>
  </div>

  <?php if (!empty($tentor['catatan'])): ?>
    <div class="mt-3 pt-3 border-top small text-muted">
      <strong><i class="bi bi-info-circle me-1"></i>Catatan Tentor:</strong> <?= nl2br(e($tentor['catatan'])) ?>
    </div>
  <?php endif; ?>
</div>

<!-- Tab Navigation -->
<ul class="nav nav-tabs border-bottom mb-3" id="tentorTabs" role="tablist">
  <li class="nav-item" role="presentation">
    <button class="nav-link active fw-semibold small" id="tab-kelas" data-bs-toggle="tab" data-bs-target="#content-kelas" type="button" role="tab">
      <i class="bi bi-people-fill me-1 text-primary"></i>Rombel Kelas (<?= count($kelasList) ?>)
    </button>
  </li>
  <li class="nav-item" role="presentation">
    <button class="nav-link fw-semibold small" id="tab-jurnal" data-bs-toggle="tab" data-bs-target="#content-jurnal" type="button" role="tab">
      <i class="bi bi-journal-text me-1 text-success"></i>Jurnal Sesi Mengajar (<?= count($jurnalList) ?>)
    </button>
  </li>
  <li class="nav-item" role="presentation">
    <button class="nav-link fw-semibold small" id="tab-mapel" data-bs-toggle="tab" data-bs-target="#content-mapel" type="button" role="tab">
      <i class="bi bi-journal-check me-1 text-info"></i>Mata Pelajaran (<?= count($mapelList) ?>)
    </button>
  </li>
  <li class="nav-item" role="presentation">
    <button class="nav-link fw-semibold small" id="tab-jadwal" data-bs-toggle="tab" data-bs-target="#content-jadwal" type="button" role="tab">
      <i class="bi bi-calendar3 me-1 text-warning"></i>Jadwal Mingguan (<?= count($jadwalList) ?>)
    </button>
  </li>
  <li class="nav-item" role="presentation">
    <button class="nav-link fw-semibold small" id="tab-honor" data-bs-toggle="tab" data-bs-target="#content-honor" type="button" role="tab">
      <i class="bi bi-cash-coin me-1 text-success"></i>Rekap Slip &amp; Honor (<?= count($honorList) ?>)
    </button>
  </li>
</ul>

<div class="tab-content" id="tentorTabsContent">
  <!-- TAB 1: KELAS YANG DIAJAR -->
  <div class="tab-pane fade show active" id="content-kelas" role="tabpanel">
    <div class="card border-0 shadow-sm p-3">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0 text-dark"><i class="bi bi-collection-fill me-2 text-primary"></i>Daftar Rombel Kelas Asuhan <?= e($tentor['nama']) ?></h6>
        <span class="badge bg-primary-subtle text-primary"><?= count($kelasList) ?> Rombel Aktif</span>
      </div>

      <?php if (empty($kelasList)): ?>
        <div class="text-center py-4 text-muted">
          <i class="bi bi-people fs-2 d-block mb-2 opacity-50"></i>
          Tentor ini belum ditugaskan sebagai pembimbing di kelas manapun.
          <div class="mt-2">
            <a href="<?= e(url('kelas/index.php')) ?>" class="btn btn-sm btn-outline-primary">
              <i class="bi bi-plus-circle me-1"></i>Tugaskan ke Rombel Kelas
            </a>
          </div>
        </div>
      <?php else: ?>
        <div class="row g-2">
          <?php foreach ($kelasList as $k):
            $pct = $k['kapasitas'] > 0 ? min(100, round(($k['jml_siswa'] / $k['kapasitas']) * 100)) : 0;
            $barColor = $pct >= 90 ? 'bg-danger' : ($pct >= 70 ? 'bg-warning' : 'bg-primary');
          ?>
            <div class="col-12 col-md-6 col-lg-4">
              <div class="card h-100 border p-3">
                <div class="d-flex justify-content-between align-items-start mb-2">
                  <span class="badge bg-light text-secondary border"><?= e($k['jenjang_kode']) ?></span>
                  <?php if ($k['aktif']): ?>
                    <span class="badge bg-success-subtle text-success" style="font-size: 0.7rem;">Kelas Aktif</span>
                  <?php else: ?>
                    <span class="badge bg-secondary" style="font-size: 0.7rem;">Nonaktif</span>
                  <?php endif; ?>
                </div>
                <h6 class="fw-bold text-dark mb-1">
                  <a href="<?= e(url('kelas/detail.php?id=' . $k['id'])) ?>" class="text-dark text-decoration-none hover-primary">
                    <?= e($k['nama_kelas']) ?>
                  </a>
                </h6>
                <div class="small text-muted mb-2">
                  <i class="bi bi-geo-alt me-1"></i><?= e($k['ruang'] ?: 'Ruang Belum Diatur') ?> &bull; TA <?= e($k['tahun_ajaran']) ?>
                </div>
                <div class="mt-auto pt-2 border-top">
                  <div class="d-flex justify-content-between small text-muted mb-1">
                    <span>Siswa Terdaftar:</span>
                    <span class="fw-bold text-dark"><?= (int)$k['jml_siswa'] ?> / <?= (int)$k['kapasitas'] ?></span>
                  </div>
                  <div class="progress" style="height: 6px;">
                    <div class="progress-bar <?= $barColor ?>" style="width: <?= $pct ?>%"></div>
                  </div>
                  <div class="mt-2 text-end">
                    <a href="<?= e(url('kelas/detail.php?id=' . $k['id'])) ?>" class="btn btn-xs btn-outline-primary" style="font-size: 0.75rem;">
                      <i class="bi bi-arrow-right-circle me-1"></i>Buka Rombel
                    </a>
                  </div>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- TAB JURNAL: CATATAN MENGAJAR HARIAN -->
  <div class="tab-pane fade" id="content-jurnal" role="tabpanel">
    <div class="card border-0 shadow-sm p-3">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0 text-dark"><i class="bi bi-journal-text me-2 text-success"></i>Riwayat Jurnal Pembahasan &amp; Presensi Kelas</h6>
        <a href="<?= e(url('tentor/portal.php?id=' . $id)) ?>" target="_blank" class="btn btn-xs btn-primary py-1 px-2">
          <i class="bi bi-plus-circle me-1"></i>Tulis Jurnal Baru
        </a>
      </div>

      <?php if (empty($jurnalList)): ?>
        <div class="text-center py-4 text-muted small">
          <i class="bi bi-journal-x fs-2 d-block mb-1 opacity-50"></i>
          Belum ada catatan jurnal mengajar yang diisi untuk tentor ini.
        </div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light text-muted text-uppercase">
              <tr>
                <th style="width: 110px;">Tanggal</th>
                <th>Rombel Kelas</th>
                <th>Materi Pembahasan</th>
                <th style="width: 120px;" class="text-center">Kehadiran</th>
                <th>Catatan Evaluasi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($jurnalList as $jm): ?>
                <tr>
                  <td>
                    <span class="badge bg-light text-dark border">
                      <?= date('d/m/Y', strtotime($jm['tanggal'])) ?>
                    </span>
                    <?php if ($jm['jam_mulai']): ?>
                      <div class="text-muted" style="font-size: 0.7rem;"><?= substr($jm['jam_mulai'], 0, 5) ?> - <?= substr($jm['jam_selesai'], 0, 5) ?></div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div class="fw-bold text-dark"><?= e($jm['nama_kelas'] ?: 'Kelas Kelompok') ?></div>
                    <?php if ($jm['jenjang_kode']): ?>
                      <span class="badge bg-secondary-subtle text-secondary" style="font-size: 0.68rem;"><?= e($jm['jenjang_kode']) ?></span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div class="fw-semibold text-dark"><?= e($jm['materi']) ?></div>
                  </td>
                  <td class="text-center">
                    <span class="badge bg-success-subtle text-success fs-6 px-2 py-1">
                      <?= (int)$jm['jml_siswa_hadir'] ?>/<?= (int)$jm['jml_siswa_total'] ?>
                    </span>
                  </td>
                  <td>
                    <span class="text-muted"><?= e($jm['catatan'] ?: '-') ?></span>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- TAB 2: MATA PELAJARAN DIAMPU -->
  <div class="tab-pane fade" id="content-mapel" role="tabpanel">
    <div class="card border-0 shadow-sm p-3">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0 text-dark"><i class="bi bi-book-half me-2 text-info"></i>Bidang Studi &amp; Mata Pelajaran yang Dikuasai</h6>
      </div>

      <?php if (empty($mapelList)): ?>
        <div class="text-center py-4 text-muted">
          <i class="bi bi-book fs-2 d-block mb-2 opacity-50"></i>
          Belum ada mata pelajaran yang dihubungkan ke tentor ini.
        </div>
      <?php else: ?>
        <div class="row g-2">
          <?php foreach ($mapelList as $mp): ?>
            <div class="col-12 col-sm-6 col-md-4">
              <div class="d-flex align-items-center gap-3 p-3 rounded border bg-light">
                <div class="rounded-circle bg-white text-info shadow-sm p-2 fs-4">
                  <i class="bi bi-mortarboard-fill"></i>
                </div>
                <div>
                  <div class="fw-bold text-dark"><?= e($mp['nama']) ?></div>
                  <div class="small text-muted">
                    <span class="badge bg-secondary-subtle text-secondary"><?= e($mp['jenjang_kode']) ?> - <?= e($mp['jenjang_nama']) ?></span>
                    <?php if ((int)$mp['biaya_tambahan'] > 0): ?>
                      <span class="badge bg-warning-subtle text-warning-emphasis">+Rp <?= number_format((int)$mp['biaya_tambahan'], 0, ',', '.') ?></span>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- TAB 3: JADWAL MENGAJAR MINGGUAN -->
  <div class="tab-pane fade" id="content-jadwal" role="tabpanel">
    <div class="card border-0 shadow-sm">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
          <thead class="table-light text-muted text-uppercase">
            <tr>
              <th style="width: 120px;">Hari</th>
              <th style="width: 140px;">Jam Sesi</th>
              <th>Mata Pelajaran</th>
              <th>Target Kelas / Siswa</th>
              <th>Ruangan</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($jadwalList)): ?>
              <tr>
                <td colspan="6" class="text-center py-4 text-muted">
                  <i class="bi bi-calendar-x fs-2 d-block mb-1 opacity-50"></i>
                  Belum ada slot jadwal mengajar yang tercatat untuk tentor ini.
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($jadwalList as $j): ?>
                <tr>
                  <td>
                    <span class="badge bg-primary-subtle text-primary fw-semibold px-2 py-1">
                      <?= $namaHari[(int)$j['hari']] ?? '-' ?>
                    </span>
                  </td>
                  <td class="font-monospace">
                    <?= substr($j['jam_mulai'], 0, 5) ?> - <?= substr($j['jam_selesai'], 0, 5) ?>
                  </td>
                  <td>
                    <div class="fw-bold text-dark"><?= e($j['nama_mapel']) ?></div>
                  </td>
                  <td>
                    <?php if ($j['nama_kelas']): ?>
                      <span class="badge bg-light text-dark border"><i class="bi bi-people me-1"></i><?= e($j['nama_kelas']) ?></span>
                    <?php elseif ($j['nama_siswa']): ?>
                      <span class="badge bg-light text-dark border"><i class="bi bi-person me-1"></i><?= e($j['nama_siswa']) ?> (Privat)</span>
                    <?php else: ?>
                      <span class="text-muted">-</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <span class="text-muted"><i class="bi bi-geo-alt me-1"></i><?= e($j['ruang'] ?: 'Fleksibel') ?></span>
                  </td>
                  <td class="text-end">
                    <a href="<?= e(url('jadwal/index.php?q=' . urlencode($tentor['nama']))) ?>" class="btn btn-xs btn-outline-secondary">
                      Lihat di Jadwal
                    </a>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- TAB 4: ESTIMASI HONOR & FEE SESI -->
  <div class="tab-pane fade" id="content-honor" role="tabpanel">
    <div class="card border-0 shadow-sm p-3 p-md-4">
      <div class="row g-3 align-items-center mb-4">
        <div class="col-12 col-md-4 text-center border-end-md">
          <div class="small text-muted mb-1">Tarif Honor Per Sesi</div>
          <div class="h3 fw-bold text-success mb-0">Rp <?= number_format((int)$tentor['tarif_per_sesi'], 0, ',', '.') ?></div>
          <span class="text-muted" style="font-size: 0.75rem;">Standar 90 menit per sesi bimbingan</span>
        </div>
        <div class="col-6 col-md-4 text-center border-end-md">
          <div class="small text-muted mb-1">Total Sesi Per Minggu</div>
          <div class="h3 fw-bold text-primary mb-0"><?= $slotPerMinggu ?> Sesi</div>
          <span class="text-muted" style="font-size: 0.75rem;"><?= $slotPerMinggu * 1.5 ?> jam ajar per minggu</span>
        </div>
        <div class="col-6 col-md-4 text-center">
          <div class="small text-muted mb-1">Proyeksi Fee Bulanan</div>
          <div class="h3 fw-bold text-dark mb-0">Rp <?= number_format($estimasiBulan, 0, ',', '.') ?></div>
          <span class="text-muted" style="font-size: 0.75rem;">Estimasi 4 pekan aktif</span>
        </div>
      </div>

      <!-- Histori Slip Honor yang Pernah Diterbitkan -->
      <div class="mt-4 pt-3 border-top">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h6 class="fw-bold mb-0 text-dark"><i class="bi bi-receipt-cutoff me-2 text-primary"></i>Histori Slip Honor yang Diterbitkan</h6>
          <a href="<?= e(url('tentor/honor.php')) ?>" class="btn btn-xs btn-primary py-1 px-2">
            <i class="bi bi-plus-circle me-1"></i>Kelola Payroll Periode Ini
          </a>
        </div>

        <?php if (empty($honorList)): ?>
          <div class="text-center py-3 text-muted small bg-light rounded">
            Belum ada slip honor resmi yang diterbitkan untuk tentor ini.
          </div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
              <thead class="table-light text-muted text-uppercase">
                <tr>
                  <th>No. Slip</th>
                  <th>Periode</th>
                  <th class="text-center">Sesi</th>
                  <th>Tarif / Sesi</th>
                  <th>Total Diterima</th>
                  <th>Status</th>
                  <th class="text-end">Aksi</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($honorList as $hl): ?>
                  <tr>
                    <td>
                      <span class="font-monospace fw-bold text-dark"><?= e($hl['kode_slip']) ?></span>
                    </td>
                    <td><?= date('F Y', strtotime($hl['periode_bulan'] . '-01')) ?></td>
                    <td class="text-center">
                      <span class="badge bg-primary-subtle text-primary"><?= (int)$hl['total_sesi'] ?>x</span>
                    </td>
                    <td>Rp <?= number_format((int)$hl['tarif_per_sesi'], 0, ',', '.') ?></td>
                    <td class="fw-bold text-success fs-6">
                      Rp <?= number_format((int)$hl['total_diterima'], 0, ',', '.') ?>
                    </td>
                    <td>
                      <span class="badge bg-success-subtle text-success border border-success-subtle">
                        <?= ucfirst($hl['status']) ?>
                      </span>
                    </td>
                    <td class="text-end">
                      <a href="<?= e(url('tentor/slip.php?id=' . (int)$hl['id'])) ?>" class="btn btn-xs btn-outline-primary" title="Buka / Cetak Slip">
                        <i class="bi bi-printer me-1"></i>Buka Slip
                      </a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <div class="alert alert-info border-0 d-flex gap-2 mb-0 mt-4 small">
        <i class="bi bi-lightbulb-fill fs-5 flex-shrink-0 text-info"></i>
        <div>
          <strong>Informasi Perhitungan Honor Tentor:</strong>
          Sistem otomatis mengkalkulasi estimasi penghasilan tentor berdasarkan jumlah slot bimbingan yang terjadwal. Pencairan honorarium dihitung dari kehadiran riil dan catatan jurnal mengajar harian tentor.
        </div>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
