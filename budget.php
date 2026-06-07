<?php
require_once 'config.php';
check_role('director');

$database = new Database();
$db = $database->connect();

// â”€â”€ Create tables if not exist â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$db->exec("CREATE TABLE IF NOT EXISTS budget_income (
    id INT AUTO_INCREMENT PRIMARY KEY,
    branch_id INT NOT NULL,
    term VARCHAR(20) NOT NULL,
    academic_year VARCHAR(20) NOT NULL,
    category VARCHAR(100) NOT NULL,
    description TEXT,
    amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    entry_date DATE NOT NULL,
    recorded_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE,
    FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE CASCADE
)");

$db->exec("CREATE TABLE IF NOT EXISTS budget_expense (
    id INT AUTO_INCREMENT PRIMARY KEY,
    branch_id INT NOT NULL,
    term VARCHAR(20) NOT NULL,
    academic_year VARCHAR(20) NOT NULL,
    category VARCHAR(100) NOT NULL,
    description TEXT,
    amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    entry_date DATE NOT NULL,
    recorded_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE,
    FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE CASCADE
)");

// â”€â”€ Category definitions â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$income_categories = [
    'School Fees'           => 'School Fees (from system)',
    'School Uniforms'       => 'School Uniforms',
    'School Van'            => 'School Van / Transport',
    'Scholastic Materials'  => 'Scholastic Materials',
    'Other Income'          => 'Other Income',
];

$expense_categories = [
    'Food'           => 'Food & Provisions',
    'Sanitation'     => 'Sanitation & Hygiene',
    'Salary'         => 'Salary & Wages',
    'Stationery'     => 'Stationery & Office Supplies',
    'Power'          => 'Power / Electricity / Water',
    'Fuel'           => 'Fuel & Transport',
    'Communication'  => 'Communication (Airtime/Internet)',
    'Special Events' => 'Special Events & Activities',
    'Advertisement'  => 'Advertisement & Marketing',
    'Other Expense'  => 'Other Expenses',
];

$message = '';
$error   = '';
if (isset($_SESSION['message'])) { $message = $_SESSION['message']; unset($_SESSION['message']); }
if (isset($_SESSION['error']))   { $error   = $_SESSION['error'];   unset($_SESSION['error']); }

// â”€â”€ Branches & filters â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$branches_stmt = $db->prepare("SELECT * FROM branches ORDER BY name");
$branches_stmt->execute();
$branches = $branches_stmt->fetchAll(PDO::FETCH_ASSOC);

$current_term         = get_current_term();
$current_academic_year = get_current_academic_year();

$filter_branch = $_GET['branch_filter']       ?? '';
$filter_term   = $_GET['term_filter']         ?? $current_term;
$filter_year   = $_GET['academic_year_filter'] ?? $current_academic_year;

// â”€â”€ Handle POST â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'add_income' || $action === 'add_expense') {
        $table      = $action === 'add_income' ? 'budget_income' : 'budget_expense';
        $b_id       = (int) $_POST['branch_id'];
        $term       = sanitize_input($_POST['term']);
        $acad_year  = sanitize_input($_POST['academic_year']);
        $category   = sanitize_input($_POST['category']);
        $desc       = sanitize_input($_POST['description'] ?? '');
        $amount     = (float) $_POST['amount'];
        $entry_date = $_POST['entry_date'];

        if (!$b_id || !$term || !$acad_year || !$category || $amount <= 0 || !$entry_date) {
            $_SESSION['error'] = 'All required fields must be filled and amount must be positive.';
        } else {
            $ins = $db->prepare("INSERT INTO $table
                (branch_id, term, academic_year, category, description, amount, entry_date, recorded_by)
                VALUES (:b,:t,:y,:c,:d,:a,:e,:r)");
            $ins->execute([':b'=>$b_id,':t'=>$term,':y'=>$acad_year,':c'=>$category,
                           ':d'=>$desc,':a'=>$amount,':e'=>$entry_date,':r'=>$_SESSION['user_id']]);
            $_SESSION['message'] = ($action === 'add_income' ? 'Income' : 'Expense') . ' entry recorded successfully.';
        }
        redirect($_SERVER['PHP_SELF'] . "?branch_filter=$filter_branch&term_filter=" . urlencode($filter_term) . "&academic_year_filter=" . urlencode($filter_year));
    }

    if ($action === 'delete_income' || $action === 'delete_expense') {
        $table = $action === 'delete_income' ? 'budget_income' : 'budget_expense';
        $id    = (int) $_POST['record_id'];
        $db->prepare("DELETE FROM $table WHERE id = :id")->execute([':id' => $id]);
        $_SESSION['message'] = 'Record deleted.';
        redirect($_SERVER['PHP_SELF'] . "?branch_filter=$filter_branch&term_filter=" . urlencode($filter_term) . "&academic_year_filter=" . urlencode($filter_year));
    }

    if ($action === 'delete_archived_budget_period') {
        $term      = sanitize_input($_POST['od_term'] ?? '');
        $acad_year = sanitize_input($_POST['od_year'] ?? '');
        $branch_id = isset($_POST['od_branch']) && $_POST['od_branch'] !== '' ? (int) $_POST['od_branch'] : null;

        if (!$term || !$acad_year) {
            $_SESSION['error'] = 'Term and academic year are required to delete archived budget data.';
        } else {
            if ($branch_id) {
                $stmt = $db->prepare("DELETE FROM archive_budget_income WHERE term = :term AND academic_year = :yr AND branch_id = :bid");
                $stmt->execute([':term' => $term, ':yr' => $acad_year, ':bid' => $branch_id]);
                $stmt = $db->prepare("DELETE FROM archive_budget_expense WHERE term = :term AND academic_year = :yr AND branch_id = :bid");
                $stmt->execute([':term' => $term, ':yr' => $acad_year, ':bid' => $branch_id]);
            } else {
                $stmt = $db->prepare("DELETE FROM archive_budget_income WHERE term = :term AND academic_year = :yr");
                $stmt->execute([':term' => $term, ':yr' => $acad_year]);
                $stmt = $db->prepare("DELETE FROM archive_budget_expense WHERE term = :term AND academic_year = :yr");
                $stmt->execute([':term' => $term, ':yr' => $acad_year]);
            }
            $_SESSION['message'] = 'Archived budget entries deleted for selected period.';
        }
        redirect($_SERVER['PHP_SELF'] . "?od_term=" . urlencode($term) . "&od_year=" . urlencode($acad_year) . "&od_branch=" . urlencode($_POST['od_branch'] ?? '') . "&show_old=1");
    }
}

