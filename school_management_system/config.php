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
    $data = trim($data);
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

function check_role($required_role) {
    if (!is_logged_in()) {
        redirect('login.php');
    }
    
    $user_role = get_user_role();
    
    // Director has access to everything
    if ($user_role === 'director') {
        return true;
    }
    
    // Check if user has the required role
    if ($user_role !== $required_role) {
        $_SESSION['error'] = 'Access denied. Insufficient permissions.';
        redirect('dashboard.php');
    }
    
    return true;
}

function format_currency($amount) {
    return 'UGX ' . number_format((float) $amount, 0, '.', ',');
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
