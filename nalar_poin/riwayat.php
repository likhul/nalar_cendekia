<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/poin_functions.php';

$pdo = db();
$q = input('q');
$fJenis = input('jenis');
$fMember = (int) input('membership_id');
$dari = input('dari');
$sampai = input('sampai');
$validTgl = static fn(string $s): bool => ($d = DateTime::createFromFormat('Y-m-d', $s)) !== false && $d->format('Y-m-d') === $s;

$where = [];
$params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(p.nama_siswa LIKE :q1 OR m.nomor_member LIKE :q2)';
    $params['q1'] = $like; $params['q2'] = $like;
}
if (isset(LABEL_JENIS_POIN[$fJenis])) { $where[] = 'x.jenis = :jenis'; $params['jenis'] = $fJenis; } else { $fJenis = ''; }
if ($fMember > 0) { $where[] = 'x.membership_id = :mid'; $params['mid'] = $fMember; }
if ($dari !== '' && $validTgl($dari)) { $where[] = 'x.created_at >= :dari'; $params['dari'] = $dari . ' 00:00:00'; } else { $dari = ''; }
if ($sampai !== '' && $validTgl($sampai)) { $where[] = 'x.created_at <= :sampai'; $params['sampai'] = $sampai . ' 23:59:59'; } else { $sampai = ''; }
$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$from = 'FROM poin x JOIN membership m ON m.id = x.membership_id JOIN pelanggan p ON p.id = m.pelanggan_id LEFT JOIN users u ON u.id = x.dicatat_oleh';

$stmt = $pdo->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(CASE WHEN x.jumlah > 0 THEN x.jumlah END), 0) AS masuk, COALESCE(-SUM(CASE WHEN x.jumlah < 0 THEN x.jumlah END), 0) AS keluar $from $w");
$stmt->execute($params);
$ring = $stmt->fetch();
$total = (int) $ring['n'];
$perPage = 15;
$pages = max(1, (int) ceil($total / $perPage));
$page = min($pages, max(1, (int) input('page', '1')));

$stmt = $pdo->prepare("SELECT x.*, m.nomor_member, p.nama_siswa, u.nama AS petugas $from $w ORDER BY x.id DESC LIMIT :lim OFFSET :off");
foreach ($params as $k => $v) $stmt->bindValue(':' . $k, $v);
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', ($page - 1) * $perPage, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$namaMember = '';
if ($fMember > 0) {
    $s = $pdo->prepare('SELECT p.nama_siswa FROM membership m JOIN pelanggan p ON p.id = m.pelanggan_id WHERE m.id = ?');
    $s->execute([$fMember]);
    $namaMember = (string) $s->fetchColumn();
}
$qs = static fn(array $extra = []): string => http_build_query(array_filter(
    array_merge(['q' => $q, 'jenis' => $fJenis, 'membership_id' => $fMember ?: '', 'dari' => $dari, 'sampai' => $sampai], $extra), static fn($v) => $v !== '' && $v !== null));

$pageTitle = 'Riwayat Poin';
$activeMenu = 'nalar_poin';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <h1 class="h4 fw-bold mb-1">Riwayat Poin &amp; Transaksi</h1>
    <p class="small text-muted mb-0"><?= $namaMember !== '' ? 'Log transaksi poin siswa ' . e($namaMember) . '.' : 'Daftar audit penambahan dan penggunaan reward poin member.' ?></p>
  </div>
  <a class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1" href="<?= e(url('nalar_poin/tukar_poin.php' . ($fMember ? '?membership_id=' . $fMember : ''))) ?>">
    <i class="bi bi-gift"></i> Tukar Poin
  </a>
</div>

<div class="card"><div class="card-body">
  <form method="get" class="row g-2 align-items-end mb-3" data-loading>
    <?php if ($fMember): ?><input type="hidden" name="membership_id" value="<?= $fMember ?>"><?php endif; ?>
    <div class="col-12 col-lg-3"><label class="form-label small fw-semibold mb-1" for="q">Cari</label>
      <input type="search" class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama atau nomor member"></div>
    <div class="col-6 col-lg-3"><label class="form-label small fw-semibold mb-1" for="jenis">Jenis</label>
      <select class="form-select" id="jenis" name="jenis" onchange="this.form.submit()"><option value="">Semua</option>
        <?php foreach (LABEL_JENIS_POIN as $k => $lbl): ?><option value="<?= $k ?>" <?= $fJenis === $k ? 'selected' : '' ?>><?= e($lbl) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-lg-2"><label class="form-label small fw-semibold mb-1" for="dari">Dari</label><input type="date" class="form-control" id="dari" name="dari" value="<?= e($dari) ?>"></div>
    <div class="col-6 col-lg-2"><label class="form-label small fw-semibold mb-1" for="sampai">Sampai</label><input type="date" class="form-control" id="sampai" name="sampai" value="<?= e($sampai) ?>"></div>
    <div class="col-6 col-lg-2 d-flex gap-2"><button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-search me-1"></i>Cari</button>
      <?php if ($where): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('nalar_poin/riwayat.php')) ?>">Reset</a><?php endif; ?></div>
  </form>
  <p class="small text-muted"><?= $total ?> transaksi &middot; masuk <b class="text-success">+<?= (int) $ring['masuk'] ?></b> &middot; keluar <b class="text-danger">-<?= (int) $ring['keluar'] ?></b></p>

  <?php if (!$rows): ?><div class="empty-state"><i class="bi bi-clock-history"></i>Tidak ada transaksi poin yang cocok.</div><?php else: ?>
  <div class="table-wrap"><table class="table table-pro align-middle">
    <thead><tr><th>Waktu</th><th>Member</th><th>Jenis</th><th>Keterangan</th><th class="text-end">Poin</th><th>Dicatat oleh</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td class="text-nowrap"><?= e(tanggal_id($r['created_at'], true)) ?></td>
          <td><b><?= e($r['nama_siswa']) ?></b><div class="small text-muted"><?= e($r['nomor_member']) ?></div></td>
          <td><span class="pill <?= (int) $r['jumlah'] < 0 ? 'bad' : 'info' ?>"><?= e(LABEL_JENIS_POIN[$r['jenis']] ?? $r['jenis']) ?></span></td>
          <td><?= e($r['keterangan'] ?? '-') ?></td>
          <td class="text-end fw-bold <?= (int) $r['jumlah'] >= 0 ? 'text-success' : 'text-danger' ?>"><?= (int) $r['jumlah'] >= 0 ? '+' : '' ?><?= (int) $r['jumlah'] ?></td>
          <td class="small"><?= e($r['petugas'] ?? 'Sistem') ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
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
