<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Logout hanya lewat POST + token CSRF (tombol di navbar)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(empty($_SESSION['user_id']) ? 'auth/login.php' : 'dashboard/index.php');
}
csrf_verify();
force_logout('Anda telah keluar.');
