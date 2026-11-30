<?php
/**
 * Shared Helper, Validation, CSRF, and Formatting Functions
 * Visitor Gate Pass System
 */

declare(strict_types=1);

/**
 * Escape string for safe HTML output (XSS mitigation).
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Standard institutional departments list.
 */
function departments_list(): array
{
    return [
        'Administration',
        'Computer Science',
        'Electronics & Communication',
        'Mechanical Engineering',
        'Civil Engineering',
        'Information Technology',
        'Training & Placement',
        'Human Resources',
        'Accounts & Finance',
        'Campus Security',
        'Library',
    ];
}

/**
 * Set a one-time flash notification in session.
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash_message'] = [
        'type' => $type,
        'message' => $message,
    ];
}

/**
 * Retrieve and clear the flash notification.
 */
function get_flash(): ?array
{
    if (!empty($_SESSION['flash_message'])) {
        $flash = $_SESSION['flash_message'];
        unset($_SESSION['flash_message']);
        return $flash;
    }
    return null;
}

/**
 * Render flash banner HTML if present.
 */
function render_flash(): string
{
    $flash = get_flash();
    if (!$flash) {
        return '';
    }
    $allowedTypes = ['success', 'danger', 'warning', 'info'];
    $type = in_array($flash['type'], $allowedTypes, true) ? $flash['type'] : 'info';
    return '<div class="alert alert-' . e($type) . ' no-print" role="alert">' . e($flash['message']) . '</div>';
}

/**
 * Generate or return the current session CSRF token.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Return a hidden HTML input containing the CSRF token.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Validate submitted CSRF token against session token.
 */
function verify_csrf_token(?string $token): bool
{
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Redirect cleanly to an application path.
 */
function redirect(string $path): never
{
    $target = (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '/'))
        ? $path
        : base_url($path);
    header('Location: ' . $target);
    exit;
}

/**
 * Validate email address format.
 */
function is_valid_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Validate phone number (10 to 15 digits, optional leading +).
 */
function is_valid_phone(string $phone): bool
{
    $cleaned = preg_replace('/[\s\-()]/', '', $phone);
    return (bool) preg_match('/^\+?[0-9]{10,15}$/', (string) $cleaned);
}

/**
 * Normalize phone number by trimming whitespace.
 */
function normalize_phone(string $phone): string
{
    return trim((string) preg_replace('/\s+/', ' ', $phone));
}

/**
 * Return badge CSS class for statuses and roles.
 */
function status_badge_class(string $status): string
{
    return match (strtolower(trim($status))) {
        'approved', 'inside', 'active' => 'badge-success',
        'pending', 'expected' => 'badge-warning',
        'rejected', 'expired', 'inactive' => 'badge-danger',
        'checked out', 'used' => 'badge-info',
        'not arrived' => 'badge-neutral',
        'admin' => 'badge-navy',
        'employee' => 'badge-teal',
        'security' => 'badge-amber',
        default => 'badge-neutral',
    };
}

function format_date(?string $date): string
{
    if (empty($date)) {
        return '—';
    }
    $ts = strtotime($date);
    return $ts ? date('d M Y', $ts) : $date;
}

function format_time(?string $time): string
{
    if (empty($time)) {
        return '—';
    }
    $ts = strtotime($time);
    return $ts ? date('h:i A', $ts) : $time;
}

function format_datetime(?string $dt): string
{
    if (empty($dt)) {
        return '—';
    }
    $ts = strtotime($dt);
    return $ts ? date('d M Y, h:i A', $ts) : $dt;
}

/**
 * Generate a unique alphanumeric reference or pass code verified against DB.
 */
function generate_unique_code(mysqli $conn, string $table, string $column, string $prefix): string
{
    $datePart = date('Ymd');
    for ($i = 0; $i < 15; $i++) {
        $randPart = strtoupper(bin2hex(random_bytes(2)));
        $code = $prefix . '-' . $datePart . '-' . $randPart;
        $stmt = $conn->prepare("SELECT 1 FROM `{$table}` WHERE `{$column}` = ? LIMIT 1");
        $stmt->bind_param('s', $code);
        $stmt->execute();
        $stmt->store_result();
        $exists = $stmt->num_rows > 0;
        $stmt->close();
        if (!$exists) {
            return $code;
        }
    }
    return $prefix . '-' . $datePart . '-' . strtoupper(substr(uniqid(), -5));
}

/**
 * Automatically mark past-date unarrived approved visits as Not Arrived / Expired.
 */
function sync_expired_statuses(mysqli $conn): void
{
    $sqlLogs = "UPDATE `visitor_logs` vl
                INNER JOIN `visit_requests` vr ON vl.request_id = vr.request_id
                SET vl.visitor_status = 'Not Arrived'
                WHERE vl.visitor_status = 'Expected'
                  AND vl.actual_entry_time IS NULL
                  AND vr.status = 'Approved'
                  AND vr.visit_date < CURDATE()";
    $conn->query($sqlLogs);

    $sqlPasses = "UPDATE `gate_passes` gp
                  INNER JOIN `visit_requests` vr ON gp.request_id = vr.request_id
                  LEFT JOIN `visitor_logs` vl ON gp.request_id = vl.request_id
                  SET gp.pass_status = 'Expired'
                  WHERE gp.pass_status = 'Approved'
                    AND vr.visit_date < CURDATE()
                    AND (vl.actual_entry_time IS NULL)";
    $conn->query($sqlPasses);
}

/**
 * Check if current script path matches a given target suffix for active menu styling.
 */
function is_active_page(string $needle): string
{
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    return str_ends_with($script, $needle) ? 'active' : '';
}
