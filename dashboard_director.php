<?php
require_once 'config.php';

// Check if user is Director
check_role('director');

$full_name = $_SESSION['full_name'];

$database = new Database();
$db = $database->connect();

// Get comprehensive statistics for Director
$total_students = 0;
$total_branches = 0;
$total_users = 0;
$total_financial_records = 0;
$total_academic_records = 0;
$total_revenue = 0;

// Get total students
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

// Get total users
$query = "SELECT COUNT(*) as count FROM users WHERE is_active = 1";
$stmt = $db->prepare($query);
$stmt->execute();
$result = $stmt->fetch(PDO::FETCH_ASSOC);
$total_users = $result['count'];

// Get total financial records (fee payments, fines, refunds from financial_records)
$query = "SELECT COUNT(*) as count, SUM(amount) as total FROM financial_records";
$stmt = $db->prepare($query);
$stmt->execute();
$result = $stmt->fetch(PDO::FETCH_ASSOC);
$total_financial_records = $result['count'];
$fees_revenue = (float)($result['total'] ?? 0);

// Add budget_income entries (uniforms, van, scholastic materials, other income, etc.)
$budget_income_total = 0;
try {
    $bi_stmt = $db->prepare("SELECT COALESCE(SUM(amount),0) as total FROM budget_income");
    $bi_stmt->execute();
    $budget_income_total = (float)$bi_stmt->fetch(PDO::FETCH_ASSOC)['total'];
} catch (Exception $e) { /* table may not exist yet */ }

$total_revenue = $fees_revenue + $budget_income_total;

// Get total academic records
$query = "SELECT COUNT(*) as count FROM academic_records";
$stmt = $db->prepare($query);
$stmt->execute();
$result = $stmt->fetch(PDO::FETCH_ASSOC);
$total_academic_records = $result['count'];

// Get branch-wise statistics
$branch_stats_query = "SELECT b.id, b.name, 
                     COUNT(DISTINCT s.id) as student_count,
                     COUNT(DISTINCT u.id) as user_count,
                     COALESCE(SUM(DISTINCT fr_totals.fr_amount), 0) as fees_revenue,
                     COUNT(DISTINCT ar.id) as academic_count
                     FROM branches b
                     LEFT JOIN students s ON b.id = s.branch_id AND s.is_active = 1
                     LEFT JOIN users u ON b.id = u.branch_id AND u.is_active = 1
                     LEFT JOIN (
                         SELECT s2.branch_id, SUM(fr.amount) as fr_amount
                         FROM financial_records fr
                         INNER JOIN students s2 ON fr.student_id = s2.id
                         GROUP BY s2.branch_id
                     ) fr_totals ON b.id = fr_totals.branch_id
                     LEFT JOIN academic_records ar ON ar.student_id IN (
                         SELECT id FROM students WHERE branch_id = b.id
                     )
                     GROUP BY b.id, b.name
                     ORDER BY b.name";
$branch_stats_stmt = $db->prepare($branch_stats_query);
$branch_stats_stmt->execute();
$branch_stats = $branch_stats_stmt->fetchAll(PDO::FETCH_ASSOC);

// Add budget_income per branch
$bi_per_branch = [];
try {
    $bi_br_stmt = $db->prepare("SELECT branch_id, COALESCE(SUM(amount),0) as total FROM budget_income GROUP BY branch_id");
    $bi_br_stmt->execute();
    foreach ($bi_br_stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $bi_per_branch[$r['branch_id']] = (float)$r['total'];
    }
} catch (Exception $e) { /* table may not exist yet */ }

// Add budget_expense per branch + grand total
$be_per_branch = [];
$total_expenses = 0;
try {
    $be_br_stmt = $db->prepare("SELECT branch_id, COALESCE(SUM(amount),0) as total FROM budget_expense GROUP BY branch_id");
    $be_br_stmt->execute();
    foreach ($be_br_stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $be_per_branch[$r['branch_id']] = (float)$r['total'];
        $total_expenses += (float)$r['total'];
    }
} catch (Exception $e) { /* table may not exist yet */ }

