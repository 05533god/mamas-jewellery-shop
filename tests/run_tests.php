<?php
/**
 * Mama's Jewelry Shop Management System (JSMS) - Automated Test Suite
 * Run via CLI: C:\xampp\php\php.exe tests\run_tests.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../api/payments/paystack_service.php';

$passed = 0;
$failed = 0;

function assertTest(string $name, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

echo "=== Mama's Jewelry Shop MS - Automated Test Suite ===\n\n";

// 1. Database Connection & Schema Check
$pdo = getDB();
$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$expectedTables = [
    'roles', 'users', 'login_attempts', 'customers', 'categories', 'products',
    'jewelry_certifications', 'custom_orders', 'order_materials', 'sales',
    'sale_items', 'payments', 'suppliers', 'purchase_orders', 'purchase_order_items',
    'stock_movements', 'insurance_claims', 'notifications', 'audit_logs',
];
$missing = array_diff($expectedTables, $tables);
assertTest('Database schema has all 19 required tables', empty($missing), implode(', ', $missing));

// 2. Password Hashing & Verification
$stmt = $pdo->prepare("SELECT password_hash FROM users WHERE username = 'mama_owner'");
$stmt->execute();
$ownerHash = (string) $stmt->fetchColumn();
assertTest('Seeded owner password verifies with password_verify()', password_verify('Password123!', $ownerHash));
assertTest('Invalid password is rejected', !password_verify('WrongPass!', $ownerHash));

// 3. RBAC Permission Matrix
$_SESSION['user'] = ['id' => 2, 'role_slug' => 'sales_attendant'];
assertTest('Sales attendant can process POS sales', can('sales.create'));
assertTest('Sales attendant cannot manage users', !can('*'));
$_SESSION['user'] = ['id' => 5, 'role_slug' => 'customer'];
assertTest('Customer can view own orders', can('orders.own'));
assertTest('Customer cannot access inventory management', !can('inventory.manage'));
unset($_SESSION['user']);

// 4. XSS Escaping & CSRF Token
$xssInput = '<script>alert("xss")</script>';
assertTest('XSS escaping neutralizes script tags', e($xssInput) === '&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;');
$tok = csrfToken();
assertTest('CSRF token is 64-char hex string', strlen($tok) === 64 && ctype_xdigit($tok));

// 5. Paystack Sandbox Verification (Round-trip Init + Verify, Failure + Tamper Rejection)
$ref = 'PSK-UNIT-' . time();
$amtFloat = 1500.00;
$initRes = initializePaystackTransaction('yaw@example.com', $amtFloat, $ref, 'http://localhost/callback.php');
parse_str((string) parse_url($initRes['authorization_url'], PHP_URL_QUERY), $qParams);
$roundTripOk = verifyPaystackTransaction($qParams['ref'] ?? '', 'success', $qParams['sig'] ?? '', $qParams['amount'] ?? '');
assertTest('Paystack sandbox init->verify round-trip succeeds for integer float amount', $roundTripOk['verified'] === true && $roundTripOk['status'] === 'success');

$amt = '1500.00';
$sig = hash_hmac('sha256', $ref . '|' . $amt, envVal('PAYSTACK_SECRET_KEY', 'sandbox_secret'));
$okRes = verifyPaystackTransaction($ref, 'success', $sig, $amt);
assertTest('Paystack sandbox verifies valid success callback', $okRes['verified'] === true && $okRes['status'] === 'success');
$failRes = verifyPaystackTransaction($ref, 'failed', $sig, $amt);
assertTest('Paystack sandbox rejects simulated failed payment', $failRes['verified'] === false && $failRes['status'] === 'failed');
$tamperRes = verifyPaystackTransaction($ref, 'success', 'bad_signature', $amt);
assertTest('Paystack sandbox rejects tampered signature', $tamperRes['verified'] === false);

// 6. Inventory Deduction Integrity (rolled back)
$pdo->beginTransaction();
$prod = $pdo->query('SELECT id, quantity FROM products LIMIT 1')->fetch();
$origQty = (int) $prod['quantity'];
$pdo->prepare('UPDATE products SET quantity = quantity - 1 WHERE id = ?')->execute([$prod['id']]);
$newQty = (int) $pdo->query("SELECT quantity FROM products WHERE id = {$prod['id']}")->fetchColumn();
assertTest('Inventory stock decrements atomically inside transaction', $newQty === $origQty - 1);
$pdo->rollBack();

// 7. Dynamic System Settings Read & Update
ensureSettingsTable($pdo);
$origShopName = setting('shop_name');
saveSettings(['shop_name' => 'Dynamic Test Shop'], null);
assertTest('Dynamic settings save and refresh cache', setting('shop_name') === 'Dynamic Test Shop');
saveSettings(['shop_name' => $origShopName], null);
assertTest('Dynamic settings restore cleanly', setting('shop_name') === $origShopName);

// 8. Dynamic Password Policy & Order Settings
$origPwKeys = [
    'password_min_length'        => setting('password_min_length'),
    'password_require_uppercase' => setting('password_require_uppercase'),
    'password_require_number'    => setting('password_require_number'),
    'password_require_symbol'    => setting('password_require_symbol'),
    'order_code_prefix'          => setting('order_code_prefix'),
    'order_default_karat'        => setting('order_default_karat'),
];
saveSettings([
    'password_min_length'        => '10',
    'password_require_uppercase' => '1',
    'password_require_number'    => '1',
    'password_require_symbol'    => '1',
    'order_code_prefix'          => 'CSTM',
    'order_default_karat'        => '18K',
], null);
assertTest('Password policy rejects weak password when strict rules enabled', validatePasswordPolicy('weakpass') !== null);
assertTest('Password policy accepts strong password matching rules', validatePasswordPolicy('StrongPass1!') === null);
assertTest('Order settings update dynamically', setting('order_code_prefix') === 'CSTM' && setting('order_default_karat') === '18K');
saveSettings($origPwKeys, null);
assertTest('Password and order settings restore cleanly', setting('order_code_prefix') === $origPwKeys['order_code_prefix']);

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
