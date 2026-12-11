<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/crm_queries.php';

$pdo = db();
$q = input('q');
$fStatus = input('status');
$fKat = input('kategori');
$where = [];
$params = [];
if ($q !== '') { $where[] = '(p.nama_siswa LIKE :q1 OR p.nama_wali LIKE :q2 OR k.deskripsi LIKE :q3)'; $like = '%' . addcslashes($q, '%_\\') . '%'; foreach (['q1', 'q2', 'q3'] as $n) $params[$n] = $like; }
if (in_array($fStatus, ['Baru', 'Diproses', 'Selesai'], true)) { $where[] = 'k.status = :st'; $params['st'] = $fStatus; } else { $fStatus = ''; }
if (in_array($fKat, KATEGORI_KELUHAN, true)) { $where[] = 'k.kategori = :kat'; $params['kat'] = $fKat; } else { $fKat = ''; }
$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$from = 'FROM keluhan k JOIN pelanggan p ON p.id = k.pelanggan_id';

$stmt = $pdo->prepare("SELECT COUNT(*) $from $w");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$perPage = 15;
$pages = max(1, (int) ceil($total / $perPage));
$page = min($pages, max(1, (int) input('page', '1')));
$stmt = $pdo->prepare("SELECT k.*, p.nama_siswa, p.nama_wali $from $w ORDER BY FIELD(k.status, 'Baru', 'Diproses', 'Selesai'), k.tanggal DESC, k.id DESC LIMIT :lim OFFSET :off");
foreach ($params as $n => $v) $stmt->bindValue(':' . $n, $v);
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', ($page - 1) * $perPage, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$st = $pdo->query('SELECT status, COUNT(*) FROM keluhan GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
$siswaList = $pdo->query('SELECT id, nama_siswa, jenjang FROM pelanggan ORDER BY nama_siswa')->fetchAll();
$kelas = ['Baru' => 'bad', 'Diproses' => 'info', 'Selesai' => 'good'];
$qs = static fn(array $extra = []): string => http_build_query(array_filter(array_merge(['q' => $q, 'status' => $fStatus, 'kategori' => $fKat], $extra), static fn($v) => $v !== '' && $v !== null));

$pageTitle = 'Layanan dan Keluhan';
$activeMenu = 'layanan';
$extraJs = ['assets/js/layanan.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <h1 class="h4 fw-bold mb-1">Pusat Layanan &amp; Keluhan Siswa</h1>
    <p class="small text-muted mb-0">Kelola tiket aduan, saran bimbingan belajar, dan permintaan orang tua/siswa hingga tuntas.</p>
  </div>
  <button class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1" type="button" data-bs-toggle="modal" data-bs-target="#tambahModal">
    <i class="bi bi-plus-lg"></i> Catat Keluhan
  </button>
</div>

<section class="stat-grid">
  <?php foreach (['Baru', 'Diproses', 'Selesai'] as $s): ?><div class="card stat-card"><span class="stat-label"><?= $s ?></span><b class="stat-value"><?= (int) ($st[$s] ?? 0) ?></b></div><?php endforeach; ?>
  <div class="card stat-card"><span class="stat-label">Total</span><b class="stat-value"><?= array_sum(array_map('intval', $st)) ?></b></div>
</section>

<div class="card"><div class="card-body">
  <form method="get" class="row g-2 align-items-end mb-3" data-loading>
    <div class="col-12 col-lg-4"><label class="form-label small fw-semibold mb-1" for="q">Cari</label><input type="search" class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Siswa, orang tua, atau isi keluhan"></div>
    <div class="col-6 col-lg-3"><label class="form-label small fw-semibold mb-1" for="fs">Status</label>
      <select class="form-select" id="fs" name="status" onchange="this.form.submit()"><option value="">Semua</option><?php foreach (['Baru', 'Diproses', 'Selesai'] as $s): ?><option <?= $fStatus === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-lg-3"><label class="form-label small fw-semibold mb-1" for="fk">Kategori</label>
      <select class="form-select" id="fk" name="kategori" onchange="this.form.submit()"><option value="">Semua</option><?php foreach (KATEGORI_KELUHAN as $k): ?><option <?= $fKat === $k ? 'selected' : '' ?>><?= e($k) ?></option><?php endforeach; ?></select></div>
    <div class="col-12 col-lg-2 d-flex gap-2"><button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-search me-1"></i>Cari</button>
      <?php if ($where): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('layanan/index.php')) ?>">Reset</a><?php endif; ?></div>
  </form>

  <?php if (!$rows): ?><div class="empty-state"><i class="bi bi-headset"></i>Tidak ada keluhan yang cocok.</div><?php else: ?>
  <div class="table-wrap"><table class="table table-pro align-middle">
    <thead><tr><th>Tanggal</th><th>Siswa / orang tua</th><th>Kategori</th><th>Keluhan</th><th>Status</th><th class="text-end">Aksi</th></tr></thead><tbody>
    <?php foreach ($rows as $k): ?>
      <tr>
        <td class="text-nowrap"><?= e(tanggal_id($k['tanggal'])) ?></td>
        <td><a class="fw-semibold text-decoration-none" href="<?= e(url('pelanggan/detail.php?id=' . (int) $k['pelanggan_id'])) ?>"><?= e($k['nama_siswa']) ?></a><div class="small text-muted"><?= e($k['nama_wali']) ?></div></td>
        <td><?= e($k['kategori']) ?></td>
        <td><?= e(mb_strimwidth($k['deskripsi'], 0, 110, '...', 'UTF-8')) ?><?php if ($k['tindak_lanjut']): ?><div class="small text-muted">Tindak lanjut: <?= e(mb_strimwidth($k['tindak_lanjut'], 0, 90, '...', 'UTF-8')) ?></div><?php endif; ?></td>
        <td><span class="pill <?= $kelas[$k['status']] ?>"><?= e($k['status']) ?></span></td>
        <td class="text-end"><button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#tanganiModal"
            data-id="<?= (int) $k['id'] ?>" data-nama="<?= e($k['nama_siswa']) ?>" data-kategori="<?= e($k['kategori']) ?>" data-deskripsi="<?= e($k['deskripsi']) ?>"
            data-status="<?= e($k['status']) ?>" data-tl="<?= e($k['tindak_lanjut'] ?? '') ?>">Tangani</button></td>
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

