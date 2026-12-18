<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();

$user = currentUser();
$pdo = getDB();
$pageTitle = 'Dashboard';
$isCustomer = ($user['role_slug'] === 'customer');
$firstName = explode(' ', trim($user['full_name']))[0] ?: $user['full_name'];

$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good Morning,' : ($hour < 17 ? 'Good Afternoon,' : 'Good Evening,');

$totalCustomers = $totalProducts = $totalSales = $allSalesCount = $pendingOrders = $completedOrders = $totalOrders = $lowStockCount = $pendingClaims = $approvedClaims = $allClaimsCount = 0;
$totalRevenue = $latestMonthRev = 0.0;
$dailyRows = $monthlyRows = $recentSales = $recentOrders = [];
$weekDays = [];
$myOrdersCount = $mySalesCount = $myClaimsCount = $myCompletedOrders = 0;
$myOrders = $mySales = [];

if ($isCustomer) {
    $cid = (int) ($user['customer_id'] ?? 0);
    if ($cid > 0) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM custom_orders WHERE customer_id = ?');
        $st->execute([$cid]);
        $myOrdersCount = (int) $st->fetchColumn();

        $st = $pdo->prepare("SELECT COUNT(*) FROM custom_orders WHERE customer_id = ? AND status = 'Completed'");
        $st->execute([$cid]);
        $myCompletedOrders = (int) $st->fetchColumn();

        $st = $pdo->prepare('SELECT COUNT(*) FROM sales WHERE customer_id = ?');
        $st->execute([$cid]);
        $mySalesCount = (int) $st->fetchColumn();

        $st = $pdo->prepare('SELECT COUNT(*) FROM insurance_claims WHERE customer_id = ?');
        $st->execute([$cid]);
        $myClaimsCount = (int) $st->fetchColumn();

        $st = $pdo->prepare('SELECT id, order_code, jewelry_type, status, estimated_price FROM custom_orders WHERE customer_id = ? ORDER BY created_at DESC LIMIT 4');
        $st->execute([$cid]);
        $myOrders = $st->fetchAll();

        $st = $pdo->prepare('SELECT id, receipt_number, total_amount, payment_status, sale_date FROM sales WHERE customer_id = ? ORDER BY sale_date DESC LIMIT 3');
        $st->execute([$cid]);
        $mySales = $st->fetchAll();
    }
    $myProgressPct = $myOrdersCount > 0 ? (int) round(($myCompletedOrders / $myOrdersCount) * 100) : 100;
} else {
    $totalCustomers  = (int) $pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();
    $totalProducts   = (int) $pdo->query("SELECT COUNT(*) FROM products WHERE status = 'active'")->fetchColumn();
    $totalSales      = (int) $pdo->query("SELECT COUNT(*) FROM sales WHERE payment_status = 'Paid'")->fetchColumn();
    $allSalesCount   = (int) $pdo->query('SELECT COUNT(*) FROM sales')->fetchColumn();
    $totalRevenue    = (float) $pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE payment_status = 'Paid'")->fetchColumn();
    $pendingOrders   = (int) $pdo->query("SELECT COUNT(*) FROM custom_orders WHERE status IN ('Pending','Approved','In Progress')")->fetchColumn();
    $completedOrders = (int) $pdo->query("SELECT COUNT(*) FROM custom_orders WHERE status = 'Completed'")->fetchColumn();
    $totalOrders     = (int) $pdo->query('SELECT COUNT(*) FROM custom_orders')->fetchColumn();
    $lowStockCount   = (int) $pdo->query("SELECT COUNT(*) FROM products WHERE status = 'active' AND quantity <= min_stock_level")->fetchColumn();
    $pendingClaims   = (int) $pdo->query("SELECT COUNT(*) FROM insurance_claims WHERE status IN ('Pending','Submitted')")->fetchColumn();
    $approvedClaims  = (int) $pdo->query("SELECT COUNT(*) FROM insurance_claims WHERE status IN ('Approved','Settled')")->fetchColumn();
    $allClaimsCount  = (int) $pdo->query('SELECT COUNT(*) FROM insurance_claims')->fetchColumn();

    $dailyRows = $pdo->query(
        "SELECT DATE(sale_date) AS day_label, COALESCE(SUM(total_amount),0) AS rev
         FROM sales
         WHERE payment_status = 'Paid' AND sale_date >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)
         GROUP BY DATE(sale_date)
         ORDER BY day_label ASC"
    )->fetchAll();

    $monthlyRows = $pdo->query(
        "SELECT DATE_FORMAT(sale_date, '%Y-%m') AS month_label, COALESCE(SUM(total_amount),0) AS rev
         FROM sales
         WHERE payment_status = 'Paid' AND sale_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
         GROUP BY DATE_FORMAT(sale_date, '%Y-%m')
         ORDER BY month_label ASC"
    )->fetchAll();

    $latestMonthRev = !empty($monthlyRows) ? (float) end($monthlyRows)['rev'] : 0.0;

    $recentOrders = $pdo->query(
        "SELECT o.id, o.order_code, o.jewelry_type, o.status, c.full_name AS customer_name
         FROM custom_orders o
         INNER JOIN customers c ON c.id = o.customer_id
         ORDER BY o.created_at DESC
         LIMIT 4"
    )->fetchAll();

    $recentSales = $pdo->query(
        "SELECT s.id, s.receipt_number, s.total_amount, s.payment_status, s.sale_date, c.full_name AS customer_name
         FROM sales s
         INNER JOIN customers c ON c.id = s.customer_id
         ORDER BY s.sale_date DESC
         LIMIT 3"
    )->fetchAll();

    // Build 7-day activity map (last 7 days)
    $dayRevMap = [];
    foreach ($dailyRows as $dr) {
        $dayRevMap[$dr['day_label']] = (float) $dr['rev'];
    }
    for ($i = 6; $i >= 0; $i--) {
        $ts = strtotime("-{$i} days");
        $ymd = date('Y-m-d', $ts);
        $weekDays[] = [
            'label' => date('D', $ts),
            'rev'   => $dayRevMap[$ymd] ?? 0.0,
        ];
    }
    $peakRev = max(array_column($weekDays, 'rev') ?: [0.0]);
    $maxScale = $peakRev > 0 ? $peakRev : 1.0;

    $fulfillmentPct = $totalOrders > 0 ? (int) round(($completedOrders / $totalOrders) * 100) : 100;
    $stockHealthPct = $totalProducts > 0 ? (int) round((($totalProducts - $lowStockCount) / $totalProducts) * 100) : 100;
    $paidSalesPct   = $allSalesCount > 0 ? (int) round(($totalSales / $allSalesCount) * 100) : 100;
    $claimsResPct   = $allClaimsCount > 0 ? (int) round(($approvedClaims / $allClaimsCount) * 100) : 100;
    $healthScore    = (int) round(($stockHealthPct + $paidSalesPct + $claimsResPct) / 3);
}

