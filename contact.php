<?php
require_once __DIR__ . '/config/config.php';

$pageTitle = 'Contact Us';
$settings = getSettings($pdo);
$shopName    = $settings['shop_name'] ?? SITE_NAME;
$shopEmail   = $settings['shop_email'] ?? 'info@motoshop.com';
$shopPhone   = $settings['shop_phone'] ?? '+63 912 345 6789';
$shopAddress = $settings['shop_address'] ?? '123 Motorcycle Ave, Makati City, Metro Manila';

$errors = [];
$success = false;
$form = [
    'name'    => $_SESSION['user_name'] ?? '',
    'email'   => $_SESSION['user_email'] ?? '',
    'subject' => '',
    'message' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf            = $_POST['csrf_token'] ?? '';
    $form['name']    = trim($_POST['name'] ?? '');
    $form['email']   = trim($_POST['email'] ?? '');
    $form['subject'] = trim($_POST['subject'] ?? '');
    $form['message'] = trim($_POST['message'] ?? '');

    if (!verifyCSRFToken($csrf)) {
        $errors[] = 'Invalid security token. Please try again.';
    }
    if ($form['name'] === '') {
        $errors[] = 'Your name is required.';
    }
    if ($form['email'] === '' || !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'A valid email address is required.';
    }
    if ($form['subject'] === '') {
        $errors[] = 'Subject is required.';
    }
    if ($form['message'] === '') {
        $errors[] = 'Message cannot be empty.';
    }

    if (empty($errors)) {
        // Notify all active admins about the customer inquiry
        try {
            $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'")->fetchAll();
            $notifMsg = 'From: ' . $form['name'] . ' (' . $form['email'] . ') — ' . mb_strimwidth($form['message'], 0, 180, '...');
            foreach ($admins as $adm) {
                sendNotification($pdo, (int)$adm['id'], 'Contact Inquiry: ' . $form['subject'], $notifMsg, 'contact');
            }
            if (isLoggedIn()) {
                logActivity($pdo, (int)$_SESSION['user_id'], 'contact_message', 'Sent inquiry: ' . $form['subject']);
            }
            $success = true;
            $form['subject'] = '';
            $form['message'] = '';
        } catch (PDOException $e) {
            $errors[] = 'Unable to send your message right now. Please try again.';
        }
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="mb-4 pb-3 border-bottom">
    <h2 class="fw-bold mb-1"><i class="fas fa-envelope text-danger me-2"></i>Contact Us</h2>
    <p class="text-muted mb-0">Have questions about motorcycle part compatibility, stock, or your order? Reach out to us.</p>
</div>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100 bg-dark text-white p-4">
            <h4 class="fw-bold mb-4 text-white"><?php echo sanitize($shopName); ?></h4>
            <div class="d-flex align-items-start gap-3 mb-4">
                <div class="rounded-circle bg-danger d-flex align-items-center justify-content-center flex-shrink-0" style="width:42px;height:42px;">
                    <i class="fas fa-map-marker-alt text-white"></i>
                </div>
                <div>
                    <h6 class="fw-bold mb-1">Store Address</h6>
                    <p class="small text-light opacity-75 mb-0"><?php echo sanitize($shopAddress); ?></p>
                </div>
            </div>
            <div class="d-flex align-items-start gap-3 mb-4">
                <div class="rounded-circle bg-danger d-flex align-items-center justify-content-center flex-shrink-0" style="width:42px;height:42px;">
                    <i class="fas fa-phone text-white"></i>
                </div>
                <div>
                    <h6 class="fw-bold mb-1">Phone Number</h6>
                    <p class="small text-light opacity-75 mb-0"><?php echo sanitize($shopPhone); ?></p>
                </div>
            </div>
            <div class="d-flex align-items-start gap-3 mb-4">
                <div class="rounded-circle bg-danger d-flex align-items-center justify-content-center flex-shrink-0" style="width:42px;height:42px;">
                    <i class="fas fa-envelope text-white"></i>
                </div>
                <div>
                    <h6 class="fw-bold mb-1">Email Address</h6>
                    <p class="small text-light opacity-75 mb-0"><?php echo sanitize($shopEmail); ?></p>
                </div>
            </div>
            <div class="d-flex align-items-start gap-3">
                <div class="rounded-circle bg-danger d-flex align-items-center justify-content-center flex-shrink-0" style="width:42px;height:42px;">
                    <i class="fas fa-clock text-white"></i>
                </div>
                <div>
                    <h6 class="fw-bold mb-1">Store Hours</h6>
                    <p class="small text-light opacity-75 mb-0">Monday – Saturday: 8:00 AM – 7:00 PM<br>Sunday: 9:00 AM – 5:00 PM</p>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card border-0 shadow-sm p-4">
            <h4 class="fw-bold mb-3">Send Us a Message</h4>

            <?php if ($success): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle me-2"></i>Thank you! Your message has been sent to our shop team.
                </div>
            <?php endif; ?>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <ul class="mb-0 ps-3">
                        <?php foreach ($errors as $err): ?>
                            <li><?php echo sanitize($err); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <?php csrfField(); ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Your Name</label>
                        <input type="text" name="name" class="form-control" value="<?php echo sanitize($form['name']); ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Email Address</label>
                        <input type="email" name="email" class="form-control" value="<?php echo sanitize($form['email']); ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Subject</label>
                        <input type="text" name="subject" class="form-control" placeholder="e.g. Part availability or order inquiry" value="<?php echo sanitize($form['subject']); ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Message</label>
                        <textarea name="message" rows="5" class="form-control" placeholder="Write your message here..." required><?php echo sanitize($form['message']); ?></textarea>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-danger px-4">
                            <i class="fas fa-paper-plane me-2"></i>Send Message
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
