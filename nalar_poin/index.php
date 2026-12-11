<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/poin_functions.php';

$pdo = db();
$sum = $pdo->query("SELECT COALESCE(SUM(CASE WHEN jumlah > 0 THEN jumlah END), 0) AS masuk,
                           COALESCE(-SUM(CASE WHEN jenis = 'tukar' THEN jumlah END), 0) AS tukar FROM poin")->fetch();
$beredar = (int) $pdo->query('SELECT COALESCE(SUM(saldo_poin), 0) FROM membership')->fetchColumn();

$referral = $pdo->query("SELECT r.id, r.created_at, r.pelanggan_baru_id, pm.nama_siswa AS pemberi, mm.status AS member_status, mm.id AS member_id,
                                COALESCE(b.nama_siswa, c.nama_siswa) AS nama_baru
                           FROM referral r
                           JOIN pelanggan pm ON pm.id = r.pemberi_id
                           LEFT JOIN membership mm ON mm.pelanggan_id = r.pemberi_id
                           LEFT JOIN pelanggan b ON b.id = r.pelanggan_baru_id
                           LEFT JOIN calon_pelanggan c ON c.id = r.calon_id
                          WHERE r.status = 'menunggu' ORDER BY r.id")->fetchAll();

$ranking = $pdo->query("SELECT m.id, m.nomor_member, m.saldo_poin, m.total_diperoleh, m.status, p.nama_siswa, l.nama_level
                          FROM membership m JOIN pelanggan p ON p.id = m.pelanggan_id JOIN level_member l ON l.id = m.level_id
                         ORDER BY m.total_diperoleh DESC, m.id LIMIT 10")->fetchAll();
$levels = $pdo->query('SELECT * FROM level_member ORDER BY min_poin')->fetchAll();
$contoh = $pdo->query('SELECT nama_paket AS nama_program, harga_paket AS biaya_bulanan FROM paket_bimbel WHERE aktif = 1 ORDER BY harga_paket DESC LIMIT 1')->fetch();
$aturan = [['Bonus pendaftaran membership', 'poin_bonus_daftar'], ['Setiap kehadiran', 'poin_hadir'],
           ['Pembayaran tepat waktu', 'poin_bayar_tepat_waktu'], ['Referral terverifikasi', 'poin_referral']];

$pageTitle = 'Nalar Poin';
$activeMenu = 'nalar_poin';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <h1 class="h4 fw-bold mb-1">Program Loyalitas &amp; Nalar Poin</h1>
    <p class="small text-muted mb-0">Pantau akumulasi poin reward, kenaikan level siswa, dan verifikasi bonus referral.</p>
  </div>
  <div class="d-flex gap-2">
    <a class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" href="<?= e(url('nalar_poin/riwayat.php')) ?>">
      <i class="bi bi-clock-history"></i> Riwayat Transaksi
    </a>
    <a class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1" href="<?= e(url('nalar_poin/tukar_poin.php')) ?>">
      <i class="bi bi-gift"></i> Tukar Poin
    </a>
  </div>
</div>

<section class="stat-grid">
  <div class="card stat-card"><span class="stat-label">Poin diberikan</span><b class="stat-value"><?= number_format((int) $sum['masuk'], 0, ',', '.') ?></b></div>
  <div class="card stat-card"><span class="stat-label">Poin ditukar</span><b class="stat-value"><?= number_format((int) $sum['tukar'], 0, ',', '.') ?></b></div>
  <div class="card stat-card"><span class="stat-label">Saldo beredar</span><b class="stat-value"><?= number_format($beredar, 0, ',', '.') ?></b></div>
  <div class="card stat-card"><span class="stat-label">Referral menunggu</span><b class="stat-value"><?= count($referral) ?></b></div>
</section>

<?php if ($referral): ?>
<div class="card"><div class="card-body">
  <h2 class="h5">Referral menunggu verifikasi</h2>
  <div class="table-wrap"><table class="table table-pro align-middle">
    <thead><tr><th>Direkomendasikan oleh</th><th>Siswa/calon</th><th>Status</th><th class="text-end">Aksi</th></tr></thead><tbody>
    <?php foreach ($referral as $r): $siap = $r['pelanggan_baru_id'] !== null && $r['member_status'] === 'aktif'; ?>
      <tr>
        <td class="fw-semibold"><?= e($r['pemberi']) ?></td>
        <td><?= e($r['nama_baru'] ?? '-') ?></td>
        <td>
          <?php if ($r['pelanggan_baru_id'] === null): ?><span class="pill">Calon belum mendaftar</span>
          <?php elseif ($r['member_status'] !== 'aktif'): ?><span class="pill bad">Pemberi bukan member aktif</span>
          <?php else: ?><span class="pill good">Siap diverifikasi</span><?php endif; ?>
        </td>
        <td class="text-end text-nowrap">
          <?php if (is_admin()): ?>
            <form method="post" action="<?= e(url('nalar_poin/proses.php')) ?>" class="d-inline" data-loading data-confirm="Verifikasi referral ini dan berikan <?= pengaturan_int('poin_referral', 10) ?> poin kepada <?= e($r['pemberi']) ?>?">
              <?= csrf_field() ?><input type="hidden" name="aksi" value="verifikasi_referral"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <button class="btn btn-sm btn-primary" type="submit" <?= $siap ? '' : 'disabled' ?>>Verifikasi</button>
            </form>
            <form method="post" action="<?= e(url('nalar_poin/proses.php')) ?>" class="d-inline" data-loading data-confirm="Tolak referral ini?">
              <?= csrf_field() ?><input type="hidden" name="aksi" value="tolak_referral"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <button class="btn btn-sm btn-outline-danger" type="submit">Tolak</button>
            </form>
          <?php else: ?><span class="small text-muted">Menunggu admin</span><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
</div></div>
<?php endif; ?>

<section class="row g-3">
  <div class="col-lg-7"><div class="card h-100"><div class="card-body">
    <h2 class="h5">Peringkat member</h2>
    <?php if (!$ranking): ?><div class="empty-state"><i class="bi bi-stars"></i>Belum ada member.</div><?php else: ?>
    <div class="table-wrap"><table class="table table-pro align-middle">
      <thead><tr><th>#</th><th>Member</th><th>Level</th><th class="text-end">Total diperoleh</th><th class="text-end">Saldo</th></tr></thead><tbody>
      <?php foreach ($ranking as $i => $r): ?>
        <tr><td><?= $i + 1 ?></td>
            <td><a class="fw-semibold text-decoration-none" href="<?= e(url('nalar_poin/riwayat.php?membership_id=' . (int) $r['id'])) ?>"><?= e($r['nama_siswa']) ?></a><div class="small text-muted"><?= e($r['nomor_member']) ?></div></td>
            <td><span class="pill <?= e(strtolower($r['nama_level'])) ?>"><?= e($r['nama_level']) ?></span></td>
            <td class="text-end"><?= (int) $r['total_diperoleh'] ?></td><td class="text-end fw-bold"><?= (int) $r['saldo_poin'] ?></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
  </div></div></div>
  <div class="col-lg-5"><div class="card h-100"><div class="card-body">
    <h2 class="h5">Level dan diskon</h2>
    <div class="table-wrap"><table class="table table-pro">
      <thead><tr><th>Level</th><th class="text-end">Mulai poin</th><th class="text-end">Diskon</th></tr></thead><tbody>
      <?php foreach ($levels as $l): ?>
        <tr><td><span class="pill <?= e(strtolower($l['nama_level'])) ?>"><?= e($l['nama_level']) ?></span></td><td class="text-end"><?= (int) $l['min_poin'] ?></td><td class="text-end"><?= e(format_persen($l['diskon_persen'])) ?>%</td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php if ($contoh): ?>
      <p class="small text-muted mt-2 mb-0">Contoh <?= e($contoh['nama_program']) ?> (<?= e(rupiah($contoh['biaya_bulanan'])) ?>):
        <?php foreach ($levels as $l): ?><b><?= e($l['nama_level']) ?></b> <?= e(rupiah($contoh['biaya_bulanan'] - round($contoh['biaya_bulanan'] * $l['diskon_persen'] / 100))) ?><?= $l === end($levels) ? '' : ' &middot; ' ?><?php endforeach; ?>.</p>
    <?php endif; ?>
    <h3 class="h6 mt-3">Aturan perolehan poin</h3>
    <ul class="small mb-2"><?php foreach ($aturan as [$label, $kunci]): ?><li><?= e($label) ?>: <b><?= pengaturan_int($kunci) ?> poin</b></li><?php endforeach; ?></ul>
    <?php if (is_admin()): ?><a class="small fw-bold" href="<?= e(url('pengaturan/index.php')) ?>">Ubah di Pengaturan</a><?php endif; ?>
  </div></div></div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
