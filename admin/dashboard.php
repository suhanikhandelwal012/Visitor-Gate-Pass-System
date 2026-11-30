<?php
/**
 * Administrator Dashboard
 * Overview statistics, pending requests, visitors currently inside, and quick module access.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['admin']);
$conn = get_db_connection();

sync_expired_statuses($conn);

// Summary statistics
$totalVisitors = (int) $conn->query("SELECT COUNT(*) AS cnt FROM `visitors`")->fetch_assoc()['cnt'];
$totalRequests = (int) $conn->query("SELECT COUNT(*) AS cnt FROM `visit_requests`")->fetch_assoc()['cnt'];
$pendingCount = (int) $conn->query("SELECT COUNT(*) AS cnt FROM `visit_requests` WHERE `status` = 'Pending'")->fetch_assoc()['cnt'];
$approvedCount = (int) $conn->query("SELECT COUNT(*) AS cnt FROM `visit_requests` WHERE `status` = 'Approved'")->fetch_assoc()['cnt'];
$rejectedCount = (int) $conn->query("SELECT COUNT(*) AS cnt FROM `visit_requests` WHERE `status` = 'Rejected'")->fetch_assoc()['cnt'];
$insideCount = (int) $conn->query("SELECT COUNT(*) AS cnt FROM `visitor_logs` WHERE `visitor_status` = 'Inside'")->fetch_assoc()['cnt'];
$usersCount = (int) $conn->query("SELECT COUNT(*) AS cnt FROM `users`")->fetch_assoc()['cnt'];

// Recent pending requests
$pendingList = $conn->query(
    "SELECT vr.request_id, vr.reference_code, vr.visit_date, vr.expected_entry_time, vr.department,
            v.full_name AS visitor_name, v.organization,
            u.full_name AS host_name
     FROM `visit_requests` vr
     INNER JOIN `visitors` v ON vr.visitor_id = v.visitor_id
     INNER JOIN `users` u ON vr.host_id = u.user_id
     WHERE vr.status = 'Pending'
     ORDER BY vr.visit_date ASC, vr.created_at DESC
     LIMIT 6"
)->fetch_all(MYSQLI_ASSOC);

// Currently inside visitors
$insideList = $conn->query(
    "SELECT vr.request_id, vr.department,
            v.full_name AS visitor_name, v.organization,
            u.full_name AS host_name,
            gp.pass_number,
            vl.actual_entry_time
     FROM `visitor_logs` vl
     INNER JOIN `visit_requests` vr ON vl.request_id = vr.request_id
     INNER JOIN `visitors` v ON vr.visitor_id = v.visitor_id
     INNER JOIN `users` u ON vr.host_id = u.user_id
     INNER JOIN `gate_passes` gp ON vr.request_id = gp.request_id
     WHERE vl.visitor_status = 'Inside'
     ORDER BY vl.actual_entry_time DESC
     LIMIT 6"
)->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Administrator Dashboard';
$layoutMode = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-label">Total Visitors</div>
        <div class="stat-value"><?= e((string) $totalVisitors) ?></div>
        <div class="stat-sub"><?= e((string) $totalRequests) ?> total visit requests</div>
    </div>
    <div class="stat-card stat-amber">
        <div class="stat-label">Pending Requests</div>
        <div class="stat-value"><?= e((string) $pendingCount) ?></div>
        <div class="stat-sub">Awaiting host/admin decision</div>
    </div>
    <div class="stat-card stat-teal">
        <div class="stat-label">Approved / Rejected</div>
        <div class="stat-value"><?= e((string) $approvedCount) ?> / <?= e((string) $rejectedCount) ?></div>
        <div class="stat-sub">Processed visit requests</div>
    </div>
    <div class="stat-card stat-green">
        <div class="stat-label">Currently Inside</div>
        <div class="stat-value"><?= e((string) $insideCount) ?></div>
        <div class="stat-sub"><?= e((string) $usersCount) ?> registered system users</div>
    </div>
</div>

<div class="card mb-lg">
    <div class="card-header">
        <h2>Quick Administrative Actions</h2>
    </div>
    <div class="form-actions" style="margin-top:0;">
        <a href="<?= e(base_url('approvals.php')) ?>" class="btn btn-primary">Review Approvals (<?= e((string) $pendingCount) ?>)</a>
        <a href="<?= e(base_url('visitor_entry.php')) ?>" class="btn btn-teal">New Visitor Request</a>
        <a href="<?= e(base_url('generate_pass.php')) ?>" class="btn btn-outline">View Gate Passes</a>
        <a href="<?= e(base_url('visitor_log.php')) ?>" class="btn btn-outline">Visitor Entry/Exit Logs</a>
        <a href="<?= e(base_url('admin/manage_users.php')) ?>" class="btn btn-outline">Manage Users</a>
        <a href="<?= e(base_url('admin/reports.php')) ?>" class="btn btn-outline">Reports &amp; Inquiries</a>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h3>Pending Visit Requests</h3>
            <a href="<?= e(base_url('approvals.php?status=Pending')) ?>" class="btn btn-outline btn-sm">View All</a>
        </div>
        <?php if (empty($pendingList)): ?>
            <p class="text-muted mb-0">No pending requests at this moment.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Visitor</th>
                            <th>Host</th>
                            <th>Date</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pendingList as $p): ?>
                            <tr>
                                <td>
                                    <strong><?= e($p['visitor_name']) ?></strong>
                                    <div class="text-sm text-muted"><?= e($p['organization']) ?></div>
                                </td>
                                <td>
                                    <?= e($p['host_name']) ?>
                                    <div class="text-sm text-muted"><?= e($p['department']) ?></div>
                                </td>
                                <td><?= e(format_date($p['visit_date'])) ?></td>
                                <td><a href="<?= e(base_url('approvals.php?status=Pending')) ?>" class="btn btn-teal btn-sm">Review</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Visitors Currently Inside</h3>
            <a href="<?= e(base_url('visitor_log.php?visitor_status=Inside')) ?>" class="btn btn-outline btn-sm">View Log</a>
        </div>
        <?php if (empty($insideList)): ?>
            <p class="text-muted mb-0">No visitors are currently checked in on campus.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Pass No.</th>
                            <th>Visitor</th>
                            <th>Host</th>
                            <th>Entry Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($insideList as $in): ?>
                            <tr>
                                <td><code><?= e($in['pass_number']) ?></code></td>
                                <td>
                                    <strong><?= e($in['visitor_name']) ?></strong>
                                    <div class="text-sm text-muted"><?= e($in['organization']) ?></div>
                                </td>
                                <td><?= e($in['host_name']) ?></td>
                                <td><?= e(format_datetime($in['actual_entry_time'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
