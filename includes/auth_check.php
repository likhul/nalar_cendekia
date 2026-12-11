<?php
declare(strict_types=1);

// Wajib di-require paling atas pada setiap halaman internal
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

if (empty($_SESSION['user_id'])) {
    redirect('auth/login.php');
}

if (time() - (int) ($_SESSION['last_activity'] ?? 0) > SESSION_TIMEOUT) {
    force_logout('Sesi berakhir karena tidak ada aktivitas. Silakan masuk kembali.');
}
$_SESSION['last_activity'] = time();

$stmt = db()->prepare('SELECT id, nama, username, role FROM users WHERE id = ? AND aktif = 1');
$stmt->execute([(int) $_SESSION['user_id']]);
$currentUser = $stmt->fetch();
if (!$currentUser) {
    force_logout('Akun tidak ditemukan atau sudah dinonaktifkan.');
}
