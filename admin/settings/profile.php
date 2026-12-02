<?php
require_once '../../config/config.php';
requireRole([ROLE_ADMIN]);

$userId = (int)$_SESSION['user_id'];
$user   = getCurrentUser($pdo);
if (!$user) {
    logout();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        flash('Invalid security token. Please try again.', 'error');
        redirect(SITE_URL . '/admin/settings/profile.php');
    }

    if ($action === 'update_profile') {
        $name  = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $phone = trim($_POST['phone'] ?? '');

        if ($name === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('Please provide a valid name and email address.', 'error');
            redirect(SITE_URL . '/admin/settings/profile.php');
        }

        $chk = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
        $chk->execute([$email, $userId]);
        if ($chk->fetchColumn()) {
            flash('That email address is already in use by another account.', 'error');
            redirect(SITE_URL . '/admin/settings/profile.php');
        }

        $avatarFilename = $user['avatar'] ?? null;
        if (!empty($_FILES['avatar']['name'])) {
            $upload = uploadImage($_FILES['avatar'], 'avatars');
            if (!$upload['success']) {
                flash('Avatar upload failed: ' . $upload['error'], 'error');
                redirect(SITE_URL . '/admin/settings/profile.php');
            }
            if (!empty($avatarFilename)) {
                deleteImage(UPLOAD_PATH . 'avatars/' . $avatarFilename);
            }
            $avatarFilename = $upload['filename'];
        }

        $pdo->prepare(
            "UPDATE users
                SET name = :name, email = :email, phone = :phone, avatar = :avatar, updated_at = NOW()
              WHERE id = :id"
        )->execute([
            ':name'   => $name,
            ':email'  => $email,
            ':phone'  => $phone,
            ':avatar' => $avatarFilename,
            ':id'     => $userId,
        ]);

        $_SESSION['user_name']   = $name;
        $_SESSION['user_email']  = $email;
        $_SESSION['user_avatar'] = $avatarFilename ?? '';

        logActivity($pdo, $userId, 'update_profile', 'Updated admin profile');
        flash('Profile updated successfully!', 'success');
        redirect(SITE_URL . '/admin/settings/profile.php');
    }

    if ($action === 'change_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword     = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (!password_verify($currentPassword, $user['password'])) {
            flash('Current password is incorrect.', 'error');
            redirect(SITE_URL . '/admin/settings/profile.php');
        }
        if (strlen($newPassword) < 8) {
            flash('New password must be at least 8 characters long.', 'error');
            redirect(SITE_URL . '/admin/settings/profile.php');
        }
        if ($newPassword !== $confirmPassword) {
            flash('New password and confirmation do not match.', 'error');
            redirect(SITE_URL . '/admin/settings/profile.php');
        }

        $pdo->prepare("UPDATE users SET password = :pw, updated_at = NOW() WHERE id = :id")
            ->execute([':pw' => password_hash($newPassword, PASSWORD_DEFAULT), ':id' => $userId]);

        logActivity($pdo, $userId, 'change_password', 'Changed admin password');
        flash('Password changed successfully!', 'success');
        redirect(SITE_URL . '/admin/settings/profile.php');
    }
}

$pageTitle      = 'My Profile';
$pageIcon       = 'fas fa-user-cog';
$pageBreadcrumb = ['Settings' => SITE_URL . '/admin/settings/index.php', 'Profile' => null];

require_once __DIR__ . '/../includes/header.php';
?>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold"><i class="fas fa-id-card text-danger me-2"></i>Profile Details</div>
            <div class="card-body">
                <form method="POST" enctype="multipart/form-data">
                    <?php csrfField(); ?>
                    <input type="hidden" name="action" value="update_profile">

                    <div class="d-flex align-items-center gap-3 mb-4">
                        <?php if (!empty($user['avatar'])): ?>
                            <img src="<?php echo UPLOAD_URL . 'avatars/' . htmlspecialchars($user['avatar'], ENT_QUOTES, 'UTF-8'); ?>"
                                 alt="Avatar" class="rounded-circle border" width="72" height="72" style="object-fit:cover;">
                        <?php else: ?>
                            <div class="rounded-circle bg-light border d-flex align-items-center justify-content-center" style="width:72px;height:72px;">
                                <i class="fas fa-user fa-2x text-muted"></i>
                            </div>
                        <?php endif; ?>
                        <div class="flex-grow-1">
                            <label class="form-label small fw-semibold mb-1">Profile Picture (Avatar)</label>
                            <input type="file" name="avatar" class="form-control form-control-sm" accept="image/*">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Full Name *</label>
                        <input type="text" name="name" class="form-control" value="<?php echo sanitize($user['name']); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email Address *</label>
                        <input type="email" name="email" class="form-control" value="<?php echo sanitize($user['email']); ?>" required>
                    </div>
                    <div class="mb-4">
                        <label class="form-label fw-semibold">Phone Number</label>
                        <input type="text" name="phone" class="form-control" value="<?php echo sanitize($user['phone'] ?? ''); ?>">
                    </div>

                    <button type="submit" class="btn btn-danger fw-semibold px-4">
                        <i class="fas fa-save me-2"></i>Save Changes
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold"><i class="fas fa-key text-danger me-2"></i>Change Password</div>
            <div class="card-body">
                <form method="POST">
                    <?php csrfField(); ?>
                    <input type="hidden" name="action" value="change_password">

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Current Password *</label>
                        <input type="password" name="current_password" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">New Password *</label>
                        <input type="password" name="new_password" class="form-control" minlength="8" placeholder="Min. 8 characters" required>
                    </div>
                    <div class="mb-4">
                        <label class="form-label fw-semibold">Confirm New Password *</label>
                        <input type="password" name="confirm_password" class="form-control" minlength="8" required>
                    </div>

                    <button type="submit" class="btn btn-dark fw-semibold w-100">
                        <i class="fas fa-key me-2"></i>Update Password
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
