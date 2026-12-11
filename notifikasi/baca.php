<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/notifikasi.php';

$key = trim(input('key'));
$to  = trim(input('to'));
$userId = (int) ($_SESSION['user_id'] ?? 0);

if ($key !== '' && $userId > 0) {
    tandai_notifikasi_dibaca($userId, $key);
}

// Redirect ke URL tujuan yang aman
if ($to !== '' && (str_starts_with($to, 'http://') || str_starts_with($to, 'https://'))) {
    // Validasi agar hanya redirect ke host yang sama
    $targetHost = parse_url($to, PHP_URL_HOST);
    $currentHost = $_SERVER['HTTP_HOST'] ?? '';
    if ($targetHost === $currentHost || empty($targetHost)) {
        header('Location: ' . $to);
        exit;
    }
} elseif ($to !== '') {
    redirect($to);
}

redirect('dashboard/index.php');
