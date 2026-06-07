<?php
require_once 'config.php';

// Check if user is logged in
if (!is_logged_in()) {
    redirect('login.php');
}

$user_role = get_user_role();
$full_name = $_SESSION['full_name'];
$branch_id = get_user_branch();
$is_global_bursar = $_SESSION['is_global_bursar'] ?? false;

// Get user-specific data
$database = new Database();
$db = $database->connect();

// Get branch name if user is assigned to a branch
$branch_name = '';
if ($branch_id) {
    $query = "SELECT name FROM branches WHERE id = :branch_id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':branch_id', $branch_id);
    $stmt->execute();
    $branch = $stmt->fetch(PDO::FETCH_ASSOC);
    $branch_name = $branch['name'] ?? '';
}

// Dashboard statistics based on role
$total_students = 0;
$total_branches = 0;
$total_financial_records = 0;
$total_academic_records = 0;

switch ($user_role) {
    case 'director':
        // Get total students across all branches
        $query = "SELECT COUNT(*) as count FROM students WHERE is_active = 1";
        $stmt = $db->prepare($query);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $total_students = $result['count'];
        
        // Get total branches
        $query = "SELECT COUNT(*) as count FROM branches";
        $stmt = $db->prepare($query);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $total_branches = $result['count'];
        break;
        
    case 'admin':
        // Get students in assigned branch
        $query = "SELECT COUNT(*) as count FROM students WHERE branch_id = :branch_id AND is_active = 1";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':branch_id', $branch_id);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $total_students = $result['count'];
        break;
        
    case 'bursar':
        if ($is_global_bursar) {
            // Global bursar sees all financial records
            $query = "SELECT COUNT(*) as count FROM financial_records";
            $stmt = $db->prepare($query);
            $stmt->execute();
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $total_financial_records = $result['count'];
        } else {
            // Branch-specific bursar sees financial records for their branch
            $query = "SELECT COUNT(*) as count FROM financial_records fr 
                     JOIN students s ON fr.student_id = s.id 
                     WHERE s.branch_id = :branch_id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':branch_id', $branch_id);
            $stmt->execute();
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $total_financial_records = $result['count'];
        }
        break;
        
    case 'teacher':
        // Get academic records for teacher's students
        $query = "SELECT COUNT(*) as count FROM academic_records WHERE teacher_id = :teacher_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':teacher_id', $_SESSION['user_id']);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $total_academic_records = $result['count'];
        break;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php"><?php echo APP_NAME; ?></a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link active" href="dashboard.php">Dashboard</a>
                    </li>
                    
                    <?php if ($user_role === 'director'): ?>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" id="directorDropdown" role="button" data-bs-toggle="dropdown">
                                Management
                            </a>
                            <ul class="dropdown-menu">
                                <li><a class="dropdown-item" href="branches.php">Branches</a></li>
                                <li><a class="dropdown-item" href="users.php">Users</a></li>
                            </ul>
                        </li>
                    <?php endif; ?>
                    
                    <?php if ($user_role === 'admin'): ?>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" id="adminDropdown" role="button" data-bs-toggle="dropdown">
                                Branch Management
                            </a>
                            <ul class="dropdown-menu">
                                <li><a class="dropdown-item" href="students.php">Students</a></li>
                                <li><a class="dropdown-item" href="teachers.php">Teachers</a></li>
                            </ul>
                        </li>
                    <?php endif; ?>
                    
                    <?php if ($user_role === 'bursar'): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="payments.php">Payments</a>
                        </li>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" id="bursarDropdown" role="button" data-bs-toggle="dropdown">
                                Fees & Reports
                            </a>
                            <ul class="dropdown-menu">
                                <li><a class="dropdown-item" href="fees.php">Fee Management</a></li>
                                <li><a class="dropdown-item" href="reports.php">Financial Reports</a></li>
                            </ul>
                        </li>
                    <?php endif; ?>
                    
                    <?php if ($user_role === 'teacher'): ?>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" id="teacherDropdown" role="button" data-bs-toggle="dropdown">
                                Academics
                            </a>
                            <ul class="dropdown-menu">
                                <li><a class="dropdown-item" href="my_students.php">My Students</a></li>
                                <li><a class="dropdown-item" href="academic_records.php">Academic Records</a></li>
                            </ul>
                        </li>
                    <?php endif; ?>
                </ul>
                
                <ul class="navbar-nav">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-user"></i> <?php echo $full_name; ?>
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="profile.php">Profile</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="logout.php">Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-12">
                <h2>Welcome, <?php echo $full_name; ?>!</h2>
                <p class="text-muted">
                    <?php 
                    echo ucfirst($user_role);
                    if ($branch_name) {
                        echo " - " . $branch_name;
                    }
                    if ($user_role === 'bursar' && $is_global_bursar) {
                        echo " (Global)";
                    }
                    ?>
                </p>
            </div>
        </div>

        <!-- Dashboard Cards -->
        <div class="row">
            <?php if ($user_role === 'director'): ?>
                <div class="col-md-4 mb-4">
                    <div class="card bg-primary text-white">
                        <div class="card-body">
                            <h5 class="card-title">Total Students</h5>
                            <h2><?php echo number_format($total_students); ?></h2>
                            <p class="card-text">Across all branches</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4 mb-4">
                    <div class="card bg-success text-white">
                        <div class="card-body">
                            <h5 class="card-title">Total Branches</h5>
                            <h2><?php echo number_format($total_branches); ?></h2>
                            <p class="card-text">School campuses</p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($user_role === 'admin'): ?>
                <div class="col-md-6 mb-4">
                    <div class="card bg-primary text-white">
                        <div class="card-body">
                            <h5 class="card-title">Total Students</h5>
                            <h2><?php echo number_format($total_students); ?></h2>
                            <p class="card-text">In <?php echo $branch_name; ?></p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($user_role === 'bursar'): ?>
                <div class="col-md-6 mb-4">
                    <div class="card bg-info text-white">
                        <div class="card-body">
                            <h5 class="card-title">Financial Records</h5>
                            <h2><?php echo number_format($total_financial_records); ?></h2>
                            <p class="card-text"><?php echo $is_global_bursar ? 'All branches' : $branch_name; ?></p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($user_role === 'teacher'): ?>
                <div class="col-md-6 mb-4">
                    <div class="card bg-warning text-dark">
                        <div class="card-body">
                            <h5 class="card-title">Academic Records</h5>
                            <h2><?php echo number_format($total_academic_records); ?></h2>
                            <p class="card-text">Records managed</p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Quick Actions -->
        <div class="row">
            <div class="col-12">
                <h4>Quick Actions</h4>
            </div>
            
            <?php if ($user_role === 'director'): ?>
                <div class="col-md-3 mb-3">
                    <a href="branches.php" class="btn btn-outline-primary w-100">
                        <i class="fas fa-building"></i> Manage Branches
                    </a>
                </div>
                <div class="col-md-3 mb-3">
                    <a href="users.php" class="btn btn-outline-success w-100">
                        <i class="fas fa-users"></i> Manage Users
                    </a>
                </div>
            <?php endif; ?>

            <?php if ($user_role === 'admin'): ?>
                <div class="col-md-3 mb-3">
                    <a href="students.php" class="btn btn-outline-primary w-100">
                        <i class="fas fa-graduation-cap"></i> Manage Students
                    </a>
                </div>
                <div class="col-md-3 mb-3">
                    <a href="teachers.php" class="btn btn-outline-info w-100">
                        <i class="fas fa-chalkboard-teacher"></i> Manage Teachers
                    </a>
                </div>
            <?php endif; ?>

            <?php if ($user_role === 'bursar'): ?>
                <div class="col-md-3 mb-3">
                    <a href="fees.php" class="btn btn-outline-success w-100">
                        <i class="fas fa-money-bill-wave"></i> Manage Fees
                    </a>
                </div>
                <div class="col-md-3 mb-3">
                    <a href="payments.php" class="btn btn-outline-info w-100">
                        <i class="fas fa-receipt"></i> Record Payments
                    </a>
                </div>
            <?php endif; ?>

            <?php if ($user_role === 'teacher'): ?>
                <div class="col-md-3 mb-3">
                    <a href="my_students.php" class="btn btn-outline-primary w-100">
                        <i class="fas fa-users"></i> My Students
                    </a>
                </div>
                <div class="col-md-3 mb-3">
                    <a href="academic_records.php" class="btn btn-outline-warning w-100">
                        <i class="fas fa-chart-line"></i> Academic Records
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
