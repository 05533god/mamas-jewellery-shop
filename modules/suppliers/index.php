<?php
require_once __DIR__ . '/../../includes/auth.php';
requirePermission('suppliers.view');

$pdo = getDB();
$user = currentUser();
$pageTitle = 'Suppliers & Purchase Orders';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_supplier' && can('suppliers.manage')) {
        $code    = generateCode('SUP', 'suppliers', 'supplier_code');
        $company = trim($_POST['company_name'] ?? '');
        $person  = trim($_POST['contact_person'] ?? '');
        $phone   = trim($_POST['phone'] ?? '');
        $email   = trim($_POST['email'] ?? '') ?: null;
        $address = trim($_POST['address'] ?? '');
        $spec    = trim($_POST['specialty'] ?? '');

        if ($company === '' || $person === '' || $phone === '') {
            setFlash('danger', 'Company name, contact person, and phone are required.');
        } else {
            try {
                $pdo->prepare(
                    'INSERT INTO suppliers (supplier_code, company_name, contact_person, phone, email, address, specialty)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                )->execute([$code, $company, $person, $phone, $email, $address, $spec]);
                $supId = (int) $pdo->lastInsertId();
                logAudit($user['id'], 'SUPPLIER_CREATED', 'suppliers', $supId, "Registered supplier {$code} ({$company})");
                setFlash('success', "Supplier {$company} registered.");
            } catch (Throwable $e) {
                setFlash('danger', 'Failed to register supplier.');
            }
        }
        redirect('modules/suppliers/index.php');
    }

    if ($action === 'create_po' && can('purchase_orders.manage')) {
        $supplierId = (int) ($_POST['supplier_id'] ?? 0);
        $productId  = (int) ($_POST['product_id'] ?? 0);
        $qty        = max(1, (int) ($_POST['quantity_ordered'] ?? 1));
        $unitCost   = max(0, (float) ($_POST['unit_cost'] ?? 0));
        $expected   = trim($_POST['expected_date'] ?? '') ?: null;
        $notes      = trim($_POST['notes'] ?? '');

        if ($supplierId <= 0 || $productId <= 0 || $unitCost <= 0) {
            setFlash('danger', 'Supplier, product, and a positive unit cost are required.');
        } else {
            $poNum = generateCode('PO', 'purchase_orders', 'po_number');
            $totalCost = $qty * $unitCost;
            $pdo->beginTransaction();
            try {
                $pdo->prepare(
                    'INSERT INTO purchase_orders (po_number, supplier_id, ordered_by, status, total_cost, expected_date, notes)
                     VALUES (?, ?, ?, "Ordered", ?, ?, ?)'
                )->execute([$poNum, $supplierId, $user['id'], $totalCost, $expected, $notes]);
                $poId = (int) $pdo->lastInsertId();

                $pdo->prepare(
                    'INSERT INTO purchase_order_items (purchase_order_id, product_id, quantity_ordered, unit_cost)
                     VALUES (?, ?, ?, ?)'
                )->execute([$poId, $productId, $qty, $unitCost]);

                $pdo->commit();
                logAudit($user['id'], 'PO_CREATED', 'purchase_orders', $poId, "Created PO {$poNum}");
                setFlash('success', "Purchase Order {$poNum} created.");
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                setFlash('danger', 'Failed to create purchase order.');
            }
        }
        redirect('modules/suppliers/index.php');
    }

    if ($action === 'confirm_delivery' && can('purchase_orders.manage')) {
        $poId = (int) ($_POST['po_id'] ?? 0);
        $pdo->beginTransaction();
        try {
            $poStmt = $pdo->prepare('SELECT * FROM purchase_orders WHERE id = ? FOR UPDATE');
            $poStmt->execute([$poId]);
            $po = $poStmt->fetch();
            if (!$po || $po['status'] !== 'Ordered') {
                throw new RuntimeException('Purchase order is invalid or not in Ordered status.');
            }

            $itemsStmt = $pdo->prepare('SELECT * FROM purchase_order_items WHERE purchase_order_id = ?');
            $itemsStmt->execute([$poId]);
            $items = $itemsStmt->fetchAll();

            foreach ($items as $item) {
                $pStmt = $pdo->prepare('SELECT quantity FROM products WHERE id = ? FOR UPDATE');
                $pStmt->execute([$item['product_id']]);
                $prevQty = (int) $pStmt->fetchColumn();
                $newQty = $prevQty + (int) $item['quantity_ordered'];

                $pdo->prepare('UPDATE products SET quantity = ? WHERE id = ?')->execute([$newQty, $item['product_id']]);
                $pdo->prepare('UPDATE purchase_order_items SET quantity_received = ? WHERE id = ?')->execute([$item['quantity_ordered'], $item['id']]);
                $pdo->prepare(
                    'INSERT INTO stock_movements (product_id, movement_type, quantity_change, previous_qty, new_qty, reference_type, reference_id, reason, performed_by)
                     VALUES (?, "IN", ?, ?, ?, "purchase_order", ?, ?, ?)'
                )->execute([$item['product_id'], $item['quantity_ordered'], $prevQty, $newQty, $poId, "Delivery confirmed for {$po['po_number']}", $user['id']]);
            }

            $pdo->prepare('UPDATE purchase_orders SET status = "Delivered", delivered_at = NOW() WHERE id = ?')->execute([$poId]);
            $pdo->commit();
            logAudit($user['id'], 'PO_DELIVERED', 'purchase_orders', $poId, "Confirmed delivery for {$po['po_number']}");
            setFlash('success', "Delivery confirmed for {$po['po_number']}. Stock updated automatically!");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            setFlash('danger', $e->getMessage());
        }
        redirect('modules/suppliers/index.php');
    }

    if ($action === 'edit_supplier' && can('suppliers.manage')) {
        $supId   = (int) ($_POST['supplier_id'] ?? 0);
        $company = trim($_POST['company_name'] ?? '');
        $person  = trim($_POST['contact_person'] ?? '');
        $phone   = trim($_POST['phone'] ?? '');
        $email   = trim($_POST['email'] ?? '') ?: null;
        $address = trim($_POST['address'] ?? '');
        $spec    = trim($_POST['specialty'] ?? '');
        $status  = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

        if ($supId <= 0 || $company === '' || $person === '' || $phone === '') {
            setFlash('danger', 'Company name, contact person, and phone are required.');
        } else {
            $pdo->prepare(
                'UPDATE suppliers SET company_name = ?, contact_person = ?, phone = ?, email = ?, address = ?, specialty = ?, status = ? WHERE id = ?'
            )->execute([$company, $person, $phone, $email, $address, $spec, $status, $supId]);
            logAudit($user['id'], 'SUPPLIER_UPDATED', 'suppliers', $supId, "Updated supplier #{$supId} ({$company})");
            setFlash('success', "Supplier {$company} updated.");
        }
        redirect('modules/suppliers/index.php');
    }

    if ($action === 'cancel_po' && can('purchase_orders.manage')) {
        $poId = (int) ($_POST['po_id'] ?? 0);
        $stmt = $pdo->prepare('UPDATE purchase_orders SET status = "Cancelled" WHERE id = ? AND status = "Ordered"');
        $stmt->execute([$poId]);
        if ($stmt->rowCount() > 0) {
            logAudit($user['id'], 'PO_CANCELLED', 'purchase_orders', $poId, "Cancelled PO #{$poId}");
            setFlash('info', 'Purchase order cancelled.');
        } else {
            setFlash('warning', 'Purchase order could not be cancelled.');
        }
        redirect('modules/suppliers/index.php');
    }
}

