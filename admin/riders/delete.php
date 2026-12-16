<?php
require_once '../../config/config.php';
requireRole(['admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCSRFToken($_POST['csrf_token'] ?? '')) {
    flash('Invalid request.', 'error');
    redirect(SITE_URL . '/admin/riders/index.php');
}

$id = (int)($_POST['id'] ?? 0);
if ($id > 0) {
    $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'rider'");
    $stmt->execute([$id]);
    logActivity($pdo, (int)$_SESSION['user_id'], 'delete_rider', 'Deleted rider #' . $id);
    flash('Rider account deleted.', 'success');
}

redirect(SITE_URL . '/admin/riders/index.php');
