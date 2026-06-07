<?php
require_once 'config.php';
check_role('director');

$database = new Database();
$db = $database->connect();

// â”€â”€ Ensure archive tables exist â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$db->exec("CREATE TABLE IF NOT EXISTS archive_financial_records LIKE financial_records");
$db->exec("CREATE TABLE IF NOT EXISTS archive_budget_income LIKE budget_income");
$db->exec("CREATE TABLE IF NOT EXISTS archive_budget_expense LIKE budget_expense");
$db->exec("CREATE TABLE IF NOT EXISTS archive_fee_structure LIKE fee_structure");

// Add archived_at column if missing
foreach (['archive_financial_records','archive_budget_income','archive_budget_expense','archive_fee_structure'] as $tbl) {
    try { $db->exec("ALTER TABLE `$tbl` ADD COLUMN archived_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP"); } catch(Exception $e) {}
}

$message = '';
$error   = '';

// â”€â”€ Security PIN stored in DB settings (seeded once) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$db->exec("CREATE TABLE IF NOT EXISTS system_settings (
    setting_key VARCHAR(100) PRIMARY KEY,
    setting_value TEXT NOT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");
$db->exec("INSERT IGNORE INTO system_settings (setting_key, setting_value)
           VALUES ('term_reset_pin', '" . password_hash('1234', PASSWORD_DEFAULT) . "')");

// â”€â”€ Handle PIN change â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_pin') {
    $current = $_POST['current_pin'] ?? '';
    $new1    = $_POST['new_pin'] ?? '';
    $new2    = $_POST['confirm_pin'] ?? '';
    $row     = $db->query("SELECT setting_value FROM system_settings WHERE setting_key='term_reset_pin'")->fetch(PDO::FETCH_ASSOC);
    if (!password_verify($current, $row['setting_value'])) {
        $error = 'Current PIN is incorrect.';
    } elseif (strlen($new1) < 4) {
        $error = 'New PIN must be at least 4 characters.';
    } elseif ($new1 !== $new2) {
        $error = 'New PINs do not match.';
    } else {
        $hash = password_hash($new1, PASSWORD_DEFAULT);
        $db->prepare("UPDATE system_settings SET setting_value=:v WHERE setting_key='term_reset_pin'")->execute([':v' => $hash]);
        $message = 'Security PIN updated successfully.';
    }
}

// â”€â”€ Handle term reset â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'term_reset') {
    $pin         = $_POST['security_pin'] ?? '';
    $reset_term  = sanitize_input($_POST['reset_term'] ?? '');
    $reset_year  = sanitize_input($_POST['reset_year'] ?? '');
    $reset_what  = $_POST['reset_scope'] ?? [];

    $row = $db->query("SELECT setting_value FROM system_settings WHERE setting_key='term_reset_pin'")->fetch(PDO::FETCH_ASSOC);

    if (!password_verify($pin, $row['setting_value'])) {
        $error = 'Incorrect security PIN. Reset aborted.';
    } elseif (empty($reset_term) || empty($reset_year)) {
        $error = 'Please specify the term and academic year to reset.';
    } elseif (empty($reset_what)) {
        $error = 'Please select at least one data type to reset.';
    } else {
        try {
            $db->beginTransaction();
            $archived = [];

            // Archive + delete financial_records
            if (in_array('financial_records', $reset_what)) {
                // Archive ALL financial records (including those with NULL/empty term)
                $db->exec("INSERT INTO archive_financial_records SELECT *, NOW() FROM financial_records");
                $cnt = $db->prepare("DELETE FROM financial_records");
                $cnt->execute();
                $archived[] = $cnt->rowCount() . ' financial records';
            }

            // Archive + delete budget_income
            if (in_array('budget', $reset_what)) {
                $db->prepare("INSERT INTO archive_budget_income SELECT *,NOW() FROM budget_income WHERE term=:t AND academic_year=:y")
                   ->execute([':t' => $reset_term, ':y' => $reset_year]);
                $cnt = $db->prepare("DELETE FROM budget_income WHERE term=:t AND academic_year=:y");
                $cnt->execute([':t' => $reset_term, ':y' => $reset_year]);
                $archived[] = $cnt->rowCount() . ' budget income entries';

                $db->prepare("INSERT INTO archive_budget_expense SELECT *,NOW() FROM budget_expense WHERE term=:t AND academic_year=:y")
                   ->execute([':t' => $reset_term, ':y' => $reset_year]);
                $cnt2 = $db->prepare("DELETE FROM budget_expense WHERE term=:t AND academic_year=:y");
                $cnt2->execute([':t' => $reset_term, ':y' => $reset_year]);
                $archived[] = $cnt2->rowCount() . ' budget expense entries';
            }

            // Archive + deactivate fee_structure
            if (in_array('fee_structure', $reset_what)) {
                $db->prepare("INSERT INTO archive_fee_structure SELECT *,NOW() FROM fee_structure WHERE term=:t AND academic_year=:y")
                   ->execute([':t' => $reset_term, ':y' => $reset_year]);
                $cnt = $db->prepare("UPDATE fee_structure SET is_active=0 WHERE term=:t AND academic_year=:y");
                $cnt->execute([':t' => $reset_term, ':y' => $reset_year]);
                $archived[] = $cnt->rowCount() . ' fee structures deactivated';
            }

            $db->commit();
            $message = 'Term reset completed successfully. Archived: ' . implode(', ', $archived) . '. All data is preserved in archive tables.';
        } catch (Exception $e) {
            $db->rollBack();
            $error = 'Reset failed: ' . $e->getMessage();
        }
    }
}

