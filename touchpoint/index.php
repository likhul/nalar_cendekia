<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/crm_queries.php';

$pdo = db();
$q = input('q');
$fJenis = input('jenis');
$fSubjek = input('subjek');
$fPel = (int) input('pelanggan_id');
$fCalon = (int) input('calon_id');
$dari = input('dari');
$sampai = input('sampai');
$tglOk = static fn(string $s): bool => ($d = DateTime::createFromFormat('Y-m-d', $s)) !== false && $d->format('Y-m-d') === $s;

$where = [];
$params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(p.nama_siswa LIKE :q1 OR c.nama_siswa LIKE :q2 OR i.catatan LIKE :q3)';
    foreach (['q1', 'q2', 'q3'] as $k) $params[$k] = $like;
}
if (in_array($fJenis, JENIS_INTERAKSI, true)) { $where[] = 'i.jenis = :jenis'; $params['jenis'] = $fJenis; } else { $fJenis = ''; }
if ($fSubjek === 'siswa') $where[] = 'i.pelanggan_id IS NOT NULL'; elseif ($fSubjek === 'calon') $where[] = 'i.calon_id IS NOT NULL'; else $fSubjek = '';
if ($fPel > 0) { $where[] = 'i.pelanggan_id = :pel'; $params['pel'] = $fPel; }
if ($fCalon > 0) { $where[] = 'i.calon_id = :calon'; $params['calon'] = $fCalon; }
if ($dari !== '' && $tglOk($dari)) { $where[] = 'i.tanggal >= :dari'; $params['dari'] = $dari . ' 00:00:00'; } else { $dari = ''; }
if ($sampai !== '' && $tglOk($sampai)) { $where[] = 'i.tanggal <= :sampai'; $params['sampai'] = $sampai . ' 23:59:59'; } else { $sampai = ''; }
$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$from = 'FROM interaksi i LEFT JOIN pelanggan p ON p.id = i.pelanggan_id LEFT JOIN calon_pelanggan c ON c.id = i.calon_id LEFT JOIN users u ON u.id = i.dicatat_oleh';

$stmt = $pdo->prepare("SELECT COUNT(*) $from $w");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$perPage = 15;
$pages = max(1, (int) ceil($total / $perPage));
$page = min($pages, max(1, (int) input('page', '1')));

$stmt = $pdo->prepare("SELECT i.*, p.nama_siswa AS nama_pel, c.nama_siswa AS nama_calon, c.pelanggan_id AS calon_jadi_siswa, u.nama AS petugas $from $w ORDER BY i.tanggal DESC, i.id DESC LIMIT :lim OFFSET :off");
foreach ($params as $k => $v) $stmt->bindValue(':' . $k, $v);
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', ($page - 1) * $perPage, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$perJenis = $pdo->query('SELECT jenis, COUNT(*) FROM interaksi GROUP BY jenis')->fetchAll(PDO::FETCH_KEY_PAIR);
$totalAll = array_sum(array_map('intval', $perJenis));
$bulanIni = (int) $pdo->query("SELECT COUNT(*) FROM interaksi WHERE tanggal >= DATE_FORMAT(CURDATE(), '%Y-%m-01')")->fetchColumn();

$namaFilter = '';
if ($fPel > 0) { $s = $pdo->prepare('SELECT nama_siswa FROM pelanggan WHERE id = ?'); $s->execute([$fPel]); $namaFilter = (string) $s->fetchColumn(); }
elseif ($fCalon > 0) { $s = $pdo->prepare('SELECT nama_siswa FROM calon_pelanggan WHERE id = ?'); $s->execute([$fCalon]); $namaFilter = (string) $s->fetchColumn(); }

$siswaList = $pdo->query('SELECT id, nama_siswa, jenjang FROM pelanggan ORDER BY nama_siswa')->fetchAll();
$calonList = $pdo->query("SELECT id, nama_siswa, jenjang FROM calon_pelanggan WHERE status <> 'Berhasil Mendaftar' ORDER BY nama_siswa")->fetchAll();
$qs = static fn(array $extra = []): string => http_build_query(array_filter(array_merge(
    ['q' => $q, 'jenis' => $fJenis, 'subjek' => $fSubjek, 'pelanggan_id' => $fPel ?: '', 'calon_id' => $fCalon ?: '', 'dari' => $dari, 'sampai' => $sampai], $extra), static fn($v) => $v !== '' && $v !== null));