$shortcuts = [];
if (can('sales.create')) {
    $shortcuts[] = ['label' => 'POS', 'icon' => 'pos', 'url' => url('modules/sales/pos.php')];
}
if (can('orders.view') || can('orders.own')) {
    $shortcuts[] = ['label' => 'Orders', 'icon' => 'ring', 'url' => url('modules/orders/index.php')];
}
if (can('inventory.view')) {
    $shortcuts[] = ['label' => 'Inventory', 'icon' => 'diamond', 'url' => url('modules/inventory/index.php')];
}
if (can('customers.view')) {
    $shortcuts[] = ['label' => 'Customers', 'icon' => 'users', 'url' => url('modules/customers/index.php')];
}
if (can('sales.view') || can('sales.own')) {
    $shortcuts[] = ['label' => 'Receipts', 'icon' => 'receipt', 'url' => url('modules/sales/index.php')];
}
if (can('insurance.own') || can('*')) {
    $shortcuts[] = ['label' => 'Claims', 'icon' => 'shield', 'url' => url('modules/insurance/index.php')];
}
if (can('suppliers.view') && count($shortcuts) < 6) {
    $shortcuts[] = ['label' => 'Suppliers', 'icon' => 'truck', 'url' => url('modules/suppliers/index.php')];
}
if (can('*') && count($shortcuts) < 6) {
    $shortcuts[] = ['label' => 'Settings', 'icon' => 'settings', 'url' => url('modules/settings/index.php')];
}
$shortcuts = array_slice($shortcuts, 0, 6);

