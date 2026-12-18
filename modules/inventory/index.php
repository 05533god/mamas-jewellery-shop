<?php
require_once __DIR__ . '/../../includes/auth.php';
requirePermission('inventory.view');

$pdo = getDB();
$user = currentUser();
$pageTitle = 'Jewelry Inventory Management';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_product' && can('inventory.manage')) {
        $code     = generateCode('JWL', 'products', 'product_code');
        $catId    = (int) ($_POST['category_id'] ?? 1);
        $name     = trim($_POST['name'] ?? '');
        $desc     = trim($_POST['description'] ?? '');
        $design   = trim($_POST['design_style'] ?? '');
        $material = trim($_POST['material'] ?? 'Yellow Gold');
        $purity   = trim($_POST['gold_purity'] ?? '');
        $karat    = trim($_POST['karat'] ?? '');
        $weight   = (float) ($_POST['weight_grams'] ?? 0);
        $gemType  = trim($_POST['gemstone_type'] ?? '') ?: null;
        $gemCarat = $_POST['gemstone_carat'] !== '' ? (float) $_POST['gemstone_carat'] : null;
        $price    = (float) ($_POST['price'] ?? 0);
        $cost     = (float) ($_POST['cost_price'] ?? 0);
        $qty      = max(0, (int) ($_POST['quantity'] ?? 0));
        $minStock = max(1, (int) ($_POST['min_stock_level'] ?? 3));

        if ($name === '' || $price <= 0) {
            setFlash('danger', 'Product name and valid selling price are required.');
        } else {
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO products (product_code, category_id, name, description, design_style, material, gold_purity, karat,
                      weight_grams, gemstone_type, gemstone_carat, price, cost_price, quantity, min_stock_level)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$code, $catId, $name, $desc, $design, $material, $purity, $karat, $weight, $gemType, $gemCarat, $price, $cost, $qty, $minStock]);
                $prodId = (int) $pdo->lastInsertId();

                if ($qty > 0) {
                    $pdo->prepare(
                        'INSERT INTO stock_movements (product_id, movement_type, quantity_change, previous_qty, new_qty, reference_type, reason, performed_by)
                         VALUES (?, "IN", ?, 0, ?, "manual", "Initial stock entry", ?)'
                    )->execute([$prodId, $qty, $qty, $user['id']]);
                }

                $pdo->commit();
                logAudit($user['id'], 'PRODUCT_CREATED', 'products', $prodId, "Added {$code} - {$name}");
                setFlash('success', "Product {$name} ({$code}) added to inventory.");
            } catch (Throwable $e) {
                $pdo->rollBack();
                setFlash('danger', 'Failed to add product: ' . $e->getMessage());
            }
        }
        redirect('modules/inventory/index.php');
    }

    if ($action === 'adjust_stock' && can('inventory.manage')) {
        $prodId = (int) ($_POST['product_id'] ?? 0);
        $type   = $_POST['movement_type'] ?? 'IN';
        $delta  = abs((int) ($_POST['quantity_change'] ?? 0));
        $reason = trim($_POST['reason'] ?? 'Manual stock adjustment');

        if (!in_array($type, ['IN', 'OUT'], true)) {
            setFlash('danger', 'Invalid stock movement type.');
        } elseif ($prodId > 0 && $delta > 0) {
            $pdo->beginTransaction();
            try {
                $curStmt = $pdo->prepare('SELECT quantity, name FROM products WHERE id = ? FOR UPDATE');
                $curStmt->execute([$prodId]);
                $prod = $curStmt->fetch();
                if (!$prod) {
                    throw new RuntimeException('Product not found.');
                }
                $prevQty = (int) $prod['quantity'];
                if ($type === 'OUT' && $delta > $prevQty) {
                    throw new RuntimeException("Cannot deduct {$delta} units; only {$prevQty} in stock.");
                }
                $signedDelta = ($type === 'OUT') ? -$delta : $delta;
                $newQty = $prevQty + $signedDelta;

                $pdo->prepare('UPDATE products SET quantity = ? WHERE id = ?')->execute([$newQty, $prodId]);
                $pdo->prepare(
                    'INSERT INTO stock_movements (product_id, movement_type, quantity_change, previous_qty, new_qty, reference_type, reason, performed_by)
                     VALUES (?, ?, ?, ?, ?, "manual", ?, ?)'
                )->execute([$prodId, $type, $signedDelta, $prevQty, $newQty, $reason, $user['id']]);

                $pdo->commit();
                logAudit($user['id'], 'STOCK_ADJUSTED', 'products', $prodId, "{$prod['name']} {$prevQty} -> {$newQty} ({$reason})");
                setFlash('success', "Stock updated for {$prod['name']}: {$newQty} units.");
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                setFlash('danger', $e->getMessage());
            }
        }
        redirect('modules/inventory/index.php');
    }

    if ($action === 'add_cert' && (can('inventory.manage') || can('certifications.manage'))) {
        $prodId  = (int) ($_POST['product_id'] ?? 0);
        $certNo  = trim($_POST['certificate_number'] ?? '');
        $body    = trim($_POST['issuing_body'] ?? '');
        $gem     = trim($_POST['gemstone_or_metal'] ?? '');
        $grade   = trim($_POST['grade_or_purity'] ?? '');
        $issued  = trim($_POST['issued_date'] ?? '') ?: null;
        if ($prodId > 0 && $certNo !== '' && $body !== '') {
            try {
                $pdo->prepare(
                    'INSERT INTO jewelry_certifications (product_id, certificate_number, issuing_body, gemstone_or_metal, grade_or_purity, issued_date, verified_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                )->execute([$prodId, $certNo, $body, $gem, $grade, $issued, $user['id']]);
                logAudit($user['id'], 'CERTIFICATION_ADDED', 'jewelry_certifications', (int) $pdo->lastInsertId(), "Attached {$certNo} to product #{$prodId}");
                setFlash('success', "Certification {$certNo} attached.");
            } catch (PDOException $e) {
                setFlash('danger', 'Certificate number already exists.');
            }
        }
        redirect('modules/inventory/index.php');
    }

    if ($action === 'edit_product' && can('inventory.manage')) {
        $prodId   = (int) ($_POST['product_id'] ?? 0);
        $catId    = (int) ($_POST['category_id'] ?? 1);
        $name     = trim($_POST['name'] ?? '');
        $desc     = trim($_POST['description'] ?? '');
        $design   = trim($_POST['design_style'] ?? '');
        $material = trim($_POST['material'] ?? 'Yellow Gold');
        $purity   = trim($_POST['gold_purity'] ?? '');
        $karat    = trim($_POST['karat'] ?? '');
        $weight   = max(0, (float) ($_POST['weight_grams'] ?? 0));
        $gemType  = trim($_POST['gemstone_type'] ?? '') ?: null;
        $gemCarat = ($_POST['gemstone_carat'] ?? '') !== '' ? max(0, (float) $_POST['gemstone_carat']) : null;
        $price    = max(0, (float) ($_POST['price'] ?? 0));
        $cost     = max(0, (float) ($_POST['cost_price'] ?? 0));
        $minStock = max(1, (int) ($_POST['min_stock_level'] ?? 3));
        $status   = ($_POST['status'] ?? 'active') === 'discontinued' ? 'discontinued' : 'active';

        if ($prodId <= 0 || $name === '' || $price <= 0) {
            setFlash('danger', 'Valid product, name, and selling price are required.');
        } else {
            $pdo->prepare(
                'UPDATE products
                 SET category_id = ?, name = ?, description = ?, design_style = ?, material = ?, gold_purity = ?, karat = ?,
                     weight_grams = ?, gemstone_type = ?, gemstone_carat = ?, price = ?, cost_price = ?, min_stock_level = ?, status = ?
                 WHERE id = ?'
            )->execute([$catId, $name, $desc, $design, $material, $purity, $karat, $weight, $gemType, $gemCarat, $price, $cost, $minStock, $status, $prodId]);
            logAudit($user['id'], 'PRODUCT_UPDATED', 'products', $prodId, "Updated product #{$prodId} ({$name})");
            setFlash('success', "Product '{$name}' updated.");
        }
        redirect('modules/inventory/index.php');
    }
}

