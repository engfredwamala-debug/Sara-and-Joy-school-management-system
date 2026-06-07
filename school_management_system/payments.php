<?php
require_once 'config.php';

// Check if user is Bursar or Director
if (!is_logged_in()) {
    redirect('login.php');
}

$user_role = get_user_role();
$branch_id = get_user_branch();
$is_director = ($user_role === 'director');
$is_global_bursar = $_SESSION['is_global_bursar'] ?? false;
$dashboard_url = $is_director ? 'dashboard_director.php' : 'dashboard.php';

$database = new Database();
$db = $database->connect();

$message = '';
$error = '';

if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    unset($_SESSION['message']);
}

if (isset($_SESSION['error'])) {
    $error = $_SESSION['error'];
    unset($_SESSION['error']);
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_payment':
                $student_id = $_POST['student_id'];
                $transaction_type = sanitize_input($_POST['transaction_type']);
                $amount = $_POST['amount'];
                $description = sanitize_input($_POST['description']);
                $payment_method = sanitize_input($_POST['payment_method']);
                $transaction_date = $_POST['transaction_date'];
                $term = sanitize_input($_POST['term']);
                $academic_year = sanitize_input($_POST['academic_year']);
                
                if (empty($student_id) || empty($transaction_type) || empty($amount) || empty($transaction_date)) {
                    $error = 'Student, transaction type, amount, and date are required.';
                } elseif (!is_numeric($amount) || $amount <= 0) {
                    $error = 'Amount must be a positive number.';
                } else {
                    try {
                        $query = "INSERT INTO financial_records (student_id, bursar_id, transaction_type, amount, description, 
                                 payment_method, transaction_date, term, academic_year) 
                                 VALUES (:student_id, :bursar_id, :transaction_type, :amount, :description, 
                                 :payment_method, :transaction_date, :term, :academic_year)";
                        $stmt = $db->prepare($query);
                        $stmt->bindParam(':student_id', $student_id);
                        $stmt->bindParam(':bursar_id', $_SESSION['user_id']);
                        $stmt->bindParam(':transaction_type', $transaction_type);
                        $stmt->bindParam(':amount', $amount);
                        $stmt->bindParam(':description', $description);
                        $stmt->bindParam(':payment_method', $payment_method);
                        $stmt->bindParam(':transaction_date', $transaction_date);
                        $stmt->bindParam(':term', $term);
                        $stmt->bindParam(':academic_year', $academic_year);
                        $stmt->execute();
                        $_SESSION['message'] = 'Payment recorded successfully!';
                        redirect($_SERVER['PHP_SELF']);
                    } catch(PDOException $e) {
                        $error = 'Error recording payment: ' . $e->getMessage();
                    }
                }
                break;
                
            case 'edit_payment':
                $id = $_POST['payment_id'];
                $student_id = $_POST['student_id'];
                $transaction_type = sanitize_input($_POST['transaction_type']);
                $amount = $_POST['amount'];
                $description = sanitize_input($_POST['description']);
                $payment_method = sanitize_input($_POST['payment_method']);
                $transaction_date = $_POST['transaction_date'];
                $term = sanitize_input($_POST['term']);
                $academic_year = sanitize_input($_POST['academic_year']);
                
                if (empty($student_id) || empty($transaction_type) || empty($amount) || empty($transaction_date)) {
                    $error = 'Student, transaction type, amount, and date are required.';
                } elseif (!is_numeric($amount) || $amount <= 0) {
                    $error = 'Amount must be a positive number.';
                } else {
                    try {
                        $query = "UPDATE financial_records SET student_id = :student_id, transaction_type = :transaction_type, 
                                 amount = :amount, description = :description, payment_method = :payment_method, 
                                 transaction_date = :transaction_date, term = :term, academic_year = :academic_year 
                                 WHERE id = :id";
                        $stmt = $db->prepare($query);
                        $stmt->bindParam(':student_id', $student_id);
                        $stmt->bindParam(':transaction_type', $transaction_type);
                        $stmt->bindParam(':amount', $amount);
                        $stmt->bindParam(':description', $description);
                        $stmt->bindParam(':payment_method', $payment_method);
                        $stmt->bindParam(':transaction_date', $transaction_date);
                        $stmt->bindParam(':term', $term);
                        $stmt->bindParam(':academic_year', $academic_year);
                        $stmt->bindParam(':id', $id);
                        $stmt->execute();
                        $_SESSION['message'] = 'Payment updated successfully!';
                        redirect($_SERVER['PHP_SELF']);
                    } catch(PDOException $e) {
                        $error = 'Error updating payment: ' . $e->getMessage();
                    }
                }
                break;
                
            case 'delete_payment':
                $id = $_POST['payment_id'];
                try {
                    $query = "DELETE FROM financial_records WHERE id = :id";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':id', $id);
                    $stmt->execute();
                    $_SESSION['message'] = 'Payment deleted successfully!';
                    redirect($_SERVER['PHP_SELF']);
                } catch(PDOException $e) {
                    $error = 'Error deleting payment: ' . $e->getMessage();
                }
                break;
        }
    }
}

