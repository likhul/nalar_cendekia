<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/poin_functions.php';

$pdo = db();
$tgl = input('tanggal');
$d = DateTime::createFromFormat('Y-m-d', $tgl);
if (!$d || $d->format('Y-m-d') !== $tgl || $tgl > date('Y-m-d')) $tgl = date('Y-m-d');
$q = input('q');
$fStatus = input('status');
if (!in_array($fStatus, ['belum', 'hadir', 'izin', 'sakit', 'alpa'], true)) $fStatus = '';

$where = ["p.status = 'aktif'", 'p.tanggal_daftar <= :tgl2'];
$params = ['tgl' => $tgl, 'tgl2' => $tgl];
if ($q !== '') {
    $where[] = '(p.nama_siswa LIKE :q1 OR m.nomor_member LIKE :q2)';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $params['q1'] = $like;
    $params['q2'] = $like;
}
if ($fStatus === 'belum') $where[] = 'pr.id IS NULL';
elseif ($fStatus !== '') { $where[] = 'pr.status = :st'; $params['st'] = $fStatus; }
$w = 'WHERE ' . implode(' AND ', $where);
$from = 'FROM pelanggan p LEFT JOIN presensi pr ON pr.pelanggan_id = p.id AND pr.tanggal = :tgl LEFT JOIN membership m ON m.pelanggan_id = p.id';

$stmt = $pdo->prepare("SELECT COUNT(*) $from $w");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$perPage = 15;
$pages = max(1, (int) ceil($total / $perPage));
$page = min($pages, max(1, (int) input('page', '1')));

