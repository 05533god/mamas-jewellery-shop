<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../api/payments/paystack_service.php';
requirePermission('sales.create');

$pdo = getDB();
$user = currentUser();
$pageTitle = 'Point of Sale (POS)';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $customerId    = (int) ($_POST['customer_id'] ?? 0);
    $paymentMethod = $_POST['payment_method'] ?? 'cash';
    $discount      = max(0, (float) ($_POST['discount_amount'] ?? 0));
    $notes         = trim($_POST['notes'] ?? '');
    $itemsJson     = $_POST['cart_json'] ?? '[]';
    $cart          = json_decode($itemsJson, true);

    if ($customerId <= 0 || !is_array($cart) || empty($cart)) {
        setFlash('danger', 'Please select a customer and add at least one jewelry item to the cart.');
        redirect('modules/sales/pos.php');
    }

    $allowedMethods = ['cash', 'card', 'mobile_money', 'insurance', 'paystack'];
    if (!in_array($paymentMethod, $allowedMethods, true)) {
        setFlash('danger', 'Invalid payment method.');
        redirect('modules/sales/pos.php');
    }

    $pdo->beginTransaction();
    try {
        $aggregatedCart = [];
        foreach ($cart as $cItem) {
            $pid = (int) ($cItem['id'] ?? 0);
            $qty = max(1, (int) ($cItem['qty'] ?? 1));
            if ($pid <= 0) {
                throw new RuntimeException('Invalid product in cart.');
            }
            $aggregatedCart[$pid] = ($aggregatedCart[$pid] ?? 0) + $qty;
        }

        $subtotal = 0.0;
        $validatedItems = [];

        foreach ($aggregatedCart as $pid => $qty) {
            $pStmt = $pdo->prepare("SELECT id, name, price, quantity, min_stock_level FROM products WHERE id = ? AND status = 'active' FOR UPDATE");
            $pStmt->execute([$pid]);
            $prod = $pStmt->fetch();
            if (!$prod) {
                throw new RuntimeException('Selected product is no longer available.');
            }
            if ((int) $prod['quantity'] < $qty) {
                throw new RuntimeException("Insufficient stock for {$prod['name']} (Available: {$prod['quantity']}).");
            }
            $lineTotal = (float) $prod['price'] * $qty;
            $subtotal += $lineTotal;
            $validatedItems[] = [
                'product'    => $prod,
                'quantity'   => $qty,
                'unit_price' => (float) $prod['price'],
                'line_total' => $lineTotal,
            ];
        }

        // Discount authorization check: non-managers capped by configurable setting
        $maxDiscPct = max(0, min(100, (float) setting('attendant_max_discount_pct', '5')));
        $maxDiscount = can('*') ? $subtotal : ($subtotal * ($maxDiscPct / 100));
        if ($discount > $maxDiscount) {
            throw new RuntimeException("Discount exceeds your authorization limit (Sales Attendants max {$maxDiscPct}%).");
        }

        $totalAmount = max(0, $subtotal - $discount);
        $receiptNo = generateCode('RCP', 'sales', 'receipt_number');
        $txRef     = generateCode('TXN', 'payments', 'transaction_ref');

        $isOnlinePaystack = ($paymentMethod === 'paystack');
        $saleStatus = $isOnlinePaystack ? 'Pending' : 'Paid';

        $sStmt = $pdo->prepare(
            'INSERT INTO sales (receipt_number, customer_id, attendant_id, subtotal, discount_amount, tax_amount, total_amount, payment_status, notes)
             VALUES (?, ?, ?, ?, ?, 0.00, ?, ?, ?)'
        );
        $sStmt->execute([$receiptNo, $customerId, $user['id'], $subtotal, $discount, $totalAmount, $saleStatus, $notes]);
        $saleId = (int) $pdo->lastInsertId();

        foreach ($validatedItems as $vi) {
            $pdo->prepare(
                'INSERT INTO sale_items (sale_id, product_id, quantity, unit_price, line_total)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([$saleId, $vi['product']['id'], $vi['quantity'], $vi['unit_price'], $vi['line_total']]);

            if (!$isOnlinePaystack) {
                $prevQty = (int) $vi['product']['quantity'];
                $newQty  = $prevQty - $vi['quantity'];
                $pdo->prepare('UPDATE products SET quantity = ?, last_sold_at = NOW() WHERE id = ?')
                    ->execute([$newQty, $vi['product']['id']]);
                $pdo->prepare(
                    'INSERT INTO stock_movements (product_id, movement_type, quantity_change, previous_qty, new_qty, reference_type, reference_id, reason, performed_by)
                     VALUES (?, "OUT", ?, ?, ?, "sale", ?, ?, ?)'
                )->execute([$vi['product']['id'], -$vi['quantity'], $prevQty, $newQty, $saleId, "Sold on receipt {$receiptNo}", $user['id']]);

                if ($newQty <= (int) $vi['product']['min_stock_level']) {
                    createNotification(null, null, 'in_app', 'inventory', "Low Stock Alert: {$vi['product']['name']}", "{$vi['product']['name']} is down to {$newQty} unit(s).");
                }
            }
        }

        $providerMap = [
            'cash'         => 'Cash Counter',
            'card'         => 'POS Card Terminal',
            'mobile_money' => 'MTN/Telecel MoMo',
            'insurance'    => 'Insurance Settlement',
            'paystack'     => 'Paystack Sandbox',
        ];
        $payStatus = $isOnlinePaystack ? 'pending' : 'success';
        $paidAt    = $isOnlinePaystack ? null : date('Y-m-d H:i:s');

        $pdo->prepare(
            'INSERT INTO payments (sale_id, transaction_ref, payment_method, provider, amount, currency, status, gateway_response, paid_at, verified_on_server)
             VALUES (?, ?, ?, ?, ?, "GHS", ?, ?, ?, ?)'
        )->execute([
            $saleId, $txRef, $paymentMethod, $providerMap[$paymentMethod], $totalAmount,
            $payStatus, $isOnlinePaystack ? 'Awaiting Paystack checkout' : 'Counter payment verified',
            $paidAt, $isOnlinePaystack ? 0 : 1
        ]);

        // Fetch customer email for notification/Paystack
        $cStmt = $pdo->prepare('SELECT email, full_name, user_id FROM customers WHERE id = ?');
        $cStmt->execute([$customerId]);
        $cust = $cStmt->fetch();
        if (!$cust) {
            throw new RuntimeException('Selected customer record not found.');
        }

        $pdo->commit();
        logAudit($user['id'], 'SALE_CREATED', 'sales', $saleId, "Sale {$receiptNo} ({$paymentMethod}) GHS {$totalAmount}");

        if ($isOnlinePaystack) {
            $init = initializePaystackTransaction(
                $cust['email'] ?: 'customer@mamasjewelry.com.gh',
                $totalAmount,
                $txRef,
                url('api/payments/callback.php')
            );
            header('Location: ' . $init['authorization_url']);
            exit;
        }

        createNotification(
            $cust['user_id'] ? (int) $cust['user_id'] : null,
            $customerId,
            'email',
            $cust['email'] ?: 'customer',
            "Payment Receipt {$receiptNo}",
            "Thank you {$cust['full_name']}! Your payment of " . formatMoney($totalAmount) . " was received."
        );

        setFlash('success', "Sale completed! Receipt {$receiptNo} generated.");
        redirect('modules/sales/receipt.php?id=' . $saleId);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('danger', $e->getMessage());
        redirect('modules/sales/pos.php');
    }
}

