<?php
require_once __DIR__ . '/../../includes/auth.php';
requireLogin();

$ref    = trim($_GET['ref'] ?? '');
$amount = trim($_GET['amount'] ?? '0.00');
$email  = trim($_GET['email'] ?? '');
$sig    = trim($_GET['sig'] ?? '');

if ($ref === '' || $sig === '') {
    die('Invalid sandbox payment request.');
}

$callbackBase = url('api/payments/callback.php')
    . '?reference=' . urlencode($ref)
    . '&amount=' . urlencode($amount)
    . '&sig=' . urlencode($sig);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Paystack Sandbox Checkout | <?= e(setting('app_name', APP_NAME)) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
</head>
<body class="bg-dark d-flex align-items-center justify-content-center min-vh-100 p-3">
  <div class="card shadow-lg border-0" style="max-width:430px;width:100%;border-radius:14px;">
    <div class="card-header bg-primary text-white p-4 d-flex justify-content-between align-items-center" style="border-radius:14px 14px 0 0;">
      <div>
        <span class="badge bg-warning text-dark mb-1">TEST SANDBOX</span>
        <h5 class="mb-0 fw-bold">Paystack Checkout</h5>
      </div>
      <div class="text-end">
        <div class="small opacity-75">Total</div>
        <div class="fs-5 fw-bold"><?= e(setting('currency_symbol', CURRENCY_SYMBOL)) ?> <?= e(number_format((float) $amount, 2)) ?></div>
      </div>
    </div>
    <div class="card-body p-4">
      <p class="small text-muted mb-3">
        <strong>Merchant:</strong> <?= e(setting('shop_name', "Mama's Jewelry Shop")) ?><br>
        <strong>Customer:</strong> <?= e($email) ?><br>
        <strong>Reference:</strong> <code><?= e($ref) ?></code>
      </p>

      <div class="alert alert-info small py-2">
        <i class="fas fa-flask me-1"></i> Simulated Paystack Sandbox (Card / MTN MoMo / Telecel Cash). No real money is charged.
      </div>

      <div class="d-grid gap-2 mt-4">
        <a href="<?= e($callbackBase . '&sim_status=success') ?>" class="btn btn-success py-2 fw-semibold">
          <i class="fas fa-circle-check me-2"></i>Authorize Test Payment (Success)
        </a>
        <a href="<?= e($callbackBase . '&sim_status=failed') ?>" class="btn btn-outline-danger py-2">
          <i class="fas fa-circle-xmark me-2"></i>Simulate Failed / Cancelled Payment
        </a>
      </div>
    </div>
  </div>
</body>
</html>
