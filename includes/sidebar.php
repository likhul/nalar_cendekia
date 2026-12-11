<?php
// Menu dikelompokkan sesuai proses CRM. Menu yang filenya belum dibuat tampil nonaktif ("Segera").
$navMenu = [
    'Utama' => [
        ['dashboard', 'Dashboard', 'bi-speedometer2', 'dashboard/index.php'],
    ],
    'Akuisisi' => [
        ['calon_pelanggan', 'Calon Siswa', 'bi-person-plus', 'calon_pelanggan/index.php'],
        ['pendaftaran', 'Pendaftaran', 'bi-clipboard-check', 'pendaftaran/index.php'],
    ],
    'Pelanggan' => [
        ['pelanggan', 'Data Siswa', 'bi-people', 'pelanggan/index.php'],
        ['membership', 'Membership', 'bi-credit-card-2-front', 'membership/index.php'],
        ['nalar_poin', 'Nalar Poin', 'bi-stars', 'nalar_poin/index.php'],
    ],
    'Akademik' => [
        ['kelas', 'Rombel / Kelas', 'bi-people-fill', 'kelas/index.php'],
        ['jadwal', 'Jadwal Belajar', 'bi-calendar3-week', 'jadwal/index.php'],
        ['tentor', 'Data Tentor', 'bi-person-workspace', 'tentor/index.php'],
        ['honor_tentor', 'Honor & Payroll', 'bi-cash-stack', 'tentor/honor.php'],
        ['materi', 'Modul & Materi', 'bi-journal-bookmark-fill', 'materi/index.php'],
        ['kuis', 'Kuis & Sertifikat', 'bi-patch-question', 'kuis/index.php'],
        ['riwayat_akademik', 'Riwayat Akademik', 'bi-journal-text', 'riwayat_akademik/index.php'],
    ],
    'Aktivitas' => [
        ['scan', 'Scan Kartu', 'bi-qr-code-scan', 'scan/index.php'],
        ['presensi', 'Presensi', 'bi-calendar-check', 'aktivitas/presensi.php'],
        ['pembayaran', 'Pembayaran', 'bi-cash-coin', 'aktivitas/pembayaran.php'],
    ],
    'Hubungan Pelanggan' => [
        ['retensi', 'Retensi', 'bi-heart-pulse', 'retensi/index.php'],
        ['winback', 'Winback', 'bi-arrow-counterclockwise', 'winback/index.php'],
        ['segmentasi', 'Segmentasi', 'bi-pie-chart', 'segmentasi/index.php'],
        ['customer_journey', 'Customer Journey', 'bi-signpost-split', 'customer_journey/index.php'],
        ['touchpoint', 'Touchpoint', 'bi-chat-dots', 'touchpoint/index.php'],
        ['layanan', 'Layanan dan Keluhan', 'bi-headset', 'layanan/index.php'],
    ],
    'Analisis' => [
        ['laporan', 'Laporan', 'bi-bar-chart-line', 'laporan/index.php'],
    ],
];
if (is_admin()) {
    $navMenu['Master Data'] = [
        ['jenjang_pendidikan', 'Jenjang Pendidikan', 'bi-layers', 'jenjang_pendidikan/index.php'],
        ['mata_pelajaran',     'Mata Pelajaran',     'bi-book',   'mata_pelajaran/index.php'],
        ['paket_bimbel',       'Paket Bimbel',       'bi-box-seam', 'paket_bimbel/index.php'],
    ];
    $navMenu['Sistem'] = [['pengaturan', 'Pengaturan', 'bi-gear', 'pengaturan/index.php']];
}
?>
<aside class="sidebar" id="sidebar" aria-label="Navigasi utama">
  <a class="brand" href="<?= e(url('dashboard/index.php')) ?>">
    <img class="brand-logo" src="<?= e(url('assets/img/favicon.svg')) ?>" alt="Nalar Cendekia">
    <div><b>Nalar Cendekia</b><span>Bimbel Menyenangkan</span></div>
  </a>
  <nav class="nav-groups">
    <?php foreach ($navMenu as $navGrup => $navItems): ?>
      <div class="nav-group-title"><?= e($navGrup) ?></div>
      <?php foreach ($navItems as [$navKey, $navLabel, $navIcon, $navPath]): ?>
        <?php if (is_file(ROOT_PATH . '/' . $navPath)): ?>
          <a class="nav-link-item<?= $activeMenu === $navKey ? ' active' : '' ?>" href="<?= e(url($navPath)) ?>"
             <?= $activeMenu === $navKey ? 'aria-current="page"' : '' ?>>
            <i class="bi <?= e($navIcon) ?>"></i><span><?= e($navLabel) ?></span>
          </a>
        <?php else: ?>
          <span class="nav-link-item disabled" title="Modul ini dikerjakan pada tahap berikutnya">
            <i class="bi <?= e($navIcon) ?>"></i><span><?= e($navLabel) ?></span><em>Segera</em>
          </span>
        <?php endif; ?>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </nav>
  <script>
    (function () {
      var sb = document.getElementById('sidebar');
      if (!sb) return;

      // 1. Simpan posisi scroll sebelum halaman berpindah
      sb.addEventListener('click', function (e) {
        var a = e.target.closest('a.nav-link-item');
        if (a) {
          try { sessionStorage.setItem('nc-sb-pos', String(sb.scrollTop)); } catch (err) {}
        }
      });
      window.addEventListener('beforeunload', function () {
        try { sessionStorage.setItem('nc-sb-pos', String(sb.scrollTop)); } catch (err) {}
      });

      // 2. Pulihkan posisi scroll saat halaman dimuat
      function restore() {
        try {
          var pos = sessionStorage.getItem('nc-sb-pos');
          if (pos !== null && pos !== '0') {
            sb.scrollTop = parseInt(pos, 10);
          }
          var active = sb.querySelector('.nav-link-item.active');
          if (active) {
            active.scrollIntoView({ block: 'nearest', inline: 'nearest' });
          }
        } catch (err) {}
      }

      // Jalankan bertahap untuk mencegah reset akibat reflow layout
      restore();
      if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', restore);
      }
      setTimeout(restore, 50);
      setTimeout(restore, 200);
    })();
  </script>
</aside>