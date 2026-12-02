<?php
require_once '../../config/config.php';
requireRole(['admin']);

$errors     = [];
$categories = [];
$brands     = [];

try {
    $categories = $pdo->query("SELECT id, name FROM categories WHERE status = 'active' ORDER BY name ASC")->fetchAll();
    $brands     = $pdo->query("SELECT id, name FROM brands WHERE status = 'active' ORDER BY name ASC")->fetchAll();
} catch (PDOException $e) {
    flash('Error loading categories/brands: ' . safeErrorMessage($e), 'error');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        flash('Invalid CSRF token.', 'error');
        redirect(SITE_URL . '/admin/products/add.php');
    }

    $product_code = strtoupper(trim($_POST['product_code'] ?? ''));
    $name         = trim($_POST['name'] ?? '');
    $description  = trim($_POST['description'] ?? '');
    $category_id  = (int)($_POST['category_id'] ?? 0);
    $brand_id     = (int)($_POST['brand_id'] ?? 0);
    $price        = (float)($_POST['price'] ?? 0);
    $sale_price   = $_POST['sale_price'] !== '' ? (float)$_POST['sale_price'] : null;
    $stock        = (int)($_POST['stock'] ?? 0);
    $status       = in_array($_POST['status'] ?? '', ['active', 'inactive'], true) ? $_POST['status'] : 'active';
    $featured     = isset($_POST['featured']) ? 1 : 0;

    if ($product_code === '') $errors[] = 'Product code is required.';
    if ($name === '')         $errors[] = 'Product name is required.';
    if ($category_id <= 0)    $errors[] = 'Please select a category.';
    if ($brand_id <= 0)       $errors[] = 'Please select a brand.';
    if ($price <= 0)          $errors[] = 'Price must be greater than 0.';
    if ($stock < 0)           $errors[] = 'Stock cannot be negative.';

    // Check duplicate product_code
    if (empty($errors)) {
        $chk = $pdo->prepare("SELECT COUNT(*) FROM products WHERE product_code = :code");
        $chk->execute([':code' => $product_code]);
        if ((int)$chk->fetchColumn() > 0) {
            $errors[] = 'Product code already exists.';
        }
    }

    // Handle image upload
    $imageFilename = null;
    if (!empty($_FILES['image']['name'])) {
        $upload = uploadImage($_FILES['image'], 'products');
        if (!$upload['success']) {
            $errors[] = $upload['error'];
        } else {
            $imageFilename = $upload['filename'];
        }
    }

    if (empty($errors)) {
        $baseSlug = slugify($name);
        $slug     = $baseSlug;
        $counter  = 1;
        while (true) {
            $sChk = $pdo->prepare("SELECT COUNT(*) FROM products WHERE slug = :slug");
            $sChk->execute([':slug' => $slug]);
            if ((int)$sChk->fetchColumn() === 0) break;
            $slug = $baseSlug . '-' . $counter++;
        }

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO products (product_code, name, slug, description, category_id, brand_id, price, sale_price, stock, image, status, featured, created_at)
                VALUES (:code, :name, :slug, :desc, :cat, :brand, :price, :sale_price, :stock, :image, :status, :featured, NOW())
            ");
            $stmt->execute([
                ':code'       => $product_code,
                ':name'       => $name,
                ':slug'       => $slug,
                ':desc'       => $description,
                ':cat'        => $category_id,
                ':brand'      => $brand_id,
                ':price'      => $price,
                ':sale_price' => $sale_price,
                ':stock'      => $stock,
                ':image'      => $imageFilename,
                ':status'     => $status,
                ':featured'   => $featured,
            ]);
            $productId = (int)$pdo->lastInsertId();

            if ($stock > 0) {
                $logStmt = $pdo->prepare("
                    INSERT INTO inventory_logs (product_id, type, quantity, before_stock, after_stock, reference_type, reference_id, notes, created_by, created_at)
                    VALUES (:pid, 'in', :qty, 0, :after, 'initial', :rid, :notes, :uid, NOW())
                ");
                $logStmt->execute([
                    ':pid'   => $productId,
                    ':qty'   => $stock,
                    ':after' => $stock,
                    ':rid'   => $productId,
                    ':notes' => "Initial stock for {$product_code} - {$name}",
                    ':uid'   => (int)$_SESSION['user_id'],
                ]);
            }

            $pdo->commit();
            logActivity($pdo, (int)$_SESSION['user_id'], 'add_product', "Added product {$product_code} ({$name})");
            flash('Product added successfully!', 'success');
            redirect(SITE_URL . '/admin/products/index.php');
        } catch (PDOException $e) {
            $pdo->rollBack();
            if ($imageFilename) {
                deleteImage(UPLOAD_PATH . 'products/' . $imageFilename);
            }
            $errors[] = 'Database error: ' . safeErrorMessage($e);
        }
    }
}

