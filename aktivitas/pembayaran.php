<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/poin_functions.php';

$pdo = db();
$periode = input('periode');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode)) $periode = date('Y-m');
$q = input('q');
$fStatus = input('status');
if (!in_array($fStatus, ['lunas', 'belum', 'terlambat'], true)) $fStatus = '';

$where = ['b.periode = :periode'];
$params = ['periode' => $periode . '-01'];
if ($q !== '') { $where[] = '(p.nama_siswa LIKE :q1 OR m.nomor_member LIKE :q2)'; $like = '%' . addcslashes($q, '%_\\') . '%'; $params['q1'] = $like; $params['q2'] = $like; }
if ($fStatus === 'lunas') $where[] = "b.status = 'lunas'";
elseif ($fStatus === 'belum') $where[] = "b.status = 'belum_bayar'";
elseif ($fStatus === 'terlambat') $where[] = "((b.status = 'lunas' AND b.tanggal_bayar > b.jatuh_tempo) OR (b.status = 'belum_bayar' AND b.jatuh_tempo < CURDATE()))";
$w = 'WHERE ' . implode(' AND ', $where);
$from = 'FROM pembayaran b JOIN pelanggan p ON p.id = b.pelanggan_id LEFT JOIN membership m ON m.pelanggan_id = p.id';

$stmt = $pdo->prepare("SELECT COUNT(*) $from $w");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$perPage = 15;
$pages = max(1, (int) ceil($total / $perPage));
$page = min($pages, max(1, (int) input('page', '1')));

$stmt = $pdo->prepare("SELECT b.*, p.nama_siswa, p.jenjang, p.nama_wali, p.no_telepon, m.nomor_member, m.status AS member_status $from $w ORDER BY (b.status = 'lunas'), p.nama_siswa LIMIT :lim OFFSET :off");
foreach ($params as $k => $v) $stmt->bindValue(':' . $k, $v);
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', ($page - 1) * $perPage, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(status = 'lunas'), 0) AS lunas, COALESCE(SUM(status = 'belum_bayar'), 0) AS belum,
        COALESCE(SUM(status = 'belum_bayar' AND jatuh_tempo < CURDATE()), 0) AS lewat,
        COALESCE(SUM(CASE WHEN status = 'lunas' THEN jumlah_bayar END), 0) AS terkumpul,
        COALESCE(SUM(CASE WHEN status = 'belum_bayar' THEN jumlah_tagihan - ROUND(jumlah_tagihan * diskon_persen / 100) END), 0) AS piutang
    FROM pembayaran WHERE periode = ?");
$stmt->execute([$periode . '-01']);
$ring = $stmt->fetch();

