<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/api/payments/paystack_service.php';

$pdo = getDB();
$user = currentUser();
$cart = $_SESSION['cart'] ?? [];

if (empty($cart)) {
    setFlash('warning', 'Your shopping bag is empty.');
    redirect('cart.php');
}

// Load cart items
$ids = array_keys($cart);
$placeholders = implode(',', array_fill(0, count($ids), '?'));
$stmt = $pdo->prepare("SELECT * FROM products WHERE id IN ($placeholders) AND status = 'active'");
$stmt->execute($ids);
$productsById = [];
foreach ($stmt->fetchAll() as $p) {
    $productsById[(int) $p['id']] = $p;
}

$items = [];
$subtotal = 0.0;
foreach ($cart as $pid => $qty) {
    $pid = (int) $pid;
    if (!isset($productsById[$pid])) {
        continue;
    }
    $p = $productsById[$pid];
    $qty = min((int) $p['quantity'], max(1, (int) $qty));
    if ($qty <= 0) {
        continue;
    }
    $lineTotal = (float) $p['price'] * $qty;
    $subtotal += $lineTotal;
    $items[] = [
        'product'    => $p,
        'qty'        => $qty,
        'line_total' => $lineTotal,
    ];
}

if (empty($items)) {
    setFlash('warning', 'No available items in your shopping bag.');
    redirect('cart.php');
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if (!$user) {
        setFlash('warning', 'Please sign in or create a customer account to complete your order.');
        redirect('login.php');
    }

    $deliveryNote = trim($_POST['delivery_note'] ?? '');

    $pdo->beginTransaction();
    try {
        // Resolve or create customer record for this user
        $customerId = $user['customer_id'] ?? null;
        if (!$customerId) {
            $cStmt = $pdo->prepare('SELECT id FROM customers WHERE user_id = ? LIMIT 1');
            $cStmt->execute([$user['id']]);
            $customerId = $cStmt->fetchColumn() ?: null;
        }
        if (!$customerId) {
            $custCode = generateCode('CUST', 'customers', 'customer_code');
            $pdo->prepare(
                'INSERT INTO customers (user_id, customer_code, full_name, phone, email, city, created_by)
                 VALUES (?, ?, ?, ?, ?, "Kumasi", ?)'
            )->execute([$user['id'], $custCode, $user['full_name'], $user['phone'] ?? '+233000000000', $user['email'], $user['id']]);
            $customerId = (int) $pdo->lastInsertId();
        }

        // Validate stock under lock
        foreach ($items as $row) {
            $lockStmt = $pdo->prepare('SELECT quantity, name FROM products WHERE id = ? FOR UPDATE');
            $lockStmt->execute([$row['product']['id']]);
            $locked = $lockStmt->fetch();
            if (!$locked || (int) $locked['quantity'] < $row['qty']) {
                throw new RuntimeException('Insufficient stock for ' . $row['product']['name'] . '.');
            }
        }

        $receiptNo = generateCode('RCP', 'sales', 'receipt_number');
        $noteText = 'Online Storefront Order' . ($deliveryNote !== '' ? ' — ' . $deliveryNote : '');

        $pdo->prepare(
            'INSERT INTO sales (receipt_number, customer_id, attendant_id, subtotal, discount_amount, tax_amount, total_amount, payment_status, notes)
             VALUES (?, ?, ?, ?, 0.00, 0.00, ?, "Pending", ?)'
        )->execute([$receiptNo, $customerId, $user['id'], $subtotal, $subtotal, $noteText]);
        $saleId = (int) $pdo->lastInsertId();

        $itemInsert = $pdo->prepare(
            'INSERT INTO sale_items (sale_id, product_id, quantity, unit_price, line_total) VALUES (?, ?, ?, ?, ?)'
        );
        foreach ($items as $row) {
            $itemInsert->execute([
                $saleId,
                $row['product']['id'],
                $row['qty'],
                $row['product']['price'],
                $row['line_total'],
            ]);
        }

        $txRef = 'MJS-' . date('YmdHis') . '-' . random_int(1000, 9999);
        $pdo->prepare(
            'INSERT INTO payments (sale_id, transaction_ref, payment_method, provider, amount, currency, status)
             VALUES (?, ?, "paystack", "Paystack Sandbox", ?, "GHS", "pending")'
        )->execute([$saleId, $txRef, $subtotal]);

        $pdo->commit();

        // Clear cart and redirect to Paystack
        $_SESSION['cart'] = [];
        $callbackUrl = url('api/payments/callback.php');
        $init = initializePaystackTransaction($user['email'], $subtotal, $txRef, $callbackUrl);
        if ($init['ok']) {
            header('Location: ' . $init['authorization_url']);
            exit;
        }
        $error = 'Could not initialize Paystack checkout.';
    } catch (Throwable $e) {
        $pdo->rollBack();
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Checkout | <?= e(setting('shop_name', "Mama's Jewelry Shop")) ?></title>
  <?php include __DIR__ . '/includes/pwa_head.php'; ?>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
  <style>
    body { font-family: 'Inter', sans-serif; background-color: #F8FAFC; color: #0F172A; }
    .font-serif { font-family: 'Playfair Display', serif; }
    .store-navbar { background: #0B132B; border-bottom: 1px solid rgba(212,175,55,0.25); }
    .btn-gold { background: linear-gradient(135deg,#D4AF37,#B89122); color: #0B132B; font-weight: 600; border: none; }
    .btn-gold:hover { background: linear-gradient(135deg,#E2BE48,#C49B26); color: #0B132B; }
  </style>
</head>
<body>
  <nav class="navbar navbar-dark store-navbar py-2">
    <div class="container">
      <a class="navbar-brand d-flex align-items-center gap-2 fw-bold" href="<?= e(url('index.php')) ?>">
        <span class="d-inline-flex align-items-center justify-content-center rounded-circle"
              style="width:34px;height:34px;background:linear-gradient(135deg,#D4AF37,#B89122);color:#0B132B;">
          <i class="fas fa-gem"></i>
        </span>
        <span class="font-serif"><?= e(setting('shop_name', "Mama's Jewelry Shop")) ?></span>
      </a>
      <a href="<?= e(url('cart.php')) ?>" class="btn btn-outline-light btn-sm">
        <i class="fas fa-arrow-left me-1"></i>Back to Bag
      </a>
    </div>
  </nav>

  <div class="container py-5" style="max-width:900px;">
    <h2 class="font-serif fw-bold mb-4"><i class="fas fa-lock text-warning me-2"></i>Secure Checkout</h2>

    <?php if ($error): ?>
      <div class="alert alert-danger py-2 small"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="row g-4">
      <div class="col-md-7">
        <div class="card border-0 shadow-sm p-4">
          <?php if (!$user): ?>
            <h5 class="fw-bold mb-2">Sign in to Complete Your Order</h5>
            <p class="text-muted small mb-4">
              Your shopping bag is saved. Please sign in or create a customer account to pay with Paystack and receive your hallmarked receipt.
            </p>
            <div class="d-flex flex-wrap gap-2">
              <a href="<?= e(url('login.php')) ?>" class="btn btn-gold px-4">Sign In</a>
              <a href="<?= e(url('register.php')) ?>" class="btn btn-outline-dark px-4">Create Customer Account</a>
            </div>
          <?php else: ?>
            <h5 class="fw-bold mb-3">Customer &amp; Delivery Details</h5>
            <div class="bg-light rounded p-3 small mb-3">
              <div><strong>Name:</strong> <?= e($user['full_name']) ?></div>
              <div><strong>Email:</strong> <?= e($user['email']) ?></div>
              <div><strong>Phone:</strong> <?= e($user['phone'] ?? 'N/A') ?></div>
            </div>
            <form method="POST" action="">
              <?= csrfField() ?>
              <div class="mb-3">
                <label class="form-label fw-semibold small">Delivery / Pickup Instructions (Optional)</label>
                <textarea name="delivery_note" class="form-control" rows="2" placeholder="e.g. Deliver to Adum, Kumasi or Pickup at shop"></textarea>
              </div>
              <button type="submit" class="btn btn-gold w-100 py-2">
                <i class="fas fa-credit-card me-2"></i>Pay <?= e(formatMoney($subtotal)) ?> with Paystack
              </button>
            </form>
          <?php endif; ?>
        </div>
      </div>

      <div class="col-md-5">
        <div class="card border-0 shadow-sm p-4">
          <h6 class="fw-bold mb-3">Order Items (<?= count($items) ?>)</h6>
          <ul class="list-group list-group-flush small mb-3">
            <?php foreach ($items as $row): ?>
              <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                <div>
                  <div class="fw-semibold"><?= e($row['product']['name']) ?></div>
                  <div class="text-muted">Qty: <?= (int) $row['qty'] ?></div>
                </div>
                <span class="fw-bold"><?= e(formatMoney($row['line_total'])) ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
          <div class="d-flex justify-content-between fw-bold fs-5 border-top pt-3">
            <span>Total</span>
            <span style="color:#B89122;"><?= e(formatMoney($subtotal)) ?></span>
          </div>
        </div>
      </div>
    </div>
  </div>
</body>
</html>
