<?php
if (ob_get_level() === 0) {
    ob_start();
}
// ─── Environment detection ─────────────────────────────────────────────────
$hostOnly       = strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? 'localhost')[0]);
$isLocalRequest = in_array($hostOnly, ['localhost', '127.0.0.1', '::1'], true);
$isHttps        = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
    || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';

// ─── Session ───────────────────────────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 86400,        // 1 day
        'path'     => '/',
        'secure'   => $isHttps,     // HTTPS-only when the request is secure
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

// ─── Application Constants ─────────────────────────────────────────────────
define('APP_VERSION', '1.0.0');
// Defaults to production on live hosts; override with the APP_ENV env var if needed.
define('APP_ENV', getenv('APP_ENV') ?: ($isLocalRequest ? 'development' : 'production'));

// ─── Paths ─────────────────────────────────────────────────────────────────
define('ROOT_PATH',   __DIR__ . '/..');
define('CONFIG_PATH', __DIR__);
define('INC_PATH',    ROOT_PATH . '/includes');
define('ADMIN_PATH',  ROOT_PATH . '/admin');

// ─── Pagination ────────────────────────────────────────────────────────────
define('RECORDS_PER_PAGE', 15);

// ─── Upload limits ─────────────────────────────────────────────────────────
define('MAX_UPLOAD_SIZE', 5 * 1024 * 1024);  // 5 MB
define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/png', 'image/gif', 'image/webp']);

// ─── Roles ─────────────────────────────────────────────────────────────────
define('ROLE_ADMIN',    'admin');
define('ROLE_CASHIER',  'cashier');
define('ROLE_RIDER',    'rider');
define('ROLE_CUSTOMER', 'customer');

// ─── Error display (turn off in production) ────────────────────────────────
if (APP_ENV === 'development') {
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', 0);
    ini_set('display_startup_errors', 0);
    ini_set('log_errors', '1');
    error_reporting(E_ALL);   // log everything, but never display it
}

// ─── Timezone ──────────────────────────────────────────────────────────────
date_default_timezone_set(function_exists('envValue') ? envValue('TIMEZONE', 'Asia/Manila') : 'Asia/Manila');

// ─── Auto-load database config ─────────────────────────────────────────────
require_once CONFIG_PATH . '/database.php';


// ─── Auto-load helpers ─────────────────────────────────────────────────────
require_once INC_PATH . '/env.php';
require_once INC_PATH . '/functions.php';
require_once INC_PATH . '/auth.php';
require_once INC_PATH . '/otp.php';
require_once INC_PATH . '/mailer.php';
if (isset($pdo) && $pdo instanceof PDO) {
    ensureAuthAndNotifSchema($pdo);
}

// ─── CSRF token bootstrap ──────────────────────────────────────────────────
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = generateCSRFToken();
}
