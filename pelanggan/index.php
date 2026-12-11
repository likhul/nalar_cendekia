<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

$pdo = db();
$q        = input('q');
$fJenjang = input('jenjang');
$fStatus  = input('status');
$fProgram = (int) input('program');
$fMember  = input('member');

$where = [];
$params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(p.nama_siswa LIKE :q1 OR p.nama_wali LIKE :q2 OR p.no_telepon LIKE :q3 OR m.nomor_member LIKE :q4)';
    foreach (['q1', 'q2', 'q3', 'q4'] as $k) $params[$k] = $like;
}
if (in_array($fJenjang, ['SD', 'SMP', 'SMA'], true)) { $where[] = 'p.jenjang = :jenjang'; $params['jenjang'] = $fJenjang; } else { $fJenjang = ''; }
if (in_array($fStatus, ['aktif', 'tidak_aktif'], true)) { $where[] = 'p.status = :status'; $params['status'] = $fStatus; } else { $fStatus = ''; }
if ($fProgram > 0) { $where[] = 'p.program_id = :program'; $params['program'] = $fProgram; }
if ($fMember === 'ya') { $where[] = 'm.id IS NOT NULL'; } elseif ($fMember === 'tidak') { $where[] = 'm.id IS NULL'; } else { $fMember = ''; }
$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$from = 'FROM pelanggan p
         LEFT JOIN paket_bimbel pr ON pr.id = p.program_id
         LEFT JOIN membership m ON m.pelanggan_id = p.id
         LEFT JOIN level_member l ON l.id = m.level_id';

$stmt = $pdo->prepare("SELECT COUNT(*) $from $w");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();

$perPage = 10;
$pages = max(1, (int) ceil($total / $perPage));
$page = min($pages, max(1, (int) input('page', '1')));

$stmt = $pdo->prepare("SELECT p.*, pr.nama_paket, m.nomor_member, l.nama_level $from $w ORDER BY p.id DESC LIMIT :lim OFFSET :off");
foreach ($params as $k => $v) $stmt->bindValue(':' . $k, $v);
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', ($page - 1) * $perPage, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$programs = $pdo->query('SELECT id, nama_paket FROM paket_bimbel ORDER BY jenjang, nama_paket')->fetchAll();
$qs = static fn(array $extra = []): string => http_build_query(array_filter(
    array_merge(['q' => $q, 'jenjang' => $fJenjang, 'status' => $fStatus, 'program' => $fProgram ?: '', 'member' => $fMember], $extra),
    static fn($v) => $v !== '' && $v !== null
));

$pageTitle = 'Data Siswa';
$activeMenu = 'pelanggan';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <h1 class="h4 fw-bold mb-1">Data Siswa</h1>
    <p class="small text-muted mb-0">Kelola profil siswa, data wali, program bimbel aktif, dan keanggotaan Nalar Poin.</p>
  </div>
  <a class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1" href="<?= e(url('pelanggan/tambah.php')) ?>">
    <i class="bi bi-plus-lg"></i> Tambah Siswa Baru
  </a>
</div>

<div class="card mb-3"><div class="card-body">
  <form method="get" class="row g-2 align-items-end" data-loading>
    <div class="col-12 col-lg-4">
      <label class="form-label small fw-semibold mb-1" for="q">Pencarian</label>
      <input type="search" class="form-control form-control-sm" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama siswa, orang tua, telepon, nomor member...">
    </div>
    <div class="col-6 col-md-3 col-lg-2">
      <label class="form-label small fw-semibold mb-1" for="fj">Jenjang</label>
      <select class="form-select form-select-sm" id="fj" name="jenjang" onchange="this.form.submit()">
        <option value="">Semua Jenjang</option>
        <?php foreach (['SD', 'SMP', 'SMA'] as $j): ?><option value="<?= $j ?>" <?= $fJenjang === $j ? 'selected' : '' ?>><?= $j ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-3 col-lg-2">
      <label class="form-label small fw-semibold mb-1" for="fs">Status</label>
      <select class="form-select form-select-sm" id="fs" name="status" onchange="this.form.submit()">
        <option value="">Semua Status</option>
        <option value="aktif" <?= $fStatus === 'aktif' ? 'selected' : '' ?>>Aktif</option>
        <option value="tidak_aktif" <?= $fStatus === 'tidak_aktif' ? 'selected' : '' ?>>Tidak aktif</option>
      </select>
    </div>
    <div class="col-6 col-md-3 col-lg-2">
      <label class="form-label small fw-semibold mb-1" for="fp">Paket Bimbel</label>
      <select class="form-select form-select-sm" id="fp" name="program" onchange="this.form.submit()">
        <option value="">Semua Paket</option>
        <?php foreach ($programs as $p): ?><option value="<?= (int) $p['id'] ?>" <?= $fProgram === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['nama_paket']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-3 col-lg-2">
      <label class="form-label small fw-semibold mb-1" for="fm">Membership</label>
      <select class="form-select form-select-sm" id="fm" name="member" onchange="this.form.submit()">
        <option value="">Semua</option>
        <option value="ya" <?= $fMember === 'ya' ? 'selected' : '' ?>>Member</option>
        <option value="tidak" <?= $fMember === 'tidak' ? 'selected' : '' ?>>Bukan member</option>
      </select>
    </div>
    <div class="col-12 d-flex flex-wrap align-items-center gap-2 pt-2 border-top mt-2">
      <button class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1" type="submit">
        <i class="bi bi-search"></i> Cari
      </button>
      <?php if ($where): ?>
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('pelanggan/index.php')) ?>">Reset Filter</a>
      <?php endif; ?>
      <span class="ms-auto small text-muted"><?= $total ?> siswa ditemukan</span>
    </div>
  </form>
