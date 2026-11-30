<?php
/**
 * Database Configuration & Application Path Constants
 * Visitor Gate Pass System
 */

declare(strict_types=1);

define('APP_NAME', 'Visitor Gate Pass System');
define('INSTITUTION_NAME', 'Acropolis Institute of Engineering & Technology');
define('INSTITUTION_SHORT', 'VGPS Portal');

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'visitor_gate_pass_db');
define('DB_CHARSET', 'utf8mb4');

if (!defined('APP_ROOT')) {
    define('APP_ROOT', str_replace('\\', '/', realpath(__DIR__ . '/..')));
}

/**
 * Compute base URL dynamically so the app works both under
 * http://localhost/Visitor_Gate_Pass_System/ (XAMPP) and at web root.
 */
function detect_base_url(): string
{
    if (PHP_SAPI === 'cli' || empty($_SERVER['DOCUMENT_ROOT'])) {
        return '';
    }

    $docRoot = realpath($_SERVER['DOCUMENT_ROOT']);
    if ($docRoot === false) {
        return '';
    }

    $docRootNorm = rtrim(str_replace('\\', '/', $docRoot), '/');
    $appRootNorm = rtrim(APP_ROOT, '/');

    if (stripos($appRootNorm, $docRootNorm) === 0) {
        $relative = substr($appRootNorm, strlen($docRootNorm));
        return rtrim($relative, '/');
    }

    return '/Visitor_Gate_Pass_System';
}

if (!defined('BASE_URL')) {
    define('BASE_URL', detect_base_url());
}

/**
 * Build an application URL relative to the project root.
 */
function base_url(string $path = ''): string
{
    $cleanPath = ltrim($path, '/');
    if ($cleanPath === '') {
        return BASE_URL === '' ? '/' : BASE_URL . '/';
    }
    return BASE_URL . '/' . $cleanPath;
}

/**
 * Create and return a configured MySQLi connection.
 */
function get_db_connection(): mysqli
{
    static $conn = null;

    if ($conn instanceof mysqli) {
        return $conn;
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    try {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        $conn->set_charset(DB_CHARSET);
        return $conn;
    } catch (mysqli_sql_exception $e) {
        error_log('Database connection error: ' . $e->getMessage());
        http_response_code(500);
        die(
            '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Database Connection Error</title>' .
            '<style>body{font-family:Segoe UI,Arial,sans-serif;background:#f4f6f9;color:#1e293b;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;}' .
            '.box{background:#fff;padding:2rem;border-radius:10px;max-width:520px;box-shadow:0 4px 18px rgba(15,41,74,.1);border-top:4px solid #0f294a;}' .
            'h2{margin-top:0;color:#0f294a;}code{background:#f1f5f9;padding:2px 6px;border-radius:4px;}</style></head>' .
            '<body><div class="box"><h2>Database Unavailable</h2>' .
            '<p>Unable to connect to the <code>' . htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8') . '</code> database. ' .
            'Please ensure MySQL is running in XAMPP and run <a href="' . htmlspecialchars(base_url('install.php'), ENT_QUOTES, 'UTF-8') . '">install.php</a> or import <code>database/visitor_gate_pass_db.sql</code>.</p>' .
            '</div></body></html>'
        );
    }
}
