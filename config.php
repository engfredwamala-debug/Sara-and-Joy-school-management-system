<?php
// Database Configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'sara_joy_schools');

// Session Configuration
define('SESSION_LIFETIME', 3600); // 1 hour
define('SESSION_PATH', '/');

// Application Configuration
define('APP_NAME', 'Sara and Joy Schools Management System');
define('APP_VERSION', '1.0.0');
define('TIMEZONE', 'Africa/Lagos');

// Security Configuration
define('HASH_ALGORITHM', PASSWORD_DEFAULT);
define('MIN_PASSWORD_LENGTH', 8);

// Error Reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Set timezone
date_default_timezone_set(TIMEZONE);

// Start session
session_start();

// Automatically inject mobile sidebar overlay and toggle support into pages with a sidebar
if (!function_exists('inject_mobile_sidebar_support')) {
    ob_start(function ($buffer) {
        if (stripos($buffer, '<nav class="sidebar"') === false) {
            return $buffer;
        }

        $hasOverlay = stripos($buffer, 'class="sidebar-overlay"') !== false;
        $hasToggleButton = stripos($buffer, 'id="sidebarToggleBtn"') !== false || stripos($buffer, "id='sidebarToggleBtn'") !== false;
        $hasMobileScript = stripos($buffer, 'assets/js/mobile.js') !== false;

        $injection = '';
        if (!$hasToggleButton) {
            if (!$hasOverlay) {
                $injection .= "\n    <div class=\"sidebar-overlay\" aria-hidden=\"true\"></div>\n";
            }
            $injection .= "    <button id=\"sidebarToggleBtn\" class=\"sidebar-toggle-btn mobile-menu-btn\" type=\"button\" aria-label=\"Open navigation\">\n" .
                "        <i class=\"fas fa-bars\"></i>\n" .
                "    </button>\n";
        }

        if (!$hasMobileScript) {
            $injection .= "    <script src=\"assets/js/mobile.js\"></script>\n";
        }

        if ($injection === '') {
            return $buffer;
        }

        return preg_replace('#</body>#i', $injection . "\n</body>", $buffer, 1);
    });
}

// Database Connection Class
class Database {
    private $host = DB_HOST;
    private $user = DB_USER;
    private $pass = DB_PASS;
    private $dbname = DB_NAME;
    private $conn;