$stmt = $pdo->prepare("SELECT p.id, p.nama_siswa, p.jenjang, m.nomor_member, m.status AS member_status, pr.status AS st, pr.metode $from $w
                       ORDER BY (pr.id IS NULL) DESC, p.nama_siswa LIMIT :lim OFFSET :off");
foreach ($params as $k => $v) $stmt->bindValue(':' . $k, $v);
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', ($page - 1) * $perPage, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT pr.status, COUNT(*) FROM presensi pr JOIN pelanggan p ON p.id = pr.pelanggan_id WHERE pr.tanggal = ? AND p.status = 'aktif' GROUP BY pr.status");
$stmt->execute([$tgl]);
$hit = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
$stmt = $pdo->prepare("SELECT COUNT(*) FROM pelanggan p WHERE p.status = 'aktif' AND p.tanggal_daftar <= ?");
$stmt->execute([$tgl]);
$totalAktif = (int) $stmt->fetchColumn();
$sudah = array_sum(array_map('intval', $hit));

$qs = static fn(array $extra = []): string => http_build_query(array_filter(
    array_merge(['tanggal' => $tgl, 'q' => $q, 'status' => $fStatus], $extra),
    static fn($v) => $v !== '' && $v !== null
));

$kelas = ['hadir' => 'good', 'izin' => 'info', 'sakit' => 'info', 'alpa' => 'bad'];
$poinHadir = pengaturan_int('poin_hadir', 1);

$pageTitle = 'Presensi Siswa';
$activeMenu = 'presensi';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <h1 class="h4 fw-bold mb-1">Presensi Siswa</h1>
    <p class="small text-muted mb-0">Catat kehadiran harian siswa bimbel. Siswa aktif &amp; member otomatis memperoleh <?= $poinHadir ?> Nalar Poin.</p>
  </div>
  <?php if (is_file(ROOT_PATH . '/scan/index.php')): ?>
    <a class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1" href="<?= e(url('scan/index.php')) ?>">
      <i class="bi bi-qr-code-scan"></i> Scan Kartu Member
    </a>
  <?php endif; ?>
</div>

<section class="stat-grid mb-3">
  <div class="card stat-card py-2 px-3">
    <span class="stat-label">Siswa Aktif</span>
    <b class="stat-value text-primary"><?= $totalAktif ?></b>
    <span class="stat-sub"><?= $sudah ?> sudah dicatat</span>
  </div>
  <div class="card stat-card py-2 px-3">
    <span class="stat-label">Hadir</span>
    <b class="stat-value text-success"><?= (int) ($hit['hadir'] ?? 0) ?></b>
    <span class="stat-sub"><?= $sudah > 0 ? round(((int)($hit['hadir'] ?? 0) / $sudah) * 100) : 0 ?>% dari yg tercatat</span>
  </div>
  <div class="card stat-card py-2 px-3">
    <span class="stat-label">Izin / Sakit</span>
    <b class="stat-value text-info-emphasis"><?= (int) ($hit['izin'] ?? 0) + (int) ($hit['sakit'] ?? 0) ?></b>
    <span class="stat-sub"><?= (int)($hit['izin'] ?? 0) ?> Izin &middot; <?= (int)($hit['sakit'] ?? 0) ?> Sakit</span>
  </div>
  <div class="card stat-card py-2 px-3">
    <span class="stat-label">Alpa</span>
    <b class="stat-value text-danger"><?= (int) ($hit['alpa'] ?? 0) ?></b>
    <span class="stat-sub">Tanpa keterangan</span>
  </div>
  <div class="card stat-card py-2 px-3">
    <span class="stat-label">Belum Dicatat</span>
    <b class="stat-value text-secondary"><?= max(0, $totalAktif - $sudah) ?></b>
    <span class="stat-sub">Sisa siswa hari ini</span>
  </div>
</section>

<div class="card mb-3"><div class="card-body">
  <form method="get" class="row g-2 align-items-end" data-loading>
    <div class="col-6 col-lg-3">
      <label class="form-label small fw-semibold mb-1" for="tanggal">Tanggal Sesi</label>
      <input type="date" class="form-control form-control-sm" id="tanggal" name="tanggal" max="<?= date('Y-m-d') ?>" value="<?= e($tgl) ?>" onchange="this.form.submit()">
    </div>
    <div class="col-6 col-lg-2">
      <label class="form-label small fw-semibold mb-1" for="fs">Filter Status</label>
      <select class="form-select form-select-sm" id="fs" name="status" onchange="this.form.submit()">
        <option value="">Semua Siswa</option>
        <?php foreach (['belum' => 'Belum dicatat', 'hadir' => 'Hadir', 'izin' => 'Izin', 'sakit' => 'Sakit', 'alpa' => 'Alpa'] as $k => $lbl): ?>
          <option value="<?= $k ?>" <?= $fStatus === $k ? 'selected' : '' ?>><?= $lbl ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-lg-4">
      <label class="form-label small fw-semibold mb-1" for="q">Pencarian</label>
      <input type="search" class="form-control form-control-sm" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama siswa atau nomor member...">
    </div>
    <div class="col-12 col-lg-3 d-flex gap-2">
      <button class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1" type="submit">
        <i class="bi bi-search"></i> Cari
      </button>
      <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('aktivitas/presensi.php')) ?>">Hari Ini</a>
      <?php if ($q !== '' || $fStatus !== '' || $tgl !== date('Y-m-d')): ?>
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('aktivitas/presensi.php')) ?>">Reset</a>
      <?php endif; ?>
    </div>
  </form>
</div></div>

