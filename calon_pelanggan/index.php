<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

$pdo = db();
$q = input('q');
$fSumber = input('sumber');
$fJenjang = input('jenjang');
$fStatus = input('status') ?: input('tahap');
$view = input('view') === 'tabel' ? 'tabel' : 'kanban';
$sumberList = ['Referral', 'Media Sosial', 'Promosi', 'WhatsApp', 'Telepon', 'Kunjungan Langsung'];

$tahap = [
    'Lead Baru'          => 'bi-person-plus',
    'Dihubungi'          => 'bi-telephone',
    'Berminat'           => 'bi-heart',
    'Pendaftaran'        => 'bi-pencil-square',
    'Berhasil Mendaftar' => 'bi-check-circle',
    'Tidak Melanjutkan'  => 'bi-x-circle',
];
$next = ['Lead Baru' => 'Dihubungi', 'Dihubungi' => 'Berminat', 'Berminat' => 'Pendaftaran'];

$where = [];
$params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(c.nama_siswa LIKE :q1 OR c.nama_wali LIKE :q2 OR c.no_telepon LIKE :q3)';
    foreach (['q1', 'q2', 'q3', 'q4'] as $k) $params[$k] = $like;
}
if (in_array($fSumber, $sumberList, true)) { $where[] = 'c.sumber = :sumber'; $params['sumber'] = $fSumber; } else { $fSumber = ''; }
if (in_array($fJenjang, ['SD', 'SMP', 'SMA'], true)) { $where[] = 'c.jenjang = :jenjang'; $params['jenjang'] = $fJenjang; } else { $fJenjang = ''; }
if (in_array($fStatus, array_keys($tahap), true)) { $where[] = 'c.status = :status'; $params['status'] = $fStatus; } else { $fStatus = ''; }
$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("SELECT c.*, COALESCE(pb.nama_paket, pr.nama_program) AS nama_program FROM calon_pelanggan c LEFT JOIN paket_bimbel pb ON pb.id = c.program_id LEFT JOIN program_bimbel pr ON pr.id = c.program_id $w ORDER BY c.updated_at DESC, c.id DESC");
$stmt->execute($params);
$allRows = $stmt->fetchAll();
$perTahap = [];
foreach ($allRows as $r) $perTahap[$r['status']][] = $r;

