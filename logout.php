<?php
require_once __DIR__ . '/config/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!verifyCSRFToken($token)) {
        flash('Invalid security token.', 'error');
        redirect(SITE_URL . '/index.php');
    }
} elseif (isset($_GET['token']) && !verifyCSRFToken($_GET['token'])) {
    flash('Invalid logout token.', 'error');
    redirect(SITE_URL . '/index.php');
}

if (isLoggedIn()) {
    logActivity($pdo, (int)$_SESSION['user_id'], 'logout', 'User logged out');
}

logout();
