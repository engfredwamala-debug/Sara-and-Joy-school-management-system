<?php
require_once 'config.php';
check_role('director');

$database = new Database();
$db = $database->connect();

// â”€â”€ JSON endpoint for print_academic (called by JS fetch) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
if (isset($_GET['print_academic'])) {
    $term   = sanitize_input($_GET['term'] ?? '');
    $year   = sanitize_input($_GET['year'] ?? '');
    $branch = sanitize_input($_GET['branch'] ?? '');
    $where  = 'term = :t AND academic_year = :y';
    $params = [':t' => $term, ':y' => $year];
    if ($branch !== '') { $where .= ' AND branch_name = :bn'; $params[':bn'] = $branch; }
    $stmt = $db->prepare("SELECT * FROM archive_academic_records WHERE $where ORDER BY branch_name, class, student_name, subject");
    $stmt->execute($params);
    header('Content-Type: application/json');
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit;
}

// â”€â”€ Ensure archive tables exist â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$db->exec("CREATE TABLE IF NOT EXISTS archive_enrollments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    admission_number VARCHAR(20) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    branch_id INT NOT NULL,
    class VARCHAR(50),
    student_type ENUM('day','boarding') DEFAULT 'day',
    term VARCHAR(20) NOT NULL,
    academic_year VARCHAR(20) NOT NULL,
    archived_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    archived_by INT NOT NULL
)");

$db->exec("CREATE TABLE IF NOT EXISTS archive_academic_records (
    id INT AUTO_INCREMENT PRIMARY KEY,
    original_id INT NOT NULL,
    student_id INT NOT NULL,
    student_name VARCHAR(100),
    admission_number VARCHAR(20),
    branch_id INT,
    branch_name VARCHAR(100),
    class VARCHAR(50),
    teacher_id INT,
    teacher_name VARCHAR(100),
    subject VARCHAR(100) NOT NULL,
    term VARCHAR(20) NOT NULL,
    academic_year VARCHAR(20) NOT NULL,
    assessment_type VARCHAR(50),
    score DECIMAL(5,2),
    max_score DECIMAL(5,2),
    grade VARCHAR(5),
    remarks TEXT,
    archived_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    archived_by INT NOT NULL
)");

$message = '';
$error   = '';

// â”€â”€ PIN bootstrap â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$db->exec("CREATE TABLE IF NOT EXISTS system_settings (
    setting_key VARCHAR(100) PRIMARY KEY, setting_value TEXT NOT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");
