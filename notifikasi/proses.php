<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/notifikasi.php';

$aksi = input('aksi');
$key  = trim(input('key'));
$userId = (int) ($_SESSION['user_id'] ?? 0);

if ($aksi === 'tandai_semua' && $userId > 0) {
    tandai_semua_notifikasi_dibaca($userId);
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'))) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'unread' => 0]);
        exit;
    }
    flash('success', 'Seluruh notifikasi telah ditandai sudah dibuka/ditangani.');
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    if ($ref && str_contains($ref, BASE_URL)) {
        header('Location: ' . $ref);
        exit;
    }
    redirect('dashboard/index.php');
}

if ($aksi === 'tandai_satu' && $key !== '' && $userId > 0) {
    tandai_notifikasi_dibaca($userId, $key);
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'))) {
        $notifs = ambil_notifikasi();
        $unread = count(array_filter($notifs, fn($n) => empty($n['is_read'])));
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'unread' => $unread]);
        exit;
    }
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    if ($ref && str_contains($ref, BASE_URL)) {
        header('Location: ' . $ref);
        exit;
    }
    redirect('dashboard/index.php');
}

redirect('dashboard/index.php');
