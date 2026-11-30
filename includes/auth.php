<?php
/**
 * Authentication, Session Management, Remember-Me Cookie & RBAC
 * Visitor Gate Pass System
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

define('REMEMBER_COOKIE_NAME', 'vgps_remember');
define('REMEMBER_COOKIE_TTL', 60 * 60 * 24 * 30); // 30 days

/**
 * Start PHP session with secure cookie flags.
 */
function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443);

    $cookiePath = BASE_URL === '' ? '/' : BASE_URL . '/';

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $cookiePath,
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_name('vgps_session');
    session_start();
}

start_secure_session();

/**
 * Populate authenticated session for a user record.
 */
function login_user_session(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['user_id'];
    $_SESSION['full_name'] = (string) $user['full_name'];
    $_SESSION['email'] = (string) $user['email'];
    $_SESSION['department'] = (string) $user['department'];
    $_SESSION['role'] = (string) $user['role'];
    $_SESSION['must_change_password'] = (int) ($user['must_change_password'] ?? 0);
}

/**
 * Issue a secure selector:validator Remember Me cookie (never stores plaintext password).
 */
function set_remember_me_cookie(mysqli $conn, int $userId): void
{
    $selector = bin2hex(random_bytes(16));
    $validator = bin2hex(random_bytes(32));
    $hashedValidator = hash('sha256', $validator);
    $expiresAt = date('Y-m-d H:i:s', time() + REMEMBER_COOKIE_TTL);

    $stmt = $conn->prepare(
        "INSERT INTO `remember_tokens` (`user_id`, `selector`, `hashed_validator`, `expires_at`) VALUES (?, ?, ?, ?)"
    );
    $stmt->bind_param('isss', $userId, $selector, $hashedValidator, $expiresAt);
    $stmt->execute();
    $stmt->close();

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443);
    $cookiePath = BASE_URL === '' ? '/' : BASE_URL . '/';

    setcookie(REMEMBER_COOKIE_NAME, $selector . ':' . $validator, [
        'expires' => time() + REMEMBER_COOKIE_TTL,
        'path' => $cookiePath,
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/**
 * Revoke Remember Me cookie & DB token if present.
 */
function clear_remember_me_cookie(?mysqli $conn = null): void
{
    if (!empty($_COOKIE[REMEMBER_COOKIE_NAME])) {
        $parts = explode(':', (string) $_COOKIE[REMEMBER_COOKIE_NAME], 2);
        $selector = $parts[0] ?? '';
        if ($selector !== '' && $conn instanceof mysqli) {
            $stmt = $conn->prepare("DELETE FROM `remember_tokens` WHERE `selector` = ?");
            $stmt->bind_param('s', $selector);
            $stmt->execute();
            $stmt->close();
        }
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443);
    $cookiePath = BASE_URL === '' ? '/' : BASE_URL . '/';

    setcookie(REMEMBER_COOKIE_NAME, '', [
        'expires' => time() - 3600,
        'path' => $cookiePath,
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    unset($_COOKIE[REMEMBER_COOKIE_NAME]);
}

/**
 * Attempt automatic session restoration via Remember Me cookie.
 */
function attempt_remember_login(): void
{
    if (!empty($_SESSION['user_id']) || empty($_COOKIE[REMEMBER_COOKIE_NAME])) {
        return;
    }

    $rawCookie = (string) $_COOKIE[REMEMBER_COOKIE_NAME];
    $parts = explode(':', $rawCookie, 2);
    if (count($parts) !== 2) {
        clear_remember_me_cookie();
        return;
    }

    [$selector, $validator] = $parts;
    if (!ctype_xdigit($selector) || !ctype_xdigit($validator)) {
        clear_remember_me_cookie();
        return;
    }

    try {
        $conn = get_db_connection();
        $stmt = $conn->prepare(
            "SELECT rt.token_id, rt.hashed_validator, rt.expires_at,
                    u.user_id, u.full_name, u.email, u.department, u.role, u.is_active, u.must_change_password
             FROM `remember_tokens` rt
             INNER JOIN `users` u ON rt.user_id = u.user_id
             WHERE rt.selector = ?
             LIMIT 1"
        );
        $stmt->bind_param('s', $selector);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();

        if (!$row || strtotime($row['expires_at']) < time() || (int) $row['is_active'] !== 1) {
            clear_remember_me_cookie($conn);
            return;
        }

        $calcHash = hash('sha256', $validator);
        if (!hash_equals($row['hashed_validator'], $calcHash)) {
            // Possible token theft — remove selector
            clear_remember_me_cookie($conn);
            return;
        }

        // Valid token: log in and rotate validator
        login_user_session($row);

        $newValidator = bin2hex(random_bytes(32));
        $newHash = hash('sha256', $newValidator);
        $newExpires = date('Y-m-d H:i:s', time() + REMEMBER_COOKIE_TTL);
        $upd = $conn->prepare("UPDATE `remember_tokens` SET `hashed_validator` = ?, `expires_at` = ? WHERE `token_id` = ?");
        $upd->bind_param('ssi', $newHash, $newExpires, $row['token_id']);
        $upd->execute();
        $upd->close();

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? null) == 443);
        $cookiePath = BASE_URL === '' ? '/' : BASE_URL . '/';

        setcookie(REMEMBER_COOKIE_NAME, $selector . ':' . $newValidator, [
            'expires' => time() + REMEMBER_COOKIE_TTL,
            'path' => $cookiePath,
            'domain' => '',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    } catch (Throwable $e) {
        error_log('Remember-me auto login error: ' . $e->getMessage());
    }
}

attempt_remember_login();

/**
 * Determine whether a user is currently authenticated.
 */
function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

/**
 * Return current authenticated user array or null.
 */
function current_user(): ?array
{
    if (!is_logged_in()) {
        return null;
    }

    return [
        'user_id' => (int) $_SESSION['user_id'],
        'full_name' => (string) ($_SESSION['full_name'] ?? ''),
        'email' => (string) ($_SESSION['email'] ?? ''),
        'department' => (string) ($_SESSION['department'] ?? ''),
        'role' => (string) ($_SESSION['role'] ?? ''),
        'must_change_password' => (int) ($_SESSION['must_change_password'] ?? 0),
    ];
}

/**
 * Return relative dashboard path for a role.
 */
function dashboard_path_for_role(string $role): string
{
    return match ($role) {
        'admin' => 'admin/dashboard.php',
        'employee' => 'employee/dashboard.php',
        'security' => 'security/dashboard.php',
        default => 'index.php',
    };
}

/**
 * Require an authenticated user, redirecting to login otherwise.
 */
function require_login(): array
{
    if (!is_logged_in()) {
        set_flash('warning', 'Please log in to access that page.');
        redirect('login.php');
    }

    // Verify user is still active in DB
    $conn = get_db_connection();
    $uid = (int) $_SESSION['user_id'];
    $stmt = $conn->prepare("SELECT `user_id`, `full_name`, `email`, `department`, `role`, `is_active`, `must_change_password` FROM `users` WHERE `user_id` = ? LIMIT 1");
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user || (int) $user['is_active'] !== 1) {
        clear_remember_me_cookie($conn);
        $_SESSION = [];
        session_destroy();
        start_secure_session();
        set_flash('danger', 'Your account is inactive or no longer exists.');
        redirect('login.php');
    }

    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['email'] = $user['email'];
    $_SESSION['department'] = $user['department'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['must_change_password'] = (int) $user['must_change_password'];

    return current_user();
}

/**
 * Enforce role-based authorization on protected pages.
 */
function require_role(array $allowedRoles): array
{
    $user = require_login();

    if (!in_array($user['role'], $allowedRoles, true)) {
        http_response_code(403);
        $dashUrl = base_url(dashboard_path_for_role($user['role']));
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">'
            . '<title>403 Access Denied - ' . e(APP_NAME) . '</title>'
            . '<link rel="stylesheet" href="' . e(base_url('assets/css/style.css')) . '"></head>'
            . '<body class="auth-body"><div class="card error-box">'
            . '<span class="badge badge-danger">403 Forbidden</span>'
            . '<h1>Access Denied</h1>'
            . '<p>Your current role (<strong>' . e(ucfirst($user['role'])) . '</strong>) is not authorized to access this page or action.</p>'
            . '<div class="form-actions"><a class="btn btn-primary" href="' . e($dashUrl) . '">Return to Your Dashboard</a>'
            . '<a class="btn btn-outline" href="' . e(base_url('index.php')) . '">Home</a></div>'
            . '</div></body></html>';
        exit;
    }

    return $user;
}
