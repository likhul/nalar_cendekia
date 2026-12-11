<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/form_helpers.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('pengaturan/index.php');
}
csrf_verify();

$pdo = db();
$angka = static fn(string $k, int $min, int $max): ?int => preg_match('/^\d{1,6}$/', input($k)) && (int) input($k) >= $min && (int) input($k) <= $max ? (int) input($k) : null;
$e = [];
$old = $_POST;
unset($old['csrf_token']);
$old = array_map(static fn($v) => is_string($v) ? trim($v) : '', $old);

$set = [];
foreach (['poin_bonus_daftar', 'poin_hadir', 'poin_bayar_tepat_waktu', 'poin_referral'] as $k) {
    if (($n = $angka($k, 0, 1000)) === null) $e[$k] = 'Isi angka 0-1000.'; else $set[$k] = (string) $n;
}
foreach ([['tanggal_jatuh_tempo', 1, 28], ['risiko_hari_tanpa_hadir', 1, 365], ['risiko_telat_bayar', 1, 12], ['risiko_periode_bulan', 1, 12]] as [$k, $min, $max]) {
    if (($n = $angka($k, $min, $max)) === null) $e[$k] = "Isi angka $min-$max."; else $set[$k] = (string) $n;
}
$nama = input('nama_usaha');
if (mb_strlen($nama, 'UTF-8') < 2 || mb_strlen($nama, 'UTF-8') > 100) $e['nama_usaha'] = 'Nama usaha 2-100 karakter.'; else $set['nama_usaha'] = $nama;

// Level: urutan batas poin harus naik, diskon 0-100
$levels = $pdo->query('SELECT id FROM level_member ORDER BY min_poin')->fetchAll(PDO::FETCH_COLUMN);
$levelBaru = [];
$prev = 0;
foreach ($levels as $i => $id) {
    $id = (int) $id;
    $min = $i === 0 ? 0 : $angka('min_' . $id, 1, 99999);
    if ($i > 0 && ($min === null || $min <= $prev)) { $e['min_' . $id] = 'Harus lebih besar dari level sebelumnya.'; $min = $prev + 1; }
    $d = input('diskon_' . $id);
    if (!is_numeric($d) || (float) $d < 0 || (float) $d > 100) { $e['diskon_' . $id] = 'Isi 0-100.'; $d = '0'; }
    $levelBaru[$id] = [$min, round((float) $d, 2)];
    $prev = $min;
}
if ($e) { set_form_state($e, $old); redirect('pengaturan/index.php'); }

try {
    $pdo->beginTransaction();
    $up = $pdo->prepare('UPDATE pengaturan SET nilai = ? WHERE kunci = ?');
    foreach ($set as $k => $v) $up->execute([$v, $k]);
    // Dua tahap agar kunci UNIQUE min_poin tidak bentrok saat batas bergeser
    $pdo->exec('UPDATE level_member SET min_poin = min_poin + 100000 WHERE min_poin > 0');
    $ul = $pdo->prepare('UPDATE level_member SET min_poin = ?, diskon_persen = ? WHERE id = ?');
    foreach ($levelBaru as $id => [$min, $diskon]) $ul->execute([$min, $diskon, $id]);
    $pdo->exec('UPDATE membership m SET m.level_id = (SELECT l.id FROM level_member l WHERE l.min_poin <= m.total_diperoleh ORDER BY l.min_poin DESC LIMIT 1)');
    $pdo->commit();
} catch (PDOException $ex) {
    $pdo->rollBack();
    error_log($ex->getMessage());
    set_flash('danger', 'Pengaturan gagal disimpan. Silakan coba lagi.');
    redirect('pengaturan/index.php');
}
set_flash('success', 'Pengaturan berhasil disimpan dan level member dihitung ulang.');
redirect('pengaturan/index.php');