$db->exec("INSERT IGNORE INTO system_settings (setting_key, setting_value)
           VALUES ('term_reset_pin', '" . password_hash('1234', PASSWORD_DEFAULT) . "')");

// â”€â”€ Handle enrollment reset â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'enrollment_reset') {
    $pin          = $_POST['security_pin'] ?? '';
    $archive_term = sanitize_input($_POST['archive_term'] ?? '');
    $archive_year = sanitize_input($_POST['archive_year'] ?? '');
    $filter_branch= $_POST['filter_branch'] ?? '';
    $reset_academic = isset($_POST['reset_academic']); // checkbox

    $row = $db->query("SELECT setting_value FROM system_settings WHERE setting_key='term_reset_pin'")->fetch(PDO::FETCH_ASSOC);

    if (!password_verify($pin, $row['setting_value'])) {
        $error = 'Incorrect security PIN. Reset aborted.';
    } elseif (empty($archive_term) || empty($archive_year)) {
        $error = 'Please specify the term and academic year for archiving.';
    } else {
        try {
            $db->beginTransaction();

            // â”€â”€ Build student filter â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
            $where  = 'is_active = 1';
            $params = [];
            if ($filter_branch) { $where .= ' AND branch_id = :bid'; $params[':bid'] = $filter_branch; }

            // â”€â”€ Archive enrollment snapshot â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
            $students_stmt = $db->prepare("SELECT id,admission_number,full_name,branch_id,class,student_type FROM students WHERE $where");
            $students_stmt->execute($params);
            $students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);

            $ins = $db->prepare("INSERT INTO archive_enrollments
                (student_id,admission_number,full_name,branch_id,class,student_type,term,academic_year,archived_by)
                VALUES(:sid,:an,:fn,:bid,:cl,:st,:t,:y,:by)");
            foreach ($students as $s) {
                $ins->execute([':sid'=>$s['id'],':an'=>$s['admission_number'],':fn'=>$s['full_name'],
                               ':bid'=>$s['branch_id'],':cl'=>$s['class'],':st'=>$s['student_type'],
                               ':t'=>$archive_term,':y'=>$archive_year,':by'=>$_SESSION['user_id']]);
            }

            // â”€â”€ Archive + clear ALL academic records (no term filter) â”€â”€â”€â”€â”€â”€â”€â”€
            $archived_academic = 0;
            if ($reset_academic) {
                if ($filter_branch) {
                    // Archive all records belonging to students in the selected branch
                    $arch_academic_stmt = $db->prepare("
                        INSERT INTO archive_academic_records
                            (original_id, student_id, student_name, admission_number, branch_id, branch_name,
                             class, teacher_id, teacher_name, subject, term, academic_year,
                             assessment_type, score, max_score, grade, remarks, archived_by)
                        SELECT ar.id, ar.student_id,
                               s.full_name, s.admission_number, s.branch_id, b.name,
                               s.class, ar.teacher_id, u.full_name,
                               ar.subject, ar.term, ar.academic_year,
                               ar.assessment_type, ar.score, ar.max_score, ar.grade, ar.remarks, :by
                        FROM academic_records ar
                        INNER JOIN students s ON ar.student_id = s.id
                        INNER JOIN branches b ON s.branch_id = b.id
                        LEFT  JOIN users   u ON ar.teacher_id = u.id
                        WHERE s.branch_id = :bid");
                    $arch_academic_stmt->execute([':by' => $_SESSION['user_id'], ':bid' => $filter_branch]);

                    $del_stmt = $db->prepare("DELETE ar FROM academic_records ar
                        INNER JOIN students s ON ar.student_id = s.id
                        WHERE s.branch_id = :bid");
                    $del_stmt->execute([':bid' => $filter_branch]);
                } else {
                    // No branch filter â€” archive and clear EVERYTHING
                    $arch_academic_stmt = $db->prepare("
                        INSERT INTO archive_academic_records
                            (original_id, student_id, student_name, admission_number, branch_id, branch_name,
                             class, teacher_id, teacher_name, subject, term, academic_year,
                             assessment_type, score, max_score, grade, remarks, archived_by)
                        SELECT ar.id, ar.student_id,
                               s.full_name, s.admission_number, s.branch_id, b.name,
                               s.class, ar.teacher_id, u.full_name,
                               ar.subject, ar.term, ar.academic_year,
                               ar.assessment_type, ar.score, ar.max_score, ar.grade, ar.remarks, :by
                        FROM academic_records ar
                        INNER JOIN students s ON ar.student_id = s.id
                        INNER JOIN branches b ON s.branch_id = b.id
                        LEFT  JOIN users   u ON ar.teacher_id = u.id");
                    $arch_academic_stmt->execute([':by' => $_SESSION['user_id']]);

                    $del_stmt = $db->prepare("DELETE FROM academic_records");
                    $del_stmt->execute();
                }
                $archived_academic = $del_stmt->rowCount();
            }

            // â”€â”€ Deactivate students â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
            $upd = $db->prepare("UPDATE students SET is_active = 0 WHERE $where");
            $upd->execute($params);
            $deactivated = $upd->rowCount();

            $db->commit();

            $msg_parts = ["$deactivated students deactivated and enrollment archived under \"$archive_term / $archive_year\""];
            if ($reset_academic) $msg_parts[] = "$archived_academic academic records archived and cleared from live system";
            $message = implode('. ', $msg_parts) . '. Re-enroll students when the new term begins.';

        } catch (Exception $e) {
            $db->rollBack();
            $error = 'Reset failed: ' . $e->getMessage();
        }
    }
}

// â”€â”€ Handle re-activate single student â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reactivate') {
    $sid = (int)$_POST['student_id'];
    $db->prepare("UPDATE students SET is_active=1 WHERE id=:id")->execute([':id'=>$sid]);
    $message = 'Student re-enrolled (activated) successfully.';
}

// â”€â”€ Handle bulk re-enroll from archive â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bulk_reenroll') {
    $ids = $_POST['student_ids'] ?? [];
    if (!empty($ids)) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $db->prepare("UPDATE students SET is_active=1 WHERE id IN ($placeholders)")->execute($ids);
        $message = count($ids) . ' students re-enrolled successfully.';
    }
}

