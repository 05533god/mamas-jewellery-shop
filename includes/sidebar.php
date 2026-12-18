<?php
$currentScript = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$navActive = static fn(string $needle): string => str_contains($currentScript, $needle) ? 'active' : '';
$sidebarUser = currentUser();
$firstName = $sidebarUser ? explode(' ', trim($sidebarUser['full_name']))[0] : 'User';
$initials = $sidebarUser ? strtoupper(substr($firstName, 0, 1)) : 'M';
?>
<aside id="mjsSidebar" class="mjs-sidebar no-print">
  <div class="mjs-sidebar-brand">
    <a href="<?= e(url('dashboard.php')) ?>" class="brand-logo" data-tooltip="<?= e(setting('sidebar_title', "Mama's Jewelry")) ?>" data-tooltip-desc="Go to main dashboard overview" aria-label="<?= e(setting('sidebar_title', "Mama's Jewelry")) ?>">
      <?= svgIcon('diamond', 20) ?>
    </a>
  </div>

  <nav class="mjs-sidebar-nav">
    <a class="mjs-rail-link" href="<?= e(url('index.php')) ?>" data-tooltip="Online Storefront" data-tooltip-desc="Browse the public customer jewelry shop">
      <?= svgIcon('diamond', 19) ?><span class="mjs-rail-label">Storefront</span>
    </a>

    <a class="mjs-rail-link <?= $navActive('dashboard.php') ?>" href="<?= e(url('dashboard.php')) ?>" data-tooltip="Dashboard" data-tooltip-desc="View shop KPIs, recent sales &amp; alerts">
      <?= svgIcon('home', 19) ?><span class="mjs-rail-label">Dashboard</span>
    </a>

    <?php if (can('customers.view')): ?>
      <a class="mjs-rail-link <?= $navActive('modules/customers/') ?>" href="<?= e(url('modules/customers/index.php')) ?>" data-tooltip="Customers" data-tooltip-desc="Manage customer profiles &amp; contact records">
        <?= svgIcon('users', 19) ?><span class="mjs-rail-label">Customers</span>
      </a>
    <?php endif; ?>

    <?php if (can('orders.view') || can('orders.own')): ?>
      <a class="mjs-rail-link <?= $navActive('modules/orders/') ?>" href="<?= e(url('modules/orders/index.php')) ?>" data-tooltip="Custom Orders" data-tooltip-desc="Track bespoke jewelry requests &amp; goldsmith work">
        <?= svgIcon('ring', 19) ?><span class="mjs-rail-label">Custom Orders</span>
      </a>
    <?php endif; ?>

    <?php if (can('sales.create')): ?>
      <a class="mjs-rail-link <?= $navActive('modules/sales/pos.php') ?>" href="<?= e(url('modules/sales/pos.php')) ?>" data-tooltip="Point of Sale" data-tooltip-desc="Process in-store sales &amp; print receipts">
        <?= svgIcon('pos', 19) ?><span class="mjs-rail-label">Point of Sale</span>
      </a>
    <?php endif; ?>

    <?php if (can('sales.view') || can('sales.own')): ?>
      <a class="mjs-rail-link <?= $navActive('modules/sales/index.php') ?: $navActive('modules/sales/receipt.php') ?>" href="<?= e(url('modules/sales/index.php')) ?>" data-tooltip="Sales &amp; Receipts" data-tooltip-desc="View past transactions, payments &amp; receipts">
        <?= svgIcon('receipt', 19) ?><span class="mjs-rail-label">Sales &amp; Receipts</span>
      </a>
    <?php endif; ?>

    <?php if (can('inventory.view')): ?>
      <a class="mjs-rail-link <?= $navActive('modules/inventory/') ?>" href="<?= e(url('modules/inventory/index.php')) ?>" data-tooltip="Jewelry Inventory" data-tooltip-desc="Manage products, stock levels &amp; pricing">
        <?= svgIcon('inventory', 19) ?><span class="mjs-rail-label">Inventory</span>
      </a>
    <?php endif; ?>

    <?php if (can('suppliers.view')): ?>
      <a class="mjs-rail-link <?= $navActive('modules/suppliers/') ?>" href="<?= e(url('modules/suppliers/index.php')) ?>" data-tooltip="Suppliers &amp; POs" data-tooltip-desc="Manage suppliers &amp; purchase orders">
        <?= svgIcon('truck', 19) ?><span class="mjs-rail-label">Suppliers &amp; POs</span>
      </a>
    <?php endif; ?>

    <?php if (can('insurance.own') || can('*')): ?>
      <a class="mjs-rail-link <?= $navActive('modules/insurance/') ?>" href="<?= e(url('modules/insurance/index.php')) ?>" data-tooltip="Insurance Claims" data-tooltip-desc="Submit &amp; track jewelry insurance claims">
        <?= svgIcon('shield', 19) ?><span class="mjs-rail-label">Insurance Claims</span>
      </a>
    <?php endif; ?>

    <?php if (can('*') || can('reports.inventory')): ?>
      <a class="mjs-rail-link <?= $navActive('modules/reports/index.php') ?>" href="<?= e(url('modules/reports/index.php')) ?>" data-tooltip="Reports &amp; Exports" data-tooltip-desc="Generate sales, inventory &amp; financial reports">
        <?= svgIcon('chart', 19) ?><span class="mjs-rail-label">Reports &amp; Exports</span>
      </a>
    <?php endif; ?>

    <?php if (can('*')): ?>
      <a class="mjs-rail-link <?= $navActive('modules/users/') ?>" href="<?= e(url('modules/users/index.php')) ?>" data-tooltip="Users &amp; Audit Logs" data-tooltip-desc="Manage staff accounts, roles &amp; activity logs">
        <?= svgIcon('user-shield', 19) ?><span class="mjs-rail-label">Users &amp; Logs</span>
      </a>
      <a class="mjs-rail-link <?= $navActive('modules/settings/') ?>" href="<?= e(url('modules/settings/index.php')) ?>" data-tooltip="System Settings" data-tooltip-desc="Configure shop branding, security &amp; rules">
        <?= svgIcon('settings', 19) ?><span class="mjs-rail-label">Settings</span>
      </a>
    <?php endif; ?>
  </nav>

  <div class="mjs-rail-bottom">
    <button type="button" id="mjsThemeToggle" class="mjs-theme-btn" data-tooltip="Switch Theme" data-tooltip-desc="Toggle between Light and Dark mode" aria-label="Toggle Light / Dark Mode">
      <span id="mjsSunIcon"><?= svgIcon('sun', 17) ?></span>
      <span id="mjsMoonIcon" class="d-none"><?= svgIcon('moon', 17) ?></span>
      <span id="mjsThemeText">Light</span>
    </button>

    <?php if ($sidebarUser): ?>
      <a href="<?= e(url('logout.php')) ?>" class="mjs-rail-user" data-tooltip="Sign Out" data-tooltip-desc="Log out of <?= e($sidebarUser['full_name']) ?>'s session" aria-label="Sign Out (<?= e($sidebarUser['full_name']) ?>)">
        <span class="mjs-rail-avatar"><?= e($initials) ?></span>
        <span><?= e($firstName) ?> &rsaquo;</span>
      </a>
    <?php endif; ?>
  </div>
</aside>
