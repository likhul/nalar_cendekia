<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';

$pdo = db();

// Pre-load: siswa aktif
$siswaList = $pdo->query("
    SELECT p.id, p.nama_siswa, p.jenjang,
           COALESCE(p.jenjang_id, j.id) AS jenjang_id,
           p.nama_wali, p.no_telepon
    FROM pelanggan p
    LEFT JOIN jenjang_pendidikan j ON j.kode COLLATE utf8mb4_general_ci = p.jenjang
    WHERE p.status = 'aktif'
    ORDER BY p.nama_siswa
")->fetchAll();

// Pre-load: jenjang
$jenjangList = $pdo->query('SELECT id, kode, nama FROM jenjang_pendidikan ORDER BY urutan')->fetchAll();

// Pre-load: semua paket aktif
$paketList = $pdo->query("
    SELECT pb.id, pb.jenjang_id, pb.nama_paket, pb.harga_paket, pb.jenjang AS jenjang_kode
    FROM paket_bimbel pb WHERE pb.aktif = 1 ORDER BY pb.jenjang_id, pb.nama_paket
")->fetchAll();

// Pre-load: semua mapel aktif
$mapelList = $pdo->query("
    SELECT mp.id, mp.jenjang_id, mp.nama, mp.biaya_tambahan
    FROM mata_pelajaran mp WHERE mp.aktif = 1 ORDER BY mp.jenjang_id, mp.urutan, mp.nama
")->fetchAll();

// Pre-load: paket_mapel (paket_id → [mapel_id])
$paketMapelRaw = $pdo->query('SELECT paket_id, mata_pelajaran_id FROM paket_mapel')->fetchAll();
$paketMapel = [];
foreach ($paketMapelRaw as $pm) {
    $paketMapel[(int)$pm['paket_id']][] = (int)$pm['mata_pelajaran_id'];
}

// Encode ke JSON untuk JS
$jsData = json_encode([
    'paket'      => array_values($paketList),
    'mapel'      => array_values($mapelList),
    'paketMapel' => $paketMapel,
], JSON_UNESCAPED_UNICODE);

// Siswa yang dipilih dari URL (dari konversi calon_pelanggan atau shortcut)
$preSiswaId = (int) input('pelanggan_id');

$pageTitle  = 'Pendaftaran Baru';
$activeMenu = 'pendaftaran';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head mb-3">
  <a href="<?= e(url('pendaftaran/index.php')) ?>" class="text-muted small text-decoration-none mb-1">
    <i class="bi bi-arrow-left me-1"></i>Kembali ke daftar pendaftaran
  </a>
  <h1 class="h4 fw-bold mb-1">Formulir Pendaftaran Siswa</h1>
  <p class="small text-muted mb-0">Pilih siswa, paket bimbingan belajar, dan mata pelajaran tambahan.</p>
</div>

<form method="post" action="<?= e(url('pendaftaran/proses.php')) ?>" id="formDaftar" class="needs-validation" novalidate data-loading>
  <?= csrf_field() ?>
  <input type="hidden" name="aksi" value="tambah">

  <div class="row g-4">
    <!-- KOLOM KIRI: Siswa + Paket -->
    <div class="col-lg-7">

      <!-- 1. Pilih Siswa -->
      <div class="card mb-3">
        <div class="card-body">
          <h2 class="h6 fw-bold mb-3"><span class="badge bg-primary rounded-pill me-2">1</span>Pilih Siswa</h2>
          <div class="mb-3">
            <label class="form-label fw-semibold small" for="pelanggan_id">Nama Siswa <span class="text-danger">*</span></label>
            <select class="form-select ts-select" id="pelanggan_id" name="pelanggan_id" required>
              <option value="">— Cari atau pilih siswa aktif —</option>
              <?php foreach ($siswaList as $s): ?>
              <option value="<?= (int)$s['id'] ?>"
                data-jenjang_id="<?= (int)$s['jenjang_id'] ?>"
                data-jenjang="<?= e($s['jenjang']) ?>"
                <?= $preSiswaId === (int)$s['id'] ? 'selected' : '' ?>>
                <?= e($s['nama_siswa']) ?> (<?= e($s['jenjang']) ?>) — <?= e($s['nama_wali']) ?>
              </option>
              <?php endforeach; ?>
            </select>
            <div class="invalid-feedback">Pilih siswa.</div>
          </div>
        </div>
      </div>

      <!-- 2. Pilih Paket -->
      <div class="card mb-3">
        <div class="card-body">
          <h2 class="h6 fw-bold mb-3"><span class="badge bg-primary rounded-pill me-2">2</span>Pilih Paket Bimbel</h2>
          <div class="mb-2">
            <label class="form-label fw-semibold small" for="paket_id">Paket <span class="text-danger">*</span></label>
            <select class="form-select" id="paket_id" name="paket_id" required disabled>
              <option value="">— Pilih siswa terlebih dahulu —</option>
            </select>
            <div class="invalid-feedback">Pilih paket bimbel.</div>
          </div>
          <div id="infoHargaPaket" class="d-none alert alert-info py-2 small mb-0"></div>
        </div>
      </div>

      <!-- 3. Mapel Tambahan / Pilihan Mapel Satuan -->
      <div class="card mb-3" id="cardMapelTambahan" style="display:none!important">
        <div class="card-body">
          <h2 class="h6 fw-bold mb-1"><span class="badge bg-primary rounded-pill me-2">3</span><span id="judulCardMapel">Mata Pelajaran</span></h2>
          <p class="text-muted small mb-3" id="subJudulCardMapel">Pilih mata pelajaran yang ingin diikuti oleh siswa.</p>
          <div id="listMapelTambahan">
            <div class="text-muted small">Pilih paket atau program terlebih dahulu.</div>
          </div>
        </div>
      </div>

    </div><!-- /kolom kiri -->

    <!-- KOLOM KANAN: Tanggal + Ringkasan -->
    <div class="col-lg-5">

      <!-- Tanggal & Catatan -->
      <div class="card mb-3">
        <div class="card-body">
          <h2 class="h6 fw-bold mb-3"><span class="badge bg-primary rounded-pill me-2">4</span>Detail Pendaftaran</h2>
          <div class="mb-3">
            <label class="form-label fw-semibold small" for="tanggal_mulai">Tanggal Mulai <span class="text-danger">*</span></label>
            <input type="date" class="form-control" id="tanggal_mulai" name="tanggal_mulai"
              value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+1 year')) ?>" required>
            <div class="invalid-feedback">Tanggal mulai wajib diisi.</div>
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold small" for="tanggal_selesai">Tanggal Selesai <span class="text-muted fw-normal">(opsional)</span></label>
            <input type="date" class="form-control" id="tanggal_selesai" name="tanggal_selesai">
            <div class="form-text">Kosongkan jika tidak ada batas waktu.</div>
          </div>
          <div class="mb-0">
            <label class="form-label fw-semibold small" for="catatan">Catatan</label>
            <textarea class="form-control" id="catatan" name="catatan" rows="2" maxlength="500" placeholder="Opsional"></textarea>
          </div>
        </div>
      </div>

      <!-- Ringkasan Biaya -->
      <div class="card border-primary mb-3" id="cardRingkasan" style="display:none!important">
        <div class="card-body">
          <h2 class="h6 fw-bold mb-3">Ringkasan Biaya / Bulan</h2>
          <table class="table table-sm mb-0">
            <tbody id="tblRingkasan"></tbody>
            <tfoot>
              <tr class="fw-bold">
                <td>Total sebelum diskon member</td>
                <td class="text-end" id="totalBiaya">Rp0</td>
              </tr>
            </tfoot>
          </table>
          <div class="form-text mt-2">
            <i class="bi bi-info-circle me-1"></i>
            Diskon level member dihitung saat tagihan bulanan dibuat.
          </div>
          <!-- Hidden: snapshot harga -->
          <input type="hidden" name="harga_paket_snapshot" id="hargaPaketSnapshot" value="0">
          <input type="hidden" name="total_mapel_tambahan" id="totalMapelTambahan" value="0">
        </div>
      </div>

      <div class="d-grid gap-2">
        <button type="submit" class="btn btn-primary btn-lg" id="btnSimpan" disabled>
          <i class="bi bi-clipboard-check me-1"></i>Simpan Pendaftaran (Draf)
        </button>
        <a href="<?= e(url('pendaftaran/index.php')) ?>" class="btn btn-outline-secondary">Batal</a>
      </div>
    </div><!-- /kolom kanan -->
  </div>
</form>

<script id="daftarData" type="application/json"><?= $jsData ?></script>
<script>
(function () {
  'use strict';
  const D         = JSON.parse(document.getElementById('daftarData').textContent);
  const selSiswa   = document.getElementById('pelanggan_id');
  const selPaket   = document.getElementById('paket_id');
  const infoPaket  = document.getElementById('infoHargaPaket');
  const cardMapel  = document.getElementById('cardMapelTambahan');
  const judulMapel = document.getElementById('judulCardMapel');
  const subMapel   = document.getElementById('subJudulCardMapel');
  const listMapel  = document.getElementById('listMapelTambahan');
  const cardRing   = document.getElementById('cardRingkasan');
  const tblRing    = document.getElementById('tblRingkasan');
  const totalEl    = document.getElementById('totalBiaya');
  const inSnap     = document.getElementById('hargaPaketSnapshot');
  const inTotal    = document.getElementById('totalMapelTambahan');
  const btnSimpan  = document.getElementById('btnSimpan');

  function fmt(n) { return 'Rp' + n.toLocaleString('id-ID'); }

  function hitungTotal() {
    const val = selPaket.value;
    if (!val) {
      cardRing.style.display = 'none';
      btnSimpan.disabled = true;
      return;
    }

    const isSatuan = (val === 'satuan');
    const checked  = [...document.querySelectorAll('input[name="mapel_tambahan[]"]:checked')];

    if (isSatuan) {
      inSnap.value = 0;
      let totalBiaya = 0;
      let rows = `<tr class="table-light"><td class="fw-semibold">Program Belajar</td><td class="text-end fw-semibold text-primary">Les Satuan (Non-Paket)</td></tr>`;

      if (checked.length === 0) {
        rows += `<tr><td colspan="2" class="text-danger small py-2 text-center"><i class="bi bi-exclamation-circle me-1"></i>Pilih minimal 1 mata pelajaran di atas.</td></tr>`;
        tblRing.innerHTML = rows;
        totalEl.textContent = 'Rp0';
        inTotal.value = 0;
        cardRing.style.display = '';
        btnSimpan.disabled = true;
        return;
      }

      checked.forEach(cb => {
        const biaya = parseInt(cb.dataset.biaya) || 0;
        totalBiaya += biaya;
        rows += `<tr><td class="ps-2"><i class="bi bi-check2 text-success me-1"></i>${cb.dataset.nama}</td><td class="text-end">${fmt(biaya)}</td></tr>`;
      });

      tblRing.innerHTML = rows;
      totalEl.textContent = fmt(totalBiaya);
      inTotal.value = totalBiaya;
      cardRing.style.display = '';
      btnSimpan.disabled = false;
      return;
    }

    // Mode Paket Bimbel
    const paketId = parseInt(val) || 0;
    const paket   = D.paket.find(p => p.id === paketId);
    if (!paket) {
      cardRing.style.display = 'none';
      btnSimpan.disabled = true;
      return;
    }

    let totalTambahan = 0;
    let rows = `<tr><td>Paket: <strong>${paket.nama_paket}</strong></td><td class="text-end">${fmt(paket.harga_paket)}</td></tr>`;
    checked.forEach(cb => {
      const biaya = parseInt(cb.dataset.biaya) || 0;
      totalTambahan += biaya;
      rows += `<tr class="text-muted small"><td class="ps-3">+ ${cb.dataset.nama}</td><td class="text-end">${fmt(biaya)}</td></tr>`;
    });
    tblRing.innerHTML = rows;
    const grand = paket.harga_paket + totalTambahan;
    totalEl.textContent = fmt(grand);
    inSnap.value  = paket.harga_paket;
    inTotal.value = totalTambahan;
    cardRing.style.display = '';
    btnSimpan.disabled = false;
  }

  function updateMapel() {
    const val       = selPaket.value;
    const jenjangId = parseInt(selSiswa.selectedOptions[0]?.dataset.jenjang_id) || 0;
    if (!val || !jenjangId) {
      cardMapel.style.display = 'none';
      hitungTotal();
      return;
    }

    const isSatuan = (val === 'satuan');

    if (isSatuan) {
      if (judulMapel) judulMapel.textContent = 'Pilih Mata Pelajaran (Les Satuan)';
      if (subMapel)   subMapel.textContent   = 'Centang 1 atau lebih mata pelajaran yang ingin dipelajari oleh siswa.';
      const semuaMapel = D.mapel.filter(m => m.jenjang_id === jenjangId);

      if (!semuaMapel.length) {
        listMapel.innerHTML = '<p class="text-muted small mb-0">Belum ada data mata pelajaran untuk jenjang ini.</p>';
      } else {
        listMapel.innerHTML = semuaMapel.map(m => `
          <div class="form-check p-2 mb-1 border rounded bg-light-subtle">
            <input class="form-check-input mapel-cb ms-1" type="checkbox"
              name="mapel_tambahan[]" id="mt${m.id}" value="${m.id}"
              data-biaya="${m.biaya_tambahan}" data-nama="${m.nama}">
            <label class="form-check-label d-flex justify-content-between align-items-center w-100 ps-2" for="mt${m.id}">
              <span class="fw-semibold text-dark">${m.nama}</span>
              <span class="badge bg-primary-subtle text-primary border">${m.biaya_tambahan > 0 ? fmt(m.biaya_tambahan) + ' / bln' : 'Gratis'}</span>
            </label>
          </div>
        `).join('');
        listMapel.querySelectorAll('.mapel-cb').forEach(cb => cb.addEventListener('change', hitungTotal));
      }
      cardMapel.style.display = '';
      hitungTotal();
      return;
    }

    // Mode Paket
    const paketId  = parseInt(val) || 0;
    const included = D.paketMapel[paketId] || [];
    const tersedia = D.mapel.filter(m => m.jenjang_id === jenjangId && !included.includes(m.id));

    if (judulMapel) judulMapel.textContent = 'Mata Pelajaran Tambahan (Opsional)';
    if (subMapel)   subMapel.innerHTML     = 'Mata pelajaran yang sudah tercakup dalam paket <strong>tidak ditampilkan</strong>. Pilih mapel tambahan di luar paket jika diperlukan.';

    if (!tersedia.length) {
      listMapel.innerHTML = '<p class="text-muted small mb-0">Semua mata pelajaran jenjang ini sudah tercakup dalam paket.</p>';
    } else {
      listMapel.innerHTML = tersedia.map(m => `
        <div class="form-check mb-1">
          <input class="form-check-input mapel-cb" type="checkbox"
            name="mapel_tambahan[]" id="mt${m.id}" value="${m.id}"
            data-biaya="${m.biaya_tambahan}" data-nama="${m.nama}">
          <label class="form-check-label" for="mt${m.id}">
            <span class="fw-semibold">${m.nama}</span>
            <span class="text-muted small ms-1">${m.biaya_tambahan > 0 ? '+' + fmt(m.biaya_tambahan) + '/bln' : '(gratis)'}</span>
          </label>
        </div>
      `).join('');
      listMapel.querySelectorAll('.mapel-cb').forEach(cb => cb.addEventListener('change', hitungTotal));
    }
    cardMapel.style.display = '';
    hitungTotal();
  }

  function updatePaket() {
    const opt = selSiswa.selectedOptions[0];
    const jenjangId = parseInt(opt?.dataset.jenjang_id) || 0;
    const jenjangKd = opt?.dataset.jenjang || '';

    // Reset
    selPaket.innerHTML = '<option value="">— Pilih program / paket —</option>';
    infoPaket.className = 'd-none alert alert-info py-2 small mb-0';
    cardMapel.style.display = 'none';
    cardRing.style.display  = 'none';
    btnSimpan.disabled = true;

    if (!jenjangId) {
      selPaket.disabled = true;
      return;
    }

    // Opsi 1: Non-Paket / Les Satuan (Selalu Tersedia untuk Semua Jenjang)
    const optSatuan = document.createElement('option');
    optSatuan.value = 'satuan';
    optSatuan.textContent = '🎯 Non-Paket / Les Satuan (Pilih Mapel Sendiri)';
    selPaket.appendChild(optSatuan);

    // Opsi 2: Paket Bimbel Bundling (Jika ada)
    const filtered = D.paket.filter(p => p.jenjang_id === jenjangId);
    const grp = document.createElement('optgroup');
    grp.label = 'Paket Bimbingan (Bundling ' + jenjangKd + ')';

    if (filtered.length > 0) {
      filtered.forEach(p => {
        const o = document.createElement('option');
        o.value = p.id;
        o.textContent = p.nama_paket + ' — ' + fmt(p.harga_paket) + '/bln';
        grp.appendChild(o);
      });
    } else {
      const oNone = document.createElement('option');
      oNone.disabled = true;
      oNone.textContent = '(Belum ada paket bundling jenjang ' + jenjangKd + ')';
      grp.appendChild(oNone);
    }
    selPaket.appendChild(grp);

    selPaket.disabled = false;
  }

  selSiswa.addEventListener('change', updatePaket);
  selPaket.addEventListener('change', function () {
    const val = selPaket.value;
    if (val === 'satuan') {
      infoPaket.innerHTML = '<i class="bi bi-info-circle me-1"></i><strong>Mode Les Satuan:</strong> Biaya per bulan murni dihitung dari jumlah mata pelajaran yang Anda centang pada bagian 3.';
      infoPaket.className = 'alert alert-primary py-2 small mb-0';
    } else {
      const paket = D.paket.find(p => p.id === parseInt(val));
      if (paket) {
        const inc = (D.paketMapel[paket.id] || []).length;
        infoPaket.textContent = paket.nama_paket + ' — ' + fmt(paket.harga_paket) + '/bln · ' + inc + ' mata pelajaran tercakup';
        infoPaket.className = 'alert alert-info py-2 small mb-0';
      } else {
        infoPaket.className = 'd-none alert alert-info py-2 small mb-0';
      }
    }
    updateMapel();
  });

  // Auto-trigger jika ada pre-select siswa
  if (selSiswa.value) { updatePaket(); }
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
