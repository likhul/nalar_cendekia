<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/crm_queries.php';

$pdo = db();
$id = (int) input('id');
$stmt = $pdo->prepare('SELECT w.*, p.nama_siswa, p.jenjang, p.sekolah, p.nama_wali, p.no_telepon, p.status AS siswa_status, p.tanggal_daftar, pr.nama_paket AS nama_program
                         FROM winback w JOIN pelanggan p ON p.id = w.pelanggan_id LEFT JOIN paket_bimbel pr ON pr.id = p.program_id WHERE w.id = ?');
$stmt->execute([$id]);
$w = $stmt->fetch();
if (!$w) {
    set_flash('danger', 'Data winback tidak ditemukan.');
    redirect('winback/index.php');
}
$pid = (int) $w['pelanggan_id'];

$stmt = $pdo->prepare("SELECT COUNT(*) AS hadir, MAX(tanggal) AS terakhir FROM presensi WHERE pelanggan_id = ? AND status = 'hadir'");
$stmt->execute([$pid]);
$pres = $stmt->fetch();
$stmt = $pdo->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(jumlah_bayar), 0) AS total FROM pembayaran WHERE pelanggan_id = ? AND status = 'lunas'");
$stmt->execute([$pid]);
$bayar = $stmt->fetch();
$stmt = $pdo->prepare('SELECT m.nomor_member, m.saldo_poin, l.nama_level, l.diskon_persen FROM membership m JOIN level_member l ON l.id = m.level_id WHERE m.pelanggan_id = ?');
$stmt->execute([$pid]);
$member = $stmt->fetch();
$stmt = $pdo->prepare('SELECT i.*, u.nama AS petugas FROM interaksi i LEFT JOIN users u ON u.id = i.dicatat_oleh WHERE i.pelanggan_id = ? ORDER BY i.tanggal DESC, i.id DESC');
$stmt->execute([$pid]);
$interaksi = $stmt->fetchAll();
$stmt = $pdo->prepare('SELECT * FROM winback WHERE pelanggan_id = ? AND id <> ? ORDER BY id DESC');
$stmt->execute([$pid, $id]);
$lain = $stmt->fetchAll();

$selesai = $w['status_tindak_lanjut'] === 'Kembali Aktif';
$bisaAktif = !$selesai && $w['siswa_status'] === 'tidak_aktif';
$kelas = ['Belum Dihubungi' => 'bad', 'Sudah Dihubungi' => 'info', 'Kembali Aktif' => 'good', 'Tidak Berminat' => ''];

$pageTitle = 'Detail Winback';
$activeMenu = 'winback';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="page-head mb-0">
    <div class="d-flex align-items-center gap-2">
      <span class="avatar-circle" style="width: 40px; height: 40px; font-size: 0.9rem;"><?= e(mb_strtoupper(mb_substr($w['nama_siswa'], 0, 2))) ?></span>
      <div>
        <h1 class="h4 fw-bold mb-0"><?= e($w['nama_siswa']) ?></h1>
        <p class="small text-muted mb-0"><?= e($w['jenjang']) ?> &middot; berhenti <?= e(tanggal_id($w['tanggal_berhenti'])) ?> &middot; <span class="pill <?= $kelas[$w['status_tindak_lanjut']] ?>"><?= e($w['status_tindak_lanjut']) ?></span></p>
      </div>
    </div>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-secondary" href="<?= e(url('winback/index.php')) ?>"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
    <a class="btn btn-outline-success" href="<?= e(wa_link_pesan($w['no_telepon'], "Halo Ayah/Bunda " . ($w['nama_wali'] ?: 'Wali Murid') . " 👋✨\nSalam rindu dari Bimbel Nalar Cendekia!\n\nBagaimana kabar ananda *" . $w['nama_siswa'] . "* saat ini? Kami ingin mengabarkan bahwa saat ini ada promo & program bimbingan belajar baru yang sangat cocok untuk mendukung prestasi ananda 🌟📚\n\nBila Ayah/Bunda berkenan, kami sangat senang bisa menyambut ananda kembali belajar bersama kami. Silakan balas pesan ini untuk info lebih lanjut ya 😊🙏")) ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-whatsapp me-1"></i>WhatsApp</a>
    <a class="btn btn-outline-primary" href="<?= e(url('pelanggan/detail.php?id=' . $pid)) ?>">Data siswa</a>
    <?php if ($bisaAktif): ?>
    <form method="post" action="<?= e(url('winback/proses.php')) ?>" data-loading data-confirm="Aktifkan kembali <?= e($w['nama_siswa']) ?> sebagai siswa aktif?">
      <?= csrf_field() ?><input type="hidden" name="aksi" value="aktifkan"><input type="hidden" name="id" value="<?= $id ?>">
      <button class="btn btn-primary" type="submit"><i class="bi bi-person-check me-1"></i>Aktifkan kembali</button>
    </form>
    <?php endif; ?>
  </div>
</div>

