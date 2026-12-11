<?php
// Variabel dari halaman: $pageTitle, $activeMenu, $authPage (opsional), $extraCss (opsional)
$pageTitle  = $pageTitle  ?? APP_NAME;
$activeMenu = $activeMenu ?? '';
$authPage   = $authPage   ?? false;
$extraCss   = $extraCss   ?? [];
$flash      = $flash      ?? get_flash();
?>
<!doctype html>
<html lang="id" data-bs-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <meta name="base-url" content="<?= e(BASE_URL) ?>">
  <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
  <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/img/favicon.svg')) ?>">
  <script>
    (function () {
      var t = null;
      try { t = localStorage.getItem('nc-theme'); } catch (e) {}
      if (!t) { t = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'; }
      document.documentElement.setAttribute('data-bs-theme', t);
    })();
  </script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>?v=<?= filemtime(ROOT_PATH . '/assets/css/style.css') ?>">
  <link rel="stylesheet" href="<?= e(url('assets/css/components.css')) ?>?v=<?= filemtime(ROOT_PATH . '/assets/css/components.css') ?>">
<?php foreach ($extraCss as $css): ?>
  <link rel="stylesheet" href="<?= e(url($css)) ?>">
<?php endforeach; ?>
</head>
<body class="<?= $authPage ? 'auth-page' : '' ?>">
<?php if (!$authPage): ?>
<div class="app-shell">
  <?php require __DIR__ . '/sidebar.php'; ?>
  <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
  <div class="app-main">
    <?php require __DIR__ . '/navbar.php'; ?>
    <main class="content">
<?php endif; ?>