// Ringkasan keseluruhan (tidak terpengaruh filter)
$st = $pdo->query('SELECT status, COUNT(*) FROM calon_pelanggan GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
$total = array_sum(array_map('intval', $st));
$berhasil = (int) ($st['Berhasil Mendaftar'] ?? 0);
$batal = (int) ($st['Tidak Melanjutkan'] ?? 0);
$proses = $total - $berhasil - $batal;
$konversi = $total > 0 ? round($berhasil / $total * 100) : 0;
$sumberStat = $pdo->query("SELECT sumber, COUNT(*) AS total, SUM(status = 'Berhasil Mendaftar') AS berhasil FROM calon_pelanggan GROUP BY sumber ORDER BY total DESC")->fetchAll();

$pageTitle = 'Calon Siswa & Prospek';
$activeMenu = 'calon_pelanggan';
$extraCss = ['assets/css/acquisition.css'];
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <h1 class="h4 fw-bold mb-1">Calon Siswa &amp; Pipeline Prospek</h1>
    <p class="small text-muted mb-0">Pantau calon siswa dari pertama kali menghubungi, konsultasi program, hingga resmi terdaftar.</p>
  </div>
  <div class="d-flex align-items-center flex-wrap gap-2">
    <div class="btn-group btn-group-sm" role="group" aria-label="Mode Tampilan">
      <a href="<?= e(url('calon_pelanggan/index.php?' . http_build_query(array_merge($_GET, ['view' => 'kanban'])))) ?>" class="btn <?= $view === 'kanban' ? 'btn-primary' : 'btn-outline-secondary' ?>">
        <i class="bi bi-kanban me-1"></i>Papan Pipeline
      </a>
      <a href="<?= e(url('calon_pelanggan/index.php?' . http_build_query(array_merge($_GET, ['view' => 'tabel'])))) ?>" class="btn <?= $view === 'tabel' ? 'btn-primary' : 'btn-outline-secondary' ?>">
        <i class="bi bi-table me-1"></i>Daftar Tabel
      </a>
    </div>
    <a class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1" href="<?= e(url('calon_pelanggan/tambah.php')) ?>">
      <i class="bi bi-plus-lg"></i> Tambah Calon Siswa
    </a>
  </div>
</div>

<section class="stat-grid mb-3">
  <div class="card stat-card py-2 px-3">
    <span class="stat-label">Total Prospek</span>
    <b class="stat-value text-primary"><?= $total ?></b>
    <span class="stat-sub">Seluruh riwayat kontak</span>
  </div>
  <div class="card stat-card py-2 px-3">
    <span class="stat-label">Dalam Proses</span>
    <b class="stat-value text-warning-emphasis"><?= $proses ?></b>
    <span class="stat-sub">Follow-up aktif</span>
  </div>
  <div class="card stat-card py-2 px-3">
    <span class="stat-label">Berhasil Mendaftar</span>
    <b class="stat-value text-success"><?= $berhasil ?></b>
    <span class="stat-sub">Konversi jadi siswa</span>
  </div>
  <div class="card stat-card py-2 px-3">
    <span class="stat-label">Tingkat Konversi</span>
    <b class="stat-value text-info-emphasis"><?= $konversi ?>%</b>
    <span class="stat-sub">Dari seluruh prospek</span>
  </div>
</section>

<div class="card mb-3"><div class="card-body">
  <form method="get" class="row g-2 align-items-end" data-loading>
    <input type="hidden" name="view" value="<?= e($view) ?>">
    <div class="col-12 col-md-4">
      <label class="form-label small fw-semibold mb-1" for="q">Pencarian</label>
      <input type="search" class="form-control form-control-sm" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama calon siswa, orang tua, telepon...">
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small fw-semibold mb-1" for="fs">Sumber Info</label>
      <select class="form-select form-select-sm" id="fs" name="sumber" onchange="this.form.submit()">
        <option value="">Semua Sumber</option>
        <?php foreach ($sumberList as $s): ?><option <?= $fSumber === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small fw-semibold mb-1" for="fj">Jenjang</label>
      <select class="form-select form-select-sm" id="fj" name="jenjang" onchange="this.form.submit()">
        <option value="">Semua Jenjang</option>
        <?php foreach (['SD', 'SMP', 'SMA'] as $j): ?><option <?= $fJenjang === $j ? 'selected' : '' ?>><?= $j ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small fw-semibold mb-1" for="fst">Tahap Pipeline</label>
      <select class="form-select form-select-sm" id="fst" name="status" onchange="this.form.submit()">
        <option value="">Semua Tahap</option>
        <?php foreach (array_keys($tahap) as $t): ?><option <?= $fStatus === $t ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2 d-flex gap-2">
      <button class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1 w-100 justify-content-center" type="submit">
        <i class="bi bi-search"></i> Cari
      </button>
      <?php if ($where): ?>
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('calon_pelanggan/index.php?view=' . $view)) ?>" title="Reset Filter">Reset</a>
      <?php endif; ?>
    </div>
  </form>
</div></div>

