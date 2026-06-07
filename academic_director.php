<?php
require_once 'config.php';

// Check if user is Director
check_role('director');

$database = new Database();
$db = $database->connect();

$message = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_record':
                $student_id = $_POST['student_id'];
                $subject = sanitize_input($_POST['subject']);
                $term = sanitize_input($_POST['term']);
                $academic_year = sanitize_input($_POST['academic_year']);
                $assessment_type = sanitize_input($_POST['assessment_type']);
                $score = $_POST['score'];
                $max_score = $_POST['max_score'];
                $remarks = sanitize_input($_POST['remarks']);
                $teacher_id = $_POST['teacher_id'];
                
                if (empty($student_id) || empty($subject) || empty($term) || empty($assessment_type) || empty($score) || empty($max_score) || empty($teacher_id)) {
                    $error = 'All required fields must be filled.';
                } elseif (!is_numeric($score) || !is_numeric($max_score) || $score < 0 || $max_score <= 0) {
                    $error = 'Score and max score must be valid numbers with max score > 0.';
                } elseif ($score > $max_score) {
                    $error = 'Score cannot be greater than max score.';
                } else {
                    try {
                        // Calculate grade
                        $percentage = ($score / $max_score) * 100;
                        $grade = calculate_grade($percentage);
                        
                        $query = "INSERT INTO academic_records (student_id, teacher_id, subject, term, academic_year, 
                                 assessment_type, score, max_score, grade, remarks) 
                                 VALUES (:student_id, :teacher_id, :subject, :term, :academic_year, 
                                 :assessment_type, :score, :max_score, :grade, :remarks)";
                        $stmt = $db->prepare($query);
                        $stmt->bindParam(':student_id', $student_id);
                        $stmt->bindParam(':teacher_id', $teacher_id);
                        $stmt->bindParam(':subject', $subject);
                        $stmt->bindParam(':term', $term);
                        $stmt->bindParam(':academic_year', $academic_year);
                        $stmt->bindParam(':assessment_type', $assessment_type);
                        $stmt->bindParam(':score', $score);
                        $stmt->bindParam(':max_score', $max_score);
                        $stmt->bindParam(':grade', $grade);
                        $stmt->bindParam(':remarks', $remarks);
                        $stmt->execute();
                        $message = 'Academic record added successfully!';
                    } catch(PDOException $e) {
                        $error = 'Error adding record: ' . $e->getMessage();
                    }
                }
                break;
        }
    }
}

// Helper function to calculate grade
function calculate_grade($percentage) {
    if ($percentage >= 90) return 'A+';
    if ($percentage >= 85) return 'A';
    if ($percentage >= 80) return 'B+';
    if ($percentage >= 75) return 'B';
    if ($percentage >= 70) return 'C+';
    if ($percentage >= 65) return 'C';
    if ($percentage >= 60) return 'D+';
    if ($percentage >= 55) return 'D';
    if ($percentage >= 50) return 'E';
    return 'F';
}

// Get all branches
$branches_query = "SELECT * FROM branches ORDER BY name";
$branches_stmt = $db->prepare($branches_query);
$branches_stmt->execute();
$branches = $branches_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all teachers
$teachers_query = "SELECT u.*, b.name as branch_name FROM users u 
                 LEFT JOIN branches b ON u.branch_id = b.id 
                 WHERE u.role = 'teacher' AND u.is_active = 1 
                 ORDER BY b.name, u.full_name";
$teachers_stmt = $db->prepare($teachers_query);
$teachers_stmt->execute();
$teachers = $teachers_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all students
$students_query = "SELECT s.*, b.name as branch_name FROM students s 
                 LEFT JOIN branches b ON s.branch_id = b.id 
                 WHERE s.is_active = 1 
                 ORDER BY s.full_name";
$students_stmt = $db->prepare($students_query);
$students_stmt->execute();
$students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);

// Build query for academic records
$where_clause = "";
$params = [];

$filter_branch = isset($_GET['branch_filter']) ? $_GET['branch_filter'] : '';
$filter_subject = isset($_GET['subject_filter']) ? $_GET['subject_filter'] : '';
$filter_term = isset($_GET['term_filter']) ? $_GET['term_filter'] : '';
$filter_year = isset($_GET['year_filter']) ? $_GET['year_filter'] : '';

if (!empty($filter_branch)) {
    $where_clause .= " WHERE s.branch_id = :branch_id";
    $params[':branch_id'] = $filter_branch;
}
if (!empty($filter_subject)) {
    $where_clause .= ($where_clause ? " AND" : " WHERE") . " ar.subject LIKE :subject";
    $params[':subject'] = '%' . $filter_subject . '%';
}
if (!empty($filter_term)) {
    $where_clause .= ($where_clause ? " AND" : " WHERE") . " ar.term = :term";
    $params[':term'] = $filter_term;
}
if (!empty($filter_year)) {
    $where_clause .= ($where_clause ? " AND" : " WHERE") . " ar.academic_year = :academic_year";
    $params[':academic_year'] = $filter_year;
}

// Get academic records
$query = "SELECT ar.*, s.admission_number, s.full_name as student_name, s.class, b.name as branch_name, 
          u.full_name as teacher_name FROM academic_records ar 
          LEFT JOIN students s ON ar.student_id = s.id 
          LEFT JOIN branches b ON s.branch_id = b.id 
          LEFT JOIN users u ON ar.teacher_id = u.id 
          $where_clause 
          ORDER BY ar.created_at DESC";
$stmt = $db->prepare($query);
foreach ($params as $param => $value) {
    $stmt->bindValue($param, $value);
}
$stmt->execute();
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get unique subjects for filter
$subjects_query = "SELECT DISTINCT ar.subject FROM academic_records ar 
                   LEFT JOIN students s ON ar.student_id = s.id 
                   LEFT JOIN branches b ON s.branch_id = b.id 
                   $where_clause 
                   ORDER BY ar.subject";
$subjects_stmt = $db->prepare($subjects_query);
foreach ($params as $param => $value) {
    $subjects_stmt->bindValue($param, $value);
}
$subjects_stmt->execute();
$subjects = $subjects_stmt->fetchAll(PDO::FETCH_COLUMN);