// Query Tagihan Belum Lunas Mendekati Jatuh Tempo (H-3) atau Sudah Lewat Tempo untuk Broadcast WhatsApp
$stmtReminder = $pdo->prepare("
    SELECT b.*, p.nama_siswa, p.jenjang, p.nama_wali, p.no_telepon, m.nomor_member,
           DATEDIFF(b.jatuh_tempo, CURDATE()) AS sisa_hari
    FROM pembayaran b
    JOIN pelanggan p ON p.id = b.pelanggan_id
    LEFT JOIN membership m ON m.pelanggan_id = p.id
    WHERE b.status = 'belum_bayar'
      AND DATEDIFF(b.jatuh_tempo, CURDATE()) <= 3
    ORDER BY b.jatuh_tempo ASC, p.nama_siswa ASC
");
$stmtReminder->execute();
$reminderRows = $stmtReminder->fetchAll();

$countHMin3 = 0;
$countLewat = 0;
foreach ($reminderRows as $rr) {
    if ((int)$rr['sisa_hari'] < 0) {
        $countLewat++;
    } else {
        $countHMin3++;
    }
}

$qs = static fn(array $extra = []): string => http_build_query(array_filter(
    array_merge(['periode' => $periode, 'q' => $q, 'status' => $fStatus], $extra), static fn($v) => $v !== '' && $v !== null));
$bulanIni = $periode === date('Y-m');

$pageTitle = 'Pembayaran';
$activeMenu = 'pembayaran';
$extraJs = ['assets/js/pembayaran.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <h1 class="h4 fw-bold mb-1">Pembayaran SPP Bulanan</h1>
    <p class="small text-muted mb-0">Tagihan otomatis dengan potongan diskon member Nalar Poin. Pembayaran tepat waktu otomatis mendapat <?= pengaturan_int('poin_bayar_tepat_waktu', 5) ?> poin.</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <?php if (!empty($reminderRows)): ?>
      <button type="button" class="btn btn-success fw-semibold" data-bs-toggle="modal" data-bs-target="#modalBroadcastWa">
        <i class="bi bi-whatsapp me-1"></i>Broadcast Reminder WA (<?= count($reminderRows) ?>)
      </button>
    <?php endif; ?>
    <form method="post" action="<?= e(url('aktivitas/proses.php')) ?>" class="d-flex gap-2" data-loading>
      <?= csrf_field() ?><input type="hidden" name="aksi" value="buat_tagihan"><input type="hidden" name="periode" value="<?= e($periode) ?>">
      <button class="btn btn-primary" type="submit"><i class="bi bi-receipt me-1"></i>Buat tagihan <?= e($periode) ?></button>
    </form>
  </div>
</div>

<section class="stat-grid">
  <div class="card stat-card"><span class="stat-label">Terkumpul</span><b class="stat-value"><?= e(rupiah($ring['terkumpul'])) ?></b><span class="stat-sub"><?= (int) $ring['lunas'] ?> lunas</span></div>
  <div class="card stat-card"><span class="stat-label">Belum dibayar</span><b class="stat-value"><?= e(rupiah($ring['piutang'])) ?></b><span class="stat-sub"><?= (int) $ring['belum'] ?> tagihan</span></div>
  <div class="card stat-card"><span class="stat-label">Lewat jatuh tempo</span><b class="stat-value"><?= (int) $ring['lewat'] ?></b><span class="stat-sub">belum dibayar</span></div>
  <div class="card stat-card"><span class="stat-label">Total tagihan</span><b class="stat-value"><?= (int) $ring['n'] ?></b><span class="stat-sub">periode <?= e($periode) ?></span></div>
</section>

<?php if (!empty($reminderRows)): ?>
  <div class="alert alert-warning border-0 shadow-sm d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3 p-3">
    <div class="d-flex align-items-center gap-3">
      <div class="rounded-circle bg-warning text-dark d-flex align-items-center justify-content-center flex-shrink-0" style="width: 44px; height: 44px;">
        <i class="bi bi-bell-fill fs-5"></i>
      </div>
      <div>
        <h2 class="h6 fw-bold mb-0 text-dark">Peringatan Jatuh Tempo: Ada <?= count($reminderRows) ?> Tagihan Perlu Diingatkan</h2>
        <div class="small text-muted mt-1">
          <?php if ($countHMin3 > 0): ?>
            <span class="badge bg-warning text-dark me-1"><i class="bi bi-clock me-1"></i><?= $countHMin3 ?> Mendekati Tempo (H-3 s.d Hari H)</span>
          <?php endif; ?>
          <?php if ($countLewat > 0): ?>
            <span class="badge bg-danger me-1"><i class="bi bi-exclamation-circle me-1"></i><?= $countLewat ?> Sudah Lewat Jatuh Tempo</span>
          <?php endif; ?>
          &bull; Gunakan fitur broadcast pesan personal WhatsApp agar aman tanpa risiko terblokir.
        </div>
      </div>
    </div>
    <button type="button" class="btn btn-sm btn-success fw-semibold px-3 text-nowrap" data-bs-toggle="modal" data-bs-target="#modalBroadcastWa">
      <i class="bi bi-whatsapp me-1"></i>Kirim Reminder WA
    </button>
  </div>
<?php endif; ?>

<div class="card"><div class="card-body">
  <form method="get" class="row g-2 align-items-end mb-3" data-loading>
    <div class="col-6 col-lg-3"><label class="form-label small fw-semibold mb-1" for="periode">Periode</label>
      <input type="month" class="form-control" id="periode" name="periode" max="<?= date('Y-m') ?>" value="<?= e($periode) ?>" onchange="this.form.submit()"></div>
    <div class="col-6 col-lg-2"><label class="form-label small fw-semibold mb-1" for="fs">Status</label>
      <select class="form-select" id="fs" name="status" onchange="this.form.submit()"><option value="">Semua</option>
        <?php foreach (['lunas' => 'Lunas', 'belum' => 'Belum bayar', 'terlambat' => 'Terlambat'] as $k => $lbl): ?><option value="<?= $k ?>" <?= $fStatus === $k ? 'selected' : '' ?>><?= $lbl ?></option><?php endforeach; ?></select></div>
    <div class="col-12 col-lg-4"><label class="form-label small fw-semibold mb-1" for="q">Cari</label>
      <input type="search" class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama siswa atau nomor member"></div>
    <div class="col-12 col-lg-3 d-flex gap-2"><button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-search me-1"></i>Cari</button>
      <?php if (!$bulanIni || $q !== '' || $fStatus !== ''): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('aktivitas/pembayaran.php')) ?>">Reset</a><?php endif; ?></div>
  </form>

  <?php if (!$rows): ?>
    <div class="empty-state"><i class="bi bi-receipt"></i><?= (int) $ring['n'] === 0 ? 'Belum ada tagihan periode ini. Klik "Buat tagihan" untuk membuatnya.' : 'Tidak ada tagihan yang cocok.' ?></div>
  <?php else: ?>
  <div class="table-wrap"><table class="table table-pro align-middle">
    <thead><tr><th>Siswa</th><th class="text-end">Tagihan</th><th>Jatuh tempo</th><th>Status</th><th class="text-end">Aksi</th></tr></thead><tbody>
    <?php foreach ($rows as $b):
        $due = (float) $b['jumlah_tagihan'] - round((float) $b['jumlah_tagihan'] * (float) $b['diskon_persen'] / 100);
        if ($b['status'] === 'lunas') { $lbl = $b['tanggal_bayar'] <= $b['jatuh_tempo'] ? ['good', 'Lunas, tepat waktu'] : ['bad', 'Lunas, terlambat']; }
        else { $lbl = $b['jatuh_tempo'] < date('Y-m-d') ? ['bad', 'Lewat tempo'] : ['', 'Belum bayar']; } ?>
      <tr>
        <td><a class="fw-semibold text-decoration-none" href="<?= e(url('pelanggan/detail.php?id=' . (int) $b['pelanggan_id'])) ?>"><?= e($b['nama_siswa']) ?></a>
            <div class="small text-muted"><?= e($b['jenjang']) ?><?= $b['nomor_member'] ? ' &middot; ' . e($b['nomor_member']) : '' ?></div></td>
        <td class="text-end"><b><?= e(rupiah($b['status'] === 'lunas' ? $b['jumlah_bayar'] : $due)) ?></b>
            <?php if ((float) $b['diskon_persen'] > 0): ?><div class="small text-muted">diskon <?= e(format_persen($b['diskon_persen'])) ?>%</div><?php endif; ?></td>
        <td class="text-nowrap"><?= e(tanggal_id($b['jatuh_tempo'])) ?><?= $b['tanggal_bayar'] ? '<div class="small text-muted">dibayar ' . e(tanggal_id($b['tanggal_bayar'])) . '</div>' : '' ?></td>
        <td><span class="pill <?= $lbl[0] ?>"><?= e($lbl[1]) ?></span><?php if ($b['metode']): ?> <span class="small text-muted"><?= e($b['metode']) ?></span><?php endif; ?></td>
        <td class="text-end text-nowrap">
          <?php if ($b['status'] === 'belum_bayar'): ?>
            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#bayarModal"
                    data-id="<?= (int) $b['id'] ?>" data-nama="<?= e($b['nama_siswa']) ?>" data-jumlah="<?= e(rupiah($due)) ?>" data-tempo="<?= e($b['jatuh_tempo']) ?>"
                    data-member="<?= $b['member_status'] === 'aktif' ? '1' : '0' ?>">Catat bayar</button>
            <?php
              $pesanTagihanWa = "Halo Ayah/Bunda " . ($b['nama_wali'] ?: 'Wali Murid') . " 👋✨\n"
                  . "Salam hangat dari Bimbel Nalar Cendekia.\n\n"
                  . "Berikut rincian tagihan bimbingan belajar ananda *" . $b['nama_siswa'] . "* periode *" . date('F Y', strtotime($b['periode'])) . "*:\n\n"
                  . "📌 *Rincian Pembayaran:*\n"
                  . "• Siswa: *" . $b['nama_siswa'] . "*\n"
                  . "• Periode: *" . date('F Y', strtotime($b['periode'])) . "*\n"
                  . "• Total Tagihan: *" . rupiah($due) . "*\n"
                  . "• Jatuh Tempo: *" . tanggal_id($b['jatuh_tempo']) . "*\n\n"
                  . "💳 *Pilihan Pembayaran Transfer:*\n"
                  . "• BCA: *873-091-2831* (a.n Bimbel Nalar Cendekia)\n"
                  . "• Mandiri: *137-00-1928-111* (a.n Nalar Cendekia)\n\n"
                  . "Setelah transfer, mohon kirimkan bukti transfernya ke chat ini ya Ayah/Bunda agar langsung diverifikasi oleh sistem kami 😊\n\n"
                  . "Jika sudah melakukan pembayaran, mohon abaikan pesan ini. Terima kasih banyak atas kepercayaannya mendampingi ananda belajar bersama Nalar Cendekia! 🎓🙏";
              $linkWaTagihan = wa_link_pesan($b['no_telepon'], $pesanTagihanWa);
            ?>
            <a href="<?= e($linkWaTagihan) ?>" target="_blank" class="btn btn-sm btn-outline-success ms-1" title="Kirim Tagihan via WhatsApp (Resmi &amp; Aman)">
              <i class="bi bi-whatsapp"></i>
            </a>
          <?php else: ?>
            <?php
              $pesanLunasWa = "Halo Ayah/Bunda " . ($b['nama_wali'] ?: 'Wali Murid') . " 👋✨\n"
                  . "Kabar baik dari Bimbel Nalar Cendekia!\n\n"
                  . "Pembayaran bimbingan belajar ananda *" . $b['nama_siswa'] . "* telah berhasil kami terima dan terverifikasi di sistem kami.\n\n"
                  . "🧾 *Bukti Pembayaran Resmi:*\n"
                  . "• Siswa: *" . $b['nama_siswa'] . "*\n"
                  . "• Jumlah: *" . rupiah($b['jumlah_bayar']) . "*\n"
                  . "• Tanggal Bayar: *" . tanggal_id($b['tanggal_bayar']) . "*\n"
                  . "• Status: *LUNAS* ✅\n\n"
                  . "Terima kasih banyak atas dukungannya untuk ananda. Semoga ananda semakin semangat dan berprestasi dalam belajarnya! 🌟📚\n\n"
                  . "Salam hangat,\n*Tim Bimbel Nalar Cendekia*";
              $linkWaLunas = wa_link_pesan($b['no_telepon'], $pesanLunasWa);
            ?>
            <a href="<?= e($linkWaLunas) ?>" target="_blank" class="btn btn-sm btn-outline-success" title="Kirim Konfirmasi Lunas via WhatsApp">
              <i class="bi bi-whatsapp me-1"></i>Kirim Bukti WA
            </a>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php if ($pages > 1): ?>
  <nav class="mt-3" aria-label="Halaman"><ul class="pagination pagination-sm justify-content-center mb-0">
    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="?<?= e($qs(['page' => $page - 1])) ?>">&laquo;</a></li>
    <?php for ($i = 1; $i <= $pages; $i++): ?><li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= e($qs(['page' => $i])) ?>"><?= $i ?></a></li><?php endfor; ?>
    <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>"><a class="page-link" href="?<?= e($qs(['page' => $page + 1])) ?>">&raquo;</a></li>
  </ul></nav>
  <?php endif; ?>
  <?php endif; ?>
</div></div>

<div class="modal fade" id="bayarModal" tabindex="-1" aria-labelledby="bayarJudul" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered"><form method="post" action="<?= e(url('aktivitas/proses.php')) ?>" class="modal-content needs-validation" data-loading novalidate>
    <?= csrf_field() ?><input type="hidden" name="aksi" value="bayar"><input type="hidden" name="id" id="bayarId">
    <input type="hidden" name="kembali_qs" value="<?= e($qs(['page' => $page > 1 ? $page : ''])) ?>">
    <div class="modal-header border-0 pb-0"><h2 class="modal-title h5" id="bayarJudul">Catat pembayaran</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
    <div class="modal-body">
      <p class="mb-3"><b id="bayarNama"></b><br><span class="text-muted small">Tagihan <b id="bayarJumlah"></b>, jatuh tempo <span id="bayarTempo"></span></span></p>
      <div class="mb-3"><label class="form-label fw-semibold small" for="tanggal_bayar">Tanggal bayar</label>
        <input type="date" class="form-control" id="tanggal_bayar" name="tanggal_bayar" max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required></div>
      <div class="mb-3"><label class="form-label fw-semibold small" for="metode">Metode</label>
        <select class="form-select" id="metode" name="metode" required><option value="tunai">Tunai</option><option value="transfer">Transfer</option><option value="qris">QRIS</option></select></div>
      <div class="small" id="bayarInfo"></div>
    </div>
    <div class="modal-footer border-0 pt-0"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-primary">Simpan pembayaran</button></div>
  </form></div>
</div>

<!-- Modal Broadcast Reminder WhatsApp -->
<div class="modal fade" id="modalBroadcastWa" tabindex="-1" aria-labelledby="mbJudul" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow">
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-bold" id="mbJudul">
            <i class="bi bi-whatsapp text-success me-2"></i>Broadcast Reminder Tagihan SPP (WhatsApp)
          </h5>
          <p class="text-muted small mb-0">
            Kirim pengingat santun langsung ke WhatsApp wali murid dengan 1-klik per siswa (aman, personal, anti-blokir).
          </p>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>

      <div class="modal-body small">
        <!-- 1. Pilihan Template Pesan -->
        <div class="p-3 bg-light rounded border mb-3">
          <label class="form-label fw-bold text-dark mb-2">
            <i class="bi bi-chat-quote me-1 text-primary"></i>Pilih Format Template Pesan Pengingat:
          </label>
          <div class="d-flex flex-wrap gap-2 mb-2">
            <div class="form-check form-check-inline">
              <input class="form-check-input" type="radio" name="templateType" id="tplHMin3" value="h3" checked onchange="updateBroadcastLinks()">
              <label class="form-check-label fw-semibold" for="tplHMin3">Template H-3 (Sopan / Pengingat Awal)</label>
            </div>
            <div class="form-check form-check-inline">
              <input class="form-check-input" type="radio" name="templateType" id="tplHariH" value="h0" onchange="updateBroadcastLinks()">
              <label class="form-check-label fw-semibold" for="tplHariH">Template Hari H (Jatuh Tempo Hari Ini)</label>
            </div>
            <div class="form-check form-check-inline">
              <input class="form-check-input" type="radio" name="templateType" id="tplLewat" value="lewat" onchange="updateBroadcastLinks()">
              <label class="form-check-label fw-semibold text-danger" for="tplLewat">Template Lewat Tempo (Teguran Santun)</label>
            </div>
          </div>
          <div class="p-2 bg-white rounded border small text-muted font-monospace" id="previewTemplateText" style="white-space: pre-line; max-height: 90px; overflow-y: auto; font-size: 0.75rem;">
            <!-- Live Preview Template -->
          </div>
        </div>

        <!-- 2. Filter Tab Kategori Siswa -->
        <div class="d-flex justify-content-between align-items-center mb-2">
          <div class="btn-group btn-group-sm" role="group">
            <button type="button" class="btn btn-outline-secondary active btn-filter-bc" data-filter="all">Semua Target (<?= count($reminderRows) ?>)</button>
            <button type="button" class="btn btn-outline-warning text-dark btn-filter-bc" data-filter="h3">Mendekati Tempo (<?= $countHMin3 ?>)</button>
            <button type="button" class="btn btn-outline-danger btn-filter-bc" data-filter="lewat">Sudah Lewat Tempo (<?= $countLewat ?>)</button>
          </div>
          <span class="text-muted small" id="counterTerkirim">0 terkirim</span>
        </div>

        <!-- 3. Tabel Target Broadcast -->
        <div class="table-responsive border rounded" style="max-height: 280px; overflow-y: auto;">
          <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light text-muted sticky-top">
              <tr>
                <th>Siswa &amp; Wali Murid</th>
                <th>Jatuh Tempo</th>
                <th class="text-end">Tagihan Bersih</th>
                <th class="text-end" style="width: 130px;">Aksi Kirim</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($reminderRows as $rr):
                $dueRr = (float) $rr['jumlah_tagihan'] - round((float) $rr['jumlah_tagihan'] * (float) $rr['diskon_persen'] / 100);
                $isLewat = (int)$rr['sisa_hari'] < 0;
                $kategoriBc = $isLewat ? 'lewat' : 'h3';
                $labelTempo = $isLewat ? 'Lewat ' . abs((int)$rr['sisa_hari']) . ' hari' : ((int)$rr['sisa_hari'] === 0 ? 'Hari Ini' : (int)$rr['sisa_hari'] . ' hari lagi');
              ?>
                <tr class="row-bc" data-kategori="<?= $kategoriBc ?>">
                  <td>
                    <div class="fw-bold text-dark"><?= e($rr['nama_siswa']) ?></div>
                    <div class="text-muted" style="font-size: 0.72rem;">
                      Wali: <?= e($rr['nama_wali'] ?: 'Orang Tua') ?> &bull; <?= e($rr['no_telepon']) ?>
                    </div>
                  </td>
                  <td>
                    <div><?= e(tanggal_id($rr['jatuh_tempo'])) ?></div>
                    <span class="badge bg-<?= $isLewat ? 'danger' : ((int)$rr['sisa_hari'] === 0 ? 'warning text-dark' : 'info-subtle text-info') ?>" style="font-size: 0.68rem;">
                      <?= e($labelTempo) ?>
                    </span>
                  </td>
                  <td class="text-end fw-bold text-dark">
                    <?= rupiah($dueRr) ?>
                  </td>
                  <td class="text-end text-nowrap">
                    <a href="#" target="_blank"
                       class="btn btn-xs btn-success py-1 px-2 btn-kirim-wa-item"
                       data-phone="<?= e($rr['no_telepon']) ?>"
                       data-wali="<?= e($rr['nama_wali'] ?: 'Wali Murid') ?>"
                       data-siswa="<?= e($rr['nama_siswa']) ?>"
                       data-tagihan="<?= rupiah($dueRr) ?>"
                       data-tempo="<?= e(tanggal_id($rr['jatuh_tempo'])) ?>"
                       data-periode="<?= e(date('F Y', strtotime($rr['periode']))) ?>"
                       data-lewat="<?= $isLewat ? '1' : '0' ?>"
                       data-sisa="<?= (int)$rr['sisa_hari'] ?>">
                      <i class="bi bi-whatsapp me-1"></i>Kirim WA
                    </a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <!-- 4. Rincian Rekening Resmi Bimbel -->
        <div class="p-2 bg-light rounded mt-3 text-muted" style="font-size: 0.72rem;">
          <div class="fw-bold text-dark mb-1"><i class="bi bi-bank me-1"></i>Rekening Pembayaran Bimbel Resmi:</div>
          <div class="d-flex flex-wrap gap-3">
            <span>• <strong>BCA:</strong> 873-091-2831 a.n Bimbel Nalar Cendekia</span>
            <span>• <strong>Mandiri:</strong> 137-00-1928-111 a.n Nalar Cendekia</span>
            <span>• <strong>BRI:</strong> 0123-01-002345-50-8 a.n Nalar Cendekia</span>
          </div>
        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
      </div>
    </div>
  </div>
</div>

<script>
var bcTemplates = {
  h3: "Halo Ayah/Bunda {wali} 👋✨\nSemoga Ayah/Bunda dan keluarga selalu sehat!\n\nSekadar pengingat santun dari kami, tagihan bimbingan belajar ananda *{siswa}* (periode *{periode}*) sebesar *{tagihan}* akan jatuh tempo pada *{tempo}*.\n\n💳 *Rekening Pembayaran:*\n• BCA: *873-091-2831* a.n Bimbel Nalar Cendekia\n• Mandiri: *137-00-1928-111* a.n Nalar Cendekia\n\nSetelah transfer, mohon kirimkan bukti pembayarannya ke sini ya Ayah/Bunda agar kami verifikasi otomatis 😊\n\n_Jika Ayah/Bunda sudah melakukan pembayaran, mohon abaikan pesan ini ya. Terima kasih banyak!_ 🙏",
  h0: "Halo Ayah/Bunda {wali} 👋✨\nSalam hangat dari Bimbel Nalar Cendekia.\n\nMengingatkan kembali bahwa hari ini (*{tempo}*) merupakan batas jatuh tempo pembayaran bimbingan ananda *{siswa}* (periode *{periode}*) sebesar *{tagihan}*.\n\n💳 *Rekening Pembayaran:*\n• BCA: *873-091-2831* a.n Bimbel Nalar Cendekia\n• Mandiri: *137-00-1928-111* a.n Nalar Cendekia\n\nMohon konfirmasi bukti transfer jika sudah melakukan transaksi ya Ayah/Bunda. Terima kasih atas kerja sama dan dukungannya untuk pendidikan ananda! 📚🎓",
  lewat: "Halo Ayah/Bunda {wali} 👋\nSalam silaturahmi dari Bimbel Nalar Cendekia.\n\nBerdasarkan pencatatan administrasi kami, tagihan bimbingan belajar ananda *{siswa}* periode *{periode}* sebesar *{tagihan}* telah melewati batas jatuh tempo (*{tempo}*).\n\nApakah ananda atau Ayah/Bunda mengalami kendala administrasi? Jika ada hal yang perlu kami bantu, silakan langsung balas pesan ini ya.\n\n💳 *Rekening Pembayaran:*\n• BCA: *873-091-2831* a.n Bimbel Nalar Cendekia\n• Mandiri: *137-00-1928-111* a.n Nalar Cendekia\n\nBila Ayah/Bunda sudah melakukan pembayaran sebelumnya, mohon kirimkan bukti transfernya agar status di sistem kami segera diperbarui menjadi LUNAS.\n\nTerima kasih banyak atas perhatian dan kerja samanya Ayah/Bunda 🙏✨"
};

function updateBroadcastLinks() {
  var rad = document.querySelector('input[name="templateType"]:checked');
  var selectedType = rad ? rad.value : 'h3';
  var previewEl = document.getElementById('previewTemplateText');
  if (previewEl) {
    previewEl.textContent = bcTemplates[selectedType];
  }

  document.querySelectorAll('.btn-kirim-wa-item').forEach(function(btn) {
    var d = btn.dataset;
    var rawText = bcTemplates[selectedType]
      .replace('{wali}', d.wali)
      .replace('{siswa}', d.siswa)
      .replace('{periode}', d.periode)
      .replace('{tagihan}', d.tagihan)
      .replace('{tempo}', d.tempo);

    var cleanPhone = d.phone.replace(/[^0-9]/g, '');
    if (cleanPhone.startsWith('0')) cleanPhone = '62' + cleanPhone.substring(1);

    btn.href = 'https://wa.me/' + cleanPhone + '?text=' + encodeURIComponent(rawText);
  });
}

document.addEventListener('DOMContentLoaded', function () {
  updateBroadcastLinks();

  // Filter Buttons
  document.querySelectorAll('.btn-filter-bc').forEach(function(b) {
    b.addEventListener('click', function() {
      document.querySelectorAll('.btn-filter-bc').forEach(function(el) { el.classList.remove('active'); });
      this.classList.add('active');
      var filter = this.dataset.filter;
      document.querySelectorAll('.row-bc').forEach(function(row) {
        if (filter === 'all' || row.dataset.kategori === filter) {
          row.style.display = '';
        } else {
          row.style.display = 'none';
        }
      });
    });
  });

  // Track Sent Items
  var sentCount = 0;
  document.querySelectorAll('.btn-kirim-wa-item').forEach(function(btn) {
    btn.addEventListener('click', function() {
      this.classList.remove('btn-success');
      this.classList.add('btn-outline-secondary');
      this.innerHTML = '<i class="bi bi-check2 text-success me-1"></i>Terkirim';
      sentCount++;
      var counterEl = document.getElementById('counterTerkirim');
      if (counterEl) counterEl.textContent = sentCount + ' terkirim';
    });
  });
});
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
