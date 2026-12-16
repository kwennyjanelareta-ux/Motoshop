<?php
require_once __DIR__ . '/config/config.php';

if (isLoggedIn()) {
    redirect(SITE_URL . '/index.php');
}

$pending = $_SESSION['pending_otp_user'] ?? null;
if (!$pending || empty($pending['id']) || empty($pending['email'])) {
    flash('Please log in with your email and password first.', 'warning');
    redirect(SITE_URL . '/login.php');
}

$pageTitle = 'Verify OTP';
$userId    = (int)$pending['id'];
$email     = $pending['email'];
$purpose   = ($pending['purpose'] ?? 'login') === 'register' ? 'register' : 'login';
$errors    = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf   = $_POST['csrf_token'] ?? '';
    $action = $_POST['action'] ?? 'verify';

    if (!verifyCSRFToken($csrf)) {
        $errors[] = 'Invalid security token. Please try again.';
    } elseif ($action === 'cancel') {
        unset($_SESSION['pending_otp_user']);
        redirect(SITE_URL . ($purpose === 'register' ? '/register.php' : '/login.php'));
    } elseif ($action === 'resend') {
        $res = createEmailOtp($pdo, $userId, $email, $purpose);
        if (!$res['success']) {
            $errors[] = $res['error'];
        } else {
            $errMsg = null;
            $sent = sendOtpEmail($pdo, $pending, $res['otp'], $purpose, $errMsg);
            if ($sent) {
                flash('A new 6-digit OTP has been sent to your email.', 'success');
            } else {
                $errors[] = 'Failed to send OTP email: ' . ($errMsg ?? 'SMTP error');
            }
        }
    } elseif ($action === 'verify') {
        $otpInput = $_POST['otp'] ?? '';
        $res = verifyEmailOtp($pdo, $userId, $otpInput, $purpose);

        if (!$res['success']) {
            $errors[] = $res['error'];
        } else {
            // If registration OTP, activate account and send welcome/admin notifications
            if ($purpose === 'register') {
                $pdo->prepare("UPDATE users SET status = 'active', updated_at = NOW() WHERE id = ?")->execute([$userId]);
                logActivity($pdo, $userId, 'register_verified', 'Customer verified account via OTP');
                sendNotification($pdo, $userId, 'Welcome to MotoShop!', 'Your email is verified and your account is now active.', 'success', SITE_URL . '/products.php');
                notifyAdmins($pdo, 'New Customer Registered', $pending['name'] . ' (' . $email . ') verified their new account.', 'info', SITE_URL . '/admin/customers/view.php?id=' . $userId);
                sendAccountNotificationEmail(
                    $pdo,
                    $pending,
                    'Welcome to MotoShop — Account Verified',
                    'Your email has been verified and your MotoShop customer account is now active.',
                    SITE_URL . '/products.php',
                    'Browse Motorcycle Parts'
                );
                $shopEmail = trim(getSetting($pdo, 'shop_email', ''));
                if ($shopEmail !== '') {
                    $err = null;
                    sendSmtpEmail(
                        $pdo,
                        $shopEmail,
                        'Shop Admin',
                        'New Verified Customer: ' . $pending['name'],
                        buildEmailTemplate($pdo, 'New Customer Verified', '<p>A new customer verified their account:</p><p><strong>Name:</strong> ' . htmlspecialchars($pending['name'], ENT_QUOTES, 'UTF-8') . '<br><strong>Email:</strong> ' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . '</p>'),
                        $err,
                        'admin_new_customer'
                    );
                }
            }

            // OTP verified — complete login session
            session_regenerate_id(true);
            $_SESSION['user_id']     = $userId;
            $_SESSION['user_name']   = $pending['name'];
            $_SESSION['user_email']  = $pending['email'];
            $_SESSION['user_role']   = $pending['role'];
            $_SESSION['user_avatar'] = $pending['avatar'] ?? '';
            $_SESSION['logged_in']   = true;
            $_SESSION['login_time']  = time();

            if (!empty($pending['remember'])) {
                $params = session_get_cookie_params();
                setcookie(
                    session_name(),
                    session_id(),
                    time() + (30 * 86400),
                    $params['path'],
                    $params['domain'],
                    $params['secure'],
                    $params['httponly']
                );
            }

            // Merge guest cart if applicable
            $guestSid = $pending['guest_sid'] ?? '';
            if ($guestSid !== '') {
                try {
                    $gStmt = $pdo->prepare("SELECT id FROM carts WHERE session_id = ? LIMIT 1");
                    $gStmt->execute([$guestSid]);
                    $guestCartId = $gStmt->fetchColumn();
                    if ($guestCartId) {
                        $uStmt = $pdo->prepare("SELECT id FROM carts WHERE user_id = ? LIMIT 1");
                        $uStmt->execute([$userId]);
                        $userCartId = $uStmt->fetchColumn();
                        if ($userCartId) {
                            $items = $pdo->prepare("SELECT product_id, quantity, price FROM cart_items WHERE cart_id = ?");
                            $items->execute([$guestCartId]);
                            foreach ($items->fetchAll() as $gi) {
                                $chk = $pdo->prepare("SELECT id, quantity FROM cart_items WHERE cart_id = ? AND product_id = ?");
                                $chk->execute([$userCartId, $gi['product_id']]);
                                $ex = $chk->fetch();
                                if ($ex) {
                                    $pdo->prepare("UPDATE cart_items SET quantity = quantity + ? WHERE id = ?")
                                        ->execute([$gi['quantity'], $ex['id']]);
                                } else {
                                    $pdo->prepare("INSERT INTO cart_items (cart_id, product_id, quantity, price, created_at) VALUES (?, ?, ?, ?, NOW())")
                                        ->execute([$userCartId, $gi['product_id'], $gi['quantity'], $gi['price']]);
                                }
                            }
                            $pdo->prepare("DELETE FROM carts WHERE id = ?")->execute([$guestCartId]);
                        } else {
                            $pdo->prepare("UPDATE carts SET user_id = ?, session_id = NULL, updated_at = NOW() WHERE id = ?")
                                ->execute([$userId, $guestCartId]);
                        }
                    }
                } catch (PDOException $e) {
                    // Non-fatal
                }
            }

            $role     = $pending['role'];
            $redirect = $pending['redirect'] ?? '';
            unset($_SESSION['pending_otp_user']);

            logActivity($pdo, $userId, 'login_otp_verified', 'User logged in with 6-digit OTP verification');
            flash('OTP verified! Welcome back, ' . $_SESSION['user_name'] . '.', 'success');

            $dest = match ($role) {
                ROLE_ADMIN   => SITE_URL . '/admin/index.php',
                ROLE_CASHIER => SITE_URL . '/cashier/index.php',
                ROLE_RIDER   => SITE_URL . '/rider/index.php',
                default      => $redirect !== '' ? $redirect : SITE_URL . '/index.php',
            };
            redirect($dest);
        }
    }
}

