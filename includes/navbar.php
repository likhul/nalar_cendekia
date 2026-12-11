<?php
require_once __DIR__ . '/notifikasi.php';
$daftarNotifikasi = ambil_notifikasi();
$notifBelumDibaca = array_filter($daftarNotifikasi, fn($n) => empty($n['is_read']));
$jumlahNotifUnread = count($notifBelumDibaca);
?>
<header class="topbar">
  <button class="icon-btn d-lg-none" id="sidebarToggle" type="button" aria-label="Buka menu">
    <i class="bi bi-list"></i>
  </button>
  <div class="topbar-title"><?= e($pageTitle) ?></div>
  <div class="topbar-actions">

    <!-- Lonceng Notifikasi Interaktif -->
    <div class="dropdown">
      <button class="icon-btn position-relative" type="button" id="notifDropdownBtn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifikasi">
        <i class="bi bi-bell"></i>
        <?php if ($jumlahNotifUnread > 0): ?>
          <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" id="notifBadge" style="font-size: 0.65rem; padding: 0.25em 0.45em;">
            <?= $jumlahNotifUnread ?>
            <span class="visually-hidden">notifikasi belum ditangani</span>
          </span>
        <?php endif; ?>
      </button>

      <div class="dropdown-menu dropdown-menu-end shadow border-0 p-0" style="width: 340px; max-width: 92vw;" aria-labelledby="notifDropdownBtn">
        <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom bg-body-tertiary rounded-top">
          <span class="fw-bold small"><i class="bi bi-bell me-1 text-primary"></i>Notifikasi CRM</span>
          <div class="d-flex align-items-center gap-2">
            <?php if ($jumlahNotifUnread > 0): ?>
              <span class="badge bg-danger-subtle text-danger small" id="notifStatusBadge"><?= $jumlahNotifUnread ?> Baru</span>
              <a href="<?= e(url('notifikasi/proses.php?aksi=tandai_semua')) ?>" class="text-primary small text-decoration-none nc-notif-action-all" title="Tandai semua sudah dibuka / ditangani" style="font-size: 0.72rem; font-weight: 600;">
                <i class="bi bi-check2-all"></i> Baca Semua
              </a>
            <?php else: ?>
              <span class="badge bg-success-subtle text-success small" id="notifStatusBadge"><i class="bi bi-check2"></i> Semua Aman</span>
            <?php endif; ?>
          </div>
        </div>

        <div class="list-group list-group-flush" id="notifListContainer" style="max-height: 380px; overflow-y: auto;">
          <?php if (empty($daftarNotifikasi)): ?>
            <div class="p-4 text-center text-muted small">
              <i class="bi bi-check-circle fs-3 text-success d-block mb-1"></i>
              Tidak ada peringatan tertunda. Seluruh aktivitas CRM berjalan lancar.
            </div>
          <?php else: ?>
            <?php foreach ($daftarNotifikasi as $notif): ?>
              <?php
                $isRead = !empty($notif['is_read']);
                $bacaLink = url('notifikasi/baca.php?key=' . urlencode($notif['key']) . '&to=' . rawurlencode($notif['link']));
              ?>
              <div class="list-group-item px-3 py-2 border-0 border-bottom nc-notif-item<?= $isRead ? ' nc-notif-read opacity-75' : ' nc-notif-unread bg-body' ?>" data-key="<?= e($notif['key']) ?>">
                <div class="d-flex align-items-start gap-2">
                  <a href="<?= e($bacaLink) ?>" class="text-decoration-none flex-grow-1 min-w-0 d-flex gap-2">
                    <div class="rounded-circle bg-<?= e($notif['tipe']) ?>-subtle text-<?= e($notif['tipe']) ?> d-flex align-items-center justify-content-center flex-shrink-0 mt-1" style="width: 28px; height: 28px;">
                      <i class="bi <?= e($notif['icon']) ?> fs-6"></i>
                    </div>
                    <div class="flex-grow-1 min-w-0">
                      <div class="fw-bold small text-truncate text-body"><?= e($notif['judul']) ?></div>
                      <div class="text-muted" style="font-size: 0.75rem;"><?= e($notif['pesan']) ?></div>
                      <div class="mt-1 d-flex align-items-center gap-1">
                        <?php if ($isRead): ?>
                          <span class="badge bg-secondary-subtle text-secondary" style="font-size: 0.62rem;">
                            <i class="bi bi-check2 text-success"></i> Sudah dibuka
                          </span>
                        <?php else: ?>
                          <span class="badge bg-<?= e($notif['tipe']) ?>-subtle text-<?= e($notif['tipe']) ?>" style="font-size: 0.65rem;">
                            <?= e($notif['label']) ?> &rarr;
                          </span>
                        <?php endif; ?>
                      </div>
                    </div>
                  </a>

                  <?php if (!$isRead): ?>
                    <button type="button" class="btn btn-xs btn-outline-secondary nc-btn-mark-item p-0 d-inline-flex align-items-center justify-content-center rounded-circle flex-shrink-0 mt-1" data-key="<?= e($notif['key']) ?>" title="Tandai sudah ditangani / dibuka" style="width: 24px; height: 24px;">
                      <i class="bi bi-check2" style="font-size: 0.8rem;"></i>
                    </button>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>

        <div class="p-2 border-top text-center bg-body-tertiary rounded-bottom">
          <a href="<?= e(url('dashboard/index.php')) ?>" class="text-decoration-none small text-muted">
            <i class="bi bi-speedometer2 me-1"></i>Buka Ringkasan Dashboard
          </a>
        </div>
      </div>
    </div>

    <!-- Tombol Tema (Gelap/Terang) -->
    <button class="icon-btn" id="themeToggle" type="button" aria-label="Ganti tema">
      <i class="bi bi-moon-stars"></i>
    </button>

    <!-- Profil Pengguna & Keluar -->
    <div class="dropdown">
      <button class="user-btn dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
        <span class="avatar"><?= e(strtoupper(substr($currentUser['nama'], 0, 1))) ?></span>
        <span class="d-none d-sm-inline"><?= e($currentUser['nama']) ?></span>
      </button>
      <ul class="dropdown-menu dropdown-menu-end shadow border-0">
        <li class="px-3 py-2">
          <div class="fw-bold"><?= e($currentUser['nama']) ?></div>
          <div class="small text-muted"><?= e($currentUser['username']) ?> &middot; <?= e(ucfirst($currentUser['role'])) ?></div>
        </li>
        <li><hr class="dropdown-divider"></li>
        <li>
          <a class="dropdown-item rounded" href="<?= e(url('pengaturan/index.php')) ?>">
            <i class="bi bi-gear me-2"></i>Pengaturan Sistem
          </a>
        </li>
        <li><hr class="dropdown-divider"></li>
        <li>
          <button type="button" class="dropdown-item rounded text-danger" data-bs-toggle="modal" data-bs-target="#modalLogoutAdmin">
            <i class="bi bi-box-arrow-right me-2"></i>Keluar
          </button>
        </li>
      </ul>
    </div>
  </div>
