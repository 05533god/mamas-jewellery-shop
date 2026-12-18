<?php
/**
 * Authentication, Session Security, Brute-Force Protection & RBAC
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/settings.php';

/**
 * Role-based permission matrix.
 * Roles: manager, sales_attendant, goldsmith, inventory_manager, customer
 */
function rolePermissions(): array
{
    return [
        'manager' => ['*'],
        'sales_attendant' => [
            'dashboard.view',
            'customers.view', 'customers.create', 'customers.edit',
            'sales.view', 'sales.create', 'payments.process',
            'orders.view',
            'notifications.view',
        ],
        'goldsmith' => [
            'dashboard.view',
            'orders.view', 'orders.manage', 'orders.materials', 'certifications.manage',
            'inventory.view',
            'notifications.view',
        ],
        'inventory_manager' => [
            'dashboard.view',
            'inventory.view', 'inventory.manage',
            'suppliers.view', 'suppliers.manage',
            'purchase_orders.manage',
            'reports.inventory',
            'notifications.view',
        ],
        'customer' => [
            'dashboard.view',
            'profile.view',
            'orders.own', 'orders.request',
            'sales.own',
            'insurance.own', 'insurance.submit',
            'notifications.view',
        ],
    ];
}

/**
 * Check if the current user has a given permission.
 */
function can(string $permission): bool
{
    $user = currentUser();
    if (!$user) {
        return false;
    }
    $slug = $user['role_slug'] ?? '';
    $perms = rolePermissions()[$slug] ?? [];
    return in_array('*', $perms, true) || in_array($permission, $perms, true);
}

/**
 * Get currently authenticated user array or null.
 */
function currentUser(): ?array
{
    return $_SESSION['user'] ?? null;
}

/**
 * Require authenticated session.
 */
function requireLogin(): void
{
    if (!currentUser()) {
        setFlash('warning', 'Please sign in to continue.');
        redirect('login.php');
    }
}

/**
 * Require specific permission or role(s).
 */
function requirePermission(string $permission): void
{
    requireLogin();
    if (!can($permission)) {
        http_response_code(403);
        setFlash('danger', 'Access denied: You do not have permission to access that resource.');
        redirect('dashboard.php');
    }
}

/**
 * Check if login is temporarily locked due to too many failed attempts.
 */
function isLoginLocked(string $identifier, string $ip): bool
{
    $maxAttempts = max(1, (int) setting('login_max_attempts', '5'));
    $lockoutMins = max(1, (int) setting('login_lockout_minutes', '15'));

    $pdo = getDB();
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE (identifier = ? OR ip_address = ?)
           AND success = 0
           AND attempted_at >= DATE_SUB(NOW(), INTERVAL ? MINUTE)'
    );
    $stmt->execute([$identifier, $ip, $lockoutMins]);
    return (int) $stmt->fetchColumn() >= $maxAttempts;
}

/**
 * Record a login attempt.
 */
function recordLoginAttempt(string $identifier, string $ip, bool $success): void
{
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'INSERT INTO login_attempts (identifier, ip_address, success) VALUES (?, ?, ?)'
    );
    $stmt->execute([$identifier, $ip, $success ? 1 : 0]);
}

/**
 * Attempt user login with username or email and password.
 * Optionally restrict login to specific role slugs (e.g. ['customer'] or staff roles).
 * Returns ['ok' => bool, 'error' => string|null]
 */
function attemptLogin(string $identifier, string $password, ?array $allowedRoles = null): array
{
    $identifier = trim($identifier);
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

    if ($identifier === '' || $password === '') {
        return ['ok' => false, 'error' => 'Username/Email and password are required.'];
    }

    if (isLoginLocked($identifier, $ip)) {
        $lockoutMins = max(1, (int) setting('login_lockout_minutes', '15'));
        return ['ok' => false, 'error' => "Too many failed login attempts. Please wait {$lockoutMins} minutes before trying again."];
    }

    $pdo = getDB();
    $stmt = $pdo->prepare(
        'SELECT u.*, r.name AS role_name, r.slug AS role_slug
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         WHERE u.username = ? OR u.email = ?
         LIMIT 1'
    );
    $stmt->execute([$identifier, $identifier]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        recordLoginAttempt($identifier, $ip, false);
        logAudit($user['id'] ?? null, 'LOGIN_FAILED', 'users', $user['id'] ?? null, "Failed login for {$identifier}");
        return ['ok' => false, 'error' => 'Invalid credentials. Please check your username/email and password.'];
    }

    if ($allowedRoles !== null && !in_array($user['role_slug'], $allowedRoles, true)) {
        logAudit((int) $user['id'], 'LOGIN_PORTAL_MISMATCH', 'users', (int) $user['id'], "Attempted login on wrong portal ({$user['role_slug']})");
        if ($allowedRoles === ['customer']) {
            return ['ok' => false, 'error' => 'Invalid credentials. Please check your username/email and password.'];
        }
        if ($user['role_slug'] === 'customer') {
            return ['ok' => false, 'error' => 'Customer accounts must sign in through the Customer Sign In page.'];
        }
        if ($allowedRoles === ['manager']) {
            return ['ok' => false, 'error' => 'Administrator access only. Please use the Manager & Staff Portal.'];
        }
        return ['ok' => false, 'error' => 'Your account is not permitted to sign in through this portal.'];
    }

    if ($user['status'] !== 'active') {
        return ['ok' => false, 'error' => 'Your account is currently ' . $user['status'] . '. Contact the Shop Manager.'];
    }

    recordLoginAttempt($identifier, $ip, true);
    session_regenerate_id(true);

    $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);

    // Link customer_id if customer role
    $customerId = null;
    if ($user['role_slug'] === 'customer') {
        $cStmt = $pdo->prepare('SELECT id FROM customers WHERE user_id = ? LIMIT 1');
        $cStmt->execute([$user['id']]);
        $customerId = $cStmt->fetchColumn() ?: null;
    }

    $_SESSION['user'] = [
        'id'          => (int) $user['id'],
        'full_name'   => $user['full_name'],
        'username'    => $user['username'],
        'email'       => $user['email'],
        'phone'       => $user['phone'],
        'role_id'     => (int) $user['role_id'],
        'role_name'   => $user['role_name'],
        'role_slug'   => $user['role_slug'],
        'customer_id' => $customerId ? (int) $customerId : null,
    ];

    logAudit((int) $user['id'], 'LOGIN_SUCCESS', 'users', (int) $user['id'], 'User logged in');
    return ['ok' => true, 'error' => null];
}

/**
 * Destroy session and log out.
 */
function logoutUser(): void
{
    $user = currentUser();
    if ($user) {
        logAudit((int) $user['id'], 'LOGOUT', 'users', (int) $user['id'], 'User logged out');
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}
