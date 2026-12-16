<?php
require_once '../../config/config.php';
requireRole(['admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(SITE_URL . '/admin/orders/index.php');
}

if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
    flash('Invalid CSRF token.', 'error');
    redirect(SITE_URL . '/admin/orders/index.php');
}

$paymentId = (int)($_POST['payment_id'] ?? 0);
$action    = trim($_POST['action'] ?? '');

if ($paymentId <= 0 || !in_array($action, ['verify', 'reject'], true)) {
    flash('Invalid payment action.', 'error');
    redirect(SITE_URL . '/admin/orders/index.php');
}

try {
    $stmt = $pdo->prepare("
        SELECT p.*, o.order_number, o.user_id
        FROM payments p
        JOIN orders o ON o.id = p.order_id
        WHERE p.id = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $paymentId]);
    $payment = $stmt->fetch();

    if (!$payment) {
        flash('Payment record not found.', 'error');
        redirect(SITE_URL . '/admin/orders/index.php');
    }

    $newPayStatus = $action === 'verify' ? 'verified' : 'rejected';
    $adminId      = (int)$_SESSION['user_id'];

    $pdo->beginTransaction();

    $pdo->prepare("
        UPDATE payments
        SET status = :status, verified_by = :uid, verified_at = NOW()
        WHERE id = :id
    ")->execute([':status' => $newPayStatus, ':uid' => $adminId, ':id' => $paymentId]);

    if ($action === 'verify') {
        $pdo->prepare("
            UPDATE orders
            SET payment_status = 'paid', order_status = 'confirmed', updated_at = NOW()
            WHERE id = :oid
        ")->execute([':oid' => $payment['order_id']]);
    } else {
        $pdo->prepare("
            UPDATE orders
            SET payment_status = 'failed', updated_at = NOW()
            WHERE id = :oid
        ")->execute([':oid' => $payment['order_id']]);
    }

    $pdo->commit();

    logActivity($pdo, $adminId, 'verify_payment', "Payment #{$paymentId} for order {$payment['order_number']} marked {$newPayStatus}");

    if (!empty($payment['user_id'])) {
        $msg = $action === 'verify'
            ? "Your GCash payment for order {$payment['order_number']} has been verified."
            : "Your GCash payment for order {$payment['order_number']} was rejected. Please contact support.";
        sendNotification($pdo, (int)$payment['user_id'], 'Payment ' . ucfirst($newPayStatus), $msg, $action === 'verify' ? 'success' : 'error');
        sendOrderStatusEmail(
            $pdo,
            (int)$payment['order_id'],
            $action === 'verify' ? 'confirmed' : 'payment_rejected',
            $msg
        );
    }

    flash("Payment marked as {$newPayStatus}.", $action === 'verify' ? 'success' : 'warning');
    redirect(SITE_URL . '/admin/orders/view.php?id=' . (int)$payment['order_id']);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    flash('Error processing payment verification: ' . safeErrorMessage($e), 'error');
    redirect(SITE_URL . '/admin/orders/index.php');
}
