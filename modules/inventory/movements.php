<?php
require_once __DIR__ . '/../../includes/auth.php';
requirePermission('inventory.view');

$pdo = getDB();
$pageTitle = 'Stock Movement History';

$rows = $pdo->query(
    "SELECT sm.*, p.product_code, p.name AS product_name, u.full_name AS user_name
     FROM stock_movements sm
     INNER JOIN products p ON p.id = sm.product_id
     LEFT JOIN users u ON u.id = sm.performed_by
     ORDER BY sm.created_at DESC
     LIMIT 100"
)->fetchAll();

include __DIR__ . '/../../includes/header.php';
?>
<div class="mb-3">
  <a href="index.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i>Back to Inventory</a>
</div>
<div class="card p-3">
  <div class="table-responsive">
    <table class="table table-hover align-middle">
      <thead>
        <tr><th>Date</th><th>Product</th><th>Type</th><th>Change</th><th>Prev &rarr; New</th><th>Reason</th><th>By</th></tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr><td colspan="7" class="text-center text-muted py-4">No stock movements recorded yet.</td></tr>
        <?php else: foreach ($rows as $r): ?>
          <tr>
            <td><?= e(date('d M Y, H:i', strtotime($r['created_at']))) ?></td>
            <td><span class="badge bg-navy me-1"><?= e($r['product_code']) ?></span> <?= e($r['product_name']) ?></td>
            <td><span class="badge <?= $r['movement_type'] === 'IN' ? 'bg-success' : ($r['movement_type'] === 'OUT' ? 'bg-danger' : 'bg-warning text-dark') ?>"><?= e($r['movement_type']) ?></span></td>
            <td class="fw-bold"><?= $r['quantity_change'] > 0 ? '+' . (int) $r['quantity_change'] : (int) $r['quantity_change'] ?></td>
            <td><?= (int) $r['previous_qty'] ?> &rarr; <strong><?= (int) $r['new_qty'] ?></strong></td>
            <td><?= e($r['reason']) ?></td>
            <td><?= e($r['user_name'] ?: 'System') ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
