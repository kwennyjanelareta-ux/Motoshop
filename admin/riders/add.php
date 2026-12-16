<?php
require_once '../../config/config.php';
requireRole(['admin']);

$pageTitle      = 'Add Rider';
$pageIcon       = 'fas fa-motorcycle';
$pageBreadcrumb = ['Riders' => SITE_URL . '/admin/riders/index.php', 'Add' => null];

$errors = [];
$form = ['name' => '', 'email' => '', 'phone' => '', 'status' => 'active'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid security token.';
    }
    $form['name']   = trim($_POST['name'] ?? '');
    $form['email']  = strtolower(trim($_POST['email'] ?? ''));
    $form['phone']  = trim($_POST['phone'] ?? '');
    $form['status'] = in_array($_POST['status'] ?? 'active', ['active', 'inactive'], true) ? $_POST['status'] : 'active';
    $password       = $_POST['password'] ?? '';

    if ($form['name'] === '') $errors[] = 'Name is required.';
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid email is required.';
    if (strlen($password) < 6) $errors[] = 'Password must be at least 6 characters.';

    if (empty($errors)) {
        $chk = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $chk->execute([$form['email']]);
        if ($chk->fetchColumn()) {
            $errors[] = 'Email already exists.';
        }
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare("INSERT INTO users (name, email, phone, password, role, status, created_at, updated_at) VALUES (?, ?, ?, ?, 'rider', ?, NOW(), NOW())");
        $stmt->execute([$form['name'], $form['email'], $form['phone'], password_hash($password, PASSWORD_DEFAULT), $form['status']]);
        logActivity($pdo, (int)$_SESSION['user_id'], 'add_rider', 'Added rider: ' . $form['email']);
        flash('Rider account created successfully.', 'success');
        redirect(SITE_URL . '/admin/riders/index.php');
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="card border-0 shadow-sm" style="max-width: 600px;">
    <div class="card-body">
        <?php if ($errors): ?>
            <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e) echo '<li>' . sanitize($e) . '</li>'; ?></ul></div>
        <?php endif; ?>
        <form method="POST">
            <?php csrfField(); ?>
            <div class="mb-3">
                <label class="form-label fw-semibold">Full Name</label>
                <input type="text" name="name" class="form-control" value="<?= sanitize($form['name']) ?>" required>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Email</label>
                <input type="email" name="email" class="form-control" value="<?= sanitize($form['email']) ?>" required>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Phone</label>
                <input type="text" name="phone" class="form-control" value="<?= sanitize($form['phone']) ?>">
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Password</label>
                <input type="password" name="password" class="form-control" required>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Status</label>
                <select name="status" class="form-select">
                    <option value="active" <?= $form['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= $form['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn btn-danger"><i class="fas fa-save me-1"></i>Save Rider</button>
            <a href="<?= SITE_URL ?>/admin/riders/index.php" class="btn btn-outline-secondary">Cancel</a>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
