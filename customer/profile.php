<?php
require_once __DIR__ . '/../config/config.php';

requireRole([ROLE_CUSTOMER]);

$userId = (int)$_SESSION['user_id'];
$user   = getCurrentUser($pdo);
if (!$user) {
    logout();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf   = $_POST['csrf_token'] ?? '';
    $action = $_POST['action'] ?? '';

    if (!verifyCSRFToken($csrf)) {
        flash('Invalid security token. Please try again.', 'error');
        redirect(SITE_URL . '/customer/profile.php');
    }

    if ($action === 'update_profile') {
        $name    = trim($_POST['name'] ?? '');
        $email   = strtolower(trim($_POST['email'] ?? ''));
        $phone   = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');

        if ($name === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('Please provide a valid name and email address.', 'error');
            redirect(SITE_URL . '/customer/profile.php');
        }

        // Check email uniqueness
        $chk = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
        $chk->execute([$email, $userId]);
        if ($chk->fetchColumn()) {
            flash('That email address is already in use by another account.', 'error');
            redirect(SITE_URL . '/customer/profile.php');
        }

        $avatarFilename = $user['avatar'] ?? null;
        if (!empty($_FILES['avatar']['name'])) {
            $upload = uploadImage($_FILES['avatar'], 'avatars');
            if (!$upload['success']) {
                flash('Avatar upload failed: ' . $upload['error'], 'error');
                redirect(SITE_URL . '/customer/profile.php');
            }
            if (!empty($avatarFilename)) {
                deleteImage(UPLOAD_PATH . 'avatars/' . $avatarFilename);
            }
            $avatarFilename = $upload['filename'];
        }

        $stmt = $pdo->prepare(
            "UPDATE users
             SET name = :name, email = :email, phone = :phone, address = :address, avatar = :avatar, updated_at = NOW()
             WHERE id = :id"
        );
        $stmt->execute([
            ':name'    => $name,
            ':email'   => $email,
            ':phone'   => $phone,
            ':address' => $address,
            ':avatar'  => $avatarFilename,
            ':id'      => $userId,
        ]);

        $_SESSION['user_name']   = $name;
        $_SESSION['user_email']  = $email;
        $_SESSION['user_avatar'] = $avatarFilename ?? '';

        logActivity($pdo, $userId, 'update_profile', 'Updated customer profile');
        flash('Profile updated successfully!', 'success');
        redirect(SITE_URL . '/customer/profile.php');
    }

    if ($action === 'change_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword     = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (!password_verify($currentPassword, $user['password'])) {
            flash('Current password is incorrect.', 'error');
            redirect(SITE_URL . '/customer/profile.php');
        }
        if (strlen($newPassword) < 8) {
            flash('New password must be at least 8 characters long.', 'error');
            redirect(SITE_URL . '/customer/profile.php');
        }
        if ($newPassword !== $confirmPassword) {
            flash('New password and confirmation do not match.', 'error');
            redirect(SITE_URL . '/customer/profile.php');
        }

        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE users SET password = :pw, updated_at = NOW() WHERE id = :id")
            ->execute([':pw' => $hash, ':id' => $userId]);

        logActivity($pdo, $userId, 'change_password', 'Changed account password');
        sendNotification($pdo, $userId, 'Password Changed', 'Your account password was changed successfully.', 'success', SITE_URL . '/customer/profile.php');
        sendAccountNotificationEmail(
            $pdo,
            $user,
            'Password Changed',
            'Your MotoShop account password was just updated. If you did not make this change, please reset your password immediately.',
            SITE_URL . '/customer/profile.php',
            'View Profile'
        );
        flash('Password changed successfully!', 'success');
        redirect(SITE_URL . '/customer/profile.php');
    }
}

$pageTitle = 'My Profile';
include __DIR__ . '/../includes/header.php';
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?php echo SITE_URL; ?>/index.php" class="text-decoration-none text-danger">Home</a></li>
        <li class="breadcrumb-item active">My Profile</li>
    </ol>
</nav>

<h2 class="fw-bold mb-4"><i class="fas fa-user-cog me-2 text-danger"></i>My Profile</h2>

<div class="row g-4">
    <!-- Update Profile Form -->
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm rounded-3 p-4">
            <h5 class="fw-bold mb-3">Profile Details</h5>
            <form method="POST" action="<?php echo SITE_URL; ?>/customer/profile.php" enctype="multipart/form-data">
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

                <div class="mb-3">
                    <label class="form-label fw-semibold">Phone Number</label>
                    <input type="text" name="phone" class="form-control" value="<?php echo sanitize($user['phone'] ?? ''); ?>">
                </div>

                <div class="mb-4">
                    <label class="form-label fw-semibold">Default Delivery Address</label>
                    <textarea name="address" class="form-control" rows="3"><?php echo sanitize($user['address'] ?? ''); ?></textarea>
                </div>

                <button type="submit" class="btn btn-danger fw-semibold px-4">
                    <i class="fas fa-save me-2"></i>Save Changes
                </button>
            </form>
        </div>
    </div>

    <!-- Change Password Form -->
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm rounded-3 p-4">
            <h5 class="fw-bold mb-3">Change Password</h5>
            <form method="POST" action="<?php echo SITE_URL; ?>/customer/profile.php">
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

<?php include __DIR__ . '/../includes/footer.php'; ?>
