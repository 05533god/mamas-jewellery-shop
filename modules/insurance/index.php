<?php
require_once __DIR__ . '/../../includes/auth.php';
requireLogin();
if (!can('*') && !can('insurance.own')) {
    requirePermission('insurance.own');
}

$pdo = getDB();
$user = currentUser();
$isCustomer = $user['role_slug'] === 'customer';
$pageTitle = 'Insurance Claim Management';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_claim') {
        $customerId = $isCustomer ? (int) $user['customer_id'] : (int) ($_POST['customer_id'] ?? 0);
        $productId  = !empty($_POST['product_id']) ? (int) $_POST['product_id'] : null;
        $company    = trim($_POST['insurance_company'] ?? '');
        $policyNo   = trim($_POST['policy_number'] ?? '');
        $desc       = trim($_POST['jewelry_description'] ?? '');
        $incType    = $_POST['incident_type'] ?? 'Damage';
        if (!in_array($incType, ['Theft', 'Loss', 'Damage', 'Other'], true)) {
            $incType = 'Damage';
        }
        $incDate    = $_POST['incident_date'] ?? date('Y-m-d');
        $amount     = (float) ($_POST['claim_amount'] ?? 0);

        if ($customerId <= 0 || $company === '' || $policyNo === '' || $desc === '' || $amount <= 0) {
            setFlash('danger', 'Please complete all required insurance claim fields.');
        } else {
            try {
                $docPath = isset($_FILES['supporting_document']) ? handleSecureUpload($_FILES['supporting_document'], 'claims') : null;
                $claimCode = generateCode('CLM', 'insurance_claims', 'claim_code');
                $stmt = $pdo->prepare(
                    'INSERT INTO insurance_claims (claim_code, customer_id, product_id, insurance_company, policy_number,
                      jewelry_description, incident_type, incident_date, claim_amount, supporting_document, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "Pending")'
                );
                $stmt->execute([$claimCode, $customerId, $productId, $company, $policyNo, $desc, $incType, $incDate, $amount, $docPath]);
                $claimId = (int) $pdo->lastInsertId();
                logAudit($user['id'], 'CLAIM_CREATED', 'insurance_claims', $claimId, "Created claim {$claimCode}");
                setFlash('success', "Insurance claim {$claimCode} registered.");
            } catch (Throwable $e) {
                setFlash('danger', $e->getMessage());
            }
        }
        redirect('modules/insurance/index.php');
    }

    if ($action === 'submit_sandbox' && can('*')) {
        $id = (int) ($_POST['id'] ?? 0);
        // Simulated Insurance Company API Sandbox Integration
        $extRef = 'INS-SBX-' . strtoupper(bin2hex(random_bytes(3)));
        $stmt = $pdo->prepare(
            'UPDATE insurance_claims SET status = "Submitted", external_claim_ref = ?, processed_by = ? WHERE id = ? AND status = "Pending"'
        );
        $stmt->execute([$extRef, $user['id'], $id]);
        if ($stmt->rowCount() > 0) {
            logAudit($user['id'], 'CLAIM_SUBMITTED_SANDBOX', 'insurance_claims', $id, "Submitted to Insurance Sandbox Ref {$extRef}");
            setFlash('success', "Claim submitted to Insurance API Sandbox (External Ref: {$extRef}).");
        } else {
            setFlash('warning', 'Claim was not found or is not in Pending status.');
        }
        redirect('modules/insurance/index.php');
    }

    if ($action === 'update_decision' && can('*')) {
        $id        = (int) ($_POST['id'] ?? 0);
        $status    = $_POST['status'] ?? 'Approved';
        $allowedStatuses = ['Pending', 'Submitted', 'Approved', 'Rejected', 'Settled'];
        $approved  = ($_POST['approved_amount'] ?? '') !== '' ? max(0, (float) $_POST['approved_amount']) : null;
        $settled   = ($_POST['settled_amount'] ?? '') !== '' ? max(0, (float) $_POST['settled_amount']) : null;
        $notes     = trim($_POST['decision_notes'] ?? '');

        if ($id <= 0 || !in_array($status, $allowedStatuses, true)) {
            setFlash('danger', 'Invalid claim or status.');
            redirect('modules/insurance/index.php');
        }

        $pdo->prepare(
            'UPDATE insurance_claims
             SET status = ?, approved_amount = ?, settled_amount = ?, decision_notes = ?, decision_date = CURDATE(), processed_by = ?
             WHERE id = ?'
        )->execute([$status, $approved, $settled, $notes, $user['id'], $id]);

        $cInfo = $pdo->prepare('SELECT ic.claim_code, c.id AS cust_id, c.email, c.user_id FROM insurance_claims ic INNER JOIN customers c ON c.id = ic.customer_id WHERE ic.id = ?');
        $cInfo->execute([$id]);
        if ($row = $cInfo->fetch()) {
            createNotification(
                $row['user_id'] ? (int) $row['user_id'] : null,
                (int) $row['cust_id'],
                'email',
                $row['email'] ?: 'customer',
                "Insurance Claim {$row['claim_code']} Update",
                "Your insurance claim {$row['claim_code']} status is now: {$status}."
            );
        }

        logAudit($user['id'], 'CLAIM_DECISION', 'insurance_claims', $id, "Claim #{$id} marked {$status}");
        setFlash('success', "Insurance claim updated to {$status}.");
        redirect('modules/insurance/index.php');
    }
}