// â”€â”€ Load data â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
$branches_stmt = $db->prepare("SELECT * FROM branches ORDER BY name");
$branches_stmt->execute();
$branches = $branches_stmt->fetchAll(PDO::FETCH_ASSOC);

// Current active students
$active_filter = $_GET['branch_filter'] ?? '';
$active_where  = 'is_active = 1';
$active_params = [];
if ($active_filter) { $active_where .= ' AND s.branch_id = :bid'; $active_params[':bid'] = $active_filter; }
$active_stmt = $db->prepare("SELECT s.*,b.name as branch_name FROM students s JOIN branches b ON s.branch_id=b.id WHERE $active_where ORDER BY b.name,s.class,s.full_name");
$active_stmt->execute($active_params);
$active_students = $active_stmt->fetchAll(PDO::FETCH_ASSOC);

// Inactive students
$inactive_stmt = $db->prepare("SELECT s.*,b.name as branch_name FROM students s JOIN branches b ON s.branch_id=b.id WHERE s.is_active=0 ORDER BY b.name,s.class,s.full_name");
$inactive_stmt->execute();
$inactive_students = $inactive_stmt->fetchAll(PDO::FETCH_ASSOC);

// Enrollment archives grouped by term/year
$archive_stmt = $db->prepare("SELECT ae.*,b.name as branch_name FROM archive_enrollments ae JOIN branches b ON ae.branch_id=b.id ORDER BY ae.archived_at DESC, ae.academic_year DESC, ae.term");
$archive_stmt->execute();
$archives = $archive_stmt->fetchAll(PDO::FETCH_ASSOC);
$arch_grouped = [];
foreach ($archives as $a) {
    $key = $a['term'] . ' | ' . $a['academic_year'];
    $arch_grouped[$key][] = $a;
}

