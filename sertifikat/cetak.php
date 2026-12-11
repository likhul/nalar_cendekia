<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/kuis_helper.php';

$pdo = db();
kuis_ensure_tables($pdo);

$kode = trim(input('kode'));
if ($kode === '') {
    http_response_code(400);
    exit('Kode sertifikat tidak valid.');
}

$stmt = $pdo->prepare("
    SELECT s.*, p.nama_siswa, p.jenjang, p.asal_sekolah
    FROM sertifikat s
    JOIN pelanggan p ON p.id = s.pelanggan_id
    WHERE s.kode_sertifikat = ?
    LIMIT 1
");
$stmt->execute([$kode]);
$cert = $stmt->fetch();

if (!$cert) {
    http_response_code(404);
    exit('Sertifikat tidak ditemukan.');
}

// Hak akses: hanya Admin/Staf yang login atau Siswa pemilik sertifikat
$isAdminLogin = !empty($_SESSION['user_id']);
$isOwnerSiswa = !empty($_SESSION['siswa_id']) && (int) $_SESSION['siswa_id'] === (int) $cert['pelanggan_id'];
if (!$isAdminLogin && !$isOwnerSiswa) {
    redirect('sertifikat/verifikasi.php?kode=' . urlencode($kode));
}

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$verifikasiUrl = $scheme . '://' . $host . url('sertifikat/verifikasi.php?kode=' . urlencode($cert['kode_sertifikat']));
$predikat = sertifikat_predikat((float) $cert['nilai']);
$pageTitle = 'Sertifikat — ' . $cert['nama_siswa'] . ' (' . $cert['kode_sertifikat'] . ')';
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/img/favicon.svg')) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    body {
      background: #e2e8f0;
      font-family: 'Plus Jakarta Sans', sans-serif;
      color: #0f172a;
      margin: 0;
      padding: 24px 12px 48px;
    }
    .cert-toolbar {
      max-width: 1050px;
      margin: 0 auto 18px;
    }
    .cert-sheet {
      max-width: 1050px;
      aspect-ratio: 297 / 210;
      margin: 0 auto;
      background: #ffffff;
      position: relative;
      padding: 26px;
      box-shadow: 0 20px 50px rgba(15, 23, 42, 0.18);
      border-radius: 6px;
      overflow: hidden;
    }
    .cert-frame-outer {
      width: 100%;
      height: 100%;
      border: 4px solid #1e3a8a;
      padding: 8px;
      position: relative;
    }
    .cert-frame-inner {
      width: 100%;
      height: 100%;
      border: 1.5px solid #d97706;
      padding: 28px 44px;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      position: relative;
      background:
        radial-gradient(circle at top right, rgba(217, 119, 6, 0.06), transparent 45%),
        radial-gradient(circle at bottom left, rgba(30, 58, 138, 0.06), transparent 45%),
        #ffffff;
    }
    .cert-org {
      font-size: 0.85rem;
      letter-spacing: 0.22em;
      font-weight: 700;
      color: #1e3a8a;
      text-transform: uppercase;
    }
    .cert-title {
      font-family: 'Cinzel', Georgia, serif;
      font-size: clamp(1.9rem, 3.6vw, 2.85rem);
      font-weight: 800;
      letter-spacing: 0.12em;
      color: #0f172a;
      margin: 6px 0 2px;
    }
    .cert-subtitle {
      font-size: 0.82rem;
      letter-spacing: 0.18em;
      text-transform: uppercase;
      color: #b45309;
      font-weight: 700;
    }
    .cert-name {
      font-family: 'Cinzel', Georgia, serif;
      font-size: clamp(1.65rem, 3vw, 2.35rem);
      font-weight: 700;
      color: #1e3a8a;
      border-bottom: 2px solid #d97706;
      display: inline-block;
      padding: 0 28px 6px;
      margin: 8px 0;
    }
    .cert-desc {
      max-width: 720px;
      margin: 0 auto;
      font-size: 0.92rem;
      line-height: 1.65;
      color: #334155;
    }
    .cert-badge-score {
      display: inline-flex;
      align-items: center;
      gap: 14px;
      background: #f8fafc;
      border: 1px solid #cbd5e1;
      border-radius: 999px;
      padding: 6px 20px;
      font-size: 0.84rem;
      margin-top: 12px;
    }
    .cert-footer {
      display: flex;
      justify-content: space-between;
      align-items: flex-end;
      gap: 20px;
      margin-top: 18px;
    }
    .cert-qr-box {
      display: flex;
      align-items: center;
      gap: 12px;
      text-align: left;
    }
    .cert-qr {
      width: 76px;
      height: 76px;
      padding: 4px;
      background: #ffffff;
      border: 1px solid #cbd5e1;
      border-radius: 6px;
    }
    .cert-qr svg {
      width: 100%;
      height: 100%;
      display: block;
    }
    .cert-sign {
      text-align: center;
      min-width: 220px;
    }
    .cert-sign-line {
      border-top: 1.5px solid #1e293b;
      margin-top: 46px;
      padding-top: 6px;
      font-weight: 700;
      font-size: 0.9rem;
    }
    .cert-seal {
      width: 68px;
      height: 68px;
      border-radius: 50%;
      border: 2px dashed #d97706;
      background: linear-gradient(135deg, #fef3c7, #fde68a);
      color: #92400e;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      font-size: 0.62rem;
      font-weight: 800;
      letter-spacing: 0.04em;
      text-transform: uppercase;
      box-shadow: 0 4px 12px rgba(217, 119, 6, 0.22);
    }

    @media print {
      @page { size: A4 landscape; margin: 0; }
      body { background: #ffffff; padding: 0; }
      .cert-toolbar { display: none !important; }
      .cert-sheet {
        max-width: none;
        width: 297mm;
        height: 210mm;
        box-shadow: none;
        border-radius: 0;
        padding: 10mm;
      }
      * {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
      }
    }
  </style>
</head>
<body>

<div class="cert-toolbar d-flex flex-wrap justify-content-between align-items-center gap-2">
  <div class="d-flex align-items-center gap-2">
    <a href="javascript:window.close()" onclick="if(window.history.length>1){window.history.back();return false;}" class="btn btn-sm btn-outline-dark bg-white">
      <i class="bi bi-arrow-left me-1"></i>Kembali
    </a>
    <span class="small text-muted fw-semibold">No. Sertifikat: <code><?= e($cert['kode_sertifikat']) ?></code></span>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= e(url('sertifikat/verifikasi.php?kode=' . urlencode($cert['kode_sertifikat']))) ?>" target="_blank" class="btn btn-sm btn-outline-success bg-white fw-semibold">
      <i class="bi bi-qr-code-scan me-1"></i>Cek Halaman Validasi
    </a>
    <button type="button" onclick="window.print()" class="btn btn-sm btn-primary fw-bold shadow-sm">
      <i class="bi bi-printer-fill me-1"></i>Cetak / Simpan PDF
    </button>
  </div>
</div>

<div class="cert-sheet">
  <div class="cert-frame-outer">
    <div class="cert-frame-inner">

      <!-- HEADER -->
      <div class="text-center">
        <div class="cert-org">Bimbingan Belajar Nalar Cendekia</div>
        <div class="cert-title">SERTIFIKAT KELULUSAN</div>
        <div class="cert-subtitle">Nomor: <?= e($cert['kode_sertifikat']) ?></div>
      </div>

      <!-- BODY -->
      <div class="text-center my-auto py-2">
        <div class="small text-uppercase text-muted fw-semibold" style="letter-spacing: 0.14em;">Diberikan dengan bangga kepada:</div>
        <div class="cert-name"><?= e($cert['nama_siswa']) ?></div>
        <div class="small text-muted mb-2">
          Jenjang <?= e($cert['jenjang']) ?><?= !empty($cert['asal_sekolah']) ? ' &middot; ' . e($cert['asal_sekolah']) : '' ?>
        </div>

        <p class="cert-desc">
          Telah berhasil menyelesaikan dan dinyatakan <strong>LULUS</strong> pada evaluasi kompetensi
          <strong>&ldquo;<?= e($cert['judul_kompetensi']) ?>&rdquo;</strong>
          untuk mata pelajaran <strong><?= e($cert['nama_mapel']) ?></strong>
          yang diselenggarakan oleh Bimbingan Belajar Nalar Cendekia.
        </p>

        <div class="cert-badge-score">
          <span>Nilai Akhir: <strong class="text-primary"><?= number_format((float)$cert['nilai'], 1) ?> / 100</strong></span>
          <span class="text-muted">|</span>
          <span>Predikat: <strong class="text-success"><?= e($predikat) ?></strong></span>
        </div>
      </div>

      <!-- FOOTER -->
      <div class="cert-footer">
        <div class="cert-qr-box">
          <div class="cert-qr" data-qr="<?= e($verifikasiUrl) ?>"></div>
          <div style="font-size: 0.7rem; line-height: 1.45; color: #475569;">
            <div class="fw-bold text-dark"><i class="bi bi-patch-check-fill text-success me-1"></i>Validasi Keaslian</div>
            <div>Pindai QR Code untuk memverifikasi</div>
            <div>keaslian sertifikat secara online.</div>
            <div class="font-monospace text-muted mt-1"><?= e($cert['kode_sertifikat']) ?></div>
          </div>
        </div>

        <div class="cert-seal">
          <i class="bi bi-award-fill fs-5 mb-1"></i>
          <span>Resmi</span>
        </div>

        <div class="cert-sign">
          <div class="small text-muted">Diterbitkan pada <?= e(tanggal_id($cert['diterbitkan_pada'])) ?></div>
          <div class="small fw-semibold text-primary">Direktur Akademik Nalar Cendekia</div>
          <div class="cert-sign-line">Pimpinan Bimbingan Belajar</div>
          <div class="text-muted" style="font-size: 0.72rem;">Nalar Cendekia Education Center</div>
        </div>
      </div>

    </div>
  </div>
</div>

<script src="<?= e(url('assets/js/vendor/qrcode.js')) ?>"></script>
<script src="<?= e(url('assets/js/kartu.js')) ?>"></script>
</body>
</html>
