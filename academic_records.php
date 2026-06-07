<?php
require_once 'config.php';

// Check if user is Teacher or Director
if (!is_logged_in()) {
    redirect('login.php');
}

$user_role = get_user_role();
$branch_id = get_user_branch();
$teacher_id = $_SESSION['user_id'];
$is_director = ($user_role === 'director');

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
                
                if (empty($student_id) || empty($subject) || empty($term) || empty($assessment_type) || empty($score) || empty($max_score)) {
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
                
            case 'edit_record':
                $id = $_POST['record_id'];
                $student_id = $_POST['student_id'];
                $subject = sanitize_input($_POST['subject']);
                $term = sanitize_input($_POST['term']);
                $academic_year = sanitize_input($_POST['academic_year']);
                $assessment_type = sanitize_input($_POST['assessment_type']);
                $score = $_POST['score'];
                $max_score = $_POST['max_score'];
                $remarks = sanitize_input($_POST['remarks']);
                
                if (empty($student_id) || empty($subject) || empty($term) || empty($assessment_type) || empty($score) || empty($max_score)) {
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
                        
                        $query = "UPDATE academic_records SET student_id = :student_id, subject = :subject, term = :term, 
                                 academic_year = :academic_year, assessment_type = :assessment_type, score = :score, 
                                 max_score = :max_score, grade = :grade, remarks = :remarks WHERE id = :id";
                        $stmt = $db->prepare($query);
                        $stmt->bindParam(':student_id', $student_id);
                        $stmt->bindParam(':subject', $subject);
                        $stmt->bindParam(':term', $term);
                        $stmt->bindParam(':academic_year', $academic_year);
                        $stmt->bindParam(':assessment_type', $assessment_type);
                        $stmt->bindParam(':score', $score);
                        $stmt->bindParam(':max_score', $max_score);
                        $stmt->bindParam(':grade', $grade);
                        $stmt->bindParam(':remarks', $remarks);
                        $stmt->bindParam(':id', $id);
                        $stmt->execute();
                        $message = 'Academic record updated successfully!';
                    } catch(PDOException $e) {
                        $error = 'Error updating record: ' . $e->getMessage();
                    }
                }
                break;
                
            case 'delete_record':
                $id = $_POST['record_id'];
                try {
                    $query = "DELETE FROM academic_records WHERE id = :id";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':id', $id);
                    $stmt->execute();
                    $message = 'Academic record deleted successfully!';
                } catch(PDOException $e) {
                    $error = 'Error deleting record: ' . $e->getMessage();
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

// Get students for dropdown (only from teacher's branch)
$students_query = "SELECT id, admission_number, full_name, class FROM students WHERE branch_id = :branch_id AND is_active = 1 ORDER BY full_name";
$students_stmt = $db->prepare($students_query);
$students_stmt->bindParam(':branch_id', $branch_id);
$students_stmt->execute();
$students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);

// Build query for academic records
$where_clause = "WHERE ar.teacher_id = :teacher_id";
$params = [':teacher_id' => $teacher_id];

// Apply filters
$filter_student = isset($_GET['student_filter']) ? $_GET['student_filter'] : '';
$filter_subject = isset($_GET['subject_filter']) ? $_GET['subject_filter'] : '';
$filter_term = isset($_GET['term_filter']) ? $_GET['term_filter'] : '';
$filter_year = isset($_GET['year_filter']) ? $_GET['year_filter'] : '';

if (!empty($filter_student)) {
    $where_clause .= " AND ar.student_id = :student_id";
    $params[':student_id'] = $filter_student;
}
if (!empty($filter_subject)) {
    $where_clause .= " AND ar.subject LIKE :subject";
    $params[':subject'] = '%' . $filter_subject . '%';
}
if (!empty($filter_term)) {
    $where_clause .= " AND ar.term = :term";
    $params[':term'] = $filter_term;
}
if (!empty($filter_year)) {
    $where_clause .= " AND ar.academic_year = :academic_year";
    $params[':academic_year'] = $filter_year;
}

// Get academic records
$query = "SELECT ar.*, s.admission_number, s.full_name as student_name, s.class, 
          u.full_name as teacher_name FROM academic_records ar 
          LEFT JOIN students s ON ar.student_id = s.id 
          LEFT JOIN users u ON ar.teacher_id = u.id 
          $where_clause 
          ORDER BY ar.created_at DESC";