$filter = $_GET['filter'] ?? 'all';
$q = trim($_GET['q'] ?? '');
$slowDays = max(1, (int) setting('slow_moving_days', '60'));

$where = $filter === 'discontinued' ? "p.status = 'discontinued'" : "p.status = 'active'";
$params = [];
if ($q !== '') {
    $where .= ' AND (p.product_code LIKE ? OR p.name LIKE ? OR p.karat LIKE ? OR p.gemstone_type LIKE ?)';
    $like = "%{$q}%";
    $params = [$like, $like, $like, $like];
}
if ($filter === 'low_stock') {
    $where .= ' AND p.quantity <= p.min_stock_level';
} elseif ($filter === 'slow_moving') {
    $where .= " AND (p.last_sold_at IS NULL OR p.last_sold_at < DATE_SUB(NOW(), INTERVAL {$slowDays} DAY))";
}

$stmt = $pdo->prepare(
    "SELECT p.*, c.name AS category_name,
            (SELECT COUNT(*) FROM jewelry_certifications jc WHERE jc.product_id = p.id) AS cert_count
     FROM products p
     INNER JOIN categories c ON c.id = p.category_id
     WHERE {$where}
     ORDER BY p.quantity ASC, p.created_at DESC"
);
$stmt->execute($params);
$products = $stmt->fetchAll();

