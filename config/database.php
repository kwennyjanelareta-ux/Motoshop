<?php
// ── Optional machine/host-specific overrides ──────────────────────────────
// Create config/database.local.php (never commit it) and define DB_HOST,
// DB_USER, DB_PASS, DB_NAME and/or SITE_URL there to override the defaults.
$localConfig = __DIR__ . '/database.local.php';
if (is_file($localConfig)) {
    require $localConfig;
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
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(503);
    if (defined('APP_ENV') && APP_ENV === 'development') {
        die('Database connection failed: ' . $e->getMessage());
    }
    die('Service temporarily unavailable. Please try again later.');
}
