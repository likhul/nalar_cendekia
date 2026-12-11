<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

$pdo = db();
$q = input('q');
$fLevel = (int) input('level');
$fStatus = input('status');

$where = [];
$params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(p.nama_siswa LIKE :q1 OR m.nomor_member LIKE :q2)';
    $params['q1'] = $like;
    $params['q2'] = $like;
}
if ($fLevel > 0) { $where[] = 'm.level_id = :level'; $params['level'] = $fLevel; }
if (in_array($fStatus, ['aktif', 'nonaktif'], true)) { $where[] = 'm.status = :status'; $params['status'] = $fStatus; } else { $fStatus = ''; }
$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$from = 'FROM membership m JOIN pelanggan p ON p.id = m.pelanggan_id JOIN level_member l ON l.id = m.level_id';

$stmt = $pdo->prepare("SELECT COUNT(*) $from $w");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$perPage = 10;
$pages = max(1, (int) ceil($total / $perPage));
$page = min($pages, max(1, (int) input('page', '1')));

$stmt = $pdo->prepare("SELECT m.*, p.nama_siswa, p.jenjang, l.nama_level $from $w ORDER BY m.id DESC LIMIT :lim OFFSET :off");
foreach ($params as $k => $v) $stmt->bindValue(':' . $k, $v);
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', ($page - 1) * $perPage, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$levels = $pdo->query('SELECT l.id, l.nama_level, COUNT(m.id) AS jumlah FROM level_member l LEFT JOIN membership m ON m.level_id = l.id AND m.status = \'aktif\' GROUP BY l.id, l.nama_level, l.min_poin ORDER BY l.min_poin')->fetchAll();
$totalMember = (int) $pdo->query('SELECT COUNT(*) FROM membership')->fetchColumn();
$memberAktif = (int) $pdo->query("SELECT COUNT(*) FROM membership WHERE status = 'aktif'")->fetchColumn();
$qs = static fn(array $extra = []): string => http_build_query(array_filter(
    array_merge(['q' => $q, 'level' => $fLevel ?: '', 'status' => $fStatus], $extra), static fn($v) => $v !== '' && $v !== null));

$pageTitle = 'Membership';
$activeMenu = 'membership';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <h1 class="h4 fw-bold mb-1">Keanggotaan Nalar Poin</h1>
    <p class="small text-muted mb-0">Daftar member aktif, level loyalitas, saldo poin siswa, dan status membership.</p>
  </div>
  <a class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1" href="<?= e(url('membership/tambah.php')) ?>">
    <i class="bi bi-plus-lg"></i> Daftarkan Member
  </a>
</div>

<section class="stat-grid">
  <div class="card stat-card"><span class="stat-label">Total member</span><b class="stat-value"><?= $totalMember ?></b><span class="stat-sub"><?= $memberAktif ?> aktif</span></div>
  <?php foreach ($levels as $lv): ?>
    <div class="card stat-card"><span class="stat-label">Member <?= e($lv['nama_level']) ?></span><b class="stat-value"><?= (int) $lv['jumlah'] ?></b><span class="stat-sub">aktif</span></div>
  <?php endforeach; ?>
</section>

