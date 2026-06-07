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

$database = new Database();
$db = $database->connect();

$message = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_fee':
                $fee_branch_id = $is_director ? $_POST['branch_id'] : ($is_global_bursar ? $_POST['branch_id'] : $branch_id);
                $class = sanitize_input($_POST['class']);
                $fee_type = sanitize_input($_POST['fee_type']);
                $amount = $_POST['amount'];
                $term = sanitize_input($_POST['term']);
                $academic_year = sanitize_input($_POST['academic_year']);
                
                if (empty($class) || empty($fee_type) || empty($amount)) {
                    $error = 'Class, fee type, and amount are required.';
                } elseif (!is_numeric($amount) || $amount <= 0) {
                    $error = 'Amount must be a positive number.';
                } else {
                    try {
                        $query = "INSERT INTO fee_structure (branch_id, class, fee_type, amount, term, academic_year) 
                                 VALUES (:branch_id, :class, :fee_type, :amount, :term, :academic_year)";
                        $stmt = $db->prepare($query);
                        $stmt->bindParam(':branch_id', $fee_branch_id);
                        $stmt->bindParam(':class', $class);
                        $stmt->bindParam(':fee_type', $fee_type);
                        $stmt->bindParam(':amount', $amount);
                        $stmt->bindParam(':term', $term);
                        $stmt->bindParam(':academic_year', $academic_year);
                        $stmt->execute();
                        $message = 'Fee structure added successfully!';
                    } catch(PDOException $e) {
                        $error = 'Error adding fee: ' . $e->getMessage();
                    }
                }
                break;
                
            case 'edit_fee':
                $id = $_POST['fee_id'];
                $fee_branch_id = $is_director ? $_POST['branch_id'] : ($is_global_bursar ? $_POST['branch_id'] : $branch_id);
                $class = sanitize_input($_POST['class']);
                $fee_type = sanitize_input($_POST['fee_type']);
                $amount = $_POST['amount'];
                $term = sanitize_input($_POST['term']);
                $academic_year = sanitize_input($_POST['academic_year']);
                $is_active = isset($_POST['is_active']) ? 1 : 0;
                
                if (empty($class) || empty($fee_type) || empty($amount)) {
                    $error = 'Class, fee type, and amount are required.';
                } elseif (!is_numeric($amount) || $amount <= 0) {
                    $error = 'Amount must be a positive number.';
                } else {
                    try {
                        $query = "UPDATE fee_structure SET branch_id = :branch_id, class = :class, fee_type = :fee_type, 
                                 amount = :amount, term = :term, academic_year = :academic_year, is_active = :is_active 
                                 WHERE id = :id";
                        $stmt = $db->prepare($query);
                        $stmt->bindParam(':branch_id', $fee_branch_id);
                        $stmt->bindParam(':class', $class);
                        $stmt->bindParam(':fee_type', $fee_type);
                        $stmt->bindParam(':amount', $amount);
                        $stmt->bindParam(':term', $term);
                        $stmt->bindParam(':academic_year', $academic_year);
                        $stmt->bindParam(':is_active', $is_active);
                        $stmt->bindParam(':id', $id);
                        $stmt->execute();
                        $message = 'Fee structure updated successfully!';
                    } catch(PDOException $e) {
                        $error = 'Error updating fee: ' . $e->getMessage();
                    }
                }
                break;
                
            case 'delete_fee':
                $id = $_POST['fee_id'];
                try {
                    $query = "DELETE FROM fee_structure WHERE id = :id";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':id', $id);
                    $stmt->execute();
                    $message = 'Fee structure deleted successfully!';
                } catch(PDOException $e) {
                    $error = 'Error deleting fee: ' . $e->getMessage();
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

// Build query based on user role
$where_clause = "";
$params = [];

if ($is_director || $is_global_bursar) {
    // Directors and Global Bursars can filter by branch
    $filter_branch = isset($_GET['branch_filter']) ? $_GET['branch_filter'] : '';
    if (!empty($filter_branch)) {
        $where_clause = "WHERE fs.branch_id = :branch_id";
        $params[':branch_id'] = $filter_branch;
    }
} else {
    // Branch-specific bursars only see their branch
    $where_clause = "WHERE fs.branch_id = :branch_id";
    $params[':branch_id'] = $branch_id;
}

// Get fee structures
$query = "SELECT fs.*, b.name as branch_name FROM fee_structure fs 
          LEFT JOIN branches b ON fs.branch_id = b.id 
          $where_clause 
          ORDER BY b.name, fs.class, fs.fee_type";
$stmt = $db->prepare($query);
foreach ($params as $param => $value) {
    $stmt->bindValue($param, $value);
}
$stmt->execute();
$fees = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get fee for editing
$editing_fee = null;
if (isset($_GET['edit'])) {
    $edit_id = $_GET['edit'];
    $query = "SELECT * FROM fee_structure WHERE id = :id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':id', $edit_id);
    $stmt->execute();
    $editing_fee = $stmt->fetch(PDO::FETCH_ASSOC);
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
    <title>Fee Management - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        .sidebar{position:fixed;top:0;left:0;height:100vh;width:250px;background-color:#343a40;padding-top:0;z-index:1000;overflow-y:auto}
        .sidebar-brand{display:flex;flex-direction:column;align-items:center;padding:18px 12px 14px;background:linear-gradient(160deg,#0d1b4b,#1a3a8f);border-bottom:3px solid #f0c040;text-decoration:none}
        .sidebar-brand img{width:72px;height:72px;object-fit:contain;mix-blend-mode:lighten;margin-bottom:8px}
        .sidebar-brand .school-name{color:#fff;font-size:.78rem;font-weight:700;text-align:center;letter-spacing:.5px;line-height:1.3}
        .sidebar-brand .school-motto{color:#f0c040;font-size:.65rem;font-style:italic;text-align:center;margin-top:3px}
        .sidebar .nav-link{color:#fff;padding:12px 20px;border-radius:0;transition:all .3s}
        .sidebar .nav-link:hover,.sidebar .nav-link.active{background-color:#007bff;color:#fff}
        .sidebar .nav-link i{width:20px;margin-right:10px}
        .main-content{margin-left:250px;padding:76px 20px 20px 20px;min-height:100vh}
        .navbar-custom{background-color:#007bff !important;position:fixed;top:0;left:250px;right:0;z-index:999}
        @media(max-width:768px){.sidebar{transform:translateX(-100%)}.main-content{margin-left:0}.navbar-custom{left:0}}
    </style>
</head>
<body>
    <nav class="sidebar">
        <a class="sidebar-brand" href="dashboard_director.php">
            <img src="assets/images/logo.jpeg" alt="School Logo">
            <span class="school-name">Sara and Joy Schools</span>
            <span class="school-motto">"The Future Is Bright"</span>
        </a>
        <div class="nav flex-column pt-2">
            <a class="nav-link" href="dashboard_director.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
            <a class="nav-link" href="users.php"><i class="fas fa-users"></i> Users</a>
            <a class="nav-link" href="branches.php"><i class="fas fa-building"></i> Branches</a>
            <a class="nav-link" href="students_director.php"><i class="fas fa-graduation-cap"></i> Students</a>
            <a class="nav-link active" href="finances_director.php"><i class="fas fa-money-bill-wave"></i> Finances</a>
            <a class="nav-link ms-3" href="student_discounts.php" style="font-size:.9rem;"><i class="fas fa-tags fa-sm"></i> Discounts</a>
            <a class="nav-link" href="payments.php"><i class="fas fa-receipt"></i> Payments</a>
            <a class="nav-link" href="budget.php"><i class="fas fa-chart-pie"></i> Budget</a>
            <a class="nav-link" href="academic_director.php"><i class="fas fa-chart-line"></i> Academic</a>
            <div class="mt-auto">
                <a class="nav-link text-danger" href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>
    </nav>
    <nav class="navbar navbar-expand-lg navbar-dark navbar-custom">
        <div class="container-fluid">
            <button class="btn btn-outline-light d-lg-none me-2 mobile-menu-btn" type="button" onclick="toggleMobileSidebar()" aria-label="Open navigation"><i class="fas fa-bars"></i></button>
            <span class="navbar-brand mb-0 h1"><i class="fas fa-coins me-2"></i>Fee Management</span>
            <span class="navbar-text text-white"><i class="fas fa-user"></i> <?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
    <div class="container-fluid">
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2>Fee Management</h2>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addFeeModal">
                        <i class="fas fa-plus"></i> Add New Fee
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

                <!-- Fee Structure Table -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Fee Structure</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <?php if ($is_director || $is_global_bursar): ?>
                                            <th>Branch</th>
                                        <?php endif; ?>
                                        <th>Class</th>
                                        <th>Fee Type</th>
                                        <th>Amount</th>
                                        <th>Term</th>
                                        <th>Academic Year</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($fees as $fee): ?>
                                        <tr>
                                            <?php if ($is_director || $is_global_bursar): ?>
                                                <td><?php echo htmlspecialchars($fee['branch_name']); ?></td>
                                            <?php endif; ?>
                                            <td><?php echo htmlspecialchars($fee['class']); ?></td>
                                            <td><?php echo htmlspecialchars($fee['fee_type']); ?></td>
                                            <td><strong><?php echo format_currency($fee['amount']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($fee['term'] ?? 'All Terms'); ?></td>
                                            <td><?php echo htmlspecialchars($fee['academic_year'] ?? 'All Years'); ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo $fee['is_active'] ? 'success' : 'secondary'; ?>">
                                                    <?php echo $fee['is_active'] ? 'Active' : 'Inactive'; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <button class="btn btn-sm btn-outline-primary" 
                                                        onclick="editFee(<?php echo $fee['id']; ?>)">
                                                    <i class="fas fa-edit"></i> Edit
                                                </button>
                                                <button class="btn btn-sm btn-outline-danger" 
                                                        onclick="deleteFee(<?php echo $fee['id']; ?>, '<?php echo htmlspecialchars($fee['fee_type']); ?>')">
                                                    <i class="fas fa-trash"></i> Delete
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
    </div><!-- /main-content -->

    <!-- Add Fee Modal -->
    <div class="modal fade" id="addFeeModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Fee</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add_fee">
                        <?php if ($is_director || $is_global_bursar): ?>
                            <div class="mb-3">
                                <label for="branch_id" class="form-label">Branch *</label>
                                <select class="form-control" id="branch_id" name="branch_id" required>
                                    <option value="">Select Branch</option>
                                    <?php foreach ($branches as $branch): ?>
                                        <option value="<?php echo $branch['id']; ?>"><?php echo htmlspecialchars($branch['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="class" class="form-label">Class *</label>
                                    <input type="text" class="form-control" id="class" name="class" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="fee_type" class="form-label">Fee Type *</label>
                                    <input type="text" class="form-control" id="fee_type" name="fee_type" required>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="amount" class="form-label">Amount *</label>
                                    <input type="number" class="form-control" id="amount" name="amount" step="0.01" min="0" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="term" class="form-label">Term</label>
                                    <select class="form-control" id="term" name="term">
                                        <option value="">All Terms</option>
                                        <option value="First Term">First Term</option>
                                        <option value="Second Term">Second Term</option>
                                        <option value="Third Term">Third Term</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="academic_year" class="form-label">Academic Year</label>
                            <input type="text" class="form-control" id="academic_year" name="academic_year" placeholder="<?php echo $current_academic_year; ?>">
                            <small class="text-muted">Leave blank for all years. Current: <?php echo $current_academic_year; ?></small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add Fee</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Fee Modal -->
    <div class="modal fade" id="editFeeModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Fee</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="" id="editFeeForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="edit_fee">
                        <input type="hidden" name="fee_id" id="edit_fee_id">
                        <?php if ($is_director || $is_global_bursar): ?>
                            <div class="mb-3">
                                <label for="edit_branch_id" class="form-label">Branch *</label>
                                <select class="form-control" id="edit_branch_id" name="branch_id" required>
                                    <option value="">Select Branch</option>
                                    <?php foreach ($branches as $branch): ?>
                                        <option value="<?php echo $branch['id']; ?>"><?php echo htmlspecialchars($branch['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_class" class="form-label">Class *</label>
                                    <input type="text" class="form-control" id="edit_class" name="class" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_fee_type" class="form-label">Fee Type *</label>
                                    <input type="text" class="form-control" id="edit_fee_type" name="fee_type" required>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_amount" class="form-label">Amount *</label>
                                    <input type="number" class="form-control" id="edit_amount" name="amount" step="0.01" min="0" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_term" class="form-label">Term</label>
                                    <select class="form-control" id="edit_term" name="term">
                                        <option value="">All Terms</option>
                                        <option value="First Term">First Term</option>
                                        <option value="Second Term">Second Term</option>
                                        <option value="Third Term">Third Term</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="edit_academic_year" class="form-label">Academic Year</label>
                            <input type="text" class="form-control" id="edit_academic_year" name="academic_year">
                            <small class="text-muted">Leave blank for all years. Current: <?php echo $current_academic_year; ?></small>
                        </div>
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="edit_is_active" name="is_active">
                                <label class="form-check-label" for="edit_is_active">
                                    Active Fee
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Fee</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteFeeModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Confirm Delete</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete fee "<span id="delete_fee_name"></span>"?</p>
                    <p class="text-danger">This action cannot be undone.</p>
                </div>
                <form method="POST" action="" id="deleteFeeForm">
                    <input type="hidden" name="action" value="delete_fee">
                    <input type="hidden" name="fee_id" id="delete_fee_id">
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Delete Fee</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/mobile.js"></script>
    <script>
        function editFee(id) {
            const fees = <?php echo json_encode($fees); ?>;
            const fee = fees.find(f => f.id == id);
            
            if (fee) {
                document.getElementById('edit_fee_id').value = fee.id;
                document.getElementById('edit_class').value = fee.class;
                document.getElementById('edit_fee_type').value = fee.fee_type;
                document.getElementById('edit_amount').value = fee.amount;
                document.getElementById('edit_term').value = fee.term || '';
                document.getElementById('edit_academic_year').value = fee.academic_year || '';
                document.getElementById('edit_is_active').checked = fee.is_active;
                
                <?php if ($is_director || $is_global_bursar): ?>
                    document.getElementById('edit_branch_id').value = fee.branch_id;
                <?php endif; ?>
                
                new bootstrap.Modal(document.getElementById('editFeeModal')).show();
            }
        }

        function deleteFee(id, name) {
            document.getElementById('delete_fee_id').value = id;
            document.getElementById('delete_fee_name').textContent = name;
            new bootstrap.Modal(document.getElementById('deleteFeeModal')).show();
        }
    </script>
</body>
</html>

