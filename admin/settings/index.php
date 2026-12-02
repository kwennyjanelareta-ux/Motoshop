<?php
require_once '../../config/config.php';
requireRole(['admin']);

$settings = getSettings($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        flash('Invalid CSRF token.', 'error');
        redirect(SITE_URL . '/admin/settings/index.php');
    }

    $fields = [
        'shop_name'       => trim($_POST['shop_name'] ?? ''),
        'shop_tagline'    => trim($_POST['shop_tagline'] ?? ''),
        'shop_email'      => trim($_POST['shop_email'] ?? ''),
        'shop_phone'      => trim($_POST['shop_phone'] ?? ''),
        'shop_address'    => trim($_POST['shop_address'] ?? ''),
        'gcash_name'      => trim($_POST['gcash_name'] ?? ''),
        'gcash_number'    => trim($_POST['gcash_number'] ?? ''),
        'cod_enabled'     => isset($_POST['cod_enabled']) ? '1' : '0',
        'shipping_fee'    => (string)(float)($_POST['shipping_fee'] ?? 0),
        'currency_symbol' => trim($_POST['currency_symbol'] ?? '₱'),
    ];

    // Handle GCash QR upload
    if (!empty($_FILES['gcash_qr']['name'])) {
        $upload = uploadImage($_FILES['gcash_qr'], 'payments');
        if (!$upload['success']) {
            flash('QR Upload failed: ' . $upload['error'], 'error');
            redirect(SITE_URL . '/admin/settings/index.php');
        }
        if (!empty($settings['gcash_qr'])) {
            deleteImage(UPLOAD_PATH . 'payments/' . $settings['gcash_qr']);
        }
        $fields['gcash_qr'] = $upload['filename'];
    }

    try {
        $stmt = $pdo->prepare("
            INSERT INTO settings (`key`, `value`)
            VALUES (:k, :v)
            ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), updated_at = NOW()
        ");
        foreach ($fields as $k => $v) {
            $stmt->execute([':k' => $k, ':v' => $v]);
        }

        logActivity($pdo, (int)$_SESSION['user_id'], 'update_settings', 'Updated store and payment settings');
        flash('Settings saved successfully!', 'success');
    } catch (PDOException $e) {
        flash('Error saving settings: ' . safeErrorMessage($e), 'error');
    }

    redirect(SITE_URL . '/admin/settings/index.php');
}

$pageTitle      = 'Settings';
$pageIcon       = 'fas fa-cog';
$pageBreadcrumb = ['Settings' => null];

require_once __DIR__ . '/../includes/header.php';
?>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white">
        <ul class="nav nav-tabs card-header-tabs" id="settingsTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="shop-tab" data-bs-toggle="tab" data-bs-target="#shopPane" type="button" role="tab">
                    <i class="fas fa-store me-1"></i> Shop Info
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="payment-tab" data-bs-toggle="tab" data-bs-target="#paymentPane" type="button" role="tab">
                    <i class="fas fa-credit-card me-1"></i> Payment &amp; Shipping
                </button>
            </li>
        </ul>
    </div>
    <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
            <?php csrfField(); ?>
            <div class="tab-content" id="settingsTabsContent">
                <!-- Shop Info Tab -->
                <div class="tab-pane fade show active" id="shopPane" role="tabpanel">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Shop Name</label>
                            <input type="text" name="shop_name" class="form-control" value="<?= sanitize($settings['shop_name'] ?? 'Moto Parts Shop') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Shop Tagline</label>
                            <input type="text" name="shop_tagline" class="form-control" value="<?= sanitize($settings['shop_tagline'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Shop Email</label>
                            <input type="email" name="shop_email" class="form-control" value="<?= sanitize($settings['shop_email'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Shop Phone</label>
                            <input type="text" name="shop_phone" class="form-control" value="<?= sanitize($settings['shop_phone'] ?? '') ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Shop Address</label>
                            <textarea name="shop_address" rows="2" class="form-control"><?= sanitize($settings['shop_address'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>

                <!-- Payment Tab -->
                <div class="tab-pane fade" id="paymentPane" role="tabpanel">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">GCash Account Name</label>
                            <input type="text" name="gcash_name" class="form-control" value="<?= sanitize($settings['gcash_name'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">GCash Number</label>
                            <input type="text" name="gcash_number" class="form-control" value="<?= sanitize($settings['gcash_number'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">GCash QR Code Image</label>
                            <input type="file" name="gcash_qr" class="form-control" accept="image/*">
                            <?php if (!empty($settings['gcash_qr'])): ?>
                                <div class="mt-2">
                                    <img src="<?= UPLOAD_URL . 'payments/' . urlencode($settings['gcash_qr']) ?>" alt="GCash QR" class="img-thumbnail" style="max-height:140px;">
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Shipping Fee</label>
                            <input type="number" step="0.01" min="0" name="shipping_fee" class="form-control" value="<?= sanitize($settings['shipping_fee'] ?? '150.00') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Currency Symbol</label>
                            <input type="text" name="currency_symbol" class="form-control" value="<?= sanitize($settings['currency_symbol'] ?? '₱') ?>">
                        </div>
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="cod_enabled" id="codEnabled" value="1"
                                       <?= ($settings['cod_enabled'] ?? '1') === '1' ? 'checked' : '' ?>>
                                <label class="form-check-label fw-semibold" for="codEnabled">Enable Cash on Delivery (COD)</label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-4">
                <button type="submit" class="btn btn-danger"><i class="fas fa-save me-1"></i> Save Settings</button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
