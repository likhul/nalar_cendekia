<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

$pdo = db();

// Self-healing migration jika tabel tentor belum ada
try {
    $pdo->query("SELECT 1 FROM tentor LIMIT 1");
} catch (Throwable $e) {
    @include_once __DIR__ . '/../database/migrate.php';
}

$fStatus  = trim(input('status'));
$fMapel   = (int) input('mapel_id');
$q        = trim(input('q'));

$where  = [];
$params = [];

if ($fStatus !== '' && in_array($fStatus, ['aktif', 'cuti', 'nonaktif'], true)) {
    $where[] = 't.status = :status';
    $params['status'] = $fStatus;
}

if ($fMapel > 0) {
    $where[] = 'EXISTS (SELECT 1 FROM tentor_mapel tm WHERE tm.tentor_id = t.id AND tm.mata_pelajaran_id = :mapel_id)';
    $params['mapel_id'] = $fMapel;
}

if ($q !== '') {
    $where[] = '(t.nama LIKE :q1 OR t.kode_tentor LIKE :q2 OR t.spesialisasi LIKE :q3 OR t.no_telepon LIKE :q4)';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $params['q1'] = $params['q2'] = $params['q3'] = $params['q4'] = $like;
}

$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("
    SELECT t.*,
           (SELECT COUNT(*) FROM kelas k WHERE k.tentor_id = t.id AND k.aktif = 1) AS jml_kelas,
           (SELECT COUNT(*) FROM jadwal j WHERE (j.tentor_id = t.id OR j.pengajar LIKE CONCAT('%', t.nama, '%')) AND j.aktif = 1) AS jml_jadwal,
           (SELECT GROUP_CONCAT(CONCAT(mp.id, '::', mp.nama, '::', jn.kode) ORDER BY jn.urutan, mp.nama SEPARATOR '||')
            FROM tentor_mapel tm
            JOIN mata_pelajaran mp ON mp.id = tm.mata_pelajaran_id
            JOIN jenjang_pendidikan jn ON jn.id = mp.jenjang_id
            WHERE tm.tentor_id = t.id
           ) AS mapel_info,
           (SELECT GROUP_CONCAT(CONCAT(k.id, '::', k.nama_kelas) ORDER BY k.nama_kelas SEPARATOR '||')
            FROM kelas k
            WHERE k.tentor_id = t.id AND k.aktif = 1
           ) AS kelas_info
    FROM tentor t
    $w
    ORDER BY CASE t.status WHEN 'aktif' THEN 1 WHEN 'cuti' THEN 2 ELSE 3 END, t.nama ASC
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

// List Mapel grouped by jenjang untuk form modal & filter
$mapelRaw = $pdo->query("
    SELECT mp.id, mp.nama, jn.kode AS jenjang_kode, jn.nama AS jenjang_nama
    FROM mata_pelajaran mp
    JOIN jenjang_pendidikan jn ON jn.id = mp.jenjang_id
    WHERE mp.aktif = 1
    ORDER BY jn.urutan, mp.urutan, mp.nama
")->fetchAll();

$mapelGrouped = [];
foreach ($mapelRaw as $m) {
    $mapelGrouped[$m['jenjang_kode']][] = $m;
}

// KPI Ringkasan
$totalAktif      = 0;
$totalKelasAll   = 0;
$totalJadwalAll  = 0;
$totalTarif      = 0;
foreach ($rows as $r) {
    if ($r['status'] === 'aktif') $totalAktif++;
    $totalKelasAll += (int) $r['jml_kelas'];
    $totalJadwalAll += (int) $r['jml_jadwal'];
    $totalTarif += (int) $r['tarif_per_sesi'];
}
$avgTarif = count($rows) > 0 ? (int)($totalTarif / count($rows)) : 60000;

$pageTitle  = 'Master Data Tentor & Pengajar';
$activeMenu = 'tentor';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <h1 class="h4 fw-bold mb-1">Data Tentor &amp; Pengajar</h1>
    <p class="small text-muted mb-0">Kelola tenaga pengajar bimbel, pembagian mata pelajaran, rombel kelas asuhan, dan kontak komunikasi langsung.</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a href="<?= e(url('tentor/honor.php')) ?>" class="btn btn-sm btn-outline-success fw-semibold" title="Rekapitulasi Honor & Payroll Tentor">
      <i class="bi bi-cash-coin me-1"></i>Rekap Payroll
    </a>
    <?php if (is_admin()): ?>
      <button type="button" class="btn btn-sm btn-primary fw-semibold" data-bs-toggle="modal" data-bs-target="#tambahModal">
        <i class="bi bi-person-plus-fill me-1"></i>Tambah Tentor Baru
      </button>
    <?php endif; ?>
  </div>
</div>

<!-- KPI Cards -->
<div class="row g-2 mb-3">
  <div class="col-6 col-md-3">
    <div class="stat-card p-3">
      <div class="d-flex justify-content-between align-items-center">
        <div>
          <div class="small text-muted">Tentor Aktif</div>
          <div class="h4 fw-bold mb-0 text-success"><?= number_format($totalAktif) ?></div>
        </div>
        <div class="text-success fs-3 opacity-50"><i class="bi bi-person-check-fill"></i></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card p-3">
      <div class="d-flex justify-content-between align-items-center">
        <div>
          <div class="small text-muted">Rombel Terbina</div>
          <div class="h4 fw-bold mb-0 text-primary"><?= number_format($totalKelasAll) ?></div>
        </div>
        <div class="text-primary fs-3 opacity-50"><i class="bi bi-people-fill"></i></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card p-3">
      <div class="d-flex justify-content-between align-items-center">
        <div>
          <div class="small text-muted">Slot Jadwal Aktif</div>
          <div class="h4 fw-bold mb-0 text-warning"><?= number_format($totalJadwalAll) ?></div>
        </div>
        <div class="text-warning fs-3 opacity-50"><i class="bi bi-calendar3-event"></i></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card p-3">
      <div class="d-flex justify-content-between align-items-center">
        <div>
          <div class="small text-muted">Rata-rata Honor/Sesi</div>
          <div class="h5 fw-bold mb-0 text-dark">Rp <?= number_format($avgTarif, 0, ',', '.') ?></div>
        </div>
        <div class="text-secondary fs-3 opacity-50"><i class="bi bi-cash-stack"></i></div>
      </div>
    </div>
  </div>
</div>

<!-- Filter Bar -->
<div class="card border-0 shadow-sm p-3 mb-3">
  <form method="get" class="row g-2 align-items-end">
    <div class="col-12 col-md-4">
      <label class="form-label small fw-semibold text-muted mb-1">Cari Tentor</label>
      <div class="input-group input-group-sm">
        <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
        <input type="text" name="q" class="form-control" placeholder="Nama, kode, spesialisasi, telepon..." value="<?= e($q) ?>">
      </div>
    </div>
    <div class="col-6 col-md-3">
      <label class="form-label small fw-semibold text-muted mb-1">Status</label>
      <select name="status" class="form-select form-select-sm">
        <option value="">Semua Status</option>
        <option value="aktif" <?= $fStatus === 'aktif' ? 'selected' : '' ?>>Aktif</option>
        <option value="cuti" <?= $fStatus === 'cuti' ? 'selected' : '' ?>>Cuti</option>
        <option value="nonaktif" <?= $fStatus === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
      </select>
    </div>
    <div class="col-6 col-md-3">
      <label class="form-label small fw-semibold text-muted mb-1">Mata Pelajaran</label>
      <select name="mapel_id" class="form-select form-select-sm">
        <option value="0">Semua Mata Pelajaran</option>
        <?php foreach ($mapelGrouped as $jnKode => $mItems): ?>
          <optgroup label="Jenjang <?= e($jnKode) ?>">
            <?php foreach ($mItems as $m): ?>
              <option value="<?= (int)$m['id'] ?>" <?= $fMapel === (int)$m['id'] ? 'selected' : '' ?>>
                <?= e($m['nama']) ?> (<?= e($jnKode) ?>)
              </option>
            <?php endforeach; ?>
          </optgroup>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-md-2 d-flex gap-1">
      <button type="submit" class="btn btn-sm btn-primary w-100 fw-semibold"><i class="bi bi-filter me-1"></i>Filter</button>
      <?php if ($fStatus !== '' || $fMapel > 0 || $q !== ''): ?>
        <a href="<?= e(url('tentor/index.php')) ?>" class="btn btn-sm btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a>
      <?php endif; ?>
    </div>
  </form>
</div>

<!-- Daftar Tentor Table / Cards -->
<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead class="table-light small text-muted text-uppercase">
        <tr>
          <th style="min-width: 220px;">Tentor &amp; Profil</th>
          <th style="min-width: 170px;">Kontak WhatsApp</th>
          <th style="min-width: 230px;">Mata Pelajaran Diampu</th>
          <th style="min-width: 180px;">Rombel Kelas Binaan</th>
          <th style="min-width: 130px;">Honor &amp; Status</th>
          <th class="text-end" style="min-width: 130px;">Aksi</th>
        </tr>
      </thead>
      <tbody class="small">
        <?php if (empty($rows)): ?>
          <tr>
            <td colspan="6" class="text-center py-4 text-muted">
              <i class="bi bi-person-x fs-2 d-block mb-1 opacity-50"></i>
              Belum ada data tentor yang sesuai dengan kriteria pencarian.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($rows as $r):
            // Parse mapel
            $mapelList = [];
            if (!empty($r['mapel_info'])) {
                foreach (explode('||', $r['mapel_info']) as $mStr) {
                    $mParts = explode('::', $mStr);
                    if (count($mParts) >= 3) {
                        $mapelList[] = [
                            'id' => (int)$mParts[0],
                            'nama' => $mParts[1],
                            'jenjang' => $mParts[2],
                        ];
                    }
                }
            }
            // Parse kelas
            $kelasList = [];
            if (!empty($r['kelas_info'])) {
                foreach (explode('||', $r['kelas_info']) as $kStr) {
                    $kParts = explode('::', $kStr);
                    if (count($kParts) >= 2) {
                        $kelasList[] = [
                            'id' => (int)$kParts[0],
                            'nama' => $kParts[1],
                        ];
                    }
                }
            }
            // Format phone for WA
            $rawWa = preg_replace('/[^0-9]/', '', (string)$r['no_telepon']);
            if (str_starts_with($rawWa, '0')) {
                $rawWa = '62' . substr($rawWa, 1);
            }
            $namaLengkap = e($r['nama']) . ($r['gelar'] ? ', <span class="text-muted">' . e($r['gelar']) . '</span>' : '');
            $initial = mb_strtoupper(mb_substr($r['nama'], 0, 1));
          ?>
            <tr>
              <td>
                <div class="d-flex align-items-center gap-2">
                  <div class="rounded-circle bg-primary-subtle text-primary fw-bold d-flex align-items-center justify-content-center flex-shrink-0" style="width: 38px; height: 38px; font-size: 0.95rem;">
                    <?= $initial ?>
                  </div>
                  <div>
                    <a href="<?= e(url('tentor/detail.php?id=' . $r['id'])) ?>" class="fw-bold text-dark text-decoration-none hover-primary">
                      <?= $namaLengkap ?>
                    </a>
                    <div class="d-flex align-items-center gap-2 mt-0">
                      <span class="badge bg-light text-secondary border font-monospace" style="font-size: 0.7rem;"><?= e($r['kode_tentor']) ?></span>
                      <?php if ($r['spesialisasi']): ?>
                        <span class="text-muted text-truncate d-inline-block" style="max-width: 140px;" title="<?= e($r['spesialisasi']) ?>">
                          <i class="bi bi-star-fill text-warning me-1" style="font-size: 0.65rem;"></i><?= e($r['spesialisasi']) ?>
                        </span>
                      <?php endif; ?>
                    </div>
                  </div>
                </div>
              </td>
              <td>
                <div class="d-flex flex-column gap-1">
                  <a href="https://wa.me/<?= e($rawWa) ?>?text=<?= urlencode('Halo Kak ' . $r['nama'] . ' 👋 Salam hangat dari manajemen Bimbel Nalar Cendekia. Terima kasih atas dedikasi mengajarnya! ✨') ?>"
                     target="_blank" class="btn btn-outline-success btn-sm py-0 px-2 d-inline-flex align-items-center gap-1 w-fit">
                    <i class="bi bi-whatsapp"></i> <?= e($r['no_telepon']) ?>
                  </a>
                  <?php if (!empty($r['email'])): ?>
                    <span class="text-muted" style="font-size: 0.75rem;"><i class="bi bi-envelope me-1"></i><?= e($r['email']) ?></span>
                  <?php endif; ?>
                </div>
              </td>
              <td>
                <?php if (empty($mapelList)): ?>
                  <span class="text-muted fst-italic">Belum diatur</span>
                <?php else: ?>
                  <div class="d-flex flex-wrap gap-1">
                    <?php foreach ($mapelList as $mItem): ?>
                      <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle" style="font-size: 0.72rem;">
                        <?= e($mItem['nama']) ?> <span class="badge bg-white text-secondary py-0 px-1 border"><?= e($mItem['jenjang']) ?></span>
                      </span>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </td>
              <td>
                <?php if (empty($kelasList)): ?>
                  <span class="badge bg-light text-muted border">Belum ada kelas</span>
                <?php else: ?>
                  <div class="d-flex flex-wrap gap-1">
                    <?php foreach ($kelasList as $kItem): ?>
                      <a href="<?= e(url('kelas/detail.php?id=' . $kItem['id'])) ?>" class="badge bg-primary-subtle text-primary border border-primary-subtle text-decoration-none">
                        <i class="bi bi-people me-1"></i><?= e($kItem['nama']) ?>
                      </a>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </td>
              <td>
                <div class="fw-semibold text-dark">Rp <?= number_format((int)$r['tarif_per_sesi'], 0, ',', '.') ?></div>
                <div class="mt-1">
                  <?php if ($r['status'] === 'aktif'): ?>
                    <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-circle-fill me-1" style="font-size: 0.45rem;"></i>Aktif</span>
                  <?php elseif ($r['status'] === 'cuti'): ?>
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle"><i class="bi bi-pause-circle me-1"></i>Cuti</span>
                  <?php else: ?>
                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">Nonaktif</span>
                  <?php endif; ?>
                </div>
              </td>
              <td class="text-end">
                <div class="btn-group btn-group-sm">
                  <a href="<?= e(url('tentor/detail.php?id=' . $r['id'])) ?>" class="btn btn-outline-primary" title="Lihat Profil & Jadwal">
                    <i class="bi bi-eye"></i>
                  </a>
                  <?php if (is_admin()): ?>
                    <button type="button" class="btn btn-outline-secondary btn-edit-tentor"
                            data-id="<?= $r['id'] ?>"
                            data-kode="<?= e($r['kode_tentor']) ?>"
                            data-nama="<?= e($r['nama']) ?>"
                            data-gelar="<?= e($r['gelar'] ?? '') ?>"
                            data-telepon="<?= e($r['no_telepon']) ?>"
                            data-email="<?= e($r['email'] ?? '') ?>"
                            data-spesialisasi="<?= e($r['spesialisasi'] ?? '') ?>"
                            data-tarif="<?= (int)$r['tarif_per_sesi'] ?>"
                            data-status="<?= e($r['status']) ?>"
                            data-catatan="<?= e($r['catatan'] ?? '') ?>"
                            data-mapels="<?= e(json_encode(array_column($mapelList, 'id'))) ?>"
                            title="Edit Data Tentor">
                      <i class="bi bi-pencil"></i>
                    </button>
                    <form method="post" action="<?= e(url('tentor/proses.php')) ?>" class="d-inline" onsubmit="return confirm('Hapus tentor <?= e(addslashes($r['nama'])) ?>? Hubungan kelas terkait akan dilepaskan.');">
                      <?= csrf_field() ?>
                      <input type="hidden" name="aksi" value="hapus">
                      <input type="hidden" name="id" value="<?= $r['id'] ?>">
                      <button type="submit" class="btn btn-outline-danger" title="Hapus Tentor">
                        <i class="bi bi-trash"></i>
                      </button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal Tambah Tentor -->
<div class="modal fade" id="tambahModal" tabindex="-1" aria-labelledby="tambahJudul" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <form method="post" action="<?= e(url('tentor/proses.php')) ?>" class="modal-content border-0 shadow">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="tambah">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold" id="tambahJudul"><i class="bi bi-person-plus-fill me-2 text-primary"></i>Tambah Tentor Baru</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body small">
        <div class="row g-2 mb-3">
          <div class="col-12 col-md-8">
            <label class="form-label fw-semibold">Nama Lengkap Tentor <span class="text-danger">*</span></label>
            <input type="text" class="form-control form-control-sm" name="nama" placeholder="Contoh: Budi Santoso / Sarah Maulida" required>
          </div>
          <div class="col-12 col-md-4">
            <label class="form-label fw-semibold">Gelar Akademik</label>
            <input type="text" class="form-control form-control-sm" name="gelar" placeholder="Contoh: S.Si, M.Pd, S.Pd">
          </div>
        </div>

        <div class="row g-2 mb-3">
          <div class="col-12 col-md-6">
            <label class="form-label fw-semibold">Nomor WhatsApp / HP <span class="text-danger">*</span></label>
            <div class="input-group input-group-sm">
              <span class="input-group-text"><i class="bi bi-whatsapp text-success"></i></span>
              <input type="tel" class="form-control" name="no_telepon" placeholder="Contoh: 081234567890" required>
            </div>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label fw-semibold">Alamat Email</label>
            <div class="input-group input-group-sm">
              <span class="input-group-text"><i class="bi bi-envelope"></i></span>
              <input type="email" class="form-control" name="email" placeholder="Contoh: tentor@nalarcendekia.id">
            </div>
          </div>
        </div>

        <div class="row g-2 mb-3">
          <div class="col-12 col-md-6">
            <label class="form-label fw-semibold">Spesialisasi / Keunggulan Mengajar</label>
            <input type="text" class="form-control form-control-sm" name="spesialisasi" placeholder="Contoh: TPS Penalaran, Matematika UTBK, Olimpiade">
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label fw-semibold">Honorarium / Sesi</label>
            <div class="input-group input-group-sm">
              <span class="input-group-text">Rp</span>
              <input type="number" class="form-control" name="tarif_per_sesi" value="60000" step="5000" min="0">
            </div>
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label fw-semibold">Status</label>
            <select class="form-select form-select-sm" name="status">
              <option value="aktif">Aktif Mengajar</option>
              <option value="cuti">Cuti Sementara</option>
              <option value="nonaktif">Nonaktif</option>
            </select>
          </div>
        </div>

        <!-- Pilih Mata Pelajaran yang Dikuasai -->
        <div class="mb-3">
          <label class="form-label fw-semibold d-block mb-1">Mata Pelajaran yang Diampu / Dikuasai</label>
          <div class="p-3 bg-light rounded border" style="max-height: 180px; overflow-y: auto;">
            <div class="row g-2">
              <?php foreach ($mapelGrouped as $jnKode => $mItems): ?>
                <div class="col-12">
                  <div class="fw-bold text-primary border-bottom pb-1 mb-2" style="font-size: 0.78rem;">
                    JENJANG <?= e($jnKode) ?>
                  </div>
                  <div class="row g-2">
                    <?php foreach ($mItems as $m): ?>
                      <div class="col-6 col-md-4">
                        <div class="form-check form-check-inline mb-1">
                          <input class="form-check-input" type="checkbox" name="mapel_ids[]" value="<?= (int)$m['id'] ?>" id="m_add_<?= (int)$m['id'] ?>">
                          <label class="form-check-label text-dark" for="m_add_<?= (int)$m['id'] ?>">
                            <?= e($m['nama']) ?>
                          </label>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="form-text" style="font-size: 0.72rem;">Centang satu atau lebih mata pelajaran yang dapat diajarkan oleh tentor ini.</div>
        </div>

        <div class="mb-2">
          <label class="form-label fw-semibold">Catatan / Keterangan Tambahan</label>
          <textarea class="form-control form-control-sm" name="catatan" rows="2" placeholder="Jadwal ketersediaan hari, asal kampus/almamater, sertifikasi, dll."></textarea>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-sm btn-primary fw-semibold"><i class="bi bi-check-lg me-1"></i>Simpan Tentor</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Edit Tentor -->
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editJudul" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <form method="post" action="<?= e(url('tentor/proses.php')) ?>" class="modal-content border-0 shadow">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="edit">
      <input type="hidden" name="id" id="editId">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold" id="editJudul"><i class="bi bi-pencil-square me-2 text-primary"></i>Edit Data Tentor</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body small">
        <div class="row g-2 mb-3">
          <div class="col-12 col-md-8">
            <label class="form-label fw-semibold">Nama Lengkap Tentor <span class="text-danger">*</span></label>
            <input type="text" class="form-control form-control-sm" name="nama" id="editNama" required>
          </div>
          <div class="col-12 col-md-4">
            <label class="form-label fw-semibold">Gelar Akademik</label>
            <input type="text" class="form-control form-control-sm" name="gelar" id="editGelar">
          </div>
        </div>

        <div class="row g-2 mb-3">
          <div class="col-12 col-md-6">
            <label class="form-label fw-semibold">Nomor WhatsApp / HP <span class="text-danger">*</span></label>
            <div class="input-group input-group-sm">
              <span class="input-group-text"><i class="bi bi-whatsapp text-success"></i></span>
              <input type="tel" class="form-control" name="no_telepon" id="editTelepon" required>
            </div>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label fw-semibold">Alamat Email</label>
            <div class="input-group input-group-sm">
              <span class="input-group-text"><i class="bi bi-envelope"></i></span>
              <input type="email" class="form-control" name="email" id="editEmail">
            </div>
          </div>
        </div>

        <div class="row g-2 mb-3">
          <div class="col-12 col-md-6">
            <label class="form-label fw-semibold">Spesialisasi / Keunggulan Mengajar</label>
            <input type="text" class="form-control form-control-sm" name="spesialisasi" id="editSpesialisasi">
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label fw-semibold">Honorarium / Sesi</label>
            <div class="input-group input-group-sm">
              <span class="input-group-text">Rp</span>
              <input type="number" class="form-control" name="tarif_per_sesi" id="editTarif" step="5000" min="0">
            </div>
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label fw-semibold">Status</label>
            <select class="form-select form-select-sm" name="status" id="editStatus">
              <option value="aktif">Aktif Mengajar</option>
              <option value="cuti">Cuti Sementara</option>
              <option value="nonaktif">Nonaktif</option>
            </select>
          </div>
        </div>

        <!-- Pilih Mata Pelajaran yang Dikuasai -->
        <div class="mb-3">
          <label class="form-label fw-semibold d-block mb-1">Mata Pelajaran yang Diampu / Dikuasai</label>
          <div class="p-3 bg-light rounded border" style="max-height: 180px; overflow-y: auto;">
            <div class="row g-2">
              <?php foreach ($mapelGrouped as $jnKode => $mItems): ?>
                <div class="col-12">
                  <div class="fw-bold text-primary border-bottom pb-1 mb-2" style="font-size: 0.78rem;">
                    JENJANG <?= e($jnKode) ?>
                  </div>
                  <div class="row g-2">
                    <?php foreach ($mItems as $m): ?>
                      <div class="col-6 col-md-4">
                        <div class="form-check form-check-inline mb-1">
                          <input class="form-check-input edit-mapel-check" type="checkbox" name="mapel_ids[]" value="<?= (int)$m['id'] ?>" id="m_edit_<?= (int)$m['id'] ?>">
                          <label class="form-check-label text-dark" for="m_edit_<?= (int)$m['id'] ?>">
                            <?= e($m['nama']) ?>
                          </label>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <div class="mb-2">
          <label class="form-label fw-semibold">Catatan / Keterangan Tambahan</label>
          <textarea class="form-control form-control-sm" name="catatan" id="editCatatan" rows="2"></textarea>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-sm btn-primary fw-semibold"><i class="bi bi-check-lg me-1"></i>Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var editModalEl = document.getElementById('editModal');
  var editModal = editModalEl ? new bootstrap.Modal(editModalEl) : null;

  document.querySelectorAll('.btn-edit-tentor').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var d = this.dataset;
      document.getElementById('editId').value = d.id;
      document.getElementById('editNama').value = d.nama;
      document.getElementById('editGelar').value = d.gelar;
      document.getElementById('editTelepon').value = d.telepon;
      document.getElementById('editEmail').value = d.email;
      document.getElementById('editSpesialisasi').value = d.spesialisasi;
      document.getElementById('editTarif').value = d.tarif;
      document.getElementById('editStatus').value = d.status;
      document.getElementById('editCatatan').value = d.catatan;

      // Reset checked mapel
      document.querySelectorAll('.edit-mapel-check').forEach(function (chk) {
        chk.checked = false;
      });

      // Parse JSON mapels and check
      try {
        var mapelIds = JSON.parse(d.mapels || '[]');
        mapelIds.forEach(function (mId) {
          var chk = document.getElementById('m_edit_' + mId);
          if (chk) chk.checked = true;
        });
      } catch (err) {}

      if (editModal) editModal.show();
    });
  });
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