$where = '1=1';
$params = [];
if ($isCustomer) {
    $where .= ' AND ic.customer_id = ?';
    $params[] = (int) ($user['customer_id'] ?? 0);
}

$stmt = $pdo->prepare(
    "SELECT ic.*, c.full_name AS customer_name, p.name AS product_name
     FROM insurance_claims ic
     INNER JOIN customers c ON c.id = ic.customer_id
     LEFT JOIN products p ON p.id = ic.product_id
     WHERE {$where}
     ORDER BY ic.created_at DESC"
);
$stmt->execute($params);
$claims = $stmt->fetchAll();

$customersList = $isCustomer ? [] : $pdo->query('SELECT id, customer_code, full_name FROM customers ORDER BY full_name')->fetchAll();
$productsList  = $pdo->query("SELECT id, product_code, name FROM products WHERE status = 'active' ORDER BY name")->fetchAll();

include __DIR__ . '/../../includes/header.php';
?>

<?php $insBanner = setting('insurance_banner_text'); ?>
<div class="alert alert-light border d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
  <div class="small">
    <?php if ($insBanner !== ''): ?>
      <i class="fas fa-flask text-gold me-1"></i>
      <strong>Insurance Gateway:</strong> <?= e($insBanner) ?>
    <?php else: ?>
      <strong>Insurance Claims Directory</strong>
    <?php endif; ?>
  </div>
  <button class="btn btn-gold btn-sm" data-bs-toggle="modal" data-bs-target="#newClaimModal">
    <i class="fas fa-plus me-1"></i>Register Insurance Claim
  </button>
</div>