<?php if ($view === 'tabel'): ?>
  <!-- Tampilan Tabel Lengkap Prospek (Ideal untuk Data Banyak / Ribuan) -->
  <div class="card mb-4">
    <div class="card-header bg-transparent d-flex justify-content-between align-items-center py-2">
      <div class="fw-bold small text-muted">
        Total Data Sesuai Filter: <b><?= count($allRows) ?></b> prospek
        <?php if ($fStatus): ?>
          <span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-1">Tahap: <?= e($fStatus) ?></span>
          <a href="<?= e(url('calon_pelanggan/index.php?' . http_build_query(array_merge($_GET, ['status' => ''])))) ?>" class="text-danger small ms-1 text-decoration-none" title="Hapus filter tahap">&times; Semua</a>
        <?php endif; ?>
      </div>
      <div class="small text-muted">Diurutkan berdasarkan riwayat interaksi terbaru</div>
    </div>
    <div class="card-body p-0">
      <?php if (!$allRows): ?>
        <div class="p-4 text-center text-muted">
          <i class="bi bi-info-circle fs-4 d-block mb-1"></i>
          Tidak ada calon siswa yang sesuai dengan filter pencarian.
        </div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light small">
              <tr>
                <th style="width: 40px;" class="text-center">No</th>
                <th>Calon Siswa</th>
                <th>Orang Tua / Kontak</th>
                <th>Program &amp; Jenjang</th>
                <th>Sumber Info</th>
                <th>Tahap Pipeline</th>
                <th>Terakhir Update</th>
                <th class="text-end" style="min-width: 130px;">Aksi</th>
              </tr>
            </thead>
            <tbody class="small">
              <?php foreach ($allRows as $idx => $c): ?>
                <tr>
                  <td class="text-center text-muted"><?= $idx + 1 ?></td>
                  <td>
                    <a href="<?= e(url('calon_pelanggan/detail.php?id=' . (int) $c['id'])) ?>" class="fw-bold text-decoration-none text-dark">
                      <?= e($c['nama_siswa']) ?>
                    </a>
                  </td>
                  <td>
                    <div><?= e($c['nama_wali'] ?: '-') ?></div>
                    <?php if (!empty($c['no_telepon'])): ?>
                      <a href="<?= e(wa_link_pesan($c['no_telepon'], "Halo Ayah/Bunda " . ($c['nama_wali'] ?: 'Wali Murid') . " 👋✨\nSalam hangat dari Bimbel Nalar Cendekia terkait informasi pendaftaran ananda *" . $c['nama_siswa'] . "*. Ada yang bisa kami bantu? 😊📚")) ?>" target="_blank" rel="noopener noreferrer" class="text-success text-decoration-none d-inline-flex align-items-center gap-1" style="font-size: 0.78rem;">
                        <i class="bi bi-whatsapp"></i> <?= e($c['no_telepon']) ?>
                      </a>
                    <?php endif; ?>
                  </td>
                  <td>
                    <span class="badge bg-secondary-subtle text-secondary me-1"><?= e($c['jenjang']) ?></span>
                    <span class="text-muted"><?= e($c['nama_program'] ?? 'Program belum dipilih') ?></span>
                  </td>
                  <td>
                    <span class="pill info" style="font-size: 0.72rem;"><?= e($c['sumber']) ?></span>
                  </td>
                  <td>
                    <?php
                      $statusClass = match($c['status']) {
                        'Lead Baru'          => 'bg-info-subtle text-info-emphasis border border-info-subtle',
                        'Dihubungi'          => 'bg-primary-subtle text-primary-emphasis border border-primary-subtle',
                        'Berminat'           => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                        'Pendaftaran'        => 'bg-purple-subtle text-purple border',
                        'Berhasil Mendaftar' => 'bg-success-subtle text-success-emphasis border border-success-subtle',
                        'Tidak Melanjutkan'  => 'bg-danger-subtle text-danger-emphasis border border-danger-subtle',
                        default              => 'bg-secondary-subtle text-secondary'
                      };
                    ?>
                    <span class="badge <?= $statusClass ?> px-2 py-1">
                      <i class="bi <?= e($tahap[$c['status']] ?? 'bi-circle') ?> me-1"></i><?= e($c['status']) ?>
                    </span>
                  </td>
                  <td class="text-muted" style="font-size: 0.75rem;">
                    <?= e(date('d/m/Y H:i', strtotime($c['updated_at'] ?? 'now'))) ?>
                  </td>
                  <td class="text-end">
                    <a href="<?= e(url('calon_pelanggan/detail.php?id=' . (int) $c['id'])) ?>" class="btn btn-xs btn-outline-primary" title="Detail Prospek">
                      <i class="bi bi-eye me-1"></i>Detail
                    </a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php else: ?>
  <!-- Tampilan Papan Pipeline (Kanban) Dibatasi Maksimal 3 Kartu Interaksi Terbaru -->
  <section class="pipeline mb-4" aria-label="Pipeline calon siswa">
    <?php foreach ($tahap as $nama => $ikon):
      $list = $perTahap[$nama] ?? [];
      $totalCards = count($list);
      // Tepat 3 data interaksi paling terakhir
      $displayCards = array_slice($list, 0, 3);
      $sisaCards = $totalCards - count($displayCards);
    ?>
      <div class="pipe-col">
        <div class="pipe-head">
          <span><i class="bi <?= e($ikon) ?> me-1"></i><?= e($nama) ?></span>
          <span class="count" title="Total <?= $totalCards ?> prospek di tahap ini"><?= $totalCards ?></span>
        </div>
        <?php if (!$list): ?>
          <div class="pipe-empty">Tidak ada prospek</div>
        <?php else: ?>
          <div class="pipe-cards">
            <?php foreach ($displayCards as $c): ?>
              <div class="pipe-card shadow-sm">
                <div class="d-flex align-items-center justify-content-between gap-2">
                  <a class="name text-decoration-none fw-bold text-dark hover-primary" href="<?= e(url('calon_pelanggan/detail.php?id=' . (int) $c['id'])) ?>">
                    <?= e($c['nama_siswa']) ?>
                  </a>
                  <span class="badge bg-secondary-subtle text-secondary" style="font-size: 0.68rem;"><?= e($c['jenjang']) ?></span>
                </div>
                <div class="meta text-muted small"><?= e($c['nama_program'] ?? 'Program belum dipilih') ?></div>
                
                <div class="d-flex align-items-center justify-content-between pt-1 border-top mt-1">
                  <div class="small text-muted" style="font-size: 0.75rem;">
                    <i class="bi bi-person text-secondary"></i> <?= e($c['nama_wali']) ?>
                  </div>
                  <?php if (!empty($c['no_telepon'])): ?>
                    <a href="<?= e(wa_link_pesan($c['no_telepon'], "Halo Ayah/Bunda " . ($c['nama_wali'] ?: 'Wali Murid') . " 👋✨\nSalam hangat dari Bimbel Nalar Cendekia terkait informasi pendaftaran ananda *" . $c['nama_siswa'] . "*. Ada yang bisa kami bantu? 😊📚")) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-xs btn-outline-success d-inline-flex align-items-center gap-1" title="Chat WhatsApp">
                      <i class="bi bi-whatsapp"></i> Chat
                    </a>
                  <?php endif; ?>
                </div>

                <div class="d-flex align-items-center justify-content-between pt-1">
                  <span class="pill info" style="font-size: 0.68rem;"><?= e($c['sumber']) ?></span>
                  <span class="text-muted" style="font-size: 0.68rem;"><?= e(date('d/m/y', strtotime($c['updated_at'] ?? 'now'))) ?></span>
                </div>

                <?php if (isset($next[$nama])): ?>
                  <form method="post" action="<?= e(url('calon_pelanggan/proses.php')) ?>" data-loading class="mt-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="status">
                    <input type="hidden" name="kembali" value="index">
                    <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                    <input type="hidden" name="status" value="<?= e($next[$nama]) ?>">
                    <button class="btn btn-xs btn-outline-primary w-100 d-inline-flex align-items-center justify-content-center gap-1" type="submit">
                      Lanjut ke <?= e($next[$nama]) ?> <i class="bi bi-arrow-right"></i>
                    </button>
                  </form>
                <?php elseif ($nama === 'Pendaftaran'): ?>
                  <a class="btn btn-xs btn-primary w-100 mt-2 text-center" href="<?= e(url('calon_pelanggan/detail.php?id=' . (int) $c['id'] . '#konversi')) ?>">
                    <i class="bi bi-person-check me-1"></i>Konversi Jadi Siswa
                  </a>
                <?php elseif ($nama === 'Berhasil Mendaftar' && $c['pelanggan_id']): ?>
                  <a class="btn btn-xs btn-outline-secondary w-100 mt-2 text-center" href="<?= e(url('pelanggan/detail.php?id=' . (int) $c['pelanggan_id'])) ?>">
                    <i class="bi bi-eye me-1"></i>Lihat Data Siswa
                  </a>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
          <?php if ($sisaCards > 0): ?>
            <?php $linkKeTabel = url('calon_pelanggan/index.php?' . http_build_query(array_merge($_GET, ['view' => 'tabel', 'status' => $nama]))); ?>
            <div class="mt-auto pt-2 border-top">
              <a href="<?= e($linkKeTabel) ?>" class="btn btn-xs btn-outline-primary w-100 d-inline-flex align-items-center justify-content-center gap-1 py-1" style="font-size: 0.72rem; font-weight: 600;" title="Buka seluruh <?= $totalCards ?> data di Daftar Tabel">
                <i class="bi bi-table"></i> +<?= $sisaCards ?> lainnya di Daftar Tabel <i class="bi bi-arrow-right"></i>
              </a>
            </div>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </section>