foreach ($branch_stats as &$branch) {
    $branch['revenue']  = (float)$branch['fees_revenue'] + ($bi_per_branch[$branch['id']] ?? 0);
    $branch['expenses'] = $be_per_branch[$branch['id']] ?? 0;
}
unset($branch);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Director Dashboard - <?php echo APP_NAME; ?></title>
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
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 18px 12px 14px;
            background: linear-gradient(160deg, #0d1b4b, #1a3a8f);
            border-bottom: 3px solid #f0c040;
            text-decoration: none;
        }
        .sidebar-brand img {
            width: 72px;
            height: 72px;
            object-fit: contain;
            mix-blend-mode: lighten;
            margin-bottom: 8px;
        }
        .sidebar-brand .school-name {
            color: #fff;
            font-size: 0.78rem;
            font-weight: 700;
            text-align: center;
            letter-spacing: 0.5px;
            line-height: 1.3;
        }
        .sidebar-brand .school-motto {
            color: #f0c040;
            font-size: 0.65rem;
            font-style: italic;
            text-align: center;
            margin-top: 3px;
        }
        .sidebar .nav-link {
            color: #fff;
            padding: 12px 20px;
            border-radius: 0;
            transition: all 0.3s;
        }
        .sidebar .dropdown {
            position: relative;
        }
        .sidebar .dropdown-toggle {
            color: #fff;
            text-decoration: none;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .sidebar .dropdown-toggle:hover {
            color: #fff;
            background-color: #007bff;
        }
        .sidebar .dropdown-menu {
            position: absolute;
            top: 100%;
            left: 0;
            background-color: #212529;
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 0.25rem;
            min-width: 200px;
            z-index: 1000;
        }
        .sidebar .dropdown-item {
            color: #fff;
            padding: 8px 16px;
            text-decoration: none;
            display: block;
        }
        .sidebar .dropdown-item:hover {
            background-color: #007bff;
            color: #fff;
        }
        .sidebar .dropdown-divider {
            height: 1px;
            margin: 0.5rem 0;
            overflow: hidden;
            border-color: rgba(255, 255, 255, 0.1);
            border-bottom: 1px solid;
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
        @media (max-width: 992px) {
            .sidebar {
                position: fixed;
                top: 0;
                left: 0;
                width: 250px;
                height: 100vh;
                transform: translateX(-100%);
                z-index: 1110;
                background-color: #343a40;
                padding-top: 56px;
                transition: transform 0.25s ease;
            }
            body.sidebar-open .sidebar {
                transform: translateX(0) !important;
            }
            body.sidebar-open {
                overflow: hidden;
            }
            .main-content {
                margin-left: 0;
                padding-top: 100px;
            }
            .navbar-custom {
                left: 0;
                z-index: 1100;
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
            <a class="nav-link active" href="dashboard_director.php">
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
            <a class="nav-link" href="profile.php">
                <i class="fas fa-user-circle"></i> My Profile
            </a>
            <div class="ms-auto">
                <div class="dropdown">
                    <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fas fa-user"></i> <?php echo $full_name; ?> <i class="fas fa-chevron-down"></i>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-dark" aria-labelledby="navbarDropdown">
                        <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user-circle"></i> My Profile</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
                    </ul>
                </div>
            </div>
        </div>
    </nav>
    <div class="sidebar-overlay" aria-hidden="true"></div>
    <button id="sidebarToggleBtn" class="sidebar-toggle-btn" type="button" aria-label="Open navigation" style="display:inline-flex;position:fixed;top:84px;right:16px;width:64px;height:64px;border-radius:50%;border:none;background:#dc3545;color:#fff;align-items:center;justify-content:center;box-shadow:0 15px 35px rgba(0,0,0,0.3);z-index:2000;font-size:1.4rem;visibility:visible;opacity:1;">
        <i class="fas fa-bars"></i>
    </button>

    <!-- Top Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark navbar-custom">
        <div class="container-fluid">
            <span class="navbar-brand mb-0 h1">Director Dashboard</span>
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
            <h2 class="mb-1">Welcome, <?php echo $full_name; ?>!</h2>
            <p class="text-muted mb-3 small">System Overview â€” Sara and Joy Schools</p>

            <!-- â”€â”€ Compact Stats Strip â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
            <div class="row g-2 mb-4">
                <!-- Students -->
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="card h-100 border-0 shadow-sm">
                        <div class="card-body p-3 d-flex align-items-center gap-3">
                            <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0"
                                 style="width:42px;height:42px;background:#e8f0fe;">
                                <i class="fas fa-graduation-cap" style="color:#1a73e8;font-size:1.1rem;"></i>
                            </div>
                            <div class="overflow-hidden">
                                <div class="text-muted" style="font-size:.72rem;white-space:nowrap;">Students</div>
                                <div class="fw-bold fs-5 lh-1"><?php echo number_format($total_students); ?></div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Branches -->
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="card h-100 border-0 shadow-sm">
                        <div class="card-body p-3 d-flex align-items-center gap-3">
                            <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0"
                                 style="width:42px;height:42px;background:#e6f4ea;">
                                <i class="fas fa-building" style="color:#188038;font-size:1.1rem;"></i>
                            </div>
                            <div class="overflow-hidden">
                                <div class="text-muted" style="font-size:.72rem;white-space:nowrap;">Branches</div>
                                <div class="fw-bold fs-5 lh-1"><?php echo number_format($total_branches); ?></div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Users -->
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="card h-100 border-0 shadow-sm">
                        <div class="card-body p-3 d-flex align-items-center gap-3">
                            <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0"
                                 style="width:42px;height:42px;background:#e4f7fb;">
                                <i class="fas fa-users" style="color:#0097a7;font-size:1.1rem;"></i>
                            </div>
                            <div class="overflow-hidden">
                                <div class="text-muted" style="font-size:.72rem;white-space:nowrap;">Staff / Users</div>
                                <div class="fw-bold fs-5 lh-1"><?php echo number_format($total_users); ?></div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Total Income -->
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="card h-100 border-0 shadow-sm">
                        <div class="card-body p-3 d-flex align-items-center gap-3">
                            <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0"
                                 style="width:42px;height:42px;background:#e6f4ea;">
                                <i class="fas fa-arrow-trend-up" style="color:#188038;font-size:1.1rem;"></i>
                            </div>
                            <div class="overflow-hidden">
                                <div class="text-muted" style="font-size:.72rem;white-space:nowrap;">Total Income</div>
                                <div class="fw-bold lh-1" style="font-size:.95rem;"><?php echo format_currency($total_revenue); ?></div>
                                <div class="text-muted" style="font-size:.65rem;">Fees + other</div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Total Expenses -->
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="card h-100 border-0 shadow-sm">
                        <div class="card-body p-3 d-flex align-items-center gap-3">
                            <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0"
                                 style="width:42px;height:42px;background:#fce8e6;">
                                <i class="fas fa-arrow-trend-down" style="color:#c5221f;font-size:1.1rem;"></i>
                            </div>
                            <div class="overflow-hidden">
                                <div class="text-muted" style="font-size:.72rem;white-space:nowrap;">Total Expenses</div>
                                <div class="fw-bold lh-1" style="font-size:.95rem;"><?php echo format_currency($total_expenses); ?></div>
                                <div class="text-muted" style="font-size:.65rem;">All expenditures</div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Net Balance -->
                <?php $grand_net = $total_revenue - $total_expenses; ?>
                <div class="col-6 col-md-4 col-xl-2">
                    <div class="card h-100 border-0 shadow-sm">
                        <div class="card-body p-3 d-flex align-items-center gap-3">
                            <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0"
                                 style="width:42px;height:42px;background:<?php echo $grand_net >= 0 ? '#e6f4ea' : '#fce8e6'; ?>;">
                                <i class="fas fa-scale-balanced" style="color:<?php echo $grand_net >= 0 ? '#188038' : '#c5221f'; ?>;font-size:1.1rem;"></i>
                            </div>
                            <div class="overflow-hidden">
                                <div class="text-muted" style="font-size:.72rem;white-space:nowrap;">Net Balance</div>
                                <div class="fw-bold lh-1" style="font-size:.95rem;color:<?php echo $grand_net >= 0 ? '#188038' : '#c5221f'; ?>;">
                                    <?php echo format_currency($grand_net); ?>
                                </div>
                                <div class="text-muted" style="font-size:.65rem;"><?php echo $grand_net >= 0 ? 'Surplus' : 'Deficit'; ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Branch-wise Statistics -->
            <div class="row">
                <div class="col-12">
                    <div class="card border-0 shadow-sm">
                        <div class="card-header bg-white border-bottom py-2">
                            <h6 class="mb-0 fw-bold"><i class="fas fa-building me-2 text-primary"></i>Branch-wise Statistics</h6>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0" style="font-size:.88rem;">
                                    <thead style="background:#f8f9fa;">
                                        <tr>
                                            <th class="ps-3">Branch</th>
                                            <th class="text-center">Students</th>
                                            <th class="text-center">Staff</th>
                                            <th class="text-center">Academic Records</th>
                                            <th class="text-end">Total Income</th>
                                            <th class="text-end">Total Expenses</th>
                                            <th class="text-end pe-3">Net Balance</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($branch_stats as $branch):
                                            $net = $branch['revenue'] - $branch['expenses'];
                                        ?>
                                        <tr>
                                            <td class="ps-3 fw-semibold"><?php echo htmlspecialchars($branch['name']); ?></td>
                                            <td class="text-center">
                                                <span class="badge rounded-pill bg-primary"><?php echo number_format($branch['student_count']); ?></span>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge rounded-pill bg-secondary"><?php echo number_format($branch['user_count']); ?></span>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge rounded-pill bg-info text-dark"><?php echo number_format($branch['academic_count']); ?></span>
                                            </td>
                                            <td class="text-end text-success fw-semibold"><?php echo format_currency($branch['revenue']); ?></td>
                                            <td class="text-end text-danger fw-semibold"><?php echo format_currency($branch['expenses']); ?></td>
                                            <td class="text-end pe-3 fw-bold <?php echo $net >= 0 ? 'text-success' : 'text-danger'; ?>">
                                                <?php echo format_currency($net); ?>
                                                <span class="ms-1" style="font-size:.7rem;font-weight:400;">
                                                    <?php echo $net >= 0 ? 'â–²' : 'â–¼'; ?>
                                                </span>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                    <tfoot style="background:#f8f9fa;font-size:.82rem;">
                                        <?php
                                            $tot_students = array_sum(array_column($branch_stats, 'student_count'));
                                            $tot_staff    = array_sum(array_column($branch_stats, 'user_count'));
                                            $tot_academic = array_sum(array_column($branch_stats, 'academic_count'));
                                            $tot_income   = array_sum(array_column($branch_stats, 'revenue'));
                                            $tot_exp      = array_sum(array_column($branch_stats, 'expenses'));
                                            $tot_net      = $tot_income - $tot_exp;
                                        ?>
                                        <tr class="fw-bold">
                                            <td class="ps-3">All Branches</td>
                                            <td class="text-center"><?php echo number_format($tot_students); ?></td>
                                            <td class="text-center"><?php echo number_format($tot_staff); ?></td>
                                            <td class="text-center"><?php echo number_format($tot_academic); ?></td>
                                            <td class="text-end text-success"><?php echo format_currency($tot_income); ?></td>
                                            <td class="text-end text-danger"><?php echo format_currency($tot_exp); ?></td>
                                            <td class="text-end pe-3 <?php echo $tot_net >= 0 ? 'text-success' : 'text-danger'; ?>">
                                                <?php echo format_currency($tot_net); ?>
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="row mt-4">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">Quick Actions</h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <a href="data_transfer.php" class="btn btn-outline-secondary w-100 py-3">
                                        <i class="fas fa-exchange-alt fa-lg d-block mb-1"></i> Export / Import Data
                                    </a>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <a href="enrollment_reset.php" class="btn w-100 py-3 text-white" style="background:#6f42c1">
                                        <i class="fas fa-users-slash fa-lg d-block mb-1"></i> Enrollment Reset (New Term)
                                        <small class="d-block opacity-75" style="font-size:.72rem;">Deactivate all students to re-enroll for new term</small>
                                    </a>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <a href="term_reset.php" class="btn btn-outline-danger w-100 py-3">
                                        <i class="fas fa-rotate-left fa-lg d-block mb-1"></i> New Term Financial Reset
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        (function() {
            var body = document.body;
            var toggle = document.getElementById('sidebarToggleBtn');
            var overlay = document.querySelector('.sidebar-overlay');
            var dragging = false;
            var dragStart = {x: 0, y: 0};
            var btnStart = {x: 16, y: 16};
            var clickThreshold = 8;

            function toggleSidebar() {
                body.classList.toggle('sidebar-open');
            }
            function closeSidebar() {
                body.classList.remove('sidebar-open');
            }

            if (toggle) {
                toggle.addEventListener('click', function(event) {
                    if (dragging) return;
                    toggleSidebar();
                });

                toggle.addEventListener('pointerdown', function(event) {
                    dragging = false;
                    dragStart = {x: event.clientX, y: event.clientY};
                    var rect = toggle.getBoundingClientRect();
                    btnStart = {x: rect.left, y: rect.top};
                    toggle.setPointerCapture(event.pointerId);
                });

                toggle.addEventListener('pointermove', function(event) {
                    if (event.pressure === 0) return;
                    var dx = event.clientX - dragStart.x;
                    var dy = event.clientY - dragStart.y;
                    if (!dragging && Math.hypot(dx, dy) > clickThreshold) {
                        dragging = true;
                    }
                    if (dragging) {
                        var newLeft = Math.min(Math.max(8, btnStart.x + dx), window.innerWidth - toggle.offsetWidth - 8);
                        var newTop = Math.min(Math.max(8, btnStart.y + dy), window.innerHeight - toggle.offsetHeight - 8);
                        toggle.style.left = newLeft + 'px';
                        toggle.style.top = newTop + 'px';
                        toggle.style.bottom = 'auto';
                    }
                });

                toggle.addEventListener('pointerup', function() {
                    dragging = false;
                });
            }

            if (overlay) {
                overlay.addEventListener('click', closeSidebar);
            }
        })();
    </script>
</body>
</html>

