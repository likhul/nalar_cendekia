<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if (!empty($_SESSION['siswa_id'])) {
    redirect('siswa/index.php');
}

$error = '';
$kataKunci = '';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $kataKunci = trim((string) ($_POST['keyword'] ?? ''));

    if ($kataKunci === '') {
        $error = 'Masukkan Nomor Member atau Nomor WhatsApp Anda.';
    } else {
        // Cari berdasarkan nomor member atau nomor telepon
        $cleanTelp = preg_replace('/\D+/', '', $kataKunci);

        $stmt = $pdo->prepare('
            SELECT p.id, p.nama_siswa, p.status, m.nomor_member
            FROM pelanggan p
            LEFT JOIN membership m ON m.pelanggan_id = p.id
            WHERE (m.nomor_member = :nomor OR p.no_telepon LIKE :telp)
              AND p.status = "aktif"
            LIMIT 1
        ');
        $stmt->execute([
            'nomor' => strtoupper($kataKunci),
            'telp'  => '%' . ($cleanTelp ?: $kataKunci) . '%',
        ]);
        $s = $stmt->fetch();

        if ($s) {
            session_regenerate_id(true);
            $_SESSION['siswa_id'] = (int) $s['id'];
            $_SESSION['last_activity'] = time();
            redirect('siswa/index.php');
        } else {
            $error = 'Data siswa tidak ditemukan dengan nomor tersebut. Pastikan nomor member atau nomor telepon sesuai.';
        }
    }
}

// Ambil beberapa siswa aktif untuk kemudahan demo / pengujian
$contohSiswa = $pdo->query("
    SELECT p.id, p.nama_siswa, p.jenjang, p.no_telepon, m.nomor_member
    FROM pelanggan p
    LEFT JOIN membership m ON m.pelanggan_id = p.id
    WHERE p.status = 'aktif'
    ORDER BY p.id DESC LIMIT 5
")->fetchAll();

$authPage  = true;
$pageTitle = 'Portal Siswa & Orang Tua';
require __DIR__ . '/../includes/header.php';
?>
<div class="auth-wrap">
  <div class="auth-card" style="max-width: 440px;">
    <div class="brand justify-content-center mb-3">
      <div class="brand-mark bg-warning text-dark"><i class="bi bi-mortarboard-fill fs-4"></i></div>
      <div>
        <b class="fs-4">Portal Pelajar</b>
        <span class="small text-muted d-block">Nalar Cendekia Bimbingan Belajar</span>
      </div>
    </div>

    <p class="text-muted small text-center mb-4">
      Pantau kartu member Nalar Poin, jadwal belajar, rekap presensi, nilai akademik, dan status tagihan bimbel secara mandiri.
    </p>

    <?php if ($error !== ''): ?>
      <div class="alert alert-danger py-2 small mb-3"><i class="bi bi-exclamation-triangle me-1"></i><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('siswa/login.php')) ?>" class="needs-validation" novalidate data-loading>
      <?= csrf_field() ?>
      <div class="mb-3">
        <label class="form-label fw-bold small" for="keyword">Nomor Member atau No. WhatsApp <span class="text-danger">*</span></label>
        <div class="input-group">
          <span class="input-group-text"><i class="bi bi-person-badge"></i></span>
          <input type="text" class="form-control" id="keyword" name="keyword"
                 placeholder="Contoh: NC-2026-0001 atau 08123456789"
                 value="<?= e($kataKunci) ?>" required autofocus>
        </div>
        <div class="form-text">Gunakan nomor member yang tertera di kartu atau nomor WhatsApp yang terdaftar.</div>
      </div>

      <button type="submit" class="btn btn-primary w-100 py-2 fw-bold">
        <i class="bi bi-box-arrow-in-right me-1"></i>Masuk ke Portal Siswa
      </button>
    </form>

    <?php if (!empty($contohSiswa)): ?>
      <div class="mt-4 pt-3 border-top">
        <span class="small text-muted d-block mb-2 text-center">Uji Coba Masuk Cepat:</span>
        <div class="d-flex flex-wrap gap-1 justify-content-center">
          <?php foreach ($contohSiswa as $cs): ?>
            <button type="button" class="btn btn-sm btn-outline-secondary small"
                    onclick="document.getElementById('keyword').value = '<?= e($cs['nomor_member'] ?: $cs['no_telepon']) ?>'; document.forms[0].submit();">
              <?= e($cs['nama_siswa']) ?> (<?= e($cs['jenjang']) ?>)
            </button>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <div class="text-center mt-4">
      <a href="<?= e(url('auth/login.php')) ?>" class="text-decoration-none small text-muted">
        <i class="bi bi-shield-lock me-1"></i>Halaman Masuk Admin &amp; Staf
      </a>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
