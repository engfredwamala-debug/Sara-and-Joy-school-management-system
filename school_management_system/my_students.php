<?php
require_once 'config.php';

// Check if user is Teacher
check_role('teacher');

$branch_id = get_user_branch();
$teacher_id = $_SESSION['user_id'];

$database = new Database();
$db = $database->connect();

$message = '';
$error = '';

// Build query for students (only from teacher's branch)
$where_clause = "WHERE branch_id = :branch_id AND is_active = 1";
$params = [':branch_id' => $branch_id];

// Apply filters
$filter_class = isset($_GET['class_filter']) ? $_GET['class_filter'] : '';
$filter_search = isset($_GET['search']) ? $_GET['search'] : '';

if (!empty($filter_class)) {
    $where_clause .= " AND class LIKE :class";
    $params[':class'] = '%' . $filter_class . '%';
}
if (!empty($filter_search)) {
    $where_clause .= " AND (full_name LIKE :search OR admission_number LIKE :search)";
    $params[':search'] = '%' . $filter_search . '%';
}

// Get students
$query = "SELECT * FROM students $where_clause ORDER BY full_name";
$stmt = $db->prepare($query);
foreach ($params as $param => $value) {
    $stmt->bindValue($param, $value);
}
$stmt->execute();
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get unique classes for filter
$classes_query = "SELECT DISTINCT class FROM students WHERE branch_id = :branch_id AND is_active = 1 ORDER BY class";
$classes_stmt = $db->prepare($classes_query);
$classes_stmt->bindParam(':branch_id', $branch_id);
$classes_stmt->execute();
$classes = $classes_stmt->fetchAll(PDO::FETCH_COLUMN);

