<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

$pdo = db();

try {
    $pdo->query("SELECT 1 FROM riwayat_akademik LIMIT 1");
} catch (Throwable $e) {
    @include_once __DIR__ . '/../database/migrate.php';
}

$fPeriode     = input('periode');
$fPendaftaran = (int) input('pendaftaran_id');
$fMapel       = (int) input('mata_pelajaran_id');
$q            = input('q');

// Validasi periode format YYYY-MM
if ($fPeriode !== '' && !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $fPeriode)) {
    $fPeriode = '';
}

// Where filter
$where  = [];
$params = [];

if ($fPeriode !== '') {
    $where[] = 'ra.periode = :periode';
    $params['periode'] = $fPeriode . '-01';
}
if ($fPendaftaran > 0) {
    $where[] = 'ra.pendaftaran_id = :pendaftaran_id';
    $params['pendaftaran_id'] = $fPendaftaran;
}
if ($fMapel > 0) {
    $where[] = 'ra.mata_pelajaran_id = :mapel_id';
    $params['mapel_id'] = $fMapel;
}
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(pl.nama_siswa LIKE :q1 OR mp.nama LIKE :q2 OR ra.catatan LIKE :q3)';
    $params['q1'] = $params['q2'] = $params['q3'] = $like;
}

$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$from = 'FROM riwayat_akademik ra
         JOIN pendaftaran d ON d.id = ra.pendaftaran_id
         JOIN pelanggan pl ON pl.id = ra.pelanggan_id
         LEFT JOIN paket_bimbel pb ON pb.id = d.paket_id
         JOIN mata_pelajaran mp ON mp.id = ra.mata_pelajaran_id
         LEFT JOIN users u ON u.id = ra.dicatat_oleh';

$stmt = $pdo->prepare("SELECT COUNT(*) $from $w");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();

$perPage = 15;
$pages   = max(1, (int) ceil($total / $perPage));
$page    = min($pages, max(1, (int) input('page', '1')));