<?php endif; ?>

<div class="card"><div class="card-body">
  <h2 class="h6 fw-bold mb-1">Efektivitas Sumber Informasi</h2>
  <p class="small text-muted mb-3">Tingkat konversi calon siswa menjadi siswa resmi berdasarkan channel akuisisi.</p>
  <?php if (!$sumberStat): ?>
    <div class="empty-state py-3">Belum ada data sumber informasi.</div>
  <?php else: ?>
  <div class="table-wrap border-0">
    <table class="table table-pro align-middle mb-0">
      <thead>
        <tr>
          <th>Saluran / Sumber</th>
          <th class="text-end">Total Calon</th>
          <th class="text-end">Resmi Mendaftar</th>
          <th class="text-end">Conversion Rate</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($sumberStat as $s): ?>
        <?php $persenKonv = (int) round((int) $s['berhasil'] / max(1, (int) $s['total']) * 100); ?>
        <tr>
          <td><span class="fw-semibold"><?= e($s['sumber']) ?></span></td>
          <td class="text-end"><?= (int) $s['total'] ?></td>
          <td class="text-end"><b class="text-success"><?= (int) $s['berhasil'] ?></b></td>
          <td class="text-end">
            <span class="pill <?= $persenKonv >= 40 ? 'good' : ($persenKonv >= 20 ? 'info' : '') ?>">
              <?= $persenKonv ?>%
            </span>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div></div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