$suppliers = $pdo->query('SELECT * FROM suppliers ORDER BY created_at DESC')->fetchAll();
$products  = $pdo->query("SELECT id, product_code, name, cost_price FROM products WHERE status = 'active' ORDER BY name")->fetchAll();
$pos       = $pdo->query(
    "SELECT po.*, s.company_name, u.full_name AS ordered_by_name
     FROM purchase_orders po
     INNER JOIN suppliers s ON s.id = po.supplier_id
     INNER JOIN users u ON u.id = po.ordered_by
     ORDER BY po.created_at DESC"
)->fetchAll();

include __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap gap-2 justify-content-end mb-3">
  <?php if (can('suppliers.manage')): ?>
    <button class="btn btn-navy btn-sm" data-bs-toggle="modal" data-bs-target="#addSupplierModal"><i class="fas fa-plus me-1"></i>Register Supplier</button>
  <?php endif; ?>
  <?php if (can('purchase_orders.manage')): ?>
    <button class="btn btn-gold btn-sm" data-bs-toggle="modal" data-bs-target="#addPoModal"><i class="fas fa-file-invoice me-1"></i>Create Purchase Order</button>
  <?php endif; ?>
</div>

<div class="row g-4">
  <div class="col-lg-5">
    <div class="card p-3 h-100">
      <h6 class="fw-bold mb-3"><i class="fas fa-truck text-gold me-2"></i>Registered Suppliers</h6>
      <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
          <thead><tr><th>Code</th><th>Company &amp; Contact</th><th>Specialty</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($suppliers as $s): ?>
              <tr>
                <td><span class="badge bg-navy"><?= e($s['supplier_code']) ?></span></td>
                <td>
                  <div class="fw-semibold"><?= e($s['company_name']) ?></div>
                  <small class="text-muted"><?= e($s['contact_person']) ?> &bull; <?= e($s['phone']) ?></small>
                </td>
                <td><small><?= e($s['specialty']) ?></small></td>
                <td>
                  <?php if (can('suppliers.manage')): ?>
                    <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editSupplierModal<?= (int) $s['id'] ?>" title="Edit Supplier"><i class="fas fa-pen"></i></button>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-lg-7">
    <div class="card p-3 h-100">
      <h6 class="fw-bold mb-3"><i class="fas fa-clipboard-list text-gold me-2"></i>Purchase Orders</h6>
      <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
          <thead><tr><th>PO #</th><th>Supplier</th><th>Total Cost</th><th>Status</th><th>Action</th></tr></thead>
          <tbody>
            <?php foreach ($pos as $po): ?>
              <tr>
                <td class="fw-semibold"><?= e($po['po_number']) ?></td>
                <td><?= e($po['company_name']) ?></td>
                <td><?= e(formatMoney($po['total_cost'])) ?></td>
                <td><span class="badge <?= statusBadge($po['status']) ?>"><?= e($po['status']) ?></span></td>
                <td class="text-nowrap">
                  <?php if ($po['status'] === 'Ordered' && can('purchase_orders.manage')): ?>
                    <form method="POST" class="d-inline" onsubmit="return confirm('Confirm delivery and update inventory stock?');">
                      <?= csrfField() ?>
                      <input type="hidden" name="action" value="confirm_delivery">
                      <input type="hidden" name="po_id" value="<?= (int) $po['id'] ?>">
                      <button class="btn btn-xs btn-success btn-sm"><i class="fas fa-check me-1"></i>Deliver</button>
                    </form>
                    <form method="POST" class="d-inline" onsubmit="return confirm('Cancel this purchase order?');">
                      <?= csrfField() ?>
                      <input type="hidden" name="action" value="cancel_po">
                      <input type="hidden" name="po_id" value="<?= (int) $po['id'] ?>">
                      <button class="btn btn-sm btn-outline-danger" title="Cancel PO"><i class="fas fa-times"></i></button>
                    </form>
                  <?php else: ?>
                    <small class="text-muted"><?= $po['delivered_at'] ? e(date('d M Y', strtotime($po['delivered_at']))) : '—' ?></small>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php if (can('suppliers.manage')): ?>
  <?php foreach ($suppliers as $s): ?>
  <div class="modal fade" id="editSupplierModal<?= (int) $s['id'] ?>" tabindex="-1">
    <div class="modal-dialog">
      <form method="POST" class="modal-content">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="edit_supplier">
        <input type="hidden" name="supplier_id" value="<?= (int) $s['id'] ?>">
        <div class="modal-header bg-navy text-white">
          <h5 class="modal-title">Edit Supplier: <?= e($s['supplier_code']) ?></h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body row g-3">
          <div class="col-12"><label class="form-label small fw-semibold">Company Name *</label><input type="text" name="company_name" class="form-control" value="<?= e($s['company_name']) ?>" required></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Contact Person *</label><input type="text" name="contact_person" class="form-control" value="<?= e($s['contact_person']) ?>" required></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Phone *</label><input type="text" name="phone" class="form-control" value="<?= e($s['phone']) ?>" required></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Email</label><input type="email" name="email" class="form-control" value="<?= e($s['email']) ?>"></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Specialty</label><input type="text" name="specialty" class="form-control" value="<?= e($s['specialty']) ?>"></div>
          <div class="col-md-8"><label class="form-label small fw-semibold">Address</label><input type="text" name="address" class="form-control" value="<?= e($s['address']) ?>"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Status</label>
            <select name="status" class="form-select">
              <option value="active" <?= $s['status'] === 'active' ? 'selected' : '' ?>>Active</option>
              <option value="inactive" <?= $s['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
          </div>
        </div>
        <div class="modal-footer"><button type="submit" class="btn btn-gold">Save Supplier</button></div>
      </form>
    </div>
  </div>
  <?php endforeach; ?>
<?php endif; ?>

<!-- Add Supplier Modal -->
<div class="modal fade" id="addSupplierModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" class="modal-content">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="create_supplier">
      <div class="modal-header bg-navy text-white">
        <h5 class="modal-title">Register Supplier</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-12"><label class="form-label small fw-semibold">Company Name *</label><input type="text" name="company_name" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Contact Person *</label><input type="text" name="contact_person" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Phone *</label><input type="text" name="phone" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Email</label><input type="email" name="email" class="form-control"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Specialty</label><input type="text" name="specialty" class="form-control"></div>
        <div class="col-12"><label class="form-label small fw-semibold">Address</label><input type="text" name="address" class="form-control"></div>
      </div>
      <div class="modal-footer"><button type="submit" class="btn btn-gold">Save Supplier</button></div>
    </form>
  </div>
</div>

<!-- Create PO Modal -->
<div class="modal fade" id="addPoModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" class="modal-content">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="create_po">
      <div class="modal-header bg-navy text-white">
        <h5 class="modal-title">Create Purchase Order</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-12">
          <label class="form-label small fw-semibold">Supplier *</label>
          <select name="supplier_id" class="form-select" required>
            <?php foreach ($suppliers as $s): ?>
              <option value="<?= (int) $s['id'] ?>"><?= e($s['company_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12">
          <label class="form-label small fw-semibold">Jewelry Product *</label>
          <select name="product_id" class="form-select" required>
            <?php foreach ($products as $p): ?>
              <option value="<?= (int) $p['id'] ?>"><?= e($p['product_code']) ?> - <?= e($p['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Quantity *</label><input type="number" name="quantity_ordered" min="1" value="5" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Unit Cost (GHS) *</label><input type="number" step="0.01" name="unit_cost" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Expected Date</label><input type="date" name="expected_date" class="form-control"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Notes</label><input type="text" name="notes" class="form-control"></div>
      </div>
      <div class="modal-footer"><button type="submit" class="btn btn-gold">Submit PO</button></div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
