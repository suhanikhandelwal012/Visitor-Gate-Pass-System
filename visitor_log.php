<?php
/**
 * Visitor Log Module
 * Security & Admin console for verifying approved passes and recording Check-In / Check-Out.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = require_role(['admin', 'security']);
$conn = get_db_connection();

sync_expired_statuses($conn);

// Handle Check-In & Check-Out POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Invalid security token. Please try again.');
        redirect('visitor_log.php');
    }

    $action = (string) ($_POST['action'] ?? '');
    $requestId = (int) ($_POST['request_id'] ?? 0);

    if ($requestId <= 0) {
        set_flash('danger', 'Invalid visit request selected.');
        redirect('visitor_log.php');
    }

    $stmt = $conn->prepare(
        "SELECT vr.request_id, vr.status AS request_status, vr.visit_date,
                gp.pass_number, gp.pass_status,
                vl.log_id, vl.actual_entry_time, vl.actual_exit_time, vl.visitor_status
         FROM `visit_requests` vr
         LEFT JOIN `gate_passes` gp ON vr.request_id = gp.request_id
         LEFT JOIN `visitor_logs` vl ON vr.request_id = vl.request_id
         WHERE vr.request_id = ?
         LIMIT 1"
    );
    $stmt->bind_param('i', $requestId);
    $stmt->execute();
    $record = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$record || $record['request_status'] !== 'Approved' || empty($record['pass_number'])) {
        set_flash('danger', 'Check-in denied: Only valid approved gate passes are accepted.');
        redirect('visitor_log.php');
    }

    if ($action === 'check_in') {
        if ($record['actual_entry_time'] !== null || $record['visitor_status'] === 'Inside' || $record['visitor_status'] === 'Checked Out') {
            set_flash('warning', 'Duplicate check-in prevented: Visitor has already checked in.');
        } elseif ($record['visitor_status'] === 'Not Arrived' || $record['pass_status'] === 'Expired') {
            set_flash('danger', 'Cannot check in an expired pass from a past date.');
        } else {
            $upd = $conn->prepare(
                "UPDATE `visitor_logs`
                 SET `security_id` = ?, `actual_entry_time` = NOW(), `visitor_status` = 'Inside'
                 WHERE `request_id` = ? AND `actual_entry_time` IS NULL"
            );
            $upd->bind_param('ii', $user['user_id'], $requestId);
            $upd->execute();
            $upd->close();
            set_flash('success', "Pass {$record['pass_number']} checked in successfully.");
        }
    } elseif ($action === 'check_out') {
        if ($record['actual_entry_time'] === null) {
            set_flash('danger', 'Cannot check out a visitor who has not checked in yet.');
        } elseif ($record['actual_exit_time'] !== null || $record['visitor_status'] === 'Checked Out') {
            set_flash('warning', 'Duplicate check-out prevented: Visitor has already checked out.');
        } else {
            $conn->begin_transaction();
            try {
                $updLog = $conn->prepare(
                    "UPDATE `visitor_logs`
                     SET `security_id` = ?, `actual_exit_time` = NOW(), `visitor_status` = 'Checked Out'
                     WHERE `request_id` = ? AND `actual_entry_time` IS NOT NULL AND `actual_exit_time` IS NULL"
                );
                $updLog->bind_param('ii', $user['user_id'], $requestId);
                $updLog->execute();
                $updLog->close();

                $updPass = $conn->prepare("UPDATE `gate_passes` SET `pass_status` = 'Used' WHERE `request_id` = ?");
                $updPass->bind_param('i', $requestId);
                $updPass->execute();
                $updPass->close();

                $conn->commit();
                set_flash('success', "Pass {$record['pass_number']} checked out successfully.");
            } catch (Throwable $e) {
                $conn->rollback();
                set_flash('danger', 'Failed to record check-out.');
            }
        }
    }

    redirect('visitor_log.php');
}

// Summary counts
$stats = [
    'total' => 0,
    'inside' => 0,
    'expected' => 0,
    'checked_out' => 0,
    'not_arrived' => 0,
];
$statRes = $conn->query("SELECT `visitor_status`, COUNT(*) AS cnt FROM `visitor_logs` GROUP BY `visitor_status`");
while ($s = $statRes->fetch_assoc()) {
    $stats['total'] += (int) $s['cnt'];
    match ($s['visitor_status']) {
        'Inside' => $stats['inside'] = (int) $s['cnt'],
        'Expected' => $stats['expected'] = (int) $s['cnt'],
        'Checked Out' => $stats['checked_out'] = (int) $s['cnt'],
        'Not Arrived' => $stats['not_arrived'] = (int) $s['cnt'],
        default => null,
    };
}

// Search & Filter
$search = trim((string) ($_GET['q'] ?? ''));
$filterDate = trim((string) ($_GET['visit_date'] ?? ''));
$filterStatus = trim((string) ($_GET['visitor_status'] ?? 'All'));

$whereClauses = ["vr.status = 'Approved'"];
$types = '';
$params = [];

if ($search !== '') {
    $whereClauses[] = "(v.full_name LIKE ? OR gp.pass_number LIKE ? OR u.full_name LIKE ?)";
    $like = '%' . $search . '%';
    $types .= 'sss';
    array_push($params, $like, $like, $like);
}
if ($filterDate !== '') {
    $whereClauses[] = "vr.visit_date = ?";
    $types .= 's';
    $params[] = $filterDate;
}
if ($filterStatus !== 'All' && in_array($filterStatus, ['Expected', 'Inside', 'Checked Out', 'Not Arrived'], true)) {
    $whereClauses[] = "vl.visitor_status = ?";
    $types .= 's';
    $params[] = $filterStatus;
}

$whereSql = 'WHERE ' . implode(' AND ', $whereClauses);

$sql = "SELECT vr.request_id, vr.visit_date, vr.expected_entry_time, vr.expected_exit_time, vr.department, vr.number_of_visitors,
               v.full_name AS visitor_name, v.phone AS visitor_phone, v.organization,
               u.full_name AS host_name,
               gp.pass_number, gp.pass_status,
               vl.log_id, vl.actual_entry_time, vl.actual_exit_time, vl.visitor_status,
               sec.full_name AS security_officer
        FROM `visitor_logs` vl
        INNER JOIN `visit_requests` vr ON vl.request_id = vr.request_id
        INNER JOIN `visitors` v ON vr.visitor_id = v.visitor_id
        INNER JOIN `users` u ON vr.host_id = u.user_id
        INNER JOIN `gate_passes` gp ON vr.request_id = gp.request_id
        LEFT JOIN `users` sec ON vl.security_id = sec.user_id
        {$whereSql}
        ORDER BY FIELD(vl.visitor_status, 'Inside', 'Expected', 'Checked Out', 'Not Arrived'), vr.visit_date DESC, vr.expected_entry_time ASC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$logs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$pageTitle = 'Visitor Entry / Exit Log';
$layoutMode = 'dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-label">Total Approved Passes</div>
        <div class="stat-value"><?= e((string) $stats['total']) ?></div>
        <div class="stat-sub">All logged visits</div>
    </div>
    <div class="stat-card stat-green">
        <div class="stat-label">Currently Inside</div>
        <div class="stat-value"><?= e((string) $stats['inside']) ?></div>
        <div class="stat-sub">Active on campus now</div>
    </div>
    <div class="stat-card stat-amber">
        <div class="stat-label">Expected Arrivals</div>
        <div class="stat-value"><?= e((string) $stats['expected']) ?></div>
        <div class="stat-sub">Awaiting gate check-in</div>
    </div>
    <div class="stat-card stat-teal">
        <div class="stat-label">Checked Out</div>
        <div class="stat-value"><?= e((string) $stats['checked_out']) ?></div>
        <div class="stat-sub">Not Arrived: <?= e((string) $stats['not_arrived']) ?></div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2>Visitor Gate Log</h2>
        <a href="<?= e(base_url('generate_pass.php')) ?>" class="btn btn-outline btn-sm">Verify Gate Passes</a>
    </div>

    <form method="GET" action="" class="filter-bar">
        <div class="filter-item">
            <label for="q">Search Visitor Name / Pass Number / Host</label>
            <input type="text" id="q" name="q" class="form-control" value="<?= e($search) ?>" placeholder="e.g. VGP-2026-1001 or visitor name">
        </div>
        <div class="filter-item" style="max-width: 180px;">
            <label for="visit_date">Visit Date</label>
            <input type="date" id="visit_date" name="visit_date" class="form-control" value="<?= e($filterDate) ?>">
        </div>
        <div class="filter-item" style="max-width: 190px;">
            <label for="visitor_status">Visitor Status</label>
            <select id="visitor_status" name="visitor_status" class="form-control">
                <option value="All" <?= $filterStatus === 'All' ? 'selected' : '' ?>>All Statuses</option>
                <option value="Expected" <?= $filterStatus === 'Expected' ? 'selected' : '' ?>>Expected</option>
                <option value="Inside" <?= $filterStatus === 'Inside' ? 'selected' : '' ?>>Inside</option>
                <option value="Checked Out" <?= $filterStatus === 'Checked Out' ? 'selected' : '' ?>>Checked Out</option>
                <option value="Not Arrived" <?= $filterStatus === 'Not Arrived' ? 'selected' : '' ?>>Not Arrived</option>
            </select>
        </div>
        <div>
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="<?= e(base_url('visitor_log.php')) ?>" class="btn btn-outline">Reset</a>
        </div>
    </form>

    <?php if (empty($logs)): ?>
        <p class="text-muted mb-0">No visitor log records match the current filter.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Pass No.</th>
                        <th>Visitor</th>
                        <th>Person to Meet</th>
                        <th>Visit Date</th>
                        <th>Actual Entry</th>
                        <th>Actual Exit</th>
                        <th>Status</th>
                        <th>Security Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td>
                                <code><?= e($log['pass_number']) ?></code>
                                <div class="text-sm text-muted">Visitors: <?= e((string) $log['number_of_visitors']) ?></div>
                            </td>
                            <td>
                                <strong><?= e($log['visitor_name']) ?></strong>
                                <div class="text-sm text-muted"><?= e($log['organization']) ?> &middot; <?= e($log['visitor_phone']) ?></div>
                            </td>
                            <td>
                                <?= e($log['host_name']) ?>
                                <div class="text-sm text-muted"><?= e($log['department']) ?></div>
                            </td>
                            <td>
                                <?= e(format_date($log['visit_date'])) ?>
                                <div class="text-sm text-muted"><?= e(format_time($log['expected_entry_time'])) ?> &ndash; <?= e(format_time($log['expected_exit_time'])) ?></div>
                            </td>
                            <td><?= e(format_datetime($log['actual_entry_time'])) ?></td>
                            <td><?= e(format_datetime($log['actual_exit_time'])) ?></td>
                            <td>
                                <span class="badge <?= e(status_badge_class($log['visitor_status'])) ?>"><?= e($log['visitor_status']) ?></span>
                                <?php if (!empty($log['security_officer'])): ?>
                                    <div class="text-sm text-muted">By <?= e($log['security_officer']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="action-group">
                                    <?php if ($log['visitor_status'] === 'Expected' && $log['actual_entry_time'] === null): ?>
                                        <form method="POST" action="" data-confirm="Record gate check-in for <?= e($log['visitor_name']) ?> (<?= e($log['pass_number']) ?>)?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="check_in">
                                            <input type="hidden" name="request_id" value="<?= e((string) $log['request_id']) ?>">
                                            <button type="submit" class="btn btn-success btn-sm">Check In</button>
                                        </form>
                                    <?php elseif ($log['visitor_status'] === 'Inside' && $log['actual_exit_time'] === null): ?>
                                        <form method="POST" action="" data-confirm="Record gate check-out for <?= e($log['visitor_name']) ?> (<?= e($log['pass_number']) ?>)?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="check_out">
                                            <input type="hidden" name="request_id" value="<?= e((string) $log['request_id']) ?>">
                                            <button type="submit" class="btn btn-primary btn-sm">Check Out</button>
                                        </form>
                                    <?php endif; ?>
                                    <a href="<?= e(base_url('generate_pass.php?request_id=' . (int) $log['request_id'])) ?>" class="btn btn-outline btn-sm">Pass</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
