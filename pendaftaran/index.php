<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

$pdo = db();

$fStatus = input('status');
$q       = input('q');
if (!in_array($fStatus, ['draft','aktif','selesai','batal'], true)) $fStatus = '';

$where  = [];
$params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(pl.nama_siswa LIKE :q1 OR pl.nama_wali LIKE :q2 OR pb.nama_paket LIKE :q3)';
    $params['q1'] = $params['q2'] = $params['q3'] = $like;
}
if ($fStatus !== '') { $where[] = 'd.status = :st'; $params['st'] = $fStatus; }
$w    = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$from = 'FROM pendaftaran d
         JOIN pelanggan pl ON pl.id = d.pelanggan_id
         LEFT JOIN paket_bimbel pb ON pb.id = d.paket_id
         JOIN jenjang_pendidikan j ON j.id = d.jenjang_id';

$stmt = $pdo->prepare("SELECT COUNT(*) $from $w");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();

$perPage = 15;
$pages   = max(1, (int) ceil($total / $perPage));
$page    = min($pages, max(1, (int) input('page', '1')));

$stmt = $pdo->prepare("
    SELECT d.id, d.status, d.tanggal_mulai, d.tanggal_selesai,
           d.harga_paket_snapshot, d.total_mapel_tambahan,
           pl.nama_siswa, pl.id AS pelanggan_id,
           pb.nama_paket, j.kode AS jenjang_kode,
           (SELECT COUNT(*) FROM pendaftaran_mapel pm WHERE pm.pendaftaran_id = d.id AND pm.is_paket = 0) AS jml_tambahan
    $from $w
    ORDER BY FIELD(d.status,'draft','aktif','selesai','batal'), d.id DESC
    LIMIT :lim OFFSET :off
");
foreach ($params as $k => $v) $stmt->bindValue(':' . $k, $v);
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', ($page - 1) * $perPage, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

// Ringkasan per status
$ring = $pdo->query("SELECT status, COUNT(*) AS n FROM pendaftaran GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);

$statusKelas = ['draft'=>'secondary','aktif'=>'success','selesai'=>'info','batal'=>'danger'];
$qs = fn(array $ex=[]) => http_build_query(array_filter(array_merge(['q'=>$q,'status'=>$fStatus],$ex),fn($v)=>$v!==''));

$pageTitle  = 'Pendaftaran';
$activeMenu = 'pendaftaran';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <h1 class="h4 fw-bold mb-1">Pendaftaran Paket Belajar</h1>
    <p class="small text-muted mb-0">Pendaftaran siswa ke paket bimbel dan mata pelajaran tambahan dengan penguncian tarif resmi.</p>
  </div>
  <a href="<?= e(url('pendaftaran/form.php')) ?>" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1">
    <i class="bi bi-plus-lg"></i> Pendaftaran Baru
  </a>
</div>

<!-- Stat status -->
<section class="stat-grid mb-3">
  <?php foreach (['draft'=>'Draf','aktif'=>'Aktif','selesai'=>'Selesai','batal'=>'Dibatalkan'] as $k=>$lbl): ?>
  <div class="card stat-card">
    <span class="stat-label"><?= $lbl ?></span>
    <b class="stat-value"><?= (int)($ring[$k]??0) ?></b>
  </div>
  <?php endforeach; ?>
</section>

<!-- Filter -->
<div class="card mb-3"><div class="card-body py-2">
  <form method="get" class="row g-2 align-items-end">
    <div class="col-12 col-lg-5">
      <input type="search" class="form-control form-control-sm" name="q" value="<?= e($q) ?>" placeholder="Cari nama siswa, wali, atau paket…">
    </div>
    <div class="col-6 col-lg-3">
      <select class="form-select form-select-sm" name="status" onchange="this.form.submit()">
        <option value="">Semua status</option>
        <?php foreach (['draft'=>'Draf','aktif'=>'Aktif','selesai'=>'Selesai','batal'=>'Dibatalkan'] as $k=>$lbl): ?>
        <option value="<?= $k ?>" <?= $fStatus===$k?'selected':'' ?>><?= $lbl ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-lg-2 d-flex gap-1">
      <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-search"></i></button>
      <?php if ($where): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('pendaftaran/index.php')) ?>">Reset</a><?php endif; ?>
    </div>
  </form>
</div></div>

<div class="card"><div class="card-body">
  <?php if (!$rows): ?>
    <div class="empty-state"><i class="bi bi-clipboard-check"></i>Belum ada data pendaftaran.</div>
  <?php else: ?>
  <div class="table-wrap"><table class="table table-pro align-middle">
    <thead><tr>
      <th>Siswa</th><th>Paket</th><th>Jenjang</th>
      <th class="text-end">Total / Bulan</th>
      <th class="text-center">Mapel Tambahan</th>
      <th>Mulai</th>
      <th class="text-center">Status</th>
      <th class="text-end">Aksi</th>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
    <?php $total_bln = (int)$r['harga_paket_snapshot'] + (int)$r['total_mapel_tambahan']; ?>
    <tr>
      <td class="fw-semibold">
        <a href="<?= e(url('pelanggan/detail.php?id='.(int)$r['pelanggan_id'])) ?>" class="text-decoration-none">
          <?= e($r['nama_siswa']) ?>
        </a>
      </td>
      <td>
        <?php if ($r['nama_paket']): ?>
          <?= e($r['nama_paket']) ?>
        <?php else: ?>
          <span class="badge bg-secondary-subtle text-secondary border">Non-Paket / Les Satuan</span>
        <?php endif; ?>
      </td>
      <td><span class="badge bg-primary"><?= e($r['jenjang_kode']) ?></span></td>
      <td class="text-end fw-semibold"><?= e(rupiah($total_bln)) ?></td>
      <td class="text-center">
        <?= (int)$r['jml_tambahan'] > 0
          ? '<span class="badge bg-info text-dark">'.(int)$r['jml_tambahan'].' mapel</span>'
          : '<span class="text-muted small">—</span>' ?>
      </td>
      <td class="small"><?= e(tanggal_id($r['tanggal_mulai'])) ?></td>
      <td class="text-center">
        <span class="badge bg-<?= $statusKelas[$r['status']] ?>-subtle text-<?= $statusKelas[$r['status']] ?>">
          <?= ucfirst($r['status']) ?>
        </span>
      </td>
      <td class="text-end">
        <a href="<?= e(url('pendaftaran/detail.php?id='.(int)$r['id'])) ?>"
           class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye"></i></a>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <!-- Paginasi -->
  <?php if ($pages > 1): ?>
  <nav class="mt-3"><ul class="pagination pagination-sm justify-content-center mb-0">
    <?php for ($i = 1; $i <= $pages; $i++): ?>
    <li class="page-item <?= $i===$page?'active':'' ?>">
      <a class="page-link" href="?<?= e($qs(['page'=>$i])) ?>"><?= $i ?></a>
    </li>
    <?php endfor; ?>
  </ul></nav>
  <?php endif; ?>
  <?php endif; ?>
</div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
