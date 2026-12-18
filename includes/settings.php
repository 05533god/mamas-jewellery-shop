<?php
/**
 * Dynamic System Settings Repository
 * Allows administrators (manager role) to configure shop branding, UI descriptions, and business rules.
 */

function defaultSettings(): array
{
    return [
        'app_name'                   => APP_NAME,
        'shop_name'                  => "Mama's Jewelry Shop",
        'sidebar_title'              => "Mama's Jewelry",
        'sidebar_tagline'            => 'KUMASI • GHANA',
        'shop_location'              => SHOP_LOCATION,
        'shop_address'               => 'Prempeh II Street, Adum, Kumasi, Ghana',
        'shop_phone'                 => '+233 24 410 0101',
        'shop_email'                 => 'owner@mamasjewelry.com.gh',
        'currency_symbol'            => CURRENCY_SYMBOL,
        'login_subtitle'             => 'Kumasi, Ghana • Management System',
        'show_demo_accounts'         => '1',
        'sidebar_badge_text'         => 'DPA Act 843 Compliant',
        'footer_left_text'           => "Mama's Jewelry Shop Management System — Kumasi, Ghana.",
        'footer_right_text'          => '',
        'receipt_footer_note'        => "Thank you for choosing Mama's Jewelry Shop, Kumasi. All gold & gemstones are hallmarked and certified.",
        'insurance_banner_text'      => 'Connected to Simulated Ghanaian Insurer Sandbox (Enterprise / SIC Insurance Integration-Ready Interface).',
        'attendant_max_discount_pct' => '5',
        'slow_moving_days'           => '60',
        // Password & Security Settings
        'password_min_length'        => '8',
        'password_require_uppercase' => '0',
        'password_require_number'    => '0',
        'password_require_symbol'    => '0',
        'login_max_attempts'         => '5',
        'login_lockout_minutes'      => '15',
        // Custom Order Settings
        'order_code_prefix'                  => 'ORD',
        'order_default_karat'                => '22K',
        'order_default_lead_days'            => '14',
        'order_min_deposit_pct'              => '30',
        'order_require_goldsmith_progress'   => '0',
        'order_allow_customer_requests'      => '1',
        'order_auto_notify_customer'         => '1',
    ];
}

function ensureSettingsTable(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `system_settings` (
            `setting_key` VARCHAR(80) NOT NULL,
            `setting_value` TEXT DEFAULT NULL,
            `updated_by` INT UNSIGNED DEFAULT NULL,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`setting_key`),
            CONSTRAINT `fk_settings_user` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $stmt = $pdo->prepare('INSERT IGNORE INTO `system_settings` (`setting_key`, `setting_value`) VALUES (?, ?)');
    foreach (defaultSettings() as $k => $v) {
        $stmt->execute([$k, $v]);
    }
}

function &settingsCacheRef(): ?array
{
    static $cache = null;
    return $cache;
}

function getSettings(bool $refresh = false): array
{
    $cache = &settingsCacheRef();
    if (!$refresh && is_array($cache)) {
        return $cache;
    }

    $defaults = defaultSettings();
    try {
        $pdo = getDB();
        ensureSettingsTable($pdo);
        $rows = $pdo->query('SELECT setting_key, setting_value FROM system_settings')->fetchAll();
        $loaded = [];
        foreach ($rows as $row) {
            $loaded[$row['setting_key']] = (string) ($row['setting_value'] ?? '');
        }
        $cache = array_merge($defaults, $loaded);
    } catch (Throwable $e) {
        error_log('Settings load failed: ' . $e->getMessage());
        $cache = $defaults;
    }

    return $cache;
}

function setting(string $key, string $default = ''): string
{
    $all = getSettings();
    if (array_key_exists($key, $all)) {
        return (string) $all[$key];
    }
    return $default;
}

function saveSettings(array $values, ?int $userId = null): void
{
    $pdo = getDB();
    ensureSettingsTable($pdo);
    $allowedKeys = array_keys(defaultSettings());

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO system_settings (setting_key, setting_value, updated_by)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
        );
        foreach ($values as $key => $val) {
            if (!in_array($key, $allowedKeys, true)) {
                continue;
            }
            $stmt->execute([$key, (string) $val, $userId]);
        }
        $pdo->commit();
        getSettings(true);
        if (function_exists('logAudit')) {
            logAudit($userId, 'SETTINGS_UPDATED', 'system_settings', null, 'Updated dynamic system settings');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
