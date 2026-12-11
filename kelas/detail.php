<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

$pdo = db();
$id  = (int) input('id');

// Detail Kelas
$stmt = $pdo->prepare('
    SELECT k.*, j.kode AS jenjang_kode, j.nama AS jenjang_nama,
           t.id AS tentor_id_ref, t.kode_tentor, t.no_telepon AS tentor_wa, t.spesialisasi AS tentor_spesialisasi
    FROM kelas k
    JOIN jenjang_pendidikan j ON j.id = k.jenjang_id
    LEFT JOIN tentor t ON t.id = k.tentor_id
    WHERE k.id = ?
');
$stmt->execute([$id]);
$kelas = $stmt->fetch();

if (!$kelas) {
    set_flash('danger', 'Rombel kelas tidak ditemukan.');
    redirect('kelas/index.php');
}

// Daftar Siswa di Kelas Ini
$stmtSiswa = $pdo->prepare("
    SELECT ks.id AS ks_id, ks.tanggal_masuk, ks.status AS ks_status,
           p.id AS pelanggan_id, p.nama_siswa, p.jenjang, p.sekolah, p.nama_wali, p.no_telepon,
           m.nomor_member, m.status AS member_status,
           (SELECT COUNT(*) FROM presensi pr WHERE pr.pelanggan_id = p.id AND pr.status = 'hadir') AS total_hadir
    FROM kelas_siswa ks
    JOIN pelanggan p ON p.id = ks.pelanggan_id
    LEFT JOIN membership m ON m.pelanggan_id = p.id
    WHERE ks.kelas_id = ?
    ORDER BY ks.status, p.nama_siswa
");
$stmtSiswa->execute([$id]);
$anggotaList = $stmtSiswa->fetchAll();

// Ambil Siswa Aktif yang Belum Masuk Kelas Ini (untuk dropdown plotting)
$idTerdaftar = array_column($anggotaList, 'pelanggan_id');
$wNotIn = $idTerdaftar ? 'AND p.id NOT IN (' . implode(',', array_map('intval', $idTerdaftar)) . ')' : '';
$kandidatList = $pdo->query("
    SELECT p.id, p.nama_siswa, p.jenjang, p.sekolah
    FROM pelanggan p
    WHERE p.status = 'aktif' AND p.jenjang = " . $pdo->quote($kelas['jenjang_kode']) . "
    $wNotIn
    ORDER BY p.nama_siswa
")->fetchAll();

// Tanggal untuk lembar presensi masal
$tglPresensi = input('tanggal') ?: date('Y-m-d');

// Cek presensi yang sudah tercatat pada tanggal tersebut
$presensiTercatat = [];
if ($anggotaList) {
    $pids = array_column($anggotaList, 'pelanggan_id');
    $inPids = implode(',', array_map('intval', $pids));
    $stmtPT = $pdo->prepare("
        SELECT pelanggan_id, status, catatan
        FROM presensi
        WHERE tanggal = ? AND pelanggan_id IN ($inPids)
    ");
    $stmtPT->execute([$tglPresensi]);
    foreach ($stmtPT->fetchAll() as $pr) {
        $presensiTercatat[(int)$pr['pelanggan_id']] = $pr;
    }
}

$tabActive = input('tab') === 'presensi' ? 'presensi' : 'siswa';

// 4. Riwayat Jurnal Mengajar di Kelas Ini
$stmtJK = $pdo->prepare("
    SELECT jm.*, t.nama AS tentor_nama, t.gelar AS tentor_gelar
    FROM jurnal_mengajar jm
    LEFT JOIN tentor t ON t.id = jm.tentor_id
    WHERE jm.kelas_id = ?
    ORDER BY jm.tanggal DESC, jm.jam_mulai DESC
    LIMIT 15
");
$stmtJK->execute([$id]);
$jurnalKelas = $stmtJK->fetchAll();

$pageTitle  = 'Rombel ' . $kelas['nama_kelas'];
$activeMenu = 'kelas';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <a href="<?= e(url('kelas/index.php')) ?>" class="text-decoration-none small text-muted">
      <i class="bi bi-arrow-left me-1"></i>Kembali ke Daftar Rombel
    </a>
    <h1 class="h4 fw-bold mb-0 mt-1"><?= e($kelas['nama_kelas']) ?></h1>
    <div class="small text-muted d-flex flex-wrap align-items-center gap-2 mt-1">
      <span class="badge bg-secondary-subtle text-secondary"><?= e($kelas['jenjang_kode']) ?></span> &middot;
      <span>Ruang: <strong><?= e($kelas['ruang'] ?: '-') ?></strong></span> &middot;
      <span>TA: <strong><?= e($kelas['tahun_ajaran']) ?></strong></span> &middot;
      <?php if (!empty($kelas['tentor_id_ref'])):
        $rawWa = preg_replace('/[^0-9]/', '', (string)$kelas['tentor_wa']);
        if (str_starts_with($rawWa, '0')) $rawWa = '62' . substr($rawWa, 1);
      ?>
        <span>Tentor:
          <a href="<?= e(url('tentor/detail.php?id=' . (int)$kelas['tentor_id_ref'])) ?>" class="badge bg-primary-subtle text-primary border border-primary-subtle text-decoration-none">
            <i class="bi bi-person-workspace me-1"></i><?= e($kelas['tentor']) ?>
          </a>
          <a href="https://wa.me/<?= e($rawWa) ?>?text=<?= urlencode('Halo Kak ' . $kelas['tentor'] . ' 👋 Salam dari admin Bimbel Nalar Cendekia. Ingin koordinasi terkait kegiatan belajar kelas ' . $kelas['nama_kelas'] . '. Terima kasih ya Kak! ✨') ?>"
             target="_blank" class="badge bg-success-subtle text-success border border-success-subtle text-decoration-none ms-1" title="Chat WhatsApp Tentor">
            <i class="bi bi-whatsapp"></i> WA
          </a>
        </span>
      <?php else: ?>
        <span>Tentor: <strong><?= e($kelas['tentor'] ?: 'Belum ditetapkan') ?></strong></span>
      <?php endif; ?>
    </div>
  </div>
  <div class="d-flex gap-2 align-items-center">
    <span class="badge bg-primary fs-6 px-3 py-2">
      <?= count($anggotaList) ?> / <?= (int)$kelas['kapasitas'] ?> Siswa
    </span>
  </div>
</div>

<!-- Navigasi Tab Responsif -->
<ul class="nav nav-tabs mb-3 border-bottom small fw-semibold" id="kelasTabs" role="tablist">
  <li class="nav-item">
    <button class="nav-link <?= $tabActive === 'siswa' ? 'active' : '' ?>" id="tab-siswa-btn" data-bs-toggle="tab" data-bs-target="#tab-siswa" type="button" role="tab">
      <i class="bi bi-people me-1"></i>Daftar Siswa (<?= count($anggotaList) ?>)
    </button>
  </li>
  <li class="nav-item">
    <button class="nav-link <?= $tabActive === 'presensi' ? 'active' : '' ?>" id="tab-presensi-btn" data-bs-toggle="tab" data-bs-target="#tab-presensi" type="button" role="tab">
      <i class="bi bi-calendar-check me-1"></i>Presensi Sesi Kelas (Massal)
    </button>
  </li>
  <li class="nav-item">
    <button class="nav-link" id="tab-jurnal-btn" data-bs-toggle="tab" data-bs-target="#tab-jurnal" type="button" role="tab">
      <i class="bi bi-journal-text me-1"></i>Jurnal Pembahasan (<?= count($jurnalKelas) ?>)
    </button>
  </li>
</ul>

<div class="tab-content" id="kelasTabsContent">
  <!-- ════ TAB 1: DAFTAR SISWA (PLOTTING) ════ -->
  <div class="tab-pane fade <?= $tabActive === 'siswa' ? 'show active' : '' ?>" id="tab-siswa" role="tabpanel">
    <div class="row g-3">
      <!-- Tabel Siswa Terdaftar -->
      <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
          <div class="card-body p-0">
            <?php if (!$anggotaList): ?>
              <div class="empty-state py-4 text-center">
                <i class="bi bi-person-x display-6 text-muted mb-2"></i>
                <div class="small text-muted">Belum ada siswa yang dimasukkan ke rombel ini. Pilih siswa pada panel di samping untuk menambahkan.</div>
              </div>
            <?php else: ?>
              <div class="table-wrap">
                <table class="table table-hover align-middle mb-0 small">
                  <thead class="table-light">
                    <tr>
                      <th>Nama Siswa</th>
                      <th>Sekolah</th>
                      <th>No. Member / HP</th>
                      <th class="text-center">Kehadiran</th>
                      <th class="text-end">Aksi</th>
                    </tr>
                  </thead>
                  <tbody>
                  <?php foreach ($anggotaList as $s): ?>
                    <tr>
                      <td>
                        <a href="<?= e(url('pelanggan/detail.php?id=' . (int)$s['pelanggan_id'])) ?>" class="fw-bold text-decoration-none">
                          <?= e($s['nama_siswa']) ?>
                        </a>
                        <div class="text-muted" style="font-size: 0.72rem;">Wali: <?= e($s['nama_wali']) ?></div>
                      </td>
                      <td><?= e($s['sekolah'] ?: '-') ?></td>
                      <td>
                        <div><?= e($s['nomor_member'] ?: '-') ?></div>
                        <div class="text-muted" style="font-size: 0.72rem;"><?= e($s['no_telepon']) ?></div>
                      </td>
                      <td class="text-center">
                        <span class="badge bg-success-subtle text-success"><?= (int)$s['total_hadir'] ?>x Hadir</span>
                      </td>
                      <td class="text-end text-nowrap">
                        <a href="<?= e(wa_link_pesan($s['no_telepon'], "Halo Ayah/Bunda " . ($s['nama_wali'] ?: 'Wali Murid') . " 👋✨\nSalam hangat dari Bimbel Nalar Cendekia terkait kegiatan belajar ananda *" . $s['nama_siswa'] . "* di kelas *" . $kelas['nama_kelas'] . "*. Ada yang bisa kami bantu? 😊📚")) ?>"
                           target="_blank" class="btn btn-xs btn-outline-success py-1 px-2" title="WhatsApp Wali">
                          <i class="bi bi-whatsapp"></i>
                        </a>
                        <form method="post" action="<?= e(url('kelas/proses.php')) ?>" class="d-inline ms-1"
                              data-confirm="Keluarkan <?= e($s['nama_siswa']) ?> dari kelas ini?" data-loading>
                          <?= csrf_field() ?>
                          <input type="hidden" name="aksi" value="hapus_siswa">
                          <input type="hidden" name="kelas_id" value="<?= $id ?>">
                          <input type="hidden" name="pelanggan_id" value="<?= (int)$s['pelanggan_id'] ?>">
                          <button class="btn btn-xs btn-outline-danger py-1 px-2" type="submit" title="Keluarkan">
                            <i class="bi bi-x-lg"></i>
                          </button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- Panel Plotting Tambah Siswa -->
      <div class="col-lg-4">
        <div class="card border-0 shadow-sm">
          <div class="card-body p-3">
            <h2 class="h6 fw-bold mb-2"><i class="bi bi-person-plus-fill me-1 text-primary"></i>Masukkan Siswa ke Rombel</h2>
            <p class="small text-muted mb-3">Pilih siswa aktif jenjang <strong><?= e($kelas['jenjang_kode']) ?></strong> yang belum terdaftar di kelas ini.</p>

            <?php if (count($anggotaList) >= (int)$kelas['kapasitas']): ?>
              <div class="alert alert-warning py-2 small mb-0">
                <i class="bi bi-exclamation-triangle me-1"></i>Kapasitas kelas sudah penuh (<?= count($anggotaList) ?>/<?= (int)$kelas['kapasitas'] ?>). Ubah kapasitas jika ingin menambah.
              </div>
            <?php elseif (!$kandidatList): ?>
              <div class="alert alert-secondary py-2 small mb-0">
                Semua siswa jenjang <?= e($kelas['jenjang_kode']) ?> sudah tergabung ke rombel atau belum ada siswa aktif baru.
              </div>
            <?php else: ?>
              <form method="post" action="<?= e(url('kelas/proses.php')) ?>" data-loading>
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="tambah_siswa">
                <input type="hidden" name="kelas_id" value="<?= $id ?>">
                <div class="mb-3">
                  <label class="form-label small fw-semibold">Pilih Siswa</label>
                  <select class="form-select form-select-sm ts-select" name="pelanggan_id" required>
                    <option value="">— Cari atau pilih siswa —</option>
                    <?php foreach ($kandidatList as $k): ?>
                      <option value="<?= (int)$k['id'] ?>"><?= e($k['nama_siswa']) ?> (<?= e($k['sekolah'] ?: 'Bimbel') ?>)</option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <button type="submit" class="btn btn-sm btn-primary w-100 fw-semibold">
                  <i class="bi bi-plus-circle me-1"></i>Plot ke Kelas Ini
                </button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- ════ TAB 2: LEMBAR PRESENSI MASAL (BULK ATTENDANCE) ════ -->
  <div class="tab-pane fade <?= $tabActive === 'presensi' ? 'show active' : '' ?>" id="tab-presensi" role="tabpanel">
    <div class="card border-0 shadow-sm">
      <div class="card-body p-3">
        <form method="get" class="row g-2 align-items-center mb-3">
          <input type="hidden" name="id" value="<?= $id ?>">
          <input type="hidden" name="tab" value="presensi">
          <div class="col-auto">
            <label class="col-form-label small fw-bold">Tanggal Sesi Les:</label>
          </div>
          <div class="col-auto">
            <input type="date" class="form-control form-control-sm" name="tanggal" value="<?= e($tglPresensi) ?>" max="<?= date('Y-m-d') ?>" onchange="this.form.submit()">
          </div>
          <div class="col-auto ms-auto d-flex gap-2">
            <button type="button" class="btn btn-sm btn-outline-success fw-semibold" id="btnHadirSemua">
              <i class="bi bi-check-all me-1"></i>Tandai Hadir Semua
            </button>
          </div>
        </form>

        <?php if (!$anggotaList): ?>
          <div class="empty-state py-4 text-center">
            <i class="bi bi-clipboard-x display-6 text-muted mb-2"></i>
            <div class="small text-muted">Belum ada siswa di kelas ini untuk diabsen. Masukkan siswa terlebih dahulu di tab Daftar Siswa.</div>
          </div>
        <?php else: ?>
          <form method="post" action="<?= e(url('kelas/proses.php')) ?>" data-loading>
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="presensi_masal">
            <input type="hidden" name="kelas_id" value="<?= $id ?>">
            <input type="hidden" name="tanggal" value="<?= e($tglPresensi) ?>">

            <div class="table-wrap mb-3">
              <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                  <tr>
                    <th style="width: 40px;">No</th>
                    <th>Nama Siswa</th>
                    <th style="min-width: 250px;">Status Kehadiran Hari Ini</th>
                    <th>Catatan Sesi (Opsional)</th>
                  </tr>
                </thead>
                <tbody>
                <?php
                  $no = 1;
                  foreach ($anggotaList as $s):
                    $pid = (int)$s['pelanggan_id'];
                    $curStatus = $presensiTercatat[$pid]['status'] ?? 'hadir';
                    $curCatatan = $presensiTercatat[$pid]['catatan'] ?? '';
                ?>
                  <tr>
                    <td><?= $no++ ?></td>
                    <td>
                      <div class="fw-bold"><?= e($s['nama_siswa']) ?></div>
                      <div class="text-muted" style="font-size: 0.72rem;"><?= e($s['sekolah'] ?: 'Bimbel') ?> &middot; Member: <?= e($s['nomor_member'] ?: '-') ?></div>
                    </td>
                    <td>
                      <div class="btn-group btn-group-sm" role="group">
                        <input type="radio" class="btn-check radio-status radio-hadir" name="status_presensi[<?= $pid ?>]" id="st_hadir_<?= $pid ?>" value="hadir" <?= $curStatus === 'hadir' ? 'checked' : '' ?>>
                        <label class="btn btn-outline-success" for="st_hadir_<?= $pid ?>">Hadir</label>

                        <input type="radio" class="btn-check radio-status" name="status_presensi[<?= $pid ?>]" id="st_izin_<?= $pid ?>" value="izin" <?= $curStatus === 'izin' ? 'checked' : '' ?>>
                        <label class="btn btn-outline-info" for="st_izin_<?= $pid ?>">Izin</label>

                        <input type="radio" class="btn-check radio-status" name="status_presensi[<?= $pid ?>]" id="st_sakit_<?= $pid ?>" value="sakit" <?= $curStatus === 'sakit' ? 'checked' : '' ?>>
                        <label class="btn btn-outline-warning" for="st_sakit_<?= $pid ?>">Sakit</label>

                        <input type="radio" class="btn-check radio-status" name="status_presensi[<?= $pid ?>]" id="st_alpa_<?= $pid ?>" value="alpa" <?= $curStatus === 'alpa' ? 'checked' : '' ?>>
                        <label class="btn btn-outline-danger" for="st_alpa_<?= $pid ?>">Alpa</label>
                      </div>
                    </td>
                    <td>
                      <input type="text" class="form-control form-control-sm" name="catatan_presensi[<?= $pid ?>]" value="<?= e($curCatatan) ?>" placeholder="Contoh: Terlambat 10 menit, aktif menjawab">
                    </td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>

            <div class="d-flex justify-content-between align-items-center">
              <span class="small text-muted">
                <i class="bi bi-info-circle me-1"></i>Siswa hadir dengan member aktif otomatis mendapat <strong>+<?= pengaturan_int('poin_hadir', 1) ?> Nalar Poin</strong>.
              </span>
              <button type="submit" class="btn btn-primary fw-semibold">
                <i class="bi bi-check2-circle me-1"></i>Simpan Seluruh Presensi Sesi Ini
              </button>
            </div>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- ════ TAB 3: JURNAL PEMBAHASAN SESI KELAS ════ -->
  <div class="tab-pane fade" id="tab-jurnal" role="tabpanel">
    <div class="card border-0 shadow-sm p-3">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
          <h6 class="fw-bold text-dark mb-0"><i class="bi bi-journal-text me-2 text-primary"></i>Riwayat Jurnal Pembahasan Kelas</h6>
          <span class="small text-muted">Materi dan topik yang telah diajarkan oleh tentor pada kelas ini.</span>
        </div>
        <?php if (!empty($kelas['tentor_id_ref'])): ?>
          <a href="<?= e(url('tentor/portal.php?id=' . (int)$kelas['tentor_id_ref'])) ?>" target="_blank" class="btn btn-sm btn-outline-primary fw-semibold">
            <i class="bi bi-pencil-square me-1"></i>Tulis Jurnal Sesi (Portal Tentor)
          </a>
        <?php endif; ?>
      </div>

      <?php if (empty($jurnalKelas)): ?>
        <div class="text-center py-4 text-muted small bg-light rounded">
          <i class="bi bi-journal-x fs-2 d-block mb-1 opacity-50"></i>
          Belum ada catatan jurnal pembahasan yang diisi untuk rombel kelas ini.
        </div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light text-muted text-uppercase">
              <tr>
                <th style="width: 110px;">Tanggal</th>
                <th style="width: 140px;">Tentor</th>
                <th>Materi Pembahasan</th>
                <th style="width: 100px;" class="text-center">Kehadiran</th>
                <th>Catatan Perkembangan</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($jurnalKelas as $jk): ?>
                <tr>
                  <td>
                    <span class="badge bg-light text-dark border">
                      <?= date('d/m/Y', strtotime($jk['tanggal'])) ?>
                    </span>
                    <?php if ($jk['jam_mulai']): ?>
                      <div class="text-muted" style="font-size: 0.68rem;"><?= substr($jk['jam_mulai'], 0, 5) ?> - <?= substr($jk['jam_selesai'], 0, 5) ?></div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div class="fw-bold text-dark"><?= e($jk['tentor_nama'] ?: 'Tentor Bimbel') ?></div>
                    <span class="text-muted" style="font-size: 0.7rem;"><?= e($jk['tentor_gelar'] ?? '') ?></span>
                  </td>
                  <td>
                    <div class="fw-semibold text-dark"><?= e($jk['materi']) ?></div>
                  </td>
                  <td class="text-center">
                    <span class="badge bg-success-subtle text-success fs-6 px-2 py-1">
                      <?= (int)$jk['jml_siswa_hadir'] ?>/<?= (int)$jk['jml_siswa_total'] ?>
                    </span>
                  </td>
                  <td>
                    <span class="text-muted"><?= e($jk['catatan'] ?: '-') ?></span>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var btnHadir = document.getElementById('btnHadirSemua');
  if (btnHadir) {
    btnHadir.addEventListener('click', function () {
      document.querySelectorAll('.radio-hadir').forEach(function (radio) {
        radio.checked = true;
      });
    });
  }
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
