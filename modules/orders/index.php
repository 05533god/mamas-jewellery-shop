<?php
require_once __DIR__ . '/../../includes/auth.php';
requireLogin();
if (!can('orders.view') && !can('orders.own')) {
    requirePermission('orders.view');
}

$pdo = getDB();
$user = currentUser();
$isCustomer = $user['role_slug'] === 'customer';
$allowCustomerOrders = setting('order_allow_customer_requests', '1') === '1';
$canCreateOrder = can('orders.manage') || can('customers.create') || ($isCustomer && can('orders.request') && $allowCustomerOrders);
$defaultKarat = setting('order_default_karat', '22K');
$defaultLeadDays = max(0, (int) setting('order_default_lead_days', '14'));
$defaultDueDate = $defaultLeadDays > 0 ? date('Y-m-d', strtotime("+{$defaultLeadDays} days")) : '';
$minDepositPct = max(0, min(100, (float) setting('order_min_deposit_pct', '30')));
$pageTitle = 'Custom Jewelry Orders';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create' && $canCreateOrder) {
        $customerId = $isCustomer ? (int) $user['customer_id'] : (int) ($_POST['customer_id'] ?? 0);
        $type       = trim($_POST['jewelry_type'] ?? '');
        $design     = trim($_POST['design_description'] ?? '');
        $materials  = trim($_POST['preferred_materials'] ?? '');
        $purity     = trim($_POST['gold_purity'] ?? '');
        $karat      = trim($_POST['karat'] ?? '');
        $gemstone   = trim($_POST['gemstone_type'] ?? '');
        $cert       = trim($_POST['gemstone_certification'] ?? '');
        $estWeight  = max(0, (float) ($_POST['estimated_weight_grams'] ?? 0));
        $estPrice   = max(0, (float) ($_POST['estimated_price'] ?? 0));
        $dueDate    = trim($_POST['due_date'] ?? '') ?: null;
        $goldsmithId= !$isCustomer && !empty($_POST['goldsmith_id']) ? (int) $_POST['goldsmith_id'] : null;

        if ($customerId <= 0 || $type === '' || $design === '' || $materials === '') {
            setFlash('danger', 'Customer, jewelry type, design description, and materials are required.');
        } else {
            $orderPrefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', setting('order_code_prefix', 'ORD')) ?: 'ORD');
            $code = generateCode($orderPrefix, 'custom_orders', 'order_code');
            $stmt = $pdo->prepare(
                'INSERT INTO custom_orders (order_code, customer_id, goldsmith_id, jewelry_type, design_description, preferred_materials,
                  gold_purity, karat, gemstone_type, gemstone_certification, estimated_weight_grams, estimated_price, due_date, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$code, $customerId, $goldsmithId, $type, $design, $materials, $purity, $karat, $gemstone, $cert, $estWeight, $estPrice, $dueDate, $user['id']]);
            $orderId = (int) $pdo->lastInsertId();
            logAudit($user['id'], 'CUSTOM_ORDER_CREATED', 'custom_orders', $orderId, "Created order {$code}");
            setFlash('success', "Custom jewelry order {$code} submitted successfully.");
        }
        redirect('modules/orders/index.php');
    }

    if ($action === 'update_status' && can('orders.manage')) {
        $id          = (int) ($_POST['id'] ?? 0);
        $status      = $_POST['status'] ?? 'Pending';
        $allowedStatuses = ['Pending', 'Approved', 'In Progress', 'Completed', 'Cancelled'];
        $goldsmithId = !empty($_POST['goldsmith_id']) ? (int) $_POST['goldsmith_id'] : null;
        $actualWeight= ($_POST['actual_weight_grams'] ?? '') !== '' ? max(0, (float) $_POST['actual_weight_grams']) : null;
        $finalPrice  = ($_POST['final_price'] ?? '') !== '' ? max(0, (float) $_POST['final_price']) : null;
        $verified    = isset($_POST['design_verified']) ? 1 : 0;

        if ($id <= 0 || !in_array($status, $allowedStatuses, true)) {
            setFlash('danger', 'Invalid order or status value.');
            redirect('modules/orders/index.php');
        }

        if (setting('order_require_goldsmith_progress', '0') === '1'
            && in_array($status, ['In Progress', 'Completed'], true)
            && $goldsmithId === null
        ) {
            setFlash('warning', "A goldsmith must be assigned before setting status to {$status}.");
            redirect('modules/orders/index.php');
        }

        $completedAt = $status === 'Completed' ? date('Y-m-d H:i:s') : null;
        $stmt = $pdo->prepare(
            'UPDATE custom_orders
             SET status = ?, goldsmith_id = ?, actual_weight_grams = ?, final_price = ?, design_verified = ?,
                 completed_at = COALESCE(?, completed_at)
             WHERE id = ?'
        );
        $stmt->execute([$status, $goldsmithId, $actualWeight, $finalPrice, $verified, $completedAt, $id]);

        // Notify customer if enabled in order settings
        if (setting('order_auto_notify_customer', '1') === '1') {
            $oInfo = $pdo->prepare('SELECT o.order_code, c.id AS cust_id, c.email, c.user_id FROM custom_orders o INNER JOIN customers c ON c.id = o.customer_id WHERE o.id = ?');
            $oInfo->execute([$id]);
            if ($row = $oInfo->fetch()) {
                createNotification(
                    $row['user_id'] ? (int) $row['user_id'] : null,
                    (int) $row['cust_id'],
                    'email',
                    $row['email'] ?: 'customer',
                    "Custom Order {$row['order_code']} Update",
                    "Your custom jewelry order {$row['order_code']} status is now: {$status}."
                );
            }
        }

        logAudit($user['id'], 'CUSTOM_ORDER_UPDATED', 'custom_orders', $id, "Order #{$id} updated to {$status}");
        setFlash('success', "Order status updated to {$status}.");
        redirect('modules/orders/index.php');
    }

    if ($action === 'add_material' && can('orders.materials')) {
        $orderId = (int) ($_POST['custom_order_id'] ?? 0);
        $matName = trim($_POST['material_name'] ?? '');
        $grade   = trim($_POST['purity_or_grade'] ?? '');
        $qty     = max(0, (float) ($_POST['quantity_grams'] ?? 0));
        $cost    = max(0, (float) ($_POST['unit_cost'] ?? 0));
        if ($orderId > 0 && $matName !== '' && $qty > 0) {
            $pdo->prepare(
                'INSERT INTO order_materials (custom_order_id, material_name, purity_or_grade, quantity_grams, unit_cost, recorded_by)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([$orderId, $matName, $grade, $qty, $cost, $user['id']]);
            logAudit($user['id'], 'ORDER_MATERIAL_ADDED', 'custom_orders', $orderId, "Added {$matName} ({$qty}g) to order #{$orderId}");
            setFlash('success', 'Material recorded for custom order.');
        } else {
            setFlash('danger', 'Material name and positive weight are required.');
        }
        redirect('modules/orders/index.php');
    }
}

