<?php
if (!isset($pageTitle)) {
    $pageTitle = setting('app_name', APP_NAME);
}
$user = currentUser();
$flashes = getFlashes();
$currentScript = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$isDashboardPage = str_ends_with($currentScript, '/dashboard.php');

// Unread notification count for logged-in user
$unreadNotifCount = 0;
if ($user) {
    try {
        $pdo = getDB();
        if ($user['role_slug'] === 'customer' && !empty($user['customer_id'])) {
            $nStmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE (user_id = ? OR customer_id = ?) AND is_read = 0');
            $nStmt->execute([$user['id'], $user['customer_id']]);
        } else {
            $nStmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE (user_id = ? OR (user_id IS NULL AND customer_id IS NULL)) AND is_read = 0');
            $nStmt->execute([$user['id']]);
        }
        $unreadNotifCount = (int) $nStmt->fetchColumn();
    } catch (Throwable $e) {
        $unreadNotifCount = 0;
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?> | <?= e(setting('app_name', APP_NAME)) ?></title>
  <?php include __DIR__ . '/pwa_head.php'; ?>
  <script>
    (function () {
      if (localStorage.getItem('mjs_theme') === 'light') {
        document.documentElement.setAttribute('data-bs-theme', 'light');
      }
    })();
  </script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
  <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body>
<script>
  if (localStorage.getItem('mjs_theme') === 'light') {
    document.body.classList.add('mjs-light');
  }
</script>
<div class="mjs-wrapper">
  <?php include __DIR__ . '/sidebar.php'; ?>
  <div id="mjsSidebarBackdrop" class="mjs-sidebar-backdrop"></div>

  <div class="mjs-main">
    <header class="mjs-topbar <?= $isDashboardPage ? '' : 'mjs-topbar-inner-page' ?> no-print">
      <div class="d-flex align-items-center gap-3">
        <button id="mjsSidebarToggle" class="btn btn-sm btn-outline-secondary d-lg-none" type="button" aria-label="Toggle Menu">
          <?= svgIcon('menu', 18) ?>
        </button>
        <?php if (!$isDashboardPage): ?>
        <div>
          <h5 class="mb-0 fw-bold text-dark"><?= e($pageTitle) ?></h5>
          <small class="text-muted d-none d-sm-inline-flex align-items-center gap-1"><?= svgIcon('pin', 13, 'text-gold') ?><?= e(setting('shop_location', SHOP_LOCATION)) ?></small>
        </div>
        <?php endif; ?>
      </div>

      <?php if ($user): ?>
      <div class="d-flex align-items-center gap-2 ms-auto">
        <button id="mjsInstallBtn" type="button" class="btn btn-sm btn-outline-warning rounded-pill px-3 d-none align-items-center gap-1" title="Install App">
          <i class="fas fa-download"></i>
          <span class="d-none d-sm-inline">Install App</span>
        </button>
        <a href="<?= e(url('modules/reports/notifications.php')) ?>" class="btn btn-sm btn-light position-relative rounded-pill px-3 d-inline-flex align-items-center" title="Notifications">
          <?= svgIcon('bell', 16) ?>
          <?php if ($unreadNotifCount > 0): ?>
            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
              <?= $unreadNotifCount > 99 ? '99+' : $unreadNotifCount ?>
            </span>
          <?php endif; ?>
        </a>

        <?php if (!$isDashboardPage): ?>
        <div class="dropdown">
          <button class="btn btn-sm btn-light dropdown-toggle d-flex align-items-center gap-2 rounded-pill px-3" type="button" data-bs-toggle="dropdown">
            <?= svgIcon('user', 16) ?>
            <span class="d-none d-md-inline fw-semibold" style="font-size:.82rem;"><?= e($user['full_name']) ?></span>
          </button>
          <ul class="dropdown-menu dropdown-menu-end shadow-sm">
            <li><span class="dropdown-item-text small text-muted"><?= e($user['role_name']) ?> (<?= e($user['username']) ?>)</span></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="<?= e(url('dashboard.php')) ?>">Dashboard</a></li>
            <li><a class="dropdown-item text-danger" href="<?= e(url('logout.php')) ?>">Sign Out</a></li>
          </ul>
        </div>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </header>

    <main class="mjs-content">
      <?php foreach ($flashes as $f): ?>
        <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show alert-auto-dismiss no-print" role="alert">
          <?= e($f['message']) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endforeach; ?>
