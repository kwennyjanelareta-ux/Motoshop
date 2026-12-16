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

$action = trim($_POST['bulk_action'] ?? '');
$ids    = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));

if (empty($ids) || !in_array($action, ['delete', 'activate', 'deactivate'], true)) {
    flash('Please select at least one product and a valid action.', 'warning');
    redirect(SITE_URL . '/admin/products/index.php');
}

try {
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    if ($action === 'activate' || $action === 'deactivate') {
        $newStatus = $action === 'activate' ? 'active' : 'inactive';
        $stmt = $pdo->prepare("UPDATE products SET status = ?, updated_at = NOW() WHERE id IN ($placeholders)");
        $stmt->execute(array_merge([$newStatus], $ids));
        logActivity($pdo, (int)$_SESSION['user_id'], 'bulk_' . $action . '_products', count($ids) . ' product(s) set to ' . $newStatus);
        flash(count($ids) . ' product(s) marked as ' . $newStatus . '.', 'success');
    } elseif ($action === 'delete') {
        $deletedCount = 0;
        $softCount    = 0;

        $selStmt = $pdo->prepare("SELECT id, name, image FROM products WHERE id IN ($placeholders)");
        $selStmt->execute($ids);
        $rows = $selStmt->fetchAll();

        $ordCheck = $pdo->prepare("SELECT COUNT(*) FROM order_items WHERE product_id = ?");
        $delStmt  = $pdo->prepare("DELETE FROM products WHERE id = ?");
        $softStmt = $pdo->prepare("UPDATE products SET status = 'inactive', updated_at = NOW() WHERE id = ?");

        foreach ($rows as $row) {
            $pid = (int)$row['id'];
            $ordCheck->execute([$pid]);
            if ((int)$ordCheck->fetchColumn() > 0) {
                $softStmt->execute([$pid]);
                $softCount++;
            } else {
                $delStmt->execute([$pid]);
                if (!empty($row['image'])) {
                    deleteImage(UPLOAD_PATH . 'products/' . $row['image']);
                }
                $deletedCount++;
            }
        }

        logActivity($pdo, (int)$_SESSION['user_id'], 'bulk_delete_products', "Bulk deleted {$deletedCount}, deactivated {$softCount} product(s)");
        $msg = "Deleted {$deletedCount} product(s).";
        if ($softCount > 0) {
            $msg .= " {$softCount} product(s) with existing orders were set to inactive.";
        }
        flash($msg, 'success');
    }
} catch (PDOException $e) {
    flash('Bulk action failed: ' . safeErrorMessage($e), 'error');
}

redirect(SITE_URL . '/admin/products/index.php');
