<?php
/**
 * Employee Dashboard
 * Shows requests addressed to the logged-in employee, approval actions, and approved gate passes.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['employee']);
$conn = get_db_connection();

sync_expired_statuses($conn);

$uid = $user['user_id'];

$counts = ['Pending' => 0, 'Approved' => 0, 'Rejected' => 0, 'Total' => 0];
$cStmt = $conn->prepare("SELECT `status`, COUNT(*) AS cnt FROM `visit_requests` WHERE `host_id` = ? GROUP BY `status`");
$cStmt->bind_param('i', $uid);
$cStmt->execute();
$cRes = $cStmt->get_result();
while ($row = $cRes->fetch_assoc()) {
    $counts[$row['status']] = (int) $row['cnt'];
    $counts['Total'] += (int) $row['cnt'];
}
$cStmt->close();

// Pending requests for this employee
$pStmt = $conn->prepare(
    "SELECT vr.request_id, vr.reference_code, vr.visit_date, vr.expected_entry_time, vr.expected_exit_time, vr.purpose,
            v.full_name AS visitor_name, v.phone AS visitor_phone, v.organization
     FROM `visit_requests` vr
     INNER JOIN `visitors` v ON vr.visitor_id = v.visitor_id
     WHERE vr.host_id = ? AND vr.status = 'Pending'
     ORDER BY vr.visit_date ASC, vr.created_at DESC"
);
$pStmt->bind_param('i', $uid);
$pStmt->execute();
$pendingRequests = $pStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$pStmt->close();

// Recent approval history & generated passes
$hStmt = $conn->prepare(
    "SELECT vr.request_id, vr.reference_code, vr.visit_date, vr.status,
            v.full_name AS visitor_name, v.organization,
            ap.remarks, ap.approved_at,
            gp.pass_number, gp.pass_status,
            vl.visitor_status
     FROM `visit_requests` vr
     INNER JOIN `visitors` v ON vr.visitor_id = v.visitor_id
     LEFT JOIN `approvals` ap ON vr.request_id = ap.request_id
     LEFT JOIN `gate_passes` gp ON vr.request_id = gp.request_id
     LEFT JOIN `visitor_logs` vl ON vr.request_id = vl.request_id
     WHERE vr.host_id = ? AND vr.status IN ('Approved', 'Rejected')
     ORDER BY vr.visit_date DESC, vr.request_id DESC
     LIMIT 10"
);
$hStmt->bind_param('i', $uid);
$hStmt->execute();
$historyList = $hStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$hStmt->close();

$pageTitle = 'Employee Dashboard';
$layoutMode = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-label">Total Visit Requests</div>
        <div class="stat-value"><?= e((string) $counts['Total']) ?></div>
        <div class="stat-sub">Addressed to you</div>
    </div>
    <div class="stat-card stat-amber">
        <div class="stat-label">Pending Approval</div>
        <div class="stat-value"><?= e((string) $counts['Pending']) ?></div>
        <div class="stat-sub">Requires your review</div>
    </div>
    <div class="stat-card stat-green">
        <div class="stat-label">Approved Visits</div>
        <div class="stat-value"><?= e((string) $counts['Approved']) ?></div>
        <div class="stat-sub">Gate passes generated</div>
    </div>
    <div class="stat-card stat-red">
        <div class="stat-label">Rejected Requests</div>
        <div class="stat-value"><?= e((string) $counts['Rejected']) ?></div>
        <div class="stat-sub">Declined with remarks</div>
    </div>
</div>

<div class="card mb-lg">
    <div class="card-header">
        <h2>Pending Visitor Approvals</h2>
        <div class="action-group">
            <a href="<?= e(base_url('visitor_entry.php')) ?>" class="btn btn-teal btn-sm">+ Submit Visitor Request</a>
            <a href="<?= e(base_url('approvals.php')) ?>" class="btn btn-outline btn-sm">Open Approvals Module</a>
        </div>
    </div>

    <?php if (empty($pendingRequests)): ?>
        <p class="text-muted mb-0">You have no pending visitor requests awaiting approval.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Ref ID</th>
                        <th>Visitor</th>
                        <th>Organization</th>
                        <th>Date &amp; Time</th>
                        <th>Purpose</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pendingRequests as $req): ?>
                        <tr>
                            <td><code><?= e($req['reference_code']) ?></code></td>
                            <td>
                                <strong><?= e($req['visitor_name']) ?></strong>
                                <div class="text-sm text-muted"><?= e($req['visitor_phone']) ?></div>
                            </td>
                            <td><?= e($req['organization']) ?></td>
                            <td>
                                <?= e(format_date($req['visit_date'])) ?>
                                <div class="text-sm text-muted"><?= e(format_time($req['expected_entry_time'])) ?> &ndash; <?= e(format_time($req['expected_exit_time'])) ?></div>
                            </td>
                            <td><?= e($req['purpose']) ?></td>
                            <td>
                                <a href="<?= e(base_url('approvals.php?status=Pending')) ?>" class="btn btn-primary btn-sm">Approve / Reject</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-header">
        <h2>Approval History &amp; Generated Gate Passes</h2>
        <a href="<?= e(base_url('generate_pass.php')) ?>" class="btn btn-outline btn-sm">All My Gate Passes</a>
    </div>

    <?php if (empty($historyList)): ?>
        <p class="text-muted mb-0">No processed requests yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Ref / Pass No.</th>
                        <th>Visitor</th>
                        <th>Visit Date</th>
                        <th>Decision</th>
                        <th>Gate Status</th>
                        <th>Pass</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($historyList as $h): ?>
                        <tr>
                            <td>
                                <code><?= e($h['reference_code']) ?></code>
                                <?php if (!empty($h['pass_number'])): ?>
                                    <div class="text-sm text-muted">Pass: <code><?= e($h['pass_number']) ?></code></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong><?= e($h['visitor_name']) ?></strong>
                                <div class="text-sm text-muted"><?= e($h['organization']) ?></div>
                            </td>
                            <td><?= e(format_date($h['visit_date'])) ?></td>
                            <td><span class="badge <?= e(status_badge_class($h['status'])) ?>"><?= e($h['status']) ?></span></td>
                            <td>
                                <?php if (!empty($h['visitor_status'])): ?>
                                    <span class="badge <?= e(status_badge_class($h['visitor_status'])) ?>"><?= e($h['visitor_status']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">&mdash;</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($h['status'] === 'Approved' && !empty($h['pass_number'])): ?>
                                    <a href="<?= e(base_url('generate_pass.php?request_id=' . (int) $h['request_id'])) ?>" class="btn btn-teal btn-sm">View / Print</a>
                                <?php else: ?>
                                    <span class="text-muted text-sm"><?= e($h['remarks'] ?: 'Rejected') ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
