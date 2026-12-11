<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/crm_queries.php';

$pdo = db();
$id = (int) input('id');
$stmt = $pdo->prepare('SELECT p.*, pr.nama_paket, pr.harga_paket FROM pelanggan p LEFT JOIN paket_bimbel pr ON pr.id = p.program_id WHERE p.id = ?');
$stmt->execute([$id]);
$s = $stmt->fetch();
if (!$s) {
    set_flash('danger', 'Data siswa tidak ditemukan.');
    redirect('pelanggan/index.php');
}

$stmt = $pdo->prepare('SELECT m.*, l.nama_level, l.diskon_persen FROM membership m JOIN level_member l ON l.id = m.level_id WHERE m.pelanggan_id = ?');
$stmt->execute([$id]);
$member = $stmt->fetch();

$stmt = $pdo->prepare('SELECT status, COUNT(*) FROM presensi WHERE pelanggan_id = ? GROUP BY status');
$stmt->execute([$id]);
$ringkas = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
$totalPresensi = array_sum(array_map('intval', $ringkas));

$stmt = $pdo->prepare('SELECT * FROM presensi WHERE pelanggan_id = ? ORDER BY tanggal DESC LIMIT 8');
$stmt->execute([$id]);
$presensi = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT * FROM pembayaran WHERE pelanggan_id = ? ORDER BY periode DESC LIMIT 6');
$stmt->execute([$id]);
$pembayaran = $stmt->fetchAll();

$poin = [];
$nextLevel = false;
if ($member) {
    $stmt = $pdo->prepare('SELECT * FROM poin WHERE membership_id = ? ORDER BY id DESC LIMIT 8');
    $stmt->execute([(int) $member['id']]);
    $poin = $stmt->fetchAll();
    $stmt = $pdo->prepare('SELECT nama_level, min_poin FROM level_member WHERE min_poin > ? ORDER BY min_poin LIMIT 1');
    $stmt->execute([(int) $member['total_diperoleh']]);
    $nextLevel = $stmt->fetch();
}

$stmt = $pdo->prepare('SELECT * FROM winback WHERE pelanggan_id = ? ORDER BY id DESC');
$stmt->execute([$id]);
$winback = $stmt->fetchAll();

$perhatian = [];
foreach (siswa_berisiko() as $r) {
    if ((int) $r['id'] === $id) { $perhatian = $r['alasan']; break; }
}

$jenisPoin = ['bonus_daftar' => 'Bonus pendaftaran', 'hadir' => 'Kehadiran', 'bayar' => 'Bayar tepat waktu', 'referral' => 'Referral', 'tukar' => 'Penukaran poin', 'penyesuaian' => 'Penyesuaian'];
$kelasPresensi = ['hadir' => 'good', 'izin' => 'info', 'sakit' => 'info', 'alpa' => 'bad'];

