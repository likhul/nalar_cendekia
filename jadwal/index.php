<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

$pdo = db();

$fHari         = (int) input('hari');
$fPendaftaran  = (int) input('pendaftaran_id');
$q             = input('q');

// Daftar hari
$namaHari = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

// Where clauses
$where  = [];
$params = [];

if ($fHari >= 1 && $fHari <= 7) {
    $where[] = 'j.hari = :hari';
    $params['hari'] = $fHari;
}
if ($fPendaftaran > 0) {
    $where[] = 'j.pendaftaran_id = :pendaftaran_id';
    $params['pendaftaran_id'] = $fPendaftaran;
}
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(pl.nama_siswa LIKE :q1 OR mp.nama LIKE :q2 OR j.pengajar LIKE :q3 OR j.ruang LIKE :q4)';
    $params['q1'] = $params['q2'] = $params['q3'] = $params['q4'] = $like;
}

// Cek apakah tabel jadwal sudah ada, jika belum jalankan migrasi
try {
    $pdo->query("SELECT 1 FROM jadwal LIMIT 1");
} catch (Throwable $e) {
    @include_once __DIR__ . '/../database/migrate.php';
}

// Cek ketersediaan kolom jadwal_id di presensi
$hasJadwalId = false;
try {
    $pdo->query("SELECT jadwal_id FROM presensi LIMIT 1");
    $hasJadwalId = true;
} catch (Throwable $e) {
    try {
        $pdo->exec("ALTER TABLE `presensi` ADD COLUMN `jadwal_id` INT UNSIGNED NULL AFTER `pelanggan_id`");
        $hasJadwalId = true;
    } catch (Throwable $ex) {
        $hasJadwalId = false;
    }
}
$presensiSql = $hasJadwalId ? "(SELECT COUNT(*) FROM presensi pr WHERE pr.jadwal_id = j.id)" : "0";

