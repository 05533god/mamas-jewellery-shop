<?php
require_once __DIR__ . '/../../includes/auth.php';
requireLogin();
if (!can('sales.view') && !can('sales.own')) {
    requirePermission('sales.view');
}

$pdo = getDB();
$user = currentUser();
$isCustomer = $user['role_slug'] === 'customer';
$pageTitle = 'Sales & Payment History';

$q    = trim($_GET['q'] ?? '');
$date = trim($_GET['date'] ?? '');

$where = '1=1';
$params = [];
if ($isCustomer) {
    $where .= ' AND s.customer_id = ?';
    $params[] = (int) ($user['customer_id'] ?? 0);
}
if ($q !== '') {
    $where .= ' AND (s.receipt_number LIKE ? OR c.full_name LIKE ?)';
    $params[] = "%{$q}%";
    $params[] = "%{$q}%";
}
if ($date !== '') {
    $where .= ' AND DATE(s.sale_date) = ?';
    $params[] = $date;
}

$stmt = $pdo->prepare(
    "SELECT s.*, c.full_name AS customer_name, p.payment_method, p.transaction_ref
     FROM sales s
     INNER JOIN customers c ON c.id = s.customer_id
     LEFT JOIN payments p ON p.sale_id = s.id
     WHERE {$where}
     ORDER BY s.sale_date DESC"
);
$stmt->execute($params);
$sales = $stmt->fetchAll();

include __DIR__ . '/../../includes/header.php';
?>

<div class="card p-3 mb-4">
  <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
    <form class="d-flex flex-wrap gap-2" method="GET">
      <input type="text" name="q" class="form-control form-control-sm" placeholder="Receipt # or Customer..." value="<?= e($q) ?>">
      <input type="date" name="date" class="form-control form-control-sm" value="<?= e($date) ?>">
      <button class="btn btn-sm btn-navy" type="submit"><i class="fas fa-search"></i> Search</button>
      <?php if ($q !== '' || $date !== ''): ?><a href="index.php" class="btn btn-sm btn-outline-secondary">Reset</a><?php endif; ?>
    </form>
    <?php if (can('sales.create')): ?>
      <a href="pos.php" class="btn btn-sm btn-gold"><i class="fas fa-cash-register me-1"></i>Open POS</a>
    <?php endif; ?>
  </div>
</div>

<div class="card p-3">
  <div class="table-responsive">
    <table class="table table-hover align-middle">
      <thead>
        <tr><th>Receipt #</th><th>Customer</th><th>Method / Ref</th><th>Total</th><th>Status</th><th>Date</th><th>Receipt</th></tr>
      </thead>
      <tbody>
        <?php if (empty($sales)): ?>
          <tr><td colspan="7" class="text-center text-muted py-4">No sales found.</td></tr>
        <?php else: foreach ($sales as $s): ?>
          <tr>
            <td class="fw-semibold"><?= e($s['receipt_number']) ?></td>
            <td><?= e($s['customer_name']) ?></td>
            <td>
              <span class="text-uppercase small fw-semibold"><?= e($s['payment_method'] ?: '—') ?></span>
              <div class="small text-muted"><?= e($s['transaction_ref'] ?: '') ?></div>
            </td>
            <td class="fw-bold"><?= e(formatMoney($s['total_amount'])) ?></td>
            <td><span class="badge <?= statusBadge($s['payment_status']) ?>"><?= e($s['payment_status']) ?></span></td>
            <td><?= e(date('d M Y, H:i', strtotime($s['sale_date']))) ?></td>
            <td>
              <a href="receipt.php?id=<?= (int) $s['id'] ?>" class="btn btn-sm btn-outline-dark">
                <i class="fas fa-print me-1"></i>View / Print
              </a>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