// Academic archives grouped by term/year
$acad_arch_stmt = $db->prepare("SELECT term, academic_year, branch_name, COUNT(*) as cnt,
    SUM(score) as total_score, COUNT(DISTINCT student_id) as student_count
    FROM archive_academic_records
    GROUP BY term, academic_year, branch_name
    ORDER BY academic_year DESC, term, branch_name");
$acad_arch_stmt->execute();
$acad_arch_summary = $acad_arch_stmt->fetchAll(PDO::FETCH_ASSOC);
$acad_arch_grouped = [];
foreach ($acad_arch_summary as $r) {
    $key = $r['term'] . ' | ' . $r['academic_year'];
    $acad_arch_grouped[$key][] = $r;
}

// Live academic record counts
$live_acad_count = (int)$db->query("SELECT COUNT(*) FROM academic_records")->fetchColumn();
$live_acad_terms = $db->query("SELECT term, academic_year, COUNT(*) as cnt FROM academic_records GROUP BY term, academic_year ORDER BY academic_year DESC, term")->fetchAll(PDO::FETCH_ASSOC);

$current_term = get_current_term();
$current_year = get_current_academic_year();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enrollment Reset - <?php echo APP_NAME; ?></title>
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
        .archive-header{background:linear-gradient(135deg,#6f42c1,#4e2d8a);color:#fff;padding:10px 16px;border-radius:6px;margin-bottom:8px}
        .student-search{position:sticky;top:76px;z-index:10;background:#fff;padding:10px 0;}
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
        <a class="nav-link active" href="dashboard_director.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
        <a class="nav-link" href="users.php"><i class="fas fa-users"></i> Users</a>
        <a class="nav-link" href="branches.php"><i class="fas fa-building"></i> Branches</a>
        <a class="nav-link" href="students_director.php"><i class="fas fa-graduation-cap"></i> Students</a>
        <a class="nav-link" href="finances_director.php"><i class="fas fa-money-bill-wave"></i> Finances</a>
        <a class="nav-link" href="payments.php"><i class="fas fa-receipt"></i> Payments</a>
        <a class="nav-link" href="budget.php"><i class="fas fa-chart-pie"></i> Budget</a>
        <a class="nav-link" href="academic_director.php"><i class="fas fa-chart-line"></i> Academic</a>
        <a class="nav-link" href="term_reset.php"><i class="fas fa-rotate-left"></i> Term Reset (Step 1)</a>
        <a class="nav-link active" href="enrollment_reset.php"><i class="fas fa-users-slash"></i> Enrollment Reset (Step 2)</a>
        <div class="mt-auto">
            <a class="nav-link text-danger" href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
        </div>
    </div>
</nav>

<nav class="navbar navbar-expand-lg navbar-dark navbar-custom">
    <div class="container-fluid">
        <button class="btn btn-outline-light d-lg-none me-2 mobile-menu-btn" type="button" onclick="toggleMobileSidebar()" aria-label="Open navigation"><i class="fas fa-bars"></i></button>
        <span class="navbar-brand mb-0 h1">
            <a href="dashboard_director.php" class="text-white text-decoration-none me-2"><i class="fas fa-arrow-left"></i></a>
            <i class="fas fa-users-slash me-2"></i> Student Enrollment Reset
        </span>
        <span class="navbar-text text-white"><i class="fas fa-user"></i> <?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
    </div>
</nav>

<div class="main-content">
<div class="container-fluid">

<?php if ($message): ?>
    <div class="alert alert-success alert-dismissible fade show"><i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($message); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show"><i class="fas fa-exclamation-triangle me-2"></i><?php echo htmlspecialchars($error); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>

<div class="alert alert-info d-flex align-items-start mb-4">
    <i class="fas fa-info-circle fa-2x me-3 mt-1 text-info"></i>
    <div>
        <strong>How enrollment reset works:</strong>
        Select what to archive and clear for the ending term. All data is permanently stored in archives â€”
        nothing is deleted â€” and can be viewed and printed below.
        Students are set to inactive and must be re-enrolled when the new term begins.
    </div>
</div>

<!-- Stats row -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card border-success text-center py-3">
            <div class="card-body">
                <i class="fas fa-user-check fa-2x text-success mb-2"></i>
                <h3 class="text-success mb-0"><?php echo count($active_students); ?></h3>
                <p class="text-muted mb-0 small">Active Students</p>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-warning text-center py-3">
            <div class="card-body">
                <i class="fas fa-user-slash fa-2x text-warning mb-2"></i>
                <h3 class="text-warning mb-0"><?php echo count($inactive_students); ?></h3>
                <p class="text-muted mb-0 small">Inactive (Awaiting Re-enrollment)</p>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-info text-center py-3">
            <div class="card-body">
                <i class="fas fa-graduation-cap fa-2x text-info mb-2"></i>
                <h3 class="text-info mb-0"><?php echo number_format($live_acad_count); ?></h3>
                <p class="text-muted mb-0 small">Live Academic Records</p>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card text-center py-3" style="border-color:#6f42c1">
            <div class="card-body">
                <i class="fas fa-archive fa-2x mb-2" style="color:#6f42c1"></i>
                <h3 style="color:#6f42c1" class="mb-0"><?php echo count($archives); ?></h3>
                <p class="text-muted mb-0 small">Archived Enrollment Records</p>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Reset form -->
    <div class="col-lg-5">
        <div class="danger-zone mb-3">
            <h5 class="text-danger mb-3"><i class="fas fa-users-slash me-2"></i>Reset All Enrollments</h5>
            <form method="POST" id="enrollForm">
                <input type="hidden" name="action" value="enrollment_reset">

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label fw-bold">Archive as Term <span class="text-danger">*</span></label>
                        <select class="form-select" name="archive_term" required>
                            <option value="">Select Term</option>
                            <option value="First Term" <?php echo $current_term==='First Term'?'selected':'';?>>First Term</option>
                            <option value="Second Term" <?php echo $current_term==='Second Term'?'selected':'';?>>Second Term</option>
                            <option value="Third Term" <?php echo $current_term==='Third Term'?'selected':'';?>>Third Term</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-bold">Academic Year <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="archive_year" value="<?php echo htmlspecialchars($current_year); ?>" required>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold">Branch (optional)</label>
                    <select class="form-select" name="filter_branch">
                        <option value="">All Branches</option>
                        <?php foreach ($branches as $b): ?>
                            <option value="<?php echo $b['id']; ?>"><?php echo htmlspecialchars($b['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Leave blank to reset all branches.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold"><i class="fas fa-lock me-1 text-danger"></i> Security PIN <span class="text-danger">*</span></label>
                    <input type="password" class="form-control" name="security_pin" maxlength="20" placeholder="Enter security PIN" required>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold">Also Reset</label>
                    <div class="form-check border rounded p-3">
                        <input class="form-check-input" type="checkbox" name="reset_academic" id="chk_academic" checked>
                        <label class="form-check-label fw-semibold" for="chk_academic">
                            <i class="fas fa-graduation-cap text-info me-1"></i> Academic Records
                            <br><small class="text-muted fw-normal">
                                Archive &amp; clear all academic records for the selected term
                                <?php if ($live_acad_count > 0): ?>
                                    <span class="badge bg-info text-dark"><?php echo number_format($live_acad_count); ?> live records</span>
                                <?php endif; ?>
                            </small>
                        </label>
                    </div>
                </div>

                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="enrollConfirm" required>
                    <label class="form-check-label text-danger fw-semibold" for="enrollConfirm">
                        I understand this will deactivate all students and archive selected records. Nothing is permanently deleted.
                    </label>
                </div>

                <button type="button" class="btn btn-danger w-100" onclick="confirmEnrollReset()">
                    <i class="fas fa-users-slash me-2"></i> Archive & Reset Enrollments
                </button>
            </form>
        </div>

        <!-- Quick re-enroll: inactive students -->
        <?php if (!empty($inactive_students)): ?>
        <div class="card border-warning">
            <div class="card-header bg-warning text-dark d-flex justify-content-between">
                <h6 class="mb-0"><i class="fas fa-user-plus me-1"></i> Re-Enroll Inactive Students</h6>
                <span class="badge bg-dark"><?php echo count($inactive_students); ?></span>
            </div>
            <div class="card-body p-0">
                <form method="POST" id="bulkForm">
                    <input type="hidden" name="action" value="bulk_reenroll">
                    <div style="max-height:350px;overflow-y:auto">
                    <table class="table table-sm table-hover mb-0">
                        <thead class="table-light sticky-top">
                            <tr>
                                <th><input type="checkbox" id="checkAll" onclick="toggleAll()"></th>
                                <th>Name</th><th>Class</th><th>Branch</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($inactive_students as $s): ?>
                            <tr>
                                <td><input type="checkbox" name="student_ids[]" value="<?php echo $s['id']; ?>" class="stCheck"></td>
                                <td><?php echo htmlspecialchars($s['full_name']); ?></td>
                                <td><span class="badge bg-secondary"><?php echo htmlspecialchars($s['class']); ?></span></td>
                                <td><small><?php echo htmlspecialchars($s['branch_name']); ?></small></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                    <div class="p-2">
                        <button type="submit" class="btn btn-sm btn-success w-100">
                            <i class="fas fa-user-check me-1"></i> Re-Enroll Selected
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Archive records -->
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header" style="background:linear-gradient(135deg,#6f42c1,#4e2d8a);color:#fff">
                <h5 class="mb-0"><i class="fas fa-archive me-2"></i> Term Archives</h5>
            </div>
            <div class="card-body">
                <ul class="nav nav-tabs mb-3" id="archTabs">
                    <li class="nav-item">
                        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab_enroll" type="button">
                            <i class="fas fa-users me-1"></i>Enrollments
                            <span class="badge bg-secondary ms-1"><?php echo count($arch_grouped); ?></span>
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab_academic" type="button">
                            <i class="fas fa-graduation-cap me-1"></i>Academic Records
                            <span class="badge bg-info text-dark ms-1"><?php echo count($acad_arch_grouped); ?></span>
                        </button>
                    </li>
                </ul>

                <div class="tab-content">
                    <!-- Enrollment archives -->
                    <div class="tab-pane fade show active" id="tab_enroll">
                        <?php if (empty($arch_grouped)): ?>
                            <p class="text-muted text-center py-4"><i class="fas fa-inbox fa-3x d-block mb-2 opacity-50"></i>No enrollment archives yet.</p>
                        <?php else: ?>
                        <div class="accordion" id="archAcc">
                            <?php $i=0; foreach ($arch_grouped as $period => $students): $i++; ?>
                            <div class="accordion-item">
                                <h2 class="accordion-header">
                                    <button class="accordion-button <?php echo $i>1?'collapsed':'';?>" type="button" data-bs-toggle="collapse" data-bs-target="#arch<?php echo $i;?>">
                                        <i class="fas fa-calendar-alt me-2" style="color:#6f42c1"></i>
                                        <?php echo htmlspecialchars($period); ?>
                                        <span class="badge bg-secondary ms-2"><?php echo count($students); ?> students</span>
                                    </button>
                                </h2>
                                <div id="arch<?php echo $i;?>" class="accordion-collapse collapse <?php echo $i===1?'show':'';?>">
                                    <div class="accordion-body p-0">
                                        <div class="d-flex gap-2 p-2 bg-light border-bottom">
                                            <button class="btn btn-sm btn-outline-dark" onclick="printEnrollArchive(<?php echo htmlspecialchars(json_encode($students)); ?>, <?php echo htmlspecialchars(json_encode($period)); ?>)">
                                                <i class="fas fa-print me-1"></i> Print
                                            </button>
                                            <a href="export_archive.php?type=students&term=<?php echo urlencode($students[0]['term']); ?>&year=<?php echo urlencode($students[0]['academic_year']); ?>" class="btn btn-sm btn-outline-success">
                                                <i class="fas fa-download me-1"></i> Export CSV
                                            </a>
                                        </div>
                                        <div style="max-height:300px;overflow-y:auto">
                                        <table class="table table-sm table-striped mb-0">
                                            <thead class="table-dark sticky-top">
                                                <tr><th>Adm#</th><th>Name</th><th>Class</th><th>Branch</th><th>Type</th><th>Action</th></tr>
                                            </thead>
                                            <tbody>
                                            <?php foreach ($students as $s): ?>
                                                <tr>
                                                    <td><small><?php echo htmlspecialchars($s['admission_number']); ?></small></td>
                                                    <td><?php echo htmlspecialchars($s['full_name']); ?></td>
                                                    <td><span class="badge bg-secondary"><?php echo htmlspecialchars($s['class']); ?></span></td>
                                                    <td><small><?php echo htmlspecialchars($s['branch_name']); ?></small></td>
                                                    <td><span class="badge bg-<?php echo $s['student_type']==='boarding'?'info':'secondary';?>"><?php echo ucfirst($s['student_type']); ?></span></td>
                                                    <td>
                                                        <form method="POST" class="d-inline">
                                                            <input type="hidden" name="action" value="reactivate">
                                                            <input type="hidden" name="student_id" value="<?php echo $s['student_id']; ?>">
                                                            <button class="btn btn-xs btn-outline-success py-0 px-1" style="font-size:.75rem" title="Re-enroll">
                                                                <i class="fas fa-user-plus"></i>
                                                            </button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Academic record archives -->
                    <div class="tab-pane fade" id="tab_academic">
                        <?php if (empty($acad_arch_grouped)): ?>
                            <p class="text-muted text-center py-4"><i class="fas fa-book-open fa-3x d-block mb-2 opacity-50"></i>No academic record archives yet.</p>
                        <?php else: ?>
                        <div class="accordion" id="acadArchAcc">
                            <?php $j=0; foreach ($acad_arch_grouped as $period => $branch_rows): $j++; ?>
                            <div class="accordion-item">
                                <h2 class="accordion-header">
                                    <button class="accordion-button <?php echo $j>1?'collapsed':'';?>" type="button" data-bs-toggle="collapse" data-bs-target="#acadArch<?php echo $j;?>">
                                        <i class="fas fa-graduation-cap me-2 text-info"></i>
                                        <?php echo htmlspecialchars($period); ?>
                                        <span class="badge bg-info text-dark ms-2"><?php echo array_sum(array_column($branch_rows,'cnt')); ?> records</span>
                                        <span class="badge bg-secondary ms-1"><?php echo array_sum(array_column($branch_rows,'student_count')); ?> students</span>
                                    </button>
                                </h2>
                                <div id="acadArch<?php echo $j;?>" class="accordion-collapse collapse <?php echo $j===1?'show':'';?>">
                                    <div class="accordion-body p-0">
                                        <?php
                                            $term_val = $branch_rows[0]['term'];
                                            $year_val = $branch_rows[0]['academic_year'];
                                        ?>
                                        <div class="d-flex gap-2 p-2 bg-light border-bottom flex-wrap">
                                            <button class="btn btn-sm btn-outline-dark" onclick="printAcademicArchive('<?php echo htmlspecialchars($term_val); ?>', '<?php echo htmlspecialchars($year_val); ?>', '')">
                                                <i class="fas fa-print me-1"></i> Print All
                                            </button>
                                            <?php foreach ($branch_rows as $br): ?>
                                            <button class="btn btn-sm btn-outline-primary" onclick="printAcademicArchive('<?php echo htmlspecialchars($term_val); ?>', '<?php echo htmlspecialchars($year_val); ?>', '<?php echo htmlspecialchars($br['branch_name']); ?>')">
                                                <i class="fas fa-print me-1"></i> <?php echo htmlspecialchars($br['branch_name']); ?>
                                            </button>
                                            <?php endforeach; ?>
                                        </div>
                                        <table class="table table-sm mb-0">
                                            <thead class="table-dark">
                                                <tr><th>Branch</th><th class="text-center">Students</th><th class="text-center">Records</th></tr>
                                            </thead>
                                            <tbody>
                                            <?php foreach ($branch_rows as $br): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($br['branch_name']); ?></td>
                                                    <td class="text-center"><span class="badge bg-primary"><?php echo $br['student_count']; ?></span></td>
                                                    <td class="text-center"><span class="badge bg-info text-dark"><?php echo number_format($br['cnt']); ?></span></td>
                                                </tr>
                                            <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

</div><!-- /container-fluid -->
</div><!-- /main-content -->

<!-- Confirm modal -->
<div class="modal fade" id="enrollConfirmModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content border-danger">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title"><i class="fas fa-users-slash me-2"></i>Confirm Enrollment Reset</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>This will <strong>archive and deactivate</strong> all currently active students.</p>
                <p class="text-success"><i class="fas fa-check-circle me-1"></i> Enrollment snapshot archived â€” all student records are preserved.</p>
                <p class="text-success"><i class="fas fa-check-circle me-1"></i> If "Academic Records" is ticked, all term academic data is archived and viewable/printable below.</p>
                <p class="text-danger"><i class="fas fa-times-circle me-1"></i> Academic records for the selected term are removed from the live system (safely stored in archive).</p>
                <p class="text-warning"><i class="fas fa-exclamation-circle me-1"></i> Students will be inactive until you re-enroll them for the new term.</p>
                <p class="fw-bold">Proceed?</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" onclick="document.getElementById('enrollForm').submit()">
                    <i class="fas fa-users-slash me-1"></i> Yes, Reset Enrollments
                </button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/mobile.js"></script>
<script>
function confirmEnrollReset() {
    if (!document.getElementById('enrollConfirm').checked) { alert('Please tick the confirmation checkbox.'); return; }
    if (!document.querySelector('[name="security_pin"]').value) { alert('Please enter your security PIN.'); return; }
    new bootstrap.Modal(document.getElementById('enrollConfirmModal')).show();
}
function toggleAll() {
    const checked = document.getElementById('checkAll').checked;
    document.querySelectorAll('.stCheck').forEach(c => c.checked = checked);
}

// â”€â”€ Print enrollment archive â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function printEnrollArchive(students, period) {
    function esc(v) { const d=document.createElement('div');d.textContent=v==null?'':String(v);return d.innerHTML; }
    const rows = students.map((s,i) => `<tr>
        <td>${i+1}</td><td>${esc(s.admission_number)}</td><td>${esc(s.full_name)}</td>
        <td>${esc(s.class)}</td><td>${esc(s.branch_name)}</td><td>${esc(s.student_type)}</td>
    </tr>`).join('');
    const html = `<!DOCTYPE html><html><head><meta charset="UTF-8">
    <title>Enrollment Archive â€” ${esc(period)}</title>
    <style>body{font-family:Arial,sans-serif;margin:20px;font-size:12px}
    h2{margin:0 0 4px}p{margin:2px 0;color:#555}
    table{width:100%;border-collapse:collapse;margin-top:14px}
    th,td{border:1px solid #ccc;padding:5px 8px;text-align:left}th{background:#2c3e50;color:#fff}
    tr:nth-child(even){background:#f9f9f9}@media print{body{margin:8mm}}</style></head><body>
    <h2><?php echo APP_NAME; ?></h2>
    <p><strong>Enrollment Archive â€” ${esc(period)}</strong></p>
    <p>Total students: ${students.length} &nbsp;|&nbsp; Printed: <?php echo date('M d, Y'); ?></p>
    <table><thead><tr><th>#</th><th>Adm#</th><th>Full Name</th><th>Class</th><th>Branch</th><th>Type</th></tr></thead>
    <tbody>${rows}</tbody></table>
    <script>window.onload=function(){window.print();window.onafterprint=function(){window.close();};};<\/script>
    </body></html>`;
    const w=window.open('','_blank','width=1000,height=700');
    if(!w){alert('Allow pop-ups to print.');return;}
    w.document.open();w.document.write(html);w.document.close();w.focus();
}

// â”€â”€ Print academic archive (AJAX-fetched) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function printAcademicArchive(term, year, branch) {
    // Fetch records via GET from this same page with a special action
    const params = new URLSearchParams({print_academic:'1', term, year, branch});
    fetch('<?php echo $_SERVER['PHP_SELF']; ?>?' + params.toString())
        .then(r => r.json())
        .then(data => {
            function esc(v){const d=document.createElement('div');d.textContent=v==null?'':String(v);return d.innerHTML;}
            const rows = data.map((r,i)=>`<tr>
                <td>${i+1}</td><td>${esc(r.admission_number)}</td><td>${esc(r.student_name)}</td>
                <td>${esc(r.class)}</td><td>${esc(r.branch_name)}</td><td>${esc(r.subject)}</td>
                <td>${esc(r.assessment_type)}</td><td style="text-align:right">${esc(r.score)}</td>
                <td style="text-align:right">${esc(r.max_score)}</td><td>${esc(r.grade)}</td>
                <td>${esc(r.remarks)}</td>
            </tr>`).join('');
            const title = `Academic Archive â€” ${esc(term)} ${esc(year)}${branch?' â€” '+esc(branch):''}`;
            const html = `<!DOCTYPE html><html><head><meta charset="UTF-8">
            <title>${title}</title>
            <style>body{font-family:Arial,sans-serif;margin:20px;font-size:11px}
            h2{margin:0 0 4px}p{margin:2px 0;color:#555}
            table{width:100%;border-collapse:collapse;margin-top:14px}
            th,td{border:1px solid #ccc;padding:4px 6px;text-align:left}th{background:#2c3e50;color:#fff}
            tr:nth-child(even){background:#f9f9f9}@media print{body{margin:8mm}}</style></head><body>
            <h2><?php echo APP_NAME; ?></h2>
            <p><strong>${title}</strong></p>
            <p>Total records: ${data.length} &nbsp;|&nbsp; Printed: <?php echo date('M d, Y'); ?></p>
            <table><thead><tr>
                <th>#</th><th>Adm#</th><th>Student</th><th>Class</th><th>Branch</th>
                <th>Subject</th><th>Type</th><th>Score</th><th>Max</th><th>Grade</th><th>Remarks</th>
            </tr></thead><tbody>${rows}</tbody></table>
            <script>window.onload=function(){window.print();window.onafterprint=function(){window.close();};};<\/script>
            </body></html>`;
            const w=window.open('','_blank','width=1200,height=800');
            if(!w){alert('Allow pop-ups to print.');return;}
            w.document.open();w.document.write(html);w.document.close();w.focus();
        })
        .catch(()=>alert('Failed to load academic records for printing.'));
}
</script>
</body>
</html>

