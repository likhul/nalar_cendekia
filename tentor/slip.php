<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

$pdo = db();
$id  = (int) input('id');

if ($id <= 0) {
    flash('error', 'Slip honor tidak ditemukan.');
    redirect('tentor/honor.php');
}

$stmt = $pdo->prepare("
    SELECT ht.*, t.nama AS tentor_nama, t.gelar AS tentor_gelar, t.kode_tentor, t.no_telepon, t.email, t.spesialisasi
    FROM honor_tentor ht
    JOIN tentor t ON t.id = ht.tentor_id
    WHERE ht.id = ?
");
$stmt->execute([$id]);
$slip = $stmt->fetch();

if (!$slip) {
    flash('error', 'Data slip honor tidak ditemukan.');
    redirect('tentor/honor.php');
}

// Ambil rincian sesi mengajar dari jurnal_mengajar pada bulan terkait
$stmtSesi = $pdo->prepare("
    SELECT jm.*, k.nama_kelas, jn.kode AS jenjang_kode
    FROM jurnal_mengajar jm
    LEFT JOIN kelas k ON k.id = jm.kelas_id
    LEFT JOIN jenjang_pendidikan jn ON jn.id = k.jenjang_id
    WHERE jm.tentor_id = ? AND DATE_FORMAT(jm.tanggal, '%Y-%m') = ?
    ORDER BY jm.tanggal ASC, jm.jam_mulai ASC
");
$stmtSesi->execute([(int)$slip['tentor_id'], $slip['periode_bulan']]);
$sesiList = $stmtSesi->fetchAll();

// Fungsi terbilang sederhana untuk rupiah
function terbilangRupiah(int $angka): string {
    $bilangan = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];
    if ($angka < 12) {
        return $bilangan[$angka];
    } elseif ($angka < 20) {
        return terbilangRupiah($angka - 10) . ' Belas';
    } elseif ($angka < 100) {
        return terbilangRupiah((int)($angka / 10)) . ' Puluh ' . terbilangRupiah($angka % 10);
    } elseif ($angka < 200) {
        return 'Seratus ' . terbilangRupiah($angka - 100);
    } elseif ($angka < 1000) {
        return terbilangRupiah((int)($angka / 100)) . ' Ratus ' . terbilangRupiah($angka % 100);
    } elseif ($angka < 2000) {
        return 'Seribu ' . terbilangRupiah($angka - 1000);
    } elseif ($angka < 1000000) {
        return terbilangRupiah((int)($angka / 1000)) . ' Ribu ' . terbilangRupiah($angka % 1000);
    } elseif ($angka < 1000000000) {
        return terbilangRupiah((int)($angka / 1000000)) . ' Juta ' . terbilangRupiah($angka % 1000000);
    }
    return '';
}

$rawWa = preg_replace('/[^0-9]/', '', (string)$slip['no_telepon']);
if (str_starts_with($rawWa, '0')) $rawWa = '62' . substr($rawWa, 1);

// Template WhatsApp
$pesanWa = "Halo Kak " . $slip['tentor_nama'] . " 👋✨\n"
  . "Terima kasih banyak atas dedikasi mengajar di Bimbel Nalar Cendekia.\n\n"
  . "Berikut slip resmi honorarium Kakak untuk periode *" . date('F Y', strtotime($slip['periode_bulan'] . '-01')) . "*:\n\n"
  . "🧾 *Slip Honorarium Mengajar:*\n"
  . "• No. Slip: *" . $slip['kode_slip'] . "*\n"
  . "• Periode: *" . date('F Y', strtotime($slip['periode_bulan'] . '-01')) . "*\n"
  . "• Total Sesi: *" . $slip['total_sesi'] . " sesi* (@ Rp " . number_format((int)$slip['tarif_per_sesi'], 0, ',', '.') . ")\n"
  . "• Honor Sesi: *Rp " . number_format((int)$slip['total_honor_sesi'], 0, ',', '.') . "*\n";
if ((int)$slip['bonus'] > 0) $pesanWa .= "• Bonus / Reward: *+Rp " . number_format((int)$slip['bonus'], 0, ',', '.') . "*\n";
if ((int)$slip['potongan'] > 0) $pesanWa .= "• Potongan: *-Rp " . number_format((int)$slip['potongan'], 0, ',', '.') . "*\n";
$pesanWa .= "• *TOTAL DITERIMA: Rp " . number_format((int)$slip['total_diterima'], 0, ',', '.') . "* 💰\n"
  . "• Status: *" . strtoupper($slip['status']) . "* (" . ($slip['metode_bayar'] ?: 'Transfer Bank') . ")\n\n"
  . "Terima kasih dan salam sukses selalu untuk Kakak! 🌟🙏";

$namaLengkap = e($slip['tentor_nama']) . ($slip['tentor_gelar'] ? ', ' . e($slip['tentor_gelar']) : '');
$pageTitle = 'Slip Honor — ' . $slip['kode_slip'];
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/img/favicon.svg')) ?>">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    body { background-color: #f1f5f9; font-family: system-ui, -apple-system, sans-serif; color: #1e293b; }
    .slip-card {
      max-width: 780px;
      margin: 24px auto;
      background: #fff;
      padding: 36px 42px;
      border-radius: 12px;
      box-shadow: 0 4px 20px rgba(0,0,0,0.06);
      border: 1px solid #e2e8f0;
    }
    .kop-brand {
      border-bottom: 2px solid #0f172a;
      padding-bottom: 14px;
      margin-bottom: 20px;
    }
    .table-slip th { background-color: #f8fafc; font-size: 0.75rem; text-transform: uppercase; color: #64748b; }
    .table-slip td { font-size: 0.82rem; }
    @media print {
      body { background: #fff !important; }
      .slip-card { box-shadow: none !important; border: none !important; margin: 0 !important; width: 100% !important; max-width: 100% !important; padding: 10px !important; }
      .no-print { display: none !important; }
    }
  </style>
</head>
<body class="py-3">

<div class="container">

  <!-- Action Bar (No Print) -->
  <div class="d-flex justify-content-between align-items-center mb-3 no-print" style="max-width: 780px; margin: 0 auto;">
    <a href="<?= e(url('tentor/honor.php?periode=' . $slip['periode_bulan'])) ?>" class="btn btn-sm btn-outline-secondary">
      <i class="bi bi-arrow-left me-1"></i>Kembali ke Rekap Honor
    </a>
    <div class="d-flex gap-2">
      <a href="https://wa.me/<?= e($rawWa) ?>?text=<?= urlencode($pesanWa) ?>" target="_blank" class="btn btn-sm btn-success fw-semibold">
        <i class="bi bi-whatsapp me-1"></i>Kirim Rincian WA
      </a>
      <button type="button" class="btn btn-sm btn-primary fw-semibold" onclick="window.print()">
        <i class="bi bi-printer me-1"></i>Cetak Slip (Print / PDF)
      </button>
    </div>
  </div>

  <!-- Lembar Slip Honor Resmi -->
  <div class="slip-card">

    <!-- KOP RESMI -->
    <div class="kop-brand d-flex justify-content-between align-items-center">
      <div class="d-flex align-items-center gap-3">
        <div class="rounded-3 bg-primary text-white fw-bold d-flex align-items-center justify-content-center" style="width: 44px; height: 44px; font-size: 1.25rem;">
          N
        </div>
        <div>
          <div class="h5 fw-bold mb-0 text-dark">BIMBEL NALAR CENDEKIA</div>
          <div class="small text-muted" style="font-size: 0.75rem;">Lembaga Bimbingan Belajar &amp; Konsultasi Pendidikan Terpadu</div>
        </div>
      </div>
      <div class="text-end">
        <div class="badge bg-primary fs-6 px-3 py-1">SLIP HONORARIUM</div>
        <div class="font-monospace fw-bold text-dark mt-1" style="font-size: 0.85rem;"><?= e($slip['kode_slip']) ?></div>
      </div>
    </div>

    <!-- Data Identitas -->
    <div class="row g-3 mb-4 small">
      <div class="col-6">
        <table class="table table-borderless table-sm mb-0">
          <tr>
            <td class="text-muted ps-0" style="width: 110px;">Nama Tentor</td>
            <td>: <strong><?= $namaLengkap ?></strong></td>
          </tr>
          <tr>
            <td class="text-muted ps-0">Kode Tentor</td>
            <td>: <span class="font-monospace"><?= e($slip['kode_tentor']) ?></span></td>
          </tr>
          <tr>
            <td class="text-muted ps-0">Bidang Studi</td>
            <td>: <?= e($slip['spesialisasi'] ?: 'Tentor Bimbingan') ?></td>
          </tr>
        </table>
      </div>
      <div class="col-6">
        <table class="table table-borderless table-sm mb-0">
          <tr>
            <td class="text-muted ps-0" style="width: 120px;">Periode Pembayaran</td>
            <td>: <strong><?= date('F Y', strtotime($slip['periode_bulan'] . '-01')) ?></strong></td>
          </tr>
          <tr>
            <td class="text-muted ps-0">Tanggal Bayar</td>
            <td>: <?= $slip['tanggal_bayar'] ? date('d F Y', strtotime($slip['tanggal_bayar'])) : date('d F Y') ?></td>
          </tr>
          <tr>
            <td class="text-muted ps-0">Metode Bayar</td>
            <td>: <?= e($slip['metode_bayar'] ?: 'Transfer Bank') ?></td>
          </tr>
        </table>
      </div>
    </div>

    <!-- Tabel Rincian Sesi Mengajar (Jika ada catatan jurnal) -->
    <?php if (!empty($sesiList)): ?>
      <div class="mb-4">
        <div class="fw-bold text-dark small mb-2"><i class="bi bi-calendar-check me-1 text-primary"></i>Rincian Sesi Mengajar yang Dilaksanakan:</div>
        <div class="table-responsive">
          <table class="table table-bordered table-sm table-slip align-middle mb-0">
            <thead>
              <tr>
                <th style="width: 40px;" class="text-center">No</th>
                <th style="width: 100px;">Tanggal</th>
                <th>Rombel Kelas</th>
                <th>Materi Pembahasan</th>
                <th style="width: 90px;" class="text-center">Kehadiran</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($sesiList as $idx => $s): ?>
                <tr>
                  <td class="text-center"><?= $idx + 1 ?></td>
                  <td><?= date('d/m/Y', strtotime($s['tanggal'])) ?></td>
                  <td>
                    <strong><?= e($s['nama_kelas'] ?: 'Kelas Kelompok') ?></strong>
                    <?php if ($s['jenjang_kode']): ?>
                      <span class="badge bg-light text-secondary border py-0 px-1" style="font-size: 0.68rem;"><?= e($s['jenjang_kode']) ?></span>
                    <?php endif; ?>
                  </td>
                  <td><?= e($s['materi']) ?></td>
                  <td class="text-center text-success fw-semibold">
                    <?= (int)$s['jml_siswa_hadir'] ?>/<?= (int)$s['jml_siswa_total'] ?> Hadir
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>

    <!-- Rincian Finansial Honor -->
    <div class="card p-3 border mb-4 bg-light">
      <div class="row g-2 small">
        <div class="col-8">
          Honor Bimbingan (<?= (int)$slip['total_sesi'] ?> sesi @ Rp <?= number_format((int)$slip['tarif_per_sesi'], 0, ',', '.') ?>)
        </div>
        <div class="col-4 text-end fw-semibold">
          Rp <?= number_format((int)$slip['total_honor_sesi'], 0, ',', '.') ?>
        </div>

        <?php if ((int)$slip['bonus'] > 0): ?>
          <div class="col-8 text-success">
            + Tunjangan / Bonus Tambahan
          </div>
          <div class="col-4 text-end text-success fw-semibold">
            +Rp <?= number_format((int)$slip['bonus'], 0, ',', '.') ?>
          </div>
        <?php endif; ?>

        <?php if ((int)$slip['potongan'] > 0): ?>
          <div class="col-8 text-danger">
            - Potongan Administrasi / Pajak
          </div>
          <div class="col-4 text-end text-danger fw-semibold">
            -Rp <?= number_format((int)$slip['potongan'], 0, ',', '.') ?>
          </div>
        <?php endif; ?>

        <div class="col-12 border-top my-1"></div>

        <div class="col-8 fw-bold fs-6 text-dark">
          TOTAL DITERIMA TENTOR
        </div>
        <div class="col-4 text-end fw-bold fs-5 text-success">
          Rp <?= number_format((int)$slip['total_diterima'], 0, ',', '.') ?>
        </div>
      </div>
    </div>

    <!-- Terbilang -->
    <div class="p-2 border rounded bg-white mb-4 small text-muted font-monospace fst-italic">
      <strong>Terbilang:</strong> <?= trim(terbilangRupiah((int)$slip['total_diterima'])) ?> Rupiah.
    </div>

    <?php if ($slip['catatan']): ?>
      <div class="small text-muted mb-4">
        <strong>Catatan:</strong> <?= e($slip['catatan']) ?>
      </div>
    <?php endif; ?>

    <!-- Tanda Tangan -->
    <div class="row mt-4 pt-3 text-center small">
      <div class="col-6">
        <div class="text-muted mb-5">Bendahara / Bag. Keuangan</div>
        <div class="fw-bold text-dark border-top d-inline-block pt-1 px-4">Administrasi Bimbel</div>
      </div>
      <div class="col-6">
        <div class="text-muted mb-5">Penerima Honor</div>
        <div class="fw-bold text-dark border-top d-inline-block pt-1 px-4"><?= $namaLengkap ?></div>
      </div>
    </div>

  </div>

</div>

</body>
</html>