// Get branches for dropdown
$branches = [];
if ($is_director || $is_global_bursar) {
    $query = "SELECT * FROM branches ORDER BY name";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $branches = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Build query for students based on user role
$students_where_conditions = ["is_active = 1"];
$students_params = [];

if ($is_director || $is_global_bursar) {
    // Directors and Global Bursars can filter by branch
    $filter_branch = isset($_GET['branch_filter']) ? $_GET['branch_filter'] : '';
    if (!empty($filter_branch)) {
        $students_where_conditions[] = "branch_id = :branch_id";
        $students_params[':branch_id'] = $filter_branch;
    }
} else {
    // Branch-specific bursars only see their branch
    $students_where_conditions[] = "branch_id = :branch_id";
    $students_params[':branch_id'] = $branch_id;
}
$students_where = "WHERE " . implode(" AND ", $students_where_conditions);

// Get students for dropdown
$students_query = "SELECT id, admission_number, full_name, class FROM students $students_where ORDER BY full_name";
$students_stmt = $db->prepare($students_query);
foreach ($students_params as $param => $value) {
    $students_stmt->bindValue($param, $value);
}
$students_stmt->execute();
$students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);

// Build query for payments based on user role
$where_clause = "";
$params = [];

if ($is_director || $is_global_bursar) {
    // Directors and Global Bursars can filter by branch
    $filter_branch = isset($_GET['branch_filter']) ? $_GET['branch_filter'] : '';
    if (!empty($filter_branch)) {
        $where_clause = "WHERE s.branch_id = :branch_id";
        $params[':branch_id'] = $filter_branch;
    }
} else {
    // Branch-specific bursars only see their branch
    $where_clause = "WHERE s.branch_id = :branch_id";
    $params[':branch_id'] = $branch_id;
}

// Get financial records
$query = "SELECT fr.*, s.admission_number, s.full_name as student_name, s.class, b.name as branch_name, 
          u.full_name as bursar_name FROM financial_records fr 
          LEFT JOIN students s ON fr.student_id = s.id 
          LEFT JOIN branches b ON s.branch_id = b.id 
          LEFT JOIN users u ON fr.bursar_id = u.id 
          $where_clause 
          ORDER BY fr.transaction_date DESC, fr.created_at DESC";
