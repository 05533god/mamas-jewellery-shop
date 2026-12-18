<?php
require_once __DIR__ . '/../../includes/auth.php';
requireLogin();
if (!can('*') && !can('reports.inventory')) {
    requirePermission('*');
}

$pdo = getDB();
$pageTitle = 'Management Reports & Analytics';

$startDate = $_GET['start_date'] ?? date('Y-m-01');
$endDate   = $_GET['end_date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
    $startDate = date('Y-m-01');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
    $endDate = date('Y-m-d');
}

// 1. Best-selling products
$bestSelling = $pdo->prepare(
    "SELECT p.product_code, p.name, SUM(si.quantity) AS units_sold, SUM(si.line_total) AS revenue
     FROM sale_items si
     INNER JOIN sales s ON s.id = si.sale_id
     INNER JOIN products p ON p.id = si.product_id
     WHERE s.payment_status = 'Paid' AND DATE(s.sale_date) BETWEEN ? AND ?
     GROUP BY p.id, p.product_code, p.name
     ORDER BY units_sold DESC LIMIT 10"
);
$bestSelling->execute([$startDate, $endDate]);
$bestProducts = $bestSelling->fetchAll();

// 2. Low-stock & Slow-moving
$slowDays = max(1, (int) setting('slow_moving_days', '60'));
$lowStock = $pdo->query("SELECT product_code, name, quantity, min_stock_level FROM products WHERE status = 'active' AND quantity <= min_stock_level")->fetchAll();
$slowMoving = $pdo->query("SELECT product_code, name, quantity, last_sold_at FROM products WHERE status = 'active' AND (last_sold_at IS NULL OR last_sold_at < DATE_SUB(NOW(), INTERVAL {$slowDays} DAY))")->fetchAll();

// 3. Insurance claims report
$claimsReport = $pdo->prepare("SELECT claim_code, insurance_company, claim_amount, approved_amount, status, created_at FROM insurance_claims WHERE DATE(created_at) BETWEEN ? AND ? ORDER BY created_at DESC");
$claimsReport->execute([$startDate, $endDate]);
$claims = $claimsReport->fetchAll();

// 4. Custom orders report
$ordersReport = $pdo->prepare("SELECT order_code, jewelry_type, estimated_price, final_price, status, created_at FROM custom_orders WHERE DATE(created_at) BETWEEN ? AND ? ORDER BY created_at DESC");
$ordersReport->execute([$startDate, $endDate]);
$orders = $ordersReport->fetchAll();

include __DIR__ . '/../../includes/header.php';
?>

<div class="card p-3 mb-4 no-print">
  <form class="row g-2 align-items-end" method="GET">
    <div class="col-md-3">
      <label class="form-label small fw-semibold">From Date</label>
      <input type="date" name="start_date" class="form-control form-control-sm" value="<?= e($startDate) ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label small fw-semibold">To Date</label>
      <input type="date" name="end_date" class="form-control form-control-sm" value="<?= e($endDate) ?>">
    </div>
    <div class="col-md-6 d-flex flex-wrap gap-2">
      <button class="btn btn-sm btn-navy" type="submit"><i class="fas fa-filter me-1"></i>Apply Filter</button>
      <a href="export.php?type=sales&start_date=<?= urlencode($startDate) ?>&end_date=<?= urlencode($endDate) ?>" class="btn btn-sm btn-outline-success">
        <i class="fas fa-file-csv me-1"></i>Export Sales CSV
      </a>
      <a href="export.php?type=inventory" class="btn btn-sm btn-outline-dark">
        <i class="fas fa-file-csv me-1"></i>Export Inventory CSV
      </a>
      <button type="button" onclick="window.print()" class="btn btn-sm btn-gold">
        <i class="fas fa-file-pdf me-1"></i>Print / Save PDF
      </button>
    </div>
  </form>
</div>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="card p-3 h-100">
      <h6 class="fw-bold mb-3"><i class="fas fa-trophy text-gold me-2"></i>Best-Selling Jewelry Products</h6>
      <table class="table table-sm mb-0">
        <thead><tr><th>Code</th><th>Product</th><th>Units</th><th>Revenue</th></tr></thead>
        <tbody>
          <?php if (empty($bestProducts)): ?>
            <tr><td colspan="4" class="text-muted text-center">No sales in selected range.</td></tr>
          <?php else: foreach ($bestProducts as $bp): ?>
            <tr>
              <td><?= e($bp['product_code']) ?></td>
              <td><?= e($bp['name']) ?></td>
              <td class="fw-bold"><?= (int) $bp['units_sold'] ?></td>
              <td><?= e(formatMoney($bp['revenue'])) ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card p-3 h-100">
      <h6 class="fw-bold mb-3"><i class="fas fa-triangle-exclamation text-danger me-2"></i>Low-Stock &amp; Slow-Moving Stock</h6>
      <div class="small fw-semibold text-danger mb-1">Low Stock (Reorder Required)</div>
      <ul class="list-group list-group-flush mb-3 small">
        <?php if (empty($lowStock)): ?><li class="list-group-item text-muted">All products adequately stocked.</li>
        <?php else: foreach ($lowStock as $ls): ?>
          <li class="list-group-item d-flex justify-content-between">
            <span><?= e($ls['product_code']) ?> - <?= e($ls['name']) ?></span>
            <span class="badge bg-danger"><?= (int) $ls['quantity'] ?> / Min <?= (int) $ls['min_stock_level'] ?></span>
          </li>
        <?php endforeach; endif; ?>
      </ul>
      <div class="small fw-semibold text-warning mb-1">Slow-Moving (No sale in <?= $slowDays ?>+ days)</div>
      <ul class="list-group list-group-flush small">
        <?php if (empty($slowMoving)): ?><li class="list-group-item text-muted">None.</li>
        <?php else: foreach ($slowMoving as $sm): ?>
          <li class="list-group-item d-flex justify-content-between">
            <span><?= e($sm['product_code']) ?> - <?= e($sm['name']) ?></span>
            <span class="text-muted"><?= (int) $sm['quantity'] ?> in stock</span>
          </li>
        <?php endforeach; endif; ?>
      </ul>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card p-3 h-100">
      <h6 class="fw-bold mb-3"><i class="fas fa-shield-halved text-gold me-2"></i>Insurance Claims Report</h6>
      <table class="table table-sm mb-0">
        <thead><tr><th>Claim</th><th>Insurer</th><th>Claimed</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($claims as $cl): ?>
            <tr>
              <td><?= e($cl['claim_code']) ?></td>
              <td><?= e($cl['insurance_company']) ?></td>
              <td><?= e(formatMoney($cl['claim_amount'])) ?></td>
              <td><span class="badge <?= statusBadge($cl['status']) ?>"><?= e($cl['status']) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card p-3 h-100">
      <h6 class="fw-bold mb-3"><i class="fas fa-ring text-gold me-2"></i>Custom Orders Report</h6>
      <table class="table table-sm mb-0">
        <thead><tr><th>Order</th><th>Type</th><th>Est. Price</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($orders as $o): ?>
            <tr>
              <td><?= e($o['order_code']) ?></td>
              <td><?= e($o['jewelry_type']) ?></td>
              <td><?= e(formatMoney($o['estimated_price'])) ?></td>
              <td><span class="badge <?= statusBadge($o['status']) ?>"><?= e($o['status']) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
