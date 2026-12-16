<?php
require_once __DIR__ . '/../config/config.php';
$cartCount  = isLoggedIn() ? getCartCount($pdo, (int)$_SESSION['user_id']) : getCartCount($pdo, session_id());
$currentUser = isLoggedIn() ? getCurrentUser($pdo) : null;
$currentUri  = $_SERVER['REQUEST_URI'] ?? '';
function navActive(string $path): string {
    global $currentUri;
    return str_contains($currentUri, $path) ? 'active' : '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($pageTitle) ? sanitize($pageTitle) . ' — ' : ''; ?><?php echo SITE_NAME; ?></title>

    <!-- Bootstrap 5 -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?php echo SITE_URL; ?>/assets/css/style.css">

    <style>
        :root {
            --ms-black:    #1a1a1a;
            --ms-dark:     #2d2d2d;
            --ms-red:      #e63946;
            --ms-red-dark: #c1121f;
            --ms-white:    #ffffff;
        }
        body { background: #f8f9fa; }

        /* ── Topbar ── */
        .topbar { background: var(--ms-black); color: #adb5bd; font-size: .82rem; padding: 5px 0; }
        .topbar a { color: #adb5bd; text-decoration: none; }
        .topbar a:hover { color: var(--ms-white); }

        /* ── Navbar ── */
        .main-navbar {
            background: var(--ms-dark);
            padding: 0;
            box-shadow: 0 2px 10px rgba(0,0,0,.4);
            position: sticky; top: 0; z-index: 1030;
        }
        .navbar-brand { padding: 10px 0; }
        .navbar-brand .brand-icon { color: var(--ms-red); font-size: 2rem; }
        .navbar-brand .brand-text { color: var(--ms-white); font-size: 1.3rem; font-weight: 700; line-height: 1.1; }
        .navbar-brand .brand-sub  { color: #adb5bd; font-size: .7rem; letter-spacing: 2px; text-transform: uppercase; }

        .main-navbar .nav-link {
            color: #ccc !important;
            font-weight: 500;
            padding: 1.1rem .9rem !important;
            transition: color .2s, border-bottom .2s;
            border-bottom: 3px solid transparent;
        }
        .main-navbar .nav-link:hover,
        .main-navbar .nav-link.active {
            color: var(--ms-white) !important;
            border-bottom-color: var(--ms-red);
        }

        /* ── Search ── */
        .search-form .form-control {
            border: none;
            border-radius: 25px 0 0 25px;
            background: #3d3d3d;
            color: var(--ms-white);
        }
        .search-form .form-control::placeholder { color: #888; }
        .search-form .btn-search {
            background: var(--ms-red);
            border: none;
            border-radius: 0 25px 25px 0;
            color: var(--ms-white);
            padding: 0 15px;
        }
        .search-form .btn-search:hover { background: var(--ms-red-dark); }

        /* ── Cart / Icons ── */
        .nav-icon-btn {
            color: #ccc;
            text-decoration: none;
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 44px; height: 44px;
            border-radius: 50%;
            transition: background .2s, color .2s;
        }
        .nav-icon-btn:hover { background: rgba(255,255,255,.1); color: var(--ms-white); }
        .nav-icon-btn .badge {
            position: absolute;
            top: 2px; right: 2px;
            font-size: .6rem;
            background: var(--ms-red);
        }

        /* ── Dropdown ── */
        .navbar .dropdown-menu {
            background: var(--ms-dark);
            border: 1px solid #444;
            margin-top: 0;
        }
        .navbar .dropdown-item { color: #ccc; }
        .navbar .dropdown-item:hover { background: var(--ms-red); color: var(--ms-white); }
        .navbar .dropdown-divider { border-color: #444; }

        .navbar-toggler { border-color: #666; }
        .navbar-toggler-icon { filter: invert(1); }

        @media (max-width: 991.98px) {
            .search-form { margin: .5rem 0; width: 100%; }
        }
    </style>
</head>
<body>

<!-- ── Topbar ── -->
<div class="topbar d-none d-md-block">
    <div class="container d-flex justify-content-between align-items-center">
        <div>
            <i class="fa fa-phone me-1"></i> +63 912 345 6789
            <span class="mx-2">|</span>
            <i class="fa fa-envelope me-1"></i> info@motoshop.com
        </div>
        <div>
            <a href="#"><i class="fab fa-facebook-f me-2"></i></a>
            <a href="#"><i class="fab fa-instagram me-2"></i></a>
            <a href="#"><i class="fab fa-twitter"></i></a>
        </div>
    </div>
</div>

<!-- ── Main Navbar ── -->
<nav class="navbar navbar-expand-lg main-navbar">
    <div class="container">

        <!-- Brand / Logo -->
        <a class="navbar-brand d-flex align-items-center gap-2 text-decoration-none" href="<?php echo SITE_URL; ?>/index.php">
            <i class="fas fa-motorcycle brand-icon"></i>
            <div>
                <div class="brand-text"><?php echo SITE_NAME; ?></div>
                <div class="brand-sub">Parts &amp; Accessories</div>
            </div>
        </a>

        <button class="navbar-toggler ms-auto me-2" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNav">

            <!-- Nav links -->
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link <?php echo navActive('/index.php'); ?>"      href="<?php echo SITE_URL; ?>/index.php">Home</a></li>
                <li class="nav-item"><a class="nav-link <?php echo navActive('/products'); ?>"       href="<?php echo SITE_URL; ?>/products.php">Products</a></li>
                <li class="nav-item"><a class="nav-link <?php echo navActive('/categories'); ?>"     href="<?php echo SITE_URL; ?>/categories.php">Categories</a></li>
                <li class="nav-item"><a class="nav-link <?php echo navActive('/brands'); ?>"         href="<?php echo SITE_URL; ?>/brands.php">Brands</a></li>
                <li class="nav-item"><a class="nav-link <?php echo navActive('/about'); ?>"          href="<?php echo SITE_URL; ?>/about.php">About</a></li>
                <li class="nav-item"><a class="nav-link <?php echo navActive('/contact'); ?>"        href="<?php echo SITE_URL; ?>/contact.php">Contact</a></li>
            </ul>

            <!-- Search -->
            <form class="search-form d-flex me-3" action="<?php echo SITE_URL; ?>/products.php" method="GET">
                <input class="form-control" type="search" name="q" placeholder="Search parts…"
                       value="<?php echo sanitize($_GET['q'] ?? ''); ?>">
                <button class="btn-search" type="submit"><i class="fa fa-search"></i></button>
            </form>

            <!-- Cart icon -->
            <a href="<?php echo SITE_URL; ?>/cart.php" class="nav-icon-btn me-1" title="Cart">
                <i class="fas fa-shopping-cart fa-lg"></i>
                <?php if ($cartCount > 0): ?>
                    <span class="badge rounded-pill"><?php echo $cartCount; ?></span>
                <?php endif; ?>
            </a>

            <!-- Account -->
            <?php if (isLoggedIn()): ?>
                <div class="me-2">
                    <?php include __DIR__ . '/notification-bell.php'; ?>
                </div>
                <div class="dropdown">
                    <a href="#" class="nav-icon-btn" id="accountDrop" data-bs-toggle="dropdown" aria-expanded="false" title="Account">
                        <?php if (!empty($currentUser['avatar'])): ?>
                            <img src="<?php echo UPLOAD_URL . 'avatars/' . htmlspecialchars($currentUser['avatar']); ?>"
                                 class="rounded-circle" width="32" height="32" style="object-fit:cover;" alt="Avatar">
                        <?php else: ?>
                            <i class="fas fa-user-circle fa-lg"></i>
                        <?php endif; ?>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="accountDrop">
                        <li><h6 class="dropdown-header text-muted"><?php echo sanitize($_SESSION['user_name']); ?></h6></li>
                        <li><hr class="dropdown-divider"></li>
                        <?php if (hasRole(ROLE_ADMIN)): ?>
                            <li><a class="dropdown-item" href="<?php echo SITE_URL; ?>/admin/index.php"><i class="fas fa-tachometer-alt me-2"></i>Admin Panel</a></li>
                        <?php elseif (hasRole(ROLE_CASHIER)): ?>
                            <li><a class="dropdown-item" href="<?php echo SITE_URL; ?>/cashier/index.php"><i class="fas fa-cash-register me-2"></i>Cashier Panel</a></li>
                        <?php elseif (hasRole(ROLE_RIDER)): ?>
                            <li><a class="dropdown-item" href="<?php echo SITE_URL; ?>/rider/index.php"><i class="fas fa-motorcycle me-2"></i>Rider Panel</a></li>
                        <?php else: ?>
                            <li><a class="dropdown-item" href="<?php echo SITE_URL; ?>/customer/profile.php"><i class="fas fa-user me-2"></i>My Profile</a></li>
                            <li><a class="dropdown-item" href="<?php echo SITE_URL; ?>/customer/orders.php"><i class="fas fa-box me-2"></i>My Orders</a></li>
                        <?php endif; ?>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="<?php echo SITE_URL; ?>/logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                    </ul>
                </div>
            <?php else: ?>
                <a href="<?php echo SITE_URL; ?>/login.php" class="btn btn-sm btn-outline-light me-1">Login</a>
                <a href="<?php echo SITE_URL; ?>/register.php" class="btn btn-sm" style="background:var(--ms-red);color:#fff;">Register</a>
            <?php endif; ?>

        </div><!-- /.navbar-collapse -->
    </div>
</nav>

<!-- ── Page content wrapper ── -->
<main class="py-4">
    <div class="container">
        <?php renderFlash(); ?>
