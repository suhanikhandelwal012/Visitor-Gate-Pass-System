<?php
/**
 * Shared HTML Document Header
 * Supports 'public' and 'dashboard' layout modes via $layoutMode.
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$pageTitle = $pageTitle ?? APP_NAME;
$layoutMode = $layoutMode ?? 'public';
$activeUser = current_user();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>">
</head>
<body class="<?= $layoutMode === 'dashboard' ? 'dashboard-body' : 'public-body' ?>">

<?php if ($layoutMode === 'dashboard' && $activeUser): ?>
    <div class="app-shell">
        <?php require __DIR__ . '/sidebar.php'; ?>
        <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

        <div class="app-main">
            <header class="topbar no-print">
                <div class="topbar-left">
                    <button type="button" class="sidebar-toggle-btn" id="sidebarToggleBtn" aria-label="Open menu">
                        &#9776;
                    </button>
                    <h1 class="topbar-title"><?= e($pageTitle) ?></h1>
                </div>
                <div class="topbar-right">
                    <div class="user-dropdown">
                        <button type="button" class="user-pill" id="userMenuBtn" aria-expanded="false">
                            <span class="user-avatar"><?= e(strtoupper(substr($activeUser['full_name'], 0, 1))) ?></span>
                            <span class="user-meta">
                                <strong><?= e($activeUser['full_name']) ?></strong>
                                <small><?= e(ucfirst($activeUser['role'])) ?> &middot; <?= e($activeUser['department']) ?></small>
                            </span>
                            <span class="caret">&#9662;</span>
                        </button>
                        <div class="dropdown-menu" id="userDropdownMenu">
                            <a href="<?= e(base_url(dashboard_path_for_role($activeUser['role']))) ?>">My Dashboard</a>
                            <a href="<?= e(base_url('profile.php')) ?>">Profile &amp; Password</a>
                            <hr>
                            <a href="<?= e(base_url('logout.php')) ?>" class="text-danger">Logout</a>
                        </div>
                    </div>
                </div>
            </header>

            <main class="dashboard-content">
                <?php if ((int) $activeUser['must_change_password'] === 1 && !str_ends_with($_SERVER['SCRIPT_NAME'] ?? '', '/profile.php')): ?>
                    <div class="alert alert-warning no-print">
                        <strong>Security Notice:</strong> You are using a default system password. Please
                        <a href="<?= e(base_url('profile.php')) ?>"><strong>update your password</strong></a> immediately.
                    </div>
                <?php endif; ?>
                <?= render_flash() ?>
<?php else: ?>
    <?php require __DIR__ . '/navbar.php'; ?>
    <main class="public-main">
        <?php
        $publicFlash = render_flash();
        if ($publicFlash !== ''):
        ?>
            <div class="container mt-md"><?= $publicFlash ?></div>
        <?php endif; ?>
<?php endif; ?>
