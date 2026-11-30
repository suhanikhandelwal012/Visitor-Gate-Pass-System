<?php
/**
 * Approval Management Module
 * Accessible only to Administrators and Employees.
 * Employees see and act only on requests addressed to them; Admins manage all requests.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = require_role(['admin', 'employee']);
$conn = get_db_connection();

// Handle POST Actions: Approve, Reject, or Admin Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Invalid security token. Please try again.');
        redirect('approvals.php');
    }

    $action = (string) ($_POST['action'] ?? '');
    $requestId = (int) ($_POST['request_id'] ?? 0);

    if ($requestId <= 0) {
        set_flash('danger', 'Invalid visit request ID.');
        redirect('approvals.php');
    }

    // Fetch target request to verify ownership and current status
    $reqStmt = $conn->prepare("SELECT `request_id`, `host_id`, `status`, `reference_code` FROM `visit_requests` WHERE `request_id` = ? LIMIT 1");
    $reqStmt->bind_param('i', $requestId);
    $reqStmt->execute();
    $reqRow = $reqStmt->get_result()->fetch_assoc();
    $reqStmt->close();

    if (!$reqRow) {
        set_flash('danger', 'Visit request not found.');
        redirect('approvals.php');
    }

    if ($user['role'] === 'employee' && (int) $reqRow['host_id'] !== $user['user_id']) {
        set_flash('danger', 'Unauthorized: You can only approve or reject requests addressed to you.');
        redirect('approvals.php');
    }

    if ($action === 'decide') {
        $decision = (string) ($_POST['decision'] ?? '');
        $remarks = trim((string) ($_POST['remarks'] ?? ''));

        if (!in_array($decision, ['Approved', 'Rejected'], true)) {
            set_flash('danger', 'Invalid approval decision.');
            redirect('approvals.php');
        }
        if ($reqRow['status'] !== 'Pending') {
            set_flash('warning', 'This request has already been processed (' . $reqRow['status'] . ').');
            redirect('approvals.php');
        }
        if ($decision === 'Rejected' && $remarks === '') {
            set_flash('danger', 'Please provide remarks explaining why the request was rejected.');
            redirect('approvals.php');
        }

        $conn->begin_transaction();
        try {
            $upd = $conn->prepare("UPDATE `visit_requests` SET `status` = ? WHERE `request_id` = ? AND `status` = 'Pending'");
            $upd->bind_param('si', $decision, $requestId);
            $upd->execute();
            $affected = $upd->affected_rows;
            $upd->close();

            if ($affected !== 1) {
                throw new RuntimeException('Request status changed concurrently.');
            }

            $remarksDb = $remarks !== '' ? $remarks : null;
            $insApp = $conn->prepare(
                "INSERT INTO `approvals` (`request_id`, `approver_id`, `decision`, `remarks`) VALUES (?, ?, ?, ?)"
            );
            $insApp->bind_param('iiss', $requestId, $user['user_id'], $decision, $remarksDb);
            $insApp->execute();
            $insApp->close();

            if ($decision === 'Approved') {
                $passNumber = generate_unique_code($conn, 'gate_passes', 'pass_number', 'VGP');
                $passStatus = 'Approved';
                $insPass = $conn->prepare(
                    "INSERT INTO `gate_passes` (`request_id`, `pass_number`, `pass_status`, `generated_by`) VALUES (?, ?, ?, ?)"
                );
                $insPass->bind_param('issi', $requestId, $passNumber, $passStatus, $user['user_id']);
                $insPass->execute();
                $insPass->close();

                $logStatus = 'Expected';
                $insLog = $conn->prepare(
                    "INSERT INTO `visitor_logs` (`request_id`, `visitor_status`) VALUES (?, ?)"
                );
                $insLog->bind_param('is', $requestId, $logStatus);
                $insLog->execute();
                $insLog->close();

                set_flash('success', "Request {$reqRow['reference_code']} approved! Gate Pass {$passNumber} generated.");
            } else {
                set_flash('info', "Request {$reqRow['reference_code']} has been rejected.");
            }

            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('Approval processing error: ' . $e->getMessage());
            set_flash('danger', 'Failed to process request decision.');
        }

        redirect('approvals.php');
    } elseif ($action === 'delete' && $user['role'] === 'admin') {
        $del = $conn->prepare("DELETE FROM `visit_requests` WHERE `request_id` = ?");
        $del->bind_param('i', $requestId);
        $del->execute();
        $del->close();
        set_flash('success', "Request {$reqRow['reference_code']} has been deleted.");
        redirect('approvals.php');
    }
}

// Filters
$statusFilter = (string) ($_GET['status'] ?? 'Pending');
$allowedStatuses = ['Pending', 'Approved', 'Rejected', 'All'];
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = 'Pending';
}
$search = trim((string) ($_GET['q'] ?? ''));

// Tab counts
$countWhere = $user['role'] === 'employee' ? "WHERE `host_id` = ?" : "";
$counts = ['Pending' => 0, 'Approved' => 0, 'Rejected' => 0, 'All' => 0];
$cntSql = "SELECT `status`, COUNT(*) AS total FROM `visit_requests` {$countWhere} GROUP BY `status`";
$cntStmt = $conn->prepare($cntSql);
if ($user['role'] === 'employee') {
    $cntStmt->bind_param('i', $user['user_id']);
}
$cntStmt->execute();
$cntRes = $cntStmt->get_result();
while ($c = $cntRes->fetch_assoc()) {
    $counts[$c['status']] = (int) $c['total'];
    $counts['All'] += (int) $c['total'];
}
$cntStmt->close();

// Build filtered query
$whereClauses = [];
$types = '';
$params = [];

if ($user['role'] === 'employee') {
    $whereClauses[] = "vr.host_id = ?";
    $types .= 'i';
    $params[] = $user['user_id'];
}
if ($statusFilter !== 'All') {
    $whereClauses[] = "vr.status = ?";
    $types .= 's';
    $params[] = $statusFilter;
}
if ($search !== '') {
    $whereClauses[] = "(v.full_name LIKE ? OR vr.reference_code LIKE ? OR v.organization LIKE ? OR u.full_name LIKE ?)";
    $like = '%' . $search . '%';
    $types .= 'ssss';
    array_push($params, $like, $like, $like, $like);
}

$whereSql = !empty($whereClauses) ? ('WHERE ' . implode(' AND ', $whereClauses)) : '';

$sql = "SELECT vr.*,
               v.full_name AS visitor_name, v.phone AS visitor_phone, v.email AS visitor_email,
               v.organization, v.identification_details,
               u.full_name AS host_name,
               ap.decision, ap.remarks, ap.approved_at,
               app_u.full_name AS approver_name,
               gp.pass_number
        FROM `visit_requests` vr
        INNER JOIN `visitors` v ON vr.visitor_id = v.visitor_id
        INNER JOIN `users` u ON vr.host_id = u.user_id
        LEFT JOIN `approvals` ap ON vr.request_id = ap.request_id
        LEFT JOIN `users` app_u ON ap.approver_id = app_u.user_id
        LEFT JOIN `gate_passes` gp ON vr.request_id = gp.request_id
        {$whereSql}
        ORDER BY CASE WHEN vr.status = 'Pending' THEN 0 ELSE 1 END, vr.visit_date DESC, vr.created_at DESC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$requests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$pageTitle = 'Approval Management';
$layoutMode = 'dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<div class="tab-bar">
    <?php foreach ($allowedStatuses as $tab): ?>
        <a href="?status=<?= e($tab) ?>&q=<?= e(urlencode($search)) ?>" class="tab-link <?= $statusFilter === $tab ? 'active' : '' ?>">
            <?= e($tab) ?> (<?= e((string) $counts[$tab]) ?>)
        </a>
    <?php endforeach; ?>
</div>

<div class="card">
    <div class="card-header">
        <h2><?= $user['role'] === 'admin' ? 'All Visitor Requests' : 'Visitor Requests Addressed to You' ?></h2>
        <a href="<?= e(base_url('visitor_entry.php')) ?>" class="btn btn-teal btn-sm">+ New Visitor Request</a>
    </div>

    <form method="GET" action="" class="filter-bar">
        <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
        <div class="filter-item">
            <label for="q">Search Visitor / Reference ID / Organization</label>
            <input type="text" id="q" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Search...">
        </div>
        <div>
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="<?= e(base_url('approvals.php?status=' . urlencode($statusFilter))) ?>" class="btn btn-outline">Reset</a>
        </div>
    </form>

    <?php if (empty($requests)): ?>
        <p class="text-muted mb-0">No visitor requests found for this filter.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Ref ID</th>
                        <th>Visitor</th>
                        <th>Organization</th>
                        <th>Host &amp; Dept</th>
                        <th>Visit Schedule</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($requests as $row): ?>
                        <tr>
                            <td>
                                <code><?= e($row['reference_code']) ?></code>
                                <?php if (!empty($row['pass_number'])): ?>
                                    <div class="text-sm text-muted">Pass: <code><?= e($row['pass_number']) ?></code></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong><?= e($row['visitor_name']) ?></strong>
                                <div class="text-sm text-muted"><?= e($row['visitor_phone']) ?></div>
                            </td>
                            <td><?= e($row['organization']) ?></td>
                            <td>
                                <?= e($row['host_name']) ?>
                                <div class="text-sm text-muted"><?= e($row['department']) ?></div>
                            </td>
                            <td>
                                <?= e(format_date($row['visit_date'])) ?>
                                <div class="text-sm text-muted"><?= e(format_time($row['expected_entry_time'])) ?> &ndash; <?= e(format_time($row['expected_exit_time'])) ?></div>
                            </td>
                            <td>
                                <span class="badge <?= e(status_badge_class($row['status'])) ?>"><?= e($row['status']) ?></span>
                                <?php if (!empty($row['approver_name'])): ?>
                                    <div class="text-sm text-muted">By <?= e($row['approver_name']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="action-group">
                                    <button type="button" class="btn btn-outline btn-sm" data-modal-open="modal-req-<?= e((string) $row['request_id']) ?>">
                                        View / Action
                                    </button>
                                    <?php if ($row['status'] === 'Approved'): ?>
                                        <a href="<?= e(base_url('generate_pass.php?request_id=' . (int) $row['request_id'])) ?>" class="btn btn-teal btn-sm">Gate Pass</a>
                                    <?php endif; ?>
                                    <?php if ($user['role'] === 'admin'): ?>
                                        <form method="POST" action="" data-confirm="Delete visit request <?= e($row['reference_code']) ?> permanently?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="request_id" value="<?= e((string) $row['request_id']) ?>">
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
    <?php endif; ?>
</div>

<?php foreach ($requests as $row): ?>
    <div class="modal-overlay" id="modal-req-<?= e((string) $row['request_id']) ?>">
        <div class="modal-box">
            <div class="modal-header">
                <h3>Visit Request: <?= e($row['reference_code']) ?></h3>
                <button type="button" class="modal-close" data-modal-close>&times;</button>
            </div>

            <div class="pass-details-grid mb-md">
                <div class="pass-field">
                    <label>Visitor Name</label>
                    <span><?= e($row['visitor_name']) ?></span>
                </div>
                <div class="pass-field">
                    <label>Mobile / Email</label>
                    <span><?= e($row['visitor_phone']) ?><br><small><?= e($row['visitor_email']) ?></small></span>
                </div>
                <div class="pass-field">
                    <label>Organization</label>
                    <span><?= e($row['organization']) ?></span>
                </div>
                <div class="pass-field">
                    <label>ID Proof Details</label>
                    <span><?= e($row['identification_details'] ?: 'Not Provided') ?></span>
                </div>
                <div class="pass-field">
                    <label>Person to Meet</label>
                    <span><?= e($row['host_name']) ?> (<?= e($row['department']) ?>)</span>
                </div>
                <div class="pass-field">
                    <label>Visitors Count</label>
                    <span><?= e((string) $row['number_of_visitors']) ?></span>
                </div>
                <div class="pass-field">
                    <label>Date of Visit</label>
                    <span><?= e(format_date($row['visit_date'])) ?></span>
                </div>
                <div class="pass-field">
                    <label>Expected Window</label>
                    <span><?= e(format_time($row['expected_entry_time'])) ?> &ndash; <?= e(format_time($row['expected_exit_time'])) ?></span>
                </div>
                <div class="pass-field full-span">
                    <label>Purpose of Visit</label>
                    <span><?= e($row['purpose']) ?></span>
                </div>
            </div>

            <?php if ($row['status'] === 'Pending'): ?>
                <form method="POST" action="">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="decide">
                    <input type="hidden" name="request_id" value="<?= e((string) $row['request_id']) ?>">

                    <div class="form-group">
                        <label for="remarks-<?= e((string) $row['request_id']) ?>">Approver Remarks (required if rejecting)</label>
                        <textarea id="remarks-<?= e((string) $row['request_id']) ?>" name="remarks" rows="2" class="form-control" placeholder="Add meeting room note or rejection reason..."></textarea>
                    </div>

                    <div class="form-actions">
                        <button type="submit" name="decision" value="Approved" class="btn btn-success" data-confirm="Approve this visit request and generate a digital Gate Pass?">
                            Approve &amp; Issue Pass
                        </button>
                        <button type="submit" name="decision" value="Rejected" class="btn btn-danger" data-confirm="Reject this visit request?">
                            Reject Request
                        </button>
                        <button type="button" class="btn btn-outline" data-modal-close>Close</button>
                    </div>
                </form>
            <?php else: ?>
                <div class="alert <?= $row['status'] === 'Approved' ? 'alert-success' : 'alert-danger' ?>">
                    <strong>Decision: <?= e($row['status']) ?></strong>
                    by <?= e($row['approver_name'] ?: 'Staff') ?> on <?= e(format_datetime($row['approved_at'])) ?>.
                    <?php if (!empty($row['remarks'])): ?>
                        <div class="mt-sm"><strong>Remarks:</strong> <?= e($row['remarks']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="form-actions">
                    <?php if ($row['status'] === 'Approved'): ?>
                        <a href="<?= e(base_url('generate_pass.php?request_id=' . (int) $row['request_id'])) ?>" class="btn btn-teal">View / Print Gate Pass</a>
                    <?php endif; ?>
                    <button type="button" class="btn btn-outline" data-modal-close>Close</button>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endforeach; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
