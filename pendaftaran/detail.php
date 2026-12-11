<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/poin_functions.php';

$pdo = db();
$id  = (int) input('id');

$stmt = $pdo->prepare('
    SELECT d.*,
           p.nama_siswa, p.nama_wali, p.no_telepon, p.jenjang, p.sekolah,
           pb.nama_paket, pb.harga_paket AS harga_paket_sekarang,
           j.kode AS jenjang_kode, j.nama AS jenjang_nama,
           m.nomor_member, m.id AS membership_id, lm.nama_level, lm.diskon_persen,
           u.nama AS pembuat_nama
    FROM pendaftaran d
    JOIN pelanggan p ON p.id = d.pelanggan_id
    LEFT JOIN paket_bimbel pb ON pb.id = d.paket_id
    JOIN jenjang_pendidikan j ON j.id = d.jenjang_id
    LEFT JOIN membership m ON m.pelanggan_id = p.id AND m.status = "aktif"
    LEFT JOIN level_member lm ON lm.id = m.level_id
    LEFT JOIN users u ON u.id = d.dibuat_oleh
    WHERE d.id = ?
');
$stmt->execute([$id]);
$d = $stmt->fetch();
if (!$d) {
    set_flash('danger', 'Data pendaftaran tidak ditemukan.');
    redirect('pendaftaran/index.php');
}

// Ambil daftar mata pelajaran yang diambil siswa pada pendaftaran ini
$stmt = $pdo->prepare('
    SELECT pm.*, mp.nama AS nama_mapel
    FROM pendaftaran_mapel pm
    JOIN mata_pelajaran mp ON mp.id = pm.mata_pelajaran_id
    WHERE pm.pendaftaran_id = ?
    ORDER BY pm.is_paket DESC, mp.nama
');
$stmt->execute([$id]);
$mapelList = $stmt->fetchAll();

// Ambil jadwal yang terhubung
$stmt = $pdo->prepare('
    SELECT j.*, mp.nama AS nama_mapel
    FROM jadwal j
    JOIN mata_pelajaran mp ON mp.id = j.mata_pelajaran_id
    WHERE j.pendaftaran_id = ?
    ORDER BY j.hari, j.jam_mulai
');
$stmt->execute([$id]);
$jadwalList = $stmt->fetchAll();

// Ambil riwayat pembayaran untuk pendaftaran ini
$stmt = $pdo->prepare('
    SELECT * FROM pembayaran
    WHERE pendaftaran_id = ? OR (pelanggan_id = ? AND pendaftaran_id IS NULL)
    ORDER BY periode DESC LIMIT 10
');
$stmt->execute([$id, (int) $d['pelanggan_id']]);
$bayarList = $stmt->fetchAll();

$statusKelas = [
    'draft'   => 'secondary',
    'aktif'   => 'success',
    'selesai' => 'info',
    'batal'   => 'danger',
];
$namaHari = ['', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

$totalBulan = (int) $d['harga_paket_snapshot'] + (int) $d['total_mapel_tambahan'];
$diskonP = (float) ($d['diskon_persen'] ?? 0);
$potongan = round($totalBulan * $diskonP / 100);
$bayarSetelahDiskon = $totalBulan - $potongan;

$pageTitle  = 'Detail Pendaftaran — ' . $d['nama_siswa'];
$activeMenu = 'pendaftaran';
require __DIR__ . '/../includes/header.php';
?>

<!-- Header -->
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <a href="<?= e(url('pendaftaran/index.php')) ?>" class="text-muted small text-decoration-none">
      <i class="bi bi-arrow-left me-1"></i>Kembali ke daftar pendaftaran
    </a>
    <div class="page-head mt-1">
      <h1><?= e($d['nama_siswa']) ?>
        <span class="badge bg-<?= $statusKelas[$d['status']] ?> fs-6 align-middle ms-2">
          <?= ucfirst($d['status']) ?>
        </span>
      </h1>
      <p>Pendaftaran program <strong><?= e($d['nama_paket'] ?: 'Non-Paket / Les Satuan') ?></strong> (<?= e($d['jenjang_kode']) ?>) &middot; No. Registrasi #<?= (int) $d['id'] ?></p>
    </div>
  </div>

  <!-- Aksi Tombol -->
  <div class="d-flex flex-wrap gap-2">
    <?php if ($d['status'] === 'draft'): ?>
      <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#aktifkanModal">
        <i class="bi bi-check2-circle me-1"></i>Konfirmasi &amp; Aktifkan
      </button>
      <form method="post" action="<?= e(url('pendaftaran/proses.php')) ?>" class="d-inline"
        data-confirm="Batalkan pendaftaran ini?" data-loading>
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="batal">
        <input type="hidden" name="id" value="<?= $id ?>">
        <button type="submit" class="btn btn-outline-warning">Batalkan</button>
      </form>
    <?php elseif ($d['status'] === 'aktif'): ?>
      <a href="<?= e(url('jadwal/index.php?pendaftaran_id=' . $id)) ?>" class="btn btn-outline-primary">
        <i class="bi bi-calendar-plus me-1"></i>Atur Jadwal
      </a>
      <form method="post" action="<?= e(url('pendaftaran/proses.php')) ?>" class="d-inline"
        data-confirm="Tandai pendaftaran ini sebagai selesai?" data-loading>
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="selesai">
        <input type="hidden" name="id" value="<?= $id ?>">
        <button type="submit" class="btn btn-outline-secondary">Tandai Selesai</button>
      </form>
    <?php elseif (is_admin() && in_array($d['status'], ['selesai', 'batal'], true)): ?>
      <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#aktifkanKembaliModal">
        <i class="bi bi-arrow-counterclockwise me-1"></i>Aktifkan Kembali
      </button>
    <?php endif; ?>

    <?php if (is_admin() && in_array($d['status'], ['draft', 'batal', 'selesai'], true)): ?>
      <form method="post" action="<?= e(url('pendaftaran/proses.php')) ?>" class="d-inline"
        data-confirm="Hapus data pendaftaran ini permanen? Tindakan tidak dapat dibatalkan." data-loading>
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="hapus">
        <input type="hidden" name="id" value="<?= $id ?>">
        <button type="submit" class="btn btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
      </form>
    <?php endif; ?>
  </div>
</div>

<!-- Ringkasan KPI -->
<section class="stat-grid mb-4">
  <div class="card stat-card">
    <span class="stat-label">Harga Paket (Terkunci)</span>
    <b class="stat-value"><?= e(rupiah($d['harga_paket_snapshot'])) ?></b>
    <span class="stat-sub">per bulan</span>
  </div>
  <div class="card stat-card">
    <span class="stat-label">Tambahan Mata Pelajaran</span>
    <b class="stat-value"><?= e(rupiah($d['total_mapel_tambahan'])) ?></b>
    <span class="stat-sub"><?= count(array_filter($mapelList, fn($m) => !(int)$m['is_paket'])) ?> mapel tambahan</span>
  </div>
  <div class="card stat-card">
    <span class="stat-label">Total Tagihan / Bulan</span>
    <b class="stat-value text-primary"><?= e(rupiah($totalBulan)) ?></b>
    <?php if ($diskonP > 0): ?>
      <span class="stat-sub text-success">Diskon member <?= format_persen($diskonP) ?>% &rarr; <?= e(rupiah($bayarSetelahDiskon)) ?></span>
    <?php else: ?>
      <span class="stat-sub">sebelum diskon member</span>
    <?php endif; ?>
  </div>
  <div class="card stat-card">
    <span class="stat-label">Masa Berlaku</span>
    <b class="stat-value" style="font-size:1.15rem"><?= e(tanggal_id($d['tanggal_mulai'])) ?></b>
    <span class="stat-sub"><?= $d['tanggal_selesai'] ? 's/d ' . e(tanggal_id($d['tanggal_selesai'])) : 'Tidak terbatas (berjalan)' ?></span>
  </div>
</section>

<div class="row g-4">
  <!-- Kolom Kiri: Detail Siswa & Mapel yang Diambil -->
  <div class="col-lg-7">
    <!-- Info Siswa & Paket -->
    <div class="card mb-3">
      <div class="card-body">
        <h2 class="h6 fw-bold mb-3"><i class="bi bi-person-badge me-2 text-primary"></i>Informasi Siswa &amp; Paket</h2>
        <div class="row g-2 small">
          <div class="col-sm-4 text-muted">Nama Siswa</div>
          <div class="col-sm-8 fw-semibold">
            <a href="<?= e(url('pelanggan/detail.php?id=' . (int) $d['pelanggan_id'])) ?>" class="text-decoration-none">
              <?= e($d['nama_siswa']) ?>
            </a>
          </div>

          <div class="col-sm-4 text-muted">Wali / No. Kontak</div>
          <div class="col-sm-8">
            <?= e($d['nama_wali']) ?> (<?= e($d['no_telepon']) ?>)
            <a class="small ms-2 text-success text-decoration-none fw-semibold" href="<?= e(wa_link_pesan($d['no_telepon'], "Halo Ayah/Bunda " . ($d['nama_wali'] ?: 'Wali Murid') . " 👋✨\nSalam hangat dari Bimbel Nalar Cendekia.\n\nBerikut konfirmasi pendaftaran layanan ananda *" . $d['nama_siswa'] . "*:\n• Program: *" . ($d['nama_paket'] ?: 'Non-Paket / Les Satuan') . "*\n• Jenjang: *" . $d['jenjang_kode'] . "*\n• Status: *" . ucfirst($d['status']) . "*\n\nJika ada hal yang ingin ditanyakan terkait jadwal belajar, silakan langsung balas pesan ini ya Ayah/Bunda 😊📚")) ?>" target="_blank" rel="noopener noreferrer">
              <i class="bi bi-whatsapp"></i> Chat WA
            </a>
          </div>

          <div class="col-sm-4 text-muted">Jenjang / Sekolah</div>
          <div class="col-sm-8"><span class="badge bg-primary"><?= e($d['jenjang_kode']) ?></span> <?= e($d['sekolah'] ?: '—') ?></div>

          <div class="col-sm-4 text-muted">Paket / Program</div>
          <div class="col-sm-8">
            <?php if ($d['paket_id'] && $d['nama_paket']): ?>
              <a href="<?= e(url('paket_bimbel/detail.php?id=' . (int) $d['paket_id'])) ?>" class="fw-semibold text-decoration-none">
                <?= e($d['nama_paket']) ?>
              </a>
            <?php else: ?>
              <span class="badge bg-secondary-subtle text-secondary border">Non-Paket / Les Satuan</span>
            <?php endif; ?>
          </div>

          <div class="col-sm-4 text-muted">Membership Nalar Poin</div>
          <div class="col-sm-8">
            <?php if ($d['nomor_member']): ?>
              <span class="badge bg-warning-subtle text-warning-emphasis fw-bold">
                <i class="bi bi-stars me-1"></i><?= e($d['nomor_member']) ?> (<?= e($d['nama_level']) ?> - Diskon <?= format_persen($d['diskon_persen']) ?>%)
              </span>
            <?php else: ?>
              <span class="text-muted">Belum menjadi member</span>
            <?php endif; ?>
          </div>

          <?php if ($d['catatan']): ?>
          <div class="col-sm-4 text-muted">Catatan</div>
          <div class="col-sm-8 fst-italic"><?= nl2br(e($d['catatan'])) ?></div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Mata Pelajaran yang Diambil -->
    <div class="card mb-3">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h2 class="h6 fw-bold mb-0"><i class="bi bi-journal-bookmark me-2 text-primary"></i>Mata Pelajaran yang Diambil</h2>
          <span class="badge bg-secondary"><?= count($mapelList) ?> Mata Pelajaran</span>
        </div>
        <div class="table-wrap"><table class="table table-pro align-middle">
          <thead><tr>
            <th>Mata Pelajaran</th>
            <th>Kategori</th>
            <th class="text-end">Biaya / Bulan</th>
          </tr></thead>
          <tbody>
          <?php foreach ($mapelList as $mp): ?>
            <tr>
              <td class="fw-semibold"><?= e($mp['nama_mapel']) ?></td>
              <td>
                <?php if ((int) $mp['is_paket']): ?>
                  <span class="badge bg-success-subtle text-success">Paket (Included)</span>
                <?php else: ?>
                  <span class="badge bg-info-subtle text-info">Tambahan</span>
                <?php endif; ?>
              </td>
              <td class="text-end">
                <?php if ((int) $mp['is_paket']): ?>
                  <span class="text-muted small">Gratis</span>
                <?php else: ?>
                  <span class="fw-semibold text-success"><?= e(rupiah($mp['biaya_snapshot'])) ?></span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr class="fw-bold bg-light">
              <td colspan="2">Harga Paket</td>
              <td class="text-end"><?= e(rupiah($d['harga_paket_snapshot'])) ?></td>
            </tr>
            <tr class="fw-bold bg-light">
              <td colspan="2">Total Tambahan Mapel</td>
              <td class="text-end"><?= e(rupiah($d['total_mapel_tambahan'])) ?></td>
            </tr>
            <tr class="fw-bold text-primary">
              <td colspan="2">Total Biaya Bulanan</td>
              <td class="text-end"><?= e(rupiah($totalBulan)) ?></td>
            </tr>
          </tfoot>
        </table></div>
      </div>
    </div>
  </div>

  <!-- Kolom Kanan: Jadwal Belajar & Riwayat Pembayaran -->
  <div class="col-lg-5">
    <!-- Jadwal Belajar -->
    <div class="card mb-3">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h2 class="h6 fw-bold mb-0"><i class="bi bi-calendar3 me-2 text-primary"></i>Jadwal Belajar</h2>
          <a href="<?= e(url('jadwal/index.php?pendaftaran_id=' . $id)) ?>" class="btn btn-sm btn-outline-primary">
            Kelola
          </a>
        </div>
        <?php if (!$jadwalList): ?>
          <div class="empty-state py-3">
            <i class="bi bi-calendar-x"></i>
            <div>Belum ada jadwal belajar yang diatur untuk pendaftaran ini.</div>
            <a href="<?= e(url('jadwal/index.php?pendaftaran_id=' . $id)) ?>" class="btn btn-sm btn-primary mt-2">
              <i class="bi bi-plus-lg me-1"></i>Buat Jadwal
            </a>
          </div>
        <?php else: ?>
          <div class="list-group list-group-flush">
            <?php foreach ($jadwalList as $j): ?>
            <div class="list-group-item px-0 py-2">
              <div class="d-flex justify-content-between align-items-center">
                <div>
                  <span class="badge bg-secondary me-1"><?= $namaHari[(int)$j['hari']] ?? '-' ?></span>
                  <strong><?= e($j['nama_mapel']) ?></strong>
                </div>
                <div class="small text-muted">
                  <?= substr($j['jam_mulai'], 0, 5) ?> - <?= substr($j['jam_selesai'], 0, 5) ?>
                </div>
              </div>
              <div class="small text-muted mt-1">
                <i class="bi bi-geo-alt me-1"></i>Ruang: <?= e($j['ruang'] ?: 'TBA') ?> &middot; Pengajar: <?= e($j['pengajar'] ?: 'TBA') ?>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Riwayat Tagihan / Pembayaran -->
    <div class="card mb-3">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h2 class="h6 fw-bold mb-0"><i class="bi bi-receipt me-2 text-primary"></i>Tagihan &amp; Pembayaran</h2>
          <a href="<?= e(url('aktivitas/pembayaran.php')) ?>" class="btn btn-sm btn-outline-secondary">Lihat Semua</a>
        </div>
        <?php if (!$bayarList): ?>
          <div class="empty-state py-3">
            <i class="bi bi-cash-stack"></i>
            <div>Belum ada data pembayaran untuk siswa ini.</div>
          </div>
        <?php else: ?>
          <div class="table-wrap"><table class="table table-sm align-middle mb-0">
            <thead><tr>
              <th>Periode</th>
              <th class="text-end">Tagihan</th>
              <th class="text-center">Status</th>
            </tr></thead>
            <tbody>
            <?php foreach ($bayarList as $b): ?>
            <tr>
              <td><?= e(date('M Y', strtotime($b['periode']))) ?></td>
              <td class="text-end fw-semibold"><?= e(rupiah($b['jumlah_tagihan'])) ?></td>
              <td class="text-center">
                <?= $b['status'] === 'lunas'
                  ? '<span class="badge bg-success-subtle text-success">Lunas</span>'
                  : '<span class="badge bg-warning-subtle text-warning">Belum Bayar</span>' ?>
              </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
          </table></div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- Modal Konfirmasi & Aktifkan -->
<div class="modal fade" id="aktifkanModal" tabindex="-1" aria-labelledby="amJudul" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= e(url('pendaftaran/proses.php')) ?>" class="modal-content" data-loading>
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="aktifkan">
      <input type="hidden" name="id" value="<?= $id ?>">
      <div class="modal-header border-0 pb-0">
        <h2 class="modal-title h5" id="amJudul">Konfirmasi &amp; Aktifkan Layanan</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <p>Anda akan mengaktifkan pendaftaran layanan untuk <strong><?= e($d['nama_siswa']) ?></strong> dengan program <strong><?= e($d['nama_paket'] ?: 'Non-Paket / Les Satuan') ?></strong>.</p>

        <div class="form-check mb-2">
          <input class="form-check-input" type="checkbox" name="buat_member" id="cbMember" value="1" <?= empty($d['nomor_member']) ? 'checked' : 'disabled' ?>>
          <label class="form-check-label fw-semibold small" for="cbMember">
            Daftarkan ke Membership Nalar Poin (Bonus 10 Poin)
            <?php if (!empty($d['nomor_member'])): ?>
              <span class="text-muted fw-normal d-block">Siswa sudah menjadi member (<?= e($d['nomor_member']) ?>).</span>
            <?php endif; ?>
          </label>
        </div>

        <div class="form-check mb-3">
          <input class="form-check-input" type="checkbox" name="buat_tagihan" id="cbTagihan" value="1" checked>
          <label class="form-check-label fw-semibold small" for="cbTagihan">
            Terbitkan tagihan awal bulan ini (<?= e(date('F Y')) ?>): <strong><?= e(rupiah($totalBulan)) ?></strong>
          </label>
        </div>

        <div class="alert alert-info py-2 small mb-0">
          <i class="bi bi-info-circle me-1"></i> Setelah aktif, siswa dapat dijadwalkan dan dicatat presensinya.
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-success">Aktifkan Sekarang</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Aktifkan Kembali (admin only, untuk status selesai/batal) -->
<?php if (is_admin() && in_array($d['status'], ['selesai', 'batal'], true)): ?>
<div class="modal fade" id="aktifkanKembaliModal" tabindex="-1" aria-labelledby="akbJudul" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= e(url('pendaftaran/proses.php')) ?>" class="modal-content" data-loading>
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="aktifkan">
      <input type="hidden" name="id" value="<?= $id ?>">
      <div class="modal-header border-0 pb-0">
        <h2 class="modal-title h5" id="akbJudul">
          <i class="bi bi-arrow-counterclockwise me-2 text-success"></i>Aktifkan Kembali Pendaftaran
        </h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-warning py-2 small mb-3">
          <i class="bi bi-exclamation-triangle me-1"></i>
          Pendaftaran ini sebelumnya berstatus <strong><?= ucfirst($d['status']) ?></strong>.
          Mengaktifkan kembali akan menjadikan siswa ini aktif dan dapat dijadwalkan.
        </div>

        <p class="mb-3">Aktifkan kembali pendaftaran layanan untuk <strong><?= e($d['nama_siswa']) ?></strong>
        dengan program <strong><?= e($d['nama_paket'] ?: 'Non-Paket / Les Satuan') ?></strong>?</p>

        <div class="form-check mb-2">
          <input class="form-check-input" type="checkbox" name="buat_tagihan" id="cbTagihanKembali" value="1">
          <label class="form-check-label fw-semibold small" for="cbTagihanKembali">
            Terbitkan tagihan bulan ini (<?= e(date('F Y')) ?>):
            <strong><?= e(rupiah((int)$d['harga_paket_snapshot'] + (int)$d['total_mapel_tambahan'])) ?></strong>
          </label>
        </div>

        <div class="alert alert-info py-2 small mb-0">
          <i class="bi bi-info-circle me-1"></i>
          Pendaftaran aktif lain milik siswa ini (jika ada) akan otomatis diselesaikan.
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-success">
          <i class="bi bi-check2-circle me-1"></i>Aktifkan Kembali
        </button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