<div class="card p-3">
  <div class="table-responsive">
    <table class="table table-hover align-middle">
      <thead>
        <tr><th>Claim ID</th><th>Customer</th><th>Insurer &amp; Policy</th><th>Claim / Approved</th><th>Status</th><th>Doc</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php if (empty($claims)): ?>
          <tr><td colspan="7" class="text-center text-muted py-4">No insurance claims recorded.</td></tr>
        <?php else: foreach ($claims as $cl): ?>
          <tr>
            <td>
              <span class="badge bg-navy"><?= e($cl['claim_code']) ?></span>
              <?php if ($cl['external_claim_ref']): ?><div class="small text-muted">Ref: <?= e($cl['external_claim_ref']) ?></div><?php endif; ?>
            </td>
            <td class="fw-semibold"><?= e($cl['customer_name']) ?></td>
            <td>
              <div><?= e($cl['insurance_company']) ?></div>
              <small class="text-muted">Policy: <?= e($cl['policy_number']) ?> &bull; <?= e($cl['incident_type']) ?></small>
            </td>
            <td>
              <div>Claim: <?= e(formatMoney($cl['claim_amount'])) ?></div>
              <?php if ($cl['approved_amount'] !== null): ?><small class="text-success">Appr: <?= e(formatMoney($cl['approved_amount'])) ?></small><?php endif; ?>
              <?php if ($cl['settled_amount'] !== null): ?><small class="text-primary d-block">Settled: <?= e(formatMoney($cl['settled_amount'])) ?></small><?php endif; ?>
            </td>
            <td><span class="badge <?= statusBadge($cl['status']) ?>"><?= e($cl['status']) ?></span></td>
            <td>
              <?php if ($cl['supporting_document']): ?>
                <a href="<?= e(url($cl['supporting_document'])) ?>" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="fas fa-file"></i></a>
              <?php else: ?>—<?php endif; ?>
            </td>
            <td class="text-nowrap">
              <?php if (can('*')): ?>
                <?php if ($cl['status'] === 'Pending'): ?>
                  <form method="POST" class="d-inline">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="submit_sandbox">
                    <input type="hidden" name="id" value="<?= (int) $cl['id'] ?>">
                    <button class="btn btn-sm btn-outline-info" title="Submit to Insurance Sandbox"><i class="fas fa-paper-plane"></i> Submit</button>
                  </form>
                <?php endif; ?>
                <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#decisionModal<?= (int) $cl['id'] ?>">
                  <i class="fas fa-gavel"></i> Process
                </button>
              <?php else: ?>
                <small class="text-muted"><?= e($cl['decision_notes'] ?: 'Under review') ?></small>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if (can('*')): ?>
  <?php foreach ($claims as $cl): ?>
  <div class="modal fade" id="decisionModal<?= (int) $cl['id'] ?>" tabindex="-1">
    <div class="modal-dialog">
      <form method="POST" class="modal-content">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="update_decision">
        <input type="hidden" name="id" value="<?= (int) $cl['id'] ?>">
        <div class="modal-header bg-navy text-white">
          <h5 class="modal-title">Process Claim <?= e($cl['claim_code']) ?></h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body row g-3">
          <div class="col-12 small bg-light p-2 rounded"><?= e($cl['jewelry_description']) ?></div>
          <div class="col-12">
            <label class="form-label small fw-semibold">Status</label>
            <select name="status" class="form-select">
              <?php foreach (['Pending','Submitted','Approved','Rejected','Settled'] as $st): ?>
                <option value="<?= $st ?>" <?= $cl['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Approved Amount (GHS)</label>
            <input type="number" step="0.01" min="0" name="approved_amount" class="form-control" value="<?= e($cl['approved_amount']) ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Settled Amount (GHS)</label>
            <input type="number" step="0.01" min="0" name="settled_amount" class="form-control" value="<?= e($cl['settled_amount']) ?>">
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold">Decision Notes</label>
            <textarea name="decision_notes" rows="2" class="form-control"><?= e($cl['decision_notes']) ?></textarea>
          </div>
        </div>
        <div class="modal-footer"><button type="submit" class="btn btn-gold">Save Decision</button></div>
      </form>
    </div>
  </div>
  <?php endforeach; ?>
<?php endif; ?>

<!-- New Claim Modal -->
<div class="modal fade" id="newClaimModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST" enctype="multipart/form-data" class="modal-content">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="create_claim">
      <div class="modal-header bg-navy text-white">
        <h5 class="modal-title"><i class="fas fa-shield-halved text-warning me-2"></i>Register Insurance Claim</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <?php if (!$isCustomer): ?>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Customer *</label>
            <select name="customer_id" class="form-select" required>
              <?php foreach ($customersList as $cl): ?>
                <option value="<?= (int) $cl['id'] ?>"><?= e($cl['full_name']) ?> (<?= e($cl['customer_code']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Related Product (Optional)</label>
          <select name="product_id" class="form-select">
            <option value="">-- Custom / Other Jewelry --</option>
            <?php foreach ($productsList as $p): ?>
              <option value="<?= (int) $p['id'] ?>"><?= e($p['product_code']) ?> - <?= e($p['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Insurance Company *</label>
          <input type="text" name="insurance_company" class="form-control" placeholder="e.g. Enterprise Insurance Ghana" required>
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Policy Number *</label>
          <input type="text" name="policy_number" class="form-control" required>
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold">Incident Type</label>
          <select name="incident_type" class="form-select">
            <option value="Damage">Damage</option>
            <option value="Theft">Theft</option>
            <option value="Loss">Loss</option>
            <option value="Other">Other</option>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold">Incident Date</label>
          <input type="date" name="incident_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold">Claim Amount (GHS) *</label>
          <input type="number" step="0.01" name="claim_amount" class="form-control" required>
        </div>
        <div class="col-12">
          <label class="form-label small fw-semibold">Jewelry &amp; Incident Description *</label>
          <textarea name="jewelry_description" rows="2" class="form-control" required></textarea>
        </div>
        <div class="col-12">
          <label class="form-label small fw-semibold">Supporting Document (PDF, JPG, PNG - max 5MB)</label>
          <input type="file" name="supporting_document" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
        </div>
      </div>
      <div class="modal-footer"><button type="submit" class="btn btn-gold">Submit Claim</button></div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
