<?php
/**
 * Public Top Navigation Bar
 * Visitor Gate Pass System
 */

declare(strict_types=1);

$loggedUser = current_user();
?>
<header class="site-header no-print">
    <div class="container nav-container">
        <a href="<?= e(base_url('index.php')) ?>" class="brand-logo">
            <span class="brand-mark">VGPS</span>
            <span class="brand-text">
                <strong>Visitor Gate Pass</strong>
                <small><?= e(INSTITUTION_SHORT) ?></small>
            </span>
        </a>

        <button type="button" class="nav-toggle" id="publicNavToggle" aria-label="Toggle navigation" aria-expanded="false">
            <span></span><span></span><span></span>
        </button>

        <nav class="public-nav" id="publicNav">
            <a href="<?= e(base_url('index.php')) ?>" class="nav-link <?= is_active_page('/index.php') ?>">Home</a>
            <a href="<?= e(base_url('visitor_entry.php')) ?>" class="nav-link <?= is_active_page('/visitor_entry.php') ?>">Request a Visit</a>
            <a href="<?= e(base_url('about.php')) ?>" class="nav-link <?= is_active_page('/about.php') ?>">About Us</a>
            <a href="<?= e(base_url('contact.php')) ?>" class="nav-link <?= is_active_page('/contact.php') ?>">Contact Us</a>

            <?php if ($loggedUser): ?>
                <a href="<?= e(base_url(dashboard_path_for_role($loggedUser['role']))) ?>" class="btn btn-teal btn-sm">Dashboard</a>
                <a href="<?= e(base_url('logout.php')) ?>" class="btn btn-outline-light btn-sm">Logout</a>
            <?php else: ?>
                <a href="<?= e(base_url('login.php')) ?>" class="nav-link <?= is_active_page('/login.php') ?>">Login</a>
                <a href="<?= e(base_url('register.php')) ?>" class="btn btn-teal btn-sm">Register</a>
            <?php endif; ?>
        </nav>
    </div>
</header>
