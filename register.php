<?php
/**
 * Employee Registration Page
 * Default role is strictly 'employee'; public registration cannot assign admin or security.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    $user = current_user();
    redirect(dashboard_path_for_role($user['role']));
}

$errors = [];
$formData = [
    'full_name' => '',
    'email' => '',
    'phone' => '',
    'department' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid security token. Please refresh the page and try again.';
    } else {
        $formData['full_name'] = trim((string) ($_POST['full_name'] ?? ''));
        $formData['email'] = strtolower(trim((string) ($_POST['email'] ?? '')));
        $formData['phone'] = normalize_phone((string) ($_POST['phone'] ?? ''));
        $formData['department'] = trim((string) ($_POST['department'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if ($formData['full_name'] === '' || strlen($formData['full_name']) < 2) {
            $errors[] = 'Full Name must be at least 2 characters.';
        }
        if (!is_valid_email($formData['email'])) {
            $errors[] = 'Please provide a valid email address.';
        }
        if (!is_valid_phone($formData['phone'])) {
            $errors[] = 'Please provide a valid 10 to 15 digit phone number.';
        }
        if ($formData['department'] === '') {
            $errors[] = 'Please select your department.';
        }
        if (strlen($password) < 6) {
            $errors[] = 'Password must be at least 6 characters long.';
        }
        if ($password !== $confirmPassword) {
            $errors[] = 'Password and Confirm Password do not match.';
        }

        if (empty($errors)) {
            $conn = get_db_connection();

            // Check duplicate email
            $chk = $conn->prepare("SELECT `user_id` FROM `users` WHERE `email` = ? LIMIT 1");
            $chk->bind_param('s', $formData['email']);
            $chk->execute();
            $chk->store_result();
            $exists = $chk->num_rows > 0;
            $chk->close();

            if ($exists) {
                $errors[] = 'An account with this email address is already registered.';
            } else {
                // Generate unique username from email local part
                $baseUser = preg_replace('/[^a-z0-9_]/', '', explode('@', $formData['email'])[0]);
                if ($baseUser === '') {
                    $baseUser = 'user';
                }
                $username = substr($baseUser, 0, 40) . '_' . substr(bin2hex(random_bytes(2)), 0, 4);

                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $defaultRole = 'employee'; // Strictly enforced server-side

                $ins = $conn->prepare(
                    "INSERT INTO `users` (`full_name`, `username`, `email`, `phone`, `password`, `department`, `role`, `is_active`, `must_change_password`)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 1, 0)"
                );
                $ins->bind_param(
                    'sssssss',
                    $formData['full_name'],
                    $username,
                    $formData['email'],
                    $formData['phone'],
                    $hashedPassword,
                    $formData['department'],
                    $defaultRole
                );
                $ins->execute();
                $ins->close();

                set_flash('success', 'Registration successful! You may now log in with your email (' . $formData['email'] . ').');
                redirect('login.php');
            }
        }
    }
}

$pageTitle = 'Employee Registration';
$layoutMode = 'public';
require_once __DIR__ . '/includes/header.php';
?>

<section class="auth-section">
    <div class="container">
        <div class="card auth-card auth-card-wide">
            <div class="auth-header">
                <span class="badge badge-teal">Employee Self-Registration</span>
                <h1>Create Employee Account</h1>
                <p>Registered accounts are assigned the <strong>Employee</strong> role to host visitors and manage approvals.</p>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <strong>Please fix the following errors:</strong>
                    <ul>
                        <?php foreach ($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="" data-validate novalidate>
                <?= csrf_field() ?>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="full_name">Full Name <span class="req">*</span></label>
                        <input
                            type="text"
                            id="full_name"
                            name="full_name"
                            class="form-control"
                            value="<?= e($formData['full_name']) ?>"
                            placeholder="e.g. Dr. Neha Joshi"
                            data-min-length="2"
                            required
                        >
                        <span class="field-error"></span>
                    </div>

                    <div class="form-group">
                        <label for="email">Email Address <span class="req">*</span></label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-control"
                            value="<?= e($formData['email']) ?>"
                            placeholder="name@institution.edu"
                            required
                        >
                        <span class="field-error"></span>
                    </div>

                    <div class="form-group">
                        <label for="phone">Phone Number <span class="req">*</span></label>
                        <input
                            type="tel"
                            id="phone"
                            name="phone"
                            class="form-control"
                            value="<?= e($formData['phone']) ?>"
                            placeholder="10-digit mobile number"
                            data-validate-phone
                            required
                        >
                        <span class="field-error"></span>
                    </div>

                    <div class="form-group">
                        <label for="department">Department <span class="req">*</span></label>
                        <select id="department" name="department" class="form-control" required>
                            <option value="">-- Select Department --</option>
                            <?php foreach (departments_list() as $dept): ?>
                                <?php if ($dept === 'Campus Security') continue; ?>
                                <option value="<?= e($dept) ?>" <?= $formData['department'] === $dept ? 'selected' : '' ?>>
                                    <?= e($dept) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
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
                                placeholder="Minimum 6 characters"
                                data-min-length="6"
                                required
                            >
                            <button type="button" class="password-toggle-btn" data-target="password">Show</button>
                        </div>
                        <span class="field-error"></span>
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">Confirm Password <span class="req">*</span></label>
                        <div class="password-wrap">
                            <input
                                type="password"
                                id="confirm_password"
                                name="confirm_password"
                                class="form-control"
                                placeholder="Re-enter password"
                                data-match="#password"
                                required
                            >
                            <button type="button" class="password-toggle-btn" data-target="confirm_password">Show</button>
                        </div>
                        <span class="field-error"></span>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-block mt-sm">Register Account</button>
            </form>

            <div class="auth-footer-links">
                Already have an account? <a href="<?= e(base_url('login.php')) ?>"><strong>Login here</strong></a>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
