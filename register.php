<?php
require_once __DIR__ . '/config/config.php';

if (isLoggedIn()) {
    redirect(SITE_URL . '/index.php');
}

$pageTitle = 'Register';
$errors = [];
$form   = [
    'name'  => '',
    'email' => '',
    'phone' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf            = $_POST['csrf_token'] ?? '';
    $form['name']    = trim($_POST['name'] ?? '');
    $form['email']   = strtolower(trim($_POST['email'] ?? ''));
    $form['phone']   = trim($_POST['phone'] ?? '');
    $password        = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $terms           = !empty($_POST['terms']);

    if (!verifyCSRFToken($csrf)) {
        $errors[] = 'Invalid security token. Please try again.';
    }
    if ($form['name'] === '') {
        $errors[] = 'Full name is required.';
    }
    if ($form['email'] === '' || !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    } else {
        $chk = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $chk->execute([$form['email']]);
        if ($chk->fetchColumn()) {
            $errors[] = 'An account with this email already exists.';
        }
    }
    if ($form['phone'] === '') {
        $errors[] = 'Phone number is required.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Passwords do not match.';
    }
    if (!$terms) {
        $errors[] = 'You must agree to the Terms and Conditions.';
    }

    if (empty($errors)) {
        try {
            $requireRegOtp = isSmtpConfigured($pdo);
            $initialStatus = $requireRegOtp ? 'inactive' : 'active';

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare(
                "INSERT INTO users (name, email, password, phone, role, status, created_at, updated_at)
                 VALUES (:name, :email, :password, :phone, 'customer', :status, NOW(), NOW())"
            );
            $stmt->execute([
                ':name'     => $form['name'],
                ':email'    => $form['email'],
                ':password' => $hash,
                ':phone'    => $form['phone'],
                ':status'   => $initialStatus,
            ]);
            $newUserId = (int)$pdo->lastInsertId();

            if ($requireRegOtp) {
                $otpRes = createEmailOtp($pdo, $newUserId, $form['email'], 'register');
                $errMsg = null;
                $sent   = $otpRes['success'] && sendOtpEmail($pdo, ['id' => $newUserId, 'name' => $form['name'], 'email' => $form['email']], $otpRes['otp'], 'register', $errMsg);

                if (!$sent) {
                    // Roll back unverified user so they can retry cleanly
                    $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$newUserId]);
                    $errors[] = 'Unable to send verification OTP email: ' . ($errMsg ?? 'SMTP error');
                } else {
                    $_SESSION['pending_otp_user'] = [
                        'id'        => $newUserId,
                        'name'      => $form['name'],
                        'email'     => $form['email'],
                        'role'      => ROLE_CUSTOMER,
                        'avatar'    => '',
                        'purpose'   => 'register',
                        'remember'  => false,
                        'redirect'  => '',
                        'guest_sid' => session_id(),
                    ];
                    logActivity($pdo, $newUserId, 'register_otp_sent', 'Registration OTP sent to ' . $form['email']);
                    flash('Registration almost complete! Please enter the 6-digit OTP sent to your email.', 'info');
                    redirect(SITE_URL . '/verify-otp.php');
                }
            } else {
                // Auto-login newly registered customer (when SMTP is not yet configured)
                session_regenerate_id(true);
                $_SESSION['user_id']     = $newUserId;
                $_SESSION['user_name']   = $form['name'];
                $_SESSION['user_email']  = $form['email'];
                $_SESSION['user_role']   = ROLE_CUSTOMER;
                $_SESSION['user_avatar'] = '';
                $_SESSION['logged_in']   = true;
                $_SESSION['login_time']  = time();

                logActivity($pdo, $newUserId, 'register', 'Customer registered');
                sendNotification($pdo, $newUserId, 'Welcome to MotoShop!', 'Your customer account has been created successfully.', 'success', SITE_URL . '/products.php');
                notifyAdmins($pdo, 'New Customer Registered', $form['name'] . ' (' . $form['email'] . ') created a new account.', 'info', SITE_URL . '/admin/customers/view.php?id=' . $newUserId);

                flash('Registration successful! Welcome to MotoShop.', 'success');
                redirect(SITE_URL . '/index.php');
            }
        } catch (PDOException $e) {
            $errors[] = 'Registration failed. Please try again.';
        }
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center my-4">
    <div class="col-md-7 col-lg-6">
        <div class="card shadow-sm border-0 rounded-3 overflow-hidden">
            <div class="card-header text-white text-center py-3" style="background: #dc2626;">
                <h4 class="mb-0 fw-bold text-white"><i class="fas fa-user-plus me-2"></i>Create an Account</h4>
            </div>
            <div class="card-body p-4">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $err): ?>
                                <li><?php echo htmlspecialchars($err, ENT_QUOTES, 'UTF-8'); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?php echo SITE_URL; ?>/register.php" novalidate>
                    <?php csrfField(); ?>

                    <div class="mb-3">
                        <label for="name" class="form-label fw-semibold">Full Name</label>
                        <input type="text" class="form-control" id="name" name="name"
                               value="<?php echo sanitize($form['name']); ?>"
                               placeholder="Juan Dela Cruz" required>
                    </div>

                    <div class="mb-3">
                        <label for="email" class="form-label fw-semibold">Email Address</label>
                        <input type="email" class="form-control" id="email" name="email"
                               value="<?php echo sanitize($form['email']); ?>"
                               placeholder="you@example.com" required>
                    </div>

                    <div class="mb-3">
                        <label for="phone" class="form-label fw-semibold">Phone Number</label>
                        <input type="text" class="form-control" id="phone" name="phone"
                               value="<?php echo sanitize($form['phone']); ?>"
                               placeholder="09171234567" required>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="password" class="form-label fw-semibold">Password</label>
                            <input type="password" class="form-control" id="password" name="password"
                                   placeholder="Min. 8 characters" minlength="8" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="confirm_password" class="form-label fw-semibold">Confirm Password</label>
                            <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                                   placeholder="Re-enter password" minlength="8" required>
                        </div>
                    </div>

                    <div class="form-check mb-4">
                        <input class="form-check-input" type="checkbox" id="terms" name="terms" value="1" required>
                        <label class="form-check-label small" for="terms">
                            I agree to the <a href="#" class="text-danger text-decoration-none">Terms &amp; Conditions</a> and Privacy Policy.
                        </label>
                    </div>

                    <button type="submit" class="btn btn-danger w-100 py-2 fw-semibold">
                        <i class="fas fa-user-check me-2"></i>Register
                    </button>
                </form>

                <hr class="my-4">
                <p class="text-center small mb-0 text-muted">
                    Already have an account?
                    <a href="<?php echo SITE_URL; ?>/login.php" class="text-danger fw-semibold text-decoration-none">Login here</a>
                </p>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
