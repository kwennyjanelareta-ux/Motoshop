    </div><!-- /.container -->
</main>

<!-- ── Footer ── -->
<footer style="background:#1a1a1a; color:#adb5bd;" class="pt-5 pb-3 mt-5">
    <div class="container">
        <div class="row g-4">

            <!-- Brand column -->
            <div class="col-lg-4 col-md-6">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <i class="fas fa-motorcycle fa-2x" style="color:#e63946;"></i>
                    <div>
                        <div style="color:#fff;font-weight:700;font-size:1.2rem;"><?php echo SITE_NAME; ?></div>
                        <div style="font-size:.7rem;letter-spacing:2px;text-transform:uppercase;">Parts &amp; Accessories</div>
                    </div>
                </div>
                <p class="small">Your one-stop shop for quality motorcycle parts, accessories, and gear. Trusted by riders since 2020.</p>
                <div class="d-flex gap-2 mt-3">
                    <a href="#" class="btn btn-sm" style="background:#3b5998;color:#fff;"><i class="fab fa-facebook-f"></i></a>
                    <a href="#" class="btn btn-sm" style="background:#e1306c;color:#fff;"><i class="fab fa-instagram"></i></a>
                    <a href="#" class="btn btn-sm" style="background:#1da1f2;color:#fff;"><i class="fab fa-twitter"></i></a>
                    <a href="#" class="btn btn-sm" style="background:#ff0000;color:#fff;"><i class="fab fa-youtube"></i></a>
                </div>
            </div>

            <!-- Quick links -->
            <div class="col-lg-2 col-md-6">
                <h6 style="color:#fff;font-weight:700;border-bottom:2px solid #e63946;padding-bottom:8px;">Quick Links</h6>
                <ul class="list-unstyled small">
                    <li class="mb-1"><a href="<?php echo SITE_URL; ?>/index.php"      style="color:#adb5bd;text-decoration:none;" class="hover-red">Home</a></li>
                    <li class="mb-1"><a href="<?php echo SITE_URL; ?>/products.php"   style="color:#adb5bd;text-decoration:none;">Products</a></li>
                    <li class="mb-1"><a href="<?php echo SITE_URL; ?>/categories.php" style="color:#adb5bd;text-decoration:none;">Categories</a></li>
                    <li class="mb-1"><a href="<?php echo SITE_URL; ?>/brands.php"     style="color:#adb5bd;text-decoration:none;">Brands</a></li>
                    <li class="mb-1"><a href="<?php echo SITE_URL; ?>/about.php"      style="color:#adb5bd;text-decoration:none;">About Us</a></li>
                    <li class="mb-1"><a href="<?php echo SITE_URL; ?>/contact.php"    style="color:#adb5bd;text-decoration:none;">Contact</a></li>
                </ul>
            </div>

            <!-- Customer links -->
            <div class="col-lg-2 col-md-6">
                <h6 style="color:#fff;font-weight:700;border-bottom:2px solid #e63946;padding-bottom:8px;">My Account</h6>
                <ul class="list-unstyled small">
                    <li class="mb-1"><a href="<?php echo SITE_URL; ?>/login.php"            style="color:#adb5bd;text-decoration:none;">Login</a></li>
                    <li class="mb-1"><a href="<?php echo SITE_URL; ?>/register.php"         style="color:#adb5bd;text-decoration:none;">Register</a></li>
                    <li class="mb-1"><a href="<?php echo SITE_URL; ?>/customer/orders.php"  style="color:#adb5bd;text-decoration:none;">My Orders</a></li>
                    <li class="mb-1"><a href="<?php echo SITE_URL; ?>/cart.php"             style="color:#adb5bd;text-decoration:none;">My Cart</a></li>
                    <li class="mb-1"><a href="<?php echo SITE_URL; ?>/customer/profile.php" style="color:#adb5bd;text-decoration:none;">Profile</a></li>
                </ul>
            </div>

            <!-- Contact info -->
            <?php
                $footerSettings = isset($pdo) ? getSettings($pdo) : [];
                $footerAddress  = $footerSettings['shop_address'] ?? 'Mati, San Miguel, Zamboanga del Sur';
                $footerPhone    = $footerSettings['shop_phone'] ?? '+63 912 345 6789';
                $footerEmail    = $footerSettings['shop_email'] ?? 'info@motoshop.com';
            ?>
            <div class="col-lg-4 col-md-6">
                <h6 style="color:#fff;font-weight:700;border-bottom:2px solid #e63946;padding-bottom:8px;">Contact Us</h6>
                <ul class="list-unstyled small">
                    <li class="mb-2"><i class="fas fa-map-marker-alt me-2" style="color:#e63946;"></i><?php echo sanitize($footerAddress); ?></li>
                    <li class="mb-2"><i class="fas fa-phone me-2" style="color:#e63946;"></i><?php echo sanitize($footerPhone); ?></li>
                    <li class="mb-2"><i class="fas fa-envelope me-2" style="color:#e63946;"></i><?php echo sanitize($footerEmail); ?></li>
                    <li class="mb-2"><i class="fas fa-clock me-2" style="color:#e63946;"></i>Mon–Sat: 8:00 AM – 7:00 PM</li>
                </ul>
                <!-- GCash badge -->
                <div class="mt-2">
                    <span class="badge" style="background:#0070ba;">GCash Accepted</span>
                    <span class="badge bg-secondary ms-1">Cash on Delivery</span>
                </div>
            </div>

        </div><!-- /.row -->

        <hr style="border-color:#333; margin-top:2rem;">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-center small">
            <p class="mb-0">&copy; <?php echo date('Y'); ?> <?php echo SITE_NAME; ?>. All rights reserved.</p>
            <p class="mb-0 mt-2 mt-md-0">Developed with <i class="fas fa-heart" style="color:#e63946;"></i> for Filipino Riders</p>
        </div>
    </div>
</footer>

<!-- Bootstrap 5 JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
window.SITE_URL   = <?php echo json_encode(SITE_URL, JSON_UNESCAPED_SLASHES); ?>;
window.CSRF_TOKEN  = <?php echo json_encode(generateCSRFToken()); ?>;
</script>
<!-- Custom JS -->
<script src="<?php echo SITE_URL; ?>/assets/js/main.js"></script>
<script src="<?php echo SITE_URL; ?>/assets/js/autorefresh.js"></script>
</body>
</html>