$statusFilter = trim($_GET['status'] ?? '');
$where = '1=1';
$params = [];
if ($isCustomer) {
    $where .= ' AND o.customer_id = ?';
    $params[] = (int) ($user['customer_id'] ?? 0);
}
if ($statusFilter !== '') {
    $where .= ' AND o.status = ?';
    $params[] = $statusFilter;
}

$sql = "SELECT o.*, c.full_name AS customer_name, u.full_name AS goldsmith_name
        FROM custom_orders o
        INNER JOIN customers c ON c.id = o.customer_id
        LEFT JOIN users u ON u.id = o.goldsmith_id
        WHERE {$where}
        ORDER BY o.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$orderMaterialsMap = [];
if (!empty($orders) && can('orders.materials')) {
    $orderIds = array_map(static fn($o) => (int) $o['id'], $orders);
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $mStmt = $pdo->prepare("SELECT * FROM order_materials WHERE custom_order_id IN ({$placeholders}) ORDER BY created_at DESC");
    $mStmt->execute($orderIds);
    foreach ($mStmt->fetchAll() as $mRow) {
        $orderMaterialsMap[(int) $mRow['custom_order_id']][] = $mRow;
    }
}

$customersList = $isCustomer ? [] : $pdo->query('SELECT id, customer_code, full_name FROM customers ORDER BY full_name')->fetchAll();
$goldsmiths = $pdo->query("SELECT u.id, u.full_name FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE r.slug = 'goldsmith' AND u.status = 'active'")->fetchAll();

include __DIR__ . '/../../includes/header.php';
?>

<div class="card p-3 mb-4">
  <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
    <form class="d-flex gap-2" method="GET">
      <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
        <option value="">All Statuses</option>
        <?php foreach (['Pending','Approved','In Progress','Completed','Cancelled'] as $st): ?>
          <option value="<?= $st ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= $st ?></option>
        <?php endforeach; ?>
      </select>
    </form>
    <?php if ($canCreateOrder): ?>
    <button class="btn btn-gold" data-bs-toggle="modal" data-bs-target="#createOrderModal">
      <i class="fas fa-plus me-2"></i>New Custom Order Request
    </button>
    <?php elseif ($isCustomer): ?>
    <span class="small text-muted">New custom order requests are currently disabled by shop policy.</span>
    <?php endif; ?>
  </div>
