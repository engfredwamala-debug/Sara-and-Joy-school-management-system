<?php
require_once 'config.php';

// Check if user is logged in
if (!is_logged_in()) {
    echo '<div class="alert alert-danger">Access denied. Please login.</div>';
    exit;
}

$student_id = $_GET['student_id'] ?? 0;
$teacher_id = $_SESSION['user_id'];

if (empty($student_id)) {
    echo '<div class="alert alert-danger">Student ID is required.</div>';
    exit;
}

$database = new Database();
$db = $database->connect();

// Get student information
$student_query = "SELECT * FROM students WHERE id = :student_id";
$student_stmt = $db->prepare($student_query);
$student_stmt->bindParam(':student_id', $student_id);
$student_stmt->execute();
$student = $student_stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    echo '<div class="alert alert-danger">Student not found.</div>';
    exit;
}

// Get academic records for this student by this teacher
$records_query = "SELECT * FROM academic_records WHERE student_id = :student_id AND teacher_id = :teacher_id ORDER BY created_at DESC";
$records_stmt = $db->prepare($records_query);
$records_stmt->bindParam(':student_id', $student_id);
$records_stmt->bindParam(':teacher_id', $teacher_id);
$records_stmt->execute();
$records = $records_stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate statistics
$total_records = count($records);
$total_score = array_sum(array_column($records, 'score'));
$total_max_score = array_sum(array_column($records, 'max_score'));
$average_percentage = $total_max_score > 0 ? round(($total_score / $total_max_score) * 100, 1) : 0;

// Group records by subject
$subject_stats = [];
foreach ($records as $record) {
    $subject = $record['subject'];
    if (!isset($subject_stats[$subject])) {
        $subject_stats[$subject] = [
            'count' => 0,
            'total_score' => 0,
            'total_max_score' => 0
        ];
    }
    $subject_stats[$subject]['count']++;
    $subject_stats[$subject]['total_score'] += $record['score'];
    $subject_stats[$subject]['total_max_score'] += $record['max_score'];
}

foreach ($subject_stats as $subject => &$stats) {
    $stats['average'] = $stats['total_max_score'] > 0 ? round(($stats['total_score'] / $stats['total_max_score']) * 100, 1) : 0;
}
?>

<div class="student-info mb-4">
    <div class="row">
        <div class="col-md-6">
            <h6>Student Information</h6>
            <p><strong>Name:</strong> <?php echo htmlspecialchars($student['full_name']); ?></p>
            <p><strong>Admission No.:</strong> <?php echo htmlspecialchars($student['admission_number']); ?></p>
            <p><strong>Class:</strong> <?php echo htmlspecialchars($student['class'] . ($student['section'] ? ' - ' . $student['section'] : '')); ?></p>
        </div>
        <div class="col-md-6">
            <h6>Performance Summary</h6>
            <p><strong>Total Records:</strong> <?php echo $total_records; ?></p>
            <p><strong>Average Score:</strong> <?php echo $average_percentage; ?>%</p>
            <p><strong>Subjects:</strong> <?php echo count($subject_stats); ?></p>
        </div>
    </div>
</div>

<?php if (!empty($subject_stats)): ?>
    <div class="subject-performance mb-4">
        <h6>Subject Performance</h6>
        <div class="table-responsive">
            <table class="table table-sm">
                <thead>
                    <tr>
                        <th>Subject</th>
                        <th>Records</th>
                        <th>Average</th>
                        <th>Grade</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($subject_stats as $subject => $stats): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($subject); ?></td>
                            <td><?php echo $stats['count']; ?></td>
                            <td><?php echo $stats['average']; ?>%</td>
                            <td>
                                <span class="badge bg-<?php 
                                    echo $stats['average'] >= 70 ? 'success' : 
                                         ($stats['average'] >= 50 ? 'warning' : 'danger'); 
                                ?>">
                                    <?php 
                                    if ($stats['average'] >= 90) echo 'A+';
                                    elseif ($stats['average'] >= 85) echo 'A';
                                    elseif ($stats['average'] >= 80) echo 'B+';
                                    elseif ($stats['average'] >= 75) echo 'B';
                                    elseif ($stats['average'] >= 70) echo 'C+';
                                    elseif ($stats['average'] >= 65) echo 'C';
                                    elseif ($stats['average'] >= 60) echo 'D+';
                                    elseif ($stats['average'] >= 55) echo 'D';
                                    elseif ($stats['average'] >= 50) echo 'E';
                                    else echo 'F';
                                    ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($records)): ?>
    <div class="records-list">
        <h6>Recent Academic Records</h6>
        <div class="table-responsive">
            <table class="table table-sm">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Subject</th>
                        <th>Type</th>
                        <th>Score</th>
                        <th>Grade</th>
                        <th>Term/Year</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (array_slice($records, 0, 10) as $record): ?>
                        <tr>
                            <td><?php echo date('M d, Y', strtotime($record['created_at'])); ?></td>
                            <td><?php echo htmlspecialchars($record['subject']); ?></td>
                            <td><?php echo ucfirst($record['assessment_type']); ?></td>
                            <td>
                                <?php echo $record['score']; ?>/<?php echo $record['max_score']; ?>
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
                            <td><?php echo htmlspecialchars($record['remarks'] ?? 'N/A'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <?php if (count($records) > 10): ?>
            <div class="text-center mt-3">
                <small class="text-muted">Showing first 10 records. Total records: <?php echo count($records); ?></small>
            </div>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="alert alert-info">
        <i class="fas fa-info-circle"></i> No academic records found for this student.
    </div>
<?php endif; ?>
