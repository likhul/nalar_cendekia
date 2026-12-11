<?php
declare(strict_types=1);

// Fungsi umum yang dipakai seluruh halaman

function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

function is_ajax(): bool
{
    return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
}

function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function abort(int $code, string $message): void
{
    if (is_ajax()) {
        json_response(['ok' => false, 'message' => $message], $code);
    }
    http_response_code($code);
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>' . $code . '</title>'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"></head>'
        . '<body class="d-flex align-items-center justify-content-center vh-100"><div class="text-center">'
        . '<h1 class="display-4">' . $code . '</h1><p class="lead">' . e($message) . '</p>'
        . '<a class="btn btn-primary" href="' . e(url('dashboard/index.php')) . '">Kembali ke Dashboard</a></div></body></html>';
    exit;
}

/* ---------- CSRF ---------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    $sent = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        abort(419, 'Sesi formulir tidak valid atau kedaluwarsa. Muat ulang halaman lalu coba lagi.');
    }
}

/* ---------- Flash message ---------- */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function has_flash(string $type = ''): bool
{
    if (!isset($_SESSION['flash'])) {
        return false;
    }
    if ($type !== '') {
        return ($_SESSION['flash']['type'] ?? '') === $type;
    }
    return true;
}

function flash(string $type = '', string $message = ''): mixed
{
    if ($type !== '' && $message !== '') {
        set_flash($type, $message);
        return null;
    }
    if ($type !== '') {
        $f = $_SESSION['flash'] ?? null;
        if ($f && $f['type'] === $type) {
            unset($_SESSION['flash']);
            return $f['message'];
        }
        return null;
    }
    return get_flash();
}

/* ---------- Input ---------- */
function input(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

/* ---------- Autentikasi dan hak akses ---------- */
function force_logout(string $message = ''): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], (bool) $p['secure'], (bool) $p['httponly']);
    }
    session_destroy();
    session_start();
    session_regenerate_id(true);
    if ($message !== '') {
        set_flash('warning', $message);
    }
    redirect('auth/login.php');
}

function is_admin(): bool
{
    return ($GLOBALS['currentUser']['role'] ?? '') === 'admin';
}

function require_admin(): void
{
    if (!is_admin()) {
        abort(403, 'Anda tidak memiliki hak akses ke halaman ini.');
    }
}

/* ---------- Pengaturan sistem (tabel pengaturan) ---------- */
function pengaturan(string $kunci, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = db()->query('SELECT kunci, nilai FROM pengaturan')->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    return $cache[$kunci] ?? $default;
}

function pengaturan_int(string $kunci, int $default = 0): int
{
    return (int) pengaturan($kunci, (string) $default);
}

/* ---------- Format ---------- */
function rupiah($angka): string
{
    return 'Rp' . number_format((float) $angka, 0, ',', '.');
}

function tanggal_id(?string $tanggal, bool $denganJam = false): string
{
    if (!$tanggal) {
        return '-';
    }
    $bulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $t = strtotime($tanggal);
    if ($t === false) {
        return '-';
    }
    $s = date('j', $t) . ' ' . $bulan[(int) date('n', $t)] . ' ' . date('Y', $t);
    return $denganJam ? $s . ', ' . date('H:i', $t) : $s;
}

/**
 * Tautan resmi WhatsApp Click-to-Chat (100% legal, aman dari blokir karena dikirim langsung oleh admin).
 */
function wa_link_pesan(?string $telepon, string $pesan = ''): string
{
    if (!$telepon) return '#';
    $d = preg_replace('/\D+/', '', $telepon);
    if (str_starts_with($d, '08')) {
        $d = '628' . substr($d, 2);
    } elseif (str_starts_with($d, '8')) {
        $d = '628' . substr($d, 1);
    }
    return 'https://wa.me/' . $d . ($pesan !== '' ? '?text=' . rawurlencode($pesan) : '');
}
