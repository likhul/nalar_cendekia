<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/crm_queries.php';

$semua = pantau_siswa();
$cnt = ['berisiko' => 0, 'perhatian' => 0, 'aman' => 0];
foreach ($semua as $r) $cnt[$r['level']]++;

$q = input('q');
$fLevel = input('level');
if (!isset($cnt[$fLevel])) $fLevel = '';
$rows = array_values(array_filter($semua, static function (array $r) use ($q, $fLevel): bool {
    if ($fLevel !== '' && $r['level'] !== $fLevel) return false;
    return $q === '' || mb_stripos($r['nama_siswa'] . ' ' . $r['nomor_member'], $q, 0, 'UTF-8') !== false;
}));
$total = count($rows);
$perPage = 15;
$pages = max(1, (int) ceil($total / $perPage));
$page = min($pages, max(1, (int) input('page', '1')));
$tampil = array_slice($rows, ($page - 1) * $perPage, $perPage);
$qs = static fn(array $extra = []): string => http_build_query(array_filter(array_merge(['q' => $q, 'level' => $fLevel], $extra), static fn($v) => $v !== '' && $v !== null));
$kelas = ['berisiko' => 'bad', 'perhatian' => 'info', 'aman' => 'good'];
$label = ['berisiko' => 'Berisiko berhenti', 'perhatian' => 'Perlu perhatian', 'aman' => 'Aman'];
$hari = pengaturan_int('risiko_hari_tanpa_hadir', 14);

$pageTitle = 'Retensi Siswa';
$activeMenu = 'retensi';
$extraJs = ['assets/js/retensi.js'];
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head mb-3">
  <h1 class="h4 fw-bold mb-1">Retensi Siswa &amp; Pencegahan Churn</h1>
  <p class="small text-muted mb-0">Pantau keaktifan belajar siswa dan hubungi wali lebih awal sebelum memutuskan berhenti. Berisiko jika absen &gt; <?= $hari ?> hari atau menunggak SPP.</p>
</div>

<section class="stat-grid">
  <div class="card stat-card tone-blue"><span class="stat-label">Siswa aktif</span><b class="stat-value"><?= count($semua) ?></b></div>
  <div class="card stat-card tone-red"><span class="stat-label">Berisiko berhenti</span><b class="stat-value"><?= $cnt['berisiko'] ?></b></div>
  <div class="card stat-card tone-sun"><span class="stat-label">Perlu perhatian</span><b class="stat-value"><?= $cnt['perhatian'] ?></b></div>
  <div class="card stat-card tone-green"><span class="stat-label">Aman</span><b class="stat-value"><?= $cnt['aman'] ?></b></div>
</section>

<div class="card"><div class="card-body">
  <form method="get" class="row g-2 align-items-end mb-3" data-loading>
    <div class="col-12 col-lg-5"><label class="form-label small fw-semibold mb-1" for="q">Cari</label>
      <input type="search" class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama siswa atau nomor member"></div>
    <div class="col-6 col-lg-3"><label class="form-label small fw-semibold mb-1" for="level">Indikator</label>
      <select class="form-select" id="level" name="level" onchange="this.form.submit()"><option value="">Semua</option>
        <?php foreach ($label as $k => $lbl): ?><option value="<?= $k ?>" <?= $fLevel === $k ? 'selected' : '' ?>><?= $lbl ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-lg-4 d-flex gap-2 align-items-center"><button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-search me-1"></i>Cari</button>
      <?php if ($q !== '' || $fLevel !== ''): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('retensi/index.php')) ?>">Reset</a><?php endif; ?>
      <span class="small text-muted ms-auto"><?= $total ?> siswa</span></div>
  </form>

  <?php if (!$tampil): ?><div class="empty-state"><i class="bi bi-heart-pulse"></i>Tidak ada siswa yang cocok.</div><?php else: ?>
  <div class="table-wrap"><table class="table table-pro align-middle">
    <thead><tr><th>Siswa</th><th>Indikator</th><th>Terakhir hadir</th><th class="text-end">Hadir 30 hari</th><th>Catatan</th><th>Terakhir dihubungi</th><th class="text-end">Aksi</th></tr></thead><tbody>
    <?php foreach ($tampil as $r): ?>
      <tr>
        <td>
          <div class="d-flex align-items-center gap-2">
            <span class="avatar-circle <?= $r['level'] === 'berisiko' ? 'bg-danger-subtle text-danger' : '' ?>"><?= e(mb_strtoupper(mb_substr($r['nama_siswa'], 0, 2))) ?></span>
            <div>
              <a class="fw-bold text-decoration-none text-dark hover-primary" href="<?= e(url('pelanggan/detail.php?id=' . (int) $r['id'])) ?>">
                <?= e($r['nama_siswa']) ?>
              </a>
              <div class="small text-muted"><?= e($r['jenjang']) ?><?php if ($r['nama_level']): ?> &middot; <span class="pill <?= e(strtolower($r['nama_level'])) ?>"><?= e($r['nama_level']) ?></span><?php endif; ?></div>
            </div>
          </div>
        </td>
        <td><span class="pill <?= $kelas[$r['level']] ?>"><?= $label[$r['level']] ?></span></td>
        <td class="text-nowrap"><?php if ($r['terakhir_hadir']): ?><?= e(tanggal_id($r['terakhir_hadir'])) ?><div class="small text-muted"><?= (int) $r['hari_absen'] ?> hari lalu</div><?php else: ?><span class="text-muted">Belum pernah</span><?php endif; ?></td>
        <td class="text-end fw-semibold"><?= (int) $r['hadir_30'] ?></td>
        <td><?php foreach ($r['alasan'] as $a): ?><span class="pill <?= $r['level'] === 'berisiko' ? 'bad' : '' ?> me-1 mb-1"><?= e($a) ?></span><?php endforeach; ?><?= $r['alasan'] ? '' : '<span class="text-muted">-</span>' ?></td>
        <td class="text-nowrap small"><?= $r['kontak_terakhir'] ? e(tanggal_id($r['kontak_terakhir'])) : '<span class="text-muted">Belum pernah</span>' ?></td>
        <td class="text-end text-nowrap">
          <div class="action-btns justify-content-end">
            <a class="btn-action btn-action-success" href="<?= e(wa_link_pesan($r['no_telepon'], "Halo Ayah/Bunda " . ($r['nama_wali'] ?: 'Wali Murid') . " 👋✨\nSalam hangat dari Bimbel Nalar Cendekia.\n\nKami memperhatikan ananda *" . $r['nama_siswa'] . "* sudah beberapa hari belum hadir di sesi bimbingan. Apakah ananda sedang berhalangan atau ada kendala yang bisa kami bantu? 😊📚\n\nMohon kabari kami ya Ayah/Bunda, terima kasih! 🙏")) ?>" target="_blank" rel="noopener noreferrer" title="WhatsApp <?= e($r['nama_wali']) ?>"><i class="bi bi-whatsapp"></i></a>
            <button type="button" class="btn-action btn-action-primary" data-bs-toggle="modal" data-bs-target="#tlModal" data-id="<?= (int) $r['id'] ?>" data-nama="<?= e($r['nama_siswa']) ?>" title="Catat tindak lanjut"><i class="bi bi-chat-dots"></i></button>
            <button type="button" class="btn-action btn-action-danger" data-bs-toggle="modal" data-bs-target="#berhentiModal" data-id="<?= (int) $r['id'] ?>" data-nama="<?= e($r['nama_siswa']) ?>" title="Nyatakan berhenti"><i class="bi bi-box-arrow-right"></i></button>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php if ($pages > 1): ?>
  <nav class="mt-3" aria-label="Halaman"><ul class="pagination pagination-sm justify-content-center mb-0">
    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="?<?= e($qs(['page' => $page - 1])) ?>">&laquo;</a></li>
    <?php for ($i = 1; $i <= $pages; $i++): ?><li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= e($qs(['page' => $i])) ?>"><?= $i ?></a></li><?php endfor; ?>
    <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>"><a class="page-link" href="?<?= e($qs(['page' => $page + 1])) ?>">&raquo;</a></li>
  </ul></nav>
  <?php endif; ?>
  <?php endif; ?>
