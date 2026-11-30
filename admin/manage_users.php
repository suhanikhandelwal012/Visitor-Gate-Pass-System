<?php
/**
 * Administrator - Manage Registered Users (Full CRUD)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$admin = require_role(['admin']);
$conn = get_db_connection();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Invalid security token.');
        redirect('admin/manage_users.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create') {
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $username = strtolower(trim((string) ($_POST['username'] ?? '')));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $phone = normalize_phone((string) ($_POST['phone'] ?? ''));
        $department = trim((string) ($_POST['department'] ?? ''));
        $role = (string) ($_POST['role'] ?? 'employee');
        $password = (string) ($_POST['password'] ?? '');

        if (strlen($fullName) < 2) $errors[] = 'Full name is required.';
        if ($username === '' || !preg_match('/^[a-z0-9_.-]{3,40}$/', $username)) {
            $errors[] = 'Username must be 3-40 characters (letters, numbers, _, ., -).';
        }
        if (!is_valid_email($email)) $errors[] = 'Valid email is required.';
        if (!is_valid_phone($phone)) $errors[] = 'Valid 10-15 digit phone number is required.';
        if ($department === '') $errors[] = 'Department is required.';
        if (!in_array($role, ['admin', 'employee', 'security'], true)) $errors[] = 'Invalid role.';
        if (strlen($password) < 6) $errors[] = 'Password must be at least 6 characters.';

        if (empty($errors)) {
            $chk = $conn->prepare("SELECT `user_id` FROM `users` WHERE `email` = ? OR `username` = ? LIMIT 1");
            $chk->bind_param('ss', $email, $username);
            $chk->execute();
            $chk->store_result();
            $dup = $chk->num_rows > 0;
            $chk->close();

            if ($dup) {
                $errors[] = 'Email or username already exists.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $ins = $conn->prepare(
                    "INSERT INTO `users` (`full_name`, `username`, `email`, `phone`, `password`, `department`, `role`, `is_active`, `must_change_password`)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 1, 0)"
                );
                $ins->bind_param('sssssss', $fullName, $username, $email, $phone, $hash, $department, $role);
                $ins->execute();
                $ins->close();
                set_flash('success', "User '{$fullName}' ({$role}) created successfully.");
                redirect('admin/manage_users.php');
            }
        }
    } elseif ($action === 'update') {
        $targetId = (int) ($_POST['user_id'] ?? 0);
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $phone = normalize_phone((string) ($_POST['phone'] ?? ''));
        $department = trim((string) ($_POST['department'] ?? ''));
        $role = (string) ($_POST['role'] ?? 'employee');
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $newPassword = (string) ($_POST['new_password'] ?? '');

        if ($targetId <= 0 || strlen($fullName) < 2 || !is_valid_phone($phone) || $department === '' || !in_array($role, ['admin', 'employee', 'security'], true)) {
            set_flash('danger', 'Invalid input while updating user.');
            redirect('admin/manage_users.php');
        }
        if ($targetId === $admin['user_id'] && ($isActive === 0 || $role !== 'admin')) {
            set_flash('danger', 'You cannot deactivate your own account or remove your own Administrator role.');
            redirect('admin/manage_users.php');
        }

        if ($newPassword !== '') {
            if (strlen($newPassword) < 6) {
                set_flash('danger', 'New password must be at least 6 characters.');
                redirect('admin/manage_users.php');
            }
            $hash = password_hash($newPassword, PASSWORD_DEFAULT);
            $upd = $conn->prepare(
                "UPDATE `users` SET `full_name` = ?, `phone` = ?, `department` = ?, `role` = ?, `is_active` = ?, `password` = ?, `must_change_password` = 0 WHERE `user_id` = ?"
            );
            $upd->bind_param('ssssisi', $fullName, $phone, $department, $role, $isActive, $hash, $targetId);
        } else {
            $upd = $conn->prepare(
                "UPDATE `users` SET `full_name` = ?, `phone` = ?, `department` = ?, `role` = ?, `is_active` = ? WHERE `user_id` = ?"
            );
            $upd->bind_param('ssssii', $fullName, $phone, $department, $role, $isActive, $targetId);
        }
        $upd->execute();
        $upd->close();
        set_flash('success', "User '{$fullName}' updated.");
        redirect('admin/manage_users.php');
    } elseif ($action === 'delete') {
        $targetId = (int) ($_POST['user_id'] ?? 0);
        if ($targetId <= 0 || $targetId === $admin['user_id']) {
            set_flash('danger', 'Cannot delete your own active administrator account.');
            redirect('admin/manage_users.php');
        }

        try {
            $del = $conn->prepare("DELETE FROM `users` WHERE `user_id` = ?");
            $del->bind_param('i', $targetId);
            $del->execute();
            $del->close();
            set_flash('success', 'User deleted successfully.');
        } catch (mysqli_sql_exception $e) {
            set_flash('warning', 'Cannot delete user because they are linked to existing visit requests or approvals. You can edit and deactivate the account instead.');
        }
        redirect('admin/manage_users.php');
    }
}

$search = trim((string) ($_GET['q'] ?? ''));
$roleFilter = trim((string) ($_GET['role'] ?? 'All'));

$whereClauses = [];
$types = '';
$params = [];

if ($roleFilter !== 'All' && in_array($roleFilter, ['admin', 'employee', 'security'], true)) {
    $whereClauses[] = "`role` = ?";
    $types .= 's';
    $params[] = $roleFilter;
}
if ($search !== '') {
    $whereClauses[] = "(`full_name` LIKE ? OR `email` LIKE ? OR `username` LIKE ? OR `department` LIKE ?)";
    $like = '%' . $search . '%';
    $types .= 'ssss';
    array_push($params, $like, $like, $like, $like);
}

$whereSql = !empty($whereClauses) ? ('WHERE ' . implode(' AND ', $whereClauses)) : '';
$stmt = $conn->prepare("SELECT * FROM `users` {$whereSql} ORDER BY `role` ASC, `full_name` ASC");
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$pageTitle = 'Manage Users';
$layoutMode = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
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

<div class="card mb-lg">
    <div class="card-header">
        <h2>Registered System Users (<?= e((string) count($users)) ?>)</h2>
        <button type="button" class="btn btn-teal btn-sm" data-modal-open="modal-create-user">+ Add New User</button>
    </div>

    <form method="GET" action="" class="filter-bar">
        <div class="filter-item">
            <label for="q">Search Name / Email / Username / Department</label>
            <input type="text" id="q" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Search users...">
        </div>
        <div class="filter-item" style="max-width: 190px;">
            <label for="role">Role</label>
            <select id="role" name="role" class="form-control">
                <option value="All" <?= $roleFilter === 'All' ? 'selected' : '' ?>>All Roles</option>
                <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>Administrator</option>
                <option value="employee" <?= $roleFilter === 'employee' ? 'selected' : '' ?>>Employee</option>
                <option value="security" <?= $roleFilter === 'security' ? 'selected' : '' ?>>Security Personnel</option>
            </select>
        </div>
        <div>
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="<?= e(base_url('admin/manage_users.php')) ?>" class="btn btn-outline">Reset</a>
        </div>
    </form>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Name &amp; Username</th>
                    <th>Email &amp; Phone</th>
                    <th>Department</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td>
                            <strong><?= e($u['full_name']) ?></strong>
                            <div class="text-sm text-muted"><code><?= e($u['username'] ?: '—') ?></code></div>
                        </td>
                        <td>
                            <?= e($u['email']) ?>
                            <div class="text-sm text-muted"><?= e($u['phone']) ?></div>
                        </td>
                        <td><?= e($u['department']) ?></td>
                        <td><span class="badge <?= e(status_badge_class($u['role'])) ?>"><?= e(ucfirst($u['role'])) ?></span></td>
                        <td>
                            <span class="badge <?= (int) $u['is_active'] === 1 ? 'badge-success' : 'badge-danger' ?>">
                                <?= (int) $u['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                            </span>
                        </td>
                        <td>
                            <div class="action-group">
                                <button type="button" class="btn btn-outline btn-sm" data-modal-open="modal-edit-<?= e((string) $u['user_id']) ?>">Edit</button>
                                <?php if ((int) $u['user_id'] !== $admin['user_id']): ?>
                                    <form method="POST" action="" data-confirm="Delete user <?= e($u['full_name']) ?>?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="user_id" value="<?= e((string) $u['user_id']) ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Create User Modal -->
<div class="modal-overlay" id="modal-create-user">
    <div class="modal-box">
        <div class="modal-header">
            <h3>Add New User</h3>
            <button type="button" class="modal-close" data-modal-close>&times;</button>
        </div>
        <form method="POST" action="" data-validate novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="form-grid">
                <div class="form-group">
                    <label for="new_full_name">Full Name <span class="req">*</span></label>
                    <input type="text" id="new_full_name" name="full_name" class="form-control" data-min-length="2" required>
                    <span class="field-error"></span>
                </div>
                <div class="form-group">
                    <label for="new_username">Username <span class="req">*</span></label>
                    <input type="text" id="new_username" name="username" class="form-control" data-min-length="3" required>
                    <span class="field-error"></span>
                </div>
                <div class="form-group">
                    <label for="new_email">Email <span class="req">*</span></label>
                    <input type="email" id="new_email" name="email" class="form-control" required>
                    <span class="field-error"></span>
                </div>
                <div class="form-group">
                    <label for="new_phone">Phone <span class="req">*</span></label>
                    <input type="tel" id="new_phone" name="phone" class="form-control" data-validate-phone required>
                    <span class="field-error"></span>
                </div>
                <div class="form-group">
                    <label for="new_department">Department <span class="req">*</span></label>
                    <select id="new_department" name="department" class="form-control" required>
                        <option value="">-- Select --</option>
                        <?php foreach (departments_list() as $dept): ?>
                            <option value="<?= e($dept) ?>"><?= e($dept) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="field-error"></span>
                </div>
                <div class="form-group">
                    <label for="new_role">Role <span class="req">*</span></label>
                    <select id="new_role" name="role" class="form-control" required>
                        <option value="employee">Employee</option>
                        <option value="security">Security Personnel</option>
                        <option value="admin">Administrator</option>
                    </select>
                    <span class="field-error"></span>
                </div>
                <div class="form-group full-width">
                    <label for="new_password">Initial Password <span class="req">*</span></label>
                    <input type="password" id="new_password" name="password" class="form-control" data-min-length="6" required>
                    <span class="field-error"></span>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Create User</button>
                <button type="button" class="btn btn-outline" data-modal-close>Cancel</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit User Modals -->
<?php foreach ($users as $u): ?>
    <div class="modal-overlay" id="modal-edit-<?= e((string) $u['user_id']) ?>">
        <div class="modal-box">
            <div class="modal-header">
                <h3>Edit User: <?= e($u['full_name']) ?></h3>
                <button type="button" class="modal-close" data-modal-close>&times;</button>
            </div>
            <form method="POST" action="" data-validate novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="user_id" value="<?= e((string) $u['user_id']) ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Full Name <span class="req">*</span></label>
                        <input type="text" name="full_name" class="form-control" value="<?= e($u['full_name']) ?>" data-min-length="2" required>
                        <span class="field-error"></span>
                    </div>
                    <div class="form-group">
                        <label>Phone <span class="req">*</span></label>
                        <input type="tel" name="phone" class="form-control" value="<?= e($u['phone']) ?>" data-validate-phone required>
                        <span class="field-error"></span>
                    </div>
                    <div class="form-group">
                        <label>Department <span class="req">*</span></label>
                        <select name="department" class="form-control" required>
                            <?php foreach (departments_list() as $dept): ?>
                                <option value="<?= e($dept) ?>" <?= $u['department'] === $dept ? 'selected' : '' ?>><?= e($dept) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <span class="field-error"></span>
                    </div>
                    <div class="form-group">
                        <label>Role <span class="req">*</span></label>
                        <select name="role" class="form-control" required>
                            <option value="employee" <?= $u['role'] === 'employee' ? 'selected' : '' ?>>Employee</option>
                            <option value="security" <?= $u['role'] === 'security' ? 'selected' : '' ?>>Security Personnel</option>
                            <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>Administrator</option>
                        </select>
                        <span class="field-error"></span>
                    </div>
                    <div class="form-group full-width">
                        <label>Reset Password (leave blank to keep existing)</label>
                        <input type="password" name="new_password" class="form-control" data-min-length="6" placeholder="Optional new password">
                        <span class="field-error"></span>
                    </div>
                    <div class="form-group full-width">
                        <label class="checkbox-label">
                            <input type="checkbox" name="is_active" value="1" <?= (int) $u['is_active'] === 1 ? 'checked' : '' ?>>
                            <span>Account Active</span>
                        </label>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                    <button type="button" class="btn btn-outline" data-modal-close>Cancel</button>
                </div>
            </form>
        </div>
    </div>
<?php endforeach; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
