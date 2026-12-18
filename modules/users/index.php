<?php
require_once __DIR__ . '/../../includes/auth.php';
requirePermission('*');

$pdo = getDB();
$user = currentUser();
$pageTitle = 'Users, Roles, Audit Logs & Backup';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_user') {
        $fullName = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $phone    = trim($_POST['phone'] ?? '');
        $roleId   = (int) ($_POST['role_id'] ?? 2);
        $password = $_POST['password'] ?? '';

        $roleStmt = $pdo->prepare('SELECT slug FROM roles WHERE id = ? LIMIT 1');
        $roleStmt->execute([$roleId]);
        $roleSlug = $roleStmt->fetchColumn();

        $pwError = validatePasswordPolicy($password);
        if ($fullName === '' || $username === '' || $email === '' || !$roleSlug) {
            setFlash('danger', 'All required fields and a valid role are required.');
        } elseif ($pwError !== null) {
            setFlash('danger', $pwError);
        } elseif ($roleSlug === 'customer' && $phone === '') {
            setFlash('danger', 'Phone number is required when creating a Customer account.');
        } else {
            try {
                $pdo->beginTransaction();
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $pdo->prepare(
                    'INSERT INTO users (role_id, full_name, username, email, phone, password_hash, status)
                     VALUES (?, ?, ?, ?, ?, ?, "active")'
                )->execute([$roleId, $fullName, $username, $email, $phone ?: null, $hash]);
                $newUid = (int) $pdo->lastInsertId();

                if ($roleSlug === 'customer') {
                    $custCode = generateCode('CUST', 'customers', 'customer_code');
                    $pdo->prepare(
                        'INSERT INTO customers (user_id, customer_code, full_name, phone, email, city, consent_data_processing, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, 1, ?)'
                    )->execute([$newUid, $custCode, $fullName, $phone, $email, 'Kumasi', $user['id']]);
                }

                $pdo->commit();
                logAudit($user['id'], 'USER_CREATED', 'users', $newUid, "Created user {$username}");
                setFlash('success', "User {$username} created.");
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                setFlash('danger', 'Username, email, or customer phone already exists.');
            }
        }
        redirect('modules/users/index.php');
    }

    if ($action === 'toggle_status') {
        $uid = (int) ($_POST['user_id'] ?? 0);
        if ($uid === (int) $user['id']) {
            setFlash('warning', 'You cannot suspend your own account.');
        } elseif ($uid > 0) {
            $cur = $pdo->prepare('SELECT status FROM users WHERE id = ?');
            $cur->execute([$uid]);
            $currentStatus = $cur->fetchColumn();
            if ($currentStatus === false) {
                setFlash('danger', 'User not found.');
            } else {
                $next = $currentStatus === 'active' ? 'suspended' : 'active';
                $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$next, $uid]);
                logAudit($user['id'], 'USER_STATUS_CHANGED', 'users', $uid, "Changed status to {$next}");
                setFlash('success', "User status changed to {$next}.");
            }
        }
        redirect('modules/users/index.php');
    }

    if ($action === 'backup_db') {
        $backupDir = ROOT_PATH . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'backups';
        if (!is_dir($backupDir) && !mkdir($backupDir, 0755, true) && !is_dir($backupDir)) {
            setFlash('danger', 'Could not create database backup directory.');
            redirect('modules/users/index.php');
        }
        $filename = 'mamas_jewelry_backup_' . date('Ymd_His') . '.sql';
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $sqlOut = "-- Mama's Jewelry Shop DB Backup " . date('c') . "\nSET FOREIGN_KEY_CHECKS=0;\n";
        foreach ($tables as $t) {
            $create = $pdo->query("SHOW CREATE TABLE `{$t}`")->fetch(PDO::FETCH_NUM);
            $sqlOut .= "\nDROP TABLE IF EXISTS `{$t}`;\n" . $create[1] . ";\n";
            $rows = $pdo->query("SELECT * FROM `{$t}`")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $cols = implode('`,`', array_keys($row));
                $vals = implode(',', array_map(static fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($row)));
                $sqlOut .= "INSERT INTO `{$t}` (`{$cols}`) VALUES ({$vals});\n";
            }
        }
        $sqlOut .= "SET FOREIGN_KEY_CHECKS=1;\n";
        if (file_put_contents($backupDir . DIRECTORY_SEPARATOR . $filename, $sqlOut) === false) {
            setFlash('danger', 'Failed to write database backup file.');
            redirect('modules/users/index.php');
        }
        logAudit($user['id'], 'DATABASE_BACKUP', 'database', null, "Created backup {$filename}");
        header('Content-Type: application/sql');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo $sqlOut;
        exit;
    }

    if ($action === 'edit_user') {
        $uid      = (int) ($_POST['user_id'] ?? 0);
        $fullName = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $phone    = trim($_POST['phone'] ?? '');
        $roleId   = (int) ($_POST['role_id'] ?? 0);
        $newPass  = $_POST['new_password'] ?? '';

        $roleStmt = $pdo->prepare('SELECT slug FROM roles WHERE id = ? LIMIT 1');
        $roleStmt->execute([$roleId]);
        $roleSlug = $roleStmt->fetchColumn();

        $pwError = $newPass !== '' ? validatePasswordPolicy($newPass) : null;
        if ($uid <= 0 || $fullName === '' || $username === '' || $email === '' || !$roleSlug) {
            setFlash('danger', 'Full name, username, email, and valid role are required.');
        } elseif ($pwError !== null) {
            setFlash('danger', $pwError);
        } else {
            try {
                $pdo->prepare('UPDATE users SET role_id = ?, full_name = ?, username = ?, email = ?, phone = ? WHERE id = ?')
                    ->execute([$roleId, $fullName, $username, $email, $phone ?: null, $uid]);
                if ($newPass !== '') {
                    $hash = password_hash($newPass, PASSWORD_BCRYPT);
                    $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $uid]);
                }
                logAudit($user['id'], 'USER_UPDATED', 'users', $uid, "Updated user {$username}");
                setFlash('success', "User {$username} updated.");
            } catch (PDOException $e) {
                setFlash('danger', 'Username or email already in use.');
            }
        }
        redirect('modules/users/index.php');
    }
}

