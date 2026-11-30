<?php
/**
 * Security Personnel Dashboard
 * Verify gate passes, perform immediate check-in/check-out, and monitor active visitors.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['security']);
$conn = get_db_connection();

sync_expired_statuses($conn);

$expectedToday = (int) $conn->query(
    "SELECT COUNT(*) AS cnt FROM `visitor_logs` vl
     INNER JOIN `visit_requests` vr ON vl.request_id = vr.request_id
     WHERE vr.visit_date = CURDATE() AND vl.visitor_status = 'Expected'"
)->fetch_assoc()['cnt'];

$insideNow = (int) $conn->query(
    "SELECT COUNT(*) AS cnt FROM `visitor_logs` WHERE `visitor_status` = 'Inside'"
)->fetch_assoc()['cnt'];

$checkedOutToday = (int) $conn->query(
    "SELECT COUNT(*) AS cnt FROM `visitor_logs` WHERE DATE(`actual_exit_time`) = CURDATE() AND `visitor_status` = 'Checked Out'"
)->fetch_assoc()['cnt'];

$totalPasses = (int) $conn->query("SELECT COUNT(*) AS cnt FROM `gate_passes`")->fetch_assoc()['cnt'];

// Quick Pass Verification Lookup
$verifyPassNo = trim((string) ($_GET['verify_pass'] ?? ''));
$verifiedPass = null;
$verifyMessage = '';

if ($verifyPassNo !== '') {
    $vStmt = $conn->prepare(
        "SELECT vr.request_id, vr.reference_code, vr.visit_date, vr.expected_entry_time, vr.expected_exit_time,
                vr.department, vr.purpose, vr.number_of_visitors, vr.status AS request_status,
                v.full_name AS visitor_name, v.phone AS visitor_phone, v.organization, v.identification_details,
                u.full_name AS host_name,
                gp.pass_number, gp.pass_status,
                vl.actual_entry_time, vl.actual_exit_time, vl.visitor_status
         FROM `gate_passes` gp
         INNER JOIN `visit_requests` vr ON gp.request_id = vr.request_id
         INNER JOIN `visitors` v ON vr.visitor_id = v.visitor_id
         INNER JOIN `users` u ON vr.host_id = u.user_id
         LEFT JOIN `visitor_logs` vl ON vr.request_id = vl.request_id
         WHERE gp.pass_number = ?
         LIMIT 1"
    );
    $vStmt->bind_param('s', $verifyPassNo);
    $vStmt->execute();
    $verifiedPass = $vStmt->get_result()->fetch_assoc();
    $vStmt->close();

    if (!$verifiedPass) {
        $verifyMessage = "No approved gate pass found with number '{$verifyPassNo}'.";
    }
}

// Active & Today's Expected Visitors
$activeVisitors = $conn->query(
    "SELECT vr.request_id, vr.visit_date, vr.expected_entry_time, vr.expected_exit_time, vr.department,
            v.full_name AS visitor_name, v.phone AS visitor_phone, v.organization,
            u.full_name AS host_name,
            gp.pass_number,
            vl.actual_entry_time, vl.actual_exit_time, vl.visitor_status
     FROM `visitor_logs` vl
     INNER JOIN `visit_requests` vr ON vl.request_id = vr.request_id
     INNER JOIN `visitors` v ON vr.visitor_id = v.visitor_id
     INNER JOIN `users` u ON vr.host_id = u.user_id
     INNER JOIN `gate_passes` gp ON vr.request_id = gp.request_id
     WHERE vl.visitor_status = 'Inside' OR (vr.visit_date = CURDATE() AND vl.visitor_status IN ('Expected', 'Checked Out'))
     ORDER BY FIELD(vl.visitor_status, 'Inside', 'Expected', 'Checked Out'), vr.expected_entry_time ASC"
)->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Security Personnel Dashboard';
$layoutMode = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="stats-grid">
    <div class="stat-card stat-amber">
        <div class="stat-label">Expected Today</div>
        <div class="stat-value"><?= e((string) $expectedToday) ?></div>
        <div class="stat-sub">Approved arrivals pending</div>
    </div>
    <div class="stat-card stat-green">
        <div class="stat-label">Currently Inside</div>
        <div class="stat-value"><?= e((string) $insideNow) ?></div>
        <div class="stat-sub">Active campus visitors</div>
    </div>
    <div class="stat-card stat-teal">
        <div class="stat-label">Checked Out Today</div>
        <div class="stat-value"><?= e((string) $checkedOutToday) ?></div>
        <div class="stat-sub">Completed visits today</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Total Approved Passes</div>
        <div class="stat-value"><?= e((string) $totalPasses) ?></div>
        <div class="stat-sub">Issued digital passes</div>
    </div>
</div>

<div class="card mb-lg">
    <div class="card-header">
        <h2>Gate Pass Quick Verification</h2>
        <a href="<?= e(base_url('generate_pass.php')) ?>" class="btn btn-outline btn-sm">Browse All Passes</a>
    </div>

    <form method="GET" action="" class="filter-bar">
        <div class="filter-item">
            <label for="verify_pass">Enter Gate Pass Number</label>
            <input type="text" id="verify_pass" name="verify_pass" class="form-control" value="<?= e($verifyPassNo) ?>" placeholder="e.g. VGP-2026-1002">
        </div>
        <div>
            <button type="submit" class="btn btn-primary">Verify Pass</button>
            <?php if ($verifyPassNo !== ''): ?>
                <a href="<?= e(base_url('security/dashboard.php')) ?>" class="btn btn-outline">Clear</a>
            <?php endif; ?>
        </div>
    </form>

    <?php if ($verifyMessage !== ''): ?>
        <div class="alert alert-danger mb-0"><?= e($verifyMessage) ?></div>
    <?php elseif ($verifiedPass): ?>
        <div class="pass-details-grid mb-md">
            <div class="pass-field">
                <label>Pass Number &amp; Status</label>
                <span><code><?= e($verifiedPass['pass_number']) ?></code> <span class="badge <?= e(status_badge_class($verifiedPass['pass_status'])) ?>"><?= e($verifiedPass['pass_status']) ?></span></span>
            </div>
            <div class="pass-field">
                <label>Visitor Log Status</label>
                <span><span class="badge <?= e(status_badge_class($verifiedPass['visitor_status'])) ?>"><?= e($verifiedPass['visitor_status']) ?></span></span>
            </div>
            <div class="pass-field">
                <label>Visitor Name &amp; Phone</label>
                <span><?= e($verifiedPass['visitor_name']) ?> (<?= e($verifiedPass['visitor_phone']) ?>)</span>
            </div>
            <div class="pass-field">
                <label>Organization &amp; ID</label>
                <span><?= e($verifiedPass['organization']) ?> &middot; <?= e($verifiedPass['identification_details'] ?: 'Verify Photo ID') ?></span>
            </div>
            <div class="pass-field">
                <label>Person to Meet</label>
                <span><?= e($verifiedPass['host_name']) ?> (<?= e($verifiedPass['department']) ?>)</span>
            </div>
            <div class="pass-field">
                <label>Authorized Schedule</label>
                <span><?= e(format_date($verifiedPass['visit_date'])) ?>, <?= e(format_time($verifiedPass['expected_entry_time'])) ?> &ndash; <?= e(format_time($verifiedPass['expected_exit_time'])) ?></span>
            </div>
        </div>
        <div class="action-group">
            <?php if ($verifiedPass['visitor_status'] === 'Expected' && $verifiedPass['actual_entry_time'] === null): ?>
                <form method="POST" action="<?= e(base_url('visitor_log.php')) ?>" data-confirm="Confirm Check-In for <?= e($verifiedPass['visitor_name']) ?>?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="check_in">
                    <input type="hidden" name="request_id" value="<?= e((string) $verifiedPass['request_id']) ?>">
                    <button type="submit" class="btn btn-success">Record Check-In</button>
                </form>
            <?php elseif ($verifiedPass['visitor_status'] === 'Inside' && $verifiedPass['actual_exit_time'] === null): ?>
                <form method="POST" action="<?= e(base_url('visitor_log.php')) ?>" data-confirm="Confirm Check-Out for <?= e($verifiedPass['visitor_name']) ?>?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="check_out">
                    <input type="hidden" name="request_id" value="<?= e((string) $verifiedPass['request_id']) ?>">
                    <button type="submit" class="btn btn-primary">Record Check-Out</button>
                </form>
            <?php endif; ?>
            <a href="<?= e(base_url('generate_pass.php?request_id=' . (int) $verifiedPass['request_id'])) ?>" class="btn btn-outline">Open Full Pass</a>
        </div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-header">
        <h2>Today's &amp; Currently Inside Visitors</h2>
        <a href="<?= e(base_url('visitor_log.php')) ?>" class="btn btn-teal btn-sm">Full Visitor Log</a>
    </div>

    <?php if (empty($activeVisitors)): ?>
        <p class="text-muted mb-0">No visitors expected or inside today.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Pass No.</th>
                        <th>Visitor</th>
                        <th>Host</th>
                        <th>Expected Window</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($activeVisitors as $av): ?>
                        <tr>
                            <td><code><?= e($av['pass_number']) ?></code></td>
                            <td>
                                <strong><?= e($av['visitor_name']) ?></strong>
                                <div class="text-sm text-muted"><?= e($av['organization']) ?> &middot; <?= e($av['visitor_phone']) ?></div>
                            </td>
                            <td>
                                <?= e($av['host_name']) ?>
                                <div class="text-sm text-muted"><?= e($av['department']) ?></div>
                            </td>
                            <td><?= e(format_time($av['expected_entry_time'])) ?> &ndash; <?= e(format_time($av['expected_exit_time'])) ?></td>
                            <td><span class="badge <?= e(status_badge_class($av['visitor_status'])) ?>"><?= e($av['visitor_status']) ?></span></td>
                            <td>
                                <div class="action-group">
                                    <?php if ($av['visitor_status'] === 'Expected' && $av['actual_entry_time'] === null): ?>
                                        <form method="POST" action="<?= e(base_url('visitor_log.php')) ?>" data-confirm="Check in <?= e($av['visitor_name']) ?>?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="check_in">
                                            <input type="hidden" name="request_id" value="<?= e((string) $av['request_id']) ?>">
                                            <button type="submit" class="btn btn-success btn-sm">Check In</button>
                                        </form>
                                    <?php elseif ($av['visitor_status'] === 'Inside' && $av['actual_exit_time'] === null): ?>
                                        <form method="POST" action="<?= e(base_url('visitor_log.php')) ?>" data-confirm="Check out <?= e($av['visitor_name']) ?>?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="check_out">
                                            <input type="hidden" name="request_id" value="<?= e((string) $av['request_id']) ?>">
                                            <button type="submit" class="btn btn-primary btn-sm">Check Out</button>
                                        </form>
                                    <?php endif; ?>
                                    <a href="<?= e(base_url('generate_pass.php?request_id=' . (int) $av['request_id'])) ?>" class="btn btn-outline btn-sm">Pass</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
