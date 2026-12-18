<?php
require_once __DIR__ . '/../../includes/auth.php';
requirePermission('*');

$pdo = getDB();
$user = currentUser();
$pageTitle = 'System Settings & Configuration';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_settings') {
        $discountPct = max(0, min(100, (float) ($_POST['attendant_max_discount_pct'] ?? 5)));
        $slowDays    = max(1, (int) ($_POST['slow_moving_days'] ?? 60));
        $pwMinLen    = max(6, min(64, (int) ($_POST['password_min_length'] ?? 8)));
        $maxAttempts = max(1, min(20, (int) ($_POST['login_max_attempts'] ?? 5)));
        $lockMins    = max(1, min(1440, (int) ($_POST['login_lockout_minutes'] ?? 15)));
        $orderPrefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($_POST['order_code_prefix'] ?? 'ORD')) ?: 'ORD');
        $orderPrefix = substr($orderPrefix, 0, 10);
        $defaultKarat = in_array($_POST['order_default_karat'] ?? '22K', ['24K', '22K', '18K', '14K'], true)
            ? $_POST['order_default_karat']
            : '22K';
        $leadDays    = max(0, min(365, (int) ($_POST['order_default_lead_days'] ?? 14)));
        $minDeposit  = max(0, min(100, (float) ($_POST['order_min_deposit_pct'] ?? 30)));

        $payload = [
            'app_name'                   => trim($_POST['app_name'] ?? '') ?: APP_NAME,
            'shop_name'                  => trim($_POST['shop_name'] ?? '') ?: "Mama's Jewelry Shop",
            'sidebar_title'              => trim($_POST['sidebar_title'] ?? '') ?: "Mama's Jewelry",
            'sidebar_tagline'            => trim($_POST['sidebar_tagline'] ?? ''),
            'shop_location'              => trim($_POST['shop_location'] ?? '') ?: SHOP_LOCATION,
            'shop_address'               => trim($_POST['shop_address'] ?? ''),
            'shop_phone'                 => trim($_POST['shop_phone'] ?? ''),
            'shop_email'                 => trim($_POST['shop_email'] ?? ''),
            'currency_symbol'            => trim($_POST['currency_symbol'] ?? '') ?: 'GHS',
            'login_subtitle'             => trim($_POST['login_subtitle'] ?? ''),
            'show_demo_accounts'         => isset($_POST['show_demo_accounts']) ? '1' : '0',
            'sidebar_badge_text'         => trim($_POST['sidebar_badge_text'] ?? ''),
            'footer_left_text'           => trim($_POST['footer_left_text'] ?? ''),
            'footer_right_text'          => trim($_POST['footer_right_text'] ?? ''),
            'receipt_footer_note'        => trim($_POST['receipt_footer_note'] ?? ''),
            'insurance_banner_text'      => trim($_POST['insurance_banner_text'] ?? ''),
            'attendant_max_discount_pct' => (string) $discountPct,
            'slow_moving_days'           => (string) $slowDays,
            'password_min_length'        => (string) $pwMinLen,
            'password_require_uppercase' => isset($_POST['password_require_uppercase']) ? '1' : '0',
            'password_require_number'    => isset($_POST['password_require_number']) ? '1' : '0',
            'password_require_symbol'    => isset($_POST['password_require_symbol']) ? '1' : '0',
            'login_max_attempts'         => (string) $maxAttempts,
            'login_lockout_minutes'      => (string) $lockMins,
            'order_code_prefix'                => $orderPrefix,
            'order_default_karat'              => $defaultKarat,
            'order_default_lead_days'          => (string) $leadDays,
            'order_min_deposit_pct'            => (string) $minDeposit,
            'order_require_goldsmith_progress' => isset($_POST['order_require_goldsmith_progress']) ? '1' : '0',
            'order_allow_customer_requests'    => isset($_POST['order_allow_customer_requests']) ? '1' : '0',
            'order_auto_notify_customer'       => isset($_POST['order_auto_notify_customer']) ? '1' : '0',
        ];

        saveSettings($payload, (int) $user['id']);
        setFlash('success', 'System settings updated dynamically across the application.');
        redirect('modules/settings/index.php');
    }

    if ($action === 'change_admin_password') {
        $currentPw = $_POST['current_password'] ?? '';
        $newPw     = $_POST['new_password'] ?? '';
        $confirmPw = $_POST['confirm_password'] ?? '';

        $uStmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
        $uStmt->execute([(int) $user['id']]);
        $currentHash = (string) $uStmt->fetchColumn();

        if ($currentPw === '' || !password_verify($currentPw, $currentHash)) {
            setFlash('danger', 'Your current password is incorrect.');
        } elseif ($newPw !== $confirmPw) {
            setFlash('danger', 'New password and confirmation do not match.');
        } elseif ($pwErr = validatePasswordPolicy($newPw)) {
            setFlash('danger', $pwErr);
        } else {
            $newHash = password_hash($newPw, PASSWORD_BCRYPT);
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$newHash, (int) $user['id']]);
            logAudit((int) $user['id'], 'ADMIN_PASSWORD_CHANGED', 'users', (int) $user['id'], 'Administrator changed own password');
            setFlash('success', 'Your administrator password has been updated.');
        }
        redirect('modules/settings/index.php');
    }

    if ($action === 'create_category') {
        $name = trim($_POST['cat_name'] ?? '');
        $desc = trim($_POST['cat_description'] ?? '');
        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));
        if ($name === '' || $slug === '') {
            setFlash('danger', 'Category name is required.');
        } else {
            try {
                $pdo->prepare('INSERT INTO categories (name, slug, description) VALUES (?, ?, ?)')
                    ->execute([$name, $slug, $desc]);
                logAudit((int) $user['id'], 'CATEGORY_CREATED', 'categories', (int) $pdo->lastInsertId(), "Created category {$name}");
                setFlash('success', "Category '{$name}' added.");
            } catch (PDOException $e) {
                setFlash('danger', 'Category name or slug already exists.');
            }
        }
        redirect('modules/settings/index.php');
    }

    if ($action === 'edit_category') {
        $catId = (int) ($_POST['cat_id'] ?? 0);
        $name  = trim($_POST['cat_name'] ?? '');
        $desc  = trim($_POST['cat_description'] ?? '');
        $slug  = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));
        if ($catId > 0 && $name !== '' && $slug !== '') {
            try {
                $pdo->prepare('UPDATE categories SET name = ?, slug = ?, description = ? WHERE id = ?')
                    ->execute([$name, $slug, $desc, $catId]);
                logAudit((int) $user['id'], 'CATEGORY_UPDATED', 'categories', $catId, "Updated category #{$catId} to {$name}");
                setFlash('success', 'Category updated.');
            } catch (PDOException $e) {
                setFlash('danger', 'Category update failed (duplicate slug/name).');
            }
        } else {
            setFlash('danger', 'Invalid category details.');
        }
        redirect('modules/settings/index.php');
    }

    if ($action === 'delete_category') {
        $catId = (int) ($_POST['cat_id'] ?? 0);
        $usedStmt = $pdo->prepare('SELECT COUNT(*) FROM products WHERE category_id = ?');
        $usedStmt->execute([$catId]);
        if ((int) $usedStmt->fetchColumn() > 0) {
            setFlash('warning', 'Cannot delete a category that is currently assigned to products.');
        } elseif ($catId > 0) {
            $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$catId]);
            logAudit((int) $user['id'], 'CATEGORY_DELETED', 'categories', $catId, "Deleted category #{$catId}");
            setFlash('success', 'Category deleted.');
        }
        redirect('modules/settings/index.php');
    }
}

