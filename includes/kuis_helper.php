<?php
declare(strict_types=1);

/**
 * Helper Sistem Kuis Interaktif & Sertifikat Kelulusan Otomatis
 * Nalar Cendekia CRM
 */

function kuis_ensure_tables(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `kuis` (
                `id`                INT UNSIGNED      NOT NULL AUTO_INCREMENT,
                `judul`             VARCHAR(150)      NOT NULL,
                `deskripsi`         TEXT              NULL,
                `jenjang_id`        TINYINT UNSIGNED  NOT NULL,
                `mata_pelajaran_id` SMALLINT UNSIGNED NOT NULL,
                `durasi_menit`      SMALLINT UNSIGNED NOT NULL DEFAULT 15,
                `nilai_lulus`       TINYINT UNSIGNED  NOT NULL DEFAULT 75,
                `aktif`             TINYINT(1)        NOT NULL DEFAULT 1,
                `dibuat_oleh`       INT UNSIGNED      NULL,
                `dibuat_pada`       TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_kuis_jenjang` (`jenjang_id`),
                KEY `idx_kuis_mapel` (`mata_pelajaran_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `kuis_soal` (
                `id`            INT UNSIGNED        NOT NULL AUTO_INCREMENT,
                `kuis_id`       INT UNSIGNED        NOT NULL,
                `pertanyaan`    TEXT                NOT NULL,
                `opsi_a`        VARCHAR(255)        NOT NULL,
                `opsi_b`        VARCHAR(255)        NOT NULL,
                `opsi_c`        VARCHAR(255)        NOT NULL,
                `opsi_d`        VARCHAR(255)        NOT NULL,
                `jawaban_benar` ENUM('A','B','C','D') NOT NULL,
                `pembahasan`    TEXT                NULL,
                `urutan`        SMALLINT UNSIGNED   NOT NULL DEFAULT 1,
                PRIMARY KEY (`id`),
                KEY `idx_ks_kuis` (`kuis_id`),
                CONSTRAINT `fk_ks_kuis` FOREIGN KEY (`kuis_id`) REFERENCES `kuis` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `kuis_hasil` (
                `id`              INT UNSIGNED      NOT NULL AUTO_INCREMENT,
                `kuis_id`         INT UNSIGNED      NOT NULL,
                `pelanggan_id`    INT UNSIGNED      NOT NULL,
                `total_soal`      SMALLINT UNSIGNED NOT NULL,
                `jumlah_benar`    SMALLINT UNSIGNED NOT NULL,
                `nilai`           DECIMAL(5,2)      NOT NULL,
                `lulus`           TINYINT(1)        NOT NULL DEFAULT 0,
                `jawaban_json`    TEXT              NULL,
                `dikerjakan_pada` TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_kh_kuis` (`kuis_id`),
                KEY `idx_kh_pelanggan` (`pelanggan_id`),
                CONSTRAINT `fk_kh_kuis` FOREIGN KEY (`kuis_id`) REFERENCES `kuis` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `sertifikat` (
                `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `kode_sertifikat`  VARCHAR(40)  NOT NULL,
                `pelanggan_id`     INT UNSIGNED NOT NULL,
                `kuis_id`          INT UNSIGNED NOT NULL,
                `kuis_hasil_id`    INT UNSIGNED NOT NULL,
                `judul_kompetensi` VARCHAR(150) NOT NULL,
                `nama_mapel`       VARCHAR(100) NOT NULL,
                `nilai`            DECIMAL(5,2) NOT NULL,
                `diterbitkan_pada` DATE         NOT NULL,
                `dibuat_pada`      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_kode_sertifikat` (`kode_sertifikat`),
                UNIQUE KEY `uq_sertifikat_siswa_kuis` (`pelanggan_id`, `kuis_id`),
                KEY `idx_cert_pelanggan` (`pelanggan_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // Seed 1 contoh kuis siap pakai jika tabel kuis masih kosong
        $cek = (int) $pdo->query("SELECT COUNT(*) FROM kuis")->fetchColumn();
        if ($cek === 0) {
            $mapel = $pdo->query("
                SELECT mp.id AS mapel_id, mp.jenjang_id, mp.nama AS nama_mapel
                FROM mata_pelajaran mp
                WHERE mp.aktif = 1
                ORDER BY mp.id ASC
                LIMIT 1
            ")->fetch();

            if ($mapel) {
                $stmtK = $pdo->prepare("
                    INSERT INTO kuis (judul, deskripsi, jenjang_id, mata_pelajaran_id, durasi_menit, nilai_lulus, aktif)
                    VALUES (?, ?, ?, ?, 15, 75, 1)
                ");
                $stmtK->execute([
                    'Evaluasi Pemahaman Dasar ' . $mapel['nama_mapel'],
                    'Kuis evaluasi interaktif untuk mengukur pemahaman materi inti. Siswa yang meraih nilai minimal 75 berhak mendapatkan Sertifikat Kelulusan resmi.',
                    (int) $mapel['jenjang_id'],
                    (int) $mapel['mapel_id'],
                ]);
                $kuisId = (int) $pdo->lastInsertId();

                $sampleSoal = [
                    [
                        'Berapakah hasil dari 12 × 8 + 24 ÷ 6?',
                        '96',
                        '100',
                        '104',
                        '120',
                        'B',
                        'Kerjakan perkalian dan pembagian terlebih dahulu: (12 × 8) + (24 ÷ 6) = 96 + 4 = 100.',
                    ],
                    [
                        'Jika sebuah persegi memiliki keliling 36 cm, berapakah luas persegi tersebut?',
                        '36 cm²',
                        '64 cm²',
                        '81 cm²',
                        '144 cm²',
                        'C',
                        'Sisi persegi = 36 ÷ 4 = 9 cm. Maka luas = 9 × 9 = 81 cm².',
                    ],
                    [
                        'Manakah pernyataan yang paling tepat mengenai pola belajar yang efektif?',
                        'Belajar mendadak semalam sebelum ujian',
                        'Belajar rutin secara bertahap disertai latihan soal dan evaluasi',
                        'Menghafal seluruh buku tanpa memahami konsep',
                        'Hanya membaca ringkasan tanpa pernah berlatih soal',
                        'B',
                        'Belajar rutin bertahap dengan latihan soal membantu daya ingat jangka panjang dan pemahaman konsep.',
                    ],
                    [
                        'Sebuah kelas bimbel terdiri dari 15 siswa. Jika 80% siswa hadir pada pertemuan hari ini, berapa jumlah siswa yang hadir?',
                        '10 siswa',
                        '11 siswa',
                        '12 siswa',
                        '14 siswa',
                        'C',
                        '80% × 15 = (80/100) × 15 = 12 siswa.',
                    ],
                ];

                $stmtS = $pdo->prepare("
                    INSERT INTO kuis_soal (kuis_id, pertanyaan, opsi_a, opsi_b, opsi_c, opsi_d, jawaban_benar, pembahasan, urutan)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                foreach ($sampleSoal as $idx => $s) {
                    $stmtS->execute([$kuisId, $s[0], $s[1], $s[2], $s[3], $s[4], $s[5], $s[6], $idx + 1]);
                }
            }
        }
    } catch (Throwable $e) {
        error_log('kuis_ensure_tables error: ' . $e->getMessage());
    }
}

/**
 * Menghasilkan predikat kelulusan berdasarkan nilai akhir.
 */
function sertifikat_predikat(float $nilai): string
{
    if ($nilai >= 90) return 'Sangat Memuaskan (Cum Laude)';
    if ($nilai >= 80) return 'Memuaskan';
    if ($nilai >= 75) return 'Baik (Lulus)';
    return 'Cukup';
}

/**
 * Menerbitkan atau memperbarui sertifikat kelulusan otomatis saat siswa lulus kuis.
 */
function sertifikat_terbitkan(PDO $pdo, int $pelangganId, array $kuis, int $kuisHasilId, float $nilai): ?string
{
    try {
        // Cek apakah sudah punya sertifikat untuk kuis ini
        $stmtCek = $pdo->prepare("SELECT id, kode_sertifikat, nilai FROM sertifikat WHERE pelanggan_id = ? AND kuis_id = ? LIMIT 1");
        $stmtCek->execute([$pelangganId, (int) $kuis['id']]);
        $existing = $stmtCek->fetch();

        if ($existing) {
            // Update jika nilai baru lebih tinggi atau sama
            if ($nilai >= (float) $existing['nilai']) {
                $stmtUpd = $pdo->prepare("
                    UPDATE sertifikat
                    SET kuis_hasil_id = ?, nilai = ?, diterbitkan_pada = CURDATE()
                    WHERE id = ?
                ");
                $stmtUpd->execute([$kuisHasilId, $nilai, (int) $existing['id']]);
            }
            return (string) $existing['kode_sertifikat'];
        }

        // Generate kode sertifikat unik: NC-CERT-YYYYMM-XXXX
        $prefix = 'NC-CERT-' . date('Ym') . '-';
        $stmtLast = $pdo->prepare("SELECT COUNT(*) FROM sertifikat WHERE kode_sertifikat LIKE ?");
        $stmtLast->execute([$prefix . '%']);
        $urut = (int) $stmtLast->fetchColumn() + 1;
        $kode = $prefix . str_pad((string) $urut, 4, '0', STR_PAD_LEFT);

        // Pastikan tidak bentrok
        $tries = 0;
        while ($tries < 10) {
            $c = $pdo->prepare("SELECT 1 FROM sertifikat WHERE kode_sertifikat = ?");
            $c->execute([$kode]);
            if (!$c->fetchColumn()) break;
            $urut++;
            $kode = $prefix . str_pad((string) $urut, 4, '0', STR_PAD_LEFT);
            $tries++;
        }

        $stmtIns = $pdo->prepare("
            INSERT INTO sertifikat (kode_sertifikat, pelanggan_id, kuis_id, kuis_hasil_id, judul_kompetensi, nama_mapel, nilai, diterbitkan_pada)
            VALUES (?, ?, ?, ?, ?, ?, ?, CURDATE())
        ");
        $stmtIns->execute([
            $kode,
            $pelangganId,
            (int) $kuis['id'],
            $kuisHasilId,
            (string) $kuis['judul'],
            (string) ($kuis['nama_mapel'] ?? 'Umum'),
            $nilai,
        ]);

        return $kode;
    } catch (Throwable $e) {
        error_log('sertifikat_terbitkan error: ' . $e->getMessage());
        return null;
    }
}

/**
 * Sinkronisasi nilai kuis siswa secara otomatis ke tabel riwayat_akademik (jika punya pendaftaran aktif).
 */
function kuis_sync_riwayat_akademik(PDO $pdo, int $pelangganId, array $kuis, float $nilai, int $benar, int $total): bool
{
    try {
        $stmtD = $pdo->prepare("SELECT id FROM pendaftaran WHERE pelanggan_id = ? AND status = 'aktif' ORDER BY id DESC LIMIT 1");
        $stmtD->execute([$pelangganId]);
        $pendaftaranId = (int) $stmtD->fetchColumn();
        if ($pendaftaranId <= 0) {
            return false;
        }

        $periode = date('Y-m-01');
        $catatan = 'Nilai Kuis Online: ' . $kuis['judul'] . ' (' . $benar . '/' . $total . ' benar)';

        $stmtIns = $pdo->prepare("
            INSERT INTO riwayat_akademik (pelanggan_id, pendaftaran_id, mata_pelajaran_id, periode, nilai, catatan, dicatat_oleh)
            VALUES (?, ?, ?, ?, ?, ?, NULL)
            ON DUPLICATE KEY UPDATE
                nilai   = GREATEST(COALESCE(nilai, 0), VALUES(nilai)),
                catatan = VALUES(catatan)
        ");
        $stmtIns->execute([
            $pelangganId,
            $pendaftaranId,
            (int) $kuis['mata_pelajaran_id'],
            $periode,
            $nilai,
            $catatan,
        ]);
        return true;
    } catch (Throwable $e) {
        error_log('kuis_sync_riwayat_akademik error: ' . $e->getMessage());
        return false;
    }
}
