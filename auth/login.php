<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if (!empty($_SESSION['user_id'])) {
    redirect('dashboard/index.php');
} elseif (!empty($_SESSION['siswa_id'])) {
    redirect('siswa/index.php');
} elseif (!empty($_SESSION['tentor_id'])) {
    redirect('tentor/portal.php');
}

$error = '';
$username = '';
$keyword = '';
$keywordTentor = '';
$tabReq = input('tab');
$tabAktif = in_array($tabReq, ['tentor', 'siswa'], true) ? $tabReq : 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $tipe = input('tipe') ?: 'admin';
    $tabAktif = $tipe;

    // 1. Login Tentor Pengajar
    if ($tipe === 'tentor') {
        $keywordTentor = trim((string) ($_POST['keyword_tentor'] ?? ''));
        if ($keywordTentor === '') {
            $error = 'Masukkan Kode Tentor (contoh: TTR-001) atau Nomor WhatsApp Anda.';
        } else {
            $cleanTelp = preg_replace('/\D+/', '', $keywordTentor);
            $stmtT = db()->prepare('
                SELECT id, nama, kode_tentor, status
                FROM tentor
                WHERE (kode_tentor = :kode OR no_telepon LIKE :telp)
                  AND status != "nonaktif"
                LIMIT 1
            ');
            $stmtT->execute([
                'kode' => strtoupper($keywordTentor),
                'telp' => '%' . ($cleanTelp ?: $keywordTentor) . '%',
            ]);
            $t = $stmtT->fetch();

            if ($t) {
                session_regenerate_id(true);
                $_SESSION['tentor_id'] = (int) $t['id'];
                $_SESSION['last_activity'] = time();
                redirect('tentor/portal.php');
            } else {
                $error = 'Data tentor tidak ditemukan. Pastikan Kode Tentor atau No. WhatsApp sudah terdaftar dan berstatus aktif.';
            }
        }
    }
    // 2. Login Siswa / Orang Tua
    elseif ($tipe === 'siswa') {
        $keyword = trim((string) ($_POST['keyword'] ?? ''));
        if ($keyword === '') {
            $error = 'Masukkan Nomor Member atau Nomor WhatsApp Anda.';
        } else {
            $cleanTelp = preg_replace('/\D+/', '', $keyword);
            $stmt = db()->prepare('
                SELECT p.id, p.nama_siswa, p.status, m.nomor_member
                FROM pelanggan p
                LEFT JOIN membership m ON m.pelanggan_id = p.id
                WHERE (m.nomor_member = :nomor OR p.no_telepon LIKE :telp)
                  AND p.status = "aktif"
                LIMIT 1
            ');
            $stmt->execute([
                'nomor' => strtoupper($keyword),
                'telp'  => '%' . ($cleanTelp ?: $keyword) . '%',
            ]);
            $s = $stmt->fetch();

            if ($s) {
                session_regenerate_id(true);
                $_SESSION['siswa_id'] = (int) $s['id'];
                $_SESSION['last_activity'] = time();
                redirect('siswa/index.php');
            } else {
                $error = 'Data siswa tidak ditemukan dengan nomor tersebut. Pastikan nomor member atau WhatsApp sesuai.';
            }
        }
    }
    // 3. Login Admin / Staf
    else {
        $username = input('username');
        $password = (string) ($_POST['password'] ?? '');
        $lockUntil = (int) ($_SESSION['login_lock'] ?? 0);

        if ($lockUntil > time()) {
            $error = 'Terlalu banyak percobaan. Coba lagi dalam ' . (int) ceil(($lockUntil - time()) / 60) . ' menit.';
        } elseif ($username === '' || $password === '') {
            $error = 'Username dan password wajib diisi.';
        } else {
            $user = false;
            if (strlen($username) <= 50 && strlen($password) <= 255) {
                $stmt = db()->prepare('SELECT id, password FROM users WHERE username = ? AND aktif = 1 LIMIT 1');
                $stmt->execute([$username]);
                $user = $stmt->fetch();
            }

            if ($user && password_verify($password, $user['password'])) {
                if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                    db()->prepare('UPDATE users SET password = ? WHERE id = ?')
                        ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
                }
                session_regenerate_id(true);
                unset($_SESSION['login_attempts'], $_SESSION['login_lock']);
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['last_activity'] = time();
                redirect('dashboard/index.php');
            }

            $_SESSION['login_attempts'] = (int) ($_SESSION['login_attempts'] ?? 0) + 1;
            if ($_SESSION['login_attempts'] >= 5) {
                $_SESSION['login_lock'] = time() + 300;
                $_SESSION['login_attempts'] = 0;
            }
            $error = 'Username atau password salah.';
        }
    }
}