$cfg = getSettings();
$categories = $pdo->query(
    'SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count
     FROM categories c ORDER BY c.name'
)->fetchAll();

include __DIR__ . '/../../includes/header.php';
?>

<form method="POST" class="mb-4">
  <?= csrfField() ?>
  <input type="hidden" name="action" value="save_settings">

  <div class="row g-4">
    <div class="col-lg-6">
      <div class="card p-3 h-100">
        <h6 class="fw-bold mb-3"><i class="fas fa-store text-gold me-2"></i>Shop Identity &amp; Branding</h6>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Application Title</label>
            <input type="text" name="app_name" class="form-control form-control-sm" value="<?= e($cfg['app_name']) ?>" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Shop Name (Login &amp; Receipts)</label>
            <input type="text" name="shop_name" class="form-control form-control-sm" value="<?= e($cfg['shop_name']) ?>" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Sidebar Brand Title</label>
            <input type="text" name="sidebar_title" class="form-control form-control-sm" value="<?= e($cfg['sidebar_title']) ?>" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Sidebar Tagline</label>
            <input type="text" name="sidebar_tagline" class="form-control form-control-sm" value="<?= e($cfg['sidebar_tagline']) ?>" placeholder="Optional">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Topbar Location</label>
            <input type="text" name="shop_location" class="form-control form-control-sm" value="<?= e($cfg['shop_location']) ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Currency Symbol</label>
            <input type="text" name="currency_symbol" class="form-control form-control-sm" value="<?= e($cfg['currency_symbol']) ?>" maxlength="10" required>
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold">Full Street Address (Receipts)</label>
            <input type="text" name="shop_address" class="form-control form-control-sm" value="<?= e($cfg['shop_address']) ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Shop Phone</label>
            <input type="text" name="shop_phone" class="form-control form-control-sm" value="<?= e($cfg['shop_phone']) ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Shop Email</label>
            <input type="email" name="shop_email" class="form-control form-control-sm" value="<?= e($cfg['shop_email']) ?>">
          </div>
        </div>
      </div>
    </div>

    <div class="col-lg-6">
      <div class="card p-3 h-100">
        <h6 class="fw-bold mb-3"><i class="fas fa-sliders text-gold me-2"></i>Descriptions, Visibility &amp; Rules</h6>
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label small fw-semibold">Login Subtitle</label>
            <input type="text" name="login_subtitle" class="form-control form-control-sm" value="<?= e($cfg['login_subtitle']) ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Footer Left Text</label>
            <input type="text" name="footer_left_text" class="form-control form-control-sm" value="<?= e($cfg['footer_left_text']) ?>" placeholder="Leave blank to hide">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Footer Right Text</label>
            <input type="text" name="footer_right_text" class="form-control form-control-sm" value="<?= e($cfg['footer_right_text']) ?>" placeholder="Leave blank to hide">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Sidebar Bottom Badge Text</label>
            <input type="text" name="sidebar_badge_text" class="form-control form-control-sm" value="<?= e($cfg['sidebar_badge_text']) ?>" placeholder="Leave blank to hide">
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Attendant Max Disc. (%)</label>
            <input type="number" step="0.5" min="0" max="100" name="attendant_max_discount_pct" class="form-control form-control-sm" value="<?= e($cfg['attendant_max_discount_pct']) ?>">
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Slow-Moving (Days)</label>
            <input type="number" min="1" name="slow_moving_days" class="form-control form-control-sm" value="<?= e($cfg['slow_moving_days']) ?>">
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold">Receipt Footer Note</label>
            <textarea name="receipt_footer_note" rows="2" class="form-control form-control-sm"><?= e($cfg['receipt_footer_note']) ?></textarea>
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold">Insurance Gateway Banner (leave blank to hide)</label>
            <input type="text" name="insurance_banner_text" class="form-control form-control-sm" value="<?= e($cfg['insurance_banner_text']) ?>">
          </div>
          <div class="col-12">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="show_demo_accounts" id="showDemoCheck" <?= $cfg['show_demo_accounts'] === '1' ? 'checked' : '' ?>>
              <label class="form-check-label small fw-semibold" for="showDemoCheck">Show Demo Credentials Helper on Login Page</label>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="col-lg-6">
      <div class="card p-3 h-100">
        <h6 class="fw-bold mb-3"><i class="fas fa-shield-halved text-gold me-2"></i>Password &amp; Security Policy</h6>
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Min Password Length</label>
            <input type="number" min="6" max="64" name="password_min_length" class="form-control form-control-sm" value="<?= e($cfg['password_min_length']) ?>" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Max Login Attempts</label>
            <input type="number" min="1" max="20" name="login_max_attempts" class="form-control form-control-sm" value="<?= e($cfg['login_max_attempts']) ?>" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Lockout (Minutes)</label>
            <input type="number" min="1" max="1440" name="login_lockout_minutes" class="form-control form-control-sm" value="<?= e($cfg['login_lockout_minutes']) ?>" required>
          </div>
          <div class="col-12">
            <div class="form-check mb-1">
              <input class="form-check-input" type="checkbox" name="password_require_uppercase" id="pwUpperCheck" <?= $cfg['password_require_uppercase'] === '1' ? 'checked' : '' ?>>
              <label class="form-check-label small fw-semibold" for="pwUpperCheck">Require at least one uppercase letter (A-Z)</label>
            </div>
            <div class="form-check mb-1">
              <input class="form-check-input" type="checkbox" name="password_require_number" id="pwNumCheck" <?= $cfg['password_require_number'] === '1' ? 'checked' : '' ?>>
              <label class="form-check-label small fw-semibold" for="pwNumCheck">Require at least one number (0-9)</label>
            </div>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="password_require_symbol" id="pwSymCheck" <?= $cfg['password_require_symbol'] === '1' ? 'checked' : '' ?>>
              <label class="form-check-label small fw-semibold" for="pwSymCheck">Require at least one special character (!@#$...)</label>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="col-lg-6">
      <div class="card p-3 h-100">
        <h6 class="fw-bold mb-3"><i class="fas fa-ring text-gold me-2"></i>Custom Order Settings</h6>
        <div class="row g-3">
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Order Prefix</label>
            <input type="text" maxlength="10" name="order_code_prefix" class="form-control form-control-sm" value="<?= e($cfg['order_code_prefix']) ?>" required>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Default Karat</label>
            <select name="order_default_karat" class="form-select form-select-sm">
              <?php foreach (['24K', '22K', '18K', '14K'] as $kOpt): ?>
                <option value="<?= $kOpt ?>" <?= $cfg['order_default_karat'] === $kOpt ? 'selected' : '' ?>><?= $kOpt ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Lead Time (Days)</label>
            <input type="number" min="0" max="365" name="order_default_lead_days" class="form-control form-control-sm" value="<?= e($cfg['order_default_lead_days']) ?>">
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Min Deposit (%)</label>
            <input type="number" step="1" min="0" max="100" name="order_min_deposit_pct" class="form-control form-control-sm" value="<?= e($cfg['order_min_deposit_pct']) ?>">
          </div>
          <div class="col-12">
            <div class="form-check mb-1">
              <input class="form-check-input" type="checkbox" name="order_require_goldsmith_progress" id="ordGoldsmithCheck" <?= $cfg['order_require_goldsmith_progress'] === '1' ? 'checked' : '' ?>>
              <label class="form-check-label small fw-semibold" for="ordGoldsmithCheck">Require assigned goldsmith before moving order to In Progress / Completed</label>
            </div>
            <div class="form-check mb-1">
              <input class="form-check-input" type="checkbox" name="order_allow_customer_requests" id="ordCustReqCheck" <?= $cfg['order_allow_customer_requests'] === '1' ? 'checked' : '' ?>>
              <label class="form-check-label small fw-semibold" for="ordCustReqCheck">Allow customers to submit new custom order requests</label>
            </div>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="order_auto_notify_customer" id="ordNotifyCheck" <?= $cfg['order_auto_notify_customer'] === '1' ? 'checked' : '' ?>>
              <label class="form-check-label small fw-semibold" for="ordNotifyCheck">Auto-notify customer when custom order status changes</label>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="d-flex justify-content-end mt-3">
    <button type="submit" class="btn btn-gold px-4">
      <i class="fas fa-save me-2"></i>Save System Settings
    </button>
  </div>
</form>

<div class="card p-3 mb-4">
  <h6 class="fw-bold mb-3"><i class="fas fa-key text-gold me-2"></i>Change Administrator Password</h6>
  <form method="POST" class="row g-3 align-items-end">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="change_admin_password">
    <div class="col-md-3">
      <label class="form-label small fw-semibold">Current Password *</label>
      <input type="password" name="current_password" class="form-control form-control-sm" required>
    </div>
    <div class="col-md-3">
      <label class="form-label small fw-semibold">New Password (<?= e(passwordPolicyHint()) ?>) *</label>
      <input type="password" name="new_password" class="form-control form-control-sm" required>
    </div>
    <div class="col-md-3">
      <label class="form-label small fw-semibold">Confirm New Password *</label>
      <input type="password" name="confirm_password" class="form-control form-control-sm" required>
    </div>
    <div class="col-md-3">
      <button type="submit" class="btn btn-sm btn-navy w-100">
        <i class="fas fa-lock me-1"></i>Update Password
      </button>
    </div>
  </form>
</div>

<div class="card p-3">
  <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
    <h6 class="fw-bold mb-0"><i class="fas fa-tags text-gold me-2"></i>Jewelry Product Categories</h6>
    <button class="btn btn-sm btn-navy" data-bs-toggle="modal" data-bs-target="#addCategoryModal">
      <i class="fas fa-plus me-1"></i>Add Category
    </button>
  </div>
  <div class="table-responsive">
    <table class="table table-sm table-hover align-middle mb-0">
      <thead>
        <tr><th>Name</th><th>Slug</th><th>Description</th><th>Products</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($categories as $cat): ?>
          <tr>
            <td class="fw-semibold"><?= e($cat['name']) ?></td>
            <td><code><?= e($cat['slug']) ?></code></td>
            <td><small class="text-muted"><?= e($cat['description']) ?></small></td>
            <td><span class="badge bg-secondary"><?= (int) $cat['product_count'] ?></span></td>
            <td class="text-nowrap">
              <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editCategoryModal<?= (int) $cat['id'] ?>"><i class="fas fa-pen"></i></button>
              <?php if ((int) $cat['product_count'] === 0): ?>
                <form method="POST" class="d-inline" onsubmit="return confirm('Delete this category?');">
                  <?= csrfField() ?>
                  <input type="hidden" name="action" value="delete_category">
                  <input type="hidden" name="cat_id" value="<?= (int) $cat['id'] ?>">
                  <button class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php foreach ($categories as $cat): ?>
  <div class="modal fade" id="editCategoryModal<?= (int) $cat['id'] ?>" tabindex="-1">
    <div class="modal-dialog">
      <form method="POST" class="modal-content">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="edit_category">
        <input type="hidden" name="cat_id" value="<?= (int) $cat['id'] ?>">
        <div class="modal-header bg-navy text-white">
          <h5 class="modal-title">Edit Category</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body row g-3">
          <div class="col-12">
            <label class="form-label small fw-semibold">Category Name *</label>
            <input type="text" name="cat_name" class="form-control" value="<?= e($cat['name']) ?>" required>
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold">Description</label>
            <input type="text" name="cat_description" class="form-control" value="<?= e($cat['description']) ?>">
          </div>
        </div>
        <div class="modal-footer">
          <button type="submit" class="btn btn-gold">Save Category</button>
        </div>
      </form>
    </div>
  </div>
<?php endforeach; ?>

<div class="modal fade" id="addCategoryModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" class="modal-content">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="create_category">
      <div class="modal-header bg-navy text-white">
        <h5 class="modal-title">Add Jewelry Category</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-12">
          <label class="form-label small fw-semibold">Category Name *</label>
          <input type="text" name="cat_name" class="form-control" required>
        </div>
        <div class="col-12">
          <label class="form-label small fw-semibold">Description</label>
          <input type="text" name="cat_description" class="form-control">
        </div>
      </div>
      <div class="modal-footer">
        <button type="submit" class="btn btn-gold">Add Category</button>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
