<?php
/**
 * Role-Based Dashboard Sidebar Navigation
 * Visitor Gate Pass System
 */

declare(strict_types=1);

$user = current_user();
$role = $user['role'] ?? '';
?>
<aside class="sidebar no-print" id="dashboardSidebar">
    <div class="sidebar-brand">
        <a href="<?= e(base_url('index.php')) ?>" class="brand-logo">
            <span class="brand-mark">VGPS</span>
            <span class="brand-text">
                <strong>Gate Pass Portal</strong>
                <small><?= e(ucfirst($role)) ?> Panel</small>
            </span>
        </a>
        <button type="button" class="sidebar-close" id="sidebarCloseBtn" aria-label="Close sidebar">&times;</button>
    </div>

    <nav class="sidebar-nav">
        <div class="sidebar-section-label">Main Navigation</div>

        <?php if ($role === 'admin'): ?>
            <a href="<?= e(base_url('admin/dashboard.php')) ?>" class="sidebar-link <?= is_active_page('/admin/dashboard.php') ?>">
                <span>Dashboard</span>
            </a>
            <a href="<?= e(base_url('visitor_entry.php')) ?>" class="sidebar-link <?= is_active_page('/visitor_entry.php') ?>">
                <span>Visitor Entry</span>
            </a>
            <a href="<?= e(base_url('approvals.php')) ?>" class="sidebar-link <?= is_active_page('/approvals.php') ?>">
                <span>Approvals</span>
            </a>
            <a href="<?= e(base_url('generate_pass.php')) ?>" class="sidebar-link <?= is_active_page('/generate_pass.php') ?>">
                <span>Gate Passes</span>
            </a>
            <a href="<?= e(base_url('visitor_log.php')) ?>" class="sidebar-link <?= is_active_page('/visitor_log.php') ?>">
                <span>Visitor Logs</span>
            </a>

            <div class="sidebar-section-label">Administration</div>
            <a href="<?= e(base_url('admin/manage_users.php')) ?>" class="sidebar-link <?= is_active_page('/admin/manage_users.php') ?>">
                <span>Manage Users</span>
            </a>
            <a href="<?= e(base_url('admin/reports.php')) ?>" class="sidebar-link <?= is_active_page('/admin/reports.php') ?>">
                <span>Reports &amp; Inquiries</span>
            </a>

        <?php elseif ($role === 'employee'): ?>
            <a href="<?= e(base_url('employee/dashboard.php')) ?>" class="sidebar-link <?= is_active_page('/employee/dashboard.php') ?>">
                <span>Dashboard</span>
            </a>
            <a href="<?= e(base_url('visitor_entry.php')) ?>" class="sidebar-link <?= is_active_page('/visitor_entry.php') ?>">
                <span>Submit Visitor Request</span>
            </a>
            <a href="<?= e(base_url('approvals.php')) ?>" class="sidebar-link <?= is_active_page('/approvals.php') ?>">
                <span>My Approvals</span>
            </a>
            <a href="<?= e(base_url('generate_pass.php')) ?>" class="sidebar-link <?= is_active_page('/generate_pass.php') ?>">
                <span>Approved Gate Passes</span>
            </a>

        <?php elseif ($role === 'security'): ?>
            <a href="<?= e(base_url('security/dashboard.php')) ?>" class="sidebar-link <?= is_active_page('/security/dashboard.php') ?>">
                <span>Security Dashboard</span>
            </a>
            <a href="<?= e(base_url('visitor_log.php')) ?>" class="sidebar-link <?= is_active_page('/visitor_log.php') ?>">
                <span>Visitor Entry/Exit Log</span>
            </a>
            <a href="<?= e(base_url('generate_pass.php')) ?>" class="sidebar-link <?= is_active_page('/generate_pass.php') ?>">
                <span>Verify Gate Passes</span>
            </a>
        <?php endif; ?>

        <div class="sidebar-section-label">Account &amp; Portal</div>
        <a href="<?= e(base_url('profile.php')) ?>" class="sidebar-link <?= is_active_page('/profile.php') ?>">
            <span>My Profile &amp; Password</span>
        </a>
        <a href="<?= e(base_url('index.php')) ?>" class="sidebar-link">
            <span>Public Portal</span>
        </a>
        <a href="<?= e(base_url('logout.php')) ?>" class="sidebar-link sidebar-logout">
            <span>Logout</span>
        </a>
    </nav>
</aside>
