<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/kuis_helper.php';

$pdo = db();
kuis_ensure_tables($pdo);

$kode = trim(input('kode'));
$cert = null;

if ($kode !== '') {
    $stmt = $pdo->prepare("
        SELECT s.*, p.nama_siswa, p.jenjang, p.asal_sekolah
        FROM sertifikat s
        JOIN pelanggan p ON p.id = s.pelanggan_id
        WHERE s.kode_sertifikat = ?
        LIMIT 1
    ");
    $stmt->execute([$kode]);
    $cert = $stmt->fetch() ?: null;
}

$pageTitle = 'Verifikasi Keaslian Sertifikat';
?>
<!doctype html>
<html lang="id" data-bs-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
  <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/img/favicon.svg')) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    body {
      background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%);
      font-family: 'Plus Jakarta Sans', sans-serif;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 24px 12px;
    }
    .verify-card {
      max-width: 560px;
      width: 100%;
      border-radius: 18px;
      overflow: hidden;
    }
  </style>
</head>
<body>

<div class="card verify-card border-0 shadow-lg">
  <div class="bg-primary text-white p-4 text-center">
    <div class="small text-uppercase fw-semibold opacity-75" style="letter-spacing: 0.12em;">Bimbingan Belajar Nalar Cendekia</div>
    <h1 class="h5 fw-bold mb-1 mt-1"><i class="bi bi-patch-check-fill me-2"></i>Verifikasi Sertifikat Digital</h1>
    <p class="small mb-0 opacity-75">Cek keaslian sertifikat kelulusan resmi secara daring.</p>
  </div>

  <div class="card-body p-4">
    <form method="get" class="input-group input-group-sm mb-4">
      <span class="input-group-text bg-light"><i class="bi bi-qr-code"></i></span>
      <input type="text" class="form-control" name="kode" value="<?= e($kode) ?>" placeholder="Masukkan nomor sertifikat (misal: NC-CERT-202612-0001)" required>
      <button type="submit" class="btn btn-primary fw-semibold px-3">Verifikasi</button>
    </form>

    <?php if ($kode === ''): ?>
      <div class="text-center text-muted small py-3">
        <i class="bi bi-shield-check fs-1 text-primary d-block mb-2"></i>
        Masukkan nomor sertifikat pada kolom di atas atau pindai QR Code yang tertera pada lembar sertifikat.
      </div>
    <?php elseif ($cert): ?>
      <div class="alert alert-success border-0 d-flex align-items-center gap-3 mb-4" style="border-radius: 12px;">
        <i class="bi bi-check-circle-fill fs-2 text-success flex-shrink-0"></i>
        <div>
          <div class="fw-bold">SERTIFIKAT TERVERIFIKASI ASLI</div>
          <div class="small">Sertifikat ini sah dan tercatat resmi dalam sistem akademik Bimbingan Belajar Nalar Cendekia.</div>
        </div>
      </div>

      <table class="table table-sm small mb-3">
        <tbody>
          <tr>
            <th class="text-muted py-2" style="width: 40%;">Nomor Sertifikat</th>
            <td class="fw-bold font-monospace py-2"><?= e($cert['kode_sertifikat']) ?></td>
          </tr>
          <tr>
            <th class="text-muted py-2">Nama Penerima</th>
            <td class="fw-bold text-primary py-2"><?= e($cert['nama_siswa']) ?></td>
          </tr>
          <tr>
            <th class="text-muted py-2">Jenjang / Sekolah</th>
            <td class="py-2"><?= e($cert['jenjang']) ?><?= !empty($cert['asal_sekolah']) ? ' &mdash; ' . e($cert['asal_sekolah']) : '' ?></td>
          </tr>
          <tr>
            <th class="text-muted py-2">Kompetensi / Kuis</th>
            <td class="fw-semibold py-2"><?= e($cert['judul_kompetensi']) ?></td>
          </tr>
          <tr>
            <th class="text-muted py-2">Mata Pelajaran</th>
            <td class="py-2"><?= e($cert['nama_mapel']) ?></td>
          </tr>
          <tr>
            <th class="text-muted py-2">Nilai &amp; Predikat</th>
            <td class="py-2">
              <span class="badge bg-success me-1"><?= number_format((float)$cert['nilai'], 1) ?> / 100</span>
              <span class="fw-semibold"><?= e(sertifikat_predikat((float)$cert['nilai'])) ?></span>
            </td>
          </tr>
          <tr>
            <th class="text-muted py-2">Tanggal Terbit</th>
            <td class="py-2"><?= e(tanggal_id($cert['diterbitkan_pada'])) ?></td>
          </tr>
        </tbody>
      </table>
    <?php else: ?>
      <div class="alert alert-danger border-0 d-flex align-items-center gap-3 mb-0" style="border-radius: 12px;">
        <i class="bi bi-x-octagon-fill fs-2 text-danger flex-shrink-0"></i>
        <div>
          <div class="fw-bold">SERTIFIKAT TIDAK DITEMUKAN</div>
          <div class="small">Nomor sertifikat <code><?= e($kode) ?></code> tidak terdaftar di database kami. Mohon periksa kembali penulisan nomor sertifikat.</div>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <div class="card-footer bg-light text-center py-2">
    <a href="<?= e(url('index.php')) ?>" class="small text-decoration-none text-muted">
      <i class="bi bi-house me-1"></i>Kembali ke Beranda Nalar Cendekia
    </a>
  </div>
</div>

</body>
</html>
