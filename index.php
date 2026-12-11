<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

if (!empty($_SESSION['user_id'])) {
    redirect('dashboard/index.php');
} elseif (!empty($_SESSION['siswa_id'])) {
    redirect('siswa/index.php');
} else {
    redirect('auth/login.php');
}