$products  = $pdo->query("SELECT id, product_code, name, karat, weight_grams, price, quantity FROM products WHERE status = 'active' AND quantity > 0 ORDER BY name")->fetchAll();
$customers = $pdo->query('SELECT id, customer_code, full_name, phone FROM customers ORDER BY full_name')->fetchAll();

include __DIR__ . '/../../includes/header.php';
?>

<div class="row g-4">
  <div class="col-lg-7">
    <div class="card p-3">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0"><i class="fas fa-gem text-gold me-2"></i>Available Jewelry Catalog</h6>
        <input type="text" id="posSearch" class="form-control form-control-sm" style="max-width:220px;" placeholder="Filter products...">
      </div>
      <div class="row g-2" id="posProductGrid">
        <?php foreach ($products as $p): ?>
          <div class="col-sm-6 pos-product-card" data-search="<?= e(strtolower($p['product_code'] . ' ' . $p['name'] . ' ' . $p['karat'])) ?>">
            <div class="border rounded p-2 h-100 d-flex flex-column justify-content-between bg-light">
              <div>
                <div class="d-flex justify-content-between align-items-start">
                  <span class="badge bg-navy"><?= e($p['product_code']) ?></span>
                  <small class="text-muted"><?= (int) $p['quantity'] ?> in stock</small>
                </div>
                <div class="fw-semibold mt-1 small"><?= e($p['name']) ?></div>
                <div class="text-muted" style="font-size:.75rem;"><?= e($p['karat']) ?> &bull; <?= e($p['weight_grams']) ?>g</div>
              </div>
              <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top">
                <strong class="text-dark small"><?= e(formatMoney($p['price'])) ?></strong>
                <button type="button" class="btn btn-sm btn-gold add-to-cart"
                        data-id="<?= (int) $p['id'] ?>"
                        data-name="<?= e($p['name']) ?>"
                        data-price="<?= (float) $p['price'] ?>"
                        data-max="<?= (int) $p['quantity'] ?>">
                  <i class="fas fa-plus"></i> Add
                </button>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <form method="POST" id="posForm" class="card p-3">
      <?= csrfField() ?>
      <input type="hidden" name="cart_json" id="cartJsonInput">
      <h6 class="fw-bold mb-3"><i class="fas fa-shopping-cart text-gold me-2"></i>Current Sale Cart</h6>

      <div class="mb-3">
        <label class="form-label small fw-semibold">Customer *</label>
        <select name="customer_id" class="form-select form-select-sm" required>
          <option value="">-- Select Customer --</option>
          <?php foreach ($customers as $c): ?>
            <option value="<?= (int) $c['id'] ?>"><?= e($c['full_name']) ?> (<?= e($c['customer_code']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="table-responsive mb-3" style="max-height:240px;">
        <table class="table table-sm align-middle mb-0" id="cartTable">
          <thead><tr><th>Item</th><th style="width:80px;">Qty</th><th>Total</th><th></th></tr></thead>
          <tbody>
            <tr id="emptyCartRow"><td colspan="4" class="text-center text-muted small py-3">Cart is empty</td></tr>
          </tbody>
        </table>
      </div>

      <div class="row g-2 mb-3">
        <div class="col-6">
          <label class="form-label small fw-semibold">Discount (<?= e(setting('currency_symbol', CURRENCY_SYMBOL)) ?>)</label>
          <input type="number" step="0.01" min="0" name="discount_amount" id="discountInput" class="form-control form-control-sm" value="0.00">
        </div>
        <div class="col-6">
          <label class="form-label small fw-semibold">Payment Method</label>
          <select name="payment_method" class="form-select form-select-sm">
            <option value="cash">Cash</option>
            <option value="paystack">Paystack Sandbox (Card/MoMo)</option>
            <option value="mobile_money">Mobile Money (Counter)</option>
            <option value="card">Card (Counter)</option>
            <option value="insurance">Insurance</option>
          </select>
        </div>
        <div class="col-12">
          <input type="text" name="notes" class="form-control form-control-sm" placeholder="Optional sale notes...">
        </div>
      </div>

      <div class="bg-light p-3 rounded mb-3">
        <div class="d-flex justify-content-between small"><span>Subtotal:</span><strong id="subtotalDisplay"><?= e(setting('currency_symbol', CURRENCY_SYMBOL)) ?> 0.00</strong></div>
        <div class="d-flex justify-content-between fs-5 fw-bold text-dark mt-1"><span>Total Due:</span><span id="totalDisplay" class="text-success"><?= e(setting('currency_symbol', CURRENCY_SYMBOL)) ?> 0.00</span></div>
      </div>

      <button type="submit" class="btn btn-gold w-100 py-2 fw-bold">
        <i class="fas fa-check-circle me-2"></i>Complete Sale &amp; Pay
      </button>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const currency = <?= json_encode(setting('currency_symbol', CURRENCY_SYMBOL)) ?>;
  const cart = [];
  const tbody = document.querySelector('#cartTable tbody');
  const discountInput = document.getElementById('discountInput');
  const subtotalEl = document.getElementById('subtotalDisplay');
  const totalEl = document.getElementById('totalDisplay');
  const cartJsonInput = document.getElementById('cartJsonInput');

  function renderCart() {
    tbody.innerHTML = '';
    if (cart.length === 0) {
      const emptyTr = document.createElement('tr');
      emptyTr.innerHTML = '<td colspan="4" class="text-center text-muted small py-3">Cart is empty</td>';
      tbody.appendChild(emptyTr);
    }
    let subtotal = 0;
    cart.forEach((item, idx) => {
      const line = item.price * item.qty;
      subtotal += line;
      const tr = document.createElement('tr');

      const nameTd = document.createElement('td');
      nameTd.className = 'small fw-semibold';
      nameTd.textContent = item.name;

      const qtyTd = document.createElement('td');
      const qtyInput = document.createElement('input');
      qtyInput.type = 'number';
      qtyInput.min = '1';
      qtyInput.max = String(item.max);
      qtyInput.value = String(item.qty);
      qtyInput.className = 'form-control form-control-sm qty-input';
      qtyInput.dataset.idx = String(idx);
      qtyTd.appendChild(qtyInput);

      const lineTd = document.createElement('td');
      lineTd.className = 'small';
      lineTd.textContent = currency + ' ' + line.toFixed(2);

      const rmTd = document.createElement('td');
      const rmBtn = document.createElement('button');
      rmBtn.type = 'button';
      rmBtn.className = 'btn btn-sm text-danger remove-item';
      rmBtn.dataset.idx = String(idx);
      rmBtn.innerHTML = '<i class="fas fa-times"></i>';
      rmTd.appendChild(rmBtn);

      tr.append(nameTd, qtyTd, lineTd, rmTd);
      tbody.appendChild(tr);
    });
    const discount = Math.max(0, parseFloat(discountInput.value || 0));
    const total = Math.max(0, subtotal - discount);
    subtotalEl.textContent = currency + ' ' + subtotal.toFixed(2);
    totalEl.textContent = currency + ' ' + total.toFixed(2);
    cartJsonInput.value = JSON.stringify(cart.map(i => ({ id: i.id, qty: i.qty })));
  }

  document.getElementById('posForm').addEventListener('submit', (e) => {
    if (cart.length === 0) {
      e.preventDefault();
      alert('Please add at least one jewelry item to the cart.');
    }
  });

  document.querySelectorAll('.add-to-cart').forEach(btn => {
    btn.addEventListener('click', () => {
      const id = parseInt(btn.dataset.id, 10);
      const max = parseInt(btn.dataset.max, 10);
      const existing = cart.find(i => i.id === id);
      if (existing) {
        if (existing.qty < max) existing.qty++;
      } else {
        cart.push({ id, name: btn.dataset.name, price: parseFloat(btn.dataset.price), qty: 1, max });
      }
      renderCart();
    });
  });

  tbody.addEventListener('change', (e) => {
    if (e.target.classList.contains('qty-input')) {
      const idx = parseInt(e.target.dataset.idx, 10);
      const val = Math.min(cart[idx].max, Math.max(1, parseInt(e.target.value || 1, 10)));
      cart[idx].qty = val;
      renderCart();
    }
  });

  tbody.addEventListener('click', (e) => {
    const btn = e.target.closest('.remove-item');
    if (btn) {
      cart.splice(parseInt(btn.dataset.idx, 10), 1);
      renderCart();
    }
  });

  discountInput.addEventListener('input', renderCart);

  document.getElementById('posSearch').addEventListener('input', (e) => {
    const term = e.target.value.toLowerCase();
    document.querySelectorAll('.pos-product-card').forEach(card => {
      card.style.display = card.dataset.search.includes(term) ? '' : 'none';
    });
  });
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
