<?php
/**
 * MotoShop – Authentication Functions
 * includes/auth.php
 */

/**
 * Attempt to log in a user.
 * Returns the user row array on success, false on failure.
 */
function login(PDO $pdo, string $email, string $password): array|false {
    try {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = :email AND status = 'active' LIMIT 1");
        $stmt->execute([':email' => strtolower(trim($email))]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            // Regenerate session ID to prevent session fixation
            session_regenerate_id(true);

            $_SESSION['user_id']   = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_email']= $user['email'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['user_avatar']= $user['avatar'] ?? '';
            $_SESSION['logged_in'] = true;
            $_SESSION['login_time']= time();

            return $user;
        }
    } catch (PDOException $e) {
        // Log silently
    }
    return false;
}

/**
 * Destroy the current session and redirect.
 */
function logout(string $redirect_url = SITE_URL . '/index.php'): void {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    session_destroy();
    header('Location: ' . $redirect_url);
    exit;
}

/**
 * Check whether a user is currently logged in.
 */
function isLoggedIn(): bool {
    return !empty($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;
}

/**
 * Require the user to be logged in; optionally enforce a specific role.
 * Redirects to the login page if not authenticated / authorised.
 */
function requireLogin(?string $role = null): void {
    if (!isLoggedIn()) {
        $current = urlencode($_SERVER['REQUEST_URI'] ?? '');
        redirect(SITE_URL . '/login.php?redirect=' . $current);
    }

    if ($role !== null && !hasRole($role)) {
        // Redirect based on actual role
        switch ($_SESSION['user_role']) {
            case ROLE_ADMIN:    redirect(SITE_URL . '/admin/index.php'); break;
            case ROLE_CASHIER:  redirect(SITE_URL . '/cashier/index.php'); break;
            case ROLE_RIDER:    redirect(SITE_URL . '/rider/index.php'); break;
            default:            redirect(SITE_URL . '/index.php'); break;
        }
    }
}

/**
 * Require the user to hold one of the given roles.
 * Pass an array of acceptable roles.
 */
function requireRole(array $roles): void {
    requireLogin();
    if (!in_array($_SESSION['user_role'] ?? '', $roles, true)) {
        switch ($_SESSION['user_role']) {
            case ROLE_ADMIN:    redirect(SITE_URL . '/admin/index.php'); break;
            case ROLE_CASHIER:  redirect(SITE_URL . '/cashier/index.php'); break;
            case ROLE_RIDER:    redirect(SITE_URL . '/rider/index.php'); break;
            default:            redirect(SITE_URL . '/index.php'); break;
        }
    }
}

/**
 * Fetch the full user record for the currently authenticated user.
 */
function getCurrentUser(PDO $pdo): ?array {
    if (!isLoggedIn()) return null;
    try {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $_SESSION['user_id']]);
        return $stmt->fetch() ?: null;
    } catch (PDOException $e) {
        return null;
    }
}

/**
 * Check whether the logged-in user holds a given role.
 */
function hasRole(string $role): bool {
    return isLoggedIn() && ($_SESSION['user_role'] ?? '') === $role;
}

/**
 * Return the current user's role or null.
 */
function currentRole(): ?string {
    return isLoggedIn() ? ($_SESSION['user_role'] ?? null) : null;
}
