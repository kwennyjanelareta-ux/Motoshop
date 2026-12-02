<?php
require_once '../../config/config.php';
requireRole(['admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(SITE_URL . '/admin/brands/index.php');
}

if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
    flash('Invalid CSRF token.', 'error');
    redirect(SITE_URL . '/admin/brands/index.php');
}

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    flash('Invalid brand ID.', 'error');
    redirect(SITE_URL . '/admin/brands/index.php');
}

try {
    $stmt = $pdo->prepare("SELECT * FROM brands WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    $brand = $stmt->fetch();

    if (!$brand) {
        flash('Brand not found.', 'error');
        redirect(SITE_URL . '/admin/brands/index.php');
    }

    $prodChk = $pdo->prepare("SELECT COUNT(*) FROM products WHERE brand_id = :id AND status != 'deleted'");
    $prodChk->execute([':id' => $id]);
    if ((int)$prodChk->fetchColumn() > 0) {
        flash("Cannot delete brand '{$brand['name']}' because products are assigned to it.", 'error');
        redirect(SITE_URL . '/admin/brands/index.php');
    }

    $pdo->prepare("DELETE FROM brands WHERE id = :id")->execute([':id' => $id]);
    if (!empty($brand['logo'])) {
        deleteImage(UPLOAD_PATH . 'brands/' . $brand['logo']);
    }

    logActivity($pdo, (int)$_SESSION['user_id'], 'delete_brand', "Deleted brand #{$id} ({$brand['name']})");
    flash("Brand '{$brand['name']}' deleted.", 'success');
} catch (PDOException $e) {
    flash('Error deleting brand: ' . safeErrorMessage($e), 'error');
}

redirect(SITE_URL . '/admin/brands/index.php');
