<?php
require_once '../../config/config.php';
requireRole(['admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(SITE_URL . '/admin/customers/index.php');
}

if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
    flash('Invalid CSRF token.', 'error');
    redirect(SITE_URL . '/admin/customers/index.php');
}

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    flash('Invalid customer ID.', 'error');
    redirect(SITE_URL . '/admin/customers/index.php');
}

try {
    $stmt = $pdo->prepare("SELECT id, name, email, status FROM users WHERE id = :id AND role = 'customer' LIMIT 1");
    $stmt->execute([':id' => $id]);
    $customer = $stmt->fetch();

    if (!$customer) {
        flash('Customer not found.', 'error');
        redirect(SITE_URL . '/admin/customers/index.php');
    }

    $newStatus = $customer['status'] === 'active' ? 'inactive' : 'active';
    $pdo->prepare("UPDATE users SET status = :status, updated_at = NOW() WHERE id = :id")
        ->execute([':status' => $newStatus, ':id' => $id]);

    logActivity($pdo, (int)$_SESSION['user_id'], 'toggle_customer_status', "Customer #{$id} ({$customer['name']}) set to {$newStatus}");

    $statusTitle = $newStatus === 'active' ? 'Account Activated' : 'Account Deactivated';
    $statusMsg   = $newStatus === 'active'
        ? 'Your MotoShop customer account has been activated. You can now log in and shop.'
        : 'Your MotoShop customer account has been deactivated by an administrator. Please contact support for assistance.';
    sendNotification($pdo, $id, $statusTitle, $statusMsg, $newStatus === 'active' ? 'success' : 'warning', SITE_URL . '/customer/profile.php');
    sendAccountNotificationEmail($pdo, $customer, $statusTitle, $statusMsg, SITE_URL . '/login.php', 'Open MotoShop');

    flash("Customer '{$customer['name']}' is now {$newStatus}.", 'success');
} catch (PDOException $e) {
    flash('Error updating customer status: ' . safeErrorMessage($e), 'error');
}

if (($_POST['redirect'] ?? '') === 'view') {
    redirect(SITE_URL . '/admin/customers/view.php?id=' . $id);
}
redirect(SITE_URL . '/admin/customers/index.php');
