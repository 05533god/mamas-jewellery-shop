<?php
require_once __DIR__ . '/includes/auth.php';

if ($u = currentUser()) {
    redirect($u['role_slug'] === 'customer' ? 'index.php' : 'dashboard.php');
}

$managerRoles = ['inventory_manager', 'sales_attendant', 'goldsmith', 'manager'];
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $res = attemptLogin($_POST['identifier'] ?? '', $_POST['password'] ?? '', $managerRoles);
    if ($res['ok']) {
        setFlash('success', 'Welcome back to Mama\'s Jewelry Shop Management System.');
        redirect('dashboard.php');
    }
    $error = $res['error'];
}
$flashes = getFlashes();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manager &amp; Staff Portal | <?= e(setting('app_name', APP_NAME)) ?></title>
  <?php include __DIR__ . '/includes/pwa_head.php'; ?>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
  <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="auth-body">
  <div class="card auth-card bg-white p-4 p-md-5">
    <div class="text-center mb-4">
      <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3"
           style="width:64px;height:64px;background:linear-gradient(135deg,#0B132B,#1C2541);color:#D4AF37;border:2px solid #D4AF37;font-size:1.65rem;">
        <i class="fas fa-user-shield"></i>
      </div>
      <div class="mb-2">
        <span class="badge rounded-pill bg-dark text-warning border border-warning">
          Manager &amp; Staff Portal
        </span>
      </div>
      <h2 class="fw-bold mb-1" style="color:#0B132B;"><?= e(setting('shop_name', "Mama's Jewelry Shop")) ?></h2>
      <p class="text-muted small mb-0">Authorized Managers &amp; Staff &bull; Kumasi, Ghana</p>
    </div>

    <?php foreach ($flashes as $f): ?>
      <div class="alert alert-<?= e($f['type']) ?> py-2 small"><?= e($f['message']) ?></div>
    <?php endforeach; ?>

    <?php if ($error): ?>
      <div class="alert alert-danger py-2 small"><i class="fas fa-circle-exclamation me-1"></i><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="">
      <?= csrfField() ?>
      <div class="mb-3">
        <label class="form-label fw-semibold small">Manager / Staff Username or Email</label>
        <div class="input-group">
          <span class="input-group-text bg-light"><i class="fas fa-id-badge text-muted"></i></span>
          <input type="text" name="identifier" class="form-control" placeholder="e.g. abena_inventory" value="<?= e($_POST['identifier'] ?? '') ?>" required autofocus>
        </div>
      </div>

      <div class="mb-4">
        <label class="form-label fw-semibold small">Password</label>
        <div class="input-group">
          <span class="input-group-text bg-light"><i class="fas fa-lock text-muted"></i></span>
          <input type="password" name="password" id="passwordInput" class="form-control" placeholder="Enter staff password" required>
          <button class="btn btn-outline-secondary" type="button" id="togglePassword" aria-label="Show or hide password">
            <i class="fas fa-eye"></i>
          </button>
        </div>
      </div>

      <button type="submit" class="btn btn-dark w-100 py-2 mb-3 fw-semibold" style="border:1px solid #D4AF37;color:#F5D76E;">
        <i class="fas fa-shield-halved me-2"></i>Sign In to Management System
      </button>
    </form>

    <div class="text-center small mb-3">
      <a href="<?= e(url('index.php')) ?>" class="text-muted text-decoration-none"><i class="fas fa-store me-1"></i>Storefront</a>
    </div>

    <?php if (setting('show_demo_accounts', '1') === '1'): ?>
    <div class="border-top pt-3">
      <button class="btn btn-sm btn-outline-secondary w-100" type="button" data-bs-toggle="collapse" data-bs-target="#demoCreds">
        <i class="fas fa-key me-1"></i> View Manager &amp; Staff Demo Accounts (Password: <code>Password123!</code>)
      </button>
      <div class="collapse mt-2" id="demoCreds">
        <div class="bg-light p-2 rounded small d-grid gap-1">
          <div class="text-muted mb-1" style="font-size:0.75rem;">Click an account to auto-fill credentials:</div>
          <button type="button" class="btn btn-sm btn-outline-dark text-start demo-fill-btn" data-user="abena_inventory"><strong>Inventory Mgr:</strong> <code>abena_inventory</code></button>
          <button type="button" class="btn btn-sm btn-outline-dark text-start demo-fill-btn" data-user="kwame_sales"><strong>Sales Attendant:</strong> <code>kwame_sales</code></button>
          <button type="button" class="btn btn-sm btn-outline-dark text-start demo-fill-btn" data-user="kofi_goldsmith"><strong>Goldsmith:</strong> <code>kofi_goldsmith</code></button>
        </div>
      </div>
    </div>
    <?php endif; ?>
  </div>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="<?= e(url('assets/js/pwa.js')) ?>"></script>
  <script>
    (function () {
      const pwInput = document.getElementById('passwordInput');
      const toggleBtn = document.getElementById('togglePassword');
      if (pwInput && toggleBtn) {
        toggleBtn.addEventListener('click', function () {
          const show = pwInput.type === 'password';
          pwInput.type = show ? 'text' : 'password';
          const icon = toggleBtn.querySelector('i');
          if (icon) {
            icon.classList.toggle('fa-eye', !show);
            icon.classList.toggle('fa-eye-slash', show);
          }
        });
      }
      const idInput = document.querySelector('input[name="identifier"]');
      document.querySelectorAll('.demo-fill-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
          if (idInput) idInput.value = btn.getAttribute('data-user') || '';
          if (pwInput) pwInput.value = 'Password123!';
        });
      });
    })();
  </script>
</body>
</html>