</div></div>

<div class="card"><div class="card-body p-0">
  <?php if (!$rows): ?>
    <div class="empty-state py-5"><i class="bi bi-people mb-2"></i>Tidak ada siswa yang cocok dengan kriteria pencarian.</div>
  <?php else: ?>
  <div class="table-wrap border-0">
    <table class="table table-pro align-middle mb-0">
      <thead>
        <tr>
          <th>Siswa</th>
          <th>Paket Belajar</th>
          <th>Orang Tua / Wali</th>
          <th>Membership</th>
          <th>Status</th>
          <th class="text-end">Aksi</th>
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
                <div class="small text-muted"><?= e($r['jenjang']) ?><?= $r['sekolah'] ? ' &middot; ' . e($r['sekolah']) : '' ?></div>
              </div>
            </div>
          </td>
          <td>
            <span class="fw-semibold text-secondary small"><?= e($r['nama_paket'] ?? '-') ?></span>
          </td>
          <td>
            <div class="small fw-semibold"><?= e($r['nama_wali']) ?></div>
            <div class="small text-muted d-flex align-items-center gap-1">
              <?php if (!empty($r['no_telepon'])): ?>
                <a href="<?= e(wa_link_pesan($r['no_telepon'], "Halo Ayah/Bunda " . ($r['nama_wali'] ?: 'Wali Murid') . " 👋✨\nSalam hangat dari Bimbel Nalar Cendekia terkait ananda *" . $r['nama_siswa'] . "*. Ada hal yang bisa kami bantu? 😊")) ?>" target="_blank" rel="noopener noreferrer" class="text-decoration-none text-muted" title="Chat WhatsApp Wali">
                  <i class="bi bi-whatsapp text-success" style="font-size: 0.75rem;"></i> <?= e($r['no_telepon']) ?>
                </a>
              <?php else: ?>
                <i class="bi bi-telephone text-muted" style="font-size: 0.72rem;"></i> -
              <?php endif; ?>
            </div>
          </td>
          <td>
            <?php if ($r['nomor_member']): ?>
              <span class="pill <?= e(strtolower($r['nama_level'])) ?>"><?= e($r['nama_level']) ?></span>
              <div class="small text-muted font-monospace" style="font-size: 0.72rem;"><?= e($r['nomor_member']) ?></div>
            <?php else: ?>
              <span class="text-muted small">-</span>
            <?php endif; ?>
          </td>
          <td>
            <span class="pill <?= $r['status'] === 'aktif' ? 'good' : '' ?>">
              <i class="bi <?= $r['status'] === 'aktif' ? 'bi-check-circle-fill' : 'bi-dash-circle' ?>"></i>
              <?= $r['status'] === 'aktif' ? 'Aktif' : 'Tidak aktif' ?>
            </span>
          </td>
          <td class="text-end text-nowrap">
            <div class="action-btns justify-content-end">
              <a class="btn-action btn-action-primary" href="<?= e(url('pelanggan/detail.php?id=' . (int) $r['id'])) ?>" title="Lihat Profil Siswa"><i class="bi bi-eye"></i></a>
              <a class="btn-action" href="<?= e(url('pelanggan/edit.php?id=' . (int) $r['id'])) ?>" title="Edit Data Siswa"><i class="bi bi-pencil"></i></a>
              <?php if (is_admin()): ?>
              <form method="post" action="<?= e(url('pelanggan/proses.php')) ?>" class="d-inline" data-confirm="Hapus siswa <?= e($r['nama_siswa']) ?>? Tindakan ini tidak dapat dibatalkan." data-loading>
                <?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                <button class="btn-action btn-action-danger" type="submit" title="Hapus Siswa"><i class="bi bi-trash"></i></button>
              </form>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php if ($pages > 1): ?>
  <div class="p-3 border-top">
    <nav aria-label="Navigasi Halaman">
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
