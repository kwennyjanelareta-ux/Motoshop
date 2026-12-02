<?php
require_once '../../config/config.php';
requireRole(['admin']);

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    flash('Invalid category ID.', 'error');
    redirect(SITE_URL . '/admin/categories/index.php');
}

$stmt = $pdo->prepare("SELECT * FROM categories WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $id]);
$category = $stmt->fetch();

if (!$category) {
    flash('Category not found.', 'error');
    redirect(SITE_URL . '/admin/categories/index.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        flash('Invalid CSRF token.', 'error');
        redirect(SITE_URL . '/admin/categories/edit.php?id=' . $id);
    }

    $name        = trim($_POST['name'] ?? '');
    $slug        = trim($_POST['slug'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $status      = in_array($_POST['status'] ?? '', ['active', 'inactive'], true) ? $_POST['status'] : 'active';

    if ($name === '') $errors[] = 'Category name is required.';
    $slug = $slug !== '' ? slugify($slug) : slugify($name);
    if ($slug === '') $errors[] = 'Valid slug is required.';

    if (empty($errors)) {
        $chk = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE slug = :slug AND id != :id");
        $chk->execute([':slug' => $slug, ':id' => $id]);
        if ((int)$chk->fetchColumn() > 0) {
            $errors[] = 'A category with this slug already exists.';
        }
    }

    $newImage    = $category['image'];
    $uploadedNew = false;
    if (!empty($_FILES['image']['name'])) {
        $upload = uploadImage($_FILES['image'], 'categories');
        if (!$upload['success']) {
            $errors[] = $upload['error'];
        } else {
            $newImage    = $upload['filename'];
            $uploadedNew = true;
        }
    }

    if (empty($errors)) {
        try {
            $upd = $pdo->prepare("
                UPDATE categories
                SET name = :name, slug = :slug, description = :desc, image = :image, status = :status
                WHERE id = :id
            ");
            $upd->execute([
                ':name'   => $name,
                ':slug'   => $slug,
                ':desc'   => $description,
                ':image'  => $newImage,
                ':status' => $status,
                ':id'     => $id,
            ]);

            if ($uploadedNew && !empty($category['image'])) {
                deleteImage(UPLOAD_PATH . 'categories/' . $category['image']);
            }

            logActivity($pdo, (int)$_SESSION['user_id'], 'edit_category', "Updated category #{$id} ({$name})");
            flash('Category updated successfully!', 'success');
            redirect(SITE_URL . '/admin/categories/index.php');
        } catch (PDOException $e) {
            if ($uploadedNew) deleteImage(UPLOAD_PATH . 'categories/' . $newImage);
            $errors[] = 'Database error: ' . safeErrorMessage($e);
        }
    }
}

$pageTitle      = 'Edit Category';
$pageIcon       = 'fas fa-edit';
$pageBreadcrumb = ['Categories' => SITE_URL . '/admin/categories/index.php', 'Edit Category' => null];

require_once __DIR__ . '/../includes/header.php';
?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= sanitize($e) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
            <?php csrfField(); ?>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Category Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" required value="<?= sanitize($_POST['name'] ?? $category['name']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Slug</label>
                    <input type="text" name="slug" class="form-control" value="<?= sanitize($_POST['slug'] ?? $category['slug']) ?>">
                </div>
                <div class="col-12">
                    <label class="form-label fw-semibold">Description</label>
                    <textarea name="description" rows="3" class="form-control"><?= sanitize($_POST['description'] ?? ($category['description'] ?? '')) ?></textarea>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Status</label>
                    <?php $selStatus = $_POST['status'] ?? $category['status']; ?>
                    <select name="status" class="form-select">
                        <option value="active" <?= $selStatus === 'active' ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= $selStatus === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Category Image</label>
                    <input type="file" name="image" class="form-control" accept="image/*">
                    <?php if (!empty($category['image'])): ?>
                        <div class="mt-2">
                            <img src="<?= UPLOAD_URL . 'categories/' . urlencode($category['image']) ?>" alt="" class="img-thumbnail" style="max-height:100px;">
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-danger"><i class="fas fa-save me-1"></i> Update Category</button>
                <a href="<?= SITE_URL ?>/admin/categories/index.php" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
