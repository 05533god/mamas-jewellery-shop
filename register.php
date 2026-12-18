<?php
require_once __DIR__ . '/includes/auth.php';

if (currentUser()) {
    redirect('dashboard.php');
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $fullName = trim($_POST['full_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $phone    = trim($_POST['phone'] ?? '');
    $address  = trim($_POST['address'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';
    $consent  = isset($_POST['consent']);

    if ($fullName === '' || $username === '' || $email === '' || $phone === '') {
        $errors[] = 'All required fields must be completed.';
    }
    if ($username !== '' && !preg_match('/^[a-zA-Z0-9_.-]{3,60}$/', $username)) {
        $errors[] = 'Username must be 3-60 characters and contain only letters, numbers, underscores, dots, or hyphens.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($pwErr = validatePasswordPolicy($password)) {
        $errors[] = $pwErr;
    }
    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }
    if (!$consent) {
        $errors[] = 'You must consent to data processing under Ghana Data Protection Act, 2012 (Act 843).';
    }

    if (empty($errors)) {
        $pdo = getDB();
        $dup = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ? OR email = ?');
        $dup->execute([$username, $email]);
        $custDup = $pdo->prepare('SELECT COUNT(*) FROM customers WHERE phone = ? OR email = ?');
        $custDup->execute([$phone, $email]);
        if ((int) $dup->fetchColumn() > 0) {
            $errors[] = 'Username or email is already registered.';
        } elseif ((int) $custDup->fetchColumn() > 0) {
            $errors[] = 'A customer profile with this phone number or email already exists. Please contact the shop to link your account.';
        } else {
            try {
                $pdo->beginTransaction();
                $roleId = (int) $pdo->query("SELECT id FROM roles WHERE slug = 'customer' LIMIT 1")->fetchColumn();
                $hash = password_hash($password, PASSWORD_BCRYPT);

                $uStmt = $pdo->prepare(
                    'INSERT INTO users (role_id, full_name, username, email, phone, password_hash, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $uStmt->execute([$roleId, $fullName, $username, $email, $phone, $hash, 'active']);
                $userId = (int) $pdo->lastInsertId();

                $custCode = generateCode('CUST', 'customers', 'customer_code');
                $cStmt = $pdo->prepare(
                    'INSERT INTO customers (user_id, customer_code, full_name, phone, email, address, city, consent_data_processing, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)'
                );
                $cStmt->execute([$userId, $custCode, $fullName, $phone, $email, $address, 'Kumasi', $userId]);

                $pdo->commit();
                logAudit($userId, 'CUSTOMER_REGISTERED', 'users', $userId, "Self-registered customer {$custCode}");
                setFlash('success', 'Registration successful! You can now sign in.');
                redirect('login.php');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Customer registration failed: ' . $e->getMessage());
                $errors[] = 'Registration failed due to a system error. Please try again.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Customer Registration | <?= e(setting('app_name', APP_NAME)) ?></title>
  <?php include __DIR__ . '/includes/pwa_head.php'; ?>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
  <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="auth-body">
  <div class="card auth-card bg-white p-4 p-md-5" style="max-width:540px;">
    <div class="text-center mb-4">
      <h3 class="fw-bold mb-1" style="color:#0B132B;"><i class="fas fa-gem text-gold me-2"></i>Customer Registration</h3>
      <p class="text-muted small mb-0">Create your <?= e(setting('shop_name', "Mama's Jewelry Shop")) ?> account</p>
    </div>

    <?php if (!empty($errors)): ?>
      <div class="alert alert-danger small">
        <ul class="mb-0 ps-3">
          <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <form method="POST" action="">
      <?= csrfField() ?>
      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Full Name *</label>
          <input type="text" name="full_name" class="form-control" value="<?= e($_POST['full_name'] ?? '') ?>" required>
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Username *</label>
          <input type="text" name="username" class="form-control" value="<?= e($_POST['username'] ?? '') ?>" required>
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Email *</label>
          <input type="email" name="email" class="form-control" value="<?= e($_POST['email'] ?? '') ?>" required>
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Phone (Ghana) *</label>
          <input type="text" name="phone" class="form-control" placeholder="+233..." value="<?= e($_POST['phone'] ?? '') ?>" required>
        </div>
        <div class="col-12">
          <label class="form-label small fw-semibold">Address in Kumasi / City</label>
          <input type="text" name="address" class="form-control" value="<?= e($_POST['address'] ?? '') ?>">
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Password (<?= e(passwordPolicyHint()) ?>) *</label>
          <input type="password" name="password" class="form-control" required>
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Confirm Password *</label>
          <input type="password" name="confirm_password" class="form-control" required>
        </div>
        <div class="col-12">
          <div class="form-check small">
            <input class="form-check-input" type="checkbox" name="consent" id="consentCheck" required>
            <label class="form-check-label text-muted" for="consentCheck">
              I consent to Mama's Jewelry Shop processing my personal data in accordance with the <strong>Ghana Data Protection Act, 2012 (Act 843)</strong>.
            </label>
          </div>
        </div>
      </div>

      <button type="submit" class="btn btn-gold w-100 py-2 mt-4 mb-3">
        <i class="fas fa-user-plus me-2"></i>Register Account
      </button>
    </form>

    <div class="text-center small">
      Already have an account? <a href="<?= e(url('login.php')) ?>" class="fw-semibold text-decoration-none" style="color:#B89122;">Sign In</a>
    </div>
  </div>
  <script src="<?= e(url('assets/js/pwa.js')) ?>"></script>
</body>
</html>