<div class="card"><div class="card-body p-0">
  <div class="p-3 d-flex justify-content-between align-items-center border-bottom bg-light bg-opacity-50">
    <span class="small fw-semibold text-secondary">
      <i class="bi bi-calendar3 me-1"></i> <?= e(tanggal_id($tgl)) ?>
    </span>
    <span class="small text-muted"><?= $total ?> siswa terdaftar</span>
  </div>

  <?php if (!$rows): ?>
    <div class="empty-state py-5"><i class="bi bi-calendar-x mb-2"></i>Tidak ada siswa yang cocok dengan filter presensi.</div>
  <?php else: ?>
  <div class="table-wrap border-0">
    <table class="table table-pro align-middle mb-0">
      <thead>
        <tr>
          <th>Siswa</th>
          <th>Membership</th>
          <th>Status Presensi</th>
          <th class="text-end" style="min-width: 220px;">Catat Kehadiran</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td>
            <div class="d-flex align-items-center gap-2">
              <span class="avatar-circle"><?= e(mb_strtoupper(mb_substr($r['nama_siswa'], 0, 2))) ?></span>
              <div>
                <a class="fw-bold text-decoration-none text-dark hover-primary" href="<?= e(url('pelanggan/detail.php?id=' . (int) $r['id'])) ?>">
                  <?= e($r['nama_siswa']) ?>
                </a>
                <div class="small text-muted"><?= e($r['jenjang']) ?></div>
              </div>
            </div>
          </td>
          <td>
            <?php if ($r['nomor_member']): ?>
              <span class="font-monospace small"><?= e($r['nomor_member']) ?></span>
              <?php if ($r['member_status'] !== 'aktif'): ?>
                <span class="pill bad ms-1" style="font-size: 0.68rem;">Nonaktif</span>
              <?php endif; ?>
            <?php else: ?>
              <span class="text-muted small">-</span>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($r['st']): ?>
              <span class="pill <?= e($kelas[$r['st']]) ?>">
                <i class="bi <?= $r['st'] === 'hadir' ? 'bi-check-circle-fill' : ($r['st'] === 'alpa' ? 'bi-x-circle-fill' : 'bi-info-circle-fill') ?>"></i>
                <?= e(ucfirst($r['st'])) ?>
              </span>
              <span class="small text-muted ms-1" style="font-size: 0.72rem;">(<?= e($r['metode']) ?>)</span>
            <?php else: ?>
              <span class="badge bg-light text-secondary border fw-normal">Belum dicatat</span>
            <?php endif; ?>
          </td>
          <td class="text-end text-nowrap">
            <?php if (!$r['st']): ?>
              <form method="post" action="<?= e(url('aktivitas/proses.php')) ?>" class="d-inline" data-loading>
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="presensi">
                <input type="hidden" name="pelanggan_id" value="<?= (int) $r['id'] ?>">
                <input type="hidden" name="tanggal" value="<?= e($tgl) ?>">
                <input type="hidden" name="kembali_qs" value="<?= e($qs(['page' => $page > 1 ? $page : ''])) ?>">
                
                <div class="btn-group-presensi">
                  <button class="btn btn-hadir" name="status" value="hadir" type="submit" title="Catat Hadir">
                    <i class="bi bi-check-lg text-success"></i> Hadir
                  </button>
                  <button class="btn btn-izin" name="status" value="izin" type="submit" title="Catat Izin">
                    Izin
                  </button>
                  <button class="btn btn-sakit" name="status" value="sakit" type="submit" title="Catat Sakit">
                    Sakit
                  </button>
                  <button class="btn btn-alpa" name="status" value="alpa" type="submit" title="Catat Alpa">
                    <i class="bi bi-x-lg text-danger"></i> Alpa
                  </button>
                </div>
              </form>
            <?php else: ?>
              <div class="d-inline-flex align-items-center gap-1 text-muted small">
                <i class="bi bi-check2 text-success"></i> Tercatat
              </div>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php if ($pages > 1): ?>
  <div class="p-3 border-top">
    <nav aria-label="Halaman">
      <ul class="pagination pagination-sm justify-content-center mb-0">
        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="?<?= e($qs(['page' => $page - 1])) ?>">&laquo;</a></li>
        <?php for ($i = 1; $i <= $pages; $i++): ?>
          <li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= e($qs(['page' => $i])) ?>"><?= $i ?></a></li>
        <?php endfor; ?>
        <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>"><a class="page-link" href="?<?= e($qs(['page' => $page + 1])) ?>">&raquo;</a></li>
      </ul>
    </nav>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div></div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
