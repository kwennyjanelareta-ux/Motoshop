<?php
require_once '../../config/config.php';
requireRole(['admin']);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        flash('Invalid CSRF token.', 'error');
        redirect(SITE_URL . '/admin/categories/add.php');
    }

    $name        = trim($_POST['name'] ?? '');
    $slug        = trim($_POST['slug'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $status      = in_array($_POST['status'] ?? '', ['active', 'inactive'], true) ? $_POST['status'] : 'active';

    if ($name === '') {
        $errors[] = 'Category name is required.';
    }

    $slug = $slug !== '' ? slugify($slug) : slugify($name);
    if ($slug === '') {
        $errors[] = 'Valid slug is required.';
    }

    if (empty($errors)) {
        $chk = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE slug = :slug");
        $chk->execute([':slug' => $slug]);
        if ((int)$chk->fetchColumn() > 0) {
            $errors[] = 'A category with this slug already exists.';
        }
    }

    $imageFilename = null;
    if (!empty($_FILES['image']['name'])) {
        $upload = uploadImage($_FILES['image'], 'categories');
        if (!$upload['success']) {
            $errors[] = $upload['error'];
        } else {
            $imageFilename = $upload['filename'];
        }
    }

    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO categories (name, slug, description, image, status, created_at)
                VALUES (:name, :slug, :desc, :image, :status, NOW())
            ");
            $stmt->execute([
                ':name'   => $name,
                ':slug'   => $slug,
                ':desc'   => $description,
                ':image'  => $imageFilename,
                ':status' => $status,
            ]);

            logActivity($pdo, (int)$_SESSION['user_id'], 'add_category', "Added category '{$name}'");
            flash('Category added successfully!', 'success');
            redirect(SITE_URL . '/admin/categories/index.php');
        } catch (PDOException $e) {
            if ($imageFilename) deleteImage(UPLOAD_PATH . 'categories/' . $imageFilename);
            $errors[] = 'Database error: ' . safeErrorMessage($e);
        }
    }
}

$pageTitle      = 'Add Category';
$pageIcon       = 'fas fa-plus-circle';
$pageBreadcrumb = ['Categories' => SITE_URL . '/admin/categories/index.php', 'Add Category' => null];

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
                    <input type="text" name="name" id="catName" class="form-control" required value="<?= sanitize($_POST['name'] ?? '') ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Slug</label>
                    <input type="text" name="slug" id="catSlug" class="form-control" value="<?= sanitize($_POST['slug'] ?? '') ?>" placeholder="auto-generated">
                </div>
                <div class="col-12">
                    <label class="form-label fw-semibold">Description</label>
                    <textarea name="description" rows="3" class="form-control"><?= sanitize($_POST['description'] ?? '') ?></textarea>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Status</label>
                    <select name="status" class="form-select">
                        <option value="active" <?= ($_POST['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= ($_POST['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Category Image</label>
                    <input type="file" name="image" class="form-control" accept="image/*">
                </div>
            </div>
            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-danger"><i class="fas fa-save me-1"></i> Save Category</button>
                <a href="<?= SITE_URL ?>/admin/categories/index.php" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

<?php
$extraScripts = <<<HTML
<script>
document.getElementById('catName').addEventListener('input', function () {
    const slugField = document.getElementById('catSlug');
    slugField.value = this.value.toLowerCase().trim()
        .replace(/[^a-z0-9-]+/g, '-')
        .replace(/-+/g, '-')
        .replace(/^-|-$/g, '');
});
</script>
HTML;
require_once __DIR__ . '/../includes/footer.php';
?>
