<?php
require_once '../../config/config.php';
requireRole(['admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(SITE_URL . '/admin/categories/index.php');
}

if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
    flash('Invalid CSRF token.', 'error');
    redirect(SITE_URL . '/admin/categories/index.php');
}

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    flash('Invalid category ID.', 'error');
    redirect(SITE_URL . '/admin/categories/index.php');
}

try {
    $stmt = $pdo->prepare("SELECT * FROM categories WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    $category = $stmt->fetch();

    if (!$category) {
        flash('Category not found.', 'error');
        redirect(SITE_URL . '/admin/categories/index.php');
    }

    $prodChk = $pdo->prepare("SELECT COUNT(*) FROM products WHERE category_id = :id AND status != 'deleted'");
    $prodChk->execute([':id' => $id]);
    if ((int)$prodChk->fetchColumn() > 0) {
        flash("Cannot delete category '{$category['name']}' because products are assigned to it.", 'error');
        redirect(SITE_URL . '/admin/categories/index.php');
    }

    $pdo->prepare("DELETE FROM categories WHERE id = :id")->execute([':id' => $id]);
    if (!empty($category['image'])) {
        deleteImage(UPLOAD_PATH . 'categories/' . $category['image']);
    }

    logActivity($pdo, (int)$_SESSION['user_id'], 'delete_category', "Deleted category #{$id} ({$category['name']})");
    flash("Category '{$category['name']}' deleted.", 'success');
} catch (PDOException $e) {
    flash('Error deleting category: ' . safeErrorMessage($e), 'error');
}

redirect(SITE_URL . '/admin/categories/index.php');