</div>

<div class="card p-3">
  <div class="table-responsive">
    <table class="table table-hover align-middle">
      <thead>
        <tr>
          <th>Order ID</th>
          <th>Customer</th>
          <th>Jewelry &amp; Specs</th>
          <th>Goldsmith</th>
          <th>Est. / Final Price</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($orders)): ?>
          <tr><td colspan="7" class="text-center text-muted py-4">No custom orders found.</td></tr>
        <?php else: foreach ($orders as $o): ?>
          <tr>
            <td><span class="badge bg-navy"><?= e($o['order_code']) ?></span></td>
            <td class="fw-semibold"><?= e($o['customer_name']) ?></td>
            <td>
              <div class="fw-semibold"><?= e($o['jewelry_type']) ?></div>
              <small class="text-muted"><?= e($o['karat'] ?: $o['preferred_materials']) ?> <?= $o['gemstone_type'] ? '&bull; ' . e($o['gemstone_type']) : '' ?></small>
            </td>
            <td><?= e($o['goldsmith_name'] ?: 'Unassigned') ?></td>
            <td>
              <div>Est: <?= e(formatMoney($o['estimated_price'])) ?></div>
              <?php if ($o['final_price']): ?><small class="text-success fw-semibold">Final: <?= e(formatMoney($o['final_price'])) ?></small><?php endif; ?>
            </td>
            <td>
              <span class="badge <?= statusBadge($o['status']) ?>"><?= e($o['status']) ?></span>
              <?php if ($o['design_verified']): ?><div class="small text-success mt-1"><i class="fas fa-certificate"></i> Verified</div><?php endif; ?>
            </td>
            <td class="text-nowrap">
              <?php if (can('orders.manage')): ?>
                <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#manageOrderModal<?= (int) $o['id'] ?>">
                  <i class="fas fa-sliders"></i> Manage
                </button>
              <?php endif; ?>
              <?php if (can('orders.materials')): ?>
                <button class="btn btn-sm btn-outline-dark" data-bs-toggle="modal" data-bs-target="#materialModal<?= (int) $o['id'] ?>">
                  <i class="fas fa-scale-balanced"></i> Materials
                </button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php foreach ($orders as $o): ?>
  <?php if (can('orders.manage')): ?>
  <div class="modal fade" id="manageOrderModal<?= (int) $o['id'] ?>" tabindex="-1">
    <div class="modal-dialog">
      <form method="POST" class="modal-content">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="update_status">
        <input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
        <div class="modal-header bg-navy text-white">
          <h5 class="modal-title">Manage Order <?= e($o['order_code']) ?></h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body row g-3">
          <div class="col-12 small bg-light p-2 rounded">
            <strong>Design:</strong> <?= e($o['design_description']) ?>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Status</label>
            <select name="status" class="form-select">
              <?php foreach (['Pending','Approved','In Progress','Completed','Cancelled'] as $st): ?>
                <option value="<?= $st ?>" <?= $o['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Assign Goldsmith</label>
            <select name="goldsmith_id" class="form-select">
              <option value="">-- Unassigned --</option>
              <?php foreach ($goldsmiths as $g): ?>
                <option value="<?= (int) $g['id'] ?>" <?= (int) $o['goldsmith_id'] === (int) $g['id'] ? 'selected' : '' ?>><?= e($g['full_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Actual Weight (g)</label>
            <input type="number" step="0.001" min="0" name="actual_weight_grams" class="form-control" value="<?= e($o['actual_weight_grams']) ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Final Price (GHS)</label>
            <input type="number" step="0.01" min="0" name="final_price" class="form-control" value="<?= e($o['final_price']) ?>">
          </div>
          <div class="col-12">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="design_verified" id="dv<?= (int) $o['id'] ?>" <?= $o['design_verified'] ? 'checked' : '' ?>>
              <label class="form-check-label small fw-semibold" for="dv<?= (int) $o['id'] ?>">Design &amp; Purity Verified by Goldsmith</label>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="submit" class="btn btn-gold">Update Order</button>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>

  <?php if (can('orders.materials')): ?>
  <div class="modal fade" id="materialModal<?= (int) $o['id'] ?>" tabindex="-1">
    <div class="modal-dialog">
      <form method="POST" class="modal-content">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="add_material">
        <input type="hidden" name="custom_order_id" value="<?= (int) $o['id'] ?>">
        <div class="modal-header bg-navy text-white">
          <h5 class="modal-title">Record Materials: <?= e($o['order_code']) ?></h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body row g-3">
          <?php $mats = $orderMaterialsMap[(int) $o['id']] ?? []; ?>
          <?php if (!empty($mats)): ?>
            <div class="col-12">
              <div class="small fw-semibold mb-1">Recorded Materials</div>
              <ul class="list-group list-group-sm small mb-2">
                <?php foreach ($mats as $m): ?>
                  <li class="list-group-item d-flex justify-content-between align-items-center">
                    <span><?= e($m['material_name']) ?> <?= $m['purity_or_grade'] ? '(' . e($m['purity_or_grade']) . ')' : '' ?></span>
                    <span class="text-muted"><?= e(number_format((float) $m['quantity_grams'], 3)) ?>g &bull; <?= e(formatMoney($m['unit_cost'])) ?></span>
                  </li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>
          <div class="col-12">
            <label class="form-label small fw-semibold">Material / Gemstone *</label>
            <input type="text" name="material_name" class="form-control" placeholder="e.g. 22K Ashanti Gold" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Purity / Grade</label>
            <input type="text" name="purity_or_grade" class="form-control" placeholder="916 / VVS1">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Weight (grams)</label>
            <input type="number" step="0.001" min="0.001" name="quantity_grams" class="form-control" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Unit Cost (GHS)</label>
            <input type="number" step="0.01" min="0" name="unit_cost" class="form-control" required>
          </div>
        </div>
        <div class="modal-footer">
          <button type="submit" class="btn btn-gold">Record Material</button>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>
<?php endforeach; ?>

<!-- Create Custom Order Modal -->
<div class="modal fade" id="createOrderModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST" class="modal-content">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-header bg-navy text-white">
        <h5 class="modal-title"><i class="fas fa-ring text-warning me-2"></i>New Custom Jewelry Order</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <?php if (!$isCustomer): ?>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Customer *</label>
            <select name="customer_id" class="form-select" required>
              <option value="">-- Select Customer --</option>
              <?php foreach ($customersList as $cl): ?>
                <option value="<?= (int) $cl['id'] ?>"><?= e($cl['full_name']) ?> (<?= e($cl['customer_code']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Assign Goldsmith</label>
            <select name="goldsmith_id" class="form-select">
              <option value="">-- Assign Later --</option>
              <?php foreach ($goldsmiths as $g): ?>
                <option value="<?= (int) $g['id'] ?>"><?= e($g['full_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Jewelry Type *</label>
          <input type="text" name="jewelry_type" class="form-control" placeholder="e.g. Engagement Ring, Adinkra Pendant" required>
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Preferred Materials *</label>
          <input type="text" name="preferred_materials" class="form-control" placeholder="e.g. 22K Yellow Gold" required>
        </div>
        <div class="col-md-3">
          <label class="form-label small fw-semibold">Gold Purity</label>
          <input type="text" name="gold_purity" class="form-control" placeholder="916 / 750">
        </div>
        <div class="col-md-3">
          <label class="form-label small fw-semibold">Karat</label>
          <select name="karat" class="form-select">
            <?php foreach (['24K', '22K', '18K', '14K'] as $kOpt): ?>
              <option value="<?= $kOpt ?>" <?= $defaultKarat === $kOpt ? 'selected' : '' ?>><?= $kOpt ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label small fw-semibold">Gemstone</label>
          <input type="text" name="gemstone_type" class="form-control" placeholder="Diamond, Emerald...">
        </div>
        <div class="col-md-3">
          <label class="form-label small fw-semibold">Certification</label>
          <input type="text" name="gemstone_certification" class="form-control" placeholder="GIA / IGI / GSA">
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold">Est. Weight (grams)</label>
          <input type="number" step="0.001" name="estimated_weight_grams" class="form-control" value="10.000">
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold">Est. Price (<?= e(setting('currency_symbol', CURRENCY_SYMBOL)) ?>)</label>
          <input type="number" step="0.01" name="estimated_price" class="form-control" value="0.00">
          <?php if ($minDepositPct > 0): ?>
            <small class="text-muted">Min. deposit: <?= e((string) $minDepositPct) ?>%</small>
          <?php endif; ?>
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold">Target Due Date</label>
          <input type="date" name="due_date" class="form-control" value="<?= e($defaultDueDate) ?>">
        </div>
        <div class="col-12">
          <label class="form-label small fw-semibold">Design Description *</label>
          <textarea name="design_description" rows="3" class="form-control" placeholder="Describe engraving, size, Adinkra symbols, or setting style..." required></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-gold">Submit Order</button>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
