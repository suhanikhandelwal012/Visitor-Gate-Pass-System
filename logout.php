<?php
/**
 * Logout Handler - Destroys PHP session and revokes Remember Me cookie/token.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

try {
    $conn = get_db_connection();
    clear_remember_me_cookie($conn);
} catch (Throwable $e) {
    clear_remember_me_cookie(null);
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        (bool) $params['secure'],
        (bool) $params['httponly']
    );
}

session_destroy();
start_secure_session();
set_flash('info', 'You have been logged out securely.');
redirect('login.php');
