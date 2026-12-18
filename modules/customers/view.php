<?php
require_once __DIR__ . '/../../includes/auth.php';
requirePermission('customers.view');

$pdo = getDB();
$id = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare('SELECT * FROM customers WHERE id = ?');
$stmt->execute([$id]);
$customer = $stmt->fetch();
if (!$customer) {
    setFlash('danger', 'Customer not found.');
    redirect('modules/customers/index.php');
}

$pageTitle = 'Customer Profile: ' . $customer['full_name'];

$salesStmt = $pdo->prepare('SELECT * FROM sales WHERE customer_id = ? ORDER BY sale_date DESC');
$salesStmt->execute([$id]);
$sales = $salesStmt->fetchAll();

$ordersStmt = $pdo->prepare('SELECT * FROM custom_orders WHERE customer_id = ? ORDER BY created_at DESC');
$ordersStmt->execute([$id]);
$orders = $ordersStmt->fetchAll();

$claimsStmt = $pdo->prepare('SELECT * FROM insurance_claims WHERE customer_id = ? ORDER BY created_at DESC');
$claimsStmt->execute([$id]);
$claims = $claimsStmt->fetchAll();

include __DIR__ . '/../../includes/header.php';
?>

<div class="mb-3">
  <a href="index.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i>Back to Customers</a>
</div>

<div class="card p-4 mb-4">
  <div class="row g-3 align-items-center">
    <div class="col-md-8">
      <span class="badge bg-navy mb-2"><?= e($customer['customer_code']) ?></span>
      <h4 class="fw-bold mb-1"><?= e($customer['full_name']) ?></h4>
      <p class="text-muted mb-0 small">
        <i class="fas fa-phone me-1"></i><?= e($customer['phone']) ?> &nbsp;|&nbsp;
        <i class="fas fa-envelope me-1"></i><?= e($customer['email'] ?: 'N/A') ?> &nbsp;|&nbsp;
        <i class="fas fa-location-dot me-1"></i><?= e($customer['address'] ?: 'N/A') ?>, <?= e($customer['city']) ?>
      </p>
    </div>
    <div class="col-md-4 text-md-end">
      <div class="small text-muted">Total Paid Purchases</div>
      <h4 class="fw-bold text-success mb-0">
        <?= e(formatMoney(array_sum(array_map(static fn($s) => $s['payment_status'] === 'Paid' ? (float) $s['total_amount'] : 0.0, $sales)))) ?>
      </h4>
    </div>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="card p-3 h-100">
      <h6 class="fw-bold mb-3"><i class="fas fa-receipt text-gold me-2"></i>Purchase History</h6>
      <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
          <thead><tr><th>Receipt #</th><th>Total</th><th>Status</th><th>Date</th></tr></thead>
          <tbody>
            <?php if (empty($sales)): ?>
              <tr><td colspan="4" class="text-muted text-center py-3">No purchases recorded.</td></tr>
            <?php else: foreach ($sales as $s): ?>
              <tr>
                <td><a href="<?= e(url('modules/sales/receipt.php?id=' . (int) $s['id'])) ?>"><?= e($s['receipt_number']) ?></a></td>
                <td><?= e(formatMoney($s['total_amount'])) ?></td>
                <td><span class="badge <?= statusBadge($s['payment_status']) ?>"><?= e($s['payment_status']) ?></span></td>
                <td><?= e(date('d M Y', strtotime($s['sale_date']))) ?></td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card p-3 h-100">
      <h6 class="fw-bold mb-3"><i class="fas fa-ring text-gold me-2"></i>Custom Jewelry Orders</h6>
      <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
          <thead><tr><th>Order #</th><th>Jewelry</th><th>Est. Price</th><th>Status</th></tr></thead>
          <tbody>
            <?php if (empty($orders)): ?>
              <tr><td colspan="4" class="text-muted text-center py-3">No custom orders.</td></tr>
            <?php else: foreach ($orders as $o): ?>
              <tr>
                <td><?= e($o['order_code']) ?></td>
                <td><?= e($o['jewelry_type']) ?></td>
                <td><?= e(formatMoney($o['estimated_price'])) ?></td>
                <td><span class="badge <?= statusBadge($o['status']) ?>"><?= e($o['status']) ?></span></td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-12">
    <div class="card p-3">
      <h6 class="fw-bold mb-3"><i class="fas fa-shield-halved text-gold me-2"></i>Insurance Claims</h6>
      <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
          <thead><tr><th>Claim #</th><th>Insurer</th><th>Policy #</th><th>Incident</th><th>Claim Amount</th><th>Status</th></tr></thead>
          <tbody>
            <?php if (empty($claims)): ?>
              <tr><td colspan="6" class="text-muted text-center py-3">No insurance claims recorded.</td></tr>
            <?php else: foreach ($claims as $cl): ?>
              <tr>
                <td><span class="badge bg-navy"><?= e($cl['claim_code']) ?></span></td>
                <td><?= e($cl['insurance_company']) ?></td>
                <td><?= e($cl['policy_number']) ?></td>
                <td><?= e($cl['incident_type']) ?> (<?= e(date('d M Y', strtotime($cl['incident_date']))) ?>)</td>
                <td><?= e(formatMoney($cl['claim_amount'])) ?></td>
                <td><span class="badge <?= statusBadge($cl['status']) ?>"><?= e($cl['status']) ?></span></td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