$stmt = $pdo->prepare("
    SELECT ra.*,
           pl.nama_siswa, pl.jenjang, pl.nama_wali, pl.no_telepon,
           pb.nama_paket,
           mp.nama AS nama_mapel,
           u.nama AS pencatat_nama
    $from $w
    ORDER BY ra.periode DESC, pl.nama_siswa, mp.nama
    LIMIT :lim OFFSET :off
");
foreach ($params as $k => $v) $stmt->bindValue(':' . $k, $v);
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', ($page - 1) * $perPage, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

// KPI ringkasan (sesuai filter periode bila aktif, atau keseluruhan jika kosong)
$kpiWhere = $fPeriode !== '' ? 'WHERE periode = ?' : '';
$kpiParams = $fPeriode !== '' ? [$fPeriode . '-01'] : [];
$stmtKpi = $pdo->prepare("
    SELECT COUNT(*) AS total_evaluasi,
           COUNT(DISTINCT pelanggan_id) AS total_siswa,
           AVG(nilai) AS rata_nilai,
           MAX(nilai) AS max_nilai
    FROM riwayat_akademik $kpiWhere
");
$stmtKpi->execute($kpiParams);
$kpi = $stmtKpi->fetch();

// Pre-load siswa pendaftaran aktif & mata pelajarannya untuk modal tambah
$pendaftaranList = $pdo->query("
    SELECT d.id, pl.id AS pelanggan_id, pl.nama_siswa, COALESCE(pb.nama_paket, 'Les Satuan') AS nama_paket, jn.kode AS jenjang_kode
    FROM pendaftaran d
    JOIN pelanggan pl ON pl.id = d.pelanggan_id
    LEFT JOIN paket_bimbel pb ON pb.id = d.paket_id
    JOIN jenjang_pendidikan jn ON jn.id = d.jenjang_id
    WHERE d.status = 'aktif'
    ORDER BY pl.nama_siswa
")->fetchAll();

$pdmRaw = $pdo->query("
    SELECT pdm.pendaftaran_id, mp.id AS mapel_id, mp.nama AS nama_mapel
    FROM pendaftaran_mapel pdm
    JOIN mata_pelajaran mp ON mp.id = pdm.mata_pelajaran_id
    ORDER BY mp.nama
")->fetchAll();

$mapelByPendaftaran = [];
foreach ($pdmRaw as $r) {
    $mapelByPendaftaran[(int)$r['pendaftaran_id']][] = [
        'id'   => (int) $r['mapel_id'],
        'nama' => $r['nama_mapel'],
    ];
}
$jsMapelData = json_encode($mapelByPendaftaran, JSON_UNESCAPED_UNICODE);

// Daftar master mata pelajaran untuk filter
$masterMapel = $pdo->query("SELECT id, nama FROM mata_pelajaran WHERE aktif = 1 ORDER BY nama")->fetchAll();

$qs = fn(array $ex = []) => http_build_query(array_filter(
    array_merge(['periode' => $fPeriode, 'pendaftaran_id' => $fPendaftaran, 'mata_pelajaran_id' => $fMapel, 'q' => $q], $ex),
    fn($v) => $v !== '' && $v !== 0 && $v !== null
));

$pageTitle  = 'Riwayat Akademik';
$activeMenu = 'riwayat_akademik';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <h1 class="h4 fw-bold mb-1">Riwayat Akademik &amp; Nilai</h1>
    <p class="small text-muted mb-0">Pantau perkembangan belajar, hasil tryout, dan nilai evaluasi siswa per mata pelajaran.</p>
  </div>
  <?php if (is_admin()): ?>
  <button class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1" type="button" data-bs-toggle="modal" data-bs-target="#tambahModal">
    <i class="bi bi-plus-lg"></i> Input Nilai Evaluasi
  </button>
  <?php endif; ?>
</div>

<!-- KPI Cards -->
<section class="stat-grid mb-3">
  <div class="card stat-card">
    <span class="stat-label">Evaluasi Dicatat</span>
    <b class="stat-value"><?= (int)($kpi['total_evaluasi'] ?? 0) ?></b>
    <span class="stat-sub"><?= $fPeriode ? 'Periode ' . e(date('M Y', strtotime($fPeriode . '-01'))) : 'Semua periode' ?></span>
  </div>
  <div class="card stat-card">
    <span class="stat-label">Siswa Dievaluasi</span>
    <b class="stat-value"><?= (int)($kpi['total_siswa'] ?? 0) ?></b>
    <span class="stat-sub">siswa aktif</span>
  </div>
  <div class="card stat-card">
    <span class="stat-label">Rata-rata Nilai</span>
    <b class="stat-value text-primary"><?= $kpi['rata_nilai'] !== null ? number_format((float)$kpi['rata_nilai'], 1) : '-' ?></b>
    <span class="stat-sub">skala 0 - 100</span>
  </div>
  <div class="card stat-card">
    <span class="stat-label">Nilai Tertinggi</span>
    <b class="stat-value text-success"><?= $kpi['max_nilai'] !== null ? number_format((float)$kpi['max_nilai'], 1) : '-' ?></b>
    <span class="stat-sub">skor maksimal</span>
  </div>
</section>

<!-- Filter Form -->
<div class="card mb-3"><div class="card-body py-2">
  <form method="get" class="row g-2 align-items-end">
    <div class="col-6 col-md-3">
      <label class="form-label small fw-semibold mb-1" for="fPeriode">Periode Bulan</label>
      <input type="month" class="form-control form-control-sm" id="fPeriode" name="periode" value="<?= e($fPeriode) ?>">
    </div>
    <div class="col-6 col-md-3">
      <label class="form-label small fw-semibold mb-1" for="fMapel">Mata Pelajaran</label>
      <select class="form-select form-select-sm" id="fMapel" name="mata_pelajaran_id">
        <option value="">Semua Mapel</option>
        <?php foreach ($masterMapel as $mm): ?>
        <option value="<?= (int)$mm['id'] ?>" <?= $fMapel === (int)$mm['id'] ? 'selected' : '' ?>>
          <?= e($mm['nama']) ?>
        </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-md-4">
      <label class="form-label small fw-semibold mb-1" for="fQ">Cari Siswa / Catatan</label>
      <input type="search" class="form-control form-control-sm" id="fQ" name="q" value="<?= e($q) ?>" placeholder="Nama siswa atau catatan evaluasi...">
    </div>
    <div class="col-12 col-md-2 d-flex gap-2">
      <button class="btn btn-primary btn-sm w-100" type="submit"><i class="bi bi-search me-1"></i>Filter</button>
      <?php if ($w !== ''): ?>
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('riwayat_akademik/index.php')) ?>">Reset</a>
      <?php endif; ?>
    </div>
  </form>
</div></div>

<!-- Tabel Riwayat Nilai -->
<div class="card"><div class="card-body">
  <?php if (!$rows): ?>
    <div class="empty-state">
      <i class="bi bi-journal-x"></i>
      <div>Belum ada data nilai riwayat akademik<?= $fPeriode ? ' pada periode ' . e(date('F Y', strtotime($fPeriode . '-01'))) : '' ?>.</div>
    </div>
  <?php else: ?>
  <div class="table-wrap"><table class="table table-pro align-middle">
    <thead><tr>
      <th style="width: 120px;">Periode</th>
      <th>Siswa</th>
      <th>Mata Pelajaran</th>
      <th class="text-center" style="width: 100px;">Nilai</th>
      <th>Catatan Perkembangan</th>
      <th>Pencatat</th>
      <?php if (is_admin()): ?><th class="text-end" style="width: 100px;">Aksi</th><?php endif; ?>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
    <?php
      $nilai = $r['nilai'] !== null ? (float)$r['nilai'] : null;
      $badgeColor = 'secondary';
      if ($nilai !== null) {
          if ($nilai >= 85) $badgeColor = 'success';
          elseif ($nilai >= 70) $badgeColor = 'primary';
          elseif ($nilai >= 60) $badgeColor = 'warning text-dark';
          else $badgeColor = 'danger';
      }
    ?>
    <tr>
      <td class="text-nowrap fw-semibold small">
        <i class="bi bi-calendar-event me-1 text-muted"></i>
        <?= e(date('M Y', strtotime($r['periode']))) ?>
      </td>
      <td>
        <a href="<?= e(url('pelanggan/detail.php?id=' . (int)$r['pelanggan_id'])) ?>" class="fw-semibold text-decoration-none">
          <?= e($r['nama_siswa']) ?>
        </a>
        <div class="small text-muted"><?= e($r['nama_paket']) ?> (<?= e($r['jenjang']) ?>)</div>
      </td>
      <td>
        <span class="badge bg-secondary-subtle text-secondary fw-semibold">
          <?= e($r['nama_mapel']) ?>
        </span>
      </td>
      <td class="text-center">
        <?php if ($nilai !== null): ?>
          <span class="badge bg-<?= $badgeColor ?> fs-6 fw-bold">
            <?= number_format($nilai, 1) ?>
          </span>
        <?php else: ?>
          <span class="text-muted small">—</span>
        <?php endif; ?>
      </td>
      <td>
        <?php if ($r['catatan']): ?>
          <span class="small"><?= nl2br(e($r['catatan'])) ?></span>
        <?php else: ?>
          <span class="text-muted small">—</span>
        <?php endif; ?>
      </td>
      <td class="small text-muted">
        <div><?= e($r['pencatat_nama'] ?: 'Admin') ?></div>
        <div style="font-size: 0.75rem"><?= e(date('d/m/Y', strtotime($r['dicatat_pada']))) ?></div>
      </td>
      <td class="text-end text-nowrap">
        <?php
          $pesanNilaiWa = "Halo Ayah/Bunda " . ($r['nama_wali'] ?: 'Wali Murid') . " 👋✨\n"
              . "Salam hangat dari Bimbel Nalar Cendekia.\n\n"
              . "Berikut kami sampaikan laporan capaian & evaluasi belajar ananda *" . $r['nama_siswa'] . "*:\n\n"
              . "📊 *Laporan Akademik Siswa:*\n"
              . "• Siswa: *" . $r['nama_siswa'] . "*\n"
              . "• Mata Pelajaran: *" . $r['nama_mapel'] . "*\n"
              . "• Periode: *" . date('F Y', strtotime($r['periode'])) . "*\n"
              . "• Skor Capaian: *" . ($nilai !== null ? number_format($nilai, 1) : '-') . " / 100*\n"
              . "• Catatan Evaluasi: _\"" . ($r['catatan'] ?: 'Ananda mengikuti sesi belajar dengan aktif dan pemahaman materi berkembang dengan baik.') . "\"_\n\n"
              . "Mari terus kita dukung bersama semangat belajar ananda! Jika ada hal yang ingin dikonsultasikan, silakan langsung balas pesan ini ya Ayah/Bunda 😊📚\n\n"
              . "Terima kasih atas kepercayaannya kepada Bimbel Nalar Cendekia 🙏";
          $linkWaNilai = wa_link_pesan($r['no_telepon'], $pesanNilaiWa);
        ?>
        <a href="<?= e($linkWaNilai) ?>" target="_blank" class="btn btn-sm btn-outline-success" title="Kirim Nilai ke Wali Murid via WhatsApp">
          <i class="bi bi-whatsapp"></i>
        </a>
        <?php if (is_admin()): ?>
        <button type="button" class="btn btn-sm btn-outline-primary ms-1"
          data-bs-toggle="modal" data-bs-target="#editModal"
          data-id="<?= (int)$r['id'] ?>"
          data-nilai="<?= $nilai !== null ? $nilai : '' ?>"
          data-catatan="<?= e((string)$r['catatan']) ?>"
          title="Edit Nilai">
          <i class="bi bi-pencil"></i>
        </button>

        <form method="post" action="<?= e(url('riwayat_akademik/proses.php')) ?>" class="d-inline ms-1"
          data-confirm="Hapus data nilai ini?" data-loading>
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="hapus">
          <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <button class="btn btn-sm btn-outline-danger" type="submit" title="Hapus">
            <i class="bi bi-trash"></i>
          </button>
        </form>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>

  <!-- Paginasi -->
  <?php if ($pages > 1): ?>
  <nav class="mt-3"><ul class="pagination pagination-sm justify-content-center mb-0">
    <?php for ($i = 1; $i <= $pages; $i++): ?>
    <li class="page-item <?= $i === $page ? 'active' : '' ?>">
      <a class="page-link" href="?<?= e($qs(['page' => $i])) ?>"><?= $i ?></a>
    </li>
    <?php endfor; ?>
  </ul></nav>
  <?php endif; ?>
  <?php endif; ?>
</div></div>

<?php if (is_admin()): ?>
<!-- Modal Input Nilai Baru -->
<div class="modal fade" id="tambahModal" tabindex="-1" aria-labelledby="tmJudul" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= e(url('riwayat_akademik/proses.php')) ?>" class="modal-content needs-validation" novalidate data-loading>
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="tambah">
      <div class="modal-header border-0 pb-0">
        <h2 class="modal-title h5" id="tmJudul">Input Nilai &amp; Evaluasi</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <!-- Pilih Pendaftaran Siswa -->
          <div class="col-12">
            <label class="form-label fw-semibold small" for="tbPendaftaran">Siswa Aktif <span class="text-danger">*</span></label>
            <select class="form-select ts-select" id="tbPendaftaran" name="pendaftaran_id" required>
              <option value="">— Cari atau pilih siswa aktif —</option>
              <?php foreach ($pendaftaranList as $p): ?>
              <option value="<?= (int)$p['id'] ?>" data-pelanggan_id="<?= (int)$p['pelanggan_id'] ?>" <?= $fPendaftaran === (int)$p['id'] ? 'selected' : '' ?>>
                <?= e($p['nama_siswa']) ?> — <?= e($p['nama_paket']) ?> (<?= e($p['jenjang_kode']) ?>)
              </option>
              <?php endforeach; ?>
            </select>
            <div class="invalid-feedback">Pilih siswa aktif.</div>
          </div>

          <!-- Pilih Mata Pelajaran -->
          <div class="col-12">
            <label class="form-label fw-semibold small" for="tbMapel">Mata Pelajaran <span class="text-danger">*</span></label>
            <select class="form-select" id="tbMapel" name="mata_pelajaran_id" required disabled>
              <option value="">— Pilih siswa terlebih dahulu —</option>
            </select>
            <div class="invalid-feedback">Pilih mata pelajaran.</div>
          </div>

          <!-- Periode Bulan & Nilai -->
          <div class="col-md-7">
            <label class="form-label fw-semibold small" for="tbPeriode">Periode Evaluasi <span class="text-danger">*</span></label>
            <input type="month" class="form-control" id="tbPeriode" name="periode" value="<?= e($fPeriode ?: date('Y-m')) ?>" required>
            <div class="invalid-feedback">Pilih bulan dan tahun evaluasi.</div>
          </div>
          <div class="col-md-5">
            <label class="form-label fw-semibold small" for="tbNilai">Skor Nilai (0 - 100) <span class="text-danger">*</span></label>
            <input type="number" class="form-control" id="tbNilai" name="nilai" min="0" max="100" step="0.1" placeholder="85.5" required>
            <div class="invalid-feedback">Nilai antara 0 hingga 100.</div>
          </div>

          <!-- Catatan -->
          <div class="col-12">
            <label class="form-label fw-semibold small" for="tbCatatan">Catatan Perkembangan Belajar</label>
            <textarea class="form-control" id="tbCatatan" name="catatan" rows="3" maxlength="500" placeholder="Contoh: Pemahaman konsep aljabar sangat baik, latihan soal cerita perlu diperbanyak."></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary" id="btnSimpanNilai" disabled>Simpan Evaluasi</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Edit Nilai -->
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="emJudul" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= e(url('riwayat_akademik/proses.php')) ?>" class="modal-content needs-validation" novalidate data-loading>
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="edit">
      <input type="hidden" name="id" id="emId">
      <div class="modal-header border-0 pb-0">
        <h2 class="modal-title h5" id="emJudul">Edit Nilai &amp; Catatan</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label fw-semibold small" for="emNilai">Skor Nilai (0 - 100) <span class="text-danger">*</span></label>
            <input type="number" class="form-control" id="emNilai" name="nilai" min="0" max="100" step="0.1" required>
            <div class="invalid-feedback">Nilai antara 0 hingga 100.</div>
          </div>
          <div class="col-12">
            <label class="form-label fw-semibold small" for="emCatatan">Catatan Perkembangan Belajar</label>
            <textarea class="form-control" id="emCatatan" name="catatan" rows="3" maxlength="500"></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<script id="mapelData" type="application/json"><?= $jsMapelData ?></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const mapelByDaftar = JSON.parse(document.getElementById('mapelData').textContent);
  const selDaftar     = document.getElementById('tbPendaftaran');
  const selMapel      = document.getElementById('tbMapel');
  const btnSimpan     = document.getElementById('btnSimpanNilai');

  function updateMapelOption() {
    const pid = parseInt(selDaftar.value) || 0;
    selMapel.innerHTML = '<option value="">— Pilih mata pelajaran —</option>';

    if (!pid || !mapelByDaftar[pid]) {
      selMapel.disabled = true;
      btnSimpan.disabled = true;
      return;
    }

    const items = mapelByDaftar[pid];
    items.forEach(function (m) {
      const opt = document.createElement('option');
      opt.value = m.id;
      opt.textContent = m.nama;
      selMapel.appendChild(opt);
    });

    selMapel.disabled = false;
    btnSimpan.disabled = false;
  }

  selDaftar.addEventListener('change', updateMapelOption);
  if (selDaftar.value) {
    updateMapelOption();
  }

  // Edit modal
  const edModal = document.getElementById('editModal');
  if (edModal) {
    edModal.addEventListener('show.bs.modal', function (e) {
      const b = e.relatedTarget;
      document.getElementById('emId').value      = b.dataset.id;
      document.getElementById('emNilai').value   = b.dataset.nilai;
      document.getElementById('emCatatan').value = b.dataset.catatan;
    });
  }
});
</script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
