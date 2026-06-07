<?php
require_once 'config.php';

// Check if user is logged in
if (!is_logged_in()) {
    redirect('login.php');
}

$user_role = get_user_role();
$full_name = $_SESSION['full_name'];

$database = new Database();
$db = $database->connect();

$message = '';
$error = '';

function ensure_user_profile_columns_exist($db) {
    try {
        $db->query("SELECT phone, address FROM users LIMIT 1");
    } catch (PDOException $e) {
        if (stripos($e->getMessage(), 'unknown column') !== false || stripos($e->getMessage(), '42S22') !== false) {
            $phoneColumn = $db->query("SHOW COLUMNS FROM users LIKE 'phone'")->fetch(PDO::FETCH_ASSOC);
            if (!$phoneColumn) {
                $db->exec("ALTER TABLE users ADD COLUMN phone VARCHAR(20) NULL AFTER email");
            }
            $addressColumn = $db->query("SHOW COLUMNS FROM users LIKE 'address'")->fetch(PDO::FETCH_ASSOC);
            if (!$addressColumn) {
                $db->exec("ALTER TABLE users ADD COLUMN address TEXT NULL AFTER phone");
            }
        }
    }
}

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'update_profile':
                ensure_user_profile_columns_exist($db);
                $email = sanitize_input($_POST['email']);
                $phone = sanitize_input($_POST['phone']);
                $address = sanitize_input($_POST['address']);
                
                if (empty($email)) {
                    $error = 'Email is required.';
                } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $error = 'Please enter a valid email address.';
                } else {
                    try {
                        $query = "UPDATE users SET email = :email, phone = :phone, address = :address WHERE id = :id";
                        $stmt = $db->prepare($query);
                        $stmt->bindParam(':email', $email);
                        $stmt->bindParam(':phone', $phone);
                        $stmt->bindParam(':address', $address);
                        $stmt->bindParam(':id', $_SESSION['user_id']);
                        $stmt->execute();
                        
                        // Update session
                        $_SESSION['email'] = $email;
                        
                        $message = 'Profile updated successfully!';
                    } catch(PDOException $e) {
                        $error = 'Error updating profile: ' . $e->getMessage();
                    }
                }
                break;
                
            case 'change_password':
                $current_password = $_POST['current_password'];
                $new_password = $_POST['new_password'];
                $confirm_password = $_POST['confirm_password'];
                
                if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
                    $error = 'All password fields are required.';
                } elseif (strlen($new_password) < MIN_PASSWORD_LENGTH) {
                    $error = 'New password must be at least ' . MIN_PASSWORD_LENGTH . ' characters long.';
                } elseif ($new_password !== $confirm_password) {
                    $error = 'New passwords do not match.';
                } else {
                    try {
                        // Verify current password
                        $query = "SELECT password_hash FROM users WHERE id = :id";
                        $stmt = $db->prepare($query);
                        $stmt->bindParam(':id', $_SESSION['user_id']);
                        $stmt->execute();
                        $user = $stmt->fetch(PDO::FETCH_ASSOC);
                        
                        if ($user && password_verify($current_password, $user['password_hash'])) {
                            // Hash new password
                            $password_hash = password_hash($new_password, HASH_ALGORITHM);
                            
                            $query = "UPDATE users SET password_hash = :password_hash WHERE id = :id";
                            $stmt = $db->prepare($query);
                            $stmt->bindParam(':password_hash', $password_hash);
                            $stmt->bindParam(':id', $_SESSION['user_id']);
                            $stmt->execute();
                            
                            $message = 'Password changed successfully!';
                        } else {
                            $error = 'Current password is incorrect.';
                        }
                    } catch(PDOException $e) {
                        $error = 'Error changing password: ' . $e->getMessage();
                    }
                }
                break;
        }
    }
}

// Get current user profile
$query = "SELECT * FROM users WHERE id = :id";
$stmt = $db->prepare($query);
$stmt->bindParam(':id', $_SESSION['user_id']);
$stmt->execute();
$user_profile = $stmt->fetch(PDO::FETCH_ASSOC);