</header>

<!-- Modal Konfirmasi Keluar Admin CRM -->
<div class="modal fade" id="modalLogoutAdmin" tabindex="-1" aria-labelledby="modalLogoutAdminJudul" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered" style="max-width: 380px;">
    <div class="modal-content border-0 shadow-lg text-center p-3" style="border-radius: 16px;">
      <div class="modal-body py-3">
        <div class="rounded-circle bg-danger-subtle text-danger d-inline-flex align-items-center justify-content-center mb-3" style="width: 60px; height: 60px; font-size: 1.75rem;">
          <i class="bi bi-box-arrow-right"></i>
        </div>
        <h5 class="fw-bold text-dark mb-2" id="modalLogoutAdminJudul">Konfirmasi Keluar</h5>
        <p class="small text-muted mb-0">Apakah Anda yakin ingin keluar dari <strong>Nalar Cendekia</strong>?</p>
      </div>
      <div class="d-flex gap-2 justify-content-center pt-2">
        <button type="button" class="btn btn-sm btn-outline-secondary px-3 py-2 fw-semibold" data-bs-dismiss="modal">
          Batal
        </button>
        <form method="post" action="<?= e(url('auth/logout.php')) ?>" class="d-inline">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-sm btn-danger px-4 py-2 fw-semibold shadow-sm">
            <i class="bi bi-box-arrow-right me-1"></i>Ya, Keluar
          </button>
        </form>
      </div>
    </div>
  </div>
</div>

<script>
(function () {
  // Klik tombol ceklis pada notifikasi individual
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.nc-btn-mark-item');
    if (!btn) return;
    e.preventDefault();
    e.stopPropagation();

    var key = btn.getAttribute('data-key');
    var item = btn.closest('.nc-notif-item');

    fetch('<?= e(url("notifikasi/proses.php")) ?>?aksi=tandai_satu&key=' + encodeURIComponent(key), {
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function (res) { return res.json(); })
    .then(function (data) {
      if (item) {
        item.classList.remove('nc-notif-unread', 'bg-body');
        item.classList.add('nc-notif-read', 'opacity-75');
        btn.remove();
        var badge = item.querySelector('.badge');
        if (badge) {
          badge.className = 'badge bg-secondary-subtle text-secondary';
          badge.innerHTML = '<i class="bi bi-check2 text-success"></i> Sudah dibuka';
        }
      }
      updateNotifBadge(data.unread);
    })
    .catch(function () {});
  });

  // Klik tombol "Baca Semua"
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.nc-notif-action-all');
    if (!btn) return;
    e.preventDefault();

    fetch('<?= e(url("notifikasi/proses.php")) ?>?aksi=tandai_semua', {
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function (res) { return res.json(); })
    .then(function (data) {
      document.querySelectorAll('.nc-notif-item').forEach(function (el) {
        el.classList.remove('nc-notif-unread', 'bg-body');
        el.classList.add('nc-notif-read', 'opacity-75');
        var b = el.querySelector('.nc-btn-mark-item');
        if (b) b.remove();
        var badge = el.querySelector('.badge');
        if (badge) {
          badge.className = 'badge bg-secondary-subtle text-secondary';
          badge.innerHTML = '<i class="bi bi-check2 text-success"></i> Sudah dibuka';
        }
      });
      updateNotifBadge(0);
    })
    .catch(function () {});
  });

  function updateNotifBadge(count) {
    var notifBadge = document.getElementById('notifBadge');
    var statusBadge = document.getElementById('notifStatusBadge');
    var btnSemua = document.querySelector('.nc-notif-action-all');

    if (count <= 0) {
      if (notifBadge) notifBadge.remove();
      if (statusBadge) {
        statusBadge.className = 'badge bg-success-subtle text-success small';
        statusBadge.innerHTML = '<i class="bi bi-check2"></i> Semua Aman';
      }
      if (btnSemua) btnSemua.remove();
    } else {
      if (notifBadge) {
        notifBadge.textContent = count;
      }
      if (statusBadge) {
        statusBadge.className = 'badge bg-danger-subtle text-danger small me-1';
        statusBadge.textContent = count + ' Baru';
      }
    }
  }
})();
</script>
