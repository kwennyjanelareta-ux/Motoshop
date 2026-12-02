<?php
require_once '../../config/config.php';
requireRole(['admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(SITE_URL . '/admin/products/index.php');
}

if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
    flash('Invalid CSRF token.', 'error');
    redirect(SITE_URL . '/admin/products/index.php');
}

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    flash('Invalid product ID.', 'error');
    redirect(SITE_URL . '/admin/products/index.php');
}

try {
    $stmt = $pdo->prepare("SELECT id, name, product_code, image FROM products WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    $product = $stmt->fetch();

    if (!$product) {
        flash('Product not found.', 'error');
        redirect(SITE_URL . '/admin/products/index.php');
    }

    // Check if orders exist for this product
    $ordCheck = $pdo->prepare("SELECT COUNT(*) FROM order_items WHERE product_id = :id");
    $ordCheck->execute([':id' => $id]);
    $hasOrders = (int)$ordCheck->fetchColumn() > 0;

    if ($hasOrders) {
        $pdo->prepare("UPDATE products SET status = 'deleted', updated_at = NOW() WHERE id = :id")
            ->execute([':id' => $id]);
        flash("Product '{$product['name']}' has existing orders, so it was soft-deleted.", 'warning');
    } else {
        $pdo->prepare("DELETE FROM products WHERE id = :id")->execute([':id' => $id]);
        if (!empty($product['image'])) {
            deleteImage(UPLOAD_PATH . 'products/' . $product['image']);
        }
        flash("Product '{$product['name']}' deleted permanently.", 'success');
    }

    logActivity($pdo, (int)$_SESSION['user_id'], 'delete_product', "Deleted product #{$id} ({$product['product_code']})");
} catch (PDOException $e) {
    flash('Error deleting product: ' . safeErrorMessage($e), 'error');
}

redirect(SITE_URL . '/admin/products/index.php');