$stmt = $db->prepare($query);
foreach ($params as $param => $value) {
    $stmt->bindValue($param, $value);
}
$stmt->execute();
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get payment for editing
$editing_payment = null;
if (isset($_GET['edit'])) {
    $edit_id = $_GET['edit'];
    $query = "SELECT * FROM financial_records WHERE id = :id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':id', $edit_id);
    $stmt->execute();
    $editing_payment = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Get current term and academic year
$current_term = get_current_term();
$current_academic_year = get_current_academic_year();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Management - <?php echo APP_NAME; ?></title>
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
            padding-top: 60px;
            z-index: 1000;
        }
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
            padding: 20px;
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
        <div class="nav flex-column">
            <a class="nav-link" href="<?php echo $dashboard_url; ?>">
                <i class="fas fa-tachometer-alt"></i> Dashboard
            </a>
            <?php if ($is_director): ?>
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
            <?php else: ?>
                <a class="nav-link" href="fees.php">
                    <i class="fas fa-coins"></i> Fees
                </a>
            <?php endif; ?>
            <a class="nav-link active" href="payments.php">
                <i class="fas fa-receipt"></i> Payments
            </a>
            <?php if ($is_director): ?>
                <a class="nav-link" href="academic_director.php">
                    <i class="fas fa-chart-line"></i> Academic
                </a>
            <?php else: ?>
                <a class="nav-link" href="reports.php">
                    <i class="fas fa-chart-bar"></i> Reports
                </a>
            <?php endif; ?>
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
            <span class="navbar-brand mb-0 h1">Payment Management</span>
            <div class="navbar-nav ms-auto">
                <span class="navbar-text text-white">
                    <i class="fas fa-user"></i> <?php echo $_SESSION['full_name']; ?>
                </span>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
        <div class="container-fluid">
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2>Payment Management</h2>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addPaymentModal">
                        <i class="fas fa-plus"></i> Record Payment
                    </button>
                </div>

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

                <!-- Branch Filter (for Directors and Global Bursars) -->
                <?php if ($is_director || $is_global_bursar): ?>
                    <div class="card mb-4">
                        <div class="card-body">
                            <form method="GET" class="row g-3">
                                <div class="col-md-4">
                                    <label for="branch_filter" class="form-label">Filter by Branch</label>
                                    <select class="form-control" id="branch_filter" name="branch_filter" onchange="this.form.submit()">
                                        <option value="">All Branches</option>
                                        <?php foreach ($branches as $branch): ?>
                                            <option value="<?php echo $branch['id']; ?>" <?php echo (isset($_GET['branch_filter']) && $_GET['branch_filter'] == $branch['id']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($branch['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Payment Summary Cards -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card bg-success text-white">
                            <div class="card-body">
                                <h5 class="card-title">Total Payments</h5>
                                <h3><?php echo format_currency(array_sum(array_column($payments, 'amount'))); ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-info text-white">
                            <div class="card-body">
                                <h5 class="card-title">Fee Payments</h5>
                                <h3><?php 
                                    $fee_payments = array_filter($payments, function($p) { return $p['transaction_type'] == 'fee_payment'; });
                                    echo format_currency(array_sum(array_column($fee_payments, 'amount'))); 
                                ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-warning text-dark">
                            <div class="card-body">
                                <h5 class="card-title">Fines</h5>
                                <h3><?php 
                                    $fines = array_filter($payments, function($p) { return $p['transaction_type'] == 'fine'; });
                                    echo format_currency(array_sum(array_column($fines, 'amount'))); 
                                ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-secondary text-white">
                            <div class="card-body">
                                <h5 class="card-title">Total Transactions</h5>
                                <h3><?php echo count($payments); ?></h3>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Payments Table -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Payment Records</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Student</th>
                                        <th>Admission No.</th>
                                        <th>Class</th>
                                        <th>Type</th>
                                        <th>Amount</th>
                                        <th>Method</th>
                                        <?php if ($is_director || $is_global_bursar): ?>
                                            <th>Branch</th>
                                        <?php endif; ?>
                                        <th>Recorded By</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($payments as $payment): ?>
                                        <tr>
                                            <td><?php echo date('M d, Y', strtotime($payment['transaction_date'])); ?></td>
                                            <td><strong><?php echo htmlspecialchars($payment['student_name']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($payment['admission_number']); ?></td>
                                            <td><?php echo htmlspecialchars($payment['class']); ?></td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $payment['transaction_type'] == 'fee_payment' ? 'success' : 
                                                         ($payment['transaction_type'] == 'fine' ? 'danger' : 
                                                         ($payment['transaction_type'] == 'refund' ? 'warning' : 'info')); 
                                                ?>">
                                                    <?php echo ucfirst(str_replace('_', ' ', $payment['transaction_type'])); ?>
                                                </span>
                                            </td>
                                            <td><strong><?php echo format_currency($payment['amount']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($payment['payment_method'] ?? 'N/A'); ?></td>
                                            <?php if ($is_director || $is_global_bursar): ?>
                                                <td><?php echo htmlspecialchars($payment['branch_name']); ?></td>
                                            <?php endif; ?>
                                            <td><?php echo htmlspecialchars($payment['bursar_name']); ?></td>
                                            <td>
                                                <button class="btn btn-sm btn-outline-primary" 
                                                        onclick="editPayment(<?php echo $payment['id']; ?>)">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button class="btn btn-sm btn-outline-danger" 
                                                        onclick="deletePayment(<?php echo $payment['id']; ?>)">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        </div>
    </div>

    <!-- Add Payment Modal -->
    <div class="modal fade" id="addPaymentModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Record Payment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add_payment">
                        <div class="mb-3">
                            <label for="student_id" class="form-label">Student *</label>
                            <select class="form-control" id="student_id" name="student_id" required>
                                <option value="">Select Student</option>
                                <?php foreach ($students as $student): ?>
                                    <option value="<?php echo $student['id']; ?>">
                                        <?php echo htmlspecialchars($student['full_name'] . ' - ' . $student['admission_number'] . ' (' . $student['class'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="transaction_type" class="form-label">Transaction Type *</label>
                                    <select class="form-control" id="transaction_type" name="transaction_type" required>
                                        <option value="">Select Type</option>
                                        <option value="fee_payment">Fee Payment</option>
                                        <option value="fine">Fine</option>
                                        <option value="refund">Refund</option>
                                        <option value="other">Other</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="amount" class="form-label">Amount *</label>
                                    <input type="number" class="form-control" id="amount" name="amount" step="0.01" min="0" required>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="payment_method" class="form-label">Payment Method</label>
                                    <select class="form-control" id="payment_method" name="payment_method">
                                        <option value="">Select Method</option>
                                        <option value="Cash">Cash</option>
                                        <option value="Bank Transfer">Bank Transfer</option>
                                        <option value="POS">POS</option>
                                        <option value="Cheque">Cheque</option>
                                        <option value="Online">Online Payment</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="transaction_date" class="form-label">Transaction Date *</label>
                                    <input type="date" class="form-control" id="transaction_date" name="transaction_date" required>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="term" class="form-label">Term</label>
                                    <select class="form-control" id="term" name="term">
                                        <option value="">Select Term</option>
                                        <option value="First Term">First Term</option>
                                        <option value="Second Term">Second Term</option>
                                        <option value="Third Term">Third Term</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="academic_year" class="form-label">Academic Year</label>
                                    <input type="text" class="form-control" id="academic_year" name="academic_year" placeholder="<?php echo $current_academic_year; ?>">
                                    <small class="text-muted">Current: <?php echo $current_academic_year; ?></small>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="3"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Record Payment</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Payment Modal -->
    <div class="modal fade" id="editPaymentModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Payment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="" id="editPaymentForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="edit_payment">
                        <input type="hidden" name="payment_id" id="edit_payment_id">
                        <div class="mb-3">
                            <label for="edit_student_id" class="form-label">Student *</label>
                            <select class="form-control" id="edit_student_id" name="student_id" required>
                                <option value="">Select Student</option>
                                <?php foreach ($students as $student): ?>
                                    <option value="<?php echo $student['id']; ?>">
                                        <?php echo htmlspecialchars($student['full_name'] . ' - ' . $student['admission_number'] . ' (' . $student['class'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_transaction_type" class="form-label">Transaction Type *</label>
                                    <select class="form-control" id="edit_transaction_type" name="transaction_type" required>
                                        <option value="">Select Type</option>
                                        <option value="fee_payment">Fee Payment</option>
                                        <option value="fine">Fine</option>
                                        <option value="refund">Refund</option>
                                        <option value="other">Other</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_amount" class="form-label">Amount *</label>
                                    <input type="number" class="form-control" id="edit_amount" name="amount" step="0.01" min="0" required>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_payment_method" class="form-label">Payment Method</label>
                                    <select class="form-control" id="edit_payment_method" name="payment_method">
                                        <option value="">Select Method</option>
                                        <option value="Cash">Cash</option>
                                        <option value="Bank Transfer">Bank Transfer</option>
                                        <option value="POS">POS</option>
                                        <option value="Cheque">Cheque</option>
                                        <option value="Online">Online Payment</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_transaction_date" class="form-label">Transaction Date *</label>
                                    <input type="date" class="form-control" id="edit_transaction_date" name="transaction_date" required>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_term" class="form-label">Term</label>
                                    <select class="form-control" id="edit_term" name="term">
                                        <option value="">Select Term</option>
                                        <option value="First Term">First Term</option>
                                        <option value="Second Term">Second Term</option>
                                        <option value="Third Term">Third Term</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_academic_year" class="form-label">Academic Year</label>
                                    <input type="text" class="form-control" id="edit_academic_year" name="academic_year">
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="edit_description" class="form-label">Description</label>
                            <textarea class="form-control" id="edit_description" name="description" rows="3"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Payment</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deletePaymentModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Confirm Delete</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete this payment record?</p>
                    <p class="text-danger">This action cannot be undone.</p>
                </div>
                <form method="POST" action="" id="deletePaymentForm">
                    <input type="hidden" name="action" value="delete_payment">
                    <input type="hidden" name="payment_id" id="delete_payment_id">
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Delete Payment</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function editPayment(id) {
            const payments = <?php echo json_encode($payments); ?>;
            const payment = payments.find(p => p.id == id);
            
            if (payment) {
                document.getElementById('edit_payment_id').value = payment.id;
                document.getElementById('edit_student_id').value = payment.student_id;
                document.getElementById('edit_transaction_type').value = payment.transaction_type;
                document.getElementById('edit_amount').value = payment.amount;
                document.getElementById('edit_payment_method').value = payment.payment_method || '';
                document.getElementById('edit_transaction_date').value = payment.transaction_date;
                document.getElementById('edit_term').value = payment.term || '';
                document.getElementById('edit_academic_year').value = payment.academic_year || '';
                document.getElementById('edit_description').value = payment.description || '';
                
                new bootstrap.Modal(document.getElementById('editPaymentModal')).show();
            }
        }

        function deletePayment(id) {
            document.getElementById('delete_payment_id').value = id;
            new bootstrap.Modal(document.getElementById('deletePaymentModal')).show();
        }

        // Set today's date as default for transaction date
        document.getElementById('transaction_date').valueAsDate = new Date();
    </script>
</body>
</html>
