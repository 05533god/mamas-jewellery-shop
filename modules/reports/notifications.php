<?php
require_once __DIR__ . '/../../includes/auth.php';
requireLogin();

$pdo = getDB();
$user = currentUser();
$pageTitle = 'Notifications Center';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if (($_POST['action'] ?? '') === 'mark_all_read') {
        if ($user['role_slug'] === 'customer' && !empty($user['customer_id'])) {
            $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? OR customer_id = ?')
                ->execute([$user['id'], $user['customer_id']]);
        } else {
            $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? OR (user_id IS NULL AND customer_id IS NULL)')
                ->execute([$user['id']]);
        }
        setFlash('success', 'All notifications marked as read.');
        redirect('modules/reports/notifications.php');
    }
}

if ($user['role_slug'] === 'customer' && !empty($user['customer_id'])) {
    $stmt = $pdo->prepare('SELECT * FROM notifications WHERE user_id = ? OR customer_id = ? ORDER BY created_at DESC LIMIT 50');
    $stmt->execute([$user['id'], $user['customer_id']]);
} else {
    $stmt = $pdo->prepare('SELECT * FROM notifications WHERE user_id = ? OR (user_id IS NULL AND customer_id IS NULL) ORDER BY created_at DESC LIMIT 50');
    $stmt->execute([$user['id']]);
}
$notifications = $stmt->fetchAll();

include __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex justify-content-end mb-3">
  <form method="POST">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="mark_all_read">
    <button class="btn btn-sm btn-outline-dark"><i class="fas fa-check-double me-1"></i>Mark All Read</button>
  </form>
</div>
<div class="card p-3">
  <?php if (empty($notifications)): ?>
    <p class="text-muted text-center py-4 mb-0">No notifications yet.</p>
  <?php else: ?>
    <div class="list-group list-group-flush">
      <?php foreach ($notifications as $n): ?>
        <div class="list-group-item <?= $n['is_read'] ? '' : 'bg-light fw-semibold' ?>">
          <div class="d-flex justify-content-between">
            <span><span class="badge bg-navy me-2"><?= e(strtoupper($n['channel'])) ?></span><?= e($n['subject']) ?></span>
            <small class="text-muted"><?= e(date('d M Y, H:i', strtotime($n['created_at']))) ?></small>
          </div>
          <p class="mb-0 small text-muted mt-1"><?= e($n['message']) ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