$stmt = $db->prepare($query);
foreach ($params as $param => $value) {
    $stmt->bindValue($param, $value);
}
$stmt->execute();
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get record for editing
$editing_record = null;
if (isset($_GET['edit'])) {
    $edit_id = $_GET['edit'];
    $query = "SELECT * FROM academic_records WHERE id = :id AND teacher_id = :teacher_id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':id', $edit_id);
    $stmt->bindParam(':teacher_id', $teacher_id);
    $stmt->execute();
    $editing_record = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Get current term and academic year
$current_term = get_current_term();
$current_academic_year = get_current_academic_year();

// Get unique subjects for filter
$subjects_query = "SELECT DISTINCT subject FROM academic_records WHERE teacher_id = :teacher_id ORDER BY subject";
$subjects_stmt = $db->prepare($subjects_query);
$subjects_stmt->bindParam(':teacher_id', $teacher_id);
$subjects_stmt->execute();
$subjects = $subjects_stmt->fetchAll(PDO::FETCH_COLUMN);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Academic Records - <?php echo APP_NAME; ?></title>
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
            <a class="nav-link" href="finances_director.php"><i class="fas fa-money-bill-wave"></i> Finances</a>
            <a class="nav-link" href="payments.php"><i class="fas fa-receipt"></i> Payments</a>
            <a class="nav-link" href="budget.php"><i class="fas fa-chart-pie"></i> Budget</a>
            <a class="nav-link active" href="academic_director.php"><i class="fas fa-chart-line"></i> Academic</a>
            <div class="mt-auto">
                <a class="nav-link text-danger" href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>
    </nav>
    <nav class="navbar navbar-expand-lg navbar-dark navbar-custom">
        <div class="container-fluid">
            <button class="btn btn-outline-light d-lg-none me-2 mobile-menu-btn" type="button" onclick="toggleMobileSidebar()" aria-label="Open navigation"><i class="fas fa-bars"></i></button>
            <span class="navbar-brand mb-0 h1"><i class="fas fa-chart-line me-2"></i>Academic Records</span>
            <span class="navbar-text text-white"><i class="fas fa-user"></i> <?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
    <div class="container-fluid">
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2>Academic Records</h2>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addRecordModal">
                        <i class="fas fa-plus"></i> Add Record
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

                <!-- Filters -->
                <div class="card mb-4">
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-3">
                                <label for="student_filter" class="form-label">Filter by Student</label>
                                <select class="form-control" id="student_filter" name="student_filter" onchange="this.form.submit()">
                                    <option value="">All Students</option>
                                    <?php foreach ($students as $student): ?>
                                        <option value="<?php echo $student['id']; ?>" <?php echo ($filter_student == $student['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($student['full_name'] . ' - ' . $student['class']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label for="subject_filter" class="form-label">Filter by Subject</label>
                                <select class="form-control" id="subject_filter" name="subject_filter" onchange="this.form.submit()">
                                    <option value="">All Subjects</option>
                                    <?php foreach ($subjects as $subject): ?>
                                        <option value="<?php echo $subject; ?>" <?php echo ($filter_subject == $subject) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($subject); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label for="term_filter" class="form-label">Filter by Term</label>
                                <select class="form-control" id="term_filter" name="term_filter" onchange="this.form.submit()">
                                    <option value="">All Terms</option>
                                    <option value="First Term" <?php echo ($filter_term == 'First Term') ? 'selected' : ''; ?>>First Term</option>
                                    <option value="Second Term" <?php echo ($filter_term == 'Second Term') ? 'selected' : ''; ?>>Second Term</option>
                                    <option value="Third Term" <?php echo ($filter_term == 'Third Term') ? 'selected' : ''; ?>>Third Term</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label for="year_filter" class="form-label">Filter by Year</label>
                                <input type="text" class="form-control" id="year_filter" name="year_filter" 
                                       value="<?php echo htmlspecialchars($filter_year); ?>" placeholder="e.g., 2023/2024" onchange="this.form.submit()">
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Summary Cards -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card bg-primary text-white">
                            <div class="card-body">
                                <h5 class="card-title">Total Records</h5>
                                <h3><?php echo count($records); ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-success text-white">
                            <div class="card-body">
                                <h5 class="card-title">Average Score</h5>
                                <h3><?php 
                                    if (!empty($records)) {
                                        $total_score = array_sum(array_column($records, 'score'));
                                        $total_max = array_sum(array_column($records, 'max_score'));
                                        $avg_percentage = ($total_score / $total_max) * 100;
                                        echo round($avg_percentage, 1) . '%';
                                    } else {
                                        echo '0%';
                                    }
                                ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-info text-white">
                            <div class="card-body">
                                <h5 class="card-title">Students Assessed</h5>
                                <h3><?php echo count(array_unique(array_column($records, 'student_id'))); ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-warning text-dark">
                            <div class="card-body">
                                <h5 class="card-title">Subjects</h5>
                                <h3><?php echo count($subjects); ?></h3>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Records Table -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Academic Records</h5>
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
                                        <th>Subject</th>
                                        <th>Assessment Type</th>
                                        <th>Score</th>
                                        <th>Grade</th>
                                        <th>Term/Year</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($records as $record): ?>
                                        <tr>
                                            <td><?php echo date('M d, Y', strtotime($record['created_at'])); ?></td>
                                            <td><strong><?php echo htmlspecialchars($record['student_name']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($record['admission_number']); ?></td>
                                            <td><?php echo htmlspecialchars($record['class']); ?></td>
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
                                                <span class="badge bg-<?php 
                                                    echo ($record['grade'] == 'A+' || $record['grade'] == 'A') ? 'success' : 
                                                         (($record['grade'] == 'B+' || $record['grade'] == 'B') ? 'primary' : 
                                                         (($record['grade'] == 'C+' || $record['grade'] == 'C') ? 'info' : 
                                                         (($record['grade'] == 'D+' || $record['grade'] == 'D') ? 'warning' : 'danger'))); 
                                                ?>">
                                                    <?php echo htmlspecialchars($record['grade']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <small>
                                                    <?php echo htmlspecialchars($record['term']); ?><br>
                                                    <?php echo htmlspecialchars($record['academic_year']); ?>
                                                </small>
                                            </td>
                                            <td>
                                                <button class="btn btn-sm btn-outline-primary" 
                                                        onclick="editRecord(<?php echo $record['id']; ?>)">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button class="btn btn-sm btn-outline-danger" 
                                                        onclick="deleteRecord(<?php echo $record['id']; ?>)">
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
    </div><!-- /main-content -->

    <!-- Add Record Modal -->
    <div class="modal fade" id="addRecordModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add Academic Record</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add_record">
                        <div class="row">
                            <div class="col-md-6">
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
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="subject" class="form-label">Subject *</label>
                                    <input type="text" class="form-control" id="subject" name="subject" required>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="assessment_type" class="form-label">Assessment Type *</label>
                                    <select class="form-control" id="assessment_type" name="assessment_type" required>
                                        <option value="">Select Type</option>
                                        <option value="test">Test</option>
                                        <option value="exam">Exam</option>
                                        <option value="assignment">Assignment</option>
                                        <option value="project">Project</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="score" class="form-label">Score *</label>
                                    <input type="number" class="form-control" id="score" name="score" step="0.1" min="0" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="max_score" class="form-label">Max Score *</label>
                                    <input type="number" class="form-control" id="max_score" name="max_score" step="0.1" min="1" required>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="term" class="form-label">Term *</label>
                                    <select class="form-control" id="term" name="term" required>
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
                            <label for="remarks" class="form-label">Remarks</label>
                            <textarea class="form-control" id="remarks" name="remarks" rows="3"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add Record</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Record Modal -->
    <div class="modal fade" id="editRecordModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Academic Record</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="" id="editRecordForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="edit_record">
                        <input type="hidden" name="record_id" id="edit_record_id">
                        <div class="row">
                            <div class="col-md-6">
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
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_subject" class="form-label">Subject *</label>
                                    <input type="text" class="form-control" id="edit_subject" name="subject" required>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_assessment_type" class="form-label">Assessment Type *</label>
                                    <select class="form-control" id="edit_assessment_type" name="assessment_type" required>
                                        <option value="">Select Type</option>
                                        <option value="test">Test</option>
                                        <option value="exam">Exam</option>
                                        <option value="assignment">Assignment</option>
                                        <option value="project">Project</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_score" class="form-label">Score *</label>
                                    <input type="number" class="form-control" id="edit_score" name="score" step="0.1" min="0" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_max_score" class="form-label">Max Score *</label>
                                    <input type="number" class="form-control" id="edit_max_score" name="max_score" step="0.1" min="1" required>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_term" class="form-label">Term *</label>
                                    <select class="form-control" id="edit_term" name="term" required>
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
                            <label for="edit_remarks" class="form-label">Remarks</label>
                            <textarea class="form-control" id="edit_remarks" name="remarks" rows="3"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Record</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteRecordModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Confirm Delete</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete this academic record?</p>
                    <p class="text-danger">This action cannot be undone.</p>
                </div>
                <form method="POST" action="" id="deleteRecordForm">
                    <input type="hidden" name="action" value="delete_record">
                    <input type="hidden" name="record_id" id="delete_record_id">
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Delete Record</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/mobile.js"></script>
    <script>
        function editRecord(id) {
            const records = <?php echo json_encode($records); ?>;
            const record = records.find(r => r.id == id);
            
            if (record) {
                document.getElementById('edit_record_id').value = record.id;
                document.getElementById('edit_student_id').value = record.student_id;
                document.getElementById('edit_subject').value = record.subject;
                document.getElementById('edit_assessment_type').value = record.assessment_type;
                document.getElementById('edit_score').value = record.score;
                document.getElementById('edit_max_score').value = record.max_score;
                document.getElementById('edit_term').value = record.term;
                document.getElementById('edit_academic_year').value = record.academic_year;
                document.getElementById('edit_remarks').value = record.remarks || '';
                
                new bootstrap.Modal(document.getElementById('editRecordModal')).show();
            }
        }

        function deleteRecord(id) {
            document.getElementById('delete_record_id').value = id;
            new bootstrap.Modal(document.getElementById('deleteRecordModal')).show();
        }

        // Set default values for new record
        document.getElementById('term').value = '<?php echo $current_term; ?>';
        document.getElementById('academic_year').value = '<?php echo $current_academic_year; ?>';
    </script>
</body>
</html>

