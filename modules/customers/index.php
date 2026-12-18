<?php
require_once __DIR__ . '/../../includes/auth.php';
requirePermission('customers.view');

$pdo = getDB();
$user = currentUser();
$pageTitle = 'Customer Management';

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create' && can('customers.create')) {
        $fullName = trim($_POST['full_name'] ?? '');
        $phone    = trim($_POST['phone'] ?? '');
        $email    = trim($_POST['email'] ?? '') ?: null;
        $address  = trim($_POST['address'] ?? '');
        $city     = trim($_POST['city'] ?? 'Kumasi');
        $ghanaCard= trim($_POST['ghana_card_no'] ?? '') ?: null;

        if ($fullName === '' || $phone === '') {
            setFlash('danger', 'Full name and phone number are required.');
        } else {
            try {
                $code = generateCode('CUST', 'customers', 'customer_code');
                $stmt = $pdo->prepare(
                    'INSERT INTO customers (customer_code, full_name, phone, email, address, city, ghana_card_no, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$code, $fullName, $phone, $email, $address, $city, $ghanaCard, $user['id']]);
                $newId = (int) $pdo->lastInsertId();
                logAudit($user['id'], 'CUSTOMER_CREATED', 'customers', $newId, "Registered customer {$code} ({$fullName})");
                setFlash('success', "Customer {$fullName} ({$code}) registered successfully.");
            } catch (PDOException $e) {
                setFlash('danger', 'Could not register customer (duplicate phone or email).');
            }
        }
        redirect('modules/customers/index.php');
    }

    if ($action === 'edit' && can('customers.edit')) {
        $id       = (int) ($_POST['id'] ?? 0);
        $fullName = trim($_POST['full_name'] ?? '');
        $phone    = trim($_POST['phone'] ?? '');
        $email    = trim($_POST['email'] ?? '') ?: null;
        $address  = trim($_POST['address'] ?? '');
        $city     = trim($_POST['city'] ?? 'Kumasi');

        if ($id > 0 && $fullName !== '' && $phone !== '') {
            try {
                $stmt = $pdo->prepare(
                    'UPDATE customers SET full_name = ?, phone = ?, email = ?, address = ?, city = ? WHERE id = ?'
                );
                $stmt->execute([$fullName, $phone, $email, $address, $city, $id]);
                logAudit($user['id'], 'CUSTOMER_UPDATED', 'customers', $id, "Updated customer #{$id}");
                setFlash('success', 'Customer record updated.');
            } catch (PDOException $e) {
                setFlash('danger', 'Update failed: phone or email already in use.');
            }
        } else {
            setFlash('danger', 'Full name and phone number are required.');
        }
        redirect('modules/customers/index.php');
    }

    if ($action === 'delete' && can('*')) {
        $id = (int) ($_POST['id'] ?? 0);
        $check = $pdo->prepare(
            'SELECT (SELECT COUNT(*) FROM sales WHERE customer_id = ?) +
                    (SELECT COUNT(*) FROM custom_orders WHERE customer_id = ?) +
                    (SELECT COUNT(*) FROM insurance_claims WHERE customer_id = ?)'
        );
        $check->execute([$id, $id, $id]);
        if ((int) $check->fetchColumn() > 0) {
            setFlash('warning', 'Cannot delete customer with existing sales, custom orders, or insurance claims.');
        } else {
            $pdo->prepare('DELETE FROM customers WHERE id = ?')->execute([$id]);
            logAudit($user['id'], 'CUSTOMER_DELETED', 'customers', $id, "Deleted customer #{$id}");
            setFlash('success', 'Customer record deleted.');
        }
        redirect('modules/customers/index.php');
    }
}