<div class="card"><div class="card-body">
  <form method="get" class="row g-2 align-items-end mb-3" data-loading>
    <div class="col-12 col-lg-5">
      <label class="form-label small fw-semibold mb-1" for="q">Cari / cek status</label>
      <input type="search" class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama siswa atau nomor member">
    </div>
    <div class="col-6 col-lg-2">
      <label class="form-label small fw-semibold mb-1" for="fl">Level</label>
      <select class="form-select" id="fl" name="level" onchange="this.form.submit()">
        <option value="">Semua</option>
        <?php foreach ($levels as $lv): ?><option value="<?= (int) $lv['id'] ?>" <?= $fLevel === (int) $lv['id'] ? 'selected' : '' ?>><?= e($lv['nama_level']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-lg-2">
      <label class="form-label small fw-semibold mb-1" for="fs">Status</label>
      <select class="form-select" id="fs" name="status" onchange="this.form.submit()">
        <option value="">Semua</option>
        <option value="aktif" <?= $fStatus === 'aktif' ? 'selected' : '' ?>>Aktif</option>
        <option value="nonaktif" <?= $fStatus === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
      </select>
    </div>
    <div class="col-12 col-lg-3 d-flex gap-2 align-items-center">
      <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-search me-1"></i>Cari</button>
      <?php if ($where): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('membership/index.php')) ?>">Reset</a><?php endif; ?>
      <span class="small text-muted ms-auto"><?= $total ?> member</span>
    </div>
  </form>

  <?php if (!$rows): ?>
    <div class="empty-state"><i class="bi bi-credit-card-2-front"></i>Tidak ada member yang cocok.</div>
  <?php else: ?>
  <div class="table-wrap"><table class="table table-pro align-middle">
    <thead><tr><th>Nomor member</th><th>Siswa</th><th>Level</th><th class="text-end">Saldo poin</th><th>Status</th><th>Bergabung</th><th class="text-end">Aksi</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="fw-bold text-nowrap"><?= e($r['nomor_member']) ?></td>
        <td><a class="text-decoration-none fw-semibold" href="<?= e(url('pelanggan/detail.php?id=' . (int) $r['pelanggan_id'])) ?>"><?= e($r['nama_siswa']) ?></a><div class="small text-muted"><?= e($r['jenjang']) ?></div></td>
        <td><span class="pill <?= e(strtolower($r['nama_level'])) ?>"><?= e($r['nama_level']) ?></span></td>
        <td class="text-end fw-bold"><?= (int) $r['saldo_poin'] ?></td>
        <td><span class="pill <?= $r['status'] === 'aktif' ? 'good' : 'bad' ?>"><?= $r['status'] === 'aktif' ? 'Aktif' : 'Nonaktif' ?></span></td>
        <td class="text-nowrap"><?= e(tanggal_id($r['tanggal_daftar'])) ?></td>
        <td class="text-end text-nowrap">
          <a class="btn btn-sm btn-outline-primary" href="<?= e(url('membership/kartu_member.php?id=' . (int) $r['id'])) ?>" title="Kartu member"><i class="bi bi-qr-code"></i></a>
          <?php if (is_admin()): $baru = $r['status'] === 'aktif' ? 'nonaktif' : 'aktif'; ?>
          <form method="post" action="<?= e(url('membership/proses.php')) ?>" class="d-inline" data-loading
                data-confirm="<?= $baru === 'nonaktif' ? 'Nonaktifkan membership ' . e($r['nomor_member']) . '? Poin tidak akan bertambah selama nonaktif.' : 'Aktifkan kembali membership ' . e($r['nomor_member']) . '?' ?>">
            <?= csrf_field() ?><input type="hidden" name="aksi" value="status"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="status" value="<?= $baru ?>">
            <button class="btn btn-sm btn-outline-<?= $baru === 'nonaktif' ? 'danger' : 'success' ?>" type="submit" title="<?= $baru === 'nonaktif' ? 'Nonaktifkan' : 'Aktifkan' ?>"><i class="bi bi-<?= $baru === 'nonaktif' ? 'slash-circle' : 'check-circle' ?>"></i></button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if ($pages > 1): ?>
  <nav class="mt-3" aria-label="Halaman"><ul class="pagination pagination-sm justify-content-center mb-0">
    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="?<?= e($qs(['page' => $page - 1])) ?>">&laquo;</a></li>
    <?php for ($i = 1; $i <= $pages; $i++): ?><li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= e($qs(['page' => $i])) ?>"><?= $i ?></a></li><?php endfor; ?>
    <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>"><a class="page-link" href="?<?= e($qs(['page' => $page + 1])) ?>">&raquo;</a></li>
  </ul></nav>
  <?php endif; ?>
  <?php endif; ?>
</div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
