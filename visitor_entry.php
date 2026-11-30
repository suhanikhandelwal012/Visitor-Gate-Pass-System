<?php
/**
 * Visitor Entry & Request Tracking Module
 * Allows visitors and staff to submit visit requests and track status by reference ID.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$conn = get_db_connection();
$activeUser = current_user();

// Fetch active hosts (employees and admins) for "Person to Meet" dropdown
$hosts = [];
$hostRes = $conn->query(
    "SELECT `user_id`, `full_name`, `department`, `role`
     FROM `users`
     WHERE `is_active` = 1 AND `role` IN ('employee', 'admin')
     ORDER BY `full_name` ASC"
);
while ($row = $hostRes->fetch_assoc()) {
    $hosts[] = $row;
}

$errors = [];
$submittedRequest = null;

$formData = [
    'full_name' => '',
    'phone' => '',
    'email' => '',
    'organization' => '',
    'host_id' => ($activeUser && in_array($activeUser['role'], ['employee', 'admin'], true)) ? (string) $activeUser['user_id'] : '',
    'department' => ($activeUser && in_array($activeUser['role'], ['employee', 'admin'], true)) ? $activeUser['department'] : '',
    'purpose' => '',
    'visit_date' => date('Y-m-d'),
    'expected_entry_time' => '10:00',
    'expected_exit_time' => '12:00',
    'number_of_visitors' => '1',
    'identification_details' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_visit') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid security token. Please refresh and try again.';
    } else {
        $formData['full_name'] = trim((string) ($_POST['full_name'] ?? ''));
        $formData['phone'] = normalize_phone((string) ($_POST['phone'] ?? ''));
        $formData['email'] = strtolower(trim((string) ($_POST['email'] ?? '')));
        $formData['organization'] = trim((string) ($_POST['organization'] ?? ''));
        $formData['host_id'] = trim((string) ($_POST['host_id'] ?? ''));
        $formData['department'] = trim((string) ($_POST['department'] ?? ''));
        $formData['purpose'] = trim((string) ($_POST['purpose'] ?? ''));
        $formData['visit_date'] = trim((string) ($_POST['visit_date'] ?? ''));
        $formData['expected_entry_time'] = trim((string) ($_POST['expected_entry_time'] ?? ''));
        $formData['expected_exit_time'] = trim((string) ($_POST['expected_exit_time'] ?? ''));
        $formData['number_of_visitors'] = trim((string) ($_POST['number_of_visitors'] ?? '1'));
        $formData['identification_details'] = trim((string) ($_POST['identification_details'] ?? ''));

        if (strlen($formData['full_name']) < 2) {
            $errors[] = 'Visitor Full Name is required (at least 2 characters).';
        }
        if (!is_valid_phone($formData['phone'])) {
            $errors[] = 'Please enter a valid 10 to 15 digit mobile number.';
        }
        if (!is_valid_email($formData['email'])) {
            $errors[] = 'Please enter a valid email address.';
        }
        if ($formData['organization'] === '') {
            $errors[] = 'Organization / Company is required.';
        }
        $hostIdInt = (int) $formData['host_id'];
        $hostExists = false;
        $selectedHostName = '';
        foreach ($hosts as $h) {
            if ((int) $h['user_id'] === $hostIdInt) {
                $hostExists = true;
                $selectedHostName = $h['full_name'];
                break;
            }
        }
        if (!$hostExists) {
            $errors[] = 'Please select a valid Person to Meet.';
        }
        if ($formData['department'] === '') {
            $errors[] = 'Please select a Department.';
        }
        if (strlen($formData['purpose']) < 5) {
            $errors[] = 'Please provide a clear Purpose of Visit (at least 5 characters).';
        }

        // Date and time validation
        $dateObj = DateTime::createFromFormat('Y-m-d', $formData['visit_date']);
        if (!$dateObj || $dateObj->format('Y-m-d') !== $formData['visit_date']) {
            $errors[] = 'Please provide a valid Date of Visit.';
        } elseif ($formData['visit_date'] < date('Y-m-d')) {
            $errors[] = 'Date of Visit cannot be in the past.';
        }

        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $formData['expected_entry_time'])) {
            $errors[] = 'Please enter a valid Expected Entry Time.';
        }
        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $formData['expected_exit_time'])) {
            $errors[] = 'Please enter a valid Expected Exit Time.';
        } elseif ($formData['expected_exit_time'] <= $formData['expected_entry_time']) {
            $errors[] = 'Expected Exit Time must be later than Expected Entry Time.';
        }

        $numVisitors = filter_var($formData['number_of_visitors'], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 20]
        ]);
        if ($numVisitors === false) {
            $errors[] = 'Number of Visitors must be between 1 and 20.';
        }

        if (empty($errors)) {
            $conn->begin_transaction();
            try {
                // Upsert visitor profile by unique email to prevent duplicate visitor records
                $findStmt = $conn->prepare("SELECT `visitor_id` FROM `visitors` WHERE `email` = ? LIMIT 1");
                $findStmt->bind_param('s', $formData['email']);
                $findStmt->execute();
                $existingVisitor = $findStmt->get_result()->fetch_assoc();
                $findStmt->close();

                $idDetails = $formData['identification_details'] !== '' ? $formData['identification_details'] : null;

                if ($existingVisitor) {
                    $visitorId = (int) $existingVisitor['visitor_id'];
                    $updV = $conn->prepare(
                        "UPDATE `visitors` SET `full_name` = ?, `phone` = ?, `organization` = ?, `identification_details` = ? WHERE `visitor_id` = ?"
                    );
                    $updV->bind_param('ssssi', $formData['full_name'], $formData['phone'], $formData['organization'], $idDetails, $visitorId);
                    $updV->execute();
                    $updV->close();
                } else {
                    $insV = $conn->prepare(
                        "INSERT INTO `visitors` (`full_name`, `phone`, `email`, `organization`, `identification_details`) VALUES (?, ?, ?, ?, ?)"
                    );
                    $insV->bind_param('sssss', $formData['full_name'], $formData['phone'], $formData['email'], $formData['organization'], $idDetails);
                    $insV->execute();
                    $visitorId = (int) $conn->insert_id;
                    $insV->close();
                }

                $referenceCode = generate_unique_code($conn, 'visit_requests', 'reference_code', 'REQ');
                $entryTimeSql = strlen($formData['expected_entry_time']) === 5 ? $formData['expected_entry_time'] . ':00' : $formData['expected_entry_time'];
                $exitTimeSql = strlen($formData['expected_exit_time']) === 5 ? $formData['expected_exit_time'] . ':00' : $formData['expected_exit_time'];
                $status = 'Pending';

                $insReq = $conn->prepare(
                    "INSERT INTO `visit_requests`
                     (`reference_code`, `visitor_id`, `host_id`, `department`, `purpose`, `visit_date`, `expected_entry_time`, `expected_exit_time`, `number_of_visitors`, `status`)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $insReq->bind_param(
                    'siisssssis',
                    $referenceCode,
                    $visitorId,
                    $hostIdInt,
                    $formData['department'],
                    $formData['purpose'],
                    $formData['visit_date'],
                    $entryTimeSql,
                    $exitTimeSql,
                    $numVisitors,
                    $status
                );
                $insReq->execute();
                $insReq->close();

                $conn->commit();

                $submittedRequest = [
                    'reference_code' => $referenceCode,
                    'full_name' => $formData['full_name'],
                    'host_name' => $selectedHostName,
                    'department' => $formData['department'],
                    'visit_date' => $formData['visit_date'],
                    'expected_entry_time' => $entryTimeSql,
                    'expected_exit_time' => $exitTimeSql,
                    'status' => $status,
                ];

                // Reset visitor fields for next entry
                $formData['full_name'] = '';
                $formData['phone'] = '';
                $formData['email'] = '';
                $formData['organization'] = '';
                $formData['purpose'] = '';
                $formData['number_of_visitors'] = '1';
                $formData['identification_details'] = '';
            } catch (Throwable $e) {
                $conn->rollback();
                error_log('Visitor entry error: ' . $e->getMessage());
                $errors[] = 'Could not save visitor request due to a system error. Please try again.';
            }
        }
    }
}

// Handle Visit Request Status Tracking Lookup
$trackRef = trim((string) ($_GET['track_ref'] ?? ''));
$trackEmail = strtolower(trim((string) ($_GET['track_email'] ?? '')));
$trackedResult = null;
$trackError = '';

if ($trackRef !== '' || $trackEmail !== '') {
    if ($trackRef === '' || !is_valid_email($trackEmail)) {
        $trackError = 'Please enter both your Request Reference ID and Visitor Email Address.';
    } else {
        $tStmt = $conn->prepare(
            "SELECT vr.reference_code, vr.visit_date, vr.expected_entry_time, vr.expected_exit_time, vr.department, vr.purpose, vr.status,
                    v.full_name AS visitor_name, v.organization,
                    u.full_name AS host_name,
                    ap.remarks, ap.approved_at,
                    gp.pass_number, gp.pass_status
             FROM `visit_requests` vr
             INNER JOIN `visitors` v ON vr.visitor_id = v.visitor_id
             INNER JOIN `users` u ON vr.host_id = u.user_id
             LEFT JOIN `approvals` ap ON vr.request_id = ap.request_id
             LEFT JOIN `gate_passes` gp ON vr.request_id = gp.request_id
             WHERE vr.reference_code = ? AND v.email = ?
             LIMIT 1"
        );
        $tStmt->bind_param('ss', $trackRef, $trackEmail);
        $tStmt->execute();
        $trackedResult = $tStmt->get_result()->fetch_assoc();
        $tStmt->close();

        if (!$trackedResult) {
            $trackError = 'No visit request found matching that Reference ID and Email Address.';
        }
    }
}

$pageTitle = 'Visitor Entry Request';
$layoutMode = ($activeUser && in_array($activeUser['role'], ['admin', 'employee'], true)) ? 'dashboard' : 'public';
require_once __DIR__ . '/includes/header.php';
?>

<?php if ($layoutMode === 'public'): ?>
<section class="page-banner">
    <div class="container">
        <h1>Visitor Entry Request</h1>
        <p>Submit your visit request online. A digital Gate Pass will be issued upon host approval.</p>
    </div>
</section>
<section class="section-block">
    <div class="container">
<?php endif; ?>

<?php if ($submittedRequest): ?>
    <div class="card mb-lg" style="border-left: 5px solid #059669;">
        <div class="card-header">
            <h2>Visit Request Submitted Successfully</h2>
            <span class="badge badge-warning">Status: <?= e($submittedRequest['status']) ?></span>
        </div>
        <p>Your visitor entry request has been logged and sent for approval. Please keep your Reference ID for tracking.</p>
        <div class="pass-details-grid mb-md">
            <div class="pass-field">
                <label>Reference ID</label>
                <span><code><?= e($submittedRequest['reference_code']) ?></code></span>
            </div>
            <div class="pass-field">
                <label>Visitor Name</label>
                <span><?= e($submittedRequest['full_name']) ?></span>
            </div>
            <div class="pass-field">
                <label>Person to Meet</label>
                <span><?= e($submittedRequest['host_name']) ?> (<?= e($submittedRequest['department']) ?>)</span>
            </div>
            <div class="pass-field">
                <label>Scheduled Date &amp; Time</label>
                <span><?= e(format_date($submittedRequest['visit_date'])) ?>, <?= e(format_time($submittedRequest['expected_entry_time'])) ?> &ndash; <?= e(format_time($submittedRequest['expected_exit_time'])) ?></span>
            </div>
        </div>
        <p class="text-muted text-sm mb-0">Note: A valid Gate Pass will only be issued after the host or administrator approves your request.</p>
    </div>
<?php endif; ?>

<div class="card mb-lg">
    <div class="card-header">
        <h2>Visitor Entry Form</h2>
        <span class="badge badge-teal">All * fields are mandatory</span>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <strong>Please correct the following errors:</strong>
            <ul>
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="" data-validate novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="submit_visit">

        <div class="form-grid">
            <div class="form-group">
                <label for="full_name">Visitor Full Name <span class="req">*</span></label>
                <input type="text" id="full_name" name="full_name" class="form-control" value="<?= e($formData['full_name']) ?>" data-min-length="2" placeholder="Enter visitor full name" required>
                <span class="field-error"></span>
            </div>

            <div class="form-group">
                <label for="phone">Mobile Number <span class="req">*</span></label>
                <input type="tel" id="phone" name="phone" class="form-control" value="<?= e($formData['phone']) ?>" data-validate-phone placeholder="10-digit mobile number" required>
                <span class="field-error"></span>
            </div>

            <div class="form-group">
                <label for="email">Email Address <span class="req">*</span></label>
                <input type="email" id="email" name="email" class="form-control" value="<?= e($formData['email']) ?>" placeholder="visitor@company.com" required>
                <span class="field-error"></span>
            </div>

            <div class="form-group">
                <label for="organization">Organization / Company <span class="req">*</span></label>
                <input type="text" id="organization" name="organization" class="form-control" value="<?= e($formData['organization']) ?>" placeholder="Company, College, or Institution" required>
                <span class="field-error"></span>
            </div>

            <div class="form-group">
                <label for="host_id">Person to Meet <span class="req">*</span></label>
                <select id="host_id" name="host_id" class="form-control" required>
                    <option value="">-- Select Staff / Host --</option>
                    <?php foreach ($hosts as $h): ?>
                        <option
                            value="<?= e((string) $h['user_id']) ?>"
                            data-department="<?= e($h['department']) ?>"
                            <?= (string) $formData['host_id'] === (string) $h['user_id'] ? 'selected' : '' ?>
                        >
                            <?= e($h['full_name']) ?> (<?= e($h['department']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <span class="field-error"></span>
            </div>

            <div class="form-group">
                <label for="department">Department <span class="req">*</span></label>
                <select id="department" name="department" class="form-control" required>
                    <option value="">-- Select Department --</option>
                    <?php foreach (departments_list() as $dept): ?>
                        <option value="<?= e($dept) ?>" <?= $formData['department'] === $dept ? 'selected' : '' ?>>
                            <?= e($dept) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <span class="field-error"></span>
            </div>

            <div class="form-group">
                <label for="visit_date">Date of Visit <span class="req">*</span></label>
                <input type="date" id="visit_date" name="visit_date" class="form-control" min="<?= e(date('Y-m-d')) ?>" value="<?= e($formData['visit_date']) ?>" data-min-today required>
                <span class="field-error"></span>
            </div>

            <div class="form-group">
                <label for="number_of_visitors">Number of Visitors <span class="req">*</span></label>
                <input type="number" id="number_of_visitors" name="number_of_visitors" class="form-control" min="1" max="20" value="<?= e($formData['number_of_visitors']) ?>" required>
                <span class="field-error"></span>
            </div>

            <div class="form-group">
                <label for="expected_entry_time">Expected Entry Time <span class="req">*</span></label>
                <input type="time" id="expected_entry_time" name="expected_entry_time" class="form-control" value="<?= e($formData['expected_entry_time']) ?>" required>
                <span class="field-error"></span>
            </div>

            <div class="form-group">
                <label for="expected_exit_time">Expected Exit Time <span class="req">*</span></label>
                <input type="time" id="expected_exit_time" name="expected_exit_time" class="form-control" value="<?= e($formData['expected_exit_time']) ?>" data-after-time="#expected_entry_time" required>
                <span class="field-error"></span>
            </div>

            <div class="form-group full-width">
                <label for="identification_details">Optional Identification Details (Gov ID / Driving License / Emp ID)</label>
                <input type="text" id="identification_details" name="identification_details" class="form-control" value="<?= e($formData['identification_details']) ?>" placeholder="e.g. Aadhaar-XXXX-1234 or EmpID-502">
                <span class="field-error"></span>
            </div>

            <div class="form-group full-width">
                <label for="purpose">Purpose of Visit <span class="req">*</span></label>
                <textarea id="purpose" name="purpose" rows="3" class="form-control" data-min-length="5" placeholder="Describe the purpose of your visit..." required><?= e($formData['purpose']) ?></textarea>
                <span class="field-error"></span>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary btn-lg">Submit Visit Request</button>
            <button type="reset" class="btn btn-outline">Reset Form</button>
        </div>
    </form>
</div>

<div class="card" id="track-request">
    <div class="card-header">
        <h2>Track Visit Request Status</h2>
        <span class="text-muted text-sm">Check approval status using your Reference ID &amp; Email</span>
    </div>

    <form method="GET" action="#track-request" class="filter-bar">
        <div class="filter-item">
            <label for="track_ref">Reference ID</label>
            <input type="text" id="track_ref" name="track_ref" class="form-control" value="<?= e($trackRef) ?>" placeholder="e.g. REQ-2026-1001">
        </div>
        <div class="filter-item">
            <label for="track_email">Visitor Email</label>
            <input type="email" id="track_email" name="track_email" class="form-control" value="<?= e($trackEmail) ?>" placeholder="visitor@example.com">
        </div>
        <div>
            <button type="submit" class="btn btn-teal">Check Status</button>
        </div>
    </form>

    <?php if ($trackError !== ''): ?>
        <div class="alert alert-warning mb-0"><?= e($trackError) ?></div>
    <?php elseif ($trackedResult): ?>
        <div class="pass-details-grid">
            <div class="pass-field">
                <label>Reference ID</label>
                <span><code><?= e($trackedResult['reference_code']) ?></code></span>
            </div>
            <div class="pass-field">
                <label>Request Status</label>
                <span><span class="badge <?= e(status_badge_class($trackedResult['status'])) ?>"><?= e($trackedResult['status']) ?></span></span>
            </div>
            <div class="pass-field">
                <label>Visitor &amp; Organization</label>
                <span><?= e($trackedResult['visitor_name']) ?> (<?= e($trackedResult['organization']) ?>)</span>
            </div>
            <div class="pass-field">
                <label>Person to Meet</label>
                <span><?= e($trackedResult['host_name']) ?> &mdash; <?= e($trackedResult['department']) ?></span>
            </div>
            <div class="pass-field">
                <label>Visit Schedule</label>
                <span><?= e(format_date($trackedResult['visit_date'])) ?>, <?= e(format_time($trackedResult['expected_entry_time'])) ?> &ndash; <?= e(format_time($trackedResult['expected_exit_time'])) ?></span>
            </div>
            <div class="pass-field">
                <label>Digital Gate Pass</label>
                <span>
                    <?php if ($trackedResult['status'] === 'Approved' && !empty($trackedResult['pass_number'])): ?>
                        <code><?= e($trackedResult['pass_number']) ?></code>
                        <span class="badge <?= e(status_badge_class($trackedResult['pass_status'])) ?>"><?= e($trackedResult['pass_status']) ?></span>
                    <?php elseif ($trackedResult['status'] === 'Rejected'): ?>
                        Not Issued (Rejected)
                    <?php else: ?>
                        Pending Host Approval
                    <?php endif; ?>
                </span>
            </div>
            <?php if (!empty($trackedResult['remarks'])): ?>
                <div class="pass-field full-span">
                    <label>Approver Remarks</label>
                    <span><?= e($trackedResult['remarks']) ?></span>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php if ($layoutMode === 'public'): ?>
    </div>
</section>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