// â”€â”€ Pull fees collected from financial_records for the selected term/year â”€â”€â”€
$fees_where  = "fr.transaction_type = 'fee_payment'";
$fees_params = [];
if ($filter_branch) { $fees_where .= " AND s.branch_id = :bid"; $fees_params[':bid'] = $filter_branch; }
if ($filter_term)   { $fees_where .= " AND (fr.term = :term OR fr.term IS NULL OR fr.term = '')"; $fees_params[':term'] = $filter_term; }
if ($filter_year)   { $fees_where .= " AND (fr.academic_year = :yr OR fr.academic_year IS NULL OR fr.academic_year = '')"; $fees_params[':yr'] = $filter_year; }

$fees_stmt = $db->prepare("SELECT COALESCE(SUM(fr.amount),0) as total
    FROM financial_records fr INNER JOIN students s ON fr.student_id = s.id
    WHERE $fees_where");
$fees_stmt->execute($fees_params);
$fees_collected = (float) $fees_stmt->fetch(PDO::FETCH_ASSOC)['total'];

// â”€â”€ Pull budget income entries â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$inc_where  = "bi.term = :term AND bi.academic_year = :yr";
$inc_params = [':term' => $filter_term, ':yr' => $filter_year];
if ($filter_branch) { $inc_where .= " AND bi.branch_id = :bid"; $inc_params[':bid'] = $filter_branch; }

$inc_stmt = $db->prepare("SELECT bi.*, b.name as branch_name, u.full_name as recorded_by_name
    FROM budget_income bi
    LEFT JOIN branches b ON bi.branch_id = b.id
    LEFT JOIN users u ON bi.recorded_by = u.id
    WHERE $inc_where ORDER BY bi.entry_date DESC, bi.id DESC");
$inc_stmt->execute($inc_params);
$income_rows = $inc_stmt->fetchAll(PDO::FETCH_ASSOC);
$total_other_income = array_sum(array_column($income_rows, 'amount'));
$total_income = $fees_collected + $total_other_income;

// â”€â”€ Pull budget expense entries â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$exp_stmt = $db->prepare("SELECT be.*, b.name as branch_name, u.full_name as recorded_by_name
    FROM budget_expense be
    LEFT JOIN branches b ON be.branch_id = b.id
    LEFT JOIN users u ON be.recorded_by = u.id
    WHERE be.term = :term AND be.academic_year = :yr" . ($filter_branch ? " AND be.branch_id = :bid" : "") . " ORDER BY be.entry_date DESC, be.id DESC");
$exp_stmt->execute($inc_params);
$expense_rows = $exp_stmt->fetchAll(PDO::FETCH_ASSOC);
$total_expense = array_sum(array_column($expense_rows, 'amount'));
$net_balance   = $total_income - $total_expense;

// â”€â”€ Group by category for summary charts â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$income_by_cat  = [];
$expense_by_cat = [];
foreach ($income_rows  as $r) $income_by_cat[$r['category']]  = ($income_by_cat[$r['category']]  ?? 0) + (float)$r['amount'];
foreach ($expense_rows as $r) $expense_by_cat[$r['category']] = ($expense_by_cat[$r['category']] ?? 0) + (float)$r['amount'];
if ($fees_collected > 0) $income_by_cat['School Fees'] = ($income_by_cat['School Fees'] ?? 0) + $fees_collected;

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Termly Budget - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        .sidebar { position:fixed;top:0;left:0;height:100vh;width:250px;background-color:#343a40;padding-top:0;z-index:1000;overflow-y:auto; }
        .sidebar-brand { display:flex;flex-direction:column;align-items:center;padding:18px 12px 14px;background:linear-gradient(160deg,#0d1b4b,#1a3a8f);border-bottom:3px solid #f0c040;text-decoration:none; }
        .sidebar-brand img { width:72px;height:72px;object-fit:contain;mix-blend-mode:lighten;margin-bottom:8px; }
        .sidebar-brand .school-name { color:#fff;font-size:.78rem;font-weight:700;text-align:center;letter-spacing:.5px;line-height:1.3; }
        .sidebar-brand .school-motto { color:#f0c040;font-size:.65rem;font-style:italic;text-align:center;margin-top:3px; }
        .sidebar .nav-link { color:#fff;padding:12px 20px;border-radius:0;transition:all .3s; }
        .sidebar .nav-link:hover,.sidebar .nav-link.active { background-color:#007bff;color:#fff; }
        .sidebar .nav-link i { width:20px;margin-right:10px; }
        .main-content { margin-left:250px;padding:76px 20px 20px 20px;min-height:100vh; }
        .navbar-custom { background-color:#007bff !important;position:fixed;top:0;left:250px;right:0;z-index:999; }
        @media(max-width:768px){.sidebar{transform:translateX(-100%)}.main-content{margin-left:0}.navbar-custom{left:0}}
        .summary-card { border-left: 4px solid; border-radius: 8px; }
        .summary-card.income  { border-color: #28a745; }
        .summary-card.expense { border-color: #dc3545; }
        .summary-card.balance { border-color: #007bff; }
        .cat-badge { font-size: 0.75rem; }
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
        <a class="nav-link" href="finances_director.php"><i class="fas fa-money-bill-wave"></i> Finances</a>
        <a class="nav-link ms-3" href="student_discounts.php" style="font-size:.9rem;"><i class="fas fa-tags fa-sm"></i> Discounts</a>
        <a class="nav-link" href="payments.php"><i class="fas fa-receipt"></i> Payments</a>
        <a class="nav-link active" href="budget.php"><i class="fas fa-chart-pie"></i> Budget</a>
        <a class="nav-link" href="academic_director.php"><i class="fas fa-chart-line"></i> Academic</a>
        <div class="mt-auto"><a class="nav-link text-danger" href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></div>
    </div>
</nav>
<nav class="navbar navbar-expand-lg navbar-dark navbar-custom">
    <div class="container-fluid">
        <button class="btn btn-outline-light d-lg-none me-2 mobile-menu-btn" type="button" onclick="toggleMobileSidebar()" aria-label="Open navigation"><i class="fas fa-bars"></i></button>
        <span class="navbar-brand mb-0 h1"><i class="fas fa-chart-pie"></i> Termly Budget</span>
        <span class="navbar-text text-white"><i class="fas fa-user"></i> <?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
    </div>
</nav>

<div class="main-content">
<div class="container-fluid">

    <!-- Page header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Termly Budget Overview</h2>
        <div>
            <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addIncomeModal">
                <i class="fas fa-plus"></i> Record Income
            </button>
            <button class="btn btn-danger ms-2" data-bs-toggle="modal" data-bs-target="#addExpenseModal">
                <i class="fas fa-minus"></i> Record Expense
            </button>
            <button class="btn btn-dark ms-2" onclick="printBudgetReport()">
                <i class="fas fa-print"></i> Quick Print
            </button>
            <button class="btn btn-secondary ms-2" data-bs-toggle="modal" data-bs-target="#printReportModal_budget">
                <i class="fas fa-file-alt"></i> Period Report
            </button>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <?php echo htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <?php echo htmlspecialchars($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Branch</label>
                    <select class="form-control" name="branch_filter">
                        <option value="">All Branches</option>
                        <?php foreach ($branches as $b): ?>
                            <option value="<?php echo $b['id']; ?>" <?php echo $filter_branch == $b['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($b['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Term</label>
                    <select class="form-control" name="term_filter">
                        <?php foreach (['First Term','Second Term','Third Term'] as $t): ?>
                            <option value="<?php echo $t; ?>" <?php echo $filter_term === $t ? 'selected' : ''; ?>><?php echo $t; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Academic Year</label>
                    <input type="text" class="form-control" name="academic_year_filter" value="<?php echo htmlspecialchars($filter_year); ?>">
                </div>
                <div class="col-md-2 d-flex align-items-end gap-2">
                    <button type="submit" class="btn btn-primary">Apply</button>
                    <a href="budget.php" class="btn btn-outline-secondary">Clear</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="row mb-4">
        <div class="col-md-4 mb-3">
            <div class="card summary-card income h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted mb-1">Total Income</p>
                            <h3 class="text-success mb-0"><?php echo format_currency($total_income); ?></h3>
                            <small class="text-muted">Fees: <?php echo format_currency($fees_collected); ?> &nbsp;|&nbsp; Other: <?php echo format_currency($total_other_income); ?></small>
                        </div>
                        <i class="fas fa-arrow-trend-up fa-3x text-success opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4 mb-3">
            <div class="card summary-card expense h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted mb-1">Total Expenses</p>
                            <h3 class="text-danger mb-0"><?php echo format_currency($total_expense); ?></h3>
                            <small class="text-muted"><?php echo count($expense_rows); ?> expense entries</small>
                        </div>
                        <i class="fas fa-arrow-trend-down fa-3x text-danger opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4 mb-3">
            <div class="card summary-card balance h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted mb-1">Net Balance</p>
                            <h3 class="<?php echo $net_balance >= 0 ? 'text-primary' : 'text-danger'; ?> mb-0">
                                <?php echo format_currency($net_balance); ?>
                            </h3>
                            <small class="text-muted"><?php echo $net_balance >= 0 ? 'Surplus' : 'Deficit'; ?></small>
                        </div>
                        <i class="fas fa-scale-balanced fa-3x text-primary opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Income & Expense breakdown side by side -->
    <div class="row mb-4">
        <!-- Income by category -->
        <div class="col-md-6 mb-4">
            <div class="card h-100">
                <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
                    <h6 class="mb-0"><i class="fas fa-plus-circle"></i> Income by Category</h6>
                    <span class="badge bg-light text-success"><?php echo format_currency($total_income); ?></span>
                </div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Category</th><th class="text-end">Amount</th><th class="text-end">%</th></tr></thead>
                        <tbody>
                        <?php foreach ($income_by_cat as $cat => $amt): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($cat); ?></td>
                                <td class="text-end"><?php echo format_currency($amt); ?></td>
                                <td class="text-end"><?php echo $total_income > 0 ? number_format($amt/$total_income*100,1).'%' : '0%'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($income_by_cat)): ?>
                            <tr><td colspan="3" class="text-center text-muted py-3">No income recorded yet.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <!-- Expense by category -->
        <div class="col-md-6 mb-4">
            <div class="card h-100">
                <div class="card-header bg-danger text-white d-flex justify-content-between align-items-center">
                    <h6 class="mb-0"><i class="fas fa-minus-circle"></i> Expenses by Category</h6>
                    <span class="badge bg-light text-danger"><?php echo format_currency($total_expense); ?></span>
                </div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Category</th><th class="text-end">Amount</th><th class="text-end">%</th></tr></thead>
                        <tbody>
                        <?php foreach ($expense_by_cat as $cat => $amt): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($cat); ?></td>
                                <td class="text-end"><?php echo format_currency($amt); ?></td>
                                <td class="text-end"><?php echo $total_expense > 0 ? number_format($amt/$total_expense*100,1).'%' : '0%'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($expense_by_cat)): ?>
                            <tr><td colspan="3" class="text-center text-muted py-3">No expenses recorded yet.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Income Records Table -->
    <div class="card mb-4">
        <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
            <h6 class="mb-0"><i class="fas fa-list"></i> Income Records
                <span class="badge bg-light text-success ms-2"><?php echo count($income_rows); ?> entries</span>
            </h6>
            <input type="text" class="form-control form-control-sm" style="width:220px;background:rgba(255,255,255,.15);border-color:rgba(255,255,255,.3);color:#fff" placeholder="Search income..." oninput="filterBudgetTable('inc_table',this.value)">
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0" id="inc_table">
                    <thead>
                        <tr>
                            <th>Date</th><th>Branch</th><th>Category</th><th>Received By</th><th>Description</th>
                            <th>Term</th><th>Year</th><th class="text-end">Amount</th><th>Recorded By</th><th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($income_rows)): ?>
                        <tr><td colspan="10" class="text-center text-muted py-3">No income entries for this period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($income_rows as $row):
                            $received_by = 'â€”'; $inc_desc = $row['description'] ?: 'â€”';
                            if (strpos($row['description'] ?? '', 'received_by:') === 0) {
                                preg_match('/received_by:([^|]*)\|?desc:?(.*)/s', $row['description'], $m);
                                $received_by = trim($m[1] ?? 'â€”');
                                $inc_desc    = trim($m[2] ?? 'â€”') ?: 'â€”';
                            }
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['entry_date']); ?></td>
                            <td><?php echo htmlspecialchars($row['branch_name']); ?></td>
                            <td><span class="badge bg-success cat-badge"><?php echo htmlspecialchars($row['category']); ?></span></td>
                            <td><strong><?php echo htmlspecialchars($received_by); ?></strong></td>
                            <td><?php echo htmlspecialchars($inc_desc); ?></td>
                            <td><?php echo htmlspecialchars($row['term']); ?></td>
                            <td><?php echo htmlspecialchars($row['academic_year']); ?></td>
                            <td class="text-end fw-bold"><?php echo format_currency($row['amount']); ?></td>
                            <td><?php echo htmlspecialchars($row['recorded_by_name']); ?></td>
                            <td>
                                <form method="POST" onsubmit="return confirm('Delete this income entry?')">
                                    <input type="hidden" name="action" value="delete_income">
                                    <input type="hidden" name="record_id" value="<?php echo $row['id']; ?>">
                                    <button class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                    <?php if (!empty($income_rows)): ?>
                    <tfoot>
                        <tr class="table-success fw-bold">
                            <td colspan="7">Total Income (recorded entries)</td>
                            <td class="text-end"><?php echo format_currency($total_other_income); ?></td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>

    <!-- Expense Records Table -->
    <div class="card mb-4">
        <div class="card-header bg-danger text-white d-flex justify-content-between align-items-center">
            <h6 class="mb-0"><i class="fas fa-list"></i> Expense Records
                <span class="badge bg-light text-danger ms-2"><?php echo count($expense_rows); ?> entries</span>
            </h6>
            <input type="text" class="form-control form-control-sm" style="width:220px;background:rgba(255,255,255,.15);border-color:rgba(255,255,255,.3);color:#fff" placeholder="Search expenses..." oninput="filterBudgetTable('exp_table',this.value)">
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0" id="exp_table">
                    <thead>
                        <tr>
                            <th>Date</th><th>Branch</th><th>Category</th><th>Taken By</th><th>Reason / Description</th>
                            <th>Term</th><th>Year</th><th class="text-end">Amount</th><th>Recorded By</th><th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($expense_rows)): ?>
                        <tr><td colspan="10" class="text-center text-muted py-3">No expense entries for this period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($expense_rows as $row):
                            // Parse taken_by from description if stored as "taken_by:Name|reason:..."
                            $taken_by = 'â€”'; $reason = $row['description'] ?: 'â€”';
                            if (strpos($row['description'] ?? '', 'taken_by:') === 0) {
                                preg_match('/taken_by:([^|]*)\|?reason:?(.*)/s', $row['description'], $m);
                                $taken_by = trim($m[1] ?? 'â€”');
                                $reason   = trim($m[2] ?? 'â€”') ?: 'â€”';
                            }
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['entry_date']); ?></td>
                            <td><?php echo htmlspecialchars($row['branch_name']); ?></td>
                            <td><span class="badge bg-danger cat-badge"><?php echo htmlspecialchars($row['category']); ?></span></td>
                            <td><strong><?php echo htmlspecialchars($taken_by); ?></strong></td>
                            <td><?php echo htmlspecialchars($reason); ?></td>
                            <td><?php echo htmlspecialchars($row['term']); ?></td>
                            <td><?php echo htmlspecialchars($row['academic_year']); ?></td>
                            <td class="text-end fw-bold"><?php echo format_currency($row['amount']); ?></td>
                            <td><?php echo htmlspecialchars($row['recorded_by_name']); ?></td>
                            <td>
                                <form method="POST" onsubmit="return confirm('Delete this expense entry?')">
                                    <input type="hidden" name="action" value="delete_expense">
                                    <input type="hidden" name="record_id" value="<?php echo $row['id']; ?>">
                                    <button class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                    <?php if (!empty($expense_rows)): ?>
                    <tfoot>
                        <tr class="table-danger fw-bold">
                            <td colspan="7">Total Expenses</td>
                            <td class="text-end"><?php echo format_currency($total_expense); ?></td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>

    <!-- â”€â”€ Old Data Panel â”€â”€ -->
    <?php $panel_type = 'budget'; include 'old_data_panel.php'; ?>

</div><!-- /container-fluid -->
</div><!-- /main-content -->

<!-- â”€â”€ Add Income Modal â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<div class="modal fade" id="addIncomeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-plus-circle"></i> Record Income</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="add_income">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Branch *</label>
                            <select class="form-control" name="branch_id" required>
                                <option value="">Select Branch</option>
                                <?php foreach ($branches as $b): ?>
                                    <option value="<?php echo $b['id']; ?>" <?php echo $filter_branch == $b['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($b['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Category *</label>
                            <select class="form-control" id="inc_category" name="category" required onchange="toggleOtherIncome(this)">
                                <option value="">Select Category</option>
                                <?php foreach ($income_categories as $key => $label): ?>
                                    <option value="<?php echo htmlspecialchars($key); ?>"><?php echo htmlspecialchars($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12" id="inc_other_row" style="display:none;">
                            <label class="form-label">Specify Other Category *</label>
                            <input type="text" class="form-control" id="inc_other_text" placeholder="Enter income category name">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Received By</label>
                            <input type="text" class="form-control" id="inc_received_by" placeholder="Name of person who received the money">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Term *</label>
                            <select class="form-control" name="term" required>
                                <?php foreach (['First Term','Second Term','Third Term'] as $t): ?>
                                    <option value="<?php echo $t; ?>" <?php echo $filter_term === $t ? 'selected' : ''; ?>><?php echo $t; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Academic Year *</label>
                            <input type="text" class="form-control" name="academic_year" value="<?php echo htmlspecialchars($filter_year); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Amount (UGX) *</label>
                            <input type="number" class="form-control" name="amount" min="1" step="1" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Date *</label>
                            <input type="date" class="form-control" name="entry_date" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Description / Notes</label>
                            <textarea class="form-control" id="inc_description_field" name="description" rows="2" placeholder="Optional details..."></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success" onclick="return prepareIncomeSubmit()"><i class="fas fa-save"></i> Save Income</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- â”€â”€ Add Expense Modal â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<div class="modal fade" id="addExpenseModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title"><i class="fas fa-minus-circle"></i> Record Expense</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="add_expense">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Branch *</label>
                            <select class="form-control" name="branch_id" required>
                                <option value="">Select Branch</option>
                                <?php foreach ($branches as $b): ?>
                                    <option value="<?php echo $b['id']; ?>" <?php echo $filter_branch == $b['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($b['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Category *</label>
                            <select class="form-control" id="exp_category" name="category" required onchange="toggleOtherExpense(this)">
                                <option value="">Select Category</option>
                                <?php foreach ($expense_categories as $key => $label): ?>
                                    <option value="<?php echo htmlspecialchars($key); ?>"><?php echo htmlspecialchars($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12" id="exp_other_row" style="display:none;">
                            <label class="form-label">Specify Other Category *</label>
                            <input type="text" class="form-control" id="exp_other_text" placeholder="Enter expense category name">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Taken By *</label>
                            <input type="text" class="form-control" id="exp_taken_by" placeholder="Name of person who took the money" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Reason *</label>
                            <input type="text" class="form-control" id="exp_reason" placeholder="What was the money used for?" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Term *</label>
                            <select class="form-control" name="term" required>
                                <?php foreach (['First Term','Second Term','Third Term'] as $t): ?>
                                    <option value="<?php echo $t; ?>" <?php echo $filter_term === $t ? 'selected' : ''; ?>><?php echo $t; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Academic Year *</label>
                            <input type="text" class="form-control" name="academic_year" value="<?php echo htmlspecialchars($filter_year); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Amount (UGX) *</label>
                            <input type="number" class="form-control" name="amount" min="1" step="1" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Date *</label>
                            <input type="date" class="form-control" name="entry_date" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Additional Notes</label>
                            <textarea class="form-control" id="exp_notes_field" name="description" rows="2" placeholder="Any additional details..."></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger" onclick="return prepareExpenseSubmit()"><i class="fas fa-save"></i> Save Expense</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/mobile.js"></script>

<script>
// â”€â”€ Budget table search â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function filterBudgetTable(tableId, query) {
    const q = query.toLowerCase();
    document.querySelectorAll('#' + tableId + ' tbody tr').forEach(tr => {
        tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none';
    });
}

// â”€â”€ Other category prompts â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function toggleOtherIncome(sel) {
    const row = document.getElementById('inc_other_row');
    row.style.display = sel.value === 'Other Income' ? '' : 'none';
    if (sel.value !== 'Other Income') document.getElementById('inc_other_text').value = '';
}

function toggleOtherExpense(sel) {
    const row = document.getElementById('exp_other_row');
    row.style.display = sel.value === 'Other Expense' ? '' : 'none';
    if (sel.value !== 'Other Expense') document.getElementById('exp_other_text').value = '';
}

// â”€â”€ Prepare income submit â€” encode received_by into description â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function prepareIncomeSubmit() {
    const catSel     = document.getElementById('inc_category');
    const otherText  = document.getElementById('inc_other_text').value.trim();
    const receivedBy = document.getElementById('inc_received_by').value.trim();
    const descField  = document.getElementById('inc_description_field');

    // Validate Other category
    if (catSel.value === 'Other Income' && !otherText) {
        alert('Please specify the other income category.');
        return false;
    }
    // Override category value if Other
    if (catSel.value === 'Other Income' && otherText) {
        catSel.value = otherText;
    }
    // Encode received_by into description
    if (receivedBy) {
        descField.value = 'received_by:' + receivedBy + '|desc:' + descField.value;
    }
    return true;
}

// â”€â”€ Prepare expense submit â€” encode taken_by + reason into description â”€â”€â”€â”€â”€â”€â”€â”€
function prepareExpenseSubmit() {
    const catSel    = document.getElementById('exp_category');
    const otherText = document.getElementById('exp_other_text').value.trim();
    const takenBy   = document.getElementById('exp_taken_by').value.trim();
    const reason    = document.getElementById('exp_reason').value.trim();
    const descField = document.getElementById('exp_notes_field');

    if (!takenBy) { alert('Please enter who took the money.'); return false; }
    if (!reason)  { alert('Please enter the reason for the expense.'); return false; }

    // Validate Other category
    if (catSel.value === 'Other Expense' && !otherText) {
        alert('Please specify the other expense category.');
        return false;
    }
    if (catSel.value === 'Other Expense' && otherText) {
        catSel.value = otherText;
    }
    // Encode taken_by and reason into description field
    descField.value = 'taken_by:' + takenBy + '|reason:' + reason + (descField.value ? ' | ' + descField.value : '');
    return true;
}

// â”€â”€ Print Budget Report â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function printBudgetReport() {
    const appName    = <?php echo json_encode(APP_NAME); ?>;
    const term       = <?php echo json_encode($filter_term); ?>;
    const year       = <?php echo json_encode($filter_year); ?>;
    const branchName = <?php echo json_encode($filter_branch ? (array_values(array_filter($branches, fn($b) => $b['id'] == $filter_branch))[0]['name'] ?? 'All Branches') : 'All Branches'); ?>;
    const generated  = <?php echo json_encode(date('M d, Y h:i A')); ?>;

    const totalIncome  = <?php echo json_encode($total_income); ?>;
    const totalExpense = <?php echo json_encode($total_expense); ?>;
    const netBalance   = <?php echo json_encode($net_balance); ?>;
    const feesCollected = <?php echo json_encode($fees_collected); ?>;

    const incomeByCat  = <?php echo json_encode($income_by_cat); ?>;
    const expenseByCat = <?php echo json_encode($expense_by_cat); ?>;

    const incomeRows  = <?php echo json_encode($income_rows); ?>;
    const expenseRows = <?php echo json_encode($expense_rows); ?>;

    function fmt(n) { return 'UGX ' + Number(n||0).toLocaleString(undefined,{maximumFractionDigits:0}); }
    function esc(v) { const d=document.createElement('div');d.textContent=v==null||v===''?'â€”':String(v);return d.innerHTML; }
    function pct(a,t) { return t>0 ? (a/t*100).toFixed(1)+'%' : '0%'; }

    const incCatRows = Object.entries(incomeByCat).map(([c,a]) =>
        `<tr><td>${esc(c)}</td><td style="text-align:right">${fmt(a)}</td><td style="text-align:right">${pct(a,totalIncome)}</td></tr>`).join('');
    const expCatRows = Object.entries(expenseByCat).map(([c,a]) =>
        `<tr><td>${esc(c)}</td><td style="text-align:right">${fmt(a)}</td><td style="text-align:right">${pct(a,totalExpense)}</td></tr>`).join('');

    const incDetailRows = incomeRows.map((r,i) =>
        `<tr><td>${i+1}</td><td>${esc(r.entry_date)}</td><td>${esc(r.branch_name)}</td><td>${esc(r.category)}</td><td>${esc(r.description||'â€”')}</td><td>${esc(r.term)}</td><td style="text-align:right;font-weight:700">${fmt(r.amount)}</td></tr>`).join('');
    const expDetailRows = expenseRows.map((r,i) =>
        `<tr><td>${i+1}</td><td>${esc(r.entry_date)}</td><td>${esc(r.branch_name)}</td><td>${esc(r.category)}</td><td>${esc(r.description||'â€”')}</td><td>${esc(r.term)}</td><td style="text-align:right;font-weight:700">${fmt(r.amount)}</td></tr>`).join('');

    const balColor = netBalance >= 0 ? '#1a7a1a' : '#c0392b';

    const html = `<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">
    <title>Budget Report â€” ${esc(term)} ${esc(year)}</title>
    <style>
        *{box-sizing:border-box}body{font-family:Arial,sans-serif;color:#111;margin:24px;font-size:12px;line-height:1.4}
        .header{border-bottom:2px solid #111;padding-bottom:10px;margin-bottom:16px}
        h1{margin:0 0 4px;font-size:20px}h2{font-size:15px;margin:18px 0 6px;border-bottom:1px solid #ccc;padding-bottom:4px}
        p{margin:2px 0;color:#444}
        .summary{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:18px}
        .scard{border:1px solid #ddd;border-radius:6px;padding:10px 14px;text-align:center}
        .scard .sl{font-size:10px;color:#666;text-transform:uppercase}.scard .sv{font-size:16px;font-weight:700;margin-top:3px}
        table{width:100%;border-collapse:collapse;margin-bottom:14px}
        th,td{border:1px solid #ccc;padding:5px 7px;font-size:11px;text-align:left}
        th{background:#2c3e50;color:#fff;font-weight:700}tfoot th{background:#1a252f;color:#fff}
        tr:nth-child(even){background:#f9f9f9}
        @media print{body{margin:8mm}}
    </style></head><body>
    <div class="header">
        <h1>${esc(appName)}</h1>
        <p><strong>Termly Budget Report</strong></p>
        <p>Branch: ${esc(branchName)} &nbsp;|&nbsp; Term: ${esc(term)} &nbsp;|&nbsp; Academic Year: ${esc(year)}</p>
        <p>Generated: ${esc(generated)}</p>
    </div>
    <div class="summary">
        <div class="scard"><div class="sl">Total Income</div><div class="sv" style="color:#1a7a1a">${fmt(totalIncome)}</div><div style="font-size:10px;color:#666">Fees: ${fmt(feesCollected)}</div></div>
        <div class="scard"><div class="sl">Total Expenses</div><div class="sv" style="color:#c0392b">${fmt(totalExpense)}</div></div>
        <div class="scard"><div class="sl">Net Balance</div><div class="sv" style="color:${balColor}">${fmt(netBalance)}</div><div style="font-size:10px;color:#666">${netBalance>=0?'Surplus':'Deficit'}</div></div>
    </div>
    <h2>Income Summary by Category</h2>
    <table><thead><tr><th>Category</th><th style="text-align:right">Amount</th><th style="text-align:right">%</th></tr></thead>
    <tbody>${incCatRows||'<tr><td colspan="3" style="text-align:center;color:#888">No income recorded.</td></tr>'}</tbody>
    <tfoot><tr><th>Total</th><th style="text-align:right">${fmt(totalIncome)}</th><th></th></tr></tfoot></table>
    <h2>Expense Summary by Category</h2>
    <table><thead><tr><th>Category</th><th style="text-align:right">Amount</th><th style="text-align:right">%</th></tr></thead>
    <tbody>${expCatRows||'<tr><td colspan="3" style="text-align:center;color:#888">No expenses recorded.</td></tr>'}</tbody>
    <tfoot><tr><th>Total</th><th style="text-align:right">${fmt(totalExpense)}</th><th></th></tr></tfoot></table>
    <h2>Income Detail</h2>
    <table><thead><tr><th>#</th><th>Date</th><th>Branch</th><th>Category</th><th>Description</th><th>Term</th><th style="text-align:right">Amount</th></tr></thead>
    <tbody>${incDetailRows||'<tr><td colspan="7" style="text-align:center;color:#888">No income entries.</td></tr>'}</tbody>
    <tfoot><tr><th colspan="6">Total</th><th style="text-align:right">${fmt(totalIncome)}</th></tr></tfoot></table>
    <h2>Expense Detail</h2>
    <table><thead><tr><th>#</th><th>Date</th><th>Branch</th><th>Category</th><th>Description</th><th>Term</th><th style="text-align:right">Amount</th></tr></thead>
    <tbody>${expDetailRows||'<tr><td colspan="7" style="text-align:center;color:#888">No expense entries.</td></tr>'}</tbody>
    <tfoot><tr><th colspan="6">Total</th><th style="text-align:right">${fmt(totalExpense)}</th></tr></tfoot></table>
    <script>window.onload=function(){window.print();window.onafterprint=function(){window.close();};};<\/script>
    </body></html>`;

    const w = window.open('','_blank','width=1100,height=750');
    if (!w){alert('Please allow pop-ups to print.');return;}
    w.document.open();w.document.write(html);w.document.close();w.focus();
}
</script>
</body>
</html>

