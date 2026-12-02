<?php
require_once '../../config/config.php';
requireRole(['admin']);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        flash('Invalid CSRF token.', 'error');
        redirect(SITE_URL . '/admin/brands/add.php');
    }

    $name        = trim($_POST['name'] ?? '');
    $slug        = trim($_POST['slug'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $status      = in_array($_POST['status'] ?? '', ['active', 'inactive'], true) ? $_POST['status'] : 'active';

    if ($name === '') $errors[] = 'Brand name is required.';
    $slug = $slug !== '' ? slugify($slug) : slugify($name);
    if ($slug === '') $errors[] = 'Valid slug is required.';

    if (empty($errors)) {
        $chk = $pdo->prepare("SELECT COUNT(*) FROM brands WHERE slug = :slug");
        $chk->execute([':slug' => $slug]);
        if ((int)$chk->fetchColumn() > 0) {
            $errors[] = 'A brand with this slug already exists.';
        }
    }

    $logoFilename = null;
    if (!empty($_FILES['logo']['name'])) {
        $upload = uploadImage($_FILES['logo'], 'brands');
        if (!$upload['success']) {
            $errors[] = $upload['error'];
        } else {
            $logoFilename = $upload['filename'];
        }
    }

    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO brands (name, slug, description, logo, status, created_at)
                VALUES (:name, :slug, :desc, :logo, :status, NOW())
            ");
            $stmt->execute([
                ':name'   => $name,
                ':slug'   => $slug,
                ':desc'   => $description,
                ':logo'   => $logoFilename,
                ':status' => $status,
            ]);

            logActivity($pdo, (int)$_SESSION['user_id'], 'add_brand', "Added brand '{$name}'");
            flash('Brand added successfully!', 'success');
            redirect(SITE_URL . '/admin/brands/index.php');
        } catch (PDOException $e) {
            if ($logoFilename) deleteImage(UPLOAD_PATH . 'brands/' . $logoFilename);
            $errors[] = 'Database error: ' . safeErrorMessage($e);
        }
    }
}

$pageTitle      = 'Add Brand';
$pageIcon       = 'fas fa-plus-circle';
$pageBreadcrumb = ['Brands' => SITE_URL . '/admin/brands/index.php', 'Add Brand' => null];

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
                    <label class="form-label fw-semibold">Brand Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" id="brandName" class="form-control" required value="<?= sanitize($_POST['name'] ?? '') ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Slug</label>
                    <input type="text" name="slug" id="brandSlug" class="form-control" value="<?= sanitize($_POST['slug'] ?? '') ?>" placeholder="auto-generated">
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
                    <label class="form-label fw-semibold">Brand Logo</label>
                    <input type="file" name="logo" class="form-control" accept="image/*">
                </div>
            </div>
            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-danger"><i class="fas fa-save me-1"></i> Save Brand</button>
                <a href="<?= SITE_URL ?>/admin/brands/index.php" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

<?php
$extraScripts = <<<HTML
<script>
document.getElementById('brandName').addEventListener('input', function () {
    document.getElementById('brandSlug').value = this.value.toLowerCase().trim()
        .replace(/[^a-z0-9-]+/g, '-')
        .replace(/-+/g, '-')
        .replace(/^-|-$/g, '');
});
</script>
HTML;
require_once __DIR__ . '/../includes/footer.php';
?>