// Get academic records summary for each student
foreach ($students as &$student) {
    $records_query = "SELECT COUNT(*) as count, AVG(score/max_score * 100) as avg_score 
                     FROM academic_records WHERE student_id = :student_id AND teacher_id = :teacher_id";
    $records_stmt = $db->prepare($records_query);
    $records_stmt->bindParam(':student_id', $student['id']);
    $records_stmt->bindParam(':teacher_id', $teacher_id);
    $records_stmt->execute();
    $records_summary = $records_stmt->fetch(PDO::FETCH_ASSOC);
    
    $student['records_count'] = $records_summary['count'];
    $student['avg_score'] = $records_summary['avg_score'] ? round($records_summary['avg_score'], 1) : 0;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Students - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php"><?php echo APP_NAME; ?></a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="dashboard.php">Dashboard</a>
                <a class="nav-link" href="academic_records.php">Academic Records</a>
                <a class="nav-link" href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2>My Students</h2>
                    <a href="academic_records.php" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Add Academic Record
                    </a>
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
                            <div class="col-md-4">
                                <label for="search" class="form-label">Search Students</label>
                                <input type="text" class="form-control" id="search" name="search" 
                                       value="<?php echo htmlspecialchars($filter_search); ?>" 
                                       placeholder="Search by name or admission number">
                            </div>
                            <div class="col-md-4">
                                <label for="class_filter" class="form-label">Filter by Class</label>
                                <select class="form-control" id="class_filter" name="class_filter" onchange="this.form.submit()">
                                    <option value="">All Classes</option>
                                    <?php foreach ($classes as $class): ?>
                                        <option value="<?php echo $class; ?>" <?php echo ($filter_class == $class) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($class); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label for="clear_filters" class="form-label">&nbsp;</label>
                                <div>
                                    <a href="my_students.php" class="btn btn-outline-secondary">Clear Filters</a>
                                    <button type="submit" class="btn btn-primary">Apply Filters</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Summary Cards -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card bg-primary text-white">
                            <div class="card-body">
                                <h5 class="card-title">Total Students</h5>
                                <h3><?php echo count($students); ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-success text-white">
                            <div class="card-body">
                                <h5 class="card-title">Students Assessed</h5>
                                <h3><?php 
                                    $assessed_students = array_filter($students, function($s) { return $s['records_count'] > 0; });
                                    echo count($assessed_students); 
                                ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-info text-white">
                            <div class="card-body">
                                <h5 class="card-title">Total Records</h5>
                                <h3><?php echo array_sum(array_column($students, 'records_count')); ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-warning text-dark">
                            <div class="card-body">
                                <h5 class="card-title">Class Average</h5>
                                <h3><?php 
                                    $total_avg = array_sum(array_column($students, 'avg_score'));
                                    $count_avg = count(array_filter($students, function($s) { return $s['avg_score'] > 0; }));
                                    echo $count_avg > 0 ? round($total_avg / $count_avg, 1) . '%' : '0%';
                                ?></h3>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Students Table -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Student List</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Admission No.</th>
                                        <th>Full Name</th>
                                        <th>Class</th>
                                        <th>Gender</th>
                                        <th>Parent Name</th>
                                        <th>Parent Phone</th>
                                        <th>Records</th>
                                        <th>Average Score</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($students as $student): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($student['admission_number']); ?></td>
                                            <td><strong><?php echo htmlspecialchars($student['full_name']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($student['class'] . ($student['section'] ? ' - ' . $student['section'] : '')); ?></td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $student['gender'] == 'male' ? 'primary' : 
                                                         ($student['gender'] == 'female' ? 'danger' : 'secondary'); 
                                                ?>">
                                                    <?php echo ucfirst($student['gender']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo htmlspecialchars($student['parent_name'] ?? 'N/A'); ?></td>
                                            <td><?php echo htmlspecialchars($student['parent_phone'] ?? 'N/A'); ?></td>
                                            <td>
                                                <span class="badge bg-info"><?php echo $student['records_count']; ?></span>
                                            </td>
                                            <td>
                                                <?php if ($student['avg_score'] > 0): ?>
                                                    <span class="badge bg-<?php 
                                                        echo $student['avg_score'] >= 70 ? 'success' : 
                                                             ($student['avg_score'] >= 50 ? 'warning' : 'danger'); 
                                                    ?>">
                                                        <?php echo $student['avg_score']; ?>%
                                                    </span>
                                                <?php else: ?>
                                                    <span class="text-muted">N/A</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <button class="btn btn-sm btn-outline-primary" 
                                                        onclick="viewStudentRecords(<?php echo $student['id']; ?>, '<?php echo htmlspecialchars($student['full_name']); ?>')">
                                                    <i class="fas fa-chart-line"></i> View Records
                                                </button>
                                                <button class="btn btn-sm btn-outline-success" 
                                                        onclick="addRecordForStudent(<?php echo $student['id']; ?>, '<?php echo htmlspecialchars($student['full_name']); ?>')">
                                                    <i class="fas fa-plus"></i> Add Record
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

    <!-- Student Records Modal -->
    <div class="modal fade" id="studentRecordsModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Academic Records - <span id="student_name"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="student_records_content">
                        <div class="text-center">
                            <div class="spinner"></div>
                            <p>Loading academic records...</p>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function viewStudentRecords(studentId, studentName) {
            document.getElementById('student_name').textContent = studentName;
            document.getElementById('student_records_content').innerHTML = `
                <div class="text-center">
                    <div class="spinner"></div>
                    <p>Loading academic records...</p>
                </div>
            `;
            
            // Load student records via AJAX
            fetch(`get_student_records.php?student_id=${studentId}`)
                .then(response => response.text())
                .then(html => {
                    document.getElementById('student_records_content').innerHTML = html;
                })
                .catch(error => {
                    document.getElementById('student_records_content').innerHTML = `
                        <div class="alert alert-danger">
                            Error loading academic records. Please try again.
                        </div>
                    `;
                });
            
            new bootstrap.Modal(document.getElementById('studentRecordsModal')).show();
        }

        function addRecordForStudent(studentId, studentName) {
            // Redirect to academic records page with pre-filled student
            window.location.href = `academic_records.php?student_id=${studentId}&student_name=${encodeURIComponent(studentName)}`;
        }
    </script>
</body>
</html>
