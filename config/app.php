<?php
/**
 * Application Configuration & Environment Loader
 */

if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', dirname(__DIR__));
}

/**
 * Load .env file into $_ENV and getenv() if present.
 */
function loadEnv(string $path): void
{
    if (!is_file($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($line, 0, $pos));
        $val = trim(substr($line, $pos + 1));
        if ((str_starts_with($val, '"') && str_ends_with($val, '"')) ||
            (str_starts_with($val, "'") && str_ends_with($val, "'"))) {
            $val = substr($val, 1, -1);
        }
        if ($key !== '' && !array_key_exists($key, $_ENV)) {
            $_ENV[$key] = $val;
            putenv("$key=$val");
        }
    }
}

loadEnv(ROOT_PATH . DIRECTORY_SEPARATOR . '.env');

function envVal(string $key, string $default = ''): string
{
    return $_ENV[$key] ?? (getenv($key) !== false ? (string) getenv($key) : $default);
}

/**
 * Compute base URL dynamically so the app works in any XAMPP subfolder.
 */
function computeBaseUrl(): string
{
    $configured = trim(envVal('APP_URL', ''));
    if ($configured !== '') {
        return rtrim($configured, '/');
    }
    if (php_sapi_name() === 'cli' || empty($_SERVER['HTTP_HOST'])) {
        return '';
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'];

    $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    $appRoot = str_replace('\\', '/', realpath(ROOT_PATH) ?: '');
    $subPath = '';
    if ($docRoot !== '' && str_starts_with(strtolower($appRoot), strtolower($docRoot))) {
        $subPath = substr($appRoot, strlen($docRoot));
    }
    // URL-encode path segments safely (handles spaces like "Mama's Jewelry Shop Management System")
    $segments = array_filter(explode('/', trim($subPath, '/')), static fn($s) => $s !== '');
    $encodedPath = empty($segments) ? '' : '/' . implode('/', array_map('rawurlencode', $segments));

    return $scheme . '://' . $host . $encodedPath;
}

if (!defined('APP_NAME')) {
    define('APP_NAME', envVal('APP_NAME', "Mama's Jewelry Shop MS"));
}
if (!defined('BASE_URL')) {
    define('BASE_URL', computeBaseUrl());
}
if (!defined('CURRENCY_SYMBOL')) {
    define('CURRENCY_SYMBOL', 'GHS');
}
if (!defined('SHOP_LOCATION')) {
    define('SHOP_LOCATION', 'Adum, Kumasi, Ghana');
}
if (!defined('UPLOAD_DIR')) {
    define('UPLOAD_DIR', ROOT_PATH . DIRECTORY_SEPARATOR . 'uploads');
}
