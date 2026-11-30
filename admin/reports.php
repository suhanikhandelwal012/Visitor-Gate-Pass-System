<?php
/**
 * Administrator - Reports, Visit Request CRUD, CSV Export & Contact Inquiries
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$admin = require_role(['admin']);
$conn = get_db_connection();

sync_expired_statuses($conn);

// Handle Update / Delete Visit Request & Delete Contact Message
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Invalid security token.');
        redirect('admin/reports.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'update_request') {
        $requestId = (int) ($_POST['request_id'] ?? 0);
        $visitDate = trim((string) ($_POST['visit_date'] ?? ''));
        $entryTime = trim((string) ($_POST['expected_entry_time'] ?? ''));
        $exitTime = trim((string) ($_POST['expected_exit_time'] ?? ''));
        $department = trim((string) ($_POST['department'] ?? ''));
        $purpose = trim((string) ($_POST['purpose'] ?? ''));

        if ($requestId <= 0 || $visitDate === '' || $entryTime === '' || $exitTime === '' || $exitTime <= $entryTime || $department === '' || strlen($purpose) < 5) {
            set_flash('danger', 'Please provide valid visit schedule, department, and purpose.');
            redirect('admin/reports.php');
        }

        $entrySql = strlen($entryTime) === 5 ? $entryTime . ':00' : $entryTime;
        $exitSql = strlen($exitTime) === 5 ? $exitTime . ':00' : $exitTime;

        $upd = $conn->prepare(
            "UPDATE `visit_requests`
             SET `visit_date` = ?, `expected_entry_time` = ?, `expected_exit_time` = ?, `department` = ?, `purpose` = ?
             WHERE `request_id` = ?"
        );
        $upd->bind_param('sssssi', $visitDate, $entrySql, $exitSql, $department, $purpose, $requestId);
        $upd->execute();
        $upd->close();
        set_flash('success', 'Visit request updated successfully.');
        redirect('admin/reports.php');
    } elseif ($action === 'delete_request') {
        $requestId = (int) ($_POST['request_id'] ?? 0);
        if ($requestId > 0) {
            $del = $conn->prepare("DELETE FROM `visit_requests` WHERE `request_id` = ?");
            $del->bind_param('i', $requestId);
            $del->execute();
            $del->close();
            set_flash('success', 'Visit request deleted.');
        }
        redirect('admin/reports.php');
    } elseif ($action === 'delete_message') {
        $msgId = (int) ($_POST['message_id'] ?? 0);
        if ($msgId > 0) {
            $del = $conn->prepare("DELETE FROM `contact_messages` WHERE `message_id` = ?");
            $del->bind_param('i', $msgId);
            $del->execute();
            $del->close();
            set_flash('success', 'Contact inquiry removed.');
        }
        redirect('admin/reports.php');
    }
}

// Filters
$fromDate = trim((string) ($_GET['from_date'] ?? ''));
$toDate = trim((string) ($_GET['to_date'] ?? ''));
$status = trim((string) ($_GET['status'] ?? 'All'));
$department = trim((string) ($_GET['department'] ?? 'All'));

$whereClauses = [];
$types = '';
$params = [];

if ($fromDate !== '') {
    $whereClauses[] = "vr.visit_date >= ?";
    $types .= 's';
    $params[] = $fromDate;
}
if ($toDate !== '') {
    $whereClauses[] = "vr.visit_date <= ?";
    $types .= 's';
    $params[] = $toDate;
}
if ($status !== 'All' && in_array($status, ['Pending', 'Approved', 'Rejected'], true)) {
    $whereClauses[] = "vr.status = ?";
    $types .= 's';
    $params[] = $status;
}
if ($department !== 'All' && $department !== '') {
    $whereClauses[] = "vr.department = ?";
    $types .= 's';
    $params[] = $department;
}

$whereSql = !empty($whereClauses) ? ('WHERE ' . implode(' AND ', $whereClauses)) : '';

$sql = "SELECT vr.*,
               v.full_name AS visitor_name, v.phone AS visitor_phone, v.email AS visitor_email, v.organization,
               u.full_name AS host_name,
               gp.pass_number, gp.pass_status,
               vl.visitor_status, vl.actual_entry_time, vl.actual_exit_time
        FROM `visit_requests` vr
        INNER JOIN `visitors` v ON vr.visitor_id = v.visitor_id
        INNER JOIN `users` u ON vr.host_id = u.user_id
        LEFT JOIN `gate_passes` gp ON vr.request_id = gp.request_id
        LEFT JOIN `visitor_logs` vl ON vr.request_id = vl.request_id
        {$whereSql}
        ORDER BY vr.visit_date DESC, vr.request_id DESC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$records = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// CSV Export
if (($_GET['export'] ?? '') === 'csv') {
    $safeCsv = static function (?string $val): string {
        $s = (string) $val;
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $s;
        }
        return $s;
    };

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="visitor_report_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Reference ID', 'Pass Number', 'Visitor Name', 'Organization', 'Phone', 'Host', 'Department', 'Visit Date', 'Approval Status', 'Visitor Status', 'Actual Entry', 'Actual Exit']);
    foreach ($records as $r) {
        fputcsv($out, [
            $safeCsv($r['reference_code']),
            $safeCsv($r['pass_number'] ?? 'N/A'),
            $safeCsv($r['visitor_name']),
            $safeCsv($r['organization']),
            $safeCsv($r['visitor_phone']),
            $safeCsv($r['host_name']),
            $safeCsv($r['department']),
            $safeCsv($r['visit_date']),
            $safeCsv($r['status']),
            $safeCsv($r['visitor_status'] ?? 'N/A'),
            $safeCsv($r['actual_entry_time'] ?? ''),
            $safeCsv($r['actual_exit_time'] ?? ''),
        ]);
    }
    fclose($out);
    exit;
}

// Contact inquiries
$inquiries = $conn->query("SELECT * FROM `contact_messages` ORDER BY `created_at` DESC LIMIT 20")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Visitor Reports & Inquiries';
$layoutMode = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="card mb-lg">
    <div class="card-header">
        <h2>Visitor Requests &amp; Gate Log Report (<?= e((string) count($records)) ?> records)</h2>
        <div class="action-group">
            <a href="?from_date=<?= e(urlencode($fromDate)) ?>&to_date=<?= e(urlencode($toDate)) ?>&status=<?= e(urlencode($status)) ?>&department=<?= e(urlencode($department)) ?>&export=csv" class="btn btn-teal btn-sm">Export CSV</a>
        </div>
    </div>

    <form method="GET" action="" class="filter-bar">
        <div class="filter-item">
            <label for="from_date">From Date</label>
            <input type="date" id="from_date" name="from_date" class="form-control" value="<?= e($fromDate) ?>">
        </div>
        <div class="filter-item">
            <label for="to_date">To Date</label>
            <input type="date" id="to_date" name="to_date" class="form-control" value="<?= e($toDate) ?>">
        </div>
        <div class="filter-item">
            <label for="status">Approval Status</label>
            <select id="status" name="status" class="form-control">
                <option value="All" <?= $status === 'All' ? 'selected' : '' ?>>All</option>
                <option value="Pending" <?= $status === 'Pending' ? 'selected' : '' ?>>Pending</option>
                <option value="Approved" <?= $status === 'Approved' ? 'selected' : '' ?>>Approved</option>
                <option value="Rejected" <?= $status === 'Rejected' ? 'selected' : '' ?>>Rejected</option>
            </select>
        </div>
        <div class="filter-item">
            <label for="department">Department</label>
            <select id="department" name="department" class="form-control">
                <option value="All" <?= $department === 'All' ? 'selected' : '' ?>>All Departments</option>
                <?php foreach (departments_list() as $d): ?>
                    <option value="<?= e($d) ?>" <?= $department === $d ? 'selected' : '' ?>><?= e($d) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <button type="submit" class="btn btn-primary">Apply Filter</button>
            <a href="<?= e(base_url('admin/reports.php')) ?>" class="btn btn-outline">Reset</a>
        </div>
    </form>

    <?php if (empty($records)): ?>
        <p class="text-muted mb-0">No records match the selected filters.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Ref / Pass</th>
                        <th>Visitor</th>
                        <th>Host &amp; Dept</th>
                        <th>Visit Date</th>
                        <th>Approval</th>
                        <th>Gate Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($records as $r): ?>
                        <tr>
                            <td>
                                <code><?= e($r['reference_code']) ?></code>
                                <?php if (!empty($r['pass_number'])): ?>
                                    <div class="text-sm text-muted"><code><?= e($r['pass_number']) ?></code></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong><?= e($r['visitor_name']) ?></strong>
                                <div class="text-sm text-muted"><?= e($r['organization']) ?></div>
                            </td>
                            <td>
                                <?= e($r['host_name']) ?>
                                <div class="text-sm text-muted"><?= e($r['department']) ?></div>
                            </td>
                            <td><?= e(format_date($r['visit_date'])) ?></td>
                            <td><span class="badge <?= e(status_badge_class($r['status'])) ?>"><?= e($r['status']) ?></span></td>
                            <td>
                                <?php if (!empty($r['visitor_status'])): ?>
                                    <span class="badge <?= e(status_badge_class($r['visitor_status'])) ?>"><?= e($r['visitor_status']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted text-sm">&mdash;</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="action-group">
                                    <button type="button" class="btn btn-outline btn-sm" data-modal-open="modal-edit-req-<?= e((string) $r['request_id']) ?>">Edit</button>
                                    <form method="POST" action="" data-confirm="Delete request <?= e($r['reference_code']) ?>?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_request">
                                        <input type="hidden" name="request_id" value="<?= e((string) $r['request_id']) ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                    </form>
                                </div>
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
        <h2>Contact Us Inquiries (<?= e((string) count($inquiries)) ?>)</h2>
    </div>
    <?php if (empty($inquiries)): ?>
        <p class="text-muted mb-0">No contact inquiries have been submitted yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Sender</th>
                        <th>Subject</th>
                        <th>Message</th>
                        <th>Received At</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($inquiries as $inq): ?>
                        <tr>
                            <td>
                                <strong><?= e($inq['name']) ?></strong>
                                <div class="text-sm text-muted"><?= e($inq['email']) ?></div>
                            </td>
                            <td><?= e($inq['subject']) ?></td>
                            <td><?= e($inq['message']) ?></td>
                            <td><?= e(format_datetime($inq['created_at'])) ?></td>
                            <td>
                                <form method="POST" action="" data-confirm="Delete this inquiry?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_message">
                                    <input type="hidden" name="message_id" value="<?= e((string) $inq['message_id']) ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php foreach ($records as $r): ?>
    <div class="modal-overlay" id="modal-edit-req-<?= e((string) $r['request_id']) ?>">
        <div class="modal-box">
            <div class="modal-header">
                <h3>Edit Visit Request: <?= e($r['reference_code']) ?></h3>
                <button type="button" class="modal-close" data-modal-close>&times;</button>
            </div>
            <form method="POST" action="" data-validate novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_request">
                <input type="hidden" name="request_id" value="<?= e((string) $r['request_id']) ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Visit Date <span class="req">*</span></label>
                        <input type="date" name="visit_date" class="form-control" value="<?= e($r['visit_date']) ?>" required>
                        <span class="field-error"></span>
                    </div>
                    <div class="form-group">
                        <label>Department <span class="req">*</span></label>
                        <select name="department" class="form-control" required>
                            <?php foreach (departments_list() as $d): ?>
                                <option value="<?= e($d) ?>" <?= $r['department'] === $d ? 'selected' : '' ?>><?= e($d) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <span class="field-error"></span>
                    </div>
                    <div class="form-group">
                        <label>Expected Entry Time <span class="req">*</span></label>
                        <input type="time" id="edit_entry_<?= e((string) $r['request_id']) ?>" name="expected_entry_time" class="form-control" value="<?= e(substr($r['expected_entry_time'], 0, 5)) ?>" required>
                        <span class="field-error"></span>
                    </div>
                    <div class="form-group">
                        <label>Expected Exit Time <span class="req">*</span></label>
                        <input type="time" name="expected_exit_time" class="form-control" value="<?= e(substr($r['expected_exit_time'], 0, 5)) ?>" data-after-time="#edit_entry_<?= e((string) $r['request_id']) ?>" required>
                        <span class="field-error"></span>
                    </div>
                    <div class="form-group full-width">
                        <label>Purpose of Visit <span class="req">*</span></label>
                        <textarea name="purpose" rows="3" class="form-control" data-min-length="5" required><?= e($r['purpose']) ?></textarea>
                        <span class="field-error"></span>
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
