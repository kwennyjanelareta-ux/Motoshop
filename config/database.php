<?php
// ── Optional machine/host-specific overrides ──────────────────────────────
// Create config/database.local.php (never commit it) and define DB_HOST,
// DB_USER, DB_PASS, DB_NAME and/or SITE_URL there to override the defaults.
$localConfig = __DIR__ . '/database.local.php';
if (is_file($localConfig)) {
    require $localConfig;
}

// Load .env overrides if available
if (function_exists('envValue')) {
    if (!defined('DB_HOST') && envValue('DB_HOST', '') !== '') define('DB_HOST', envValue('DB_HOST'));
    if (!defined('DB_USER') && envValue('DB_USER', '') !== '') define('DB_USER', envValue('DB_USER'));
    if (!defined('DB_PASS') && isset($_ENV['DB_PASS']))       define('DB_PASS', (string)$_ENV['DB_PASS']);
    if (!defined('DB_NAME') && envValue('DB_NAME', '') !== '') define('DB_NAME', envValue('DB_NAME'));
    if (!defined('SITE_URL') && envValue('SITE_URL', '') !== '') define('SITE_URL', rtrim(envValue('SITE_URL'), '/'));
}

// Auto-detect environment (Localhost XAMPP vs Live Hosting)
$dbHostOnly  = strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? 'localhost')[0]);
$isLocalhost = in_array($dbHostOnly, ['localhost', '127.0.0.1', '::1'], true);

if ($isLocalhost) {
    if (!defined('DB_HOST'))  define('DB_HOST', 'localhost');
    if (!defined('DB_USER'))  define('DB_USER', 'root');
    if (!defined('DB_PASS'))  define('DB_PASS', '');
    if (!defined('DB_NAME'))  define('DB_NAME', 'motoshop_db');
    if (!defined('SITE_URL')) define('SITE_URL', 'http://localhost/MotoShop');
} else {
    // ── Live Hosting (InfinityFree) Database Credentials ───────────────────
    // Preferred: put the real values in config/database.local.php.
    // Replace these fallbacks with your InfinityFree MySQL details.
    if (!defined('DB_HOST'))  define('DB_HOST', 'sqlXXX.infinityfree.com');
    if (!defined('DB_USER'))  define('DB_USER', 'if0_XXXXXXXX');
    if (!defined('DB_PASS'))  define('DB_PASS', 'YOUR_VPANEL_PASSWORD');
    if (!defined('DB_NAME'))  define('DB_NAME', 'if0_XXXXXXXX_motoshop');

    if (!defined('SITE_URL')) {
        $protocol = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
            || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
            ? 'https://' : 'http://';
        define('SITE_URL', $protocol . ($_SERVER['HTTP_HOST'] ?? ''));
    }
}

if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');

// Site Configuration
if (!defined('SITE_NAME'))   define('SITE_NAME', 'Moto Parts Shop');
if (!defined('UPLOAD_PATH')) define('UPLOAD_PATH', __DIR__ . '/../uploads/');
if (!defined('UPLOAD_URL'))  define('UPLOAD_URL', SITE_URL . '/uploads/');

// Detect placeholder credentials that ship with the repo.
$placeholderValues = [
    '', 'sqlXXX.infinityfree.com', 'if0_XXXXXXXX', 'if0_XXXXXXXX_motoshop',
    'YOUR_VPANEL_PASSWORD', 'YOUR_REAL_PASSWORD', 'your-real-password', 'change-me',
];
$dbLooksConfigured = !in_array(DB_HOST, $placeholderValues, true)
    && !in_array(DB_USER, $placeholderValues, true)
    && !in_array(DB_PASS, $placeholderValues, true)
    && !in_array(DB_NAME, $placeholderValues, true);

$pdo = null;
$dbConnectionError = null;
$dbExceptionMessage = null;

if (!$dbLooksConfigured && !$isLocalhost) {
    $dbConnectionError = 'Database credentials are not configured yet.';
} else {
    try {
        $pdo = new PDO(
            "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    } catch (PDOException $e) {
        // Never expose credentials or SQL details to the client.
        $dbExceptionMessage = $e->getMessage();
        error_log('Database connection failed: ' . $dbExceptionMessage);
        $dbConnectionError = 'Database connection failed.';
    }
}

if ($pdo === null) {
    http_response_code(503);
    $showDetails = defined('APP_ENV') && APP_ENV === 'development';
    $hostLabel = htmlspecialchars($_SERVER['HTTP_HOST'] ?? 'your-domain', ENT_QUOTES, 'UTF-8');
    $reason = htmlspecialchars($dbConnectionError ?? 'Service unavailable.', ENT_QUOTES, 'UTF-8');
    $detail = $showDetails
        ? '<pre style="white-space:pre-wrap;background:#111;color:#f8f8f2;padding:12px;border-radius:8px;">'
            . htmlspecialchars($dbExceptionMessage ?? $dbConnectionError ?? 'Unknown error', ENT_QUOTES, 'UTF-8')
            . '</pre>'
        : '';

    $steps = $isLocalhost
        ? [
            'Start <strong>Apache</strong> and <strong>MySQL</strong> in the XAMPP Control Panel.',
            'Open <a href="http://localhost/phpmyadmin">phpMyAdmin</a> and import <strong>database/motoshop.sql</strong>.',
            'Local defaults: host <code>localhost</code>, user <code>root</code>, empty password, database <code>motoshop_db</code>.',
            'Reload this page. If you changed local credentials, create <code>config/database.local.php</code> with those values.',
        ]
        : [
            'In InfinityFree/vPanel, open <strong>MySQL Databases</strong> and copy the MySQL Host, Database Name, Username, and Password.',
            'In File Manager, create <strong>/htdocs/config/database.local.php</strong> (copy from <code>config/database.local.example.php</code>).',
            'Set <code>DB_HOST</code>, <code>DB_USER</code>, <code>DB_PASS</code>, <code>DB_NAME</code>. For <strong>' . $hostLabel . '</strong>, also set <code>SITE_URL</code>.',
            'Open phpMyAdmin, select your InfinityFree database, then import <strong>database/motoshop_infinityfree.sql</strong>. Do <em>not</em> import <code>motoshop.sql</code>.',
            'Reload this page. After login, change the default admin/cashier/customer passwords.',
        ];
    $stepsHtml = '';
    foreach ($steps as $step) {
        $stepsHtml .= '<li>' . $step . '</li>';
    }

    die('<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>MotoShop Setup</title></head><body style="font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f6f7fb;margin:0;padding:24px;">'
        . '<div style="max-width:760px;margin:0 auto;background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:24px;box-shadow:0 8px 24px rgba(0,0,0,.04);">'
        . '<h1 style="margin:0 0 8px;font-size:28px;color:#111827;">MotoShop needs database setup</h1>'
        . '<p style="margin:0 0 16px;color:#4b5563;">' . $reason . ' The site files are deployed, but PHP cannot open the MySQL database.</p>'
        . $detail
        . '<ol style="line-height:1.7;color:#111827;padding-left:20px;">' . $stepsHtml . '</ol>'
        . '<p style="margin:16px 0 0;color:#6b7280;font-size:14px;">This message hides credentials and SQL details for safety. Check the server error log for the exact database error.</p>'
        . '</div></body></html>');
}
