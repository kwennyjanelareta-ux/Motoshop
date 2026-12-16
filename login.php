<?php
require_once __DIR__ . '/config/config.php';

function getRoleRedirectUrl(string $role, string $fallback = ''): string {
    return match ($role) {
        ROLE_ADMIN   => SITE_URL . '/admin/index.php',
        ROLE_CASHIER => SITE_URL . '/cashier/index.php',
        ROLE_RIDER   => SITE_URL . '/rider/index.php',
        default      => $fallback !== '' ? $fallback : SITE_URL . '/index.php',
    };
}

if (isLoggedIn()) {
    redirect(getRoleRedirectUrl($_SESSION['user_role'] ?? ROLE_CUSTOMER));
}

$pageTitle = 'Login';
$emailVal  = '';
$redirectTo = $_GET['redirect'] ?? '';
// Prevent open redirect: only allow relative paths on this host
if ($redirectTo !== '' && (str_contains($redirectTo, '://') || str_starts_with($redirectTo, '//'))) {
    $redirectTo = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf     = $_POST['csrf_token'] ?? '';
    $emailVal = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $remember = !empty($_POST['remember']);
    $postRedirect = $_POST['redirect'] ?? '';
    if ($postRedirect !== '' && (str_contains($postRedirect, '://') || str_starts_with($postRedirect, '//'))) {
        $postRedirect = '';
    }

    if (!verifyCSRFToken($csrf)) {
        flash('Invalid security token. Please try again.', 'error');
    } elseif ($emailVal === '' || $password === '') {
        flash('Please enter both email and password.', 'error');
    } else {
        $guestSid = session_id();
        $requireOtp = strtolower(envValue('OTP_LOGIN_REQUIRED', 'true')) === 'true' && isSmtpConfigured($pdo);

        if ($requireOtp) {
            // Validate credentials first WITHOUT setting logged_in session
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = :email AND status = 'active' LIMIT 1");
            $stmt->execute([':email' => strtolower($emailVal)]);
            $candidate = $stmt->fetch();

            if ($candidate && password_verify($password, $candidate['password'])) {
                $otpRes = createEmailOtp($pdo, (int)$candidate['id'], $candidate['email'], 'login');
                if (!$otpRes['success']) {
                    // Cooldown active — if same user already has pending OTP, go to verify page
                    $_SESSION['pending_otp_user'] = [
                        'id'        => (int)$candidate['id'],
                        'name'      => $candidate['name'],
                        'email'     => $candidate['email'],
                        'role'      => $candidate['role'],
                        'avatar'    => $candidate['avatar'] ?? '',
                        'remember'  => $remember,
                        'redirect'  => $postRedirect,
                        'guest_sid' => $guestSid,
                    ];
                    flash($otpRes['error'], 'warning');
                    redirect(SITE_URL . '/verify-otp.php');
                }

                $mailErr = null;
                $sent = sendOtpEmail($pdo, $candidate, $otpRes['otp'], 'login', $mailErr);
                if (!$sent) {
                    flash('Unable to send login OTP email: ' . ($mailErr ?? 'SMTP error'), 'error');
                } else {
                    $_SESSION['pending_otp_user'] = [
                        'id'        => (int)$candidate['id'],
                        'name'      => $candidate['name'],
                        'email'     => $candidate['email'],
                        'role'      => $candidate['role'],
                        'avatar'    => $candidate['avatar'] ?? '',
                        'remember'  => $remember,
                        'redirect'  => $postRedirect,
                        'guest_sid' => $guestSid,
                    ];
                    logActivity($pdo, (int)$candidate['id'], 'login_otp_sent', '6-digit login OTP sent to ' . $candidate['email']);
                    flash('A 6-digit OTP verification code has been sent to your email.', 'info');
                    redirect(SITE_URL . '/verify-otp.php');
                }
            } else {
                flash('Invalid email or password.', 'error');
            }
        } else {
            $user = login($pdo, $emailVal, $password);

            if ($user) {
            if ($remember) {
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

            // Merge guest cart into logged-in user's cart
            if ($guestSid !== '') {
                try {
                    $gStmt = $pdo->prepare("SELECT id FROM carts WHERE session_id = ? LIMIT 1");
                    $gStmt->execute([$guestSid]);
                    $guestCartId = $gStmt->fetchColumn();
                    if ($guestCartId) {
                        $uStmt = $pdo->prepare("SELECT id FROM carts WHERE user_id = ? LIMIT 1");
                        $uStmt->execute([$user['id']]);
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
                                ->execute([$user['id'], $guestCartId]);
                        }
                    }
                } catch (PDOException $e) {
                    // Non-fatal
                }
            }

            logActivity($pdo, (int)$user['id'], 'login', 'User logged in');
            flash('Welcome back, ' . $user['name'] . '!', 'success');
            redirect(getRoleRedirectUrl($user['role'], $postRedirect));
        } else {
            flash('Invalid email or password.', 'error');
        }
        }
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center my-4">
    <div class="col-md-6 col-lg-5">
        <div class="card shadow-sm border-0 rounded-3 overflow-hidden">
            <div class="card-header text-white text-center py-3" style="background: #dc2626;">
                <h4 class="mb-0 fw-bold text-white"><i class="fas fa-sign-in-alt me-2"></i>Login to MotoShop</h4>
            </div>
            <div class="card-body p-4">
                <form method="POST" action="<?php echo SITE_URL; ?>/login.php" novalidate>
                    <?php csrfField(); ?>
                    <input type="hidden" name="redirect" value="<?php echo sanitize($redirectTo); ?>">

                    <div class="mb-3">
                        <label for="email" class="form-label fw-semibold">Email Address</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-envelope text-muted"></i></span>
                            <input type="email" class="form-control" id="email" name="email"
                                   value="<?php echo sanitize($emailVal); ?>"
                                   placeholder="you@example.com" required autofocus>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label fw-semibold">Password</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-lock text-muted"></i></span>
                            <input type="password" class="form-control" id="password" name="password"
                                   placeholder="Enter your password" required>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="remember" name="remember" value="1">
                            <label class="form-check-label small" for="remember">Remember me</label>
                        </div>
                        <a href="<?php echo SITE_URL; ?>/forgot-password.php" class="small text-decoration-none text-danger">
                            Forgot Password?
                        </a>
                    </div>

                    <button type="submit" class="btn btn-danger w-100 py-2 fw-semibold">
                        <i class="fas fa-sign-in-alt me-2"></i>Login
                    </button>
                </form>

                <hr class="my-4">
                <p class="text-center small mb-0 text-muted">
                    Don't have an account?
                    <a href="<?php echo SITE_URL; ?>/register.php" class="text-danger fw-semibold text-decoration-none">Register here</a>
                </p>
            </div>
        </div>
    </div>
</div>

<!-- Forgot Password Modal -->
<div class="modal fade" id="forgotModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title text-white"><i class="fas fa-key me-2 text-danger"></i>Password Recovery</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-0">Please contact MotoShop support at <strong>info@motoshop.com</strong> or <strong>+63 912 345 6789</strong> to reset your password.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