$kelasJenis = ['Keluhan' => 'bad', 'Pertanyaan' => 'info'];

$pageTitle = 'Touchpoint';
$activeMenu = 'touchpoint';
$extraJs = ['assets/js/touchpoint.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <h1 class="h4 fw-bold mb-1">Touchpoint &amp; Riwayat Interaksi</h1>
    <p class="small text-muted mb-0"><?= $namaFilter !== '' ? 'Riwayat komunikasi dengan ' . e($namaFilter) . '.' : 'Catat komunikasi WhatsApp, tatap muka, konsultasi, dan keluhan orang tua/siswa.' ?></p>
  </div>
  <button class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1" type="button" data-bs-toggle="modal" data-bs-target="#tpModal">
    <i class="bi bi-plus-lg"></i> Catat Interaksi
  </button>
</div>

<section class="stat-grid">
  <div class="card stat-card"><span class="stat-label">Total interaksi</span><b class="stat-value"><?= $totalAll ?></b><span class="stat-sub"><?= $bulanIni ?> bulan ini</span></div>
  <?php foreach (JENIS_INTERAKSI as $j): ?>
    <div class="card stat-card"><span class="stat-label"><?= e($j) ?></span><b class="stat-value"><?= (int) ($perJenis[$j] ?? 0) ?></b></div>
  <?php endforeach; ?>
</section>

<div class="card"><div class="card-body">
  <form method="get" class="row g-2 align-items-end mb-3" data-loading>
    <?php if ($fPel): ?><input type="hidden" name="pelanggan_id" value="<?= $fPel ?>"><?php endif; ?>
    <?php if ($fCalon): ?><input type="hidden" name="calon_id" value="<?= $fCalon ?>"><?php endif; ?>
    <div class="col-12 col-lg-3"><label class="form-label small fw-semibold mb-1" for="q">Cari</label><input type="search" class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama atau isi catatan"></div>
    <div class="col-6 col-lg-2"><label class="form-label small fw-semibold mb-1" for="jenis">Jenis</label>
      <select class="form-select" id="jenis" name="jenis" onchange="this.form.submit()"><option value="">Semua</option><?php foreach (JENIS_INTERAKSI as $j): ?><option <?= $fJenis === $j ? 'selected' : '' ?>><?= e($j) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-lg-2"><label class="form-label small fw-semibold mb-1" for="subjek">Pelanggan</label>
      <select class="form-select" id="subjek" name="subjek" onchange="this.form.submit()"><option value="">Semua</option><option value="siswa" <?= $fSubjek === 'siswa' ? 'selected' : '' ?>>Siswa</option><option value="calon" <?= $fSubjek === 'calon' ? 'selected' : '' ?>>Calon siswa</option></select></div>
    <div class="col-6 col-lg-2"><label class="form-label small fw-semibold mb-1" for="dari">Dari</label><input type="date" class="form-control" id="dari" name="dari" value="<?= e($dari) ?>"></div>
    <div class="col-6 col-lg-2"><label class="form-label small fw-semibold mb-1" for="sampai">Sampai</label><input type="date" class="form-control" id="sampai" name="sampai" value="<?= e($sampai) ?>"></div>
    <div class="col-12 col-lg-1 d-flex gap-2"><button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-search"></i></button>
      <?php if ($where): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('touchpoint/index.php')) ?>">Reset</a><?php endif; ?></div>
  </form>
  <p class="small text-muted"><?= $total ?> interaksi ditemukan</p>

  <?php if (!$rows): ?><div class="empty-state"><i class="bi bi-chat-dots"></i>Belum ada interaksi yang cocok.</div><?php else: ?>
  <div class="table-wrap"><table class="table table-pro align-middle">
    <thead><tr><th>Waktu</th><th>Pelanggan</th><th>Jenis</th><th>Catatan</th><th>Dicatat oleh</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="text-nowrap"><?= e(tanggal_id($r['tanggal'], true)) ?></td>
        <td>
          <?php if ($r['pelanggan_id']): ?><a class="fw-semibold text-decoration-none" href="<?= e(url('touchpoint/index.php?pelanggan_id=' . (int) $r['pelanggan_id'])) ?>"><?= e($r['nama_pel']) ?></a><div class="small text-muted">Siswa</div>
          <?php else: ?><a class="fw-semibold text-decoration-none" href="<?= e(url('touchpoint/index.php?calon_id=' . (int) $r['calon_id'])) ?>"><?= e($r['nama_calon']) ?></a><div class="small text-muted">Calon siswa<?php if ($r['calon_jadi_siswa']): ?> &middot; <a href="<?= e(url('pelanggan/detail.php?id=' . (int) $r['calon_jadi_siswa'])) ?>">kini siswa</a><?php endif; ?></div><?php endif; ?>
        </td>
        <td><span class="pill <?= $kelasJenis[$r['jenis']] ?? '' ?>"><?= e($r['jenis']) ?></span></td>
        <td><?= e($r['catatan']) ?></td>
        <td class="small"><?= e($r['petugas'] ?? '-') ?></td>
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