// Ambil pendaftaran aktif & mata pelajaran yang diambil siswa
$stmtDaftar = $pdo->prepare('
    SELECT d.*, pb.nama_paket
    FROM pendaftaran d
    LEFT JOIN paket_bimbel pb ON pb.id = d.paket_id
    WHERE d.pelanggan_id = ? AND d.status = "aktif"
    ORDER BY d.id DESC LIMIT 1
');
$stmtDaftar->execute([$id]);
$pendaftaranAktif = $stmtDaftar->fetch();

$mapelDiambil = [];
$jadwalSiswa  = [];
if ($pendaftaranAktif) {
    $stmtM = $pdo->prepare('
        SELECT pm.*, mp.nama
        FROM pendaftaran_mapel pm
        JOIN mata_pelajaran mp ON mp.id = pm.mata_pelajaran_id
        WHERE pm.pendaftaran_id = ?
        ORDER BY pm.is_paket DESC, mp.nama
    ');
    $stmtM->execute([(int) $pendaftaranAktif['id']]);
    $mapelDiambil = $stmtM->fetchAll();

    $stmtJ = $pdo->prepare('
        SELECT j.*, mp.nama AS nama_mapel
        FROM jadwal j
        JOIN mata_pelajaran mp ON mp.id = j.mata_pelajaran_id
        WHERE j.pendaftaran_id = ? AND j.aktif = 1
        ORDER BY j.hari, j.jam_mulai
    ');
    $stmtJ->execute([(int) $pendaftaranAktif['id']]);
    $jadwalSiswa = $stmtJ->fetchAll();
}

// Ambil evaluasi nilai riwayat akademik terbaru
$stmtNilai = $pdo->prepare('
    SELECT ra.*, mp.nama AS nama_mapel
    FROM riwayat_akademik ra
    JOIN mata_pelajaran mp ON mp.id = ra.mata_pelajaran_id
    WHERE ra.pelanggan_id = ?
    ORDER BY ra.periode DESC, mp.nama LIMIT 5
');
$stmtNilai->execute([$id]);
$riwayatNilai = $stmtNilai->fetchAll();
$namaHari = ['', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

$pageTitle = 'Detail Siswa';
$activeMenu = 'pelanggan';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <div class="d-flex align-items-center gap-2">
      <span class="avatar-circle" style="width: 40px; height: 40px; font-size: 0.9rem;"><?= e(mb_strtoupper(mb_substr($s['nama_siswa'], 0, 2))) ?></span>
      <div>
        <h1 class="h4 fw-bold mb-0"><?= e($s['nama_siswa']) ?></h1>
        <p class="small text-muted mb-0"><?= e($s['jenjang']) ?><?= $s['sekolah'] ? ' &middot; ' . e($s['sekolah']) : '' ?> &middot; terdaftar <?= e(tanggal_id($s['tanggal_daftar'])) ?></p>
      </div>
    </div>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('pelanggan/index.php')) ?>"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
    <a class="btn btn-sm btn-primary" href="<?= e(url('pelanggan/edit.php?id=' . $id)) ?>"><i class="bi bi-pencil me-1"></i>Edit</a>
    <?php if (is_file(ROOT_PATH . '/touchpoint/index.php')): ?><a class="btn btn-sm btn-outline-primary" href="<?= e(url('touchpoint/index.php?pelanggan_id=' . $id)) ?>"><i class="bi bi-chat-dots me-1"></i>Riwayat interaksi</a><?php endif; ?>
    <?php if (!$member && is_file(ROOT_PATH . '/membership/tambah.php')): ?>
      <a class="btn btn-sm btn-outline-primary" href="<?= e(url('membership/tambah.php?pelanggan_id=' . $id)) ?>"><i class="bi bi-credit-card-2-front me-1"></i>Daftarkan member</a>
    <?php endif; ?>
    <?php if (is_admin()): ?>
    <form method="post" action="<?= e(url('pelanggan/proses.php')) ?>" data-confirm="Hapus siswa <?= e($s['nama_siswa']) ?>? Tindakan ini tidak dapat dibatalkan." data-loading>
      <?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= $id ?>">
      <button class="btn btn-outline-danger" type="submit"><i class="bi bi-trash me-1"></i>Hapus</button>
    </form>
    <?php endif; ?>
  </div>
</div>

<?php if ($perhatian): ?>
<div class="alert alert-warning mb-0"><i class="bi bi-exclamation-triangle me-1"></i><b>Perlu perhatian:</b>
  <?php foreach ($perhatian as $a): ?><span class="pill bad ms-1"><?= e($a) ?></span><?php endforeach; ?>
</div>
<?php endif; ?>

<section class="row g-3">
  <div class="col-lg-5">
    <div class="card h-100"><div class="card-body">
      <h2 class="h5">Profil</h2>
      <dl class="detail-list">
        <dt>Status</dt><dd><span class="pill <?= $s['status'] === 'aktif' ? 'good' : '' ?>"><?= $s['status'] === 'aktif' ? 'Aktif' : 'Tidak aktif' ?></span></dd>
        <dt>Paket</dt><dd><?= e($s['nama_paket'] ?? '-') ?><?= $s['harga_paket'] !== null ? ' (' . e(rupiah($s['harga_paket'])) . '/bulan)' : '' ?></dd>
        <dt>Orang tua/wali</dt><dd><?= e($s['nama_wali']) ?> (<?= e($s['hubungan_wali']) ?>)</dd>
        <dt>Telepon</dt><dd><?= e($s['no_telepon']) ?> <a class="small ms-1 text-success text-decoration-none fw-semibold" href="<?= e(wa_link_pesan($s['no_telepon'], "Halo Ayah/Bunda " . ($s['nama_wali'] ?: 'Wali Murid') . " 👋✨\nSalam hangat dari Bimbel Nalar Cendekia terkait ananda *" . $s['nama_siswa'] . "*. Ada yang bisa kami bantu? 😊📚")) ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-whatsapp"></i> WhatsApp</a></dd>
        <dt>Alamat</dt><dd><?= e($s['alamat'] ?: '-') ?></dd>
      </dl>
    </div></div>
  </div>
  <div class="col-lg-7">
    <div class="card h-100"><div class="card-body">
      <h2 class="h5">Membership dan Nalar Poin</h2>
      <?php if (!$member): ?>
        <div class="empty-state"><i class="bi bi-credit-card-2-front"></i>Belum menjadi member Nalar Poin.</div>
      <?php else: ?>
        <div class="d-flex flex-wrap align-items-center gap-3 mb-2">
          <span class="pill <?= e(strtolower($member['nama_level'])) ?>"><?= e($member['nama_level']) ?></span>
          <span class="fw-bold"><?= e($member['nomor_member']) ?></span>
          <span class="pill <?= $member['status'] === 'aktif' ? 'good' : '' ?>"><?= $member['status'] === 'aktif' ? 'Member aktif' : 'Nonaktif' ?></span>
        </div>
        <div class="mini-grid mb-3">
          <div><b><?= (int) $member['saldo_poin'] ?></b><span>Saldo poin</span></div>
          <div><b><?= (int) $member['total_diperoleh'] ?></b><span>Total diperoleh</span></div>
          <div><b><?= rtrim(rtrim(number_format((float) $member['diskon_persen'], 2, ',', ''), '0'), ',') ?>%</b><span>Diskon bulanan</span></div>
          <div><b><?= e(tanggal_id($member['tanggal_daftar'])) ?></b><span>Bergabung</span></div>
        </div>
        <?php if ($nextLevel):
            $butuh = (int) $nextLevel['min_poin'] - (int) $member['total_diperoleh'];
            $pct = (int) min(100, round((int) $member['total_diperoleh'] / max(1, (int) $nextLevel['min_poin']) * 100)); ?>
          <div class="small mb-1">Butuh <b><?= $butuh ?> poin</b> lagi menuju <b><?= e($nextLevel['nama_level']) ?></b></div>
          <div class="progress"><div class="progress-bar" style="width:<?= $pct ?>%"></div></div>
        <?php else: ?>
          <div class="small text-success fw-bold"><i class="bi bi-trophy me-1"></i>Level tertinggi tercapai.</div>
        <?php endif; ?>
      <?php endif; ?>
    </div></div>
  </div>
</section>

<!-- Layanan Paket & Jadwal Belajar Siswa -->
<section class="row g-3">
  <div class="col-lg-6">
    <div class="card h-100"><div class="card-body">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h2 class="h5 mb-0">Paket &amp; Mata Pelajaran</h2>
        <?php if ($pendaftaranAktif): ?>
          <a href="<?= e(url('pendaftaran/detail.php?id=' . (int) $pendaftaranAktif['id'])) ?>" class="btn btn-sm btn-outline-primary">
            Detail Pendaftaran
          </a>
        <?php else: ?>
          <a href="<?= e(url('pendaftaran/form.php?pelanggan_id=' . $id)) ?>" class="btn btn-sm btn-primary">
            <i class="bi bi-plus-lg me-1"></i>Daftarkan Layanan
          </a>
        <?php endif; ?>
      </div>

      <?php if (!$pendaftaranAktif): ?>
        <div class="empty-state py-3"><i class="bi bi-box-seam"></i>Belum memiliki pendaftaran layanan aktif.</div>
      <?php else: ?>
        <div class="mb-2">
          <strong><?= e($pendaftaranAktif['nama_paket'] ?: 'Non-Paket / Les Satuan') ?></strong>
          <span class="badge bg-success-subtle text-success ms-1">Aktif</span>
          <div class="small text-muted">
            Total biaya bulanan: <strong><?= e(rupiah((int)$pendaftaranAktif['harga_paket_snapshot'] + (int)$pendaftaranAktif['total_mapel_tambahan'])) ?></strong>
          </div>
        </div>
        <div class="table-wrap"><table class="table table-sm align-middle mb-0">
          <thead><tr><th>Mata Pelajaran</th><th>Kategori</th><th class="text-end">Biaya</th></tr></thead>
          <tbody>
          <?php foreach ($mapelDiambil as $mp): ?>
            <tr>
              <td><?= e($mp['nama']) ?></td>
              <td>
                <?= (int)$mp['is_paket']
                  ? '<span class="badge bg-success-subtle text-success">Paket</span>'
                  : '<span class="badge bg-info-subtle text-info">Tambahan</span>' ?>
              </td>
              <td class="text-end text-muted small">
                <?= (int)$mp['is_paket'] ? 'Included' : e(rupiah($mp['biaya_snapshot'])) ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
    </div></div>
  </div>

  <div class="col-lg-6">
    <div class="card h-100"><div class="card-body">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h2 class="h5 mb-0">Jadwal &amp; Evaluasi Nilai</h2>
        <div class="d-flex gap-1">
          <a href="<?= e(url('jadwal/index.php?q=' . urlencode($s['nama_siswa']))) ?>" class="btn btn-sm btn-outline-secondary">Jadwal</a>
          <a href="<?= e(url('riwayat_akademik/index.php?q=' . urlencode($s['nama_siswa']))) ?>" class="btn btn-sm btn-outline-primary">Nilai</a>
        </div>
      </div>

      <!-- Jadwal Belajar Singkat -->
      <h3 class="h6 fw-bold text-muted small text-uppercase mb-2">Jadwal Belajar</h3>
      <?php if (!$jadwalSiswa): ?>
        <p class="small text-muted mb-3 fst-italic">Belum ada jadwal belajar yang aktif.</p>
      <?php else: ?>
        <div class="list-group list-group-flush mb-3">
          <?php foreach ($jadwalSiswa as $j): ?>
            <div class="list-group-item px-0 py-1 small d-flex justify-content-between align-items-center">
              <div>
                <span class="badge bg-secondary-subtle text-secondary me-1"><?= $namaHari[(int)$j['hari']] ?? '-' ?></span>
                <strong><?= e($j['nama_mapel']) ?></strong>
              </div>
              <span class="text-muted"><?= substr($j['jam_mulai'], 0, 5) ?> - <?= substr($j['jam_selesai'], 0, 5) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <!-- Nilai Evaluasi Terbaru -->
      <h3 class="h6 fw-bold text-muted small text-uppercase mb-2">Evaluasi Akademik Terbaru</h3>
      <?php if (!$riwayatNilai): ?>
        <p class="small text-muted mb-0 fst-italic">Belum ada data evaluasi nilai yang dicatat.</p>
      <?php else: ?>
        <div class="table-wrap"><table class="table table-sm align-middle mb-0">
          <thead><tr><th>Periode</th><th>Mapel</th><th class="text-center">Nilai</th><th>Catatan</th></tr></thead>
          <tbody>
          <?php foreach ($riwayatNilai as $rn): ?>
            <tr>
              <td class="small text-nowrap"><?= e(date('M Y', strtotime($rn['periode']))) ?></td>
              <td class="small fw-semibold"><?= e($rn['nama_mapel']) ?></td>
              <td class="text-center">
                <span class="badge bg-primary-subtle text-primary fw-bold">
                  <?= $rn['nilai'] !== null ? number_format((float)$rn['nilai'], 1) : '-' ?>
                </span>
              </td>
              <td class="small text-muted text-truncate" style="max-width: 150px;" title="<?= e((string)$rn['catatan']) ?>">
                <?= e((string)$rn['catatan'] ?: '-') ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
    </div></div>
  </div>
</section>

<section class="row g-3">
  <div class="col-lg-6">
    <div class="card h-100"><div class="card-body">
      <h2 class="h5">Riwayat kehadiran</h2>
      <p class="small text-muted"><?= $totalPresensi ?> catatan: hadir <?= (int) ($ringkas['hadir'] ?? 0) ?>, izin <?= (int) ($ringkas['izin'] ?? 0) ?>, sakit <?= (int) ($ringkas['sakit'] ?? 0) ?>, alpa <?= (int) ($ringkas['alpa'] ?? 0) ?></p>
      <?php if (!$presensi): ?><div class="empty-state"><i class="bi bi-calendar-x"></i>Belum ada presensi.</div>
      <?php else: ?>
      <div class="table-wrap"><table class="table table-pro"><thead><tr><th>Tanggal</th><th>Status</th><th>Metode</th></tr></thead><tbody>
        <?php foreach ($presensi as $p): ?>
          <tr><td><?= e(tanggal_id($p['tanggal'])) ?></td><td><span class="pill <?= e($kelasPresensi[$p['status']]) ?>"><?= e(ucfirst($p['status'])) ?></span></td><td><?= e(ucfirst($p['metode'])) ?></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
      <?php endif; ?>
    </div></div>
  </div>
  <div class="col-lg-6">
    <div class="card h-100"><div class="card-body">
      <h2 class="h5">Riwayat pembayaran</h2>
      <?php if (!$pembayaran): ?><div class="empty-state"><i class="bi bi-cash-coin"></i>Belum ada tagihan.</div>
      <?php else: ?>
      <div class="table-wrap"><table class="table table-pro"><thead><tr><th>Periode</th><th>Jumlah</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($pembayaran as $b):
            if ($b['status'] === 'lunas') { $lbl = $b['tanggal_bayar'] <= $b['jatuh_tempo'] ? ['good', 'Tepat waktu'] : ['bad', 'Terlambat']; }
            else { $lbl = $b['jatuh_tempo'] < date('Y-m-d') ? ['bad', 'Lewat tempo'] : ['', 'Belum bayar']; } ?>
          <tr><td><?= e(date('m/Y', strtotime($b['periode']))) ?></td>
              <td><?= e(rupiah($b['jumlah_bayar'] ?? $b['jumlah_tagihan'])) ?></td>
              <td><span class="pill <?= $lbl[0] ?>"><?= e($lbl[1]) ?></span></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
      <?php endif; ?>
    </div></div>
  </div>
</section>

<?php if ($member || $winback): ?>
<section class="row g-3">
  <?php if ($member): ?>
  <div class="col-lg-6">
    <div class="card h-100"><div class="card-body">
      <h2 class="h5">Riwayat poin</h2>
      <?php if (!$poin): ?><div class="empty-state">Belum ada transaksi poin.</div>
      <?php else: ?>
      <div class="table-wrap"><table class="table table-pro"><thead><tr><th>Tanggal</th><th>Jenis</th><th class="text-end">Poin</th></tr></thead><tbody>
        <?php foreach ($poin as $p): ?>
          <tr><td><?= e(tanggal_id($p['created_at'])) ?></td><td><?= e($jenisPoin[$p['jenis']] ?? $p['jenis']) ?></td>
              <td class="text-end fw-bold <?= $p['jumlah'] >= 0 ? 'text-success' : 'text-danger' ?>"><?= $p['jumlah'] >= 0 ? '+' : '' ?><?= (int) $p['jumlah'] ?></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
      <?php endif; ?>
    </div></div>
  </div>
  <?php endif; ?>
  <?php if ($winback): ?>
  <div class="col-lg-6">
    <div class="card h-100"><div class="card-body">
      <h2 class="h5">Riwayat berhenti</h2>
      <div class="table-wrap"><table class="table table-pro"><thead><tr><th>Tanggal</th><th>Alasan</th><th>Tindak lanjut</th></tr></thead><tbody>
        <?php foreach ($winback as $w): ?>
          <tr><td><?= e(tanggal_id($w['tanggal_berhenti'])) ?></td><td><?= e($w['alasan_berhenti']) ?></td><td><span class="pill info"><?= e($w['status_tindak_lanjut']) ?></span></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
    </div></div>
  </div>
  <?php endif; ?>
</section>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>