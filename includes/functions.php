<?php
/**
 * Core Helper Functions, Security Utilities, Audit Logging & File Upload Validation
 */

if (session_status() === PHP_SESSION_NONE && php_sapi_name() !== 'cli') {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_samesite', 'Lax');
    session_start();
}

/**
 * Escape HTML output to prevent XSS.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Build full URL relative to BASE_URL.
 */
function url(string $path = ''): string
{
    $path = ltrim($path, '/');
    return BASE_URL . ($path !== '' ? '/' . $path : '');
}

/**
 * Redirect and exit.
 */
function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

/**
 * Format currency in Ghanaian Cedis (GHS).
 */
function formatMoney(float|int|string|null $amount): string
{
    $num = (float) ($amount ?? 0);
    $symbol = function_exists('setting') ? setting('currency_symbol', CURRENCY_SYMBOL) : CURRENCY_SYMBOL;
    if ($symbol === '') {
        $symbol = CURRENCY_SYMBOL;
    }
    return $symbol . ' ' . number_format($num, 2);
}

/**
 * Generate or retrieve CSRF token.
 */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Render hidden CSRF input field.
 */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

/**
 * Verify CSRF token on POST requests.
 */
function verifyCsrf(): void
{
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($token) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        die('Invalid or missing CSRF token. Please refresh the page and try again.');
    }
}

/**
 * Set flash message.
 */
function setFlash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/**
 * Get and clear flash messages.
 */
function getFlashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

/**
 * Generate unique prefixed code (e.g., CUST-..., JWL-..., ORD-..., CLM-...).
 */
function generateCode(string $prefix, string $table, string $column): string
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table) || !preg_match('/^[a-zA-Z0-9_]+$/', $column)) {
        throw new InvalidArgumentException('Invalid table or column identifier.');
    }
    $pdo = getDB();
    do {
        $code = strtoupper($prefix) . '-' . date('ymd') . '-' . random_int(100, 999);
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM `{$table}` WHERE `{$column}` = ?");
        $stmt->execute([$code]);
        $exists = (int) $stmt->fetchColumn() > 0;
    } while ($exists);

    return $code;
}

/**
 * Record an audit log entry.
 */
function logAudit(?int $userId, string $action, ?string $entityType = null, ?int $entityId = null, ?string $details = null): void
{
    try {
        $pdo = getDB();
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $stmt = $pdo->prepare(
            'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $action, $entityType, $entityId, $details, $ip]);
    } catch (Throwable $e) {
        error_log('Audit log failed: ' . $e->getMessage());
    }
}

/**
 * Create an in-app / simulated email / SMS notification record.
 */
function createNotification(?int $userId, ?int $customerId, string $channel, string $recipient, string $subject, string $message): void
{
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare(
            'INSERT INTO notifications (user_id, customer_id, channel, recipient, subject, message, status)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $customerId, $channel, $recipient, $subject, $message, 'sent']);
    } catch (Throwable $e) {
        error_log('Notification failed: ' . $e->getMessage());
    }
}

/**
 * Validate and store an uploaded file securely (images/PDFs).
 * Returns relative path under uploads/ or null if no file uploaded.
 * Throws RuntimeException on validation error.
 */
function handleSecureUpload(array $file, string $subDir = 'documents', array $allowedMimes = ['application/pdf', 'image/jpeg', 'image/png']): ?string
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('File upload failed with error code: ' . $file['error']);
    }
    if ($file['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException('File size exceeds the 5MB limit.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!in_array($mime, $allowedMimes, true)) {
        throw new RuntimeException('Unsupported file type. Allowed: PDF, JPG, PNG.');
    }

    $extMap = [
        'application/pdf' => 'pdf',
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
    ];
    $ext = $extMap[$mime] ?? 'bin';

    $safeSubDir = trim(str_replace(['..', '/', '\\'], '', $subDir)) ?: 'documents';
    $targetDir = UPLOAD_DIR . DIRECTORY_SEPARATOR . $safeSubDir;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
        throw new RuntimeException('Failed to create upload directory.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $ext;
    $destPath = $targetDir . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        throw new RuntimeException('Failed to store uploaded file.');
    }

    return 'uploads/' . $safeSubDir . '/' . $filename;
}

/**
 * Return badge HTML class for status strings.
 */
function statusBadge(string $status): string
{
    return match ($status) {
        'Paid', 'Completed', 'Approved', 'Settled', 'Delivered', 'active', 'success' => 'bg-success',
        'In Progress', 'Submitted', 'Ordered'                                         => 'bg-info text-dark',
        'Pending', 'Draft', 'pending'                                                 => 'bg-warning text-dark',
        'Cancelled', 'Rejected', 'Failed', 'failed', 'suspended', 'discontinued'      => 'bg-danger',
        default                                                                       => 'bg-secondary',
    };
}

