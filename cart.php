<?php
require_once __DIR__ . '/includes/auth.php';

$pdo = getDB();
$user = currentUser();

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    $productId = (int) ($_POST['product_id'] ?? 0);

    if ($action === 'add' && $productId > 0) {
        $isAjax = (($_POST['ajax'] ?? '') === '1')
            || (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest');
        $stmt = $pdo->prepare('SELECT id, name, quantity, status FROM products WHERE id = ? AND status = "active"');
        $stmt->execute([$productId]);
        $prod = $stmt->fetch();
        $ok = false;
        if (!$prod || (int) $prod['quantity'] <= 0) {
            $msg = 'Sorry, that item is currently out of stock.';
            if (!$isAjax) {
                setFlash('danger', $msg);
            }
        } else {
            $currentQty = (int) ($_SESSION['cart'][$productId] ?? 0);
            $newQty = min((int) $prod['quantity'], $currentQty + 1);
            $_SESSION['cart'][$productId] = $newQty;
            $ok = true;
            $msg = $prod['name'] . ' added to your shopping bag.';
            if (!$isAjax) {
                setFlash('success', $msg);
            }
        }
        if ($isAjax) {
            $totalCount = 0;
            foreach ($_SESSION['cart'] as $q) {
                $totalCount += (int) $q;
            }
            header('Content-Type: application/json');
            echo json_encode([
                'success' => $ok,
                'cartCount' => $totalCount,
                'message' => $msg,
            ]);
            exit;
        }
        redirect('cart.php');
    }

    if ($action === 'update' && $productId > 0) {
        $qty = (int) ($_POST['quantity'] ?? 0);
        if ($qty <= 0) {
            unset($_SESSION['cart'][$productId]);
            setFlash('info', 'Item removed from your shopping bag.');
        } else {
            $stmt = $pdo->prepare('SELECT quantity, name FROM products WHERE id = ? AND status = "active"');
            $stmt->execute([$productId]);
            $prod = $stmt->fetch();
            if ($prod) {
                $_SESSION['cart'][$productId] = min((int) $prod['quantity'], $qty);
                setFlash('success', 'Updated quantity for ' . $prod['name'] . '.');
            }
        }
        redirect('cart.php');
    }

    if ($action === 'remove' && $productId > 0) {
        unset($_SESSION['cart'][$productId]);
        setFlash('info', 'Item removed from your shopping bag.');
        redirect('cart.php');
    }

    if ($action === 'clear') {
        $_SESSION['cart'] = [];
        setFlash('info', 'Shopping bag cleared.');
        redirect('cart.php');
    }
}

