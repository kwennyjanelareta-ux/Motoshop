<?php
require_once '../../config/config.php';
requireRole(['admin']);

$settings = getSettings($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        flash('Invalid CSRF token.', 'error');
        redirect(SITE_URL . '/admin/settings/index.php');
    }

    // Handle Test SMTP Email
    if (($_POST['form_action'] ?? '') === 'test_smtp') {
        $testTo = trim($_POST['test_email'] ?? '');
        $errMsg = null;
        $ok = sendSmtpEmail(
            $pdo,
            $testTo,
            'Test Recipient',
            'MotoShop SMTP Test Email',
            buildEmailTemplate($pdo, 'SMTP Test', '<p>This is a test email from <strong>' . htmlspecialchars(SITE_NAME, ENT_QUOTES, 'UTF-8') . '</strong>. Your SMTP configuration is working!</p>'),
            $errMsg
        );
        if ($ok) {
            flash('Test email sent successfully to ' . $testTo . '!', 'success');
        } else {
            flash('Test email failed: ' . ($errMsg ?? 'Unknown error'), 'error');
        }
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
        'smtp_enabled'    => isset($_POST['smtp_enabled']) ? '1' : '0',
        'smtp_host'       => trim($_POST['smtp_host'] ?? ''),
        'smtp_port'       => (string)(int)($_POST['smtp_port'] ?? 587),
        'smtp_encryption' => in_array($_POST['smtp_encryption'] ?? 'tls', ['tls', 'ssl', 'none'], true) ? $_POST['smtp_encryption'] : 'tls',
        'smtp_username'   => trim($_POST['smtp_username'] ?? ''),
        'smtp_from_email' => trim($_POST['smtp_from_email'] ?? ''),
        'smtp_from_name'  => trim($_POST['smtp_from_name'] ?? ''),
    ];
    if (($_POST['smtp_password'] ?? '') !== '') {
        $fields['smtp_password'] = $_POST['smtp_password'];
    }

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
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="smtp-tab" data-bs-toggle="tab" data-bs-target="#smtpPane" type="button" role="tab">
                    <i class="fas fa-envelope me-1"></i> SMTP Email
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

                <!-- SMTP Email Tab -->
                <div class="tab-pane fade" id="smtpPane" role="tabpanel">
                    <div class="alert alert-info small">
                        <i class="fas fa-info-circle me-1"></i>
                        <strong>Gmail Tip:</strong> Use Host <code>smtp.gmail.com</code>, Port <code>587</code>, Encryption <code>TLS</code>, and a Google <strong>App Password</strong> (not your regular Gmail password).
                    </div>
                    <div class="row g-3">
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="smtp_enabled" id="smtpEnabled" value="1"
                                       <?= ($settings['smtp_enabled'] ?? '0') === '1' ? 'checked' : '' ?>>
                                <label class="form-check-label fw-semibold" for="smtpEnabled">Enable SMTP Email Notifications (Order Placed &amp; Status Updates)</label>
                            </div>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label fw-semibold">SMTP Host</label>
                            <input type="text" name="smtp_host" class="form-control" placeholder="smtp.gmail.com" value="<?= sanitize($settings['smtp_host'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">SMTP Port</label>
                            <input type="number" name="smtp_port" class="form-control" placeholder="587" value="<?= sanitize($settings['smtp_port'] ?? '587') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Encryption</label>
                            <?php $enc = $settings['smtp_encryption'] ?? 'tls'; ?>
                            <select name="smtp_encryption" class="form-select">
                                <option value="tls" <?= $enc === 'tls' ? 'selected' : '' ?>>TLS (STARTTLS - Port 587)</option>
                                <option value="ssl" <?= $enc === 'ssl' ? 'selected' : '' ?>>SSL (Port 465)</option>
                                <option value="none" <?= $enc === 'none' ? 'selected' : '' ?>>None (Port 25)</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">SMTP Username / Email</label>
                            <input type="text" name="smtp_username" class="form-control" placeholder="yourshop@gmail.com" value="<?= sanitize($settings['smtp_username'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">SMTP Password / App Password <small class="text-muted">(leave blank to keep current)</small></label>
                            <input type="password" name="smtp_password" class="form-control" placeholder="<?= !empty($settings['smtp_password']) ? '••••••••••••' : 'Enter SMTP password' ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">From Email</label>
                            <input type="email" name="smtp_from_email" class="form-control" placeholder="yourshop@gmail.com" value="<?= sanitize($settings['smtp_from_email'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">From Name</label>
                            <input type="text" name="smtp_from_name" class="form-control" placeholder="Moto Parts Shop" value="<?= sanitize($settings['smtp_from_name'] ?? 'Moto Parts Shop') ?>">
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-4">
                <button type="submit" class="btn btn-danger"><i class="fas fa-save me-1"></i> Save Settings</button>
            </div>
        </form>

        <hr class="my-4">
        <form method="POST" class="row g-2 align-items-end">
            <?php csrfField(); ?>
            <input type="hidden" name="form_action" value="test_smtp">
            <div class="col-md-5">
                <label class="form-label fw-semibold small">Send Test Email (Save SMTP settings first)</label>
                <input type="email" name="test_email" class="form-control form-control-sm" placeholder="recipient@example.com" required>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-dark btn-sm"><i class="fas fa-paper-plane me-1"></i> Send Test Email</button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