</div></div>

<div class="modal fade" id="tlModal" tabindex="-1" aria-labelledby="tlJudul" aria-hidden="true"><div class="modal-dialog modal-dialog-centered">
  <form method="post" action="<?= e(url('retensi/proses.php')) ?>" class="modal-content needs-validation" data-loading novalidate>
    <?= csrf_field() ?><input type="hidden" name="aksi" value="tindak_lanjut"><input type="hidden" name="pelanggan_id" id="tlId"><input type="hidden" name="kembali_qs" value="<?= e($qs(['page' => $page > 1 ? $page : ''])) ?>">
    <div class="modal-header border-0 pb-0"><h2 class="modal-title h5" id="tlJudul">Catat tindak lanjut</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
    <div class="modal-body">
      <p class="fw-bold mb-3" id="tlNama"></p>
      <div class="mb-3"><label class="form-label fw-semibold small" for="tlJenis">Cara menghubungi</label>
        <select class="form-select" id="tlJenis" name="jenis" required><?php foreach (['WhatsApp', 'Telepon', 'Langsung', 'Media Sosial', 'Pertanyaan'] as $j): ?><option><?= $j ?></option><?php endforeach; ?></select></div>
      <div><label class="form-label fw-semibold small" for="tlCatatan">Catatan tindak lanjut</label>
        <textarea class="form-control" id="tlCatatan" name="catatan" rows="3" minlength="3" maxlength="1000" required></textarea><div class="invalid-feedback">Catatan wajib diisi (minimal 3 karakter).</div></div>
    </div>
    <div class="modal-footer border-0 pt-0"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary" type="submit">Simpan</button></div>
  </form></div></div>

<div class="modal fade" id="berhentiModal" tabindex="-1" aria-labelledby="bhJudul" aria-hidden="true"><div class="modal-dialog modal-dialog-centered">
  <form method="post" action="<?= e(url('retensi/proses.php')) ?>" class="modal-content" data-loading>
    <?= csrf_field() ?><input type="hidden" name="aksi" value="berhenti"><input type="hidden" name="pelanggan_id" id="bhId">
    <div class="modal-header border-0 pb-0"><h2 class="modal-title h5" id="bhJudul">Nyatakan siswa berhenti</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
    <div class="modal-body">
      <p class="mb-3"><b id="bhNama"></b> akan berstatus tidak aktif dan masuk daftar Winback. Riwayat presensi, pembayaran, dan poinnya tetap tersimpan.</p>
      <div class="mb-3"><label class="form-label fw-semibold small" for="bhAlasan">Alasan berhenti</label>
        <select class="form-select" id="bhAlasan" name="alasan_berhenti" required><?php foreach (ALASAN_BERHENTI as $a): ?><option <?= $a === 'Belum diketahui' ? 'selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?></select></div>
      <div><label class="form-label fw-semibold small" for="bhCatatan">Catatan (opsional)</label><textarea class="form-control" id="bhCatatan" name="catatan" rows="2" maxlength="500"></textarea></div>
    </div>
    <div class="modal-footer border-0 pt-0"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-danger" type="submit">Nyatakan berhenti</button></div>
  </form></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>