// Search & Pagination
$q = trim($_GET['q'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

$where = '1=1';
$params = [];
if ($q !== '') {
    $where = '(customer_code LIKE ? OR full_name LIKE ? OR phone LIKE ? OR email LIKE ?)';
    $like = "%{$q}%";
    $params = [$like, $like, $like, $like];
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM customers WHERE {$where}");
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));

$stmt = $pdo->prepare("SELECT * FROM customers WHERE {$where} ORDER BY created_at DESC LIMIT {$perPage} OFFSET {$offset}");
$stmt->execute($params);
$customers = $stmt->fetchAll();

include __DIR__ . '/../../includes/header.php';
?>

<div class="card p-3 mb-4">
  <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
    <form class="d-flex gap-2 flex-grow-1" style="max-width:460px;" method="GET">
      <input type="text" name="q" class="form-control" placeholder="Search by ID, name, phone, email..." value="<?= e($q) ?>">
      <button class="btn btn-navy" type="submit"><i class="fas fa-search"></i></button>
      <?php if ($q !== ''): ?><a href="index.php" class="btn btn-outline-secondary">Reset</a><?php endif; ?>
    </form>

    <?php if (can('customers.create')): ?>
      <button class="btn btn-gold" data-bs-toggle="modal" data-bs-target="#addCustomerModal">
        <i class="fas fa-user-plus me-2"></i>Register Customer
      </button>
    <?php endif; ?>
  </div>
</div>

<div class="card p-3">
  <div class="table-responsive">
    <table class="table table-hover align-middle">
      <thead>
        <tr>
          <th>Customer ID</th>
          <th>Full Name</th>
          <th>Phone</th>
          <th>Email</th>
          <th>City</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($customers)): ?>
          <tr><td colspan="6" class="text-center text-muted py-4">No customers found.</td></tr>
        <?php else: ?>
          <?php foreach ($customers as $c): ?>
            <tr>
              <td><span class="badge bg-navy"><?= e($c['customer_code']) ?></span></td>
              <td class="fw-semibold"><?= e($c['full_name']) ?></td>
              <td><?= e($c['phone']) ?></td>
              <td><?= e($c['email'] ?: '—') ?></td>
              <td><?= e($c['city']) ?></td>
              <td class="text-nowrap">
                <a href="view.php?id=<?= (int) $c['id'] ?>" class="btn btn-sm btn-outline-dark" title="Purchase & Order History">
                  <i class="fas fa-eye"></i>
                </a>
                <?php if (can('customers.edit')): ?>
                  <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editCustomerModal<?= (int) $c['id'] ?>" title="Edit">
                    <i class="fas fa-pen"></i>
                  </button>
                <?php endif; ?>
                <?php if (can('*')): ?>
                  <form method="POST" class="d-inline" onsubmit="return confirm('Delete this customer?');">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                    <button class="btn btn-sm btn-outline-danger" title="Delete"><i class="fas fa-trash"></i></button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($totalPages > 1): ?>
    <nav class="mt-3">
      <ul class="pagination pagination-sm justify-content-end mb-0">
        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
          <li class="page-item <?= $i === $page ? 'active' : '' ?>">
            <a class="page-link" href="?page=<?= $i ?>&q=<?= urlencode($q) ?>"><?= $i ?></a>
          </li>
        <?php endfor; ?>
      </ul>
    </nav>
  <?php endif; ?>
</div>

<?php if (can('customers.edit')): ?>
  <?php foreach ($customers as $c): ?>
    <div class="modal fade" id="editCustomerModal<?= (int) $c['id'] ?>" tabindex="-1">
      <div class="modal-dialog">
        <form method="POST" class="modal-content">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="edit">
          <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
          <div class="modal-header bg-navy text-white">
            <h5 class="modal-title">Edit Customer: <?= e($c['customer_code']) ?></h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body row g-3">
            <div class="col-12">
              <label class="form-label small fw-semibold">Full Name *</label>
              <input type="text" name="full_name" class="form-control" value="<?= e($c['full_name']) ?>" required>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Phone *</label>
              <input type="text" name="phone" class="form-control" value="<?= e($c['phone']) ?>" required>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Email</label>
              <input type="email" name="email" class="form-control" value="<?= e($c['email']) ?>">
            </div>
            <div class="col-md-8">
              <label class="form-label small fw-semibold">Address</label>
              <input type="text" name="address" class="form-control" value="<?= e($c['address']) ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-semibold">City</label>
              <input type="text" name="city" class="form-control" value="<?= e($c['city']) ?>">
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-gold">Save Changes</button>
          </div>
        </form>
      </div>
    </div>
  <?php endforeach; ?>
<?php endif; ?>

<!-- Add Customer Modal -->
<div class="modal fade" id="addCustomerModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" class="modal-content">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-header bg-navy text-white">
        <h5 class="modal-title"><i class="fas fa-user-plus text-warning me-2"></i>Register New Customer</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-12">
          <label class="form-label small fw-semibold">Full Name *</label>
          <input type="text" name="full_name" class="form-control" required>
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Phone Number *</label>
          <input type="text" name="phone" class="form-control" placeholder="+233..." required>
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Email Address</label>
          <input type="email" name="email" class="form-control">
        </div>
        <div class="col-md-8">
          <label class="form-label small fw-semibold">Address</label>
          <input type="text" name="address" class="form-control" placeholder="Street / Suburb">
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold">City</label>
          <input type="text" name="city" class="form-control" value="Kumasi">
        </div>
        <div class="col-12">
          <label class="form-label small fw-semibold">Ghana Card No. (Optional)</label>
          <input type="text" name="ghana_card_no" class="form-control" placeholder="GHA-XXXXXXXXX-X">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-gold">Register Customer</button>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
