<?php
/**
 * Generate & Verify Digital Gate Pass Module
 * Displays printable passes strictly for Approved visit requests.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = require_role(['admin', 'employee', 'security']);
$conn = get_db_connection();

sync_expired_statuses($conn);

$requestId = (int) ($_GET['request_id'] ?? 0);
$passCode = trim((string) ($_GET['pass'] ?? ''));

$selectedPass = null;
$lookupError = '';

if ($requestId > 0 || $passCode !== '') {
    $cond = $requestId > 0 ? "vr.request_id = ?" : "gp.pass_number = ?";
    $sqlSingle = "SELECT vr.*,
                         v.full_name AS visitor_name, v.phone AS visitor_phone, v.email AS visitor_email,
                         v.organization, v.identification_details,
                         u.full_name AS host_name,
                         ap.decision, ap.remarks, ap.approved_at,
                         app_u.full_name AS approver_name,
                         gp.pass_number, gp.pass_status, gp.generated_at,
                         vl.visitor_status, vl.actual_entry_time, vl.actual_exit_time
                  FROM `visit_requests` vr
                  INNER JOIN `visitors` v ON vr.visitor_id = v.visitor_id
                  INNER JOIN `users` u ON vr.host_id = u.user_id
                  LEFT JOIN `approvals` ap ON vr.request_id = ap.request_id
                  LEFT JOIN `users` app_u ON ap.approver_id = app_u.user_id
                  LEFT JOIN `gate_passes` gp ON vr.request_id = gp.request_id
                  LEFT JOIN `visitor_logs` vl ON vr.request_id = vl.request_id
                  WHERE {$cond}
                  LIMIT 1";

    $stmt = $conn->prepare($sqlSingle);
    if ($requestId > 0) {
        $stmt->bind_param('i', $requestId);
    } else {
        $stmt->bind_param('s', $passCode);
    }
    $stmt->execute();
    $selectedPass = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$selectedPass) {
        $lookupError = 'No matching visit request or gate pass was found.';
    } elseif ($user['role'] === 'employee' && (int) $selectedPass['host_id'] !== $user['user_id']) {
        http_response_code(403);
        set_flash('danger', 'Unauthorized: Employees can only view gate passes for their own visitors.');
        redirect('generate_pass.php');
    }
}

// Compute directory list of passes / requests
$search = trim((string) ($_GET['q'] ?? ''));
$filterStatus = (string) ($_GET['status'] ?? 'All');

$whereClauses = [];
$types = '';
$params = [];

if ($user['role'] === 'employee') {
    $whereClauses[] = "vr.host_id = ?";
    $types .= 'i';
    $params[] = $user['user_id'];
} elseif ($user['role'] === 'security') {
    // Security only sees approved passes
    $whereClauses[] = "vr.status = 'Approved'";
}

if ($filterStatus !== 'All' && in_array($filterStatus, ['Approved', 'Used', 'Expired', 'Rejected'], true)) {
    if ($filterStatus === 'Rejected') {
        $whereClauses[] = "vr.status = 'Rejected'";
    } else {
        $whereClauses[] = "gp.pass_status = ?";
        $types .= 's';
        $params[] = $filterStatus;
    }
}

if ($search !== '') {
    $whereClauses[] = "(gp.pass_number LIKE ? OR vr.reference_code LIKE ? OR v.full_name LIKE ? OR v.organization LIKE ?)";
    $like = '%' . $search . '%';
    $types .= 'ssss';
    array_push($params, $like, $like, $like, $like);
}

$whereSql = !empty($whereClauses) ? ('WHERE ' . implode(' AND ', $whereClauses)) : '';

$listSql = "SELECT vr.request_id, vr.reference_code, vr.visit_date, vr.expected_entry_time, vr.expected_exit_time,
                   vr.department, vr.status AS request_status,
                   v.full_name AS visitor_name, v.phone AS visitor_phone, v.organization,
                   u.full_name AS host_name,
                   gp.pass_number, gp.pass_status, gp.generated_at,
                   vl.visitor_status
            FROM `visit_requests` vr
            INNER JOIN `visitors` v ON vr.visitor_id = v.visitor_id
            INNER JOIN `users` u ON vr.host_id = u.user_id
            LEFT JOIN `gate_passes` gp ON vr.request_id = gp.request_id
            LEFT JOIN `visitor_logs` vl ON vr.request_id = vl.request_id
            {$whereSql}
            ORDER BY vr.visit_date DESC, vr.request_id DESC";

$listStmt = $conn->prepare($listSql);
if ($types !== '') {
    $listStmt->bind_param($types, ...$params);
}
$listStmt->execute();
$passList = $listStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$listStmt->close();

$pageTitle = 'Digital Gate Passes';
$layoutMode = 'dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<?php if ($lookupError !== ''): ?>
    <div class="alert alert-danger no-print"><?= e($lookupError) ?></div>
<?php endif; ?>

<?php if ($selectedPass): ?>
    <?php if ($selectedPass['status'] !== 'Approved' || empty($selectedPass['pass_number'])): ?>
        <div class="card mb-lg no-print" style="border-left: 5px solid #dc2626;">
            <div class="card-header">
                <h2>Gate Pass Not Issued</h2>
                <span class="badge <?= e(status_badge_class($selectedPass['status'])) ?>"><?= e($selectedPass['status']) ?></span>
            </div>
            <p>
                Request <code><?= e($selectedPass['reference_code']) ?></code> for <strong><?= e($selectedPass['visitor_name']) ?></strong>
                cannot generate a valid Gate Pass because its current approval status is <strong><?= e($selectedPass['status']) ?></strong>.
            </p>
            <?php if (!empty($selectedPass['remarks'])): ?>
                <p class="mb-0"><strong>Remarks:</strong> <?= e($selectedPass['remarks']) ?></p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <?php
        $effectivePassStatus = $selectedPass['pass_status'] ?? 'Approved';
        if ($selectedPass['visitor_status'] === 'Checked Out') {
            $effectivePassStatus = 'Used';
        } elseif ($selectedPass['visitor_status'] === 'Not Arrived') {
            $effectivePassStatus = 'Expired';
        }
        ?>
        <div class="no-print mb-md" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; max-width:780px; margin:0 auto 16px;">
            <a href="<?= e(base_url('generate_pass.php')) ?>" class="btn btn-outline">&larr; All Gate Passes</a>
            <div class="action-group">
                <?php if (in_array($user['role'], ['admin', 'security'], true)): ?>
                    <a href="<?= e(base_url('visitor_log.php?q=' . urlencode($selectedPass['pass_number']))) ?>" class="btn btn-teal">Open in Visitor Log</a>
                <?php endif; ?>
                <button type="button" id="printPassBtn" class="btn btn-primary">Print Gate Pass</button>
            </div>
        </div>

        <article class="gate-pass-sheet mb-lg">
            <div class="pass-header">
                <div class="pass-org">
                    <h2><?= e(INSTITUTION_NAME) ?></h2>
                    <p>Official Digital Visitor Gate Pass &mdash; Security Verification Copy</p>
                </div>
                <div class="pass-number-box">
                    <small>Gate Pass Number</small>
                    <strong><?= e($selectedPass['pass_number']) ?></strong>
                </div>
            </div>

            <div class="pass-body">
                <div class="pass-status-strip">
                    <div>
                        <strong>Approval Status:</strong>
                        <span class="badge badge-success"><?= e($selectedPass['status']) ?></span>
                    </div>
                    <div>
                        <strong>Pass Status:</strong>
                        <span class="badge <?= e(status_badge_class($effectivePassStatus)) ?>"><?= e($effectivePassStatus) ?></span>
                    </div>
                    <div>
                        <strong>Reference ID:</strong>
                        <code><?= e($selectedPass['reference_code']) ?></code>
                    </div>
                </div>

                <div class="pass-details-grid">
                    <div class="pass-field">
                        <label>Visitor Name</label>
                        <span><?= e($selectedPass['visitor_name']) ?></span>
                    </div>
                    <div class="pass-field">
                        <label>Visitor Contact Number</label>
                        <span><?= e($selectedPass['visitor_phone']) ?></span>
                    </div>
                    <div class="pass-field">
                        <label>Organization / Company</label>
                        <span><?= e($selectedPass['organization']) ?></span>
                    </div>
                    <div class="pass-field">
                        <label>Identification Details</label>
                        <span><?= e($selectedPass['identification_details'] ?: 'Verify Photo ID at Gate') ?></span>
                    </div>
                    <div class="pass-field">
                        <label>Person to Meet</label>
                        <span><?= e($selectedPass['host_name']) ?></span>
                    </div>
                    <div class="pass-field">
                        <label>Department</label>
                        <span><?= e($selectedPass['department']) ?></span>
                    </div>
                    <div class="pass-field">
                        <label>Date of Visit</label>
                        <span><?= e(format_date($selectedPass['visit_date'])) ?></span>
                    </div>
                    <div class="pass-field">
                        <label>Approved Entry &amp; Exit Time</label>
                        <span><?= e(format_time($selectedPass['expected_entry_time'])) ?> &ndash; <?= e(format_time($selectedPass['expected_exit_time'])) ?></span>
                    </div>
                    <div class="pass-field">
                        <label>Number of Visitors</label>
                        <span><?= e((string) $selectedPass['number_of_visitors']) ?></span>
                    </div>
                    <div class="pass-field">
                        <label>Pass Generation Date</label>
                        <span><?= e(format_datetime($selectedPass['generated_at'])) ?></span>
                    </div>
                    <div class="pass-field full-span">
                        <label>Purpose of Visit</label>
                        <span><?= e($selectedPass['purpose']) ?></span>
                    </div>
                </div>
            </div>

            <div class="pass-footer">
                <div class="text-sm text-muted">
                    <strong>Approved By:</strong> <?= e($selectedPass['approver_name'] ?: 'Authorized Staff') ?><br>
                    <strong>Note:</strong> Valid only on <?= e(format_date($selectedPass['visit_date'])) ?>. Present this pass at the Main Gate Security Desk.
                </div>
                <div class="signature-block">
                    <div class="signature-line">Security Officer Sign / Stamp</div>
                </div>
            </div>
        </article>
    <?php endif; ?>
<?php endif; ?>

<div class="card no-print">
    <div class="card-header">
        <h2>Gate Pass Directory</h2>
        <span class="text-muted text-sm">Only approved requests have active printable gate passes</span>
    </div>

    <form method="GET" action="" class="filter-bar">
        <div class="filter-item">
            <label for="q">Search Pass Number, Ref ID, or Visitor Name</label>
            <input type="text" id="q" name="q" class="form-control" value="<?= e($search) ?>" placeholder="e.g. VGP-2026-1001 or visitor name">
        </div>
        <div class="filter-item" style="max-width: 210px;">
            <label for="status">Pass Status</label>
            <select id="status" name="status" class="form-control">
                <option value="All" <?= $filterStatus === 'All' ? 'selected' : '' ?>>All</option>
                <option value="Approved" <?= $filterStatus === 'Approved' ? 'selected' : '' ?>>Approved</option>
                <option value="Used" <?= $filterStatus === 'Used' ? 'selected' : '' ?>>Used</option>
                <option value="Expired" <?= $filterStatus === 'Expired' ? 'selected' : '' ?>>Expired</option>
                <?php if ($user['role'] !== 'security'): ?>
                    <option value="Rejected" <?= $filterStatus === 'Rejected' ? 'selected' : '' ?>>Rejected</option>
                <?php endif; ?>
            </select>
        </div>
        <div>
            <button type="submit" class="btn btn-primary">Search</button>
            <a href="<?= e(base_url('generate_pass.php')) ?>" class="btn btn-outline">Reset</a>
        </div>
    </form>

    <?php if (empty($passList)): ?>
        <p class="text-muted mb-0">No gate passes matched your search criteria.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Pass Number</th>
                        <th>Visitor</th>
                        <th>Person to Meet</th>
                        <th>Visit Date</th>
                        <th>Request Status</th>
                        <th>Pass Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($passList as $p): ?>
                        <?php
                        $pStatus = $p['pass_status'] ?? ($p['request_status'] === 'Rejected' ? 'Rejected' : 'Pending');
                        ?>
                        <tr>
                            <td>
                                <?php if (!empty($p['pass_number'])): ?>
                                    <code><?= e($p['pass_number']) ?></code>
                                <?php else: ?>
                                    <span class="text-muted">Not Issued</span>
                                <?php endif; ?>
                                <div class="text-sm text-muted">Ref: <?= e($p['reference_code']) ?></div>
                            </td>
                            <td>
                                <strong><?= e($p['visitor_name']) ?></strong>
                                <div class="text-sm text-muted"><?= e($p['organization']) ?></div>
                            </td>
                            <td>
                                <?= e($p['host_name']) ?>
                                <div class="text-sm text-muted"><?= e($p['department']) ?></div>
                            </td>
                            <td><?= e(format_date($p['visit_date'])) ?></td>
                            <td><span class="badge <?= e(status_badge_class($p['request_status'])) ?>"><?= e($p['request_status']) ?></span></td>
                            <td><span class="badge <?= e(status_badge_class($pStatus)) ?>"><?= e($pStatus) ?></span></td>
                            <td>
                                <?php if ($p['request_status'] === 'Approved' && !empty($p['pass_number'])): ?>
                                    <a href="?request_id=<?= e((string) $p['request_id']) ?>" class="btn btn-teal btn-sm">View / Print Pass</a>
                                <?php else: ?>
                                    <span class="text-muted text-sm">Requires Approval</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
