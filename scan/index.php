<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/poin_functions.php';

// Endpoint pencarian (AJAX): scan/index.php?cari=NC-2026-0001 atau no telepon
if (isset($_GET['cari'])) {
    $raw   = trim((string) $_GET['cari']);
    $nomor = strtoupper($raw);

    // 1. Ekstrak kode member jika terselip dalam teks panjang/URL
    if (preg_match('/NC-\d{4}-\d{4}/i', $raw, $matches)) {
        $nomor = strtoupper($matches[0]);
    }

    // 2. Query ke database: cari berdasarkan nomor member ATAU nomor telepon
    $cleanTelp = preg_replace('/\D+/', '', $raw);
    $params = ['nomor' => $nomor];
    $whereTelp = '';
    if (strlen($cleanTelp) >= 4) {
        $whereTelp = ' OR p.no_telepon LIKE :telp';
        $params['telp'] = '%' . $cleanTelp;
    }

    $stmt = db()->prepare("
        SELECT m.id AS member_id, m.nomor_member, m.saldo_poin, m.status AS member_status,
               p.id AS pelanggan_id, p.nama_siswa, p.jenjang, p.status AS siswa_status, l.nama_level
        FROM membership m
        JOIN pelanggan p ON p.id = m.pelanggan_id
        JOIN level_member l ON l.id = m.level_id
        WHERE m.nomor_member = :nomor $whereTelp
        LIMIT 1
    ");
    $stmt->execute($params);
    $m = $stmt->fetch();

    if (!$m) {
        json_response(['ok' => false, 'message' => 'Kartu/Nomor member "' . $raw . '" tidak ditemukan.'], 404);
    }
    $stmt = db()->prepare('SELECT status FROM presensi WHERE pelanggan_id = ? AND tanggal = CURDATE()');
    $stmt->execute([$m['pelanggan_id']]);
    $presensi = $stmt->fetchColumn();
    $stmt = db()->prepare("SELECT status, jatuh_tempo FROM pembayaran WHERE pelanggan_id = ? AND periode = DATE_FORMAT(CURDATE(), '%Y-%m-01')");
    $stmt->execute([$m['pelanggan_id']]);
    $bayar = $stmt->fetch();
    json_response(['ok' => true, 'member' => [
        'pelanggan_id' => (int) $m['pelanggan_id'], 'nomor' => $m['nomor_member'], 'nama' => $m['nama_siswa'], 'jenjang' => $m['jenjang'],
        'level' => $m['nama_level'], 'saldo' => (int) $m['saldo_poin'], 'status_member' => $m['member_status'], 'status_siswa' => $m['siswa_status'],
        'presensi_hari_ini' => $presensi ?: null,
        'pembayaran' => $bayar ? ($bayar['status'] === 'lunas' ? 'Lunas' : ($bayar['jatuh_tempo'] < date('Y-m-d') ? 'Lewat tempo' : 'Belum bayar')) : 'Belum ada tagihan',
        'poin_hadir' => pengaturan_int('poin_hadir', 1),
    ]]);
}

$pageTitle = 'Scan Kartu Member';
$activeMenu = 'scan';
$extraCss = ['assets/css/scan.css'];
$extraJs = ['assets/js/vendor/jsQR.js', 'assets/js/scan.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head mb-3">
  <h1 class="h4 fw-bold mb-1">Scan QR Presensi &amp; Member</h1>
  <p class="small text-muted mb-0">Pindai QR Code pada kartu fisik atau ketik nomor member untuk presensi instan.</p>
</div>
<div class="row g-3">
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <h2 class="h5">Kamera</h2>
    <div class="scan-box" id="scanBox" hidden><video id="video" playsinline muted></video><div class="scan-frame"></div></div>
    <canvas id="scanCanvas" hidden></canvas>
    <div class="alert alert-secondary small" id="kameraInfo">Kamera belum aktif. Browser meminta izin saat tombol ditekan. Kamera hanya berjalan di localhost atau HTTPS.</div>
    <div class="d-flex gap-2 mb-4">
      <button class="btn btn-primary" id="btnKamera" type="button"><i class="bi bi-camera-video me-1"></i>Mulai kamera</button>
      <button class="btn btn-outline-secondary" id="btnStop" type="button" hidden>Hentikan</button>
    </div>
    <h2 class="h5">Atau ketik nomor member / HP</h2>
    <form id="formManual" class="d-flex gap-2 mb-3" autocomplete="off">
      <input type="text" class="form-control" id="nomorManual" placeholder="NC-2026-0001 atau 08xxx" maxlength="25" aria-label="Nomor member atau telepon" required>
      <button class="btn btn-outline-primary" type="submit">Cari</button>
    </form>
    <div class="form-check form-switch small">
      <input class="form-check-input" type="checkbox" role="switch" id="autoHadir" checked>
      <label class="form-check-label fw-semibold" for="autoHadir">Otomatis catat hadir saat scan berhasil</label>
    </div>
  </div></div></div>
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <h2 class="h5">Hasil</h2>
    <div id="hasil"><div class="empty-state"><i class="bi bi-qr-code-scan"></i>Belum ada kartu yang dipindai.</div></div>
  </div></div></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