// â”€â”€ Load archive stats â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$arch_fin  = $db->query("SELECT term, academic_year, COUNT(*) as cnt, SUM(amount) as total FROM archive_financial_records GROUP BY term, academic_year ORDER BY academic_year DESC, term")->fetchAll(PDO::FETCH_ASSOC);
$arch_inc  = $db->query("SELECT term, academic_year, COUNT(*) as cnt, SUM(amount) as total FROM archive_budget_income GROUP BY term, academic_year ORDER BY academic_year DESC, term")->fetchAll(PDO::FETCH_ASSOC);
$arch_exp  = $db->query("SELECT term, academic_year, COUNT(*) as cnt, SUM(amount) as total FROM archive_budget_expense GROUP BY term, academic_year ORDER BY academic_year DESC, term")->fetchAll(PDO::FETCH_ASSOC);

$current_term = get_current_term();
$current_year = get_current_academic_year();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Term Financial Reset - <?php echo APP_NAME; ?></title>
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
        .danger-zone{border:2px solid #dc3545;border-radius:10px;padding:24px;background:#fff8f8}
        .archive-badge{background:#6f42c1;color:#fff;font-size:.75rem;padding:3px 8px;border-radius:12px}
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
        <a class="nav-link active" href="term_reset.php"><i class="fas fa-rotate-left"></i> Term Reset</a>
        <a class="nav-link ms-3" href="enrollment_reset.php" style="font-size:.9rem;"><i class="fas fa-users-slash fa-sm"></i> Enrollment Reset</a>
        <div class="mt-auto">
            <a class="nav-link text-danger" href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
        </div>
    </div>
</nav>

<nav class="navbar navbar-expand-lg navbar-dark navbar-custom">
    <div class="container-fluid">
        <button class="btn btn-outline-light d-lg-none me-2 mobile-menu-btn" type="button" onclick="toggleMobileSidebar()" aria-label="Open navigation"><i class="fas fa-bars"></i></button>
        <span class="navbar-brand mb-0 h1">
            <a href="finances_director.php" class="text-white text-decoration-none me-2"><i class="fas fa-arrow-left"></i></a>
            <i class="fas fa-rotate-left me-2"></i> Term Financial Reset
        </span>
        <span class="navbar-text text-white"><i class="fas fa-user"></i> <?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
    </div>
</nav>

<div class="main-content">
<div class="container-fluid">

<!-- â”€â”€ New Term Workflow Guide â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<div class="alert alert-primary d-flex align-items-start mb-4 gap-3">
    <i class="fas fa-list-ol fa-2x mt-1 flex-shrink-0"></i>
    <div>
        <strong>New Term Checklist â€” do these in order:</strong>
        <ol class="mb-0 mt-1">
            <li><strong>This page (Step 1):</strong> Archive &amp; clear fee payments and budget data for the old term.</li>
            <li>
                <strong><a href="enrollment_reset.php" class="alert-link">Enrollment Reset (Step 2)</a>:</strong>
                Deactivate all current students so they must be re-enrolled for the new term.
                Inactive students keep all their history â€” you just re-activate them when they return.
            </li>
        </ol>
    </div>
</div>

<?php if ($message): ?>
    <div class="alert alert-success alert-dismissible fade show"><i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($message); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show"><i class="fas fa-exclamation-triangle me-2"></i><?php echo htmlspecialchars($error); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>

<div class="alert alert-warning d-flex align-items-center mb-4">
    <i class="fas fa-shield-alt fa-2x me-3 text-warning"></i>
    <div>
        <strong>How this works:</strong> Resetting a term archives ALL selected data into permanent backup tables before clearing it from the live system. Your old records are <strong>never deleted</strong> â€” they are safely stored and visible in the "Archived Data" section below. Use this when starting a new term.
    </div>
</div>

<!-- â”€â”€ RESET FORM â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<div class="row mb-4">
    <div class="col-lg-7">
        <div class="danger-zone">
            <h5 class="text-danger mb-3"><i class="fas fa-exclamation-triangle me-2"></i>New Term Reset</h5>
            <form method="POST" id="resetForm">
                <input type="hidden" name="action" value="term_reset">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold">Term to Reset <span class="text-danger">*</span></label>
                        <select class="form-select" name="reset_term" required>
                            <option value="">Select Term</option>
                            <option value="First Term" <?php echo $current_term==='First Term'?'selected':'';?>>First Term</option>
                            <option value="Second Term" <?php echo $current_term==='Second Term'?'selected':'';?>>Second Term</option>
                            <option value="Third Term" <?php echo $current_term==='Third Term'?'selected':'';?>>Third Term</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold">Academic Year <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="reset_year" value="<?php echo htmlspecialchars($current_year); ?>" placeholder="e.g. 2024/2025" required>
                    </div>
                </div>

                <label class="form-label fw-bold mb-2">What to Reset <span class="text-danger">*</span></label>
                <div class="row g-2 mb-3">
                    <div class="col-md-4">
                        <div class="form-check border rounded p-3">
                            <input class="form-check-input" type="checkbox" name="reset_scope[]" value="financial_records" id="chk_fin">
                            <label class="form-check-label fw-semibold" for="chk_fin">
                                <i class="fas fa-money-bill-wave text-success me-1"></i> Fee Payments<br>
                                <small class="text-muted fw-normal">Clears <strong>all</strong> payment records (including any without a term tag)</small>
                            </label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-check border rounded p-3">
                            <input class="form-check-input" type="checkbox" name="reset_scope[]" value="budget" id="chk_bud">
                            <label class="form-check-label fw-semibold" for="chk_bud">
                                <i class="fas fa-chart-pie text-primary me-1"></i> Budget<br>
                                <small class="text-muted fw-normal">Income & expense budget entries</small>
                            </label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-check border rounded p-3">
                            <input class="form-check-input" type="checkbox" name="reset_scope[]" value="fee_structure" id="chk_fee">
                            <label class="form-check-label fw-semibold" for="chk_fee">
                                <i class="fas fa-coins text-warning me-1"></i> Fee Structure<br>
                                <small class="text-muted fw-normal">Deactivates old fee structures</small>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold"><i class="fas fa-lock me-1 text-danger"></i> Security PIN <span class="text-danger">*</span></label>
                    <input type="password" class="form-control" name="security_pin" maxlength="20" placeholder="Enter your security PIN" required autocomplete="off">
                    <div class="form-text">You can change the PIN using the button on the right panel.</div>
                </div>

                <!-- Final confirmation checkbox -->
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="confirmCheck" required>
                    <label class="form-check-label text-danger fw-semibold" for="confirmCheck">
                        I understand this will archive and clear the selected data for the chosen term. This action cannot be undone on the live system.
                    </label>
                </div>

                <button type="button" class="btn btn-danger w-100" onclick="confirmReset()">
                    <i class="fas fa-rotate-left me-2"></i> Archive & Reset Term Data
                </button>
            </form>
        </div>
    </div>

    <!-- Change PIN panel -->
    <div class="col-lg-5">
        <div class="card border-secondary mb-3">
            <div class="card-header bg-secondary text-white">
                <i class="fas fa-key me-2"></i> Change Security PIN
            </div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="action" value="change_pin">
                    <div class="mb-3">
                        <label class="form-label">Current PIN</label>
                        <input type="password" class="form-control" name="current_pin" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">New PIN</label>
                        <input type="password" class="form-control" name="new_pin" minlength="4" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Confirm New PIN</label>
                        <input type="password" class="form-control" name="confirm_pin" required>
                    </div>
                    <button type="submit" class="btn btn-secondary w-100"><i class="fas fa-save me-1"></i> Update PIN</button>
                </form>
                <hr>
                <div class="alert alert-info py-2 mb-0 small">
                    <i class="fas fa-info-circle me-1"></i> Default PIN is <strong>1234</strong>. Change it immediately for security.
                </div>
            </div>
        </div>

        <!-- Quick stats of live data -->
        <div class="card border-info">
            <div class="card-header bg-info text-white"><i class="fas fa-database me-2"></i> Current Live Data</div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Table</th><th class="text-end">Records</th></tr></thead>
                    <tbody>
                    <?php
                    $live = [
                        'Fee Payments (all)'  => "SELECT COUNT(*) FROM financial_records",
                        'Budget Income'       => "SELECT COUNT(*) FROM budget_income WHERE term=:t AND academic_year=:y",
                        'Budget Expense'      => "SELECT COUNT(*) FROM budget_expense WHERE term=:t AND academic_year=:y",
                        'Fee Structures'      => "SELECT COUNT(*) FROM fee_structure WHERE term=:t AND academic_year=:y AND is_active=1",
                    ];
                    foreach ($live as $label => $sql) {
                        $s = $db->prepare($sql);
                        if (strpos($sql, ':t') !== false) {
                            $s->execute([':t' => $current_term, ':y' => $current_year]);
                        } else {
                            $s->execute();
                        }
                        $count = $s->fetchColumn();
                        $suffix = ($label === 'Fee Payments (all)') ? '' : " <small class='text-muted'>($current_term)</small>";
                        echo "<tr><td>$label$suffix</td><td class='text-end'><span class='badge bg-primary'>$count</span></td></tr>";
                    }
                    ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- â”€â”€ ARCHIVED DATA SECTION â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<div class="card mt-2">
    <div class="card-header d-flex justify-content-between align-items-center" style="background:linear-gradient(135deg,#6f42c1,#4e2d8a);color:#fff">
        <h5 class="mb-0"><i class="fas fa-archive me-2"></i> Archived Financial Data (Old Terms)</h5>
        <span class="badge bg-light text-dark">Permanent backup â€” never deleted</span>
    </div>
    <div class="card-body">
        <ul class="nav nav-tabs" id="archiveTabs">
            <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#tab_fin">Fee Payments <span class="archive-badge"><?php echo count($arch_fin); ?></span></a></li>
            <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tab_inc">Budget Income <span class="archive-badge"><?php echo count($arch_inc); ?></span></a></li>
            <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tab_exp">Budget Expense <span class="archive-badge"><?php echo count($arch_exp); ?></span></a></li>
        </ul>
        <div class="tab-content pt-3">
            <!-- Fee Payments archive -->
            <div class="tab-pane fade show active" id="tab_fin">
                <?php if (empty($arch_fin)): ?>
                    <p class="text-muted text-center py-3">No archived fee payment data yet.</p>
                <?php else: ?>
                <div class="table-responsive">
                <table class="table table-sm table-striped">
                    <thead><tr><th>Term</th><th>Academic Year</th><th>Records</th><th>Total Amount</th><th>Action</th></tr></thead>
                    <tbody>
                    <?php foreach ($arch_fin as $row): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['term']); ?></td>
                            <td><?php echo htmlspecialchars($row['academic_year']); ?></td>
                            <td><span class="badge bg-primary"><?php echo number_format($row['cnt']); ?></span></td>
                            <td><strong><?php echo format_currency($row['total']); ?></strong></td>
                            <td>
                                <a href="export_archive.php?type=financial_records&term=<?php echo urlencode($row['term']); ?>&year=<?php echo urlencode($row['academic_year']); ?>" class="btn btn-sm btn-outline-success">
                                    <i class="fas fa-download"></i> Export CSV
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <?php endif; ?>
            </div>
            <!-- Budget Income archive -->
            <div class="tab-pane fade" id="tab_inc">
                <?php if (empty($arch_inc)): ?>
                    <p class="text-muted text-center py-3">No archived budget income data yet.</p>
                <?php else: ?>
                <div class="table-responsive">
                <table class="table table-sm table-striped">
                    <thead><tr><th>Term</th><th>Academic Year</th><th>Entries</th><th>Total</th><th>Action</th></tr></thead>
                    <tbody>
                    <?php foreach ($arch_inc as $row): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['term']); ?></td>
                            <td><?php echo htmlspecialchars($row['academic_year']); ?></td>
                            <td><span class="badge bg-success"><?php echo number_format($row['cnt']); ?></span></td>
                            <td><strong><?php echo format_currency($row['total']); ?></strong></td>
                            <td><a href="export_archive.php?type=budget_income&term=<?php echo urlencode($row['term']); ?>&year=<?php echo urlencode($row['academic_year']); ?>" class="btn btn-sm btn-outline-success"><i class="fas fa-download"></i> Export CSV</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <?php endif; ?>
            </div>
            <!-- Budget Expense archive -->
            <div class="tab-pane fade" id="tab_exp">
                <?php if (empty($arch_exp)): ?>
                    <p class="text-muted text-center py-3">No archived budget expense data yet.</p>
                <?php else: ?>
                <div class="table-responsive">
                <table class="table table-sm table-striped">
                    <thead><tr><th>Term</th><th>Academic Year</th><th>Entries</th><th>Total</th><th>Action</th></tr></thead>
                    <tbody>
                    <?php foreach ($arch_exp as $row): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['term']); ?></td>
                            <td><?php echo htmlspecialchars($row['academic_year']); ?></td>
                            <td><span class="badge bg-danger"><?php echo number_format($row['cnt']); ?></span></td>
                            <td><strong><?php echo format_currency($row['total']); ?></strong></td>
                            <td><a href="export_archive.php?type=budget_expense&term=<?php echo urlencode($row['term']); ?>&year=<?php echo urlencode($row['academic_year']); ?>" class="btn btn-sm btn-outline-success"><i class="fas fa-download"></i> Export CSV</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

