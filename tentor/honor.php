<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

$pdo = db();

// Self-healing migration jika tabel honor_tentor belum ada
try {
    $pdo->query("SELECT 1 FROM honor_tentor LIMIT 1");
} catch (Throwable $e) {
    @include_once __DIR__ . '/../database/migrate.php';
}

$periode = trim(input('periode'));
if (!preg_match('/^\d{4}-\d{2}$/', $periode)) {
    $periode = date('Y-m');
}

// Ambil seluruh tentor aktif beserta slip honor pada periode ini dan jumlah sesi di jurnal_mengajar
$stmt = $pdo->prepare("
    SELECT t.*,
           (SELECT COUNT(*) FROM jurnal_mengajar jm
            WHERE jm.tentor_id = t.id AND DATE_FORMAT(jm.tanggal, '%Y-%m') = ?
           ) AS jml_sesi_riil,
           ht.id AS slip_id,
           ht.kode_slip,
           ht.total_sesi AS slip_total_sesi,
           ht.tarif_per_sesi AS slip_tarif,
           ht.total_honor_sesi,
           ht.bonus,
           ht.potongan,
           ht.total_diterima,
           ht.status AS status_slip,
           ht.tanggal_bayar,
           ht.metode_bayar,
           ht.catatan AS slip_catatan
    FROM tentor t
    LEFT JOIN honor_tentor ht ON ht.tentor_id = t.id AND ht.periode_bulan = ?
    WHERE t.status != 'nonaktif'
    ORDER BY t.nama ASC
");
$stmt->execute([$periode, $periode]);
$rows = $stmt->fetchAll();

// KPI Ringkasan
$kpiTotalHonor = 0;
$kpiTotalSesi  = 0;
$kpiSlipTerbit = 0;

foreach ($rows as $r) {
    $sesiPakai = $r['slip_id'] ? (int)$r['slip_total_sesi'] : (int)$r['jml_sesi_riil'];
    $kpiTotalSesi += $sesiPakai;
    if ($r['slip_id']) {
        $kpiTotalHonor += (int)$r['total_diterima'];
        $kpiSlipTerbit++;
    } else {
        $kpiTotalHonor += $sesiPakai * (int)$r['tarif_per_sesi'];
    }
}

$pageTitle  = 'Rekap Honor & Payroll Tentor';
$activeMenu = 'honor_tentor';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <h1 class="h4 fw-bold mb-1">Rekap Honor &amp; Payroll Tentor</h1>
    <p class="small text-muted mb-0">Perhitungan honorarium otomatis berdasarkan sesi jurnal mengajar riil, penerbitan slip gaji, dan pengiriman rincian via WhatsApp.</p>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= e(url('tentor/index.php')) ?>" class="btn btn-sm btn-outline-secondary">
      <i class="bi bi-people me-1"></i>Data Tentor
    </a>
  </div>
</div>

<!-- KPI Cards -->
<div class="row g-2 mb-3">
  <div class="col-6 col-md-3">
    <div class="stat-card p-3">
      <div class="small text-muted">Total Honor Periode Ini</div>
      <div class="h4 fw-bold text-success mb-0">Rp <?= number_format($kpiTotalHonor, 0, ',', '.') ?></div>
      <div class="small text-muted mt-1" style="font-size: 0.72rem;">Periode <?= date('F Y', strtotime($periode . '-01')) ?></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card p-3">
      <div class="small text-muted">Total Sesi Bimbingan</div>
      <div class="h4 fw-bold text-primary mb-0"><?= number_format($kpiTotalSesi) ?> Sesi</div>
      <div class="small text-muted mt-1" style="font-size: 0.72rem;">Tercatat di Jurnal Sesi</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card p-3">
      <div class="small text-muted">Slip Terbit / Selesai</div>
      <div class="h4 fw-bold text-dark mb-0"><?= $kpiSlipTerbit ?> / <?= count($rows) ?> Tentor</div>
      <div class="small text-muted mt-1" style="font-size: 0.72rem;">Sudah diproses payroll</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card p-3">
      <div class="small text-muted">Tentor Aktif Mengajar</div>
      <div class="h4 fw-bold text-info mb-0"><?= count($rows) ?> Orang</div>
      <div class="small text-muted mt-1" style="font-size: 0.72rem;">Siap menerima honor</div>
    </div>
  </div>
</div>

<!-- Filter Periode Bulan -->
<div class="card border-0 shadow-sm p-3 mb-3">
  <form method="get" class="row g-2 align-items-end">
    <div class="col-12 col-md-4">
      <label class="form-label small fw-semibold text-muted mb-1">Periode Bulan Payroll</label>
      <input type="month" name="periode" class="form-control form-control-sm" value="<?= e($periode) ?>" max="<?= date('Y-m') ?>" onchange="this.form.submit()">
    </div>
    <div class="col-12 col-md-4 d-flex gap-2">
      <button type="submit" class="btn btn-sm btn-primary fw-semibold"><i class="bi bi-filter me-1"></i>Tampilkan</button>
      <?php if ($periode !== date('Y-m')): ?>
        <a href="<?= e(url('tentor/honor.php')) ?>" class="btn btn-sm btn-outline-secondary">Bulan Ini</a>
      <?php endif; ?>
    </div>
  </form>
</div>

<!-- Tabel Rekapitulasi Honor Tentor -->
<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0 small">
      <thead class="table-light text-muted text-uppercase">
        <tr>
          <th style="min-width: 200px;">Tentor</th>
          <th style="min-width: 110px;">Tarif / Sesi</th>
          <th class="text-center" style="min-width: 100px;">Sesi Riil</th>
          <th style="min-width: 130px;">Total Honor</th>
          <th style="min-width: 130px;">Bonus / Pot.</th>
          <th style="min-width: 130px;">Total Diterima</th>
          <th style="min-width: 120px;">Status Slip</th>
          <th class="text-end" style="min-width: 150px;">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr>
            <td colspan="8" class="text-center py-4 text-muted">
              Belum ada data tentor aktif pada periode ini.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($rows as $r):
            $rawWa = preg_replace('/[^0-9]/', '', (string)$r['no_telepon']);
            if (str_starts_with($rawWa, '0')) $rawWa = '62' . substr($rawWa, 1);

            $sesiHitung = $r['slip_id'] ? (int)$r['slip_total_sesi'] : (int)$r['jml_sesi_riil'];
            $tarifHitung = $r['slip_id'] ? (int)$r['slip_tarif'] : (int)$r['tarif_per_sesi'];
            $honorSesi   = $sesiHitung * $tarifHitung;
            $bonus       = $r['slip_id'] ? (int)$r['bonus'] : 0;
            $potongan    = $r['slip_id'] ? (int)$r['potongan'] : 0;
            $totalAkhir  = $r['slip_id'] ? (int)$r['total_diterima'] : max(0, $honorSesi + $bonus - $potongan);

            // Format pesan WhatsApp rincian honor
            $pesanWaHonor = "Halo Kak " . $r['nama'] . " 👋✨\n"
              . "Terima kasih banyak atas dedikasi dan bimbingan terbaiknya untuk adik-adik siswa di Bimbel Nalar Cendekia!\n\n"
              . "Berikut rekap honorarium mengajar Kakak untuk periode *" . date('F Y', strtotime($periode . '-01')) . "*:\n\n"
              . "📋 *Rincian Honor Mengajar:*\n"
              . "• Kode Slip: *" . ($r['kode_slip'] ?: 'DRAFT-' . $r['kode_tentor']) . "*\n"
              . "• Total Sesi: *" . $sesiHitung . " sesi* (@ Rp " . number_format($tarifHitung, 0, ',', '.') . ")\n"
              . "• Honor Sesi: *Rp " . number_format($honorSesi, 0, ',', '.') . "*\n";
            if ($bonus > 0) $pesanWaHonor .= "• Bonus / Reward: *+Rp " . number_format($bonus, 0, ',', '.') . "*\n";
            if ($potongan > 0) $pesanWaHonor .= "• Potongan: *-Rp " . number_format($potongan, 0, ',', '.') . "*\n";
            $pesanWaHonor .= "• *TOTAL DITERIMA: Rp " . number_format($totalAkhir, 0, ',', '.') . "* 💰\n"
              . "• Metode Penyaluran: *" . ($r['metode_bayar'] ?: 'Transfer Bank') . "*\n\n"
              . "Semoga berkah dan semakin semangat menginspirasi para siswa! Jika ada data yang perlu dikonfirmasi, silakan hubungi tim operasional ya Kak 😊🙏";
          ?>
            <tr>
              <td>
                <div class="fw-bold text-dark">
                  <a href="<?= e(url('tentor/detail.php?id=' . $r['id'])) ?>" class="text-dark text-decoration-none hover-primary">
                    <?= e($r['nama']) ?><?= $r['gelar'] ? ', ' . e($r['gelar']) : '' ?>
                  </a>
                </div>
                <div class="text-muted" style="font-size: 0.72rem;">
                  <span class="badge bg-light text-secondary border font-monospace"><?= e($r['kode_tentor']) ?></span> &bull;
                  <?= e($r['spesialisasi'] ?: 'Tentor Pembimbing') ?>
                </div>
              </td>
              <td>Rp <?= number_format($tarifHitung, 0, ',', '.') ?></td>
              <td class="text-center">
                <span class="badge bg-primary-subtle text-primary fs-6 px-2 py-1">
                  <?= $sesiHitung ?>x
                </span>
                <?php if (!$r['slip_id'] && (int)$r['jml_sesi_riil'] > 0): ?>
                  <div class="text-muted" style="font-size: 0.68rem;">(riil jurnal)</div>
                <?php endif; ?>
              </td>
              <td>Rp <?= number_format($honorSesi, 0, ',', '.') ?></td>
              <td>
                <?php if ($bonus > 0): ?>
                  <span class="text-success">+Rp <?= number_format($bonus, 0, ',', '.') ?></span><br>
                <?php endif; ?>
                <?php if ($potongan > 0): ?>
                  <span class="text-danger">-Rp <?= number_format($potongan, 0, ',', '.') ?></span>
                <?php endif; ?>
                <?php if ($bonus === 0 && $potongan === 0): ?>
                  <span class="text-muted">-</span>
                <?php endif; ?>
              </td>
              <td>
                <div class="fw-bold text-success fs-6">Rp <?= number_format($totalAkhir, 0, ',', '.') ?></div>
              </td>
              <td>
                <?php if ($r['slip_id']): ?>
                  <span class="badge bg-success-subtle text-success border border-success-subtle mb-1">
                    <i class="bi bi-check2-circle me-1"></i><?= ucfirst($r['status_slip']) ?>
                  </span>
                  <div class="font-monospace text-muted" style="font-size: 0.68rem;"><?= e($r['kode_slip']) ?></div>
                <?php else: ?>
                  <span class="badge bg-secondary-subtle text-secondary border">Belum Dibuat Slip</span>
                <?php endif; ?>
              </td>
              <td class="text-end text-nowrap">
                <button type="button" class="btn btn-xs btn-outline-primary btn-slip-modal"
                        data-id="<?= (int)$r['id'] ?>"
                        data-nama="<?= e($r['nama']) ?><?= $r['gelar'] ? ', ' . e($r['gelar']) : '' ?>"
                        data-sesi="<?= $sesiHitung ?>"
                        data-tarif="<?= $tarifHitung ?>"
                        data-bonus="<?= $bonus ?>"
                        data-potongan="<?= $potongan ?>"
                        data-metode="<?= e($r['metode_bayar'] ?: 'Transfer Bank') ?>"
                        data-catatan="<?= e($r['slip_catatan'] ?? '') ?>"
                        data-status="<?= e($r['status_slip'] ?? 'dibayar') ?>"
                        data-tgl="<?= e($r['tanggal_bayar'] ?: date('Y-m-d')) ?>"
                        title="Buat / Edit Slip Honor">
                  <i class="bi bi-receipt me-1"></i><?= $r['slip_id'] ? 'Edit Slip' : 'Buat Slip' ?>
                </button>

                <?php if ($r['slip_id']): ?>
                  <a href="<?= e(url('tentor/slip.php?id=' . (int)$r['slip_id'])) ?>" class="btn btn-xs btn-primary ms-1" title="Cetak / Buka Slip">
                    <i class="bi bi-printer"></i>
                  </a>
                <?php endif; ?>

                <a href="https://wa.me/<?= e($rawWa) ?>?text=<?= urlencode($pesanWaHonor) ?>" target="_blank" class="btn btn-xs btn-outline-success ms-1" title="Kirim Rincian via WA">
                  <i class="bi bi-whatsapp"></i>
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal Form Buat / Edit Slip Honor -->
<div class="modal fade" id="modalSlip" tabindex="-1" aria-labelledby="modalSlipJudul" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="<?= e(url('tentor/honor_proses.php')) ?>" class="modal-content border-0 shadow">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="simpan_slip">
      <input type="hidden" name="tentor_id" id="slipTentorId">
      <input type="hidden" name="periode_bulan" value="<?= e($periode) ?>">

      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold" id="modalSlipJudul">
          <i class="bi bi-calculator-fill text-primary me-2"></i>Slip Honorarium Tentor
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>

      <div class="modal-body small">
        <div class="p-2 bg-light rounded mb-3">
          <div class="small text-muted">Tentor Penerima:</div>
          <div class="fw-bold text-dark fs-6" id="slipNamaTentor">-</div>
          <div class="small text-muted">Periode: <strong><?= date('F Y', strtotime($periode . '-01')) ?></strong></div>
        </div>

        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label fw-semibold">Jumlah Sesi Riil <span class="text-danger">*</span></label>
            <input type="number" name="total_sesi" id="inputSesi" class="form-control form-control-sm" min="0" required oninput="hitungTotalSlip()">
          </div>
          <div class="col-6">
            <label class="form-label fw-semibold">Tarif Per Sesi (Rp) <span class="text-danger">*</span></label>
            <input type="number" name="tarif_per_sesi" id="inputTarif" class="form-control form-control-sm" min="0" required oninput="hitungTotalSlip()">
          </div>
        </div>

        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label fw-semibold">Bonus / Tunjangan (Rp)</label>
            <input type="number" name="bonus" id="inputBonus" class="form-control form-control-sm" value="0" min="0" oninput="hitungTotalSlip()">
          </div>
          <div class="col-6">
            <label class="form-label fw-semibold">Potongan (Rp)</label>
            <input type="number" name="potongan" id="inputPotongan" class="form-control form-control-sm" value="0" min="0" oninput="hitungTotalSlip()">
          </div>
        </div>

        <div class="p-3 bg-success-subtle rounded border border-success-subtle mb-3 text-center">
          <div class="small text-muted">TOTAL DITERIMA TENTOR:</div>
          <div class="h4 fw-bold text-success mb-0" id="previewTotalDiterima">Rp 0</div>
        </div>

        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label fw-semibold">Metode Pembayaran</label>
            <select name="metode_bayar" id="inputMetode" class="form-select form-select-sm">
              <option value="Transfer BCA">Transfer BCA</option>
              <option value="Transfer Mandiri">Transfer Mandiri</option>
              <option value="Transfer BRI">Transfer BRI</option>
              <option value="Transfer BNI">Transfer BNI</option>
              <option value="Tunai">Tunai / Kasir</option>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label fw-semibold">Status Slip</label>
            <select name="status" id="inputStatus" class="form-select form-select-sm">
              <option value="dibayar">Sudah Dibayar</option>
              <option value="disetujui">Disetujui (Menunggu TF)</option>
              <option value="draft">Draft Perhitungan</option>
            </select>
          </div>
        </div>

        <div class="mb-2">
          <label class="form-label fw-semibold">Catatan Slip (Opsional)</label>
          <input type="text" name="catatan" id="inputCatatan" class="form-control form-control-sm" placeholder="Contoh: Honor mengajar reguler + bonus keaktifan.">
        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-sm btn-primary fw-semibold"><i class="bi bi-check-lg me-1"></i>Simpan &amp; Terbitkan Slip</button>
      </div>
    </form>
  </div>
</div>

<script>
function hitungTotalSlip() {
  var sesi = parseInt(document.getElementById('inputSesi').value) || 0;
  var tarif = parseInt(document.getElementById('inputTarif').value) || 0;
  var bonus = parseInt(document.getElementById('inputBonus').value) || 0;
  var pot   = parseInt(document.getElementById('inputPotongan').value) || 0;
  var total = Math.max(0, (sesi * tarif) + bonus - pot);
  document.getElementById('previewTotalDiterima').textContent = 'Rp ' + total.toLocaleString('id-ID');
}

document.addEventListener('DOMContentLoaded', function () {
  var modalEl = document.getElementById('modalSlip');
  var bsModal = modalEl ? new bootstrap.Modal(modalEl) : null;

  document.querySelectorAll('.btn-slip-modal').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var d = this.dataset;
      document.getElementById('slipTentorId').value = d.id;
      document.getElementById('slipNamaTentor').textContent = d.nama;
      document.getElementById('inputSesi').value = d.sesi;
      document.getElementById('inputTarif').value = d.tarif;
      document.getElementById('inputBonus').value = d.bonus;
      document.getElementById('inputPotongan').value = d.potongan;
      document.getElementById('inputMetode').value = d.metode;
      document.getElementById('inputStatus').value = d.status;
      document.getElementById('inputCatatan').value = d.catatan;

      hitungTotalSlip();
      if (bsModal) bsModal.show();
    });
  });
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
