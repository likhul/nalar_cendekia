<?php
declare(strict_types=1);

require_once __DIR__ . '/crm_queries.php';

/**
 * Mengambil ringkasan notifikasi penting CRM yang butuh perhatian admin.
 * Meliputi: Tagihan terlambat, Konfirmasi bayar siswa, Izin siswa, Tukar poin, Draf pendaftaran, Keluhan, Leads, Siswa berisiko.
 * Mendukung pelacakan status dibaca/dibuka per pengguna.
 */
function ambil_notifikasi(): array
{
    static $notifList = null;
    if ($notifList !== null) {
        return $notifList;
    }

    $pdo = db();
    $list = [];

    // Pastikan tabel penunjang tersedia (self-healing)
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `notifikasi_dibaca` (
                `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id`         INT UNSIGNED NOT NULL,
                `notif_key`       VARCHAR(50) NOT NULL,
                `jumlah_terakhir` INT UNSIGNED NOT NULL DEFAULT 0,
                `dibaca_pada`     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_user_notif` (`user_id`, `notif_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `pengajuan_izin` (
                `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `pelanggan_id`   INT UNSIGNED NOT NULL,
                `tanggal`        DATE NOT NULL,
                `alasan`         ENUM('sakit', 'izin', 'keluarga', 'lainnya') NOT NULL DEFAULT 'izin',
                `keterangan`     TEXT NOT NULL,
                `status`         ENUM('menunggu', 'disetujui', 'ditolak') NOT NULL DEFAULT 'menunggu',
                `dibuat_pada`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `catatan_admin`  VARCHAR(255) NULL,
                PRIMARY KEY (`id`),
                KEY `idx_izin_pelanggan` (`pelanggan_id`),
                KEY `idx_izin_status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `konfirmasi_bayar` (
                `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `pembayaran_id`  INT UNSIGNED NOT NULL,
                `pelanggan_id`   INT UNSIGNED NOT NULL,
                `bank_tujuan`    VARCHAR(50) NOT NULL,
                `nama_pengirim`  VARCHAR(100) NOT NULL,
                `tanggal_bayar`  DATE NOT NULL,
                `nominal`        INT UNSIGNED NOT NULL,
                `catatan`        VARCHAR(255) NULL,
                `status`         ENUM('menunggu', 'diverifikasi', 'ditolak') NOT NULL DEFAULT 'menunggu',
                `dibuat_pada`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_konfirmasi_status` (`status`),
                KEY `idx_konfirmasi_bayar` (`pembayaran_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS `penukaran_poin` (
                `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `membership_id`  INT UNSIGNED NOT NULL,
                `pelanggan_id`   INT UNSIGNED NOT NULL,
                `nama_hadiah`    VARCHAR(100) NOT NULL,
                `poin_dipakai`   INT UNSIGNED NOT NULL,
                `status`         ENUM('menunggu', 'disetujui', 'selesai', 'dibatalkan') NOT NULL DEFAULT 'menunggu',
                `dibuat_pada`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_tukar_status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
    } catch (Throwable $e) {}

    // Ambil riwayat notifikasi yang sudah pernah dibuka / dibaca oleh user ini
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    $readMap = [];
    if ($userId > 0) {
        try {
            $stmtRead = $pdo->prepare("SELECT notif_key, jumlah_terakhir FROM notifikasi_dibaca WHERE user_id = ?");
            $stmtRead->execute([$userId]);
            $readMap = $stmtRead->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch (Throwable $e) {}
    }

    try {
        // 1. Konfirmasi transfer pembayaran dari siswa (Aksi Siswa)
        $stmt = $pdo->query("SELECT COUNT(*) FROM konfirmasi_bayar WHERE status = 'menunggu'");
        $nBayar = (int) $stmt->fetchColumn();
        if ($nBayar > 0) {
            $isRead = isset($readMap['konfirmasi_bayar']) && $nBayar <= (int) $readMap['konfirmasi_bayar'];
            $list[] = [
                'key'     => 'konfirmasi_bayar',
                'jumlah'  => $nBayar,
                'is_read' => $isRead,
                'tipe'    => 'success',
                'icon'    => 'bi-credit-card-2-front',
                'judul'   => $nBayar . ' Konfirmasi Transfer Masuk',
                'pesan'   => 'Siswa/wali mengunggah rincian transfer biaya bimbel.',
                'link'    => url('aktivitas/pembayaran.php'),
                'label'   => 'Verifikasi bayar',
            ];
        }
    } catch (Throwable $e) {}

    try {
        // 2. Pengajuan Izin / Sakit dari siswa (Aksi Siswa)
        $stmt = $pdo->query("SELECT COUNT(*) FROM pengajuan_izin WHERE status = 'menunggu'");
        $nIzin = (int) $stmt->fetchColumn();
        if ($nIzin > 0) {
            $isRead = isset($readMap['pengajuan_izin']) && $nIzin <= (int) $readMap['pengajuan_izin'];
            $list[] = [
                'key'     => 'pengajuan_izin',
                'jumlah'  => $nIzin,
                'is_read' => $isRead,
                'tipe'    => 'warning',
                'icon'    => 'bi-calendar-event',
                'judul'   => $nIzin . ' Pengajuan Izin Belajar',
                'pesan'   => 'Permohonan izin atau sakit diajukan dari portal siswa.',
                'link'    => url('aktivitas/presensi.php'),
                'label'   => 'Tinjau izin',
            ];
        }
    } catch (Throwable $e) {}

    try {
        // 3. Permintaan penukaran Nalar Poin (Aksi Siswa)
        $stmt = $pdo->query("SELECT COUNT(*) FROM penukaran_poin WHERE status = 'menunggu'");
        $nTukar = (int) $stmt->fetchColumn();
        if ($nTukar > 0) {
            $isRead = isset($readMap['penukaran_poin']) && $nTukar <= (int) $readMap['penukaran_poin'];
            $list[] = [
                'key'     => 'penukaran_poin',
                'jumlah'  => $nTukar,
                'is_read' => $isRead,
                'tipe'    => 'info',
                'icon'    => 'bi-gift',
                'judul'   => $nTukar . ' Permintaan Tukar Poin',
                'pesan'   => 'Siswa mengajukan penukaran hadiah dengan Nalar Poin.',
                'link'    => url('nalar_poin/riwayat.php'),
                'label'   => 'Beri hadiah',
            ];
        }
    } catch (Throwable $e) {}

    try {
        // 4. Tagihan lewat jatuh tempo
        $stmt = $pdo->query("
            SELECT COUNT(*) FROM pembayaran
            WHERE status = 'belum_bayar' AND jatuh_tempo < CURDATE()
        ");
        $nTelat = (int) $stmt->fetchColumn();
        if ($nTelat > 0) {
            $isRead = isset($readMap['tagihan_lewat']) && $nTelat <= (int) $readMap['tagihan_lewat'];
            $list[] = [
                'key'     => 'tagihan_lewat',
                'jumlah'  => $nTelat,
                'is_read' => $isRead,
                'tipe'    => 'danger',
                'icon'    => 'bi-cash-coin',
                'judul'   => $nTelat . ' Tagihan Lewat Jatuh Tempo',
                'pesan'   => 'Terdapat tagihan siswa yang melewati tanggal jatuh tempo.',
                'link'    => url('aktivitas/pembayaran.php?status=terlambat'),
                'label'   => 'Segera tagih',
            ];
        }
    } catch (Throwable $e) {}

    try {
        // 5. Draf pendaftaran yang belum diaktifkan
        $stmt = $pdo->query("
            SELECT COUNT(*) FROM pendaftaran WHERE status = 'draft'
        ");
        $nDraft = (int) $stmt->fetchColumn();
        if ($nDraft > 0) {
            $isRead = isset($readMap['pendaftaran_draft']) && $nDraft <= (int) $readMap['pendaftaran_draft'];
            $list[] = [
                'key'     => 'pendaftaran_draft',
                'jumlah'  => $nDraft,
                'is_read' => $isRead,
                'tipe'    => 'primary',
                'icon'    => 'bi-clipboard-check',
                'judul'   => $nDraft . ' Pendaftaran Menunggu Aktivasi',
                'pesan'   => 'Draf pendaftaran layanan baru belum dikonfirmasi.',
                'link'    => url('pendaftaran/index.php?status=draft'),
                'label'   => 'Konfirmasi',
            ];
        }
    } catch (Throwable $e) {}

    try {
        // 6. Keluhan orang tua / siswa berstatus Baru
        $stmt = $pdo->query("
            SELECT COUNT(*) FROM keluhan WHERE status = 'Baru'
        ");
        $nKeluhan = (int) $stmt->fetchColumn();
        if ($nKeluhan > 0) {
            $isRead = isset($readMap['keluhan_baru']) && $nKeluhan <= (int) $readMap['keluhan_baru'];
            $list[] = [
                'key'     => 'keluhan_baru',
                'jumlah'  => $nKeluhan,
                'is_read' => $isRead,
                'tipe'    => 'warning',
                'icon'    => 'bi-headset',
                'judul'   => $nKeluhan . ' Keluhan Baru Masuk',
                'pesan'   => 'Keluhan layanan belum ditangani oleh staf/admin.',
                'link'    => url('layanan/index.php?status=Baru'),
                'label'   => 'Tindak lanjuti',
            ];
        }
    } catch (Throwable $e) {}

    try {
        // 7. Calon siswa (Lead Baru) belum dihubungi
        $stmt = $pdo->query("
            SELECT COUNT(*) FROM calon_pelanggan WHERE status = 'Lead Baru'
        ");
        $nLead = (int) $stmt->fetchColumn();
        if ($nLead > 0) {
            $isRead = isset($readMap['lead_baru']) && $nLead <= (int) $readMap['lead_baru'];
            $list[] = [
                'key'     => 'lead_baru',
                'jumlah'  => $nLead,
                'is_read' => $isRead,
                'tipe'    => 'info',
                'icon'    => 'bi-person-plus',
                'judul'   => $nLead . ' Calon Siswa Baru',
                'pesan'   => 'Leads baru belum dihubungi via telepon atau WhatsApp.',
                'link'    => url('calon_pelanggan/index.php?status=' . urlencode('Lead Baru')),
                'label'   => 'Hubungi',
            ];
        }
    } catch (Throwable $e) {}

    try {
        // 8. Siswa berisiko churn (absen lama / sering alpa)
        if (function_exists('siswa_berisiko')) {
            $berisiko = siswa_berisiko();
            $nRisiko = count($berisiko);
            if ($nRisiko > 0) {
                $isRead = isset($readMap['siswa_berisiko']) && $nRisiko <= (int) $readMap['siswa_berisiko'];
                $list[] = [
                    'key'     => 'siswa_berisiko',
                    'jumlah'  => $nRisiko,
                    'is_read' => $isRead,
                    'tipe'    => 'danger',
                    'icon'    => 'bi-heart-pulse',
                    'judul'   => $nRisiko . ' Siswa Berisiko Berhenti',
                    'pesan'   => 'Terdeteksi tidak hadir lama atau sering alpa.',
                    'link'    => url('retensi/index.php'),
                    'label'   => 'Cegah churn',
                ];
            }
        }
    } catch (Throwable $e) {}

    $notifList = $list;
    return $notifList;
}

/**
 * Tandai satu notifikasi tertentu sudah dibuka / dibaca oleh pengguna.
 */
function tandai_notifikasi_dibaca(int $userId, string $key, ?int $jumlah = null): void
{
    if ($userId <= 0 || $key === '') return;
    try {
        $pdo = db();
        if ($jumlah === null) {
            $notifs = ambil_notifikasi();
            foreach ($notifs as $n) {
                if ($n['key'] === $key) {
                    $jumlah = (int) $n['jumlah'];
                    break;
                }
            }
            $jumlah = $jumlah ?? 999999;
        }

        $stmt = $pdo->prepare("
            INSERT INTO notifikasi_dibaca (user_id, notif_key, jumlah_terakhir, dibaca_pada)
            VALUES (?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE jumlah_terakhir = VALUES(jumlah_terakhir), dibaca_pada = NOW()
        ");
        $stmt->execute([$userId, $key, $jumlah]);
    } catch (Throwable $e) {}
}

/**
 * Tandai seluruh notifikasi yang ada saat ini sebagai sudah dibuka / dibaca.
 */
function tandai_semua_notifikasi_dibaca(int $userId): void
{
    if ($userId <= 0) return;
    try {
        $pdo = db();
        $notifs = ambil_notifikasi();
        if (!$notifs) return;

        $stmt = $pdo->prepare("
            INSERT INTO notifikasi_dibaca (user_id, notif_key, jumlah_terakhir, dibaca_pada)
            VALUES (?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE jumlah_terakhir = VALUES(jumlah_terakhir), dibaca_pada = NOW()
        ");
        foreach ($notifs as $n) {
            $stmt->execute([$userId, $n['key'], (int) $n['jumlah']]);
        }
    } catch (Throwable $e) {}
}