/**
 * Render a crisp minimal 1.75px stroke SVG icon (no heavy filled/template icon artifacts).
 */
function svgIcon(string $name, int $size = 18, string $class = ''): string
{
    $paths = [
        'diamond'     => '<path d="M6 3h12l4 6-10 12L2 9z"/><path d="M2 9h20"/><path d="M12 21 8.5 9 10 3"/><path d="m12 21 3.5-12L14 3"/>',
        'home'        => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1V9.5"/>',
        'users'       => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'ring'        => '<circle cx="12" cy="14" r="6.5"/><path d="M9.5 7.5 8 4h8l-1.5 3.5"/>',
        'pos'         => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M6 15h2"/><path d="M11 15h3"/>',
        'receipt'     => '<path d="M4 3v18l3-2 2.5 2 2.5-2 2.5 2 2.5-2 3 2V3l-3 2-2.5-2-2.5 2-2.5-2-2.5 2Z"/><path d="M8 9h8"/><path d="M8 13h8"/><path d="M8 17h5"/>',
        'inventory'   => '<path d="m12 2 9 4.5-9 4.5-9-4.5Z"/><path d="m3 12 9 4.5 9-4.5"/><path d="m3 17.5 9 4.5 9-4.5"/>',
        'truck'       => '<path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"/><path d="M15 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.62l-2.8-3.5A1 1 0 0 0 14.2 9H14"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
        'shield'      => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/>',
        'chart'       => '<path d="M3 3v18h18"/><path d="m7 15 4-4 4 3 5-6"/>',
        'user-shield' => '<path d="M12 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="6.5" cy="7" r="3.5"/><path d="M17 11l4 1.5v3.2c0 2.6-1.7 4.7-4 5.3-2.3-.6-4-2.7-4-5.3v-3.2Z"/>',
        'settings'    => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.604.852.997 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/>',
        'sun'         => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>',
        'moon'        => '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>',
        'bell'        => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
        'menu'        => '<path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h16"/>',
        'wallet'      => '<path d="M19 7V5a2 2 0 0 0-2-2H5a2 2 0 0 0 0 4h14a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5"/><path d="M16 14h.01"/>',
        'plus'        => '<path d="M12 5v14"/><path d="M5 12h14"/>',
        'check'       => '<path d="m5 12 5 5L20 7"/>',
        'play'        => '<polygon points="6 4 20 12 6 20 6 4"/>',
        'pause'       => '<rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/>',
        'reset'       => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>',
        'pin'         => '<path d="M12 22s7-6.2 7-12a7 7 0 1 0-14 0c0 5.8 7 12 7 12Z"/><circle cx="12" cy="10" r="2.5"/>',
        'user'        => '<circle cx="12" cy="8" r="4"/><path d="M4 20a8 8 0 0 1 16 0"/>',
    ];
    $body = $paths[$name] ?? '<circle cx="12" cy="12" r="4"/>';
    $clsAttr = $class !== '' ? ' class="' . e($class) . '"' : '';
    return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"' . $clsAttr . ' aria-hidden="true">' . $body . '</svg>';
}

/**
 * Validate a password against administrator-configured password policy settings.
 * Returns null if valid, or a descriptive error message.
 */
function validatePasswordPolicy(string $password): ?string
{
    $minLen = max(6, (int) (function_exists('setting') ? setting('password_min_length', '8') : 8));
    $reqUpper = (function_exists('setting') ? setting('password_require_uppercase', '0') : '0') === '1';
    $reqNum = (function_exists('setting') ? setting('password_require_number', '0') : '0') === '1';
    $reqSym = (function_exists('setting') ? setting('password_require_symbol', '0') : '0') === '1';

    if (strlen($password) < $minLen) {
        return "Password must be at least {$minLen} characters long.";
    }
    if ($reqUpper && !preg_match('/[A-Z]/', $password)) {
        return 'Password must contain at least one uppercase letter.';
    }
    if ($reqNum && !preg_match('/[0-9]/', $password)) {
        return 'Password must contain at least one number.';
    }
    if ($reqSym && !preg_match('/[^a-zA-Z0-9]/', $password)) {
        return 'Password must contain at least one special character.';
    }

    return null;
}

/**
 * Return a concise human-readable hint of the active password policy.
 */
function passwordPolicyHint(): string
{
    $minLen = max(6, (int) (function_exists('setting') ? setting('password_min_length', '8') : 8));
    $parts = ["Min {$minLen} chars"];
    if ((function_exists('setting') ? setting('password_require_uppercase', '0') : '0') === '1') {
        $parts[] = '1 uppercase';
    }
    if ((function_exists('setting') ? setting('password_require_number', '0') : '0') === '1') {
        $parts[] = '1 number';
    }
    if ((function_exists('setting') ? setting('password_require_symbol', '0') : '0') === '1') {
        $parts[] = '1 symbol';
    }
    return implode(', ', $parts);
}
