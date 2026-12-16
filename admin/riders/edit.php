<?php
require_once '../../config/config.php';
requireRole(['admin']);

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'rider' LIMIT 1");
$stmt->execute([$id]);
$rider = $stmt->fetch();

if (!$rider) {
    flash('Rider not found.', 'error');
    redirect(SITE_URL . '/admin/riders/index.php');
}

$pageTitle      = 'Edit Rider';
$pageIcon       = 'fas fa-motorcycle';
$pageBreadcrumb = ['Riders' => SITE_URL . '/admin/riders/index.php', 'Edit' => null];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid security token.';
    }
    $name     = trim($_POST['name'] ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $phone    = trim($_POST['phone'] ?? '');
    $status   = in_array($_POST['status'] ?? 'active', ['active', 'inactive'], true) ? $_POST['status'] : 'active';
    $password = $_POST['password'] ?? '';

    if ($name === '') $errors[] = 'Name is required.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid email is required.';

    if (empty($errors)) {
        $chk = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $chk->execute([$email, $id]);
        if ($chk->fetchColumn()) $errors[] = 'Email already in use.';
    }

    if (empty($errors)) {
        if ($password !== '') {
            $upd = $pdo->prepare("UPDATE users SET name=?, email=?, phone=?, status=?, password=?, updated_at=NOW() WHERE id=?");
            $upd->execute([$name, $email, $phone, $status, password_hash($password, PASSWORD_DEFAULT), $id]);
        } else {
            $upd = $pdo->prepare("UPDATE users SET name=?, email=?, phone=?, status=?, updated_at=NOW() WHERE id=?");
            $upd->execute([$name, $email, $phone, $status, $id]);
        }
        logActivity($pdo, (int)$_SESSION['user_id'], 'edit_rider', 'Updated rider #' . $id);
        flash('Rider updated successfully.', 'success');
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
                <input type="text" name="name" class="form-control" value="<?= sanitize($rider['name']) ?>" required>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Email</label>
                <input type="email" name="email" class="form-control" value="<?= sanitize($rider['email']) ?>" required>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Phone</label>
                <input type="text" name="phone" class="form-control" value="<?= sanitize($rider['phone'] ?? '') ?>">
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">New Password <small class="text-muted">(leave blank to keep current)</small></label>
                <input type="password" name="password" class="form-control">
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Status</label>
                <select name="status" class="form-select">
                    <option value="active" <?= $rider['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= $rider['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn btn-danger"><i class="fas fa-save me-1"></i>Update Rider</button>
            <a href="<?= SITE_URL ?>/admin/riders/index.php" class="btn btn-outline-secondary">Cancel</a>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
