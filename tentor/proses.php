<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

$pdo = db();
$aksi = input('aksi');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    flash('error', 'Metode permintaan tidak valid.');
    redirect('tentor/index.php');
}

csrf_verify();

// ------------------------------------------------------------
// 1. TAMBAH TENTOR
// ------------------------------------------------------------
if ($aksi === 'tambah') {
    $nama         = trim(input('nama'));
    $gelar        = trim(input('gelar'));
    $noTelepon    = trim(input('no_telepon'));
    $email        = trim(input('email'));
    $spesialisasi = trim(input('spesialisasi'));
    $tarifPerSesi = (int) input('tarif_per_sesi');
    $status       = input('status') ?: 'aktif';
    $catatan      = trim(input('catatan'));
    $mapelIds     = $_POST['mapel_ids'] ?? [];

    if ($nama === '' || $noTelepon === '') {
        flash('error', 'Nama tentor dan nomor telepon/WhatsApp wajib diisi.');
        redirect('tentor/index.php');
    }

    if ($tarifPerSesi <= 0) {
        $tarifPerSesi = 60000;
    }

    // Generate kode tentor otomatis jika kosong (TTR-001 dst)
    $stmtCek = $pdo->query("SELECT MAX(id) FROM tentor");
    $nextId  = ((int) $stmtCek->fetchColumn()) + 1;
    $kodeTentor = 'TTR-' . str_pad((string)$nextId, 3, '0', STR_PAD_LEFT);

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            INSERT INTO tentor (kode_tentor, nama, gelar, no_telepon, email, spesialisasi, tarif_per_sesi, status, catatan)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $kodeTentor,
            $nama,
            $gelar ?: null,
            $noTelepon,
            $email ?: null,
            $spesialisasi ?: null,
            $tarifPerSesi,
            in_array($status, ['aktif', 'cuti', 'nonaktif'], true) ? $status : 'aktif',
            $catatan ?: null,
        ]);

        $tentorId = (int) $pdo->lastInsertId();

        // Simpan relasi mapel yang diampu
        if (!empty($mapelIds) && is_array($mapelIds)) {
            $stmtMapel = $pdo->prepare("INSERT IGNORE INTO tentor_mapel (tentor_id, mata_pelajaran_id) VALUES (?, ?)");
            foreach ($mapelIds as $mId) {
                $mIdInt = (int) $mId;
                if ($mIdInt > 0) {
                    $stmtMapel->execute([$tentorId, $mIdInt]);
                }
            }
        }

        $pdo->commit();
        flash('success', "Data tentor {$nama} ({$kodeTentor}) berhasil ditambahkan.");
        redirect('tentor/detail.php?id=' . $tentorId);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash('error', 'Gagal menyimpan tentor: ' . $e->getMessage());
        redirect('tentor/index.php');
    }
}

// ------------------------------------------------------------
// 2. EDIT TENTOR
// ------------------------------------------------------------
if ($aksi === 'edit') {
    $id           = (int) input('id');
    $nama         = trim(input('nama'));
    $gelar        = trim(input('gelar'));
    $noTelepon    = trim(input('no_telepon'));
    $email        = trim(input('email'));
    $spesialisasi = trim(input('spesialisasi'));
    $tarifPerSesi = (int) input('tarif_per_sesi');
    $status       = input('status') ?: 'aktif';
    $catatan      = trim(input('catatan'));
    $mapelIds     = $_POST['mapel_ids'] ?? [];

    if ($id <= 0 || $nama === '' || $noTelepon === '') {
        flash('error', 'Data tidak lengkap. Nama dan nomor telepon wajib diisi.');
        redirect('tentor/index.php');
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            UPDATE tentor
            SET nama = ?, gelar = ?, no_telepon = ?, email = ?, spesialisasi = ?, tarif_per_sesi = ?, status = ?, catatan = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $nama,
            $gelar ?: null,
            $noTelepon,
            $email ?: null,
            $spesialisasi ?: null,
            $tarifPerSesi > 0 ? $tarifPerSesi : 60000,
            in_array($status, ['aktif', 'cuti', 'nonaktif'], true) ? $status : 'aktif',
            $catatan ?: null,
            $id,
        ]);

        // Sync string nama di tabel kelas jika kelas terhubung ke tentor_id ini
        $namaLengkap = $nama . ($gelar ? ', ' . $gelar : '');
        $pdo->prepare("UPDATE kelas SET tentor = ? WHERE tentor_id = ?")->execute([$namaLengkap, $id]);

        // Sync relasi tentor_mapel
        $pdo->prepare("DELETE FROM tentor_mapel WHERE tentor_id = ?")->execute([$id]);
        if (!empty($mapelIds) && is_array($mapelIds)) {
            $stmtMapel = $pdo->prepare("INSERT IGNORE INTO tentor_mapel (tentor_id, mata_pelajaran_id) VALUES (?, ?)");
            foreach ($mapelIds as $mId) {
                $mIdInt = (int) $mId;
                if ($mIdInt > 0) {
                    $stmtMapel->execute([$id, $mIdInt]);
                }
            }
        }

        $pdo->commit();
        flash('success', "Data tentor {$nama} berhasil diperbarui.");
        redirect('tentor/detail.php?id=' . $id);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash('error', 'Gagal memperbarui tentor: ' . $e->getMessage());
        redirect('tentor/index.php');
    }
}

// ------------------------------------------------------------
// 3. HAPUS TENTOR
// ------------------------------------------------------------
if ($aksi === 'hapus') {
    $id = (int) input('id');
    if ($id <= 0) {
        flash('error', 'ID tentor tidak valid.');
        redirect('tentor/index.php');
    }

    try {
        $pdo->beginTransaction();

        // Lepas relasi di kelas
        $pdo->prepare("UPDATE kelas SET tentor_id = NULL WHERE tentor_id = ?")->execute([$id]);

        // Hapus tentor (relasi tentor_mapel cascade otomatis)
        $stmt = $pdo->prepare("DELETE FROM tentor WHERE id = ?");
        $stmt->execute([$id]);

        $pdo->commit();
        flash('success', 'Data tentor berhasil dihapus.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash('error', 'Gagal menghapus tentor: ' . $e->getMessage());
    }
    redirect('tentor/index.php');
}

flash('error', 'Aksi tidak dikenal.');
redirect('tentor/index.php');
