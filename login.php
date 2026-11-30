<?php
/**
 * Login Page - Role-Based Authentication with Remember Me Cookie
 * Visitor Gate Pass System
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    $user = current_user();
    redirect(dashboard_path_for_role($user['role']));
}

$errors = [];
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid security token. Please refresh the page and try again.';
    } else {
        $identifier = trim((string) ($_POST['identifier'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $rememberMe = !empty($_POST['remember_me']);

        if ($identifier === '') {
            $errors[] = 'Please enter your email address or username.';
        }
        if ($password === '') {
            $errors[] = 'Please enter your password.';
        }

        if (empty($errors)) {
            $conn = get_db_connection();
            $stmt = $conn->prepare(
                "SELECT `user_id`, `full_name`, `username`, `email`, `password`, `department`, `role`, `is_active`, `must_change_password`
                 FROM `users`
                 WHERE `email` = ? OR `username` = ?
                 LIMIT 1"
            );
            $stmt->bind_param('ss', $identifier, $identifier);
            $stmt->execute();
            $userRow = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$userRow || !password_verify($password, $userRow['password'])) {
                $errors[] = 'Invalid email/username or password.';
            } elseif ((int) $userRow['is_active'] !== 1) {
                $errors[] = 'Your account has been deactivated. Please contact the Administrator.';
            } else {
                login_user_session($userRow);

                if ($rememberMe) {
                    set_remember_me_cookie($conn, (int) $userRow['user_id']);
                }

                set_flash('success', 'Welcome back, ' . $userRow['full_name'] . '.');
                redirect(dashboard_path_for_role($userRow['role']));
            }
        }
    }
}

$pageTitle = 'Login';
$layoutMode = 'public';
require_once __DIR__ . '/includes/header.php';
?>

<section class="auth-section">
    <div class="container">
        <div class="card auth-card">
            <div class="auth-header">
                <span class="badge badge-navy">Authorized Portal Access</span>
                <h1>Sign In to Your Account</h1>
                <p>Access Administrator, Employee, or Security Personnel dashboards.</p>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <?php foreach ($errors as $err): ?>
                        <div><?= e($err) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="" data-validate novalidate>
                <?= csrf_field() ?>

                <div class="form-group">
                    <label for="identifier">Email Address or Username <span class="req">*</span></label>
                    <input
                        type="text"
                        id="identifier"
                        name="identifier"
                        class="form-control"
                        value="<?= e($identifier) ?>"
                        placeholder="e.g. admin@vgps.edu or admin"
                        required
                        autocomplete="username"
                    >
                    <span class="field-error"></span>
                </div>

                <div class="form-group">
                    <label for="password">Password <span class="req">*</span></label>
                    <div class="password-wrap">
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control"
                            placeholder="Enter your password"
                            required
                            autocomplete="current-password"
                        >
                        <button type="button" class="password-toggle-btn" data-target="password">Show</button>
                    </div>
                    <span class="field-error"></span>
                </div>

                <div class="checkbox-row">
                    <label class="checkbox-label">
                        <input type="checkbox" name="remember_me" value="1">
                        <span>Remember me for 30 days</span>
                    </label>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Login</button>
            </form>

            <div class="auth-footer-links">
                <p class="mb-sm">New employee? <a href="<?= e(base_url('register.php')) ?>"><strong>Register an Employee Account</strong></a></p>
                <p class="mb-0">Are you a visitor? <a href="<?= e(base_url('visitor_entry.php')) ?>">Submit a Visit Request</a></p>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
