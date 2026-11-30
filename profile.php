<?php
/**
 * User Profile & Password Management Page
 * Allows any authenticated user to update contact details and change password.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = require_login();
$conn = get_db_connection();

$stmt = $conn->prepare("SELECT `user_id`, `full_name`, `username`, `email`, `phone`, `department`, `role`, `password`, `must_change_password` FROM `users` WHERE `user_id` = ? LIMIT 1");
$stmt->bind_param('i', $user['user_id']);
$stmt->execute();
$userRow = $stmt->get_result()->fetch_assoc();
$stmt->close();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid security token.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'update_profile') {
            $fullName = trim((string) ($_POST['full_name'] ?? ''));
            $phone = normalize_phone((string) ($_POST['phone'] ?? ''));
            $department = trim((string) ($_POST['department'] ?? ''));

            if (strlen($fullName) < 2) $errors[] = 'Full Name must be at least 2 characters.';
            if (!is_valid_phone($phone)) $errors[] = 'Enter a valid 10 to 15 digit phone number.';
            if ($department === '') $errors[] = 'Department is required.';

            if (empty($errors)) {
                $upd = $conn->prepare("UPDATE `users` SET `full_name` = ?, `phone` = ?, `department` = ? WHERE `user_id` = ?");
                $upd->bind_param('sssi', $fullName, $phone, $department, $user['user_id']);
                $upd->execute();
                $upd->close();

                $_SESSION['full_name'] = $fullName;
                $_SESSION['department'] = $department;
                set_flash('success', 'Profile details updated successfully.');
                redirect('profile.php');
            }
        } elseif ($action === 'change_password') {
            $currentPassword = (string) ($_POST['current_password'] ?? '');
            $newPassword = (string) ($_POST['new_password'] ?? '');
            $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

            if (!password_verify($currentPassword, $userRow['password'])) {
                $errors[] = 'Current password is incorrect.';
            }
            if (strlen($newPassword) < 6) {
                $errors[] = 'New password must be at least 6 characters long.';
            }
            if ($newPassword !== $confirmPassword) {
                $errors[] = 'New password and confirm password do not match.';
            }

            if (empty($errors)) {
                $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $upd = $conn->prepare("UPDATE `users` SET `password` = ?, `must_change_password` = 0 WHERE `user_id` = ?");
                $upd->bind_param('si', $newHash, $user['user_id']);
                $upd->execute();
                $upd->close();

                $_SESSION['must_change_password'] = 0;
                set_flash('success', 'Password changed successfully.');
                redirect('profile.php');
            }
        }
    }
}

$pageTitle = 'My Profile & Security';
$layoutMode = 'dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <ul>
            <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h2>Account Details</h2>
            <span class="badge <?= e(status_badge_class($userRow['role'])) ?>"><?= e(ucfirst($userRow['role'])) ?></span>
        </div>
        <form method="POST" action="" data-validate novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_profile">

            <div class="form-group">
                <label>Email Address</label>
                <input type="email" class="form-control" value="<?= e($userRow['email']) ?>" disabled>
            </div>
            <div class="form-group">
                <label>Username</label>
                <input type="text" class="form-control" value="<?= e($userRow['username'] ?: '—') ?>" disabled>
            </div>
            <div class="form-group">
                <label for="full_name">Full Name <span class="req">*</span></label>
                <input type="text" id="full_name" name="full_name" class="form-control" value="<?= e($userRow['full_name']) ?>" data-min-length="2" required>
                <span class="field-error"></span>
            </div>
            <div class="form-group">
                <label for="phone">Phone Number <span class="req">*</span></label>
                <input type="tel" id="phone" name="phone" class="form-control" value="<?= e($userRow['phone']) ?>" data-validate-phone required>
                <span class="field-error"></span>
            </div>
            <div class="form-group">
                <label for="department">Department <span class="req">*</span></label>
                <select id="department" name="department" class="form-control" required>
                    <?php foreach (departments_list() as $dept): ?>
                        <option value="<?= e($dept) ?>" <?= $userRow['department'] === $dept ? 'selected' : '' ?>><?= e($dept) ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="field-error"></span>
            </div>

            <button type="submit" class="btn btn-primary">Save Profile</button>
        </form>
    </div>

    <div class="card">
        <div class="card-header">
            <h2>Change Password</h2>
            <?php if ((int) $userRow['must_change_password'] === 1): ?>
                <span class="badge badge-warning">Action Required</span>
            <?php endif; ?>
        </div>
        <form method="POST" action="" data-validate novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="change_password">

            <div class="form-group">
                <label for="current_password">Current Password <span class="req">*</span></label>
                <input type="password" id="current_password" name="current_password" class="form-control" required>
                <span class="field-error"></span>
            </div>
            <div class="form-group">
                <label for="new_password">New Password <span class="req">*</span></label>
                <input type="password" id="new_password" name="new_password" class="form-control" data-min-length="6" required>
                <span class="field-error"></span>
            </div>
            <div class="form-group">
                <label for="confirm_password">Confirm New Password <span class="req">*</span></label>
                <input type="password" id="confirm_password" name="confirm_password" class="form-control" data-match="#new_password" required>
                <span class="field-error"></span>
            </div>

            <button type="submit" class="btn btn-teal">Update Password</button>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