<section class="row g-3">
  <div class="col-lg-5"><div class="card h-100"><div class="card-body">
    <h2 class="h5">Riwayat siswa</h2>
    <dl class="detail-list">
      <dt>Orang tua/wali</dt><dd><?= e($w['nama_wali']) ?> (<?= e($w['no_telepon']) ?>)</dd>
      <dt>Program</dt><dd><?= e($w['nama_program'] ?? '-') ?></dd>
      <dt>Bergabung</dt><dd><?= e(tanggal_id($w['tanggal_daftar'])) ?></dd>
      <dt>Kehadiran</dt><dd><?= (int) $pres['hadir'] ?> kali<?= $pres['terakhir'] ? ', terakhir ' . e(tanggal_id($pres['terakhir'])) : '' ?></dd>
      <dt>Pembayaran</dt><dd><?= (int) $bayar['n'] ?> tagihan lunas (<?= e(rupiah($bayar['total'])) ?>)</dd>
      <dt>Membership</dt><dd><?php if ($member): ?><span class="pill <?= e(strtolower($member['nama_level'])) ?>"><?= e($member['nama_level']) ?></span> <?= e($member['nomor_member']) ?>, saldo <b><?= (int) $member['saldo_poin'] ?> poin</b> masih tersimpan<?php else: ?>Bukan member<?php endif; ?></dd>
    </dl>
    <?php if ($member && (int) $member['saldo_poin'] > 0 && !$selesai): ?><div class="alert alert-info small mb-0 mt-3">Saldo poin dan level member bisa dijadikan alasan untuk mengajak kembali.</div><?php endif; ?>
  </div></div></div>

  <div class="col-lg-7"><div class="card h-100"><div class="card-body">
    <h2 class="h5">Status tindak lanjut</h2>
    <?php if ($selesai): ?><div class="alert alert-success mb-0">Siswa ini sudah kembali aktif. Catatan winback tersimpan sebagai riwayat.</div><?php else: ?>
    <form method="post" action="<?= e(url('winback/proses.php')) ?>" class="row g-3" data-loading>
      <?= csrf_field() ?><input type="hidden" name="aksi" value="update"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="col-md-6"><label class="form-label fw-semibold small" for="alasan_berhenti">Alasan berhenti</label>
        <select class="form-select" id="alasan_berhenti" name="alasan_berhenti"><?php foreach (ALASAN_BERHENTI as $a): ?><option <?= $w['alasan_berhenti'] === $a ? 'selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-6"><label class="form-label fw-semibold small" for="status_tindak_lanjut">Tindak lanjut</label>
        <select class="form-select" id="status_tindak_lanjut" name="status_tindak_lanjut"><?php foreach (['Belum Dihubungi', 'Sudah Dihubungi', 'Tidak Berminat'] as $s): ?><option <?= $w['status_tindak_lanjut'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select></div>
      <div class="col-12"><label class="form-label fw-semibold small" for="catatan">Catatan</label><textarea class="form-control" id="catatan" name="catatan" rows="3" maxlength="1000"><?= e($w['catatan'] ?? '') ?></textarea></div>
      <div class="col-12"><button class="btn btn-primary" type="submit">Simpan</button> <span class="small text-muted ms-2">Status "Kembali Aktif" terisi otomatis lewat tombol Aktifkan kembali.</span></div>
    </form>
    <?php endif; ?>
  </div></div></div>
</section>

<section class="row g-3">
  <div class="col-12"><div class="card"><div class="card-body">
    <h2 class="h5">Catatan komunikasi</h2>
    <?php if (!$selesai): ?>
    <form method="post" action="<?= e(url('winback/proses.php')) ?>" class="row g-2 mb-3 needs-validation" data-loading novalidate>
      <?= csrf_field() ?><input type="hidden" name="aksi" value="komunikasi"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="col-sm-3"><select class="form-select" name="jenis" aria-label="Jenis komunikasi" required><?php foreach (['WhatsApp', 'Telepon', 'Langsung', 'Media Sosial', 'Pertanyaan'] as $j): ?><option><?= $j ?></option><?php endforeach; ?></select></div>
      <div class="col-sm-7"><input type="text" class="form-control" name="catatan" minlength="3" maxlength="1000" placeholder="Hasil komunikasi dengan siswa/orang tua" aria-label="Catatan komunikasi" required></div>
      <div class="col-sm-2"><button class="btn btn-outline-primary w-100" type="submit">Catat</button></div>
    </form>
    <?php endif; ?>
    <?php if (!$interaksi): ?><div class="empty-state"><i class="bi bi-chat-dots"></i>Belum ada komunikasi tercatat.</div><?php else: ?>
    <div class="table-wrap"><table class="table table-pro"><thead><tr><th>Waktu</th><th>Jenis</th><th>Catatan</th><th>Dicatat oleh</th></tr></thead><tbody>
      <?php foreach ($interaksi as $i): ?><tr><td class="text-nowrap"><?= e(tanggal_id($i['tanggal'], true)) ?></td><td><?= e($i['jenis']) ?></td><td><?= e($i['catatan']) ?></td><td class="small"><?= e($i['petugas'] ?? '-') ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
  </div></div></div>
  <?php if ($lain): ?>
  <div class="col-12"><div class="card"><div class="card-body">
    <h2 class="h5">Riwayat berhenti lainnya</h2>
    <div class="table-wrap"><table class="table table-pro"><thead><tr><th>Berhenti</th><th>Alasan</th><th>Tindak lanjut</th></tr></thead><tbody>
      <?php foreach ($lain as $o): ?><tr><td><a href="<?= e(url('winback/detail.php?id=' . (int) $o['id'])) ?>"><?= e(tanggal_id($o['tanggal_berhenti'])) ?></a></td><td><?= e($o['alasan_berhenti']) ?></td><td><span class="pill <?= $kelas[$o['status_tindak_lanjut']] ?>"><?= e($o['status_tindak_lanjut']) ?></span></td></tr><?php endforeach; ?>
    </tbody></table></div>
  </div></div></div>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>