include __DIR__ . '/includes/header.php';
?>

<?php if ($isCustomer): ?>
  <?php
    $circ = 2 * M_PI * 44;
    $offset = $circ * (1 - ($myProgressPct / 100));
  ?>
  <div class="bento-grid">
    <div class="bento-card">
      <div>
        <div class="bento-card-header mb-1">
          <span class="bento-sub"><?= e($greeting) ?></span>
          <span class="bento-pill" id="mjsClock"><?= e(date('h:i A')) ?></span>
        </div>
        <h2 class="bento-hero-name"><?= e($firstName) ?></h2>
        <p class="bento-sub mb-3">Welcome back to <?= e(setting('shop_name', "Mama's Jewelry Shop")) ?>.</p>
      </div>
      <div class="d-flex flex-wrap gap-2 mt-2">
        <a href="<?= e(url('modules/orders/index.php')) ?>" class="btn btn-sm btn-navy rounded-pill px-3"><i class="fas fa-ring me-1"></i>Request Custom Jewelry</a>
        <a href="<?= e(url('modules/insurance/index.php')) ?>" class="btn btn-sm btn-outline-light rounded-pill px-3"><i class="fas fa-shield-halved me-1"></i>File Claim</a>
      </div>
    </div>

    <div class="bento-card">
      <div>
        <div class="fw-semibold"><?= e(date('M j, Y')) ?></div>
        <div class="bento-sub"><?= e(date('l')) ?></div>
      </div>
      <div class="d-flex align-items-center gap-3 my-3">
        <i class="fas fa-gem text-gold" style="font-size:2.1rem;"></i>
        <div>
          <div class="bento-big-stat fs-2"><?= $myOrdersCount ?></div>
          <div class="bento-sub">Custom Orders</div>
        </div>
      </div>
      <div class="d-flex gap-3 bento-sub">
        <span>Receipts: <strong class="text-body"><?= $mySalesCount ?></strong></span>
        <span>Claims: <strong class="text-body"><?= $myClaimsCount ?></strong></span>
      </div>
    </div>

    <div class="bento-card">
      <div class="bento-card-header">
        <h6 class="bento-title">My Order Progress</h6>
        <a href="<?= e(url('modules/orders/index.php')) ?>" class="bento-link">View All</a>
      </div>
      <div class="d-flex align-items-center justify-content-between gap-3">
        <div>
          <div class="bento-big-stat"><?= $myProgressPct ?>%</div>
          <div class="bento-sub mb-3"><?= $myProgressPct >= 50 ? 'Moving Along!' : 'In Crafting Queue' ?></div>
          <div class="d-flex gap-4">
            <div><div class="bento-sub">Completed</div><div class="fs-5 fw-bold"><?= $myCompletedOrders ?></div></div>
            <div><div class="bento-sub">Total Orders</div><div class="fs-5 fw-bold"><?= $myOrdersCount ?></div></div>
          </div>
        </div>
        <div class="bento-ring-center">
          <svg width="112" height="112" class="bento-ring-svg">
            <defs>
              <linearGradient id="custGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                <stop offset="0%" stop-color="#38BDF8"/>
                <stop offset="100%" stop-color="#8B5CF6"/>
              </linearGradient>
            </defs>
            <circle cx="56" cy="56" r="44" stroke="rgba(255,255,255,0.08)" stroke-width="10" fill="none"/>
            <circle cx="56" cy="56" r="44" stroke="url(#custGrad)" stroke-width="10" fill="none" stroke-linecap="round"
                    stroke-dasharray="<?= round($circ, 2) ?>" stroke-dashoffset="<?= round($offset, 2) ?>"/>
          </svg>
        </div>
      </div>
    </div>

    <div class="bento-card">
      <div class="bento-card-header">
        <h6 class="bento-title">Shortcuts</h6>
      </div>
      <div class="bento-shortcuts-grid">
        <?php foreach ($shortcuts as $sc): ?>
          <a href="<?= e($sc['url']) ?>" class="bento-shortcut-tile">
            <i class="fas <?= e($sc['icon']) ?>"></i>
            <span><?= e($sc['label']) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="bento-card">
      <div class="bento-card-header">
        <h6 class="bento-title">My Custom Orders</h6>
        <a href="<?= e(url('modules/orders/index.php')) ?>" class="bento-link"><i class="fas fa-plus"></i></a>
      </div>
      <div class="bento-task-list">
        <?php if (empty($myOrders)): ?>
          <div class="bento-sub py-2">No custom orders yet.</div>
        <?php else: foreach ($myOrders as $o): $done = $o['status'] === 'Completed'; ?>
          <div class="bento-task-row">
            <div class="d-flex align-items-center gap-2 text-truncate">
              <span class="bento-check <?= $done ? 'done' : 'open' ?>"><?= $done ? '<i class="fas fa-check"></i>' : '' ?></span>
              <span class="text-truncate"><?= e($o['jewelry_type']) ?> <small class="bento-sub">(<?= e($o['order_code']) ?>)</small></span>
            </div>
            <span class="small fw-medium <?= $o['status'] === 'In Progress' ? 'text-warning' : 'bento-sub' ?>"><?= e($o['status']) ?></span>
          </div>
        <?php endforeach; endif; ?>
      </div>
    </div>

    <div class="bento-card">
      <div class="bento-card-header">
        <h6 class="bento-title">Recent Receipts</h6>
        <a href="<?= e(url('modules/sales/index.php')) ?>" class="bento-link">View All</a>
      </div>
      <div>
        <?php if (empty($mySales)): ?>
          <div class="bento-sub py-2">No purchases recorded yet.</div>
        <?php else: foreach ($mySales as $s): ?>
          <div class="bento-event-row">
            <div class="d-flex align-items-center gap-3">
              <div class="bento-date-box">
                <div class="bento-date-day"><?= e(date('d', strtotime($s['sale_date']))) ?></div>
                <div class="bento-date-mon"><?= e(date('M', strtotime($s['sale_date']))) ?></div>
              </div>
              <div>
                <div class="small fw-semibold"><?= e($s['receipt_number']) ?></div>
                <div class="bento-sub"><?= e(formatMoney($s['total_amount'])) ?></div>
              </div>
            </div>
            <span class="bento-dot" style="background:<?= $s['payment_status'] === 'Paid' ? '#22C55E' : '#F59E0B' ?>;"></span>
          </div>
        <?php endforeach; endif; ?>
      </div>
    </div>
  </div>

