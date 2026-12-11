<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/crm_queries.php';
require_once __DIR__ . '/../includes/poin_functions.php';

$segmen = segmen_pelanggan(5);
$maks = max(1, ...array_map(static fn($s) => $s['jumlah'], $segmen));
$levels = db()->query('SELECT nama_level, min_poin, diskon_persen FROM level_member ORDER BY min_poin')->fetchAll();
$lv = [];
foreach ($levels as $i => $l) {
    $lv[$l['nama_level']] = ['min' => (int) $l['min_poin'], 'diskon' => format_persen($l['diskon_persen']), 'next' => isset($levels[$i + 1]) ? (int) $levels[$i + 1]['min_poin'] : null];
}
$hari = pengaturan_int('risiko_hari_tanpa_hadir', 14);
$telat = pengaturan_int('risiko_telat_bayar', 2);
$bonus = pengaturan_int('poin_bonus_daftar', 10);
$totalBasis = db()->query("SELECT (SELECT COUNT(*) FROM calon_pelanggan WHERE status NOT IN ('Berhasil Mendaftar','Tidak Melanjutkan')) + (SELECT COUNT(*) FROM pelanggan)")->fetchColumn();

$info = [
    'calon' => ['bi-person-plus', 'Belum terdaftar dan masih berada di pipeline (Lead Baru sampai Pendaftaran).',
        'Informasi program, biaya, dan kepastian manfaat sebelum memutuskan.', 'Hubungi cepat lewat WhatsApp, tawarkan kelas percobaan, dan perkenalkan manfaat Nalar Poin.'],
    'reguler' => ['bi-people', 'Siswa aktif yang belum menjadi member Nalar Poin.',
        'Alasan yang jelas untuk bergabung dan manfaat yang terasa langsung.', 'Tawarkan pendaftaran member (bonus ' . $bonus . ' poin) dan jelaskan diskon bulanan Silver dan Gold.'],
    'berisiko' => ['bi-exclamation-triangle', 'Siswa aktif yang tidak hadir lebih dari ' . $hari . ' hari atau telat/belum bayar minimal ' . $telat . ' kali dalam beberapa bulan terakhir.',
        'Perhatian khusus dan solusi atas kendala jadwal, biaya, atau kecocokan program.', 'Hubungi orang tua dalam 2 hari, dengarkan kendalanya, lalu catat tindak lanjut di menu Retensi.'],
    'mantan' => ['bi-arrow-counterclockwise', 'Siswa yang sudah berhenti. Riwayat dan saldo poinnya tetap tersimpan.',
        'Alasan baru untuk kembali, seperti jadwal yang lebih sesuai atau penawaran khusus.', 'Kelola lewat menu Winback: hubungi, catat respons, tawarkan penyesuaian, dan ingatkan saldo poin.'],
];
$levelInfo = [
    'Bronze' => ['bi-award', static fn($l) => 'Member level awal' . ($l['next'] ? ' dengan poin di bawah ' . $l['next'] : '') . '. Belum mendapat diskon bulanan.',
        'Dorongan dan target yang jelas untuk naik level.', 'Beri tahu sisa poin menuju level berikutnya, ingatkan hadir rutin dan bayar tepat waktu.'],
    'Silver' => ['bi-award', static fn($l) => 'Member dengan poin minimal ' . $l['min'] . ', mendapat diskon biaya bulanan ' . $l['diskon'] . '%.',
        'Pengakuan atas loyalitasnya dan alasan untuk terus naik level.', 'Ingatkan diskon yang diterima, ajak merekomendasikan teman, dan tunjukkan jalur menuju level tertinggi.'],
    'Gold' => ['bi-award-fill', static fn($l) => 'Level tertinggi dengan poin minimal ' . $l['min'] . ', mendapat diskon biaya bulanan ' . $l['diskon'] . '%.',
        'Apresiasi dan perlakuan istimewa agar tetap bertahan.', 'Jaga komunikasi personal, minta testimoni atau referral, dan pastikan kualitas layanan tetap terjaga.'],
];

$pageTitle = 'Segmentasi Pelanggan';
$activeMenu = 'segmentasi';
$extraCss = ['assets/css/journey.css'];
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head mb-3">
  <h1 class="h4 fw-bold mb-1">Segmentasi Siswa &amp; Pelanggan</h1>
  <p class="small text-muted mb-0">Klasifikasi kelompok siswa berdasarkan loyalitas, keaktifan, dan pola pembayaran untuk strategi komunikasi terarah.</p>
</div>

<section class="stat-grid">
  <div class="card stat-card"><span class="stat-label">Basis pelanggan</span><b class="stat-value"><?= (int) $totalBasis ?></b><span class="stat-sub">calon dalam proses + semua siswa</span></div>
  <div class="card stat-card"><span class="stat-label">Jumlah segmen</span><b class="stat-value"><?= count($segmen) ?></b></div>
</section>

<section class="row g-3">
<?php foreach ($segmen as $s):
    if ($s['key'] === 'level') { [$ico, $kar, $keb, $rek] = [$levelInfo[$s['level']][0] ?? 'bi-award', ($levelInfo[$s['level']][1] ?? static fn($l) => 'Member level ' . $s['level'])($lv[$s['level']]), $levelInfo[$s['level']][2] ?? '-', $levelInfo[$s['level']][3] ?? '-']; }
    else { [$ico, $kar, $keb, $rek] = $info[$s['key']]; }
    $pct = (int) round($s['jumlah'] / $maks * 100); ?>
  <div class="col-lg-6"><div class="card h-100"><div class="card-body seg-card">
    <div class="seg-head"><span class="seg-icon"><i class="bi <?= e($ico) ?>"></i></span><h2><?= e($s['nama']) ?></h2><span class="seg-count"><?= (int) $s['jumlah'] ?></span></div>
    <div class="seg-bar" role="img" aria-label="<?= $pct ?>% dari segmen terbesar"><span style="width:<?= $pct ?>%"></span></div>
    <div><h3>Karakteristik</h3><p><?= e($kar) ?></p></div>
    <div><h3>Kebutuhan pelanggan</h3><p><?= e($keb) ?></p></div>
    <div><h3>Rekomendasi tindakan admin</h3><p><?= e($rek) ?></p></div>
    <?php if ($s['sampel']): ?>
      <ul class="name-list"><?php foreach ($s['sampel'] as $o): ?><li><a class="pill info text-decoration-none" href="<?= e($o['url']) ?>"><?= e($o['nama']) ?></a></li><?php endforeach; ?>
        <?php if ($s['jumlah'] > count($s['sampel'])): ?><li class="pill">+<?= $s['jumlah'] - count($s['sampel']) ?> lainnya</li><?php endif; ?></ul>
    <?php else: ?><p class="small text-muted">Belum ada anggota pada segmen ini.</p><?php endif; ?>
    <?php if (is_file(ROOT_PATH . '/' . strtok($s['link'], '?'))): ?><div class="mt-auto"><a class="btn btn-sm btn-outline-primary" href="<?= e(url($s['link'])) ?>">Lihat daftar lengkap</a></div><?php endif; ?>
  </div></div></div>
<?php endforeach; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>