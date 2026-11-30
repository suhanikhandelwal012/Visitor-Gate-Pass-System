<?php
/**
 * Automated Database Installer / Setup Script
 * Visitor Gate Pass System
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

$messages = [];
$errors = [];
$completed = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['run'])) {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    try {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS);
        $conn->set_charset(DB_CHARSET);

        // 1. Create database if not exists
        $conn->query("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $conn->select_db(DB_NAME);
        $messages[] = "Database '" . DB_NAME . "' created or verified.";

        // 2. Create tables safely (IF NOT EXISTS)
        $tablesSql = [
            'users' => "CREATE TABLE IF NOT EXISTS `users` (
                `user_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `full_name` VARCHAR(120) NOT NULL,
                `username` VARCHAR(60) NULL UNIQUE,
                `email` VARCHAR(150) NOT NULL UNIQUE,
                `phone` VARCHAR(20) NOT NULL,
                `password` VARCHAR(255) NOT NULL,
                `department` VARCHAR(100) NOT NULL,
                `role` ENUM('admin', 'employee', 'security') NOT NULL DEFAULT 'employee',
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `must_change_password` TINYINT(1) NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`user_id`),
                INDEX `idx_users_role` (`role`),
                INDEX `idx_users_department` (`department`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            'visitors' => "CREATE TABLE IF NOT EXISTS `visitors` (
                `visitor_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `full_name` VARCHAR(120) NOT NULL,
                `phone` VARCHAR(20) NOT NULL,
                `email` VARCHAR(150) NOT NULL UNIQUE,
                `organization` VARCHAR(150) NOT NULL,
                `identification_details` VARCHAR(150) NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`visitor_id`),
                INDEX `idx_visitors_phone` (`phone`),
                INDEX `idx_visitors_name` (`full_name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            'visit_requests' => "CREATE TABLE IF NOT EXISTS `visit_requests` (
                `request_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `reference_code` VARCHAR(32) NOT NULL UNIQUE,
                `visitor_id` INT UNSIGNED NOT NULL,
                `host_id` INT UNSIGNED NOT NULL,
                `department` VARCHAR(100) NOT NULL,
                `purpose` TEXT NOT NULL,
                `visit_date` DATE NOT NULL,
                `expected_entry_time` TIME NOT NULL,
                `expected_exit_time` TIME NOT NULL,
                `number_of_visitors` INT UNSIGNED NOT NULL DEFAULT 1,
                `status` ENUM('Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`request_id`),
                INDEX `idx_vr_status` (`status`),
                INDEX `idx_vr_visit_date` (`visit_date`),
                CONSTRAINT `fk_visit_requests_visitor` FOREIGN KEY (`visitor_id`) REFERENCES `visitors` (`visitor_id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_visit_requests_host` FOREIGN KEY (`host_id`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            'approvals' => "CREATE TABLE IF NOT EXISTS `approvals` (
                `approval_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `request_id` INT UNSIGNED NOT NULL UNIQUE,
                `approver_id` INT UNSIGNED NOT NULL,
                `decision` ENUM('Approved', 'Rejected') NOT NULL,
                `remarks` TEXT NULL,
                `approved_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`approval_id`),
                CONSTRAINT `fk_approvals_request` FOREIGN KEY (`request_id`) REFERENCES `visit_requests` (`request_id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_approvals_approver` FOREIGN KEY (`approver_id`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            'visitor_logs' => "CREATE TABLE IF NOT EXISTS `visitor_logs` (
                `log_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `request_id` INT UNSIGNED NOT NULL UNIQUE,
                `security_id` INT UNSIGNED NULL,
                `actual_entry_time` DATETIME NULL,
                `actual_exit_time` DATETIME NULL,
                `visitor_status` ENUM('Expected', 'Inside', 'Checked Out', 'Not Arrived') NOT NULL DEFAULT 'Expected',
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`log_id`),
                INDEX `idx_logs_status` (`visitor_status`),
                CONSTRAINT `fk_visitor_logs_request` FOREIGN KEY (`request_id`) REFERENCES `visit_requests` (`request_id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_visitor_logs_security` FOREIGN KEY (`security_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            'gate_passes' => "CREATE TABLE IF NOT EXISTS `gate_passes` (
                `pass_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `request_id` INT UNSIGNED NOT NULL UNIQUE,
                `pass_number` VARCHAR(32) NOT NULL UNIQUE,
                `pass_status` ENUM('Approved', 'Used', 'Expired', 'Rejected') NOT NULL DEFAULT 'Approved',
                `generated_by` INT UNSIGNED NULL,
                `generated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`pass_id`),
                CONSTRAINT `fk_gate_passes_request` FOREIGN KEY (`request_id`) REFERENCES `visit_requests` (`request_id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_gate_passes_user` FOREIGN KEY (`generated_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            'contact_messages' => "CREATE TABLE IF NOT EXISTS `contact_messages` (
                `message_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `name` VARCHAR(120) NOT NULL,
                `email` VARCHAR(150) NOT NULL,
                `subject` VARCHAR(200) NOT NULL,
                `message` TEXT NOT NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`message_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            'remember_tokens' => "CREATE TABLE IF NOT EXISTS `remember_tokens` (
                `token_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `selector` VARCHAR(64) NOT NULL UNIQUE,
                `hashed_validator` VARCHAR(255) NOT NULL,
                `expires_at` DATETIME NOT NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`token_id`),
                INDEX `idx_rt_expires` (`expires_at`),
                CONSTRAINT `fk_remember_tokens_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        ];

        foreach ($tablesSql as $name => $sql) {
            $conn->query($sql);
            $messages[] = "Table '{$name}' verified.";
        }

        // 3. Seed default users if users table is empty
        $countRes = $conn->query("SELECT COUNT(*) AS cnt FROM `users`");
        $userCount = (int) $countRes->fetch_assoc()['cnt'];

        if ($userCount === 0) {
            $seedUsers = [
                ['Dr. Rajesh Kulkarni', 'admin', 'admin@vgps.edu', '9876543210', password_hash('Admin@123', PASSWORD_DEFAULT), 'Administration', 'admin', 1],
                ['Prof. Amit Verma', 'employee', 'employee@vgps.edu', '9876543211', password_hash('Employee@123', PASSWORD_DEFAULT), 'Computer Science', 'employee', 0],
                ['Dr. Priya Sharma', 'priya', 'priya@vgps.edu', '9876543212', password_hash('Employee@123', PASSWORD_DEFAULT), 'Electronics & Communication', 'employee', 0],
                ['Vikram Singh', 'security', 'security@vgps.edu', '9876543213', password_hash('Security@123', PASSWORD_DEFAULT), 'Campus Security', 'security', 1],
            ];

            $stmt = $conn->prepare(
                "INSERT INTO `users` (`full_name`, `username`, `email`, `phone`, `password`, `department`, `role`, `is_active`, `must_change_password`) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)"
            );
            foreach ($seedUsers as $u) {
                $stmt->bind_param('sssssssi', $u[0], $u[1], $u[2], $u[3], $u[4], $u[5], $u[6], $u[7]);
                $stmt->execute();
            }
            $stmt->close();
            $messages[] = "Sample accounts created (Admin, Employees, Security).";

            // Seed sample visitors & visit requests if empty
            $vrCount = (int) $conn->query("SELECT COUNT(*) AS cnt FROM `visit_requests`")->fetch_assoc()['cnt'];
            if ($vrCount === 0) {
                $conn->query("INSERT INTO `visitors` (`visitor_id`, `full_name`, `phone`, `email`, `organization`, `identification_details`) VALUES
                    (1, 'Ananya Deshmukh', '9820112233', 'ananya.d@techcorp.in', 'TechCorp Solutions Pvt. Ltd.', 'Aadhaar-XXXX-4821'),
                    (2, 'Rohan Mehta', '9811223344', 'rohan.mehta@edusystems.org', 'EduSystems India', 'PAN-ABCDE1234F'),
                    (3, 'Sneha Iyer', '9900112244', 'sneha.iyer@cloudbridge.io', 'CloudBridge Labs', 'DL-MH12-20210045'),
                    (4, 'Karan Malhotra', '9765432109', 'karan.m@apexvendor.com', 'Apex Lab Equipment', 'EmpID-APX-908')");

                $conn->query("INSERT INTO `visit_requests` (`request_id`, `reference_code`, `visitor_id`, `host_id`, `department`, `purpose`, `visit_date`, `expected_entry_time`, `expected_exit_time`, `number_of_visitors`, `status`) VALUES
                    (1, 'REQ-2026-1001', 1, 2, 'Computer Science', 'Guest lecture coordination and curriculum review meeting', CURDATE(), '10:00:00', '13:00:00', 1, 'Approved'),
                    (2, 'REQ-2026-1002', 2, 3, 'Electronics & Communication', 'Campus placement drive pre-talk discussion', CURDATE(), '11:30:00', '15:00:00', 2, 'Approved'),
                    (3, 'REQ-2026-1003', 3, 2, 'Computer Science', 'Cloud workshop proposal presentation', DATE_ADD(CURDATE(), INTERVAL 1 DAY), '14:00:00', '16:30:00', 1, 'Pending'),
                    (4, 'REQ-2026-1004', 4, 1, 'Administration', 'Annual laboratory equipment maintenance inspection', DATE_SUB(CURDATE(), INTERVAL 1 DAY), '09:30:00', '12:30:00', 2, 'Approved'),
                    (5, 'REQ-2026-1005', 4, 3, 'Electronics & Communication', 'Unscheduled vendor product demo', CURDATE(), '16:00:00', '17:00:00', 1, 'Rejected')");

                $conn->query("INSERT INTO `approvals` (`approval_id`, `request_id`, `approver_id`, `decision`, `remarks`) VALUES
                    (1, 1, 2, 'Approved', 'Confirmed meeting in CS Seminar Hall.'),
                    (2, 2, 3, 'Approved', 'Approved for placement coordination with T&P team.'),
                    (3, 4, 1, 'Approved', 'Verified annual maintenance contract schedule.'),
                    (4, 5, 3, 'Rejected', 'Please reschedule through procurement office.')");

                $conn->query("INSERT INTO `gate_passes` (`pass_id`, `request_id`, `pass_number`, `pass_status`, `generated_by`) VALUES
                    (1, 1, 'VGP-2026-1001', 'Approved', 2),
                    (2, 2, 'VGP-2026-1002', 'Approved', 3),
                    (3, 4, 'VGP-2026-1004', 'Used', 1)");

                $conn->query("INSERT INTO `visitor_logs` (`log_id`, `request_id`, `security_id`, `actual_entry_time`, `actual_exit_time`, `visitor_status`) VALUES
                    (1, 1, 4, CONCAT(CURDATE(), ' 10:05:00'), NULL, 'Inside'),
                    (2, 2, NULL, NULL, NULL, 'Expected'),
                    (3, 4, 4, CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 09:40:00'), CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 12:15:00'), 'Checked Out')");

                $messages[] = "Sample visitors, requests, approvals, passes, and logs seeded.";
            }
        } else {
            $messages[] = "Existing users detected ({$userCount} records); skipped sample seeding to preserve data.";
        }

        $completed = true;
    } catch (Throwable $e) {
        $errors[] = "Setup failed: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup &amp; Installation - <?= htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="<?= htmlspecialchars(base_url('assets/css/style.css'), ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="auth-body">
    <div class="install-wrapper">
        <div class="card install-card">
            <div class="install-header">
                <span class="badge badge-teal">XAMPP Setup Utility</span>
                <h1>Visitor Gate Pass System</h1>
                <p>Initialize the <code><?= htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8') ?></code> database schema and default institutional accounts.</p>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <strong>Installation Error:</strong>
                    <ul>
                        <?php foreach ($errors as $err): ?>
                            <li><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <p>Make sure Apache and MySQL are running in the XAMPP Control Panel.</p>
                </div>
            <?php endif; ?>

            <?php if ($completed): ?>
                <div class="alert alert-success">
                    <strong>Installation Successful!</strong> All required tables and sample records are ready.
                </div>
                <ul class="setup-log">
                    <?php foreach ($messages as $msg): ?>
                        <li>&#10003; <?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?></li>
                    <?php endforeach; ?>
                </ul>

                <div class="credentials-box">
                    <h3>Sample Login Accounts</h3>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Role</th>
                                <th>Email / Username</th>
                                <th>Default Password</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><span class="badge badge-navy">Admin</span></td>
                                <td><code>admin@vgps.edu</code> / <code>admin</code></td>
                                <td><code>Admin@123</code></td>
                            </tr>
                            <tr>
                                <td><span class="badge badge-teal">Employee</span></td>
                                <td><code>employee@vgps.edu</code> / <code>employee</code></td>
                                <td><code>Employee@123</code></td>
                            </tr>
                            <tr>
                                <td><span class="badge badge-amber">Security</span></td>
                                <td><code>security@vgps.edu</code> / <code>security</code></td>
                                <td><code>Security@123</code></td>
                            </tr>
                        </tbody>
                    </table>
                    <p class="text-muted text-sm">Note: Default Administrator and Security accounts will prompt you to change the password upon first login.</p>
                </div>

                <div class="form-actions">
                    <a href="<?= htmlspecialchars(base_url('index.php'), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline">Go to Home Page</a>
                    <a href="<?= htmlspecialchars(base_url('login.php'), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-primary">Proceed to Login</a>
                </div>
            <?php else: ?>
                <div class="setup-info">
                    <p>This installer will:</p>
                    <ul>
                        <li>Create MySQL database <code><?= htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8') ?></code> on <code><?= htmlspecialchars(DB_HOST, ENT_QUOTES, 'UTF-8') ?></code></li>
                        <li>Create 8 normalized relational tables with primary and foreign keys</li>
                        <li>Seed sample Admin, Employee, and Security accounts using <code>password_hash()</code></li>
                        <li>Populate sample visitor requests, approvals, gate passes, and visitor logs</li>
                    </ul>
                </div>
                <form method="POST" action="">
                    <button type="submit" class="btn btn-primary btn-block">Run Database Setup</button>
                </form>
                <div class="auth-footer-links">
                    <a href="<?= htmlspecialchars(base_url('index.php'), ENT_QUOTES, 'UTF-8') ?>">Back to Home</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