$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("
    SELECT j.*,
           mp.nama AS nama_mapel,
           pl.id AS pelanggan_id, pl.nama_siswa, pl.jenjang,
           pb.nama_paket,
           t.id AS tentor_id_ref, t.kode_tentor,
           $presensiSql AS jml_presensi
    FROM jadwal j
    JOIN pendaftaran d ON d.id = j.pendaftaran_id
    JOIN pelanggan pl ON pl.id = d.pelanggan_id
    LEFT JOIN paket_bimbel pb ON pb.id = d.paket_id
    JOIN mata_pelajaran mp ON mp.id = j.mata_pelajaran_id
    LEFT JOIN tentor t ON (t.id = j.tentor_id OR t.nama = j.pengajar OR j.pengajar LIKE CONCAT('%', t.nama, '%'))
    $w
    ORDER BY j.hari, j.jam_mulai, pl.nama_siswa
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Pre-load data tentor aktif untuk pilihan pengajar
$tentorList = $pdo->query("SELECT id, kode_tentor, nama, gelar FROM tentor WHERE status = 'aktif' ORDER BY nama")->fetchAll();

// Pre-load data pendaftaran aktif beserta mapel yang diambil untuk modal tambah
$pendaftaranList = $pdo->query("
    SELECT d.id, pl.nama_siswa, COALESCE(pb.nama_paket, 'Les Satuan') AS nama_paket, jn.kode AS jenjang_kode
    FROM pendaftaran d
    JOIN pelanggan pl ON pl.id = d.pelanggan_id
    LEFT JOIN paket_bimbel pb ON pb.id = d.paket_id
    JOIN jenjang_pendidikan jn ON jn.id = d.jenjang_id
    WHERE d.status = 'aktif'
    ORDER BY pl.nama_siswa
")->fetchAll();

// Mapel per pendaftaran
$pdmRaw = $pdo->query("
    SELECT pdm.pendaftaran_id, mp.id AS mapel_id, mp.nama AS nama_mapel, pdm.is_paket
    FROM pendaftaran_mapel pdm
    JOIN mata_pelajaran mp ON mp.id = pdm.mata_pelajaran_id
    ORDER BY pdm.is_paket DESC, mp.nama
")->fetchAll();

$mapelByPendaftaran = [];
foreach ($pdmRaw as $r) {
    $mapelByPendaftaran[(int)$r['pendaftaran_id']][] = [
        'id'       => (int) $r['mapel_id'],
        'nama'     => $r['nama_mapel'],
        'is_paket' => (int) $r['is_paket'],
    ];
}

$jsPendaftaranMapel = json_encode($mapelByPendaftaran, JSON_UNESCAPED_UNICODE);

// Ringkasan per hari
$ringHari = $pdo->query("
    SELECT hari, COUNT(*) AS n FROM jadwal WHERE aktif = 1 GROUP BY hari
")->fetchAll(PDO::FETCH_KEY_PAIR);

$pageTitle  = 'Jadwal Belajar';
$activeMenu = 'jadwal';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <h1 class="h4 fw-bold mb-1">Jadwal Bimbingan Belajar</h1>
    <p class="small text-muted mb-0">Kelola jadwal bimbingan belajar siswa berdasarkan paket dan mata pelajaran yang diambil.</p>
  </div>
  <?php if (is_admin()): ?>
  <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#tambahModal">
    <i class="bi bi-plus-lg me-1"></i>Tambah jadwal
  </button>
  <?php endif; ?>
</div>

<!-- Filter Tab Hari -->
<div class="d-flex flex-wrap gap-2 mb-3">
  <a href="<?= e(url('jadwal/index.php' . ($fPendaftaran > 0 ? '?pendaftaran_id=' . $fPendaftaran : ''))) ?>"
     class="btn btn-sm <?= $fHari === 0 ? 'btn-primary' : 'btn-outline-secondary' ?>">
    Semua Hari <span class="badge bg-secondary ms-1"><?= count($rows) ?></span>
  </a>
  <?php foreach ($namaHari as $idx => $nama): ?>
  <a href="<?= e(url('jadwal/index.php?hari=' . $idx . ($fPendaftaran > 0 ? '&pendaftaran_id=' . $fPendaftaran : ''))) ?>"
     class="btn btn-sm <?= $fHari === $idx ? 'btn-primary' : 'btn-outline-secondary' ?>">
    <?= $nama ?>
    <?php if (!empty($ringHari[$idx])): ?>
      <span class="badge bg-primary-subtle text-primary ms-1"><?= (int) $ringHari[$idx] ?></span>
    <?php endif; ?>
  </a>
  <?php endforeach; ?>
</div>

<!-- Filter Pencarian -->
<div class="card mb-3"><div class="card-body py-2">
  <form method="get" class="row g-2 align-items-end">
    <?php if ($fHari > 0): ?><input type="hidden" name="hari" value="<?= $fHari ?>"><?php endif; ?>
    <?php if ($fPendaftaran > 0): ?><input type="hidden" name="pendaftaran_id" value="<?= $fPendaftaran ?>"><?php endif; ?>
    <div class="col-12 col-md-8 col-lg-6">
      <input type="search" class="form-control form-control-sm" name="q" value="<?= e($q) ?>" placeholder="Cari siswa, mata pelajaran, pengajar, atau ruang...">
    </div>
    <div class="col-12 col-md-4 col-lg-3 d-flex gap-2">
      <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-search me-1"></i>Filter</button>
      <?php if ($w !== ''): ?>
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('jadwal/index.php')) ?>">Reset</a>
      <?php endif; ?>
    </div>
  </form>
</div></div>

<!-- Tabel Jadwal -->
<div class="card"><div class="card-body">
  <?php if (!$rows): ?>
    <div class="empty-state">
      <i class="bi bi-calendar3-week"></i>
      <div>Belum ada jadwal belajar<?= $fHari > 0 ? ' di hari ' . $namaHari[$fHari] : '' ?>.</div>
    </div>
  <?php else: ?>
  <div class="table-wrap"><table class="table table-pro align-middle">
    <thead><tr>
      <th style="width: 100px;">Hari</th>
      <th style="width: 130px;">Waktu</th>
      <th>Siswa &amp; Paket</th>
      <th>Mata Pelajaran</th>
      <th>Ruang &amp; Pengajar</th>
      <th class="text-center">Presensi</th>
      <th class="text-center">Status</th>
      <?php if (is_admin()): ?><th class="text-end">Aksi</th><?php endif; ?>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr class="<?= (int)$r['aktif'] ? '' : 'opacity-50' ?>">
        <td>
          <span class="badge bg-secondary-subtle text-secondary fw-bold">
            <?= $namaHari[(int)$r['hari']] ?? '-' ?>
          </span>
        </td>
        <td class="fw-semibold text-nowrap">
          <i class="bi bi-clock me-1 text-muted"></i>
          <?= substr($r['jam_mulai'], 0, 5) ?> - <?= substr($r['jam_selesai'], 0, 5) ?>
        </td>
        <td>
          <a href="<?= e(url('pelanggan/detail.php?id=' . (int)$r['pelanggan_id'])) ?>" class="fw-semibold text-decoration-none">
            <?= e($r['nama_siswa']) ?>
          </a>
          <div class="small text-muted"><?= e($r['nama_paket']) ?> (<?= e($r['jenjang']) ?>)</div>
        </td>
        <td>
          <span class="fw-semibold"><?= e($r['nama_mapel']) ?></span>
        </td>
        <td class="small">
          <div><i class="bi bi-geo-alt me-1 text-muted"></i><?= e($r['ruang'] ?: 'TBA') ?></div>
          <?php if (!empty($r['tentor_id_ref'])): ?>
            <div><i class="bi bi-person-workspace me-1 text-primary"></i><a href="<?= e(url('tentor/detail.php?id=' . (int)$r['tentor_id_ref'])) ?>" class="text-decoration-none fw-semibold text-dark hover-primary"><?= e($r['pengajar']) ?></a></div>
          <?php else: ?>
            <div><i class="bi bi-person me-1 text-muted"></i><?= e($r['pengajar'] ?: 'TBA') ?></div>
          <?php endif; ?>
        </td>
        <td class="text-center">
          <span class="badge bg-info-subtle text-info"><?= (int)$r['jml_presensi'] ?>x</span>
        </td>
        <td class="text-center">
          <?= (int)$r['aktif']
            ? '<span class="badge bg-success-subtle text-success">Aktif</span>'
            : '<span class="badge bg-secondary-subtle text-secondary">Nonaktif</span>' ?>
        </td>
        <?php if (is_admin()): ?>
        <td class="text-end text-nowrap">
          <button type="button" class="btn btn-sm btn-outline-primary"
            data-bs-toggle="modal" data-bs-target="#editModal"
            data-id="<?= (int)$r['id'] ?>"
            data-hari="<?= (int)$r['hari'] ?>"
            data-mulai="<?= e(substr($r['jam_mulai'], 0, 5)) ?>"
            data-selesai="<?= e(substr($r['jam_mulai'], 0, 5)) ?>"
            data-ruang="<?= e((string)$r['ruang']) ?>"
            data-pengajar="<?= e((string)$r['pengajar']) ?>"
            data-aktif="<?= (int)$r['aktif'] ?>"
            title="Edit">
            <i class="bi bi-pencil"></i>
          </button>

          <?php $bisaHapus = ((int)$r['jml_presensi'] === 0); ?>
          <form method="post" action="<?= e(url('jadwal/proses.php')) ?>" class="d-inline"
            <?= $bisaHapus ? 'data-confirm="Hapus jadwal ini?" data-loading' : '' ?>>
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="hapus">
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <button class="btn btn-sm btn-outline-danger" type="submit" title="Hapus"
              <?= !$bisaHapus ? 'disabled title="Sudah memiliki catatan presensi"' : '' ?>>
              <i class="bi bi-trash"></i>
            </button>
          </form>
        </td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div></div>

<?php if (is_admin()): ?>
<!-- Modal Tambah Jadwal -->
<div class="modal fade" id="tambahModal" tabindex="-1" aria-labelledby="tmJudul" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= e(url('jadwal/proses.php')) ?>" class="modal-content needs-validation" novalidate data-loading>
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="tambah">
      <div class="modal-header border-0 pb-0">
        <h2 class="modal-title h5" id="tmJudul">Tambah Jadwal Belajar</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <!-- Pilih Pendaftaran Siswa -->
          <div class="col-12">
            <label class="form-label fw-semibold small" for="tbPendaftaran">Pendaftaran Siswa <span class="text-danger">*</span></label>
            <select class="form-select ts-select" id="tbPendaftaran" name="pendaftaran_id" required>
              <option value="">— Cari atau pilih siswa aktif —</option>
              <?php foreach ($pendaftaranList as $p): ?>
              <option value="<?= (int)$p['id'] ?>" <?= $fPendaftaran === (int)$p['id'] ? 'selected' : '' ?>>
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

          <!-- Hari -->
          <div class="col-md-6">
            <label class="form-label fw-semibold small" for="tbHari">Hari <span class="text-danger">*</span></label>
            <select class="form-select" id="tbHari" name="hari" required>
              <?php foreach ($namaHari as $idx => $nama): ?>
              <option value="<?= $idx ?>" <?= $fHari === $idx ? 'selected' : '' ?>><?= $nama ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <!-- Jam Mulai & Selesai -->
          <div class="col-md-3">
            <label class="form-label fw-semibold small" for="tbMulai">Mulai <span class="text-danger">*</span></label>
            <input type="time" class="form-control" id="tbMulai" name="jam_mulai" value="15:00" required>
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold small" for="tbSelesai">Selesai <span class="text-danger">*</span></label>
            <input type="time" class="form-control" id="tbSelesai" name="jam_selesai" value="16:30" required>
          </div>

          <!-- Ruang & Pengajar -->
          <div class="col-md-6">
            <label class="form-label fw-semibold small" for="tbRuang">Ruang</label>
            <input type="text" class="form-control" id="tbRuang" name="ruang" placeholder="Misal: R. Cendekia 1" maxlength="50">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold small" for="tbPengajar">Pengajar / Tutor</label>
            <input type="text" class="form-control" id="tbPengajar" name="pengajar" list="tentorOptions" placeholder="Pilih tentor / ketik nama" maxlength="100">
          </div>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary" id="btnSimpanJadwal" disabled>Simpan Jadwal</button>
      </div>
    </form>
  </div>
</div>

<!-- Datalist Tentor Aktif -->
<datalist id="tentorOptions">
  <?php foreach ($tentorList as $t): ?>
    <option value="<?= e($t['nama']) ?><?= $t['gelar'] ? ', ' . e($t['gelar']) : '' ?>"><?= e($t['kode_tentor']) ?></option>
  <?php endforeach; ?>
</datalist>

<!-- Modal Edit Jadwal -->
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="emJudul" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= e(url('jadwal/proses.php')) ?>" class="modal-content needs-validation" novalidate data-loading>
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="edit">
      <input type="hidden" name="id" id="emId">
      <div class="modal-header border-0 pb-0">
        <h2 class="modal-title h5" id="emJudul">Edit Jadwal Belajar</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label fw-semibold small" for="emHari">Hari <span class="text-danger">*</span></label>
            <select class="form-select" id="emHari" name="hari" required>
              <?php foreach ($namaHari as $idx => $nama): ?>
              <option value="<?= $idx ?>"><?= $nama ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold small" for="emMulai">Mulai <span class="text-danger">*</span></label>
            <input type="time" class="form-control" id="emMulai" name="jam_mulai" required>
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold small" for="emSelesai">Selesai <span class="text-danger">*</span></label>
            <input type="time" class="form-control" id="emSelesai" name="jam_selesai" required>
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold small" for="emRuang">Ruang</label>
            <input type="text" class="form-control" id="emRuang" name="ruang" maxlength="50">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold small" for="emPengajar">Pengajar / Tutor</label>
            <input type="text" class="form-control" id="emPengajar" name="pengajar" list="tentorOptions" placeholder="Pilih tentor / ketik nama" maxlength="100">
          </div>
          <div class="col-12">
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" id="emAktif" name="aktif" value="1">
              <label class="form-check-label fw-semibold small" for="emAktif">Jadwal aktif</label>
            </div>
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

<script id="pdmData" type="application/json"><?= $jsPendaftaranMapel ?></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const mapelByDaftar = JSON.parse(document.getElementById('pdmData').textContent);
  const selDaftar     = document.getElementById('tbPendaftaran');
  const selMapel      = document.getElementById('tbMapel');
  const btnSimpan     = document.getElementById('btnSimpanJadwal');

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
      const label = m.nama + (m.is_paket ? ' (Paket)' : ' (Satuan / Tambahan)');
      const opt = document.createElement('option');
      opt.value = m.id;
      opt.textContent = label;
      selMapel.appendChild(opt);
    });

    selMapel.disabled = false;
    btnSimpan.disabled = false;
  }

  selDaftar.addEventListener('change', updateMapelOption);
  if (selDaftar.value) {
    updateMapelOption();
  }

  // Edit modal populate
  const edModal = document.getElementById('editModal');
  if (edModal) {
    edModal.addEventListener('show.bs.modal', function (e) {
      const b = e.relatedTarget;
      document.getElementById('emId').value       = b.dataset.id;
      document.getElementById('emHari').value     = b.dataset.hari;
      document.getElementById('emMulai').value    = b.dataset.mulai;
      document.getElementById('emSelesai').value  = b.dataset.selesai;
      document.getElementById('emRuang').value    = b.dataset.ruang;
      document.getElementById('emPengajar').value = b.dataset.pengajar;
      document.getElementById('emAktif').checked  = (b.dataset.aktif === '1');
    });
  }
});
</script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
