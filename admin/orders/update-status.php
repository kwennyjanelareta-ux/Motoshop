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

$orderId   = (int)($_POST['order_id'] ?? 0);
$newStatus = trim($_POST['order_status'] ?? '');
$valid     = ['pending', 'confirmed', 'processing', 'ready_for_pickup', 'out_for_delivery', 'completed', 'cancelled'];

if ($orderId <= 0 || !in_array($newStatus, $valid, true)) {
    flash('Invalid order or status.', 'error');
    redirect(SITE_URL . '/admin/orders/index.php');
}

try {
    $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $orderId]);
    $order = $stmt->fetch();

    if (!$order) {
        flash('Order not found.', 'error');
        redirect(SITE_URL . '/admin/orders/index.php');
    }

    $oldStatus = $order['order_status'];

    $pdo->prepare("UPDATE orders SET order_status = :status, updated_at = NOW() WHERE id = :id")
        ->execute([':status' => $newStatus, ':id' => $orderId]);

    // If cancelling an order that wasn't already cancelled, return stock
    if ($newStatus === 'cancelled' && $oldStatus !== 'cancelled') {
        $itemsStmt = $pdo->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = :oid AND product_id IS NOT NULL");
        $itemsStmt->execute([':oid' => $orderId]);
        foreach ($itemsStmt->fetchAll() as $item) {
            updateInventory(
                $pdo,
                (int)$item['product_id'],
                'in',
                (int)$item['quantity'],
                'order_cancel',
                $orderId,
                "Stock returned from cancelled order {$order['order_number']}",
                (int)$_SESSION['user_id']
            );
        }
    }

    logActivity($pdo, (int)$_SESSION['user_id'], 'update_order_status', "Order {$order['order_number']} status changed from {$oldStatus} to {$newStatus}");

    if (!empty($order['user_id'])) {
        $label = ucwords(str_replace('_', ' ', $newStatus));
        sendNotification(
            $pdo,
            (int)$order['user_id'],
            'Order Status Updated',
            "Your order {$order['order_number']} is now {$label}.",
            $newStatus === 'cancelled' ? 'warning' : 'info'
        );
    }

    sendOrderStatusEmail($pdo, $orderId, $newStatus);

    flash("Order status updated to " . ucwords(str_replace('_', ' ', $newStatus)) . ".", 'success');
} catch (PDOException $e) {
    flash('Error updating order status: ' . safeErrorMessage($e), 'error');
}

redirect(SITE_URL . '/admin/orders/view.php?id=' . $orderId);