<div class="modal fade" id="tpModal" tabindex="-1" aria-labelledby="tpJudul" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-lg">
  <form method="post" action="<?= e(url('touchpoint/proses.php')) ?>" class="modal-content needs-validation" data-loading novalidate>
    <?= csrf_field() ?><input type="hidden" name="aksi" value="tambah"><input type="hidden" name="kembali_qs" value="<?= e($qs(['page' => $page > 1 ? $page : ''])) ?>">
    <div class="modal-header border-0 pb-0"><h2 class="modal-title h5" id="tpJudul">Catat interaksi</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
    <div class="modal-body"><div class="row g-3">
      <div class="col-12">
        <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="subjek" id="sbSiswa" value="siswa" <?= $fCalon ? '' : 'checked' ?>><label class="form-check-label" for="sbSiswa">Siswa</label></div>
        <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="subjek" id="sbCalon" value="calon" <?= $fCalon ? 'checked' : '' ?>><label class="form-check-label" for="sbCalon">Calon siswa</label></div>
      </div>
      <div class="col-md-6" data-subjek="siswa"><label class="form-label fw-semibold small" for="tpSiswa">Siswa</label>
        <select class="form-select" id="tpSiswa" name="pelanggan_id"><option value="">Pilih siswa</option><?php foreach ($siswaList as $s): ?><option value="<?= (int) $s['id'] ?>" <?= $fPel === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['nama_siswa']) ?> (<?= e($s['jenjang']) ?>)</option><?php endforeach; ?></select></div>
      <div class="col-md-6" data-subjek="calon" hidden><label class="form-label fw-semibold small" for="tpCalon">Calon siswa</label>
        <select class="form-select" id="tpCalon" name="calon_id"><option value="">Pilih calon siswa</option><?php foreach ($calonList as $s): ?><option value="<?= (int) $s['id'] ?>" <?= $fCalon === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['nama_siswa']) ?> (<?= e($s['jenjang']) ?>)</option><?php endforeach; ?></select></div>
      <div class="col-md-3"><label class="form-label fw-semibold small" for="tpJenis">Jenis interaksi</label>
        <select class="form-select" id="tpJenis" name="jenis" required><?php foreach (JENIS_INTERAKSI as $j): ?><option><?= e($j) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-3"><label class="form-label fw-semibold small" for="tpTanggal">Tanggal dan jam</label>
        <input type="datetime-local" class="form-control" id="tpTanggal" name="tanggal" max="<?= date('Y-m-d\TH:i') ?>" value="<?= date('Y-m-d\TH:i') ?>" required></div>
      <div class="col-md-6" id="tpKategoriWrap" hidden><label class="form-label fw-semibold small" for="tpKategori">Kategori keluhan</label>
        <select class="form-select" id="tpKategori" name="kategori"><?php foreach (KATEGORI_KELUHAN as $k): ?><option><?= e($k) ?></option><?php endforeach; ?></select>
        <div class="form-text">Keluhan dari siswa otomatis dibuat juga di menu Layanan untuk ditangani.</div></div>
      <div class="col-12"><label class="form-label fw-semibold small" for="tpCatatan">Catatan</label>
        <textarea class="form-control" id="tpCatatan" name="catatan" rows="3" minlength="3" maxlength="1000" required></textarea><div class="invalid-feedback">Catatan wajib diisi.</div></div>
    </div></div>
    <div class="modal-footer border-0 pt-0"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary" type="submit">Simpan</button></div>
  </form></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>