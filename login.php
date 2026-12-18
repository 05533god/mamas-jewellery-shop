<?php
require_once __DIR__ . '/includes/auth.php';

if ($u = currentUser()) {
    redirect($u['role_slug'] === 'customer' ? 'index.php' : 'dashboard.php');
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $res = attemptLogin($_POST['identifier'] ?? '', $_POST['password'] ?? '', ['manager']);
    if ($res['ok']) {
        setFlash('success', 'Welcome back, Administrator.');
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
  <title>Admin Login | <?= e(setting('app_name', APP_NAME)) ?></title>
  <?php include __DIR__ . '/includes/pwa_head.php'; ?>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
  <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
  <style>
    body.auth-body {
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 1.5rem;
      background: radial-gradient(circle at top right, #1C2541 0%, #0B132B 70%);
      font-family: 'Inter', sans-serif;
    }
    .admin-auth-card {
      width: 100%;
      max-width: 440px;
      background: #121A33 !important;
      color: #F8FAFC;
      border: 1px solid rgba(212, 175, 55, 0.38);
      border-radius: 22px;
      box-shadow: 0 24px 60px rgba(0, 0, 0, 0.45);
    }
    .admin-auth-card .shop-title {
      font-family: 'Playfair Display', serif;
      color: #FFFFFF;
      font-weight: 700;
    }
    .admin-auth-card .form-label {
      color: #E2E8F0;
    }
    .admin-auth-card .form-control {
      background: #FFFFFF;
      color: #0F172A;
      border-color: rgba(212, 175, 55, 0.35);
    }
    .admin-auth-card .input-group-text {
      background: #1E293B;
      color: #D4AF37;
      border-color: rgba(212, 175, 55, 0.35);
    }
    .btn-admin-gold {
      background: linear-gradient(135deg, #D4AF37, #B89122);
      color: #0B132B;
      font-weight: 700;
      border: none;
      border-radius: 12px;
    }
    .btn-admin-gold:hover {
      background: linear-gradient(135deg, #E2BE48, #C9A227);
      color: #0B132B;
    }
  </style>
</head>
<body class="auth-body">
  <div class="card admin-auth-card p-4 p-md-5">
    <div class="text-center mb-4">
      <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3"
           style="width:66px;height:66px;background:linear-gradient(135deg,#D4AF37,#B89122);color:#0B132B;font-size:1.7rem;box-shadow:0 8px 24px rgba(212,175,55,0.35);">
        <i class="fas fa-crown"></i>
      </div>
      <div class="mb-2">
        <span class="badge rounded-pill px-3 py-1" style="background:rgba(212,175,55,0.16);color:#F5D76E;border:1px solid rgba(212,175,55,0.45);">
          Admin Portal
        </span>
      </div>
      <h2 class="shop-title mb-1"><?= e(setting('shop_name', "Mama's Jewelry Shop")) ?></h2>
      <p class="small mb-0" style="color:#94A3B8;">System Administrator Sign In &bull; Kumasi, Ghana</p>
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
        <label class="form-label fw-semibold small">Admin Username or Email</label>
        <div class="input-group">
          <span class="input-group-text"><i class="fas fa-user-shield"></i></span>
          <input type="text" name="identifier" class="form-control" placeholder="e.g. mama_owner" value="<?= e($_POST['identifier'] ?? '') ?>" required autofocus>
        </div>
      </div>

      <div class="mb-4">
        <label class="form-label fw-semibold small">Password</label>
        <div class="input-group">
          <span class="input-group-text"><i class="fas fa-lock"></i></span>
          <input type="password" name="password" id="passwordInput" class="form-control" placeholder="Enter admin password" required>
          <button class="btn btn-outline-light" type="button" id="togglePassword" aria-label="Show or hide password" style="border-color:rgba(212,175,55,0.35);">
            <i class="fas fa-eye"></i>
          </button>
        </div>
      </div>

      <button type="submit" class="btn btn-admin-gold w-100 py-2 mb-3">
        <i class="fas fa-shield-halved me-2"></i>Sign In as Administrator
      </button>
    </form>

    <div class="text-center small pt-2 border-top" style="border-color:rgba(255,255,255,0.12) !important;">
      <a href="<?= e(url('index.php')) ?>" class="text-decoration-none" style="color:#CBD5E1;">
        <i class="fas fa-store me-1" style="color:#D4AF37;"></i>Back to Storefront
      </a>
    </div>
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
    })();
  </script>
</body>
</html>
