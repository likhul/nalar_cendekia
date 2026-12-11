<?php
declare(strict_types=1);

// Konfigurasi aplikasi dan koneksi database (PDO)
date_default_timezone_set('Asia/Jakarta');

define('APP_NAME', 'Nalar Cendekia');
define('BASE_URL', '/nalar-cendekia-crm'); // samakan dengan nama folder di htdocs
define('ROOT_PATH', dirname(__DIR__));
define('APP_DEBUG', false);                // jangan aktifkan saat dipakai sebenarnya
define('SESSION_TIMEOUT', 7200);           // detik tanpa aktivitas (2 jam)

define('DB_HOST', 'localhost');
define('DB_NAME', 'nalar_cendekia_crm');
define('DB_USER', 'root');                 // bawaan XAMPP
define('DB_PASS', '');                     // bawaan XAMPP

ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_name('NCCRMSESSID');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

set_exception_handler(function (Throwable $e): void {
    error_log((string) $e);
    http_response_code(500);
    $ajax = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');
    if ($ajax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'message' => 'Terjadi kesalahan pada sistem.']);
    } else {
        echo 'Terjadi kesalahan pada sistem. Silakan coba lagi atau hubungi admin.';
    }
});

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                    PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+07:00'",
                ]
            );
        } catch (PDOException $e) {
            error_log('Koneksi database gagal: ' . $e->getMessage());
            http_response_code(500);
            exit('Koneksi database gagal. Pastikan MySQL di XAMPP berjalan dan database sudah diimpor.');
        }
    }
    return $pdo;
}