<div class="modal fade" id="tambahModal" tabindex="-1" aria-labelledby="tbJudul" aria-hidden="true"><div class="modal-dialog modal-dialog-centered">
  <form method="post" action="<?= e(url('layanan/proses.php')) ?>" class="modal-content needs-validation" data-loading novalidate>
    <?= csrf_field() ?><input type="hidden" name="aksi" value="tambah"><input type="hidden" name="kembali_qs" value="<?= e($qs(['page' => $page > 1 ? $page : ''])) ?>">
    <div class="modal-header border-0 pb-0"><h2 class="modal-title h5" id="tbJudul">Catat keluhan atau permintaan</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
    <div class="modal-body"><div class="row g-3">
      <div class="col-12"><label class="form-label fw-semibold small" for="tbSiswa">Siswa</label>
        <select class="form-select" id="tbSiswa" name="pelanggan_id" required><option value="">Pilih siswa</option><?php foreach ($siswaList as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['nama_siswa']) ?> (<?= e($s['jenjang']) ?>)</option><?php endforeach; ?></select></div>
      <div class="col-md-6"><label class="form-label fw-semibold small" for="tbTanggal">Tanggal</label><input type="date" class="form-control" id="tbTanggal" name="tanggal" max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required></div>
      <div class="col-md-6"><label class="form-label fw-semibold small" for="tbKat">Kategori</label><select class="form-select" id="tbKat" name="kategori" required><?php foreach (KATEGORI_KELUHAN as $k): ?><option><?= e($k) ?></option><?php endforeach; ?></select></div>
      <div class="col-12"><label class="form-label fw-semibold small" for="tbDesk">Deskripsi</label><textarea class="form-control" id="tbDesk" name="deskripsi" rows="4" minlength="5" maxlength="2000" required></textarea><div class="invalid-feedback">Deskripsi wajib diisi (minimal 5 karakter).</div></div>
    </div></div>
    <div class="modal-footer border-0 pt-0"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary" type="submit">Simpan</button></div>
  </form></div></div>

<div class="modal fade" id="tanganiModal" tabindex="-1" aria-labelledby="tgJudul" aria-hidden="true"><div class="modal-dialog modal-dialog-centered">
  <form method="post" action="<?= e(url('layanan/proses.php')) ?>" class="modal-content" data-loading>
    <?= csrf_field() ?><input type="hidden" name="aksi" value="tangani"><input type="hidden" name="id" id="tgId"><input type="hidden" name="kembali_qs" value="<?= e($qs(['page' => $page > 1 ? $page : ''])) ?>">
    <div class="modal-header border-0 pb-0"><h2 class="modal-title h5" id="tgJudul">Tangani keluhan</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
    <div class="modal-body">
      <p class="mb-1"><b id="tgNama"></b> <span class="pill ms-1" id="tgKat"></span></p>
      <p class="small text-muted" id="tgDesk" style="white-space:pre-wrap"></p>
      <div class="mb-3"><label class="form-label fw-semibold small" for="tgStatus">Status</label><select class="form-select" id="tgStatus" name="status"><option>Baru</option><option>Diproses</option><option>Selesai</option></select></div>
      <div><label class="form-label fw-semibold small" for="tgTl">Catatan tindak lanjut</label><textarea class="form-control" id="tgTl" name="tindak_lanjut" rows="3" maxlength="2000"></textarea><div class="form-text">Wajib diisi untuk status Selesai.</div></div>
    </div>
    <div class="modal-footer border-0 pt-0"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary" type="submit">Simpan</button></div>
  </form></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>