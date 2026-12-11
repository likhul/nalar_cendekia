<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/kuis_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('kuis/index.php');
}
csrf_verify();
require_admin();

$pdo  = db();
kuis_ensure_tables($pdo);

$aksi = input('aksi');
$uid  = (int) ($currentUser['id'] ?? 0);

/* ── 1. TAMBAH KUIS BARU ── */
if ($aksi === 'tambah_kuis') {
    $judul      = trim(input('judul'));
    $deskripsi  = trim(input('deskripsi')) ?: null;
    $jenjangId  = (int) input('jenjang_id');
    $mapelId    = (int) input('mata_pelajaran_id');
    $durasi     = max(1, min(180, (int) input('durasi_menit', '15')));
    $nilaiLulus = max(1, min(100, (int) input('nilai_lulus', '75')));

    if ($judul === '' || $jenjangId <= 0 || $mapelId <= 0) {
        set_flash('danger', 'Judul kuis, jenjang, dan mata pelajaran wajib diisi.');
        redirect('kuis/index.php');
    }

    $stmt = $pdo->prepare("
        INSERT INTO kuis (judul, deskripsi, jenjang_id, mata_pelajaran_id, durasi_menit, nilai_lulus, aktif, dibuat_oleh)
        VALUES (?, ?, ?, ?, ?, ?, 1, ?)
    ");
    $stmt->execute([$judul, $deskripsi, $jenjangId, $mapelId, $durasi, $nilaiLulus, $uid ?: null]);
    $newId = (int) $pdo->lastInsertId();

    set_flash('success', 'Kuis "' . $judul . '" berhasil dibuat. Silakan tambahkan soal pilihan ganda.');
    redirect('kuis/soal.php?id=' . $newId);
}

/* ── 2. TOGGLE AKTIF KUIS ── */
if ($aksi === 'toggle_aktif') {
    $id = (int) input('id');
    if ($id > 0) {
        $pdo->prepare("UPDATE kuis SET aktif = IF(aktif = 1, 0, 1) WHERE id = ?")->execute([$id]);
        set_flash('success', 'Status aktif kuis berhasil diperbarui.');
    }
    redirect('kuis/index.php');
}

/* ── 3. HAPUS KUIS ── */
if ($aksi === 'hapus_kuis') {
    $id = (int) input('id');
    if ($id > 0) {
        $pdo->prepare("DELETE FROM kuis WHERE id = ?")->execute([$id]);
        set_flash('success', 'Kuis berhasil dihapus.');
    }
    redirect('kuis/index.php');
}

/* ── 4. TAMBAH SOAL ── */
if ($aksi === 'tambah_soal') {
    $kuisId     = (int) input('kuis_id');
    $pertanyaan = trim(input('pertanyaan'));
    $opsiA      = trim(input('opsi_a'));
    $opsiB      = trim(input('opsi_b'));
    $opsiC      = trim(input('opsi_c'));
    $opsiD      = trim(input('opsi_d'));
    $kunci      = strtoupper(trim(input('jawaban_benar')));
    $pembahasan = trim(input('pembahasan')) ?: null;

    if ($kuisId <= 0 || $pertanyaan === '' || $opsiA === '' || $opsiB === '' || $opsiC === '' || $opsiD === '' || !in_array($kunci, ['A', 'B', 'C', 'D'], true)) {
        set_flash('danger', 'Seluruh kolom pertanyaan, opsi A–D, dan kunci jawaban wajib diisi.');
        redirect('kuis/soal.php?id=' . $kuisId);
    }

    $stmtUrut = $pdo->prepare("SELECT COALESCE(MAX(urutan), 0) + 1 FROM kuis_soal WHERE kuis_id = ?");
    $stmtUrut->execute([$kuisId]);
    $urutan = (int) $stmtUrut->fetchColumn();

    $stmt = $pdo->prepare("
        INSERT INTO kuis_soal (kuis_id, pertanyaan, opsi_a, opsi_b, opsi_c, opsi_d, jawaban_benar, pembahasan, urutan)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$kuisId, $pertanyaan, $opsiA, $opsiB, $opsiC, $opsiD, $kunci, $pembahasan, $urutan]);

    set_flash('success', 'Soal #' . $urutan . ' berhasil ditambahkan.');
    redirect('kuis/soal.php?id=' . $kuisId);
}

/* ── 5. HAPUS SOAL ── */
if ($aksi === 'hapus_soal') {
    $soalId = (int) input('soal_id');
    $kuisId = (int) input('kuis_id');
    if ($soalId > 0) {
        $pdo->prepare("DELETE FROM kuis_soal WHERE id = ?")->execute([$soalId]);
        set_flash('success', 'Soal berhasil dihapus.');
    }
    redirect('kuis/soal.php?id=' . $kuisId);
}

redirect('kuis/index.php');