</div><!-- /container-fluid -->
</div><!-- /main-content -->

<!-- Confirm modal -->
<div class="modal fade" id="confirmModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content border-danger">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title"><i class="fas fa-exclamation-triangle me-2"></i>Final Confirmation</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>You are about to <strong>archive and clear</strong> financial data for the selected term.</p>
                <p class="text-success"><i class="fas fa-check-circle me-1"></i> All data will be archived and accessible under <strong>Archived Financial Data</strong>.</p>
                <p class="text-danger"><i class="fas fa-times-circle me-1"></i> <strong>Fee Payments:</strong> ALL payment records will be removed (not just the selected term) so you start completely fresh.</p>
                <p class="text-danger"><i class="fas fa-times-circle me-1"></i> <strong>Budget &amp; Fee Structure:</strong> Only records for the selected term/year will be removed.</p>
                <p class="fw-bold">Are you absolutely sure?</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" onclick="document.getElementById('resetForm').submit()">
                    <i class="fas fa-rotate-left me-1"></i> Yes, Archive & Reset
                </button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/mobile.js"></script>
<script>
function confirmReset() {
    const pin   = document.querySelector('[name="security_pin"]').value;
    const check = document.getElementById('confirmCheck').checked;
    const term  = document.querySelector('[name="reset_term"]').value;
    const year  = document.querySelector('[name="reset_year"]').value;
    const boxes = document.querySelectorAll('[name="reset_scope[]"]:checked');

    if (!pin)        { alert('Please enter your security PIN.'); return; }
    if (!check)      { alert('Please tick the confirmation checkbox.'); return; }
    if (!term)       { alert('Please select the term.'); return; }
    if (!year)       { alert('Please enter the academic year.'); return; }
    if (!boxes.length){ alert('Please select at least one data type to reset.'); return; }

    new bootstrap.Modal(document.getElementById('confirmModal')).show();
}
</script>
</body>
</html>