// Data contoh siswa untuk pengujian cepat
$contohSiswa = db()->query("
    SELECT p.id, p.nama_siswa, p.jenjang, p.no_telepon, m.nomor_member
    FROM pelanggan p
    LEFT JOIN membership m ON m.pelanggan_id = p.id
    WHERE p.status = 'aktif'
    ORDER BY p.id DESC LIMIT 4
")->fetchAll();

// Data contoh tentor untuk pengujian cepat
$contohTentor = db()->query("
    SELECT id, nama, kode_tentor, no_telepon, spesialisasi
    FROM tentor
    WHERE status = 'aktif'
    ORDER BY id ASC LIMIT 4
")->fetchAll();

$flash = get_flash();
$authPage = true;
$pageTitle = 'Masuk — Nalar Cendekia CRM';
require __DIR__ . '/../includes/header.php';
?>
<div class="auth-wrap">
  <div class="auth-card" style="max-width: 440px;">
    <div class="brand justify-content-center mb-3">
      <div class="brand-mark">N</div>
      <div><b>Nalar Cendekia</b><span>Bimbingan Belajar</span></div>
    </div>

    <!-- Tab Pilihan Peran Masuk (Satu Pintu: Admin, Tentor, Siswa) -->
    <ul class="nav nav-pills nav-fill mb-3 bg-body-tertiary p-1 rounded-3 small fw-bold" id="loginTab" role="tablist">
      <li class="nav-item" role="presentation">
        <button class="nav-link py-1 <?= $tabAktif === 'admin' ? 'active' : '' ?>" id="tabAdminBtn" data-bs-toggle="pill" data-bs-target="#tabAdmin" type="button" role="tab">
          <i class="bi bi-shield-lock me-1"></i>Admin
        </button>
      </li>
      <li class="nav-item" role="presentation">
        <button class="nav-link py-1 <?= $tabAktif === 'tentor' ? 'active' : '' ?>" id="tabTentorBtn" data-bs-toggle="pill" data-bs-target="#tabTentor" type="button" role="tab">
          <i class="bi bi-person-workspace me-1"></i>Tentor
        </button>
      </li>
      <li class="nav-item" role="presentation">
        <button class="nav-link py-1 <?= $tabAktif === 'siswa' ? 'active' : '' ?>" id="tabSiswaBtn" data-bs-toggle="pill" data-bs-target="#tabSiswa" type="button" role="tab">
          <i class="bi bi-mortarboard-fill me-1"></i>Siswa
        </button>
      </li>
    </ul>

    <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?> py-2 small mb-3"><?= e($flash['message']) ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
      <div class="alert alert-danger py-2 small mb-3" role="alert"><i class="bi bi-exclamation-triangle me-1"></i><?= e($error) ?></div>
    <?php endif; ?>

    <div class="tab-content" id="loginTabContent">
      <!-- FORM 1: ADMIN & STAF -->
      <div class="tab-pane fade <?= $tabAktif === 'admin' ? 'show active' : '' ?>" id="tabAdmin" role="tabpanel">
        <p class="text-center text-muted small mb-3">Gunakan akun admin atau staf untuk mengelola operasional.</p>
        <form method="post" action="<?= e(url('auth/login.php')) ?>" class="needs-validation" data-loading novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="tipe" value="admin">
          <div class="mb-3">
            <label for="username" class="form-label fw-semibold small">Username</label>
            <input type="text" class="form-control" id="username" name="username" maxlength="50"
                   value="<?= e($username) ?>" autocomplete="username" required <?= $tabAktif === 'admin' ? 'autofocus' : '' ?>>
            <div class="invalid-feedback">Username wajib diisi.</div>
          </div>
          <div class="mb-4">
            <label for="password" class="form-label fw-semibold small">Password</label>
            <input type="password" class="form-control" id="password" name="password" maxlength="255"
                   autocomplete="current-password" required>
            <div class="invalid-feedback">Password wajib diisi.</div>
          </div>
          <button type="submit" class="btn btn-primary w-100 fw-bold py-2">Masuk sebagai Admin</button>
        </form>
      </div>

      <!-- FORM 2: TENTOR PENGAJAR -->
      <div class="tab-pane fade <?= $tabAktif === 'tentor' ? 'show active' : '' ?>" id="tabTentor" role="tabpanel">
        <form method="post" action="<?= e(url('auth/login.php')) ?>" class="needs-validation" data-loading novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="tipe" value="tentor">
          <div class="mb-3">
            <label for="keyword_tentor" class="form-label fw-semibold small">Kode Tentor atau No. WhatsApp</label>
            <input type="text" class="form-control" id="keyword_tentor" name="keyword_tentor"
                   placeholder=""
                   value="<?= e($keywordTentor) ?>" required <?= $tabAktif === 'tentor' ? 'autofocus' : '' ?>>
          </div>
          <button type="submit" class="btn btn-primary w-100 fw-bold py-2">Masuk ke Portal Tentor</button>
        </form>
      </div>

      <!-- FORM 3: SISWA & WALI -->
      <div class="tab-pane fade <?= $tabAktif === 'siswa' ? 'show active' : '' ?>" id="tabSiswa" role="tabpanel">
        <form method="post" action="<?= e(url('auth/login.php')) ?>" class="needs-validation" data-loading novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="tipe" value="siswa">
          <div class="mb-3">
            <label for="keyword" class="form-label fw-semibold small">Nomor Member atau No. WhatsApp</label>
            <input type="text" class="form-control" id="keyword" name="keyword"
                   placeholder=""
                   value="<?= e($keyword) ?>" required <?= $tabAktif === 'siswa' ? 'autofocus' : '' ?>>
          </div>
          <button type="submit" class="btn btn-warning w-100 fw-bold py-2 text-dark">Buka Portal Pelajar</button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