    public function connect() {
        $this->conn = null;

        try {
            $this->conn = new PDO('mysql:host=' . $this->host . ';dbname=' . $this->dbname, $this->user, $this->pass);
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch(PDOException $e) {
            echo 'Connection Error: ' . $e->getMessage();
        }

        return $this->conn;
    }
}

// Helper Functions
function sanitize_input($data) {
    $data = trim($data ?? '');
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

function redirect($url) {
    header("Location: $url");
    exit();
}

function is_logged_in() {
    return isset($_SESSION['user_id']);
}

function get_user_role() {
    return $_SESSION['user_role'] ?? null;
}

function get_user_branch() {
    return $_SESSION['branch_id'] ?? null;
}

function redirect_to_dashboard() {
    if (!is_logged_in()) {
        redirect('login.php');
    }

    if (get_user_role() === 'director') {
        redirect('dashboard_director.php');
    }

    redirect('school_management_system/dashboard.php');
}

function check_role($required_role) {
    if (!is_logged_in()) {
        redirect('login.php');
    }
    
    $user_role = get_user_role();
    
    // Director has access to everything
    if ($user_role === 'director') {
        return true;
    }
    
    // Check if user has one of the required roles
    if (is_array($required_role)) {
        if (in_array($user_role, $required_role, true)) {
            return true;
        }
    } elseif ($user_role === $required_role) {
        return true;
    }

    $_SESSION['error'] = 'Access denied. Insufficient permissions.';
    redirect_to_dashboard();
    return false;
}

function format_currency($amount) {
    return 'UGX ' . number_format((float) $amount, 0, '.', ',');
}

function get_request_scheme() {
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
        return strtolower(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'])[0]));
    }

    if (!empty($_SERVER['REQUEST_SCHEME'])) {
        return strtolower($_SERVER['REQUEST_SCHEME']);
    }

    if (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') {
        return 'https';
    }

    if (!empty($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443) {
        return 'https';
    }

    return 'http';
}

function get_request_host() {
    if (!empty($_SERVER['HTTP_X_FORWARDED_HOST'])) {
        return trim(explode(',', $_SERVER['HTTP_X_FORWARDED_HOST'])[0]);
    }
    if (!empty($_SERVER['HTTP_HOST'])) {
        return $_SERVER['HTTP_HOST'];
    }
    if (!empty($_SERVER['SERVER_NAME'])) {
        return $_SERVER['SERVER_NAME'];
    }
    return 'localhost';
}

function get_app_base_url() {
    $scheme = get_request_scheme();
    $host = get_request_host();
    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
    $basePath = rtrim(dirname($scriptName), '/\\');
    if ($basePath === '') {
        return "$scheme://$host";
    }
    return "$scheme://$host$basePath";
}

function app_url($path = '') {
    $url = get_app_base_url();
    $path = ltrim($path, '/');
    if ($path === '') {
        return $url;
    }
    return $url . '/' . $path;
}

function asset_url($path = '') {
    return app_url('assets/' . ltrim($path, '/'));
}

function get_current_term() {
    $month = date('n');
    if ($month >= 9 && $month <= 12) {
        return 'First Term';
    } elseif ($month >= 1 && $month <= 4) {
        return 'Second Term';
    } else {
        return 'Third Term';
    }
}

/**
 * Return a numeric sort key for a class name so classes sort:
 * Kinder One (1), Kinder Two (2), Kinder Three (3),
 * Nursery One (4), Nursery Two (5), Nursery Three (6),
 * Primary One (10), Primary Two (11) … Primary Seven (16)
 * Anything unrecognised sorts last (999).
 */
function class_sort_key($name) {
    $n = strtolower(trim(preg_replace('/[^a-z0-9]+/', ' ', $name)));
    $n = trim(preg_replace('/\s+/', ' ', $n));
    $map = [
        'kinder one'    => 1,  'kinder 1'    => 1,
        'kinder two'    => 2,  'kinder 2'    => 2,
        'kinder three'  => 3,  'kinder 3'    => 3,
        'nursery one'   => 4,  'nursery 1'   => 4,
        'nursery two'   => 5,  'nursery 2'   => 5,
        'nursery three' => 6,  'nursery 3'   => 6,
        'primary one'   => 10, 'primary 1'   => 10, 'p1' => 10,
        'primary two'   => 11, 'primary 2'   => 11, 'p2' => 11,
        'primary three' => 12, 'primary 3'   => 12, 'p3' => 12,
        'primary four'  => 13, 'primary 4'   => 13, 'p4' => 13,
        'primary five'  => 14, 'primary 5'   => 14, 'p5' => 14,
        'primary six'   => 15, 'primary 6'   => 15, 'p6' => 15,
        'primary seven' => 16, 'primary 7'   => 16, 'p7' => 16,
    ];
    return $map[$n] ?? 999;
}

/**
 * Sort an array of class name strings in school order.
 */
function sort_classes(array $classes): array {
    usort($classes, fn($a, $b) => class_sort_key($a) <=> class_sort_key($b));
    return $classes;
}

/**
 * Sort an array of rows by a class_name column in school order.
 */
function sort_rows_by_class(array $rows, string $col = 'class_name'): array {
    usort($rows, fn($a, $b) => class_sort_key($a[$col] ?? '') <=> class_sort_key($b[$col] ?? ''));
    return $rows;
}

function get_current_academic_year() {
    $year = date('Y');
    $month = date('n');
    
    if ($month >= 9) {
        return $year . '/' . ($year + 1);
    } else {
        return ($year - 1) . '/' . $year;
    }
}
?>
