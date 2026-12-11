<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/crm_queries.php';

$pdo = db();
$statusList = ['Belum Dihubungi', 'Sudah Dihubungi', 'Kembali Aktif', 'Tidak Berminat'];
$q = input('q');
$fStatus = input('status');
$fAlasan = input('alasan');

$where = [];
$params = [];
if ($q !== '') { $where[] = 'p.nama_siswa LIKE :q'; $params['q'] = '%' . addcslashes($q, '%_\\') . '%'; }
if (in_array($fStatus, $statusList, true)) { $where[] = 'w.status_tindak_lanjut = :st'; $params['st'] = $fStatus; } else { $fStatus = ''; }
if (in_array($fAlasan, ALASAN_BERHENTI, true)) { $where[] = 'w.alasan_berhenti = :al'; $params['al'] = $fAlasan; } else { $fAlasan = ''; }
$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$from = 'FROM winback w JOIN pelanggan p ON p.id = w.pelanggan_id';

$stmt = $pdo->prepare("SELECT COUNT(*) $from $w");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$perPage = 15;
$pages = max(1, (int) ceil($total / $perPage));
$page = min($pages, max(1, (int) input('page', '1')));

$stmt = $pdo->prepare("SELECT w.*, p.nama_siswa, p.jenjang, p.status AS siswa_status, DATEDIFF(CURDATE(), w.tanggal_berhenti) AS hari_berhenti,
        (SELECT MAX(i.tanggal) FROM interaksi i WHERE i.pelanggan_id = w.pelanggan_id) AS kontak_terakhir
    $from $w ORDER BY FIELD(w.status_tindak_lanjut, 'Belum Dihubungi', 'Sudah Dihubungi', 'Tidak Berminat', 'Kembali Aktif'), w.tanggal_berhenti DESC, w.id DESC LIMIT :lim OFFSET :off");
foreach ($params as $k => $v) $stmt->bindValue(':' . $k, $v);
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', ($page - 1) * $perPage, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$st = $pdo->query('SELECT status_tindak_lanjut, COUNT(*) FROM winback GROUP BY status_tindak_lanjut')->fetchAll(PDO::FETCH_KEY_PAIR);
$totalAll = array_sum(array_map('intval', $st));
$kembali = (int) ($st['Kembali Aktif'] ?? 0);
$persen = $totalAll > 0 ? (int) round($kembali / $totalAll * 100) : 0;
$kelas = ['Belum Dihubungi' => 'bad', 'Sudah Dihubungi' => 'info', 'Kembali Aktif' => 'good', 'Tidak Berminat' => ''];
$qs = static fn(array $extra = []): string => http_build_query(array_filter(array_merge(['q' => $q, 'status' => $fStatus, 'alasan' => $fAlasan], $extra), static fn($v) => $v !== '' && $v !== null));

$pageTitle = 'Winback';
$activeMenu = 'winback';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head mb-3">
  <h1 class="h4 fw-bold mb-1">Winback Siswa Nonaktif</h1>
  <p class="small text-muted mb-0">Re-engagement siswa yang telah berhenti bimbingan belajar dengan penawaran program khusus.</p>
</div>

<section class="stat-grid">
  <div class="card stat-card"><span class="stat-label">Belum dihubungi</span><b class="stat-value"><?= (int) ($st['Belum Dihubungi'] ?? 0) ?></b></div>
  <div class="card stat-card"><span class="stat-label">Sudah dihubungi</span><b class="stat-value"><?= (int) ($st['Sudah Dihubungi'] ?? 0) ?></b></div>
  <div class="card stat-card"><span class="stat-label">Kembali aktif</span><b class="stat-value"><?= $kembali ?></b></div>
  <div class="card stat-card"><span class="stat-label">Tidak berminat</span><b class="stat-value"><?= (int) ($st['Tidak Berminat'] ?? 0) ?></b></div>
  <div class="card stat-card"><span class="stat-label">Tingkat kembali aktif</span><b class="stat-value"><?= $persen ?>%</b><span class="stat-sub">dari <?= $totalAll ?> catatan</span></div>
</section>

<div class="card"><div class="card-body">
  <form method="get" class="row g-2 align-items-end mb-3" data-loading>
    <div class="col-12 col-lg-4"><label class="form-label small fw-semibold mb-1" for="q">Cari siswa</label><input type="search" class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama siswa"></div>
    <div class="col-6 col-lg-3"><label class="form-label small fw-semibold mb-1" for="fs">Tindak lanjut</label>
      <select class="form-select" id="fs" name="status" onchange="this.form.submit()"><option value="">Semua</option><?php foreach ($statusList as $s): ?><option <?= $fStatus === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-lg-3"><label class="form-label small fw-semibold mb-1" for="fa">Alasan berhenti</label>
      <select class="form-select" id="fa" name="alasan" onchange="this.form.submit()"><option value="">Semua</option><?php foreach (ALASAN_BERHENTI as $a): ?><option <?= $fAlasan === $a ? 'selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?></select></div>
    <div class="col-12 col-lg-2 d-flex gap-2 align-items-center"><button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-search me-1"></i>Cari</button>
      <?php if ($where): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('winback/index.php')) ?>">Reset</a><?php endif; ?></div>
  </form>

  <?php if (!$rows): ?><div class="empty-state"><i class="bi bi-arrow-counterclockwise"></i>Tidak ada catatan winback yang cocok.</div><?php else: ?>
  <div class="table-wrap"><table class="table table-pro align-middle">
    <thead><tr><th>Siswa</th><th>Berhenti</th><th>Alasan</th><th>Tindak lanjut</th><th>Terakhir dihubungi</th><th class="text-end">Aksi</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><a class="fw-semibold text-decoration-none" href="<?= e(url('winback/detail.php?id=' . (int) $r['id'])) ?>"><?= e($r['nama_siswa']) ?></a><div class="small text-muted"><?= e($r['jenjang']) ?></div></td>
        <td class="text-nowrap"><?= e(tanggal_id($r['tanggal_berhenti'])) ?><?php if ($r['status_tindak_lanjut'] !== 'Kembali Aktif'): ?><div class="small text-muted"><?= (int) $r['hari_berhenti'] ?> hari lalu</div><?php endif; ?></td>
        <td><?= e($r['alasan_berhenti']) ?></td>
        <td><span class="pill <?= $kelas[$r['status_tindak_lanjut']] ?>"><?= e($r['status_tindak_lanjut']) ?></span></td>
        <td class="small text-nowrap"><?= $r['kontak_terakhir'] ? e(tanggal_id($r['kontak_terakhir'])) : '<span class="text-muted">Belum pernah</span>' ?></td>
        <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('winback/detail.php?id=' . (int) $r['id'])) ?>">Kelola</a></td>
      </tr>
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