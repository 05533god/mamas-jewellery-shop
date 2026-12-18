<?php
require_once __DIR__ . '/../../includes/auth.php';
requireLogin();

$pdo = getDB();
$user = currentUser();
$id = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare(
    "SELECT s.*, c.full_name AS customer_name, c.phone AS customer_phone, c.customer_code,
            u.full_name AS attendant_name, p.payment_method, p.provider, p.transaction_ref, p.status AS pay_status
     FROM sales s
     INNER JOIN customers c ON c.id = s.customer_id
     INNER JOIN users u ON u.id = s.attendant_id
     LEFT JOIN payments p ON p.sale_id = s.id
     WHERE s.id = ?"
);
$stmt->execute([$id]);
$sale = $stmt->fetch();

if (!$sale || ($user['role_slug'] === 'customer' && (int) $sale['customer_id'] !== (int) $user['customer_id'])) {
    setFlash('danger', 'Receipt not found or access denied.');
    redirect('modules/sales/index.php');
}

$itemsStmt = $pdo->prepare(
    "SELECT si.*, pr.product_code, pr.name AS product_name, pr.karat
     FROM sale_items si
     INNER JOIN products pr ON pr.id = si.product_id
     WHERE si.sale_id = ?"
);
$itemsStmt->execute([$id]);
$items = $itemsStmt->fetchAll();

$pageTitle = 'Receipt ' . $sale['receipt_number'];
include __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex justify-content-between mb-3 no-print">
  <a href="index.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i>Back to Sales</a>
  <button onclick="window.print()" class="btn btn-sm btn-gold"><i class="fas fa-print me-1"></i>Print Receipt</button>
</div>

<div class="card p-4 mx-auto" style="max-width:720px;">
  <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-3">
    <div>
      <h4 class="fw-bold mb-0" style="color:#0B132B;"><i class="fas fa-gem text-gold me-2"></i><?= e(setting('shop_name', "Mama's Jewelry Shop")) ?></h4>
      <small class="text-muted"><?= e(setting('shop_address', 'Prempeh II Street, Adum, Kumasi, Ghana')) ?> &bull; Tel: <?= e(setting('shop_phone', '+233 24 410 0101')) ?></small>
    </div>
    <div class="text-end">
      <div class="fw-bold text-uppercase">Official Receipt</div>
      <div class="small"><code><?= e($sale['receipt_number']) ?></code></div>
      <div class="small text-muted"><?= e(date('d M Y, H:i', strtotime($sale['sale_date']))) ?></div>
    </div>
  </div>

  <div class="row mb-3 small">
    <div class="col-6">
      <strong>Billed To:</strong><br>
      <?= e($sale['customer_name']) ?> (<?= e($sale['customer_code']) ?>)<br>
      <?= e($sale['customer_phone']) ?>
    </div>
    <div class="col-6 text-end">
      <strong>Served By:</strong> <?= e($sale['attendant_name']) ?><br>
      <strong>Method:</strong> <?= e(strtoupper($sale['payment_method'] ?? 'CASH')) ?><br>
      <strong>Ref:</strong> <code><?= e($sale['transaction_ref'] ?? 'N/A') ?></code><br>
      <strong>Status:</strong> <span class="badge <?= statusBadge($sale['payment_status']) ?>"><?= e($sale['payment_status']) ?></span>
    </div>
  </div>

  <table class="table table-bordered table-sm mb-3">
    <thead><tr><th>Item</th><th class="text-center">Qty</th><th class="text-end">Unit Price</th><th class="text-end">Total</th></tr></thead>
    <tbody>
      <?php foreach ($items as $it): ?>
        <tr>
          <td><?= e($it['product_name']) ?> <small class="text-muted">(<?= e($it['product_code']) ?>)</small></td>
          <td class="text-center"><?= (int) $it['quantity'] ?></td>
          <td class="text-end"><?= e(formatMoney($it['unit_price'])) ?></td>
          <td class="text-end"><?= e(formatMoney($it['line_total'])) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <div class="row justify-content-end">
    <div class="col-md-5 small">
      <div class="d-flex justify-content-between"><span>Subtotal:</span><span><?= e(formatMoney($sale['subtotal'])) ?></span></div>
      <div class="d-flex justify-content-between"><span>Discount:</span><span>-<?= e(formatMoney($sale['discount_amount'])) ?></span></div>
      <div class="d-flex justify-content-between fw-bold fs-6 border-top pt-2 mt-1">
        <span><?= $sale['payment_status'] === 'Paid' ? 'Total Paid:' : 'Total Amount:' ?></span>
        <span class="<?= $sale['payment_status'] === 'Paid' ? 'text-success' : 'text-warning' ?>"><?= e(formatMoney($sale['total_amount'])) ?></span>
      </div>
    </div>
  </div>

  <?php if (setting('receipt_footer_note') !== ''): ?>
  <div class="text-center mt-4 pt-3 border-top small text-muted">
    <?= e(setting('receipt_footer_note')) ?>
  </div>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