$cooldownLeft = getOtpResendWaitSeconds($pdo, $email, $purpose, 'email_otps');
$maskedEmail  = preg_replace('/(^.).*(@.*$)/', '$1***$2', $email);

include __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center my-4">
    <div class="col-md-6 col-lg-5">
        <div class="card shadow-sm border-0 rounded-3 overflow-hidden">
            <div class="card-header text-white text-center py-3" style="background: #1a1a1a; border-bottom: 3px solid #dc3545;">
                <h4 class="mb-0 fw-bold text-white"><i class="fas fa-shield-alt text-danger me-2"></i>OTP Verification</h4>
            </div>
            <div class="card-body p-4">
                <p class="text-muted text-center small mb-3">
                    We sent a 6-digit verification code to <strong><?php echo sanitize($maskedEmail); ?></strong>.<br>
                    The code expires in <strong>5 minutes</strong>.
                </p>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger py-2 small">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $e): ?>
                                <li><?php echo sanitize($e); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" action="">
                    <?php csrfField(); ?>
                    <input type="hidden" name="action" value="verify">
                    <div class="mb-3">
                        <label for="otp" class="form-label fw-semibold">Enter 6-Digit OTP</label>
                        <input type="text" name="otp" id="otp" maxlength="6" pattern="[0-9]{6}" inputmode="numeric"
                               class="form-control form-control-lg text-center fw-bold"
                               style="letter-spacing: 8px; font-size: 1.5rem;"
                               placeholder="000000" required autofocus>
                    </div>
                    <button type="submit" class="btn btn-danger w-100 py-2 fw-semibold mb-3">
                        <i class="fas fa-check-circle me-2"></i>Verify &amp; Sign In
                    </button>
                </form>

                <div class="d-flex justify-content-between align-items-center">
                    <form method="POST" action="" class="d-inline">
                        <?php csrfField(); ?>
                        <input type="hidden" name="action" value="resend">
                        <button type="submit" id="btnResendOtp" class="btn btn-link btn-sm text-danger text-decoration-none p-0"
                                <?php echo $cooldownLeft > 0 ? 'disabled' : ''; ?>>
                            <i class="fas fa-redo me-1"></i>
                            <span id="resendLabel"><?php echo $cooldownLeft > 0 ? "Resend OTP ({$cooldownLeft}s)" : 'Resend OTP'; ?></span>
                        </button>
                    </form>

                    <form method="POST" action="" class="d-inline">
                        <?php csrfField(); ?>
                        <input type="hidden" name="action" value="cancel">
                        <button type="submit" class="btn btn-link btn-sm text-muted text-decoration-none p-0">
                            Use another account
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($cooldownLeft > 0): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    let left = <?php echo (int)$cooldownLeft; ?>;
    const btn = document.getElementById('btnResendOtp');
    const lbl = document.getElementById('resendLabel');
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
