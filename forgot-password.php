<?php
require_once __DIR__ . '/config/config.php';

if (isLoggedIn()) {
    redirect(SITE_URL . '/index.php');
}

$pageTitle = 'Forgot Password';
$step      = $_SESSION['fp_step'] ?? 'email'; // email | otp | reset
$fpEmail   = $_SESSION['fp_email'] ?? '';
$errors    = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf   = $_POST['csrf_token'] ?? '';
    $action = $_POST['action'] ?? '';

    if (!verifyCSRFToken($csrf)) {
        $errors[] = 'Invalid security token. Please try again.';
    } elseif ($action === 'restart') {
        unset($_SESSION['fp_step'], $_SESSION['fp_email'], $_SESSION['fp_token'], $_SESSION['fp_user_id']);
        redirect(SITE_URL . '/forgot-password.php');
    } elseif ($action === 'send_otp' || $action === 'resend_otp') {
        $email = $action === 'resend_otp' ? $fpEmail : strtolower(trim($_POST['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        } else {
            $stmt = $pdo->prepare("SELECT id, name, email, status FROM users WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if (!$user || $user['status'] !== 'active') {
                $errors[] = 'No active account found with that email address.';
            } else {
                $res = createPasswordResetOtp($pdo, (int)$user['id'], $user['email']);
                if (!$res['success']) {
                    // An active OTP was already requested — show the OTP input screen
                    $_SESSION['fp_step']  = 'otp';
                    $_SESSION['fp_email'] = $user['email'];
                    $step    = 'otp';
                    $fpEmail = $user['email'];
                    $errors[] = $res['error'];
                } else {
                    $errMsg = null;
                    $sent   = sendOtpEmail($pdo, $user, $res['otp'], 'password_reset', $errMsg);
                    if (!$sent) {
                        // Do not penalize with cooldown when email sending failed
                        $pdo->prepare("DELETE FROM password_resets WHERE user_id = ? AND used_at IS NULL")->execute([(int)$user['id']]);
                        $errors[] = 'Unable to send reset email: ' . ($errMsg ?? 'Please check Gmail SMTP configuration in .env');
                    } else {
                        $_SESSION['fp_step']  = 'otp';
                        $_SESSION['fp_email'] = $user['email'];
                        $step    = 'otp';
                        $fpEmail = $user['email'];
                        flash('A 6-digit password reset OTP has been sent to your email.', 'success');
                    }
                }
            }
        }
    } elseif ($action === 'verify_otp') {
        $otpInput = $_POST['otp'] ?? '';
        if ($fpEmail === '') {
            $step = 'email';
            unset($_SESSION['fp_step']);
        } else {
            $res = verifyPasswordResetOtp($pdo, $fpEmail, $otpInput);
            if (!$res['success']) {
                $errors[] = $res['error'];
            } else {
                $_SESSION['fp_step']    = 'reset';
                $_SESSION['fp_token']   = $res['reset_token'];
                $_SESSION['fp_user_id'] = $res['user_id'];
                $step = 'reset';
                flash('OTP verified! Please enter your new password.', 'success');
            }
        }
    } elseif ($action === 'reset_password') {
        $newPw     = $_POST['new_password'] ?? '';
        $confirmPw = $_POST['confirm_password'] ?? '';
        $token     = $_SESSION['fp_token'] ?? '';
        $uid       = (int)($_SESSION['fp_user_id'] ?? 0);

        if ($token === '' || $uid <= 0) {
            $errors[] = 'Reset session expired. Please start again.';
            $step = 'email';
            unset($_SESSION['fp_step'], $_SESSION['fp_email'], $_SESSION['fp_token'], $_SESSION['fp_user_id']);
        } elseif (strlen($newPw) < 8) {
            $errors[] = 'Password must be at least 8 characters long.';
        } elseif ($newPw !== $confirmPw) {
            $errors[] = 'Passwords do not match.';
        } else {
            $chk = $pdo->prepare("
                SELECT id FROM password_resets
                WHERE user_id = ? AND reset_token = ? AND used_at IS NULL AND expires_at > NOW()
                ORDER BY id DESC LIMIT 1
            ");
            $chk->execute([$uid, $token]);
            $resetRowId = $chk->fetchColumn();

            if (!$resetRowId) {
                $errors[] = 'Password reset token is invalid or expired. Please request a new OTP.';
            } else {
                $hash = password_hash($newPw, PASSWORD_DEFAULT);
                $pdo->prepare("UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?")->execute([$hash, $uid]);
                $pdo->prepare("UPDATE password_resets SET used_at = NOW() WHERE id = ?")->execute([$resetRowId]);

                $uStmt = $pdo->prepare("SELECT id, name, email FROM users WHERE id = ? LIMIT 1");
                $uStmt->execute([$uid]);
                $u = $uStmt->fetch();

                logActivity($pdo, $uid, 'password_reset', 'Password reset via email OTP');
                sendNotification($pdo, $uid, 'Password Changed', 'Your account password was successfully reset.', 'success', SITE_URL . '/customer/profile.php');
                if ($u) {
                    sendAccountNotificationEmail(
                        $pdo,
                        $u,
                        'Password Reset Successful',
                        'Your MotoShop account password was just changed. If you did not do this, contact support immediately.',
                        SITE_URL . '/login.php',
                        'Login Now'
                    );
                }

                unset($_SESSION['fp_step'], $_SESSION['fp_email'], $_SESSION['fp_token'], $_SESSION['fp_user_id']);
                flash('Password reset successful! You can now log in with your new password.', 'success');
                redirect(SITE_URL . '/login.php');
            }
        }
    }
}

$cooldownLeft = ($step === 'otp' && $fpEmail !== '') ? getOtpResendWaitSeconds($pdo, $fpEmail, 'password_reset', 'password_resets') : 0;

include __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center my-4">
    <div class="col-md-6 col-lg-5">
        <div class="card shadow-sm border-0 rounded-3 overflow-hidden">
            <div class="card-header text-white text-center py-3" style="background: #1a1a1a; border-bottom: 3px solid #dc3545;">
                <h4 class="mb-0 fw-bold text-white"><i class="fas fa-key text-danger me-2"></i>Forgot Password</h4>
            </div>
            <div class="card-body p-4">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger py-2 small">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $e): ?>
                                <li><?php echo sanitize($e); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php if ($step === 'email'): ?>
                    <p class="text-muted small mb-3">Enter your registered email address and we'll send you a 6-digit password reset OTP.</p>
                    <form method="POST" action="">
                        <?php csrfField(); ?>
                        <input type="hidden" name="action" value="send_otp">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Registered Email Address</label>
                            <input type="email" name="email" class="form-control" placeholder="you@gmail.com" required autofocus>
                        </div>
                        <button type="submit" class="btn btn-danger w-100 py-2 fw-semibold">
                            <i class="fas fa-paper-plane me-2"></i>Send Reset OTP
                        </button>
                    </form>

                <?php elseif ($step === 'otp'): ?>
                    <p class="text-muted small mb-3">
                        Enter the 6-digit OTP sent to <strong><?php echo sanitize($fpEmail); ?></strong> (expires in 5 minutes).
                    </p>
                    <form method="POST" action="">
                        <?php csrfField(); ?>
                        <input type="hidden" name="action" value="verify_otp">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">6-Digit Reset OTP</label>
                            <input type="text" name="otp" maxlength="6" pattern="[0-9]{6}" inputmode="numeric"
                                   class="form-control form-control-lg text-center fw-bold"
                                   style="letter-spacing: 8px; font-size: 1.5rem;"
                                   placeholder="000000" required autofocus>
                        </div>
                        <button type="submit" class="btn btn-danger w-100 py-2 fw-semibold mb-3">
                            <i class="fas fa-check-circle me-2"></i>Verify OTP
                        </button>
                    </form>
                    <div class="d-flex justify-content-between align-items-center">
                        <form method="POST" action="" class="d-inline">
                            <?php csrfField(); ?>
                            <input type="hidden" name="action" value="resend_otp">
                            <button type="submit" id="btnResendResetOtp" class="btn btn-link btn-sm text-danger text-decoration-none p-0"
                                    <?php echo $cooldownLeft > 0 ? 'disabled' : ''; ?>>
                                <span id="resendResetLbl"><?php echo $cooldownLeft > 0 ? "Resend OTP ({$cooldownLeft}s)" : 'Resend OTP'; ?></span>
                            </button>
                        </form>
                        <form method="POST" action="" class="d-inline">
                            <?php csrfField(); ?>
                            <input type="hidden" name="action" value="restart">
                            <button type="submit" class="btn btn-link btn-sm text-muted text-decoration-none p-0">Change email</button>
                        </form>
                    </div>

                <?php else: ?>
                    <p class="text-muted small mb-3">Create a strong new password for <strong><?php echo sanitize($fpEmail); ?></strong>.</p>
                    <form method="POST" action="">
                        <?php csrfField(); ?>
                        <input type="hidden" name="action" value="reset_password">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">New Password (min 8 characters)</label>
                            <input type="password" name="new_password" class="form-control" minlength="8" required autofocus>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Confirm New Password</label>
                            <input type="password" name="confirm_password" class="form-control" minlength="8" required>
                        </div>
                        <button type="submit" class="btn btn-danger w-100 py-2 fw-semibold">
                            <i class="fas fa-save me-2"></i>Reset Password
                        </button>
                    </form>
                <?php endif; ?>

                <hr class="my-4">
                <p class="text-center small mb-0">
                    <a href="<?php echo SITE_URL; ?>/login.php" class="text-danger text-decoration-none fw-semibold">
                        <i class="fas fa-arrow-left me-1"></i>Back to Login
                    </a>
                </p>
            </div>
        </div>
    </div>
</div>

<?php if ($cooldownLeft > 0): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    let left = <?php echo (int)$cooldownLeft; ?>;
    const btn = document.getElementById('btnResendResetOtp');
    const lbl = document.getElementById('resendResetLbl');
    const timer = setInterval(function () {
        left--;
        if (left <= 0) {
            clearInterval(timer);
            if (btn) btn.disabled = false;
            if (lbl) lbl.textContent = 'Resend OTP';
        } else if (lbl) {
            lbl.textContent = 'Resend OTP (' + left + 's)';
        }
    }, 1000);
});
</script>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