$users = $pdo->query('SELECT u.*, r.name AS role_name FROM users u INNER JOIN roles r ON r.id = u.role_id ORDER BY u.id')->fetchAll();
$roles = $pdo->query('SELECT * FROM roles ORDER BY id')->fetchAll();
$logs  = $pdo->query('SELECT al.*, u.username FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id ORDER BY al.created_at DESC LIMIT 30')->fetchAll();

include __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap gap-2 justify-content-end mb-3">
  <form method="POST" class="d-inline">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="backup_db">
    <button class="btn btn-sm btn-navy"><i class="fas fa-database me-1"></i>Download SQL Backup</button>
  </form>
  <button class="btn btn-sm btn-gold" data-bs-toggle="modal" data-bs-target="#addUserModal">
    <i class="fas fa-user-plus me-1"></i>Add Staff / User
  </button>
</div>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="card p-3 h-100">
      <h6 class="fw-bold mb-3"><i class="fas fa-users-gear text-gold me-2"></i>System Users</h6>
      <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
          <thead><tr><th>Name</th><th>Role</th><th>Status</th><th>Action</th></tr></thead>
          <tbody>
            <?php foreach ($users as $u): ?>
              <tr>
                <td>
                  <div class="fw-semibold"><?= e($u['full_name']) ?></div>
                  <small class="text-muted"><?= e($u['username']) ?> &bull; <?= e($u['email']) ?></small>
                </td>
                <td><small><?= e($u['role_name']) ?></small></td>
                <td><span class="badge <?= statusBadge($u['status']) ?>"><?= e($u['status']) ?></span></td>
                <td class="text-nowrap">
                  <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editUserModal<?= (int) $u['id'] ?>" title="Edit User">
                    <i class="fas fa-pen"></i>
                  </button>
                  <?php if ((int) $u['id'] !== (int) $user['id']): ?>
                    <form method="POST" class="d-inline">
                      <?= csrfField() ?>
                      <input type="hidden" name="action" value="toggle_status">
                      <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                      <button class="btn btn-sm btn-outline-secondary">Toggle</button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card p-3 h-100">
      <h6 class="fw-bold mb-3"><i class="fas fa-shield-cat text-gold me-2"></i>Recent Security Audit Logs</h6>
      <div class="table-responsive" style="max-height:400px;">
        <table class="table table-sm table-hover mb-0">
          <thead><tr><th>Time</th><th>User</th><th>Action</th><th>Details</th></tr></thead>
          <tbody>
            <?php foreach ($logs as $l): ?>
              <tr>
                <td><small><?= e(date('d M H:i', strtotime($l['created_at']))) ?></small></td>
                <td><small><?= e($l['username'] ?: 'System') ?></small></td>
                <td><span class="badge bg-navy"><?= e($l['action']) ?></span></td>
                <td><small><?= e($l['details']) ?></small></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php foreach ($users as $u): ?>
<div class="modal fade" id="editUserModal<?= (int) $u['id'] ?>" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" class="modal-content">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="edit_user">
      <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
      <div class="modal-header bg-navy text-white">
        <h5 class="modal-title">Edit User: <?= e($u['username']) ?></h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-12"><label class="form-label small fw-semibold">Full Name *</label><input type="text" name="full_name" class="form-control" value="<?= e($u['full_name']) ?>" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Username *</label><input type="text" name="username" class="form-control" value="<?= e($u['username']) ?>" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Role *</label>
          <select name="role_id" class="form-select">
            <?php foreach ($roles as $r): ?>
              <option value="<?= (int) $r['id'] ?>" <?= (int) $u['role_id'] === (int) $r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Email *</label><input type="email" name="email" class="form-control" value="<?= e($u['email']) ?>" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Phone</label><input type="text" name="phone" class="form-control" value="<?= e($u['phone']) ?>"></div>
        <div class="col-12"><label class="form-label small fw-semibold">Reset Password (leave blank to keep current)</label><input type="password" name="new_password" class="form-control" placeholder="<?= e(passwordPolicyHint()) ?>"></div>
      </div>
      <div class="modal-footer"><button type="submit" class="btn btn-gold">Save Changes</button></div>
    </form>
  </div>
</div>
<?php endforeach; ?>

<!-- Add User Modal -->
<div class="modal fade" id="addUserModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" class="modal-content">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="create_user">
      <div class="modal-header bg-navy text-white">
        <h5 class="modal-title">Add System User</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-12"><label class="form-label small fw-semibold">Full Name *</label><input type="text" name="full_name" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Username *</label><input type="text" name="username" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Role *</label>
          <select name="role_id" class="form-select">
            <?php foreach ($roles as $r): ?>
              <option value="<?= (int) $r['id'] ?>"><?= e($r['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Email *</label><input type="email" name="email" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Phone</label><input type="text" name="phone" class="form-control"></div>
        <div class="col-12"><label class="form-label small fw-semibold">Password (<?= e(passwordPolicyHint()) ?>) *</label><input type="password" name="password" class="form-control" required></div>
      </div>
      <div class="modal-footer"><button type="submit" class="btn btn-gold">Create User</button></div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
