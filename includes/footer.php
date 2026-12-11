<?php
// Variabel dari halaman: $authPage (opsional), $extraJs (opsional, berisi path atau URL)
$authPage = $authPage ?? false;
$extraJs  = $extraJs  ?? [];
$flash    = $flash    ?? get_flash();
?>
<?php if (!$authPage): ?>
    </main>
    <footer class="app-footer">&copy; <?= date('Y') ?> <?= e(APP_NAME) ?></footer>
  </div>
</div>
<?php endif; ?>

<div class="toast-stack" id="toastStack" aria-live="polite"></div>
<div class="loading-overlay" id="loadingOverlay" hidden>
  <div class="spinner-border text-primary" role="status"><span class="visually-hidden">Memuat...</span></div>
</div>

<div class="modal fade" id="confirmModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header border-0 pb-0">
        <h2 class="modal-title h5">Konfirmasi</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body" id="confirmMessage"></div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="button" class="btn btn-danger" id="confirmOk">Ya, lanjutkan</button>
      </div>
    </div>
  </div>
</div>

<?php if ($flash): ?>
<div id="flashData" data-type="<?= e($flash['type']) ?>" data-message="<?= e($flash['message']) ?>" hidden></div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url('assets/js/app.js')) ?>?v=<?= file_exists(ROOT_PATH . '/assets/js/app.js') ? filemtime(ROOT_PATH . '/assets/js/app.js') : '1.0' ?>"></script>
<script src="<?= e(url('assets/js/autocomplete.js')) ?>?v=<?= file_exists(ROOT_PATH . '/assets/js/autocomplete.js') ? filemtime(ROOT_PATH . '/assets/js/autocomplete.js') : '1.0' ?>"></script>
<?php foreach ($extraJs as $js): ?>
<script src="<?= e(preg_match('#^https?://#', $js) ? $js : url($js)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