// Calculate statistics
$total_records = count($records);
$total_students = count(array_unique(array_column($records, 'student_id')));
$total_subjects = count($subjects);
$average_score = 0;
if (!empty($records)) {
    $total_score = array_sum(array_map(function($r) {
        return ($r['score'] / $r['max_score']) * 100;
    }, $records));
    $average_score = round($total_score / count($records), 1);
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
    <title>Academic Management - <?php echo APP_NAME; ?></title>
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
            <a class="nav-link active" href="academic_director.php">
                <i class="fas fa-chart-line"></i> Academic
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
            <span class="navbar-brand mb-0 h1">Academic Management</span>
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
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2>Academic Overview</h2>
                <div class="d-flex gap-2 flex-wrap">
                    <button class="btn btn-secondary" data-bs-toggle="modal" data-bs-target="#printReportModal_academic">
                        <i class="fas fa-file-alt"></i> Period Report
                    </button>
                    <a href="primary_report_card.php" class="btn btn-success">
                        <i class="fas fa-id-card"></i> Report Cards (Primary)
                    </a>
                    <a href="nursery_report_card.php" class="btn btn-warning">
                        <i class="fas fa-child"></i> Nursery / Kinder Report Cards
                    </a>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addRecordModal">
                        <i class="fas fa-plus"></i> Add Academic Record
                    </button>
                </div>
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

            <!-- Filters -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-3">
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
                        <div class="col-md-3">
                            <label for="subject_filter" class="form-label">Filter by Subject</label>
                            <select class="form-control" id="subject_filter" name="subject_filter" onchange="this.form.submit()">
                                <option value="">All Subjects</option>
                                <?php foreach ($subjects as $subject): ?>
                                    <option value="<?php echo $subject; ?>" <?php echo (isset($_GET['subject_filter']) && $_GET['subject_filter'] == $subject) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($subject); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="term_filter" class="form-label">Filter by Term</label>
                            <select class="form-control" id="term_filter" name="term_filter" onchange="this.form.submit()">
                                <option value="">All Terms</option>
                                <option value="First Term" <?php echo (isset($_GET['term_filter']) && $_GET['term_filter'] == 'First Term') ? 'selected' : ''; ?>>First Term</option>
                                <option value="Second Term" <?php echo (isset($_GET['term_filter']) && $_GET['term_filter'] == 'Second Term') ? 'selected' : ''; ?>>Second Term</option>
                                <option value="Third Term" <?php echo (isset($_GET['term_filter']) && $_GET['term_filter'] == 'Third Term') ? 'selected' : ''; ?>>Third Term</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="year_filter" class="form-label">Filter by Year</label>
                            <input type="text" class="form-control" id="year_filter" name="year_filter" 
                                   value="<?php echo htmlspecialchars($filter_year); ?>" 
                                   placeholder="e.g., 2023/2024" onchange="this.form.submit()">
                        </div>
                    </form>
                </div>
            </div>

            <!-- Academic Records Table -->
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">Academic Records Across All Branches</h5>
                    <input type="text" class="form-control form-control-sm" style="width:250px"
                           id="acad_live_search" placeholder="Search student, subject, class..."
                           oninput="filterAcadTable(this.value)">
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped" id="acad_records_table">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Student</th>
                                    <th>Admission No.</th>
                                    <th>Class</th>
                                    <th>Branch</th>
                                    <th>Subject</th>
                                    <th>Assessment Type</th>
                                    <th>Score</th>
                                    <th>Grade</th>
                                    <th>Teacher</th>
                                    <th>Term/Year</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($records as $record): ?>
                                    <tr>
                                        <td><?php echo date('M d, Y', strtotime($record['created_at'])); ?></td>
                                        <td><strong><?php echo htmlspecialchars($record['student_name']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($record['admission_number']); ?></td>
                                        <td><?php echo htmlspecialchars($record['class']); ?></td>
                                        <td><?php echo htmlspecialchars($record['branch_name']); ?></td>
                                        <td><?php echo htmlspecialchars($record['subject']); ?></td>
                                        <td>
                                            <span class="badge bg-info">
                                                <?php echo ucfirst($record['assessment_type']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <strong><?php echo $record['score']; ?>/<?php echo $record['max_score']; ?></strong>
                                            <br>
                                            <small class="text-muted">
                                                <?php echo round(($record['score'] / $record['max_score']) * 100, 1); ?>%
                                            </small>
                                        </td>
                                        <td>
                                            <?php
                                                $grade_class = '';
                                                if ($record['grade'] == 'A+' || $record['grade'] == 'A') {
                                                    $grade_class = 'success';
                                                } elseif ($record['grade'] == 'B+' || $record['grade'] == 'B') {
                                                    $grade_class = 'primary';
                                                } elseif ($record['grade'] == 'C+' || $record['grade'] == 'C') {
                                                    $grade_class = 'info';
                                                } elseif ($record['grade'] == 'D+' || $record['grade'] == 'D') {
                                                    $grade_class = 'warning';
                                                } else {
                                                    $grade_class = 'danger';
                                                }
                                            ?>
                                            <span class="badge bg-<?php echo $grade_class; ?>">
                                                <?php echo htmlspecialchars($record['grade']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($record['teacher_name']); ?></td>
                                        <td>
                                            <small>
                                                <?php echo htmlspecialchars($record['term']); ?><br>
                                                <?php echo htmlspecialchars($record['academic_year']); ?>
                                            </small>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- â”€â”€ Old Data Panel â”€â”€ -->
            <?php
            $panel_type = 'academic';
            include 'old_data_panel.php';
            ?>

        </div><!-- /container-fluid -->
    </div><!-- /main-content -->

    <!-- Add Record Modal -->
    <!-- â”€â”€ Add Academic Record Modal (Enhanced) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
    <div class="modal fade" id="addRecordModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-pen"></i> Add Academic Records</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">

                    <!-- Mode tabs -->
                    <ul class="nav nav-tabs mb-3" id="markEntryTabs">
                        <li class="nav-item">
                            <button class="nav-link active" id="tab-single-btn" onclick="switchMarkMode('single')">
                                <i class="fas fa-user"></i> Single Student
                            </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" id="tab-bulk-btn" onclick="switchMarkMode('bulk')">
                                <i class="fas fa-users"></i> Bulk Entry (Whole Class)
                            </button>
                        </li>
                    </ul>

                    <!-- â”€â”€ Shared context row (branch, class, subject, type, term, year, teacher) -->
                    <div class="card mb-3">
                        <div class="card-header py-2 bg-light"><strong>Step 1 â€” Set Context</strong></div>
                        <div class="card-body">
                            <div class="row g-2">
                                <div class="col-md-3">
                                    <label class="form-label">Branch *</label>
                                    <select class="form-control" id="ar_branch" onchange="arUpdateClasses()">
                                        <option value="">Select Branch</option>
                                        <?php foreach ($branches as $b): ?>
                                            <option value="<?php echo $b['id']; ?>"><?php echo htmlspecialchars($b['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Class *</label>
                                    <select class="form-control" id="ar_class" onchange="arUpdateSubjects(); arFilterStudents();">
                                        <option value="">Select Class</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Subject *</label>
                                    <select class="form-control" id="ar_subject">
                                        <option value="">Select Class First</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Assessment Type *</label>
                                    <select class="form-control" id="ar_assessment_type">
                                        <option value="">Select Type</option>
                                        <option value="test">Test</option>
                                        <option value="exam">Exam</option>
                                        <option value="assignment">Assignment</option>
                                        <option value="project">Project</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Term *</label>
                                    <select class="form-control" id="ar_term">
                                        <option value="First Term" <?php echo $current_term==='First Term'?'selected':''; ?>>First Term</option>
                                        <option value="Second Term" <?php echo $current_term==='Second Term'?'selected':''; ?>>Second Term</option>
                                        <option value="Third Term" <?php echo $current_term==='Third Term'?'selected':''; ?>>Third Term</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Academic Year *</label>
                                    <input type="text" class="form-control" id="ar_year" value="<?php echo htmlspecialchars($current_academic_year); ?>">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Max Score</label>
                                    <input type="number" class="form-control" id="ar_max_score" value="100" min="1" step="1">
                                    <small class="text-muted">Default 100</small>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Teacher *</label>
                                    <select class="form-control" id="ar_teacher">
                                        <option value="">Select Teacher</option>
                                        <?php foreach ($teachers as $t): ?>
                                            <option value="<?php echo $t['id']; ?>"><?php echo htmlspecialchars($t['full_name'].' ('.$t['branch_name'].')'); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- â”€â”€ SINGLE MODE â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
                    <div id="mode_single">
                        <div class="card">
                            <div class="card-header py-2 bg-light"><strong>Step 2 â€” Find Student &amp; Enter Score</strong></div>
                            <div class="card-body">
                                <div class="row g-2 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Search Student</label>
                                        <input type="text" class="form-control" id="ar_search" placeholder="Type name or admission number..." oninput="arFilterStudents()">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Student *</label>
                                        <select class="form-control" id="ar_student_id">
                                            <option value="">Select Branch &amp; Class first</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="row g-2">
                                    <div class="col-md-4">
                                        <label class="form-label">Score *</label>
                                        <input type="number" class="form-control" id="ar_score" min="0" step="1" placeholder="0â€“100" oninput="arPreviewScore()">
                                    </div>
                                    <div class="col-md-8">
                                        <label class="form-label">Remarks</label>
                                        <input type="text" class="form-control" id="ar_remarks" placeholder="Optional remarks">
                                    </div>
                                </div>
                                <!-- Live AGG / Grade preview -->
                                <div id="ar_score_preview" class="mt-2" style="display:none;">
                                    <div class="d-flex gap-3 align-items-center p-2 rounded" style="background:#f0f7ff;border:1px solid #cce0ff;">
                                        <div><span class="text-muted small">Score</span><br><strong id="prev_score_pct" class="text-primary">â€”</strong></div>
                                        <div><span class="text-muted small">AGG</span><br><strong id="prev_agg" style="font-size:18px;">â€”</strong></div>
                                        <div><span class="text-muted small">Grade</span><br><strong id="prev_grade" style="font-size:18px;">â€”</strong></div>
                                        <div><span class="text-muted small">Remark</span><br><strong id="prev_remark">â€”</strong></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="mt-3 text-end">
                            <button type="button" class="btn btn-primary" onclick="arSubmitSingle()">
                                <i class="fas fa-save"></i> Save Record
                            </button>
                        </div>
                        <div id="ar_single_msg" class="mt-2"></div>
                    </div>

                    <!-- â”€â”€ BULK MODE â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
                    <div id="mode_bulk" style="display:none;">
                        <div class="card">
                            <div class="card-header py-2 bg-light d-flex justify-content-between align-items-center">
                                <strong>Step 2 â€” Enter Scores for All Students in Class</strong>
                                <div>
                                    <input type="text" class="form-control form-control-sm d-inline-block" style="width:200px" id="bulk_search" placeholder="Search student..." oninput="arBulkFilter()">
                                </div>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive" style="max-height:380px;overflow-y:auto;">
                                    <table class="table table-sm table-bordered mb-0" id="bulk_table">
                                        <thead class="table-dark sticky-top">
                                            <tr>
                                                <th style="width:36px">#</th>
                                                <th>Student Name</th>
                                                <th>Adm. No.</th>
                                                <th style="width:110px">Score <small class="text-warning">(max: <span id="bulk_max_display">100</span>)</small></th>
                                                <th style="width:60px">AGG</th>
                                                <th style="width:80px">Remark</th>
                                                <th>Notes</th>
                                            </tr>
                                        </thead>
                                        <tbody id="bulk_tbody"></tbody>
                                    </table>
                                </div>
                                <div id="bulk_no_students" class="text-center text-muted py-3" style="display:none;">Select a branch and class to load students.</div>
                            </div>
                        </div>
                        <div class="mt-3 d-flex justify-content-between align-items-center">
                            <small class="text-muted" id="bulk_count_info"></small>
                            <button type="button" class="btn btn-primary" onclick="arSubmitBulk()">
                                <i class="fas fa-save"></i> Save All Scores
                            </button>
                        </div>
                        <div id="ar_bulk_msg" class="mt-2"></div>
                    </div>

                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/mobile.js"></script>
    <script>
    // â”€â”€ Class sort order (school order: Kinder 1-3, Primary 1-7) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    const CLASS_SORT_KEY = {
        'kinder one':3,'kinder 1':3,'kinder two':4,'kinder 2':4,'kinder three':5,'kinder 3':5,
        'nursery one':6,'nursery 1':6,'nursery two':7,'nursery 2':7,'nursery three':8,'nursery 3':8,
        'primary one':10,'primary 1':10,'p1':10,
        'primary two':11,'primary 2':11,'p2':11,
        'primary three':12,'primary 3':12,'p3':12,
        'primary four':13,'primary 4':13,'p4':13,
        'primary five':14,'primary 5':14,'p5':14,
        'primary six':15,'primary 6':15,'p6':15,
        'primary seven':16,'primary 7':16,'p7':16,
    };
    function classSortKey(name) {
        const n = (name||'').toLowerCase().replace(/[^a-z0-9]+/g,' ').trim().replace(/\s+/g,' ');
        return CLASS_SORT_KEY[n] ?? 999;
    }
    function sortClasses(arr) {
        return [...arr].sort((a,b) => classSortKey(a) - classSortKey(b));
    }

    // â”€â”€ Subject map by class level â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    const SUBJECT_MAP = {
        lower_primary: ['Mathematics','English','Luganda','Science','Social Studies','Religious Education','Literacy 1','Literacy 2'],
        upper_primary: ['English','Mathematics','Science','Social Studies'],
        kinder:        ['Social Development','Language Development I','Health Habits','Numeracy','Language Development II','Personal Development','School Time'],
    };

    // â”€â”€ Assessment types by class level â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    const ASSESSMENT_TYPES = {
        lower_primary: [
            { value: 'beginning_of_term', label: 'Beginning of Term' },
            { value: 'set_1',             label: 'Set 1'             },
            { value: 'set_2',             label: 'Set 2'             },
            { value: 'mid_term',          label: 'Mid Term'          },
            { value: 'end_of_term',       label: 'End of Term'       },
        ],
        upper_primary: [
            { value: 'beginning_of_term', label: 'Beginning of Term' },
            { value: 'set_1',             label: 'Set 1'             },
            { value: 'set_2',             label: 'Set 2'             },
            { value: 'set_3',             label: 'Set 3'             },
            { value: 'set_4',             label: 'Set 4'             },
            { value: 'set_5',             label: 'Set 5'             },
            { value: 'set_6',             label: 'Set 6'             },
            { value: 'mid_term',          label: 'Mid Term'          },
            { value: 'end_of_term',       label: 'End of Term'       },
        ],
        kinder: [
            { value: 'mid_term',    label: 'Mid Term'    },
            { value: 'end_of_term', label: 'End of Term' },
        ],
    };

    // Ordered list for report card column sorting
    const ASSESSMENT_ORDER = [
        'beginning_of_term','set_1','set_2','set_3','set_4','set_5','set_6',
        'mid_term','end_of_term'
    ];

    function assessmentLabel(val) {
        const map = {
            beginning_of_term: 'BOT', set_1: 'Set 1', set_2: 'Set 2',
            set_3: 'Set 3', set_4: 'Set 4', set_5: 'Set 5', set_6: 'Set 6',
            mid_term: 'Mid Term', end_of_term: 'End Term',
        };
        return map[val] || val;
    }

    function getClassLevel(className) {
        if (!className) return null;
        const cn = className.toLowerCase().replace(/[^a-z0-9]+/g,' ').trim();
        if (cn.includes('kinder') || cn.includes('nursery')) return 'kinder';
        const p6p7 = ['primary six','primary 6','primary seven','primary 7','p6','p7'];
        if (p6p7.some(x => cn.includes(x))) return 'upper_primary';
        const p1p5 = ['primary one','primary two','primary three','primary four','primary five',
                      'primary 1','primary 2','primary 3','primary 4','primary 5','p1','p2','p3','p4','p5'];
        if (p1p5.some(x => cn.includes(x))) return 'lower_primary';
        return null;
    }

    // â”€â”€ Branch â†’ classes map â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    const AR_BRANCH_CLASSES = <?php
        $bc_stmt = $db->prepare("SELECT branch_id, class_name FROM classes ORDER BY branch_id, class_name");
        $bc_stmt->execute();
        $bc_rows = sort_rows_by_class($bc_stmt->fetchAll(PDO::FETCH_ASSOC));
        $bc_map = [];
        foreach ($bc_rows as $row) {
            $bc_map[$row['branch_id']][] = $row['class_name'];
        }
        echo json_encode($bc_map, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP);
    ?>;

    // â”€â”€ All students (for filtering) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    const AR_STUDENTS = <?php
        $ar_s = $db->prepare("SELECT id, full_name, admission_number, class, branch_id FROM students WHERE is_active=1 ORDER BY full_name");
        $ar_s->execute();
        echo json_encode($ar_s->fetchAll(PDO::FETCH_ASSOC), JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP);
    ?>;

    let arCurrentMode = 'single';
    let arBulkStudents = [];

    function switchMarkMode(mode) {
        arCurrentMode = mode;
        document.getElementById('mode_single').style.display = mode === 'single' ? '' : 'none';
        document.getElementById('mode_bulk').style.display   = mode === 'bulk'   ? '' : 'none';
        document.getElementById('tab-single-btn').classList.toggle('active', mode === 'single');
        document.getElementById('tab-bulk-btn').classList.toggle('active',   mode === 'bulk');
        if (mode === 'bulk') arBuildBulkTable();
    }

    function arUpdateClasses() {
        const branchId = document.getElementById('ar_branch').value;
        const sel = document.getElementById('ar_class');
        sel.innerHTML = '<option value="">Select Class</option>';
        sortClasses(AR_BRANCH_CLASSES[branchId] || []).forEach(c => {
            const o = document.createElement('option');
            o.value = c; o.textContent = c;
            sel.appendChild(o);
        });
        arUpdateSubjects();
        arFilterStudents();
    }

    function arUpdateSubjects() {
        const cls   = document.getElementById('ar_class').value;
        const sel   = document.getElementById('ar_subject');
        const level = getClassLevel(cls);
        const subjects = level ? SUBJECT_MAP[level] : [];
        sel.innerHTML = '<option value="">Select Subject</option>';
        subjects.forEach(s => {
            const o = document.createElement('option');
            o.value = s; o.textContent = s;
            sel.appendChild(o);
        });
        // Allow custom entry
        const custom = document.createElement('option');
        custom.value = '__custom__'; custom.textContent = '+ Other (type below)';
        sel.appendChild(custom);
        sel.onchange = function() {
            const customBox = document.getElementById('ar_subject_custom');
            if (customBox) customBox.style.display = this.value === '__custom__' ? '' : 'none';
        };
        if (!document.getElementById('ar_subject_custom')) {
            const inp = document.createElement('input');
            inp.type = 'text'; inp.className = 'form-control mt-1'; inp.id = 'ar_subject_custom';
            inp.placeholder = 'Type custom subject name'; inp.style.display = 'none';
            sel.parentNode.appendChild(inp);
        } else {
            document.getElementById('ar_subject_custom').style.display = 'none';
        }

        // â”€â”€ Update assessment type dropdown based on class level â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
        const atSel = document.getElementById('ar_assessment_type');
        const types = (level && ASSESSMENT_TYPES[level]) ? ASSESSMENT_TYPES[level] : [
            { value: 'test',       label: 'Test'       },
            { value: 'exam',       label: 'Exam'       },
            { value: 'assignment', label: 'Assignment' },
            { value: 'project',    label: 'Project'    },
        ];
        atSel.innerHTML = '<option value="">Select Type</option>';
        types.forEach(t => {
            const o = document.createElement('option');
            o.value = t.value; o.textContent = t.label;
            atSel.appendChild(o);
        });
        // Add custom option for all levels
        const atCustom = document.createElement('option');
        atCustom.value = '__custom_type__'; atCustom.textContent = '+ Other (type below)';
        atSel.appendChild(atCustom);
        atSel.onchange = function() {
            const box = document.getElementById('ar_atype_custom');
            if (box) box.style.display = this.value === '__custom_type__' ? '' : 'none';
        };
        if (!document.getElementById('ar_atype_custom')) {
            const inp = document.createElement('input');
            inp.type = 'text'; inp.className = 'form-control mt-1'; inp.id = 'ar_atype_custom';
            inp.placeholder = 'Type custom assessment name'; inp.style.display = 'none';
            atSel.parentNode.appendChild(inp);
        } else {
            document.getElementById('ar_atype_custom').style.display = 'none';
        }

        // Show a hint label for upper primary
        let hint = document.getElementById('ar_atype_hint');
        if (!hint) {
            hint = document.createElement('small');
            hint.id = 'ar_atype_hint';
            hint.className = 'text-muted';
            atSel.parentNode.appendChild(hint);
        }
        if (level === 'upper_primary') {
            hint.textContent = 'P6â€“P7 use exam sets (Set 1, Set 2â€¦)';
        } else if (level === 'kinder') {
            hint.textContent = 'Kinder uses Mid Term / End of Term';
        } else {
            hint.textContent = '';
        }

        if (arCurrentMode === 'bulk') arBuildBulkTable();
    }

    function arGetSubject() {
        const sel = document.getElementById('ar_subject');
        if (sel.value === '__custom__') {
            return (document.getElementById('ar_subject_custom')?.value || '').trim();
        }
        return sel.value;
    }

    function arGetAssessmentType() {
        const sel = document.getElementById('ar_assessment_type');
        if (sel.value === '__custom_type__') {
            return (document.getElementById('ar_atype_custom')?.value || '').trim();
        }
        return sel.value;
    }

    function arFilterStudents() {
        const branchId = document.getElementById('ar_branch').value;
        const cls      = document.getElementById('ar_class').value;
        const search   = (document.getElementById('ar_search')?.value || '').trim().toLowerCase();

        const filtered = AR_STUDENTS.filter(s =>
            (!branchId || String(s.branch_id) === String(branchId)) &&
            (!cls      || s.class === cls) &&
            (!search   || s.full_name.toLowerCase().includes(search) || (s.admission_number||'').toLowerCase().includes(search))
        );

        const sel = document.getElementById('ar_student_id');
        sel.innerHTML = '<option value="">-- Select Student --</option>';
        filtered.forEach(s => {
            const o = document.createElement('option');
            o.value = s.id;
            o.textContent = `${s.full_name} (${s.admission_number})`;
            sel.appendChild(o);
        });

        if (arCurrentMode === 'bulk') arBuildBulkTable();
    }

    function arBuildBulkTable() {
        const branchId = document.getElementById('ar_branch').value;
        const cls      = document.getElementById('ar_class').value;
        const maxScore = document.getElementById('ar_max_score').value || 100;
        document.getElementById('bulk_max_display').textContent = maxScore;

        arBulkStudents = AR_STUDENTS.filter(s =>
            (!branchId || String(s.branch_id) === String(branchId)) &&
            (!cls      || s.class === cls)
        );

        const tbody  = document.getElementById('bulk_tbody');
        const noMsg  = document.getElementById('bulk_no_students');
        const cntMsg = document.getElementById('bulk_count_info');

        if (!arBulkStudents.length) {
            tbody.innerHTML = '';
            noMsg.style.display = '';
            cntMsg.textContent = '';
            return;
        }
        noMsg.style.display = 'none';
        cntMsg.textContent = `${arBulkStudents.length} student${arBulkStudents.length!==1?'s':''} in this class`;

        tbody.innerHTML = arBulkStudents.map((s, i) => `
            <tr data-name="${s.full_name.toLowerCase()}" data-adm="${(s.admission_number||'').toLowerCase()}">
                <td class="text-muted">${i+1}</td>
                <td><strong>${escAr(s.full_name)}</strong></td>
                <td>${escAr(s.admission_number)}</td>
                <td><input type="number" class="form-control form-control-sm bulk-score" data-id="${s.id}" min="0" max="${maxScore}" step="1" placeholder="0â€“${maxScore}" oninput="arUpdateBulkRow(this,${maxScore})"></td>
                <td><strong class="bulk-agg-display" style="font-size:13px;">â€”</strong></td>
                <td><span class="bulk-remark-display text-muted small">â€”</span></td>
                <td><input type="text" class="form-control form-control-sm bulk-remark" data-id="${s.id}" placeholder="Optional"></td>
            </tr>`).join('');
    }

    function arBulkFilter() {
        const q = document.getElementById('bulk_search').value.trim().toLowerCase();
        document.querySelectorAll('#bulk_tbody tr').forEach(tr => {
            const name = tr.dataset.name || '';
            const adm  = tr.dataset.adm  || '';
            tr.style.display = (!q || name.includes(q) || adm.includes(q)) ? '' : 'none';
        });
    }

    function escAr(v) {
        const d = document.createElement('div');
        d.textContent = v == null ? '' : String(v);
        return d.innerHTML;
    }

    function arValidateContext() {
        const branch = document.getElementById('ar_branch').value;
        const cls    = document.getElementById('ar_class').value;
        const subj   = arGetSubject();
        const atype  = arGetAssessmentType();
        const term   = document.getElementById('ar_term').value;
        const year   = document.getElementById('ar_year').value.trim();
        const teacher= document.getElementById('ar_teacher').value;
        if (!branch)  { alert('Please select a branch.');           return false; }
        if (!cls)     { alert('Please select a class.');            return false; }
        if (!subj)    { alert('Please select or enter a subject.');  return false; }
        if (!atype)   { alert('Please select or enter an assessment type.'); return false; }
        if (!term)    { alert('Please select a term.');             return false; }
        if (!year)    { alert('Please enter the academic year.');    return false; }
        if (!teacher) { alert('Please select a teacher.');          return false; }
        return { branch, cls, subj, atype, term, year, teacher };
    }

    function arCalcGrade(pct) {
        if (pct >= 90) return 'A+'; if (pct >= 85) return 'A';
        if (pct >= 80) return 'B+'; if (pct >= 75) return 'B';
        if (pct >= 70) return 'C+'; if (pct >= 65) return 'C';
        if (pct >= 60) return 'D+'; if (pct >= 55) return 'D';
        if (pct >= 50) return 'E'; return 'F';
    }

    // â”€â”€ Live score preview (single mode) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    function arGetSubjectRemark(pct) {
        if (pct >= 90) return 'Excellent';
        if (pct >= 80) return 'Very Good';
        if (pct >= 50) return 'Good';
        if (pct >= 40) return 'Fair';
        if (pct >= 20) return 'Improve';
        return 'Poor';
    }

    function arGetAgg(pct, level) {
        if (level === 'upper') {
            if (pct >= 90) return 'D1'; if (pct >= 80) return 'D2'; if (pct >= 70) return 'C3';
            if (pct >= 60) return 'C4'; if (pct >= 55) return 'C5'; if (pct >= 50) return 'C6';
            if (pct >= 45) return 'P7'; if (pct >= 40) return 'P8'; return 'F9';
        } else if (level === 'mid_lower') {
            if (pct >= 85) return 'D1'; if (pct >= 70) return 'D2'; if (pct >= 65) return 'C3';
            if (pct >= 61) return 'C4'; if (pct >= 56) return 'C5'; if (pct >= 50) return 'C6';
            if (pct >= 40) return 'P7'; if (pct >= 30) return 'P8'; return 'F9';
        }
        return null; // P1-P3 and kinder don't use AGG
    }

    function arGetClassLevel(cls) {
        if (!cls) return null;
        const cn = cls.toLowerCase().replace(/[^a-z0-9]+/g,' ').trim();
        if (['primary six','primary 6','primary seven','primary 7'].some(x=>cn.includes(x))) return 'upper';
        if (['primary four','primary 4','primary five','primary 5'].some(x=>cn.includes(x))) return 'mid_lower';
        if (['primary one','primary 1','primary two','primary 2','primary three','primary 3'].some(x=>cn.includes(x))) return 'p1p3';
        if (cn.includes('kinder')||cn.includes('nursery')) return 'kinder';
        return null;
    }

    function arPreviewScore() {
        const scoreEl   = document.getElementById('ar_score');
        const maxEl     = document.getElementById('ar_max_score');
        const preview   = document.getElementById('ar_score_preview');
        const cls       = document.getElementById('ar_class').value;
        const score     = parseFloat(scoreEl.value);
        const maxScore  = parseFloat(maxEl.value) || 100;

        if (isNaN(score) || scoreEl.value === '') {
            preview.style.display = 'none';
            return;
        }

        const pct    = maxScore > 0 ? (score / maxScore * 100) : 0;
        const level  = arGetClassLevel(cls);
        const grade  = arCalcGrade(pct);
        const agg    = arGetAgg(pct, level);
        const remark = arGetSubjectRemark(pct);

        document.getElementById('prev_score_pct').textContent = pct.toFixed(1) + '%';
        document.getElementById('prev_grade').textContent     = grade;
        document.getElementById('prev_agg').textContent       = agg || 'â€”';
        document.getElementById('prev_remark').textContent    = remark;

        // Colour the AGG
        const aggEl = document.getElementById('prev_agg');
        const aggColors = {D1:'#1a7a1a',D2:'#1a7a1a',C3:'#1a4fa0',C4:'#1a4fa0',C5:'#b07800',C6:'#b07800',P7:'#c0392b',P8:'#c0392b',F9:'#c0392b'};
        aggEl.style.color = aggColors[agg] || '#333';

        // Auto-fill remarks if empty
        if (!document.getElementById('ar_remarks').value) {
            document.getElementById('ar_remarks').value = remark;
        }

        preview.style.display = '';
    }

    function arUpdateBulkRow(input, maxScore) {
        const score = parseFloat(input.value);
        const tr    = input.closest('tr');
        const aggEl    = tr.querySelector('.bulk-agg-display');
        const remarkEl = tr.querySelector('.bulk-remark-display');
        const cls      = document.getElementById('ar_class').value;
        const level    = arGetClassLevel(cls);

        if (isNaN(score) || input.value === '') {
            aggEl.textContent    = 'â€”';
            remarkEl.textContent = 'â€”';
            aggEl.style.color    = '#999';
            return;
        }

        const pct    = maxScore > 0 ? (score / maxScore * 100) : 0;
        const agg    = arGetAgg(pct, level);
        const remark = arGetSubjectRemark(pct);

        aggEl.textContent    = agg || arCalcGrade(pct);
        remarkEl.textContent = remark;

        const aggColors = {D1:'#1a7a1a',D2:'#1a7a1a',C3:'#1a4fa0',C4:'#1a4fa0',C5:'#b07800',C6:'#b07800',P7:'#c0392b',P8:'#c0392b',F9:'#c0392b'};
        aggEl.style.color = aggColors[agg] || '#333';
    }

    // â”€â”€ Academic records table live search â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    function filterAcadTable(q) {
        const query = q.toLowerCase();
        document.querySelectorAll('#acad_records_table tbody tr').forEach(tr => {
            tr.style.display = tr.textContent.toLowerCase().includes(query) ? '' : 'none';
        });
    }

    async function arPostRecord(payload) {
        const fd = new FormData();
        Object.entries(payload).forEach(([k,v]) => fd.append(k, v));
        const resp = await fetch('academic_director.php', { method: 'POST', body: fd });
        return resp.ok;
    }

    async function arSubmitSingle() {
        const ctx = arValidateContext();
        if (!ctx) return;
        const studentId = document.getElementById('ar_student_id').value;
        const score     = document.getElementById('ar_score').value;
        const maxScore  = document.getElementById('ar_max_score').value || 100;
        const remarks   = document.getElementById('ar_remarks').value;
        if (!studentId) { alert('Please select a student.'); return; }
        if (score === '' || isNaN(score)) { alert('Please enter a score.'); return; }
        if (Number(score) > Number(maxScore)) { alert(`Score cannot exceed max score (${maxScore}).`); return; }

        const pct   = Number(maxScore) > 0 ? (Number(score)/Number(maxScore)*100) : 0;
        const grade = arCalcGrade(pct);

        const ok = await arPostRecord({
            action: 'add_record', student_id: studentId, teacher_id: ctx.teacher,
            subject: ctx.subj, term: ctx.term, academic_year: ctx.year,
            assessment_type: ctx.atype, score, max_score: maxScore, grade, remarks
        });

        const msg = document.getElementById('ar_single_msg');
        if (ok) {
            msg.innerHTML = '<div class="alert alert-success py-2">Record saved successfully!</div>';
            document.getElementById('ar_score').value = '';
            document.getElementById('ar_remarks').value = '';
            setTimeout(() => msg.innerHTML = '', 3000);
        } else {
            msg.innerHTML = '<div class="alert alert-danger py-2">Error saving record. Please try again.</div>';
        }
    }

    async function arSubmitBulk() {
        const ctx = arValidateContext();
        if (!ctx) return;
        const maxScore = Number(document.getElementById('ar_max_score').value || 100);
        const scores   = document.querySelectorAll('.bulk-score');
        const remarks  = document.querySelectorAll('.bulk-remark');

        const entries = [];
        scores.forEach((inp, i) => {
            const val = inp.value.trim();
            if (val !== '' && !isNaN(val)) {
                entries.push({ student_id: inp.dataset.id, score: Number(val), remarks: remarks[i]?.value || '' });
            }
        });

        if (!entries.length) { alert('Please enter at least one score.'); return; }

        const overLimit = entries.filter(e => e.score > maxScore);
        if (overLimit.length) { alert(`${overLimit.length} score(s) exceed the max score of ${maxScore}. Please correct them.`); return; }

        const btn = document.querySelector('[onclick="arSubmitBulk()"]');
        btn.disabled = true; btn.textContent = 'Savingâ€¦';

        let saved = 0, failed = 0;
        for (const e of entries) {
            const pct   = maxScore > 0 ? (e.score/maxScore*100) : 0;
            const grade = arCalcGrade(pct);
            const ok = await arPostRecord({
                action: 'add_record', student_id: e.student_id, teacher_id: ctx.teacher,
                subject: ctx.subj, term: ctx.term, academic_year: ctx.year,
                assessment_type: ctx.atype, score: e.score, max_score: maxScore, grade, remarks: e.remarks
            });
            ok ? saved++ : failed++;
        }

        btn.disabled = false; btn.innerHTML = '<i class="fas fa-save"></i> Save All Scores';
        const msg = document.getElementById('ar_bulk_msg');
        msg.innerHTML = `<div class="alert alert-${failed?'warning':'success'} py-2">
            ${saved} record${saved!==1?'s':''} saved successfully${failed?`, ${failed} failed`:''}.</div>`;
        if (!failed) {
            // Clear all score inputs
            document.querySelectorAll('.bulk-score,.bulk-remark').forEach(i => i.value = '');
        }
        setTimeout(() => msg.innerHTML = '', 5000);
    }

    // Update bulk max display when max score changes
    document.addEventListener('DOMContentLoaded', () => {
        document.getElementById('ar_max_score').addEventListener('input', function() {
            const v = this.value || 100;
            document.getElementById('bulk_max_display').textContent = v;
            document.querySelectorAll('.bulk-score').forEach(i => i.max = v);
        });
        // Reset modal state on open
        document.getElementById('addRecordModal').addEventListener('show.bs.modal', () => {
            switchMarkMode('single');
            document.getElementById('ar_single_msg').innerHTML = '';
            document.getElementById('ar_bulk_msg').innerHTML = '';
        });
    });
    </script>

<?php
// â”€â”€ Report Card Data â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
// Embed all students and all academic records as JSON for the report card modal JS.
// Students: id, full_name, admission_number, class, branch_id, branch_name, student_type, parent_name
$rc_students_stmt = $db->prepare("SELECT s.id, s.full_name, s.admission_number, s.class,
    s.branch_id, b.name as branch_name, s.student_type, s.parent_name, s.parent_phone
    FROM students s INNER JOIN branches b ON s.branch_id = b.id
    WHERE s.is_active = 1 ORDER BY b.name, s.class, s.full_name");
$rc_students_stmt->execute();
$rc_students = $rc_students_stmt->fetchAll(PDO::FETCH_ASSOC);

// Academic records: student_id, subject, assessment_type, score, max_score, grade, term, academic_year, remarks
$rc_records_stmt = $db->prepare("SELECT ar.student_id, ar.subject, ar.assessment_type,
    ar.score, ar.max_score, ar.grade, ar.term, ar.academic_year, ar.remarks
    FROM academic_records ar ORDER BY ar.student_id, ar.subject, ar.assessment_type");
$rc_records_stmt->execute();
$rc_records = $rc_records_stmt->fetchAll(PDO::FETCH_ASSOC);

// Classes per branch
$rc_classes_stmt = $db->prepare("SELECT branch_id, class_name FROM classes ORDER BY branch_id, class_name");
$rc_classes_stmt->execute();
$rc_classes_raw = sort_rows_by_class($rc_classes_stmt->fetchAll(PDO::FETCH_ASSOC));
$rc_branch_classes = [];
foreach ($rc_classes_raw as $row) {
    $rc_branch_classes[$row['branch_id']][] = $row['class_name'];
}
?>

<!-- â”€â”€ Report Card Modal â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ -->
<div class="modal fade" id="reportCardModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-id-card"></i> Report Card Generator</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <!-- Search / Filter Row -->
                <div class="row g-3 mb-3">
                    <div class="col-md-3">
                        <label class="form-label">Branch</label>
                        <select class="form-control" id="rc_branch" onchange="rcUpdateClassDropdown(); rcFilterStudents();">
                            <option value="">All Branches</option>
                            <?php foreach ($branches as $b): ?>
                                <option value="<?php echo $b['id']; ?>"><?php echo htmlspecialchars($b['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Class</label>
                        <select class="form-control" id="rc_class" onchange="rcFilterStudents()">
                            <option value="">All Classes</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Term</label>
                        <select class="form-control" id="rc_term" onchange="rcFilterStudents()">
                            <option value="">All Terms</option>
                            <option value="First Term" <?php echo $current_term === 'First Term' ? 'selected' : ''; ?>>First Term</option>
                            <option value="Second Term" <?php echo $current_term === 'Second Term' ? 'selected' : ''; ?>>Second Term</option>
                            <option value="Third Term" <?php echo $current_term === 'Third Term' ? 'selected' : ''; ?>>Third Term</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Academic Year</label>
                        <input type="text" class="form-control" id="rc_year" value="<?php echo htmlspecialchars($current_academic_year); ?>" oninput="rcFilterStudents()">
                    </div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-8">
                        <label class="form-label">Search Student (name or admission number)</label>
                        <input type="text" class="form-control" id="rc_search" placeholder="Type to search..." oninput="rcFilterStudents()">
                    </div>
                    <div class="col-md-4 d-flex align-items-end gap-2">
                        <button class="btn btn-outline-secondary" onclick="rcClearFilters()">Clear</button>
                        <button class="btn btn-success" onclick="rcSelectAll()"><i class="fas fa-check-double"></i> Select All</button>
                        <button class="btn btn-outline-success" onclick="rcDeselectAll()">Deselect All</button>
                    </div>
                </div>

                <!-- Student list with checkboxes -->
                <div id="rc_student_list_wrap" class="border rounded p-2 mb-3" style="max-height:280px;overflow-y:auto;">
                    <table class="table table-sm table-hover mb-0" id="rc_student_table">
                        <thead class="table-dark sticky-top">
                            <tr>
                                <th style="width:36px;"><input type="checkbox" id="rc_check_all" onchange="rcToggleAll(this)"></th>
                                <th>Student</th>
                                <th>Admission No.</th>
                                <th>Class</th>
                                <th>Branch</th>
                                <th>Records</th>
                            </tr>
                        </thead>
                        <tbody id="rc_student_tbody"></tbody>
                    </table>
                    <div id="rc_no_students" class="text-center text-muted py-3" style="display:none;">No students match the current filters.</div>
                </div>

                <div id="rc_selection_info" class="text-muted small mb-2"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-outline-success" id="rc_print_selected_btn" onclick="rcPrint(false)" style="display:none;">
                    <i class="fas fa-print"></i> Print Selected
                </button>
                <button type="button" class="btn btn-success" id="rc_print_all_btn" onclick="rcPrint(true)" style="display:none;">
                    <i class="fas fa-print"></i> Print All Filtered
                </button>
            </div>
        </div>
    </div>
</div>

<script>
// â”€â”€ Report Card Data â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
const RC_STUDENTS  = <?php echo json_encode($rc_students,  JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE); ?>;
const RC_RECORDS   = <?php echo json_encode($rc_records,   JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE); ?>;
const RC_CLASSES   = <?php echo json_encode($rc_branch_classes, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE); ?>;
const APP_NAME_RC  = <?php echo json_encode(APP_NAME); ?>;

let rcFiltered = [];

function rcEsc(v) {
    const d = document.createElement('div');
    d.textContent = (v == null || v === '') ? '' : String(v);
    return d.innerHTML;
}

function rcUpdateClassDropdown() {
    const branchId = document.getElementById('rc_branch').value;
    const sel = document.getElementById('rc_class');
    sel.innerHTML = '<option value="">All Classes</option>';
    if (!branchId) return;
    sortClasses(RC_CLASSES[branchId] || []).forEach(c => {
        const o = document.createElement('option');
        o.value = c; o.textContent = c;
        sel.appendChild(o);
    });
}

function rcFilterStudents() {
    const branchId = document.getElementById('rc_branch').value;
    const className = document.getElementById('rc_class').value;
    const term     = document.getElementById('rc_term').value;
    const year     = document.getElementById('rc_year').value.trim();
    const search   = document.getElementById('rc_search').value.trim().toLowerCase();

    rcFiltered = RC_STUDENTS.filter(s => {
        if (branchId && String(s.branch_id) !== String(branchId)) return false;
        if (className && s.class !== className) return false;
        if (search && !s.full_name.toLowerCase().includes(search) && !(s.admission_number||'').toLowerCase().includes(search)) return false;
        // Only include students who have records for the selected term/year
        if (term || year) {
            const hasRecord = RC_RECORDS.some(r =>
                String(r.student_id) === String(s.id) &&
                (!term || r.term === term) &&
                (!year || r.academic_year === year)
            );
            if (!hasRecord) return false;
        }
        return true;
    });

    renderRcStudentList();
}

function rcCountRecords(studentId) {
    const term = document.getElementById('rc_term').value;
    const year = document.getElementById('rc_year').value.trim();
    return RC_RECORDS.filter(r =>
        String(r.student_id) === String(studentId) &&
        (!term || r.term === term) &&
        (!year || r.academic_year === year)
    ).length;
}

function renderRcStudentList() {
    const tbody = document.getElementById('rc_student_tbody');
    const noMsg = document.getElementById('rc_no_students');
    const table = document.getElementById('rc_student_table');
    const info  = document.getElementById('rc_selection_info');

    if (!rcFiltered.length) {
        tbody.innerHTML = '';
        noMsg.style.display = '';
        table.style.display = 'none';
        document.getElementById('rc_print_all_btn').style.display = 'none';
        document.getElementById('rc_print_selected_btn').style.display = 'none';
        info.textContent = '';
        return;
    }

    noMsg.style.display = 'none';
    table.style.display = '';
    document.getElementById('rc_print_all_btn').style.display = '';

    tbody.innerHTML = rcFiltered.map(s => {
        const count = rcCountRecords(s.id);
        return `<tr>
            <td><input type="checkbox" class="rc-chk" value="${s.id}" onchange="rcUpdateSelectionInfo()"></td>
            <td><strong>${rcEsc(s.full_name)}</strong></td>
            <td>${rcEsc(s.admission_number)}</td>
            <td>${rcEsc(s.class)}</td>
            <td>${rcEsc(s.branch_name)}</td>
            <td><span class="badge bg-${count > 0 ? 'success' : 'secondary'}">${count} subject${count !== 1 ? 's' : ''}</span></td>
        </tr>`;
    }).join('');

    rcUpdateSelectionInfo();
}

function rcUpdateSelectionInfo() {
    const checked = document.querySelectorAll('.rc-chk:checked').length;
    const total   = rcFiltered.length;
    const info    = document.getElementById('rc_selection_info');
    const selBtn  = document.getElementById('rc_print_selected_btn');
    info.textContent = `${total} student${total !== 1 ? 's' : ''} shown${checked > 0 ? ` | ${checked} selected` : ''}`;
    selBtn.style.display = checked > 0 ? '' : 'none';
}

function rcSelectAll()   { document.querySelectorAll('.rc-chk').forEach(c => c.checked = true);  rcUpdateSelectionInfo(); document.getElementById('rc_check_all').checked = true; }
function rcDeselectAll() { document.querySelectorAll('.rc-chk').forEach(c => c.checked = false); rcUpdateSelectionInfo(); document.getElementById('rc_check_all').checked = false; }
function rcToggleAll(cb) { document.querySelectorAll('.rc-chk').forEach(c => c.checked = cb.checked); rcUpdateSelectionInfo(); }

function rcClearFilters() {
    document.getElementById('rc_branch').value = '';
    document.getElementById('rc_class').innerHTML = '<option value="">All Classes</option>';
    document.getElementById('rc_term').value = '';
    document.getElementById('rc_year').value = '';
    document.getElementById('rc_search').value = '';
    rcFiltered = [];
    renderRcStudentList();
}

// â”€â”€ Build one report card HTML for a student â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function buildReportCard(student, term, year) {
    const records = RC_RECORDS.filter(r =>
        String(r.student_id) === String(student.id) &&
        (!term || r.term === term) &&
        (!year || r.academic_year === year)
    );

    function gradeColor(g) {
        if (['A+','A'].includes(g))   return '#1a7a1a';
        if (['B+','B'].includes(g))   return '#1a4fa0';
        if (['C+','C'].includes(g))   return '#0077a0';
        if (['D+','D'].includes(g))   return '#b07800';
        return '#c0392b';
    }

    // â”€â”€ Collect all unique subjects and all unique assessment types present â”€â”€
    const subjectSet    = new Set();
    const assessTypeSet = new Set();
    records.forEach(r => {
        subjectSet.add(r.subject);
        assessTypeSet.add(r.assessment_type);
    });

    const subjectList = [...subjectSet].sort();

    // Sort assessment types by the defined order; unknown types go at end alphabetically
    const assessTypes = [...assessTypeSet].sort((a, b) => {
        const ai = ASSESSMENT_ORDER.indexOf(a);
        const bi = ASSESSMENT_ORDER.indexOf(b);
        if (ai === -1 && bi === -1) return a.localeCompare(b);
        if (ai === -1) return 1;
        if (bi === -1) return -1;
        return ai - bi;
    });

    // â”€â”€ Build lookup: subject â†’ assessType â†’ record â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    const lookup = {};
    records.forEach(r => {
        if (!lookup[r.subject]) lookup[r.subject] = {};
        // If duplicate, keep highest score
        const existing = lookup[r.subject][r.assessment_type];
        const newPct = Number(r.max_score) > 0 ? Number(r.score)/Number(r.max_score)*100 : 0;
        const exPct  = existing && Number(existing.max_score) > 0
            ? Number(existing.score)/Number(existing.max_score)*100 : -1;
        if (!existing || newPct > exPct) {
            lookup[r.subject][r.assessment_type] = r;
        }
    });

    const colCount = assessTypes.length + 3; // subject + each set + avg% + grade

    if (!subjectList.length) {
        return `
        <div class="report-card" style="page-break-after:always;padding:20px 24px;font-family:Arial,sans-serif;font-size:12px;color:#111;max-width:900px;margin:0 auto;">
            <div style="text-align:center;color:#888;padding:40px;">No academic records found for ${rcEsc(student.full_name)} â€” ${rcEsc(term||'All Terms')} ${rcEsc(year||'')}.</div>
        </div>`;
    }

    // â”€â”€ Build header row â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    const thStyle = 'padding:6px 7px;border:1px solid #4a6080;text-align:center;font-size:10px;';
    const headerCols = assessTypes.map(at =>
        `<th style="${thStyle}">${rcEsc(assessmentLabel(at))}</th>`
    ).join('');

    // â”€â”€ Build subject rows â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    const tdStyle = 'padding:5px 6px;border:1px solid #ccc;text-align:center;font-size:10px;';
    let totalEndScore = 0, totalEndMax = 0, endTermKey = 'end_of_term';

    const subjectRows = subjectList.map(subj => {
        const scoreCells = assessTypes.map(at => {
            const rec = lookup[subj]?.[at];
            if (!rec) return `<td style="${tdStyle}color:#bbb;">â€”</td>`;
            const score = Number(rec.score);
            const max   = Number(rec.max_score);
            const pct   = max > 0 ? (score/max*100) : 0;
            const gc    = gradeColor(rcCalcGrade(pct));
            return `<td style="${tdStyle}font-weight:600;color:${gc};">${score}</td>`;
        }).join('');

        // Average across all sets for this subject
        const subjectRecs = assessTypes.map(at => lookup[subj]?.[at]).filter(Boolean);
        const avgPct = subjectRecs.length > 0
            ? subjectRecs.reduce((s,r) => s + (Number(r.max_score)>0 ? Number(r.score)/Number(r.max_score)*100 : 0), 0) / subjectRecs.length
            : null;

        // Use End of Term score for overall grade if available, else average
        const endRec = lookup[subj]?.[endTermKey];
        if (endRec) { totalEndScore += Number(endRec.score); totalEndMax += Number(endRec.max_score); }

        const grade = avgPct !== null ? rcCalcGrade(avgPct) : 'â€”';
        const gc    = avgPct !== null ? gradeColor(grade) : '#888';
        const pctDisplay = avgPct !== null ? avgPct.toFixed(0)+'%' : 'â€”';

        return `<tr>
            <td style="padding:5px 7px;border:1px solid #ccc;font-size:10px;font-weight:600;text-align:left;">${rcEsc(subj)}</td>
            ${scoreCells}
            <td style="${tdStyle}">${pctDisplay}</td>
            <td style="${tdStyle}font-weight:700;color:${gc};">${grade}</td>
        </tr>`;
    }).join('');

    // â”€â”€ Overall row â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    const overallPct = totalEndMax > 0
        ? (totalEndScore / totalEndMax * 100).toFixed(1)
        : null;
    const overallGrade = overallPct !== null ? rcCalcGrade(parseFloat(overallPct)) : 'â€”';
    const ogc = overallGrade !== 'â€”' ? gradeColor(overallGrade) : '#888';

    const overallScoreCells = assessTypes.map(at => {
        // Sum all subjects for this assessment type
        let total = 0, maxTotal = 0, count = 0;
        subjectList.forEach(subj => {
            const rec = lookup[subj]?.[at];
            if (rec) { total += Number(rec.score); maxTotal += Number(rec.max_score); count++; }
        });
        if (!count) return `<td style="${tdStyle}background:#e8eef8;font-weight:700;color:#bbb;">â€”</td>`;
        const pct = maxTotal > 0 ? (total/maxTotal*100).toFixed(0) : 'â€”';
        return `<td style="${tdStyle}background:#e8eef8;font-weight:700;">${total}<br><small style="color:#666;font-weight:400;">${pct}%</small></td>`;
    }).join('');

    return `
    <div class="report-card" style="page-break-after:always;padding:16px 20px;font-family:Arial,sans-serif;font-size:12px;color:#111;max-width:900px;margin:0 auto;">
        <!-- Header -->
        <div style="border-bottom:3px solid #2c3e50;padding-bottom:10px;margin-bottom:12px;display:flex;justify-content:space-between;align-items:flex-end;">
            <div>
                <div style="font-size:19px;font-weight:700;color:#2c3e50;">${rcEsc(APP_NAME_RC)}</div>
                <div style="font-size:12px;color:#555;margin-top:2px;">${rcEsc(student.branch_name)}</div>
            </div>
            <div style="text-align:right;">
                <div style="font-size:14px;font-weight:700;color:#2c3e50;">STUDENT REPORT CARD</div>
                <div style="font-size:10px;color:#666;">${rcEsc(term || 'All Terms')} &nbsp;|&nbsp; ${rcEsc(year || 'All Years')}</div>
            </div>
        </div>
        <!-- Student Info -->
        <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:6px;background:#f5f7fa;border:1px solid #dde;border-radius:5px;padding:8px 12px;margin-bottom:12px;">
            <div><div style="font-size:8px;color:#888;text-transform:uppercase;">Student Name</div><div style="font-weight:700;font-size:11px;">${rcEsc(student.full_name)}</div></div>
            <div><div style="font-size:8px;color:#888;text-transform:uppercase;">Admission No.</div><div style="font-weight:700;font-size:11px;">${rcEsc(student.admission_number)}</div></div>
            <div><div style="font-size:8px;color:#888;text-transform:uppercase;">Class</div><div style="font-weight:700;font-size:11px;">${rcEsc(student.class)}</div></div>
            <div><div style="font-size:8px;color:#888;text-transform:uppercase;">Student Type</div><div style="font-weight:700;font-size:11px;">${student.student_type === 'boarding' ? 'Boarding' : 'Day Scholar'}</div></div>
            <div><div style="font-size:8px;color:#888;text-transform:uppercase;">Parent / Guardian</div><div style="font-weight:700;font-size:11px;">${rcEsc(student.parent_name || 'N/A')}</div></div>
            <div><div style="font-size:8px;color:#888;text-transform:uppercase;">Parent Phone</div><div style="font-weight:700;font-size:11px;">${rcEsc(student.parent_phone || 'N/A')}</div></div>
        </div>
        <!-- Scores Table â€” one column per assessment set -->
        <table style="width:100%;border-collapse:collapse;margin-bottom:10px;">
            <thead>
                <tr style="background:#2c3e50;color:#fff;">
                    <th style="padding:6px 8px;text-align:left;font-size:10px;border:1px solid #4a6080;">Subject</th>
                    ${headerCols}
                    <th style="${thStyle}">Avg %</th>
                    <th style="${thStyle}">Grade</th>
                </tr>
            </thead>
            <tbody style="font-size:10px;">
                ${subjectRows}
            </tbody>
            <tfoot>
                <tr style="background:#e8eef8;font-weight:700;">
                    <td style="padding:5px 7px;border:1px solid #ccc;font-size:10px;font-weight:700;">TOTAL</td>
                    ${overallScoreCells}
                    <td style="${tdStyle}background:#e8eef8;font-weight:700;">${overallPct !== null ? overallPct+'%' : 'â€”'}</td>
                    <td style="${tdStyle}background:#e8eef8;font-weight:700;color:${ogc};">${overallGrade}</td>
                </tr>
            </tfoot>
        </table>
        <!-- Assessment key -->
        <div style="font-size:9px;color:#555;background:#f8f9fa;padding:5px 8px;border-radius:3px;margin-bottom:8px;">
            <strong>Assessment Sets:</strong>
            BOT = Beginning of Term &nbsp;|&nbsp; Mid Term = Mid Term Assessment &nbsp;|&nbsp; End Term = End of Term Exam &nbsp;|&nbsp; Set 1â€“6 = Additional exam sets
        </div>
        <!-- Grade Key -->
        <div style="font-size:9px;color:#666;border-top:1px solid #ddd;padding-top:6px;">
            <strong>Grade Key:</strong> A+ â‰¥90% &nbsp; A â‰¥85% &nbsp; B+ â‰¥80% &nbsp; B â‰¥75% &nbsp; C+ â‰¥70% &nbsp; C â‰¥65% &nbsp; D+ â‰¥60% &nbsp; D â‰¥55% &nbsp; E â‰¥50% &nbsp; F &lt;50%
        </div>
        <!-- Signature lines -->
        <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:20px;margin-top:20px;">
            <div style="border-top:1px solid #999;padding-top:4px;text-align:center;font-size:10px;color:#666;">Class Teacher</div>
            <div style="border-top:1px solid #999;padding-top:4px;text-align:center;font-size:10px;color:#666;">Head Teacher</div>
            <div style="border-top:1px solid #999;padding-top:4px;text-align:center;font-size:10px;color:#666;">Parent / Guardian</div>
        </div>
    </div>`;
}

function rcCalcGrade(pct) {
    if (pct >= 90) return 'A+';
    if (pct >= 85) return 'A';
    if (pct >= 80) return 'B+';
    if (pct >= 75) return 'B';
    if (pct >= 70) return 'C+';
    if (pct >= 65) return 'C';
    if (pct >= 60) return 'D+';
    if (pct >= 55) return 'D';
    if (pct >= 50) return 'E';
    return 'F';
}

function rcPrint(printAll) {
    const term = document.getElementById('rc_term').value;
    const year = document.getElementById('rc_year').value.trim();

    let studentsToPrint;
    if (printAll) {
        studentsToPrint = rcFiltered;
    } else {
        const checkedIds = new Set([...document.querySelectorAll('.rc-chk:checked')].map(c => c.value));
        studentsToPrint = rcFiltered.filter(s => checkedIds.has(String(s.id)));
    }

    if (!studentsToPrint.length) {
        alert('No students selected. Please select at least one student or use "Print All Filtered".');
        return;
    }

    const cards = studentsToPrint.map(s => buildReportCard(s, term, year)).join('');

    const html = `<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">
    <title>Report Cards â€” ${rcEsc(term || 'All Terms')} ${rcEsc(year || '')}</title>
    <style>
        *{box-sizing:border-box}
        body{margin:0;padding:0;background:#fff}
        .report-card{page-break-after:always}
        .report-card:last-child{page-break-after:avoid}
        table{border-collapse:collapse}
        th,td{border:1px solid #ccc}
        @media print{body{margin:0}@page{margin:10mm;size:A4}}
    </style></head><body>
    ${cards}
    <script>window.onload=function(){window.print();window.onafterprint=function(){window.close();};};<\/script>
    </body></html>`;

    const w = window.open('', '_blank', 'width=900,height=750');
    if (!w) { alert('Please allow pop-ups to print report cards.'); return; }
    w.document.open(); w.document.write(html); w.document.close(); w.focus();
}

// Initialise on modal open
document.getElementById('reportCardModal').addEventListener('show.bs.modal', function() {
    rcFilterStudents();
});
</script>
</body>
</html>