<?php else: ?>
  <?php
    $prodCirc = 2 * M_PI * 44;
    $prodOffset = $prodCirc * (1 - ($fulfillmentPct / 100));
    $sysCirc = 2 * M_PI * 40;
    $sysOffset = $sysCirc * (1 - ($healthScore / 100));
  ?>
  <div class="bento-grid">
    <!-- Row 1 Left: Greeting & Glowing Daily Sales Sparkline -->
    <div class="bento-card">
      <div>
        <div class="bento-card-header mb-1">
          <span class="bento-sub"><?= e($greeting) ?></span>
          <span class="bento-pill" id="mjsClock"><?= e(date('h:i A')) ?></span>
        </div>
        <h2 class="bento-hero-name"><?= e($firstName) ?></h2>
        <p class="bento-sub mb-2"><?= e(setting('shop_name', "Mama's Jewelry Shop")) ?> &mdash; <?= e(setting('shop_location', SHOP_LOCATION)) ?></p>
      </div>
      <div style="height: 82px; margin-top: 0.25rem;">
        <canvas id="heroSparkChart"></canvas>
      </div>
    </div>

    <!-- Row 1 Right: Date & Live Shop Summary -->
    <div class="bento-card">
      <div>
        <div class="fw-semibold"><?= e(date('M j, Y')) ?></div>
        <div class="bento-sub"><?= e(date('l')) ?></div>
      </div>
      <div class="d-flex align-items-center gap-3 my-3">
        <div class="d-inline-flex align-items-center justify-content-center rounded-circle"
             style="width:48px;height:48px;background:rgba(245,158,11,0.14);border:1px solid rgba(245,158,11,0.35);">
          <i class="fas fa-coins text-warning fs-4"></i>
        </div>
        <div>
          <div class="fw-bold fs-4 lh-sm"><?= e(formatMoney($totalRevenue)) ?></div>
          <div class="bento-sub">Total Paid Revenue</div>
        </div>
      </div>
      <div class="d-flex gap-3 bento-sub">
        <span>Products: <strong style="color:var(--mjs-text);"><?= $totalProducts ?></strong></span>
        <span>Customers: <strong style="color:var(--mjs-text);"><?= $totalCustomers ?></strong></span>
      </div>
    </div>

    <!-- Row 2 Left: Order Fulfillment / Productivity Ring -->
    <div class="bento-card">
      <div class="bento-card-header">
        <h6 class="bento-title">Order Fulfillment</h6>
        <a href="<?= e(url('modules/orders/index.php')) ?>" class="bento-pill text-decoration-none">Overview <i class="fas fa-chevron-down ms-1" style="font-size:.65rem;"></i></a>
      </div>
      <div class="d-flex align-items-center justify-content-between gap-3">
        <div>
          <div class="bento-big-stat"><?= $fulfillmentPct ?>%</div>
          <div class="bento-sub mb-3"><?= $fulfillmentPct >= 60 ? 'Great Progress!' : 'Orders Active' ?></div>
          <div class="d-flex gap-4">
            <div>
              <div class="bento-sub">Completed</div>
              <div class="fs-5 fw-bold"><?= $completedOrders ?></div>
            </div>
            <div>
              <div class="bento-sub">Total Orders</div>
              <div class="fs-5 fw-bold"><?= $totalOrders ?></div>
            </div>
          </div>
        </div>
        <div class="bento-ring-center">
          <svg width="114" height="114" class="bento-ring-svg">
            <defs>
              <linearGradient id="prodGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                <stop offset="0%" stop-color="#38BDF8"/>
                <stop offset="100%" stop-color="#8B5CF6"/>
              </linearGradient>
            </defs>
            <circle cx="57" cy="57" r="44" stroke="rgba(255,255,255,0.08)" stroke-width="10" fill="none"/>
            <circle cx="57" cy="57" r="44" stroke="url(#prodGrad)" stroke-width="10" fill="none" stroke-linecap="round"
                    stroke-dasharray="<?= round($prodCirc, 2) ?>" stroke-dashoffset="<?= round($prodOffset, 2) ?>"/>
          </svg>
        </div>
      </div>
    </div>

    <!-- Row 2 Right: Bench / Session Focus Timer -->
    <div class="bento-card">
      <div class="bento-card-header mb-1">
        <h6 class="bento-title">Workshop Timer</h6>
        <span class="bento-sub" id="timerResetBtn" style="cursor:pointer;" title="Reset Timer"><i class="fas fa-rotate-left"></i></span>
      </div>
      <div class="bento-timer-wrap">
        <div class="bento-ring-center">
          <svg width="118" height="118" class="bento-ring-svg">
            <defs>
              <linearGradient id="timerGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                <stop offset="0%" stop-color="#F59E0B"/>
                <stop offset="100%" stop-color="#FDE68A"/>
              </linearGradient>
            </defs>
            <circle cx="59" cy="59" r="48" stroke="rgba(255,255,255,0.08)" stroke-width="7" fill="none"/>
            <circle id="timerRing" cx="59" cy="59" r="48" stroke="url(#timerGrad)" stroke-width="7" fill="none" stroke-linecap="round"
                    stroke-dasharray="301.59" stroke-dashoffset="75"/>
          </svg>
          <div class="bento-ring-label">
            <div class="fs-5 fw-bold" id="timerDisplay">25:00</div>
            <div class="bento-sub" style="font-size:.7rem;">Goldsmith</div>
          </div>
        </div>
        <button type="button" id="timerToggleBtn" class="bento-timer-btn">
          <i class="fas fa-play text-primary" id="timerBtnIcon"></i>
          <span id="timerBtnText">Start</span>
        </button>
      </div>
    </div>

    <!-- Row 3 Left: Custom Orders Checklist -->
    <div class="bento-card">
      <div class="bento-card-header">
        <h6 class="bento-title">Custom Orders</h6>
        <?php if (can('orders.view')): ?>
          <a href="<?= e(url('modules/orders/index.php')) ?>" class="bento-link fs-6" title="Manage Orders"><i class="fas fa-plus"></i></a>
        <?php endif; ?>
      </div>
      <div class="bento-task-list">
        <?php if (empty($recentOrders)): ?>
          <div class="bento-sub py-2">No custom orders recorded.</div>
        <?php else: foreach ($recentOrders as $o): $done = $o['status'] === 'Completed'; ?>
          <div class="bento-task-row">
            <div class="d-flex align-items-center gap-2 text-truncate">
              <span class="bento-check <?= $done ? 'done' : 'open' ?>"><?= $done ? '<i class="fas fa-check"></i>' : '' ?></span>
              <span class="text-truncate"><?= e($o['jewelry_type']) ?> <small class="bento-sub">&bull; <?= e($o['customer_name']) ?></small></span>
            </div>
            <span class="small fw-medium <?= $o['status'] === 'In Progress' ? 'text-warning' : ($done ? 'bento-sub' : 'text-info') ?>">
              <?= e($o['status']) ?>
            </span>
          </div>
        <?php endforeach; endif; ?>
      </div>
    </div>

    <!-- Row 3 Right: Monthly Revenue Pulse Wave -->
    <div class="bento-card">
      <div>
        <div class="bento-card-header mb-1">
          <h6 class="bento-title">Monthly Pulse</h6>
        </div>
        <div class="fw-semibold" style="color:#60A5FA;"><?= e(formatMoney($latestMonthRev)) ?></div>
      </div>
      <div style="height: 70px; margin: 0.4rem 0;">
        <canvas id="pulseWaveChart"></canvas>
      </div>
      <div>
        <div class="bento-sub" style="font-size:.76rem;">Low-Stock Alerts</div>
        <div class="small fw-semibold <?= $lowStockCount > 0 ? 'text-warning' : 'text-success' ?>">
          <?= $lowStockCount > 0 ? $lowStockCount . ' Items Need Restock' : 'Low (Healthy)' ?>
        </div>
      </div>
    </div>

    <!-- Row 4 Left: Weekly Sales Activity Glowing Bars -->
    <div class="bento-card">
      <div class="bento-card-header">
        <h6 class="bento-title">Weekly Sales Activity</h6>
        <a href="<?= e(url('modules/reports/index.php')) ?>" class="bento-pill text-decoration-none">Last 7 Days <i class="fas fa-chevron-down ms-1" style="font-size:.65rem;"></i></a>
      </div>
      <div class="bento-bars-grid">
        <?php foreach ($weekDays as $wd):
          $pct = $peakRev > 0 ? max(12, (int) round(($wd['rev'] / $maxScale) * 100)) : 20;
          $isPeak = ($peakRev > 0 && $wd['rev'] == $peakRev);
        ?>
          <div class="bento-bar-col">
            <div class="bento-bar-track">
              <?php if ($isPeak): ?>
                <span class="bento-bar-peak"><?= e(formatMoney($wd['rev'])) ?></span>
              <?php endif; ?>
              <div class="bento-bar-fill" style="height: <?= $pct ?>%;" title="<?= e($wd['label'] . ': ' . formatMoney($wd['rev'])) ?>"></div>
            </div>
            <span class="bento-sub" style="font-size:.72rem; <?= $isPeak ? 'color:var(--mjs-text);font-weight:600;' : '' ?>"><?= e($wd['label']) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Row 4 Right: Shortcuts 3x2 Grid -->
    <div class="bento-card">
      <div class="bento-card-header">
        <h6 class="bento-title">Shortcuts</h6>
      </div>
      <div class="bento-shortcuts-grid">
        <?php foreach ($shortcuts as $sc): ?>
          <a href="<?= e($sc['url']) ?>" class="bento-shortcut-tile">
            <i class="fas <?= e($sc['icon']) ?>"></i>
            <span><?= e($sc['label']) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Row 5 Left: Recent Sales Transactions -->
    <div class="bento-card">
      <div class="bento-card-header">
        <h6 class="bento-title">Recent Sales</h6>
        <?php if (can('sales.view')): ?>
          <a href="<?= e(url('modules/sales/index.php')) ?>" class="bento-link">View All</a>
        <?php endif; ?>
      </div>
      <div>
        <?php if (empty($recentSales)): ?>
          <div class="bento-sub py-2">No recent sales recorded.</div>
        <?php else:
          $dotColors = ['#3B82F6', '#F59E0B', '#22C55E'];
          foreach ($recentSales as $idx => $s):
            $dot = $dotColors[$idx % count($dotColors)];
        ?>
          <div class="bento-event-row">
            <div class="d-flex align-items-center gap-3">
              <div class="bento-date-box">
                <div class="bento-date-day"><?= e(date('d', strtotime($s['sale_date']))) ?></div>
                <div class="bento-date-mon"><?= e(date('M', strtotime($s['sale_date']))) ?></div>
              </div>
              <div>
                <div class="small fw-semibold"><?= e($s['customer_name']) ?> &mdash; <?= e($s['receipt_number']) ?></div>
                <div class="bento-sub"><?= e(formatMoney($s['total_amount'])) ?> &bull; <?= e($s['payment_status']) ?></div>
              </div>
            </div>
            <span class="bento-dot" style="background:<?= $dot ?>;"></span>
          </div>
        <?php endforeach; endif; ?>
      </div>
    </div>

    <!-- Row 5 Right: System & Inventory Health Ring + Progress Bars -->
    <div class="bento-card">
      <div class="bento-card-header mb-2">
        <h6 class="bento-title">System Status</h6>
      </div>
      <div class="d-flex justify-content-center mb-3">
        <div class="bento-ring-center">
          <svg width="100" height="100" class="bento-ring-svg">
            <defs>
              <linearGradient id="sysGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                <stop offset="0%" stop-color="#60A5FA"/>
                <stop offset="100%" stop-color="#2563EB"/>
              </linearGradient>
            </defs>
            <circle cx="50" cy="50" r="40" stroke="rgba(255,255,255,0.08)" stroke-width="8" fill="none"/>
            <circle cx="50" cy="50" r="40" stroke="url(#sysGrad)" stroke-width="8" fill="none" stroke-linecap="round"
                    stroke-dasharray="<?= round($sysCirc, 2) ?>" stroke-dashoffset="<?= round($sysOffset, 2) ?>"/>
          </svg>
          <div class="bento-ring-label">
            <div class="fs-5 fw-bold lh-1"><?= $healthScore ?>%</div>
            <div class="bento-sub" style="font-size:.68rem;"><?= $healthScore >= 75 ? 'Optimal' : 'Attention' ?></div>
          </div>
        </div>
      </div>
      <div class="d-flex flex-column gap-2">
        <div class="bento-stat-bar-row">
          <span class="bento-sub">Stock Health</span>
          <div class="bento-stat-track"><div class="bento-stat-fill" style="width:<?= $stockHealthPct ?>%;"></div></div>
          <span class="text-end fw-medium"><?= $stockHealthPct ?>%</span>
        </div>
        <div class="bento-stat-bar-row">
          <span class="bento-sub">Paid Sales</span>
          <div class="bento-stat-track"><div class="bento-stat-fill" style="width:<?= $paidSalesPct ?>%;"></div></div>
          <span class="text-end fw-medium"><?= $paidSalesPct ?>%</span>
        </div>
        <div class="bento-stat-bar-row">
          <span class="bento-sub">Claims Resolved</span>
          <div class="bento-stat-track"><div class="bento-stat-fill" style="width:<?= $claimsResPct ?>%;"></div></div>
          <span class="text-end fw-medium"><?= $claimsResPct ?>%</span>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', () => {
  // Live clock pill
  const clockEl = document.getElementById('mjsClock');
  if (clockEl) {
    setInterval(() => {
      clockEl.textContent = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    }, 15000);
  }

  <?php if (!$isCustomer): ?>
  // Interactive 25:00 Goldsmith / Showroom Focus Timer
  let totalSeconds = 25 * 60;
  let remaining = totalSeconds;
  let timerId = null;
  const display = document.getElementById('timerDisplay');
  const ring = document.getElementById('timerRing');
  const btn = document.getElementById('timerToggleBtn');
  const btnIcon = document.getElementById('timerBtnIcon');
  const btnText = document.getElementById('timerBtnText');
  const resetBtn = document.getElementById('timerResetBtn');
  const ringCirc = 301.59;

  function updateTimerUI() {
    if (!display || !ring) return;
    const mins = String(Math.floor(remaining / 60)).padStart(2, '0');
    const secs = String(remaining % 60).padStart(2, '0');
    display.textContent = `${mins}:${secs}`;
    const progress = 1 - (remaining / totalSeconds);
    ring.style.strokeDashoffset = String(ringCirc * (1 - Math.max(0.15, progress)));
  }

  btn?.addEventListener('click', () => {
    if (timerId) {
      clearInterval(timerId);
      timerId = null;
      btnIcon.className = 'fas fa-play text-primary';
      btnText.textContent = 'Start';
    } else {
      btnIcon.className = 'fas fa-pause text-warning';
      btnText.textContent = 'Pause';
      timerId = setInterval(() => {
        if (remaining > 0) {
          remaining--;
          updateTimerUI();
        } else {
          clearInterval(timerId);
          timerId = null;
          btnIcon.className = 'fas fa-play text-primary';
          btnText.textContent = 'Start';
        }
      }, 1000);
    }
  });

  resetBtn?.addEventListener('click', () => {
    if (timerId) {
      clearInterval(timerId);
      timerId = null;
    }
    remaining = totalSeconds;
    if (btnIcon && btnText) {
      btnIcon.className = 'fas fa-play text-primary';
      btnText.textContent = 'Start';
    }
    updateTimerUI();
  });

  // Glowing Sparkline & Pulse Charts
  if (typeof Chart !== 'undefined') {
    const dailyLabels = <?= json_encode(array_column($dailyRows, 'day_label')) ?>;
    const dailyData = <?= json_encode(array_map('floatval', array_column($dailyRows, 'rev'))) ?>;
    const sparkCtx = document.getElementById('heroSparkChart');
    if (sparkCtx) {
      new Chart(sparkCtx, {
        type: 'line',
        data: {
          labels: dailyLabels.length ? dailyLabels : ['D1', 'D2', 'D3', 'D4', 'D5'],
          datasets: [{
            data: dailyData.length ? dailyData : [1200, 1900, 1500, 2600, 2300],
            borderColor: '#52A8FF',
            borderWidth: 2.2,
            pointRadius: 2.5,
            pointBackgroundColor: '#93C5FD',
            pointBorderColor: '#3B82F6',
            fill: true,
            backgroundColor: 'rgba(59, 130, 246, 0.12)',
            tension: 0.45
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: { legend: { display: false }, tooltip: { enabled: true } },
          scales: {
            x: { display: false },
            y: { display: false }
          }
        }
      });
    }

    const monthlyLabels = <?= json_encode(array_column($monthlyRows, 'month_label')) ?>;
    const monthlyData = <?= json_encode(array_map('floatval', array_column($monthlyRows, 'rev'))) ?>;
    const pulseCtx = document.getElementById('pulseWaveChart');
    if (pulseCtx) {
      new Chart(pulseCtx, {
        type: 'line',
        data: {
          labels: monthlyLabels.length ? monthlyLabels : ['M1', 'M2', 'M3', 'M4'],
          datasets: [{
            data: monthlyData.length ? monthlyData : [9500, 14500, 15000, 18200],
            borderColor: '#60A5FA',
            borderWidth: 2.5,
            pointRadius: 0,
            fill: false,
            tension: 0.5
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: { legend: { display: false }, tooltip: { enabled: true } },
          scales: {
            x: { display: false },
            y: { display: false }
          }
        }
      });
    }
  }
  <?php endif; ?>
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
