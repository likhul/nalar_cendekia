<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = db();

if (!empty($_SESSION['tentor_id'])) {
    redirect('tentor/portal.php');
}

$error = '';
$keyword = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $keyword = trim((string) ($_POST['keyword'] ?? ''));

    if ($keyword === '') {
        $error = 'Masukkan Kode Tentor (contoh: TTR-001) atau Nomor WhatsApp Anda.';
    } else {
        $cleanTelp = preg_replace('/\D+/', '', $keyword);
        $stmtT = $pdo->prepare('
            SELECT id, nama, kode_tentor, status
            FROM tentor
            WHERE (kode_tentor = :kode OR no_telepon LIKE :telp)
              AND status != "nonaktif"
            LIMIT 1
        ');
        $stmtT->execute([
            'kode' => strtoupper($keyword),
            'telp' => '%' . ($cleanTelp ?: $keyword) . '%',
        ]);
        $t = $stmtT->fetch();

        if ($t) {
            session_regenerate_id(true);
            $_SESSION['tentor_id'] = (int) $t['id'];
            $_SESSION['last_activity'] = time();
            redirect('tentor/portal.php');
        } else {
            $error = 'Data tentor tidak ditemukan. Pastikan Kode Tentor atau No. WhatsApp sudah benar.';
        }
    }
}

// Data contoh tentor untuk pengujian
$contohTentor = $pdo->query("
    SELECT id, nama, kode_tentor, no_telepon, spesialisasi
    FROM tentor
    WHERE status = 'aktif'
    ORDER BY id ASC LIMIT 4
")->fetchAll();

$flash = get_flash();
?>
<!doctype html>
<html lang="id" data-bs-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no, maximum-scale=1">
  <title>Masuk Portal Tentor — Nalar Cendekia CRM</title>
  <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/img/favicon.svg')) ?>">
  <script>
    (function () {
      var t = null;
      try { t = localStorage.getItem('nc-theme'); } catch (e) {}
      if (!t) { t = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'; }
      document.documentElement.setAttribute('data-bs-theme', t);
    })();
  </script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(url('assets/css/components.css')) ?>">
</head>
<body class="auth-page">

<div class="auth-wrap">
  <div class="auth-card" style="max-width: 420px;">
    <div class="brand justify-content-center mb-3">
      <div class="brand-mark">N</div>
      <div><b>Nalar Cendekia</b><span>Portal Tentor &amp; Pengajar</span></div>
    </div>

  <?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?> py-2 small mb-3">
      <?= e($flash['message']) ?>
    </div>
  <?php endif; ?>

  <?php if ($error !== ''): ?>
    <div class="alert alert-danger py-2 small mb-3" role="alert">
      <i class="bi bi-exclamation-triangle me-1"></i><?= e($error) ?>
    </div>
  <?php endif; ?>

  <form method="post" action="<?= e(url('tentor/login.php')) ?>">
    <?= csrf_field() ?>
    <div class="mb-3">
      <label for="keyword" class="form-label fw-bold small text-dark">Kode Tentor atau No. WhatsApp</label>
      <input type="text" class="form-control py-2" id="keyword" name="keyword"
             placeholder="Contoh: TTR-001 atau 081234567801"
             value="<?= e($keyword) ?>" required autofocus>
      <div class="form-text" style="font-size: 0.75rem;">
        Masukkan Kode Tentor (NIP) atau nomor HP WhatsApp yang didaftarkan.
      </div>
    </div>

    <button type="submit" class="btn btn-primary w-100 fw-bold py-2 shadow-sm mb-3">
      <i class="bi bi-box-arrow-in-right me-1"></i>Masuk ke Dashboard Mengajar
    </button>
  </form>

  <?php if (!empty($contohTentor)): ?>
    <div class="pt-3 border-top">
      <span class="small text-muted d-block mb-2 text-center" style="font-size: 0.75rem;">Uji Coba Cepat Akun Tentor:</span>
      <div class="d-flex flex-wrap gap-1 justify-content-center">
        <?php foreach ($contohTentor as $ct): ?>
          <button type="button" class="btn btn-sm btn-outline-secondary py-1 px-2" style="font-size: 0.72rem;"
                  onclick="document.getElementById('keyword').value = '<?= e($ct['kode_tentor']) ?>'; document.forms[0].submit();">
            <?= e($ct['nama']) ?> (<?= e($ct['kode_tentor']) ?>)
          </button>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

  <div class="text-center mt-4 pt-2">
    <a href="<?= e(url('auth/login.php')) ?>" class="text-decoration-none small text-muted">
      <i class="bi bi-arrow-left me-1"></i>Kembali ke Halaman Login Utama
    </a>
  </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