$lowStockItems = $pdo->query("SELECT id, product_code, name, quantity, min_stock_level FROM products WHERE status = 'active' AND quantity <= min_stock_level")->fetchAll();
$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();

include __DIR__ . '/../../includes/header.php';
?>

<?php if (!empty($lowStockItems)): ?>
  <div class="alert alert-warning d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
    <div>
      <i class="fas fa-triangle-exclamation me-2"></i>
      <strong>Low-Stock Alert:</strong> <?= count($lowStockItems) ?> product(s) are at or below minimum stock level.
      Reorder suggested:
      <?php foreach ($lowStockItems as $ls): ?>
        <span class="badge bg-danger ms-1"><?= e($ls['product_code']) ?> (<?= (int) $ls['quantity'] ?> left)</span>
      <?php endforeach; ?>
    </div>
    <a href="?filter=low_stock" class="btn btn-sm btn-dark">Filter Low Stock</a>
  </div>
<?php endif; ?>

<div class="card p-3 mb-4">
  <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
    <div class="d-flex flex-wrap gap-2 align-items-center">
      <form class="d-flex gap-2" method="GET">
        <input type="hidden" name="filter" value="<?= e($filter) ?>">
        <input type="text" name="q" class="form-control form-control-sm" placeholder="Search code, name, karat..." value="<?= e($q) ?>">
        <button class="btn btn-sm btn-navy" type="submit"><i class="fas fa-search"></i></button>
        <?php if ($q !== '' || $filter !== 'all'): ?><a href="index.php" class="btn btn-sm btn-outline-secondary">Reset</a><?php endif; ?>
      </form>
      <div class="btn-group btn-group-sm">
        <a href="?filter=all&q=<?= urlencode($q) ?>" class="btn <?= $filter === 'all' ? 'btn-navy' : 'btn-outline-secondary' ?>">All</a>
        <a href="?filter=low_stock&q=<?= urlencode($q) ?>" class="btn <?= $filter === 'low_stock' ? 'btn-danger' : 'btn-outline-danger' ?>">Low Stock</a>
        <a href="?filter=slow_moving&q=<?= urlencode($q) ?>" class="btn <?= $filter === 'slow_moving' ? 'btn-warning' : 'btn-outline-warning text-dark' ?>">Slow Moving</a>
        <a href="?filter=discontinued&q=<?= urlencode($q) ?>" class="btn <?= $filter === 'discontinued' ? 'btn-secondary' : 'btn-outline-secondary' ?>">Discontinued</a>
      </div>
    </div>

    <div class="d-flex gap-2">
      <a href="movements.php" class="btn btn-sm btn-outline-dark"><i class="fas fa-clock-rotate-left me-1"></i>Stock History</a>
      <?php if (can('inventory.manage')): ?>
        <button class="btn btn-sm btn-gold" data-bs-toggle="modal" data-bs-target="#addProductModal">
          <i class="fas fa-plus me-1"></i>Add Jewelry Product
        </button>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="card p-3">
  <div class="table-responsive">
    <table class="table table-hover align-middle">
      <thead>
        <tr>
          <th>Code</th>
          <th>Product &amp; Specs</th>
          <th>Category</th>
          <th>Weight</th>
          <th>Price</th>
          <th>Stock</th>
          <th>Certs</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($products)): ?>
          <tr><td colspan="8" class="text-center text-muted py-4">No jewelry products match your filter.</td></tr>
        <?php else: foreach ($products as $p): ?>
          <?php $isLow = (int) $p['quantity'] <= (int) $p['min_stock_level']; ?>
          <tr class="<?= $isLow ? 'table-warning' : '' ?>">
            <td><span class="badge bg-navy"><?= e($p['product_code']) ?></span></td>
            <td>
              <div class="fw-semibold"><?= e($p['name']) ?></div>
              <small class="text-muted">
                <?= e($p['karat'] ?: $p['material']) ?>
                <?= $p['gold_purity'] ? '(' . e($p['gold_purity']) . ')' : '' ?>
                <?= $p['gemstone_type'] ? ' &bull; ' . e($p['gemstone_type']) : '' ?>
              </small>
            </td>
            <td><?= e($p['category_name']) ?></td>
            <td><?= e(number_format((float) $p['weight_grams'], 2)) ?> g</td>
            <td class="fw-semibold"><?= e(formatMoney($p['price'])) ?></td>
            <td>
              <span class="badge <?= $p['quantity'] == 0 ? 'bg-danger' : ($isLow ? 'bg-warning text-dark' : 'bg-success') ?>">
                <?= (int) $p['quantity'] ?> (Min: <?= (int) $p['min_stock_level'] ?>)
              </span>
            </td>
            <td><span class="badge bg-info text-dark"><?= (int) $p['cert_count'] ?></span></td>
            <td class="text-nowrap">
              <?php if (can('inventory.manage')): ?>
                <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editProductModal<?= (int) $p['id'] ?>" title="Edit Product">
                  <i class="fas fa-pen"></i>
                </button>
                <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#adjustModal<?= (int) $p['id'] ?>" title="Adjust Stock">
                  <i class="fas fa-boxes-stacked"></i>
                </button>
              <?php endif; ?>
              <?php if (can('inventory.manage') || can('certifications.manage')): ?>
                <button class="btn btn-sm btn-outline-dark" data-bs-toggle="modal" data-bs-target="#certModal<?= (int) $p['id'] ?>" title="Add Certification">
                  <i class="fas fa-certificate"></i>
                </button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php foreach ($products as $p): ?>
  <?php if (can('inventory.manage')): ?>
  <div class="modal fade" id="editProductModal<?= (int) $p['id'] ?>" tabindex="-1">
    <div class="modal-dialog modal-lg">
      <form method="POST" class="modal-content">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="edit_product">
        <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
        <div class="modal-header bg-navy text-white">
          <h5 class="modal-title">Edit Product: <?= e($p['product_code']) ?></h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body row g-3">
          <div class="col-md-8">
            <label class="form-label small fw-semibold">Product Name *</label>
            <input type="text" name="name" class="form-control" value="<?= e($p['name']) ?>" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Category *</label>
            <select name="category_id" class="form-select">
              <?php foreach ($categories as $cat): ?>
                <option value="<?= (int) $cat['id'] ?>" <?= (int) $p['category_id'] === (int) $cat['id'] ? 'selected' : '' ?>><?= e($cat['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Material</label>
            <input type="text" name="material" class="form-control" value="<?= e($p['material']) ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Karat</label>
            <input type="text" name="karat" class="form-control" value="<?= e($p['karat']) ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Gold Purity</label>
            <input type="text" name="gold_purity" class="form-control" value="<?= e($p['gold_purity']) ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Weight (grams)</label>
            <input type="number" step="0.001" min="0" name="weight_grams" class="form-control" value="<?= e($p['weight_grams']) ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Gemstone Type</label>
            <input type="text" name="gemstone_type" class="form-control" value="<?= e($p['gemstone_type']) ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Gemstone Carat</label>
            <input type="number" step="0.01" min="0" name="gemstone_carat" class="form-control" value="<?= e($p['gemstone_carat']) ?>">
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Selling Price *</label>
            <input type="number" step="0.01" min="0.01" name="price" class="form-control" value="<?= e($p['price']) ?>" required>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Cost Price</label>
            <input type="number" step="0.01" min="0" name="cost_price" class="form-control" value="<?= e($p['cost_price']) ?>">
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Min Stock Level</label>
            <input type="number" min="1" name="min_stock_level" class="form-control" value="<?= (int) $p['min_stock_level'] ?>">
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Status</label>
            <select name="status" class="form-select">
              <option value="active" <?= $p['status'] === 'active' ? 'selected' : '' ?>>Active</option>
              <option value="discontinued" <?= $p['status'] === 'discontinued' ? 'selected' : '' ?>>Discontinued</option>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Design Style</label>
            <input type="text" name="design_style" class="form-control" value="<?= e($p['design_style']) ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Description</label>
            <input type="text" name="description" class="form-control" value="<?= e($p['description']) ?>">
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-gold">Save Changes</button>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>
<?php endforeach; ?>

<?php foreach ($products as $p): ?>
  <?php if (can('inventory.manage')): ?>
  <div class="modal fade" id="adjustModal<?= (int) $p['id'] ?>" tabindex="-1">
    <div class="modal-dialog">
      <form method="POST" class="modal-content">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="adjust_stock">
        <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
        <div class="modal-header bg-navy text-white">
          <h5 class="modal-title">Stock Adjustment: <?= e($p['product_code']) ?></h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body row g-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Movement Type</label>
            <select name="movement_type" class="form-select">
              <option value="IN">Stock IN (+)</option>
              <option value="OUT">Stock OUT (-)</option>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Quantity</label>
            <input type="number" name="quantity_change" min="1" class="form-control" required>
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold">Reason</label>
            <input type="text" name="reason" class="form-control" placeholder="e.g. Showroom restock / Audit correction" required>
          </div>
        </div>
        <div class="modal-footer">
          <button type="submit" class="btn btn-gold">Save Adjustment</button>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>

  <?php if (can('inventory.manage') || can('certifications.manage')): ?>
  <div class="modal fade" id="certModal<?= (int) $p['id'] ?>" tabindex="-1">
    <div class="modal-dialog">
      <form method="POST" class="modal-content">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="add_cert">
        <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
        <div class="modal-header bg-navy text-white">
          <h5 class="modal-title">Add Certification: <?= e($p['product_code']) ?></h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body row g-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Certificate Number *</label>
            <input type="text" name="certificate_number" class="form-control" placeholder="GIA-..." required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Issuing Body *</label>
            <input type="text" name="issuing_body" class="form-control" placeholder="GIA / IGI / GSA" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Gemstone / Metal *</label>
            <input type="text" name="gemstone_or_metal" class="form-control" value="<?= e($p['gemstone_type'] ?: $p['karat'] . ' Gold') ?>" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Grade / Purity *</label>
            <input type="text" name="grade_or_purity" class="form-control" placeholder="VVS1 / 916 Fineness" required>
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold">Issued Date</label>
            <input type="date" name="issued_date" class="form-control">
          </div>
        </div>
        <div class="modal-footer">
          <button type="submit" class="btn btn-gold">Save Certification</button>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>
<?php endforeach; ?>

<!-- Add Product Modal -->
<div class="modal fade" id="addProductModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST" class="modal-content">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="create_product">
      <div class="modal-header bg-navy text-white">
        <h5 class="modal-title"><i class="fas fa-gem text-warning me-2"></i>Register Jewelry Product</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-md-8">
          <label class="form-label small fw-semibold">Product Name *</label>
          <input type="text" name="name" class="form-control" required>
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold">Category *</label>
          <select name="category_id" class="form-select">
            <?php foreach ($categories as $cat): ?>
              <option value="<?= (int) $cat['id'] ?>"><?= e($cat['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold">Material</label>
          <input type="text" name="material" class="form-control" value="Yellow Gold">
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold">Karat</label>
          <select name="karat" class="form-select">
            <option value="24K">24K</option>
            <option value="22K" selected>22K</option>
            <option value="18K">18K</option>
            <option value="14K">14K</option>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold">Gold Purity</label>
          <input type="text" name="gold_purity" class="form-control" placeholder="916 / 750">
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold">Weight (grams)</label>
          <input type="number" step="0.001" name="weight_grams" class="form-control" value="10.000">
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold">Gemstone Type</label>
          <input type="text" name="gemstone_type" class="form-control" placeholder="Optional">
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold">Gemstone Carat</label>
          <input type="number" step="0.01" name="gemstone_carat" class="form-control" placeholder="Optional">
        </div>
        <div class="col-md-3">
          <label class="form-label small fw-semibold">Selling Price (GHS) *</label>
          <input type="number" step="0.01" name="price" class="form-control" required>
        </div>
        <div class="col-md-3">
          <label class="form-label small fw-semibold">Cost Price (GHS)</label>
          <input type="number" step="0.01" name="cost_price" class="form-control" value="0">
        </div>
        <div class="col-md-3">
          <label class="form-label small fw-semibold">Initial Stock</label>
          <input type="number" name="quantity" class="form-control" value="5" min="0">
        </div>
        <div class="col-md-3">
          <label class="form-label small fw-semibold">Min Stock Level</label>
          <input type="number" name="min_stock_level" class="form-control" value="3" min="1">
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Design Style</label>
          <input type="text" name="design_style" class="form-control" placeholder="e.g. Traditional Adinkra">
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Description</label>
          <input type="text" name="description" class="form-control">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-gold">Save Product</button>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
