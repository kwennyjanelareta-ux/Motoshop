<?php
require_once '../../config/config.php';
requireRole(['admin']);

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    flash('Invalid brand ID.', 'error');
    redirect(SITE_URL . '/admin/brands/index.php');
}

$stmt = $pdo->prepare("SELECT * FROM brands WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $id]);
$brand = $stmt->fetch();

if (!$brand) {
    flash('Brand not found.', 'error');
    redirect(SITE_URL . '/admin/brands/index.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        flash('Invalid CSRF token.', 'error');
        redirect(SITE_URL . '/admin/brands/edit.php?id=' . $id);
    }

    $name        = trim($_POST['name'] ?? '');
    $slug        = trim($_POST['slug'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $status      = in_array($_POST['status'] ?? '', ['active', 'inactive'], true) ? $_POST['status'] : 'active';

    if ($name === '') $errors[] = 'Brand name is required.';
    $slug = $slug !== '' ? slugify($slug) : slugify($name);
    if ($slug === '') $errors[] = 'Valid slug is required.';

    if (empty($errors)) {
        $chk = $pdo->prepare("SELECT COUNT(*) FROM brands WHERE slug = :slug AND id != :id");
        $chk->execute([':slug' => $slug, ':id' => $id]);
        if ((int)$chk->fetchColumn() > 0) {
            $errors[] = 'A brand with this slug already exists.';
        }
    }

    $newLogo     = $brand['logo'];
    $uploadedNew = false;
    if (!empty($_FILES['logo']['name'])) {
        $upload = uploadImage($_FILES['logo'], 'brands');
        if (!$upload['success']) {
            $errors[] = $upload['error'];
        } else {
            $newLogo     = $upload['filename'];
            $uploadedNew = true;
        }
    }

    if (empty($errors)) {
        try {
            $upd = $pdo->prepare("
                UPDATE brands
                SET name = :name, slug = :slug, description = :desc, logo = :logo, status = :status
                WHERE id = :id
            ");
            $upd->execute([
                ':name'   => $name,
                ':slug'   => $slug,
                ':desc'   => $description,
                ':logo'   => $newLogo,
                ':status' => $status,
                ':id'     => $id,
            ]);

            if ($uploadedNew && !empty($brand['logo'])) {
                deleteImage(UPLOAD_PATH . 'brands/' . $brand['logo']);
            }

            logActivity($pdo, (int)$_SESSION['user_id'], 'edit_brand', "Updated brand #{$id} ({$name})");
            flash('Brand updated successfully!', 'success');
            redirect(SITE_URL . '/admin/brands/index.php');
        } catch (PDOException $e) {
            if ($uploadedNew) deleteImage(UPLOAD_PATH . 'brands/' . $newLogo);
            $errors[] = 'Database error: ' . safeErrorMessage($e);
        }
    }
}

$pageTitle      = 'Edit Brand';
$pageIcon       = 'fas fa-edit';
$pageBreadcrumb = ['Brands' => SITE_URL . '/admin/brands/index.php', 'Edit Brand' => null];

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
                    <input type="text" name="name" class="form-control" required value="<?= sanitize($_POST['name'] ?? $brand['name']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Slug</label>
                    <input type="text" name="slug" class="form-control" value="<?= sanitize($_POST['slug'] ?? $brand['slug']) ?>">
                </div>
                <div class="col-12">
                    <label class="form-label fw-semibold">Description</label>
                    <textarea name="description" rows="3" class="form-control"><?= sanitize($_POST['description'] ?? ($brand['description'] ?? '')) ?></textarea>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Status</label>
                    <?php $selStatus = $_POST['status'] ?? $brand['status']; ?>
                    <select name="status" class="form-select">
                        <option value="active" <?= $selStatus === 'active' ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= $selStatus === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Brand Logo</label>
                    <input type="file" name="logo" class="form-control" accept="image/*">
                    <?php if (!empty($brand['logo'])): ?>
                        <div class="mt-2">
                            <img src="<?= UPLOAD_URL . 'brands/' . urlencode($brand['logo']) ?>" alt="" class="img-thumbnail" style="max-height:100px;">
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-danger"><i class="fas fa-save me-1"></i> Update Brand</button>
                <a href="<?= SITE_URL ?>/admin/brands/index.php" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