$items = [];
$subtotal = 0.0;
if (!empty($_SESSION['cart'])) {
    $ids = array_keys($_SESSION['cart']);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT p.*, c.name AS category_name
         FROM products p
         INNER JOIN categories c ON c.id = p.category_id
         WHERE p.id IN ($placeholders) AND p.status = 'active'"
    );
    $stmt->execute($ids);
    foreach ($stmt->fetchAll() as $p) {
        $pid = (int) $p['id'];
        $qty = min((int) $p['quantity'], max(1, (int) ($_SESSION['cart'][$pid] ?? 1)));
        if ($qty <= 0) {
            unset($_SESSION['cart'][$pid]);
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
}

$flashes = getFlashes();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Shopping Bag | <?= e(setting('shop_name', "Mama's Jewelry Shop")) ?></title>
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
      <div class="d-flex gap-2">
        <a href="<?= e(url('index.php#catalog')) ?>" class="btn btn-outline-light btn-sm">
          <i class="fas fa-arrow-left me-1"></i>Continue Shopping
        </a>
        <?php if ($user): ?>
          <a href="<?= e(url('dashboard.php')) ?>" class="btn btn-gold btn-sm">Dashboard</a>
        <?php else: ?>
          <a href="<?= e(url('login.php')) ?>" class="btn btn-gold btn-sm">Sign In</a>
        <?php endif; ?>
      </div>
    </div>
  </nav>

  <div class="container py-5">
    <h2 class="font-serif fw-bold mb-4"><i class="fas fa-shopping-bag text-warning me-2"></i>Your Shopping Bag</h2>

    <?php foreach ($flashes as $f): ?>
      <div class="alert alert-<?= e($f['type']) ?> py-2 small"><?= e($f['message']) ?></div>
    <?php endforeach; ?>

    <?php if (empty($items)): ?>
      <div class="card border-0 shadow-sm p-5 text-center">
        <i class="fas fa-shopping-bag fa-3x text-muted mb-3"></i>
        <h5 class="fw-bold">Your shopping bag is empty</h5>
        <p class="text-muted small mb-4">Explore our handcrafted 22K gold rings, necklaces, bangles, and bridal suites.</p>
        <div>
          <a href="<?= e(url('index.php#catalog')) ?>" class="btn btn-gold px-4">Browse Jewelry Collection</a>
        </div>
      </div>
    <?php else: ?>
      <div class="row g-4">
        <div class="col-lg-8">
          <div class="card border-0 shadow-sm">
            <div class="card-body p-0">
              <div class="table-responsive">
                <table class="table align-middle mb-0">
                  <thead class="table-light small">
                    <tr>
                      <th class="ps-4">Jewelry Piece</th>
                      <th>Unit Price</th>
                      <th style="width:140px;">Quantity</th>
                      <th>Total</th>
                      <th class="pe-4"></th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($items as $row): ?>
                      <?php $p = $row['product']; ?>
                      <tr>
                        <td class="ps-4">
                          <div class="d-flex align-items-center gap-3">
                            <?php if (!empty($p['image_path'])): ?>
                              <img src="<?= e(url($p['image_path'])) ?>" alt="<?= e($p['name']) ?>"
                                   class="rounded" style="width:64px;height:64px;object-fit:cover;background:#0F172A;">
                            <?php endif; ?>
                            <div>
                              <div class="fw-bold small"><?= e($p['name']) ?></div>
                              <div class="text-muted" style="font-size:0.75rem;">
                                <?= e($p['karat']) ?> <?= e($p['material']) ?> &bull; <?= e($p['category_name']) ?>
                              </div>
                            </div>
                          </div>
                        </td>
                        <td class="small"><?= e(formatMoney($p['price'])) ?></td>
                        <td>
                          <form method="POST" action="" class="d-flex gap-1">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                            <input type="number" name="quantity" value="<?= (int) $row['qty'] ?>" min="1" max="<?= (int) $p['quantity'] ?>" class="form-control form-control-sm" style="width:68px;">
                            <button type="submit" class="btn btn-sm btn-outline-secondary" title="Update"><i class="fas fa-check"></i></button>
                          </form>
                        </td>
                        <td class="fw-bold small"><?= e(formatMoney($row['line_total'])) ?></td>
                        <td class="pe-4 text-end">
                          <form method="POST" action="">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="remove">
                            <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Remove"><i class="fas fa-trash"></i></button>
                          </form>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </div>
            <div class="card-footer bg-white d-flex justify-content-between py-3">
              <a href="<?= e(url('index.php#catalog')) ?>" class="btn btn-sm btn-outline-secondary">Add More Items</a>
              <form method="POST" action="">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="clear">
                <button type="submit" class="btn btn-sm btn-outline-danger">Clear Bag</button>
              </form>
            </div>
          </div>
        </div>

        <div class="col-lg-4">
          <div class="card border-0 shadow-sm p-4">
            <h5 class="fw-bold mb-3">Order Summary</h5>
            <div class="d-flex justify-content-between small mb-2">
              <span class="text-muted">Subtotal</span>
              <span class="fw-semibold"><?= e(formatMoney($subtotal)) ?></span>
            </div>
            <div class="d-flex justify-content-between small mb-3">
              <span class="text-muted">Insured Delivery (Kumasi)</span>
              <span class="text-success fw-semibold">Complimentary</span>
            </div>
            <hr>
            <div class="d-flex justify-content-between fw-bold fs-5 mb-4">
              <span>Total</span>
              <span style="color:#B89122;"><?= e(formatMoney($subtotal)) ?></span>
            </div>
            <a href="<?= e(url('checkout.php')) ?>" class="btn btn-gold w-100 py-2">
              <i class="fas fa-lock me-2"></i>Proceed to Checkout
            </a>
            <div class="text-center text-muted mt-3" style="font-size:0.75rem;">
              <i class="fas fa-shield-halved me-1"></i> Secured by Paystack Sandbox (GHS)
            </div>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </div>
</body>
</html>
