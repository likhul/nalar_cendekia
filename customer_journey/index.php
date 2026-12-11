<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/crm_queries.php';
require_once __DIR__ . '/../includes/poin_functions.php';

$j = tahap_journey();
$tahap = $j['tahap'];
$total = array_sum(array_map('count', $tahap));
$maks = max(1, ...array_values(array_map('count', $tahap)));
$bonus = pengaturan_int('poin_bonus_daftar', 10);

$meta = [
    'Awareness' => ['bi-megaphone', 'Mengenal Nalar Cendekia', 'Calon siswa berstatus Lead Baru atau Dihubungi.',
        'Media sosial, promosi, rekomendasi, dan WhatsApp', 'Catat sumber informasi dan hubungi calon secepatnya.', 'calon_pelanggan/index.php', 'Calon Siswa'],
    'Interest' => ['bi-search-heart', 'Tertarik dan mencari informasi', 'Calon siswa berstatus Berminat.',
        'Konsultasi WhatsApp, kunjungan, dan kelas percobaan', 'Jelaskan program dan biaya, lalu tawarkan kelas percobaan.', 'calon_pelanggan/index.php', 'Calon Siswa'],
    'Registration' => ['bi-pencil-square', 'Melakukan pendaftaran', 'Calon siswa berstatus Pendaftaran.',
        'Formulir pendaftaran dan pembayaran awal', 'Lengkapi data, konversi menjadi siswa, lalu daftarkan membership.', 'calon_pelanggan/index.php', 'Calon Siswa'],
    'Active Student' => ['bi-mortarboard', 'Aktif mengikuti bimbel', 'Siswa aktif yang belum menjadi member aktif atau belum mengumpulkan poin di atas bonus pendaftaran (' . $bonus . ' poin).',
        'Kelas, presensi, dan pembayaran bulanan', 'Pastikan hadir dan bayar rutin, serta tawarkan membership Nalar Poin.', 'pelanggan/index.php?status=aktif', 'Data Siswa'],
    'Loyalty' => ['bi-stars', 'Aktif mengumpulkan poin dan memperoleh manfaat', 'Member aktif dengan total poin melebihi bonus pendaftaran.',
        'Kartu member, poin, level, dan diskon', 'Informasikan level dan diskon, ajak merekomendasikan teman.', 'nalar_poin/index.php', 'Nalar Poin'],
    'Retention' => ['bi-heart-pulse', 'Tetap menggunakan layanan dan memperpanjang keanggotaan', 'Member aktif dengan minimal 2 pembayaran lunas pada bulan berbeda.',
        'Pembayaran berulang, penukaran poin, dan komunikasi rutin', 'Apresiasi kesetiaannya, tawarkan penukaran poin, dan pantau agar tidak berisiko berhenti.', 'retensi/index.php', 'Retensi'],
];

$pageTitle = 'Customer Journey';
$activeMenu = 'customer_journey';
$extraCss = ['assets/css/journey.css'];
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head mb-3">
  <h1 class="h4 fw-bold mb-1">Perjalanan Pelanggan (Customer Journey)</h1>
  <p class="small text-muted mb-0">Pemetaan tahapan hidup siswa bimbel dari kontak prospek pertama, aktif belajar, hingga loyalis Nalar Cendekia.</p>
</div>

<section class="journey-path" aria-label="Enam tahap perjalanan pelanggan">
  <?php $no = 0; foreach ($meta as $nama => [$ico, $judul]): $no++; $n = count($tahap[$nama]); ?>
    <div class="j-step">
      <span class="j-num"><?= $no ?></span>
      <span class="j-name"><i class="bi <?= e($ico) ?> me-1"></i><?= e($nama) ?></span>
      <span class="j-count"><?= $n ?></span>
      <span class="j-sub"><?= e($judul) ?></span>
      <div class="j-bar mt-2" role="img" aria-label="<?= $total > 0 ? (int) round($n / $total * 100) : 0 ?>% dari seluruh pelanggan dalam perjalanan"><span style="width:<?= (int) round($n / $maks * 100) ?>%"></span></div>
      <span class="j-sub"><?= $total > 0 ? (int) round($n / $total * 100) : 0 ?>% dari <?= $total ?> pelanggan</span>
    </div>
  <?php endforeach; ?>
</section>

<?php if ($j['keluar']['calon'] + $j['keluar']['mantan'] > 0): ?>
<div class="card"><div class="card-body d-flex flex-wrap gap-3 align-items-center">
  <b>Keluar dari perjalanan:</b>
  <span class="pill"><?= $j['keluar']['calon'] ?> calon tidak melanjutkan</span>
  <span class="pill bad"><?= $j['keluar']['mantan'] ?> mantan siswa</span>
  <?php if (is_file(ROOT_PATH . '/winback/index.php')): ?><a class="small fw-bold ms-auto" href="<?= e(url('winback/index.php')) ?>">Kelola winback</a><?php endif; ?>
</div></div>
<?php endif; ?>

<section class="card"><div class="card-body">
  <h2 class="h5">Informasi setiap tahap</h2>
  <div class="table-wrap"><table class="table table-pro align-top">
    <thead><tr><th>Tahap</th><th>Siapa yang berada di tahap ini</th><th>Titik sentuh</th><th>Tindakan admin</th><th>Siapa saja</th></tr></thead><tbody>
    <?php $no = 0; foreach ($meta as $nama => [$ico, $judul, $siapa, $titik, $tindakan, $link, $labelLink]): $no++; $daftar = $tahap[$nama]; ?>
      <tr>
        <td class="text-nowrap"><b><?= $no ?>. <?= e($nama) ?></b><div class="small text-muted"><?= e($judul) ?></div></td>
        <td class="small"><?= e($siapa) ?></td>
        <td class="small"><?= e($titik) ?></td>
        <td class="small"><?= e($tindakan) ?><?php if (is_file(ROOT_PATH . '/' . strtok($link, '?'))): ?><div><a class="fw-bold" href="<?= e(url($link)) ?>"><?= e($labelLink) ?></a></div><?php endif; ?></td>
        <td class="small">
          <?php if (!$daftar): ?><span class="text-muted">Belum ada</span><?php else: ?>
          <details class="who"><summary><?= count($daftar) ?> orang</summary>
            <ul class="name-list"><?php foreach (array_slice($daftar, 0, 12) as $o): ?><li><a class="pill info text-decoration-none" href="<?= e($o['url']) ?>" title="<?= e($o['info']) ?>"><?= e($o['nama']) ?></a></li><?php endforeach; ?>
              <?php if (count($daftar) > 12): ?><li class="pill">+<?= count($daftar) - 12 ?> lainnya</li><?php endif; ?></ul>
          </details>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
</div></div></section>
<?php require __DIR__ . '/../includes/footer.php'; ?>