$pageTitle      = 'Add Product';
$pageIcon       = 'fas fa-plus-circle';
$pageBreadcrumb = ['Products' => SITE_URL . '/admin/products/index.php', 'Add Product' => null];

require_once __DIR__ . '/../includes/header.php';
?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <ul class="mb-0">
            <?php foreach ($errors as $err): ?>
                <li><?= sanitize($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
            <?php csrfField(); ?>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Product Code <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input type="text" name="product_code" id="productCode" class="form-control" required
                               value="<?= sanitize($_POST['product_code'] ?? '') ?>" placeholder="PRD-XXXXXXXX">
                        <button type="button" id="generateCodeBtn" class="btn btn-outline-secondary">
                            <i class="fas fa-magic me-1"></i>Generate
                        </button>
                    </div>
                </div>
                <div class="col-md-8">
                    <label class="form-label fw-semibold">Product Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" required value="<?= sanitize($_POST['name'] ?? '') ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label fw-semibold">Category <span class="text-danger">*</span></label>
                    <select name="category_id" class="form-select" required>
                        <option value="">Select Category</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int)$cat['id'] ?>" <?= ((int)($_POST['category_id'] ?? 0) === (int)$cat['id']) ? 'selected' : '' ?>>
                                <?= sanitize($cat['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Brand <span class="text-danger">*</span></label>
                    <select name="brand_id" class="form-select" required>
                        <option value="">Select Brand</option>
                        <?php foreach ($brands as $br): ?>
                            <option value="<?= (int)$br['id'] ?>" <?= ((int)($_POST['brand_id'] ?? 0) === (int)$br['id']) ? 'selected' : '' ?>>
                                <?= sanitize($br['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold">Price (₱) <span class="text-danger">*</span></label>
                    <input type="number" name="price" step="0.01" min="0.01" class="form-control" required
                           value="<?= sanitize($_POST['price'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Sale Price (₱) <small class="text-muted">(Optional)</small></label>
                    <input type="number" name="sale_price" step="0.01" min="0" class="form-control"
                           value="<?= sanitize($_POST['sale_price'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Initial Stock <span class="text-danger">*</span></label>
                    <input type="number" name="stock" min="0" class="form-control" required
                           value="<?= sanitize($_POST['stock'] ?? '0') ?>">
                </div>

                <div class="col-12">
                    <label class="form-label fw-semibold">Description</label>
                    <textarea name="description" rows="4" class="form-control"><?= sanitize($_POST['description'] ?? '') ?></textarea>
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold">Status</label>
                    <select name="status" class="form-select">
                        <option value="active" <?= ($_POST['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= ($_POST['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>

                <div class="col-md-4 d-flex align-items-end pb-2">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="featured" id="featuredCheck" value="1"
                               <?= isset($_POST['featured']) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="featuredCheck">Featured Product</label>
                    </div>
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold">Main Product Image</label>
                    <input type="file" name="image" id="imageInput" class="form-control" accept="image/*">
                    <div class="mt-2">
                        <img id="imagePreview" src="#" alt="Preview" class="img-thumbnail d-none" style="max-height:140px;">
                    </div>
                </div>
            </div>

            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-danger"><i class="fas fa-save me-1"></i> Save Product</button>
                <a href="<?= SITE_URL ?>/admin/products/index.php" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

<?php
$getCodeUrl = SITE_URL . '/admin/products/get_code.php';
$extraScripts = <<<HTML
<script>
document.getElementById('generateCodeBtn').addEventListener('click', function () {
    fetch('{$getCodeUrl}')
        .then(res => res.json())
        .then(data => {
            if (data.code) {
                document.getElementById('productCode').value = data.code;
            }
        })
        .catch(err => console.error(err));
});

document.getElementById('imageInput').addEventListener('change', function (e) {
    const file = e.target.files[0];
    const preview = document.getElementById('imagePreview');
    if (file) {
        const reader = new FileReader();
        reader.onload = function (ev) {
            preview.src = ev.target.result;
            preview.classList.remove('d-none');
        };
        reader.readAsDataURL(file);
    } else {
        preview.classList.add('d-none');
    }
});
</script>
HTML;

require_once __DIR__ . '/../includes/footer.php';
?>
