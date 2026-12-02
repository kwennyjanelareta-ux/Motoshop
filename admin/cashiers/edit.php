<?php
require_once '../../config/config.php';
requireRole(['admin']);

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    flash('Invalid cashier ID.', 'error');
    redirect(SITE_URL . '/admin/cashiers/index.php');
}

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id AND role = 'cashier' LIMIT 1");
$stmt->execute([':id' => $id]);
$cashier = $stmt->fetch();

if (!$cashier) {
    flash('Cashier not found.', 'error');
    redirect(SITE_URL . '/admin/cashiers/index.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        flash('Invalid CSRF token.', 'error');
        redirect(SITE_URL . '/admin/cashiers/edit.php?id=' . $id);
    }

    $name     = trim($_POST['name'] ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $phone    = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $status   = in_array($_POST['status'] ?? '', ['active', 'inactive'], true) ? $_POST['status'] : 'active';

    if ($name === '') $errors[] = 'Name is required.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid email address is required.';
    if ($password !== '' && strlen($password) < 6) $errors[] = 'New password must be at least 6 characters.';

    if (empty($errors)) {
        $chk = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = :email AND id != :id");
        $chk->execute([':email' => $email, ':id' => $id]);
        if ((int)$chk->fetchColumn() > 0) {
            $errors[] = 'Email address is already in use.';
        }
    }

    if (empty($errors)) {
        try {
            if ($password !== '') {
                $upd = $pdo->prepare("
                    UPDATE users SET name = :name, email = :email, phone = :phone, password = :pass, status = :status, updated_at = NOW()
                    WHERE id = :id AND role = 'cashier'
                ");
                $upd->execute([
                    ':name'   => $name,
                    ':email'  => $email,
                    ':phone'  => $phone,
                    ':pass'   => password_hash($password, PASSWORD_DEFAULT),
                    ':status' => $status,
                    ':id'     => $id,
                ]);
            } else {
                $upd = $pdo->prepare("
                    UPDATE users SET name = :name, email = :email, phone = :phone, status = :status, updated_at = NOW()
                    WHERE id = :id AND role = 'cashier'
                ");
                $upd->execute([
                    ':name'   => $name,
                    ':email'  => $email,
                    ':phone'  => $phone,
                    ':status' => $status,
                    ':id'     => $id,
                ]);
            }

            logActivity($pdo, (int)$_SESSION['user_id'], 'edit_cashier', "Updated cashier #{$id} ({$name})");
            flash('Cashier updated successfully!', 'success');
            redirect(SITE_URL . '/admin/cashiers/index.php');
        } catch (PDOException $e) {
            $errors[] = 'Database error: ' . safeErrorMessage($e);
        }
    }
}

$pageTitle      = 'Edit Cashier';
$pageIcon       = 'fas fa-user-edit';
$pageBreadcrumb = ['Cashiers' => SITE_URL . '/admin/cashiers/index.php', 'Edit Cashier' => null];

require_once __DIR__ . '/../includes/header.php';
?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= sanitize($e) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <form method="POST">
            <?php csrfField(); ?>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Full Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" required value="<?= sanitize($_POST['name'] ?? $cashier['name']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Email Address <span class="text-danger">*</span></label>
                    <input type="email" name="email" class="form-control" required value="<?= sanitize($_POST['email'] ?? $cashier['email']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Phone</label>
                    <input type="text" name="phone" class="form-control" value="<?= sanitize($_POST['phone'] ?? ($cashier['phone'] ?? '')) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">New Password <small class="text-muted">(leave blank to keep)</small></label>
                    <input type="password" name="password" class="form-control" minlength="6">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Status</label>
                    <?php $selStatus = $_POST['status'] ?? $cashier['status']; ?>
                    <select name="status" class="form-select">
                        <option value="active" <?= $selStatus === 'active' ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= $selStatus === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>
            </div>
            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-danger"><i class="fas fa-save me-1"></i> Update Cashier</button>
                <a href="<?= SITE_URL ?>/admin/cashiers/index.php" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