// Get user statistics
$stats = [];
if ($user_role === 'director') {
    // Director stats
    $branches_query = "SELECT COUNT(*) as count FROM branches";
    $branches_stmt = $db->prepare($branches_query);
    $branches_stmt->execute();
    $stats['branches'] = $branches_stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    $users_query = "SELECT COUNT(*) as count FROM users WHERE is_active = 1";
    $users_stmt = $db->prepare($users_query);
    $users_stmt->execute();
    $stats['users'] = $users_stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    $students_query = "SELECT COUNT(*) as count FROM students WHERE is_active = 1";
    $students_stmt = $db->prepare($students_query);
    $students_stmt->execute();
    $stats['students'] = $students_stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
} elseif ($user_role === 'admin') {
    // Admin stats
    $branch_id = get_user_branch();
    $students_query = "SELECT COUNT(*) as count FROM students WHERE branch_id = :branch_id AND is_active = 1";
    $students_stmt = $db->prepare($students_query);
    $students_stmt->bindParam(':branch_id', $branch_id);
    $students_stmt->execute();
    $stats['students'] = $students_stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    $teachers_query = "SELECT COUNT(*) as count FROM users WHERE branch_id = :branch_id AND role = 'teacher' AND is_active = 1";
    $teachers_stmt = $db->prepare($teachers_query);
    $teachers_stmt->bindParam(':branch_id', $branch_id);
    $teachers_stmt->execute();
    $stats['teachers'] = $teachers_stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
} elseif ($user_role === 'bursar') {
    // Bursar stats
    $branch_id = get_user_branch();
    $is_global = $_SESSION['is_global_bursar'];
    
    $payments_query = "SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total FROM financial_records fr 
                    LEFT JOIN students s ON fr.student_id = s.id 
                    WHERE (:is_global = 1 OR s.branch_id = :branch_id)";
    $payments_stmt = $db->prepare($payments_query);
    $payments_stmt->bindParam(':is_global', $is_global);
    $payments_stmt->bindParam(':branch_id', $branch_id);
    $payments_stmt->execute();
    $payment_stats = $payments_stmt->fetch(PDO::FETCH_ASSOC);
    $stats['payments'] = $payment_stats['count'];
    $stats['total_revenue'] = $payment_stats['total'];
    
} elseif ($user_role === 'teacher') {
    // Teacher stats
    $branch_id = get_user_branch();
    $teacher_id = $_SESSION['user_id'];
    
    $records_query = "SELECT COUNT(*) as count FROM academic_records WHERE teacher_id = :teacher_id";
    $records_stmt = $db->prepare($records_query);
    $records_stmt->bindParam(':teacher_id', $teacher_id);
    $records_stmt->execute();
    $stats['academic_records'] = $records_stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    $students_query = "SELECT COUNT(DISTINCT student_id) as count FROM academic_records WHERE teacher_id = :teacher_id";
    $students_stmt = $db->prepare($students_query);
    $students_stmt->bindParam(':teacher_id', $teacher_id);
    $students_stmt->execute();
    $stats['students_taught'] = $students_stmt->fetch(PDO::FETCH_ASSOC)['count'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            width: 250px;
            background-color: #343a40;
            padding-top: 0;
            z-index: 1000;
            overflow-y: auto;
        }
        .sidebar-brand {
            display: flex; flex-direction: column; align-items: center;
            padding: 18px 12px 14px;
            background: linear-gradient(160deg, #0d1b4b, #1a3a8f);
            border-bottom: 3px solid #f0c040; text-decoration: none;
        }
        .sidebar-brand img { width:72px;height:72px;object-fit:contain;mix-blend-mode:lighten;margin-bottom:8px; }
        .sidebar-brand .school-name { color:#fff;font-size:.78rem;font-weight:700;text-align:center;letter-spacing:.5px;line-height:1.3; }
        .sidebar-brand .school-motto { color:#f0c040;font-size:.65rem;font-style:italic;text-align:center;margin-top:3px; }
        .sidebar .nav-link {
            color: #fff;
            padding: 12px 20px;
            border-radius: 0;
            transition: all 0.3s;
        }
        .sidebar .nav-link:hover,
        .sidebar .nav-link.active {
            background-color: #007bff;
            color: #fff;
        }
        .sidebar .nav-link i {
            width: 20px;
            margin-right: 10px;
        }
        .main-content {
            margin-left: 250px;
            padding: 76px 20px 20px 20px;
            min-height: 100vh;
        }
        .navbar-custom {
            background-color: #007bff !important;
            position: fixed;
            top: 0;
            left: 250px;
            right: 0;
            z-index: 999;
        }
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }
            .main-content {
                margin-left: 0;
            }
            .navbar-custom {
                left: 0;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <nav class="sidebar">
        <a class="sidebar-brand" href="dashboard_director.php">
            <img src="assets/images/logo.jpeg" alt="School Logo">
            <span class="school-name">Sara and Joy Schools</span>
            <span class="school-motto">"The Future Is Bright"</span>
        </a>
        <div class="nav flex-column pt-2">
            <a class="nav-link" href="dashboard_director.php">
                <i class="fas fa-tachometer-alt"></i> Dashboard
            </a>
            <a class="nav-link" href="users.php">
                <i class="fas fa-users"></i> Users
            </a>
            <a class="nav-link" href="branches.php">
                <i class="fas fa-building"></i> Branches
            </a>
            <a class="nav-link" href="students_director.php">
                <i class="fas fa-graduation-cap"></i> Students
            </a>
            <a class="nav-link" href="finances_director.php">
                <i class="fas fa-money-bill-wave"></i> Finances
            </a>
            <a class="nav-link" href="payments.php">
                <i class="fas fa-receipt"></i> Payments
            </a>
            <a class="nav-link" href="budget.php">
                <i class="fas fa-chart-pie"></i> Budget
            </a>
            <a class="nav-link" href="academic_director.php">
                <i class="fas fa-chart-line"></i> Academic
            </a>
            <a class="nav-link active" href="profile.php">
                <i class="fas fa-user-circle"></i> My Profile
            </a>
            <div class="mt-auto">
                <a class="nav-link text-danger" href="logout.php">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>
    </nav>

    <!-- Top Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark navbar-custom">
        <div class="container-fluid">
            <button class="btn btn-outline-light d-lg-none me-2 mobile-menu-btn" type="button" onclick="toggleMobileSidebar()" aria-label="Open navigation"><i class="fas fa-bars"></i></button>
            <span class="navbar-brand mb-0 h1">My Profile</span>
            <div class="navbar-nav ms-auto">
                <span class="navbar-text text-white">
                    <i class="fas fa-user"></i> <?php echo $full_name; ?>
                </span>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-md-8">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">Profile Information</h5>
                        </div>
                        <div class="card-body">
                            <?php if ($message): ?>
                                <div class="alert alert-success alert-dismissible fade show" role="alert">
                                    <?php echo $message; ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>

                            <?php if ($error): ?>
                                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                    <?php echo $error; ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>

                            <form method="POST" action="">
                                <input type="hidden" name="action" value="update_profile">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="username" class="form-label">Username</label>
                                            <input type="text" class="form-control" id="username" value="<?php echo htmlspecialchars($user_profile['username']); ?>" readonly>
                                            <small class="text-muted">Username cannot be changed</small>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="email" class="form-label">Email *</label>
                                            <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($user_profile['email']); ?>" required>
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="phone" class="form-label">Phone</label>
                                            <input type="tel" class="form-control" id="phone" name="phone" value="<?php echo htmlspecialchars($user_profile['phone'] ?? ''); ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="role" class="form-label">Role</label>
                                            <input type="text" class="form-control" id="role" value="<?php echo ucfirst($user_profile['role']); ?>" readonly>
                                        </div>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label for="address" class="form-label">Address</label>
                                    <textarea class="form-control" id="address" name="address" rows="3"><?php echo htmlspecialchars($user_profile['address'] ?? ''); ?></textarea>
                                </div>
                                <div class="mb-3">
                                    <label for="branch" class="form-label">Branch</label>
                                    <input type="text" class="form-control" id="branch" value="<?php echo htmlspecialchars($user_profile['branch_name'] ?? 'Global'); ?>" readonly>
                                </div>
                                <button type="submit" class="btn btn-primary">Update Profile</button>
                            </form>
                        </div>
                    </div>

                    <!-- Change Password -->
                    <div class="card mt-4">
                        <div class="card-header">
                            <h5 class="mb-0">Change Password</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="">
                                <input type="hidden" name="action" value="change_password">
                                <div class="mb-3">
                                    <label for="current_password" class="form-label">Current Password *</label>
                                    <input type="password" class="form-control" id="current_password" name="current_password" required>
                                </div>
                                <div class="mb-3">
                                    <label for="new_password" class="form-label">New Password *</label>
                                    <input type="password" class="form-control" id="new_password" name="new_password" required>
                                    <small class="text-muted">Minimum <?php echo MIN_PASSWORD_LENGTH; ?> characters</small>
                                </div>
                                <div class="mb-3">
                                    <label for="confirm_password" class="form-label">Confirm New Password *</label>
                                    <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                                </div>
                                <button type="submit" class="btn btn-warning">Change Password</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <!-- Profile Statistics -->
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">My Statistics</h5>
                        </div>
                        <div class="card-body">
                            <?php if ($user_role === 'director'): ?>
                                <div class="mb-3">
                                    <h6>Branches Managed</h6>
                                    <h3><?php echo number_format($stats['branches'] ?? 0); ?></h3>
                                </div>
                                <div class="mb-3">
                                    <h6>Total Users</h6>
                                    <h3><?php echo number_format($stats['users'] ?? 0); ?></h3>
                                </div>
                                <div class="mb-3">
                                    <h6>Total Students</h6>
                                    <h3><?php echo number_format($stats['students'] ?? 0); ?></h3>
                                </div>
                            <?php elseif ($user_role === 'admin'): ?>
                                <div class="mb-3">
                                    <h6>Students in Branch</h6>
                                    <h3><?php echo number_format($stats['students'] ?? 0); ?></h3>
                                </div>
                                <div class="mb-3">
                                    <h6>Teachers in Branch</h6>
                                    <h3><?php echo number_format($stats['teachers'] ?? 0); ?></h3>
                                </div>
                            <?php elseif ($user_role === 'bursar'): ?>
                                <div class="mb-3">
                                    <h6>Payments Recorded</h6>
                                    <h3><?php echo number_format($stats['payments'] ?? 0); ?></h3>
                                </div>
                                <div class="mb-3">
                                    <h6>Total Revenue</h6>
                                    <h3><?php echo format_currency($stats['total_revenue'] ?? 0); ?></h3>
                                </div>
                            <?php elseif ($user_role === 'teacher'): ?>
                                <div class="mb-3">
                                    <h6>Academic Records</h6>
                                    <h3><?php echo number_format($stats['academic_records'] ?? 0); ?></h3>
                                </div>
                                <div class="mb-3">
                                    <h6>Students Taught</h6>
                                    <h3><?php echo number_format($stats['students_taught'] ?? 0); ?></h3>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/mobile.js"></script>
</body>
</html>

