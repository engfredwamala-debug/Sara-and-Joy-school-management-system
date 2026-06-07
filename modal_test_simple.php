<?php
// Simple test to verify modal functionality
require_once 'config.php';
check_role('director');

$database = new Database();
$db = $database->connect();

// Get a sample student
$query = "SELECT s.*, b.name as branch_name FROM students s 
          LEFT JOIN branches b ON s.branch_id = b.id 
          LIMIT 1";
$stmt = $db->prepare($query);
$stmt->execute();
$student = $stmt->fetch(PDO::FETCH_ASSOC);

// Get all students for the view function
$students_query = "SELECT s.*, b.name as branch_name FROM students s 
                 LEFT JOIN branches b ON s.branch_id = b.id 
                 ORDER BY s.full_name";
$students_stmt = $db->prepare($students_query);
$students_stmt->execute();
$students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modal Test - Simplified</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .modal { z-index: 9999 !important; }
        .modal-backdrop { z-index: 9998 !important; }
    </style>
</head>
<body>
    <div class="container mt-4">
        <h2>Simplified Modal Test</h2>
        
        <?php if ($student): ?>
        <div class="alert alert-success">
            <h5>Student Found: <?php echo htmlspecialchars($student['full_name']); ?></h5>
            <p><strong>Click the button below to test the view modal:</strong></p>
            <button class="btn btn-primary btn-lg" onclick="testViewModal(<?php echo $student['id']; ?>)">
                <i class="fas fa-eye"></i> Test View Modal
            </button>
        </div>
        <?php else: ?>
        <div class="alert alert-warning">
            <h5>No Students Found</h5>
            <p>Please add students to test modal functionality.</p>
        </div>
        <?php endif; ?>
    </div>

    <!-- View Student Details Modal -->
    <div class="modal fade" id="viewStudentModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Student Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="studentDetailsContent">
                        <!-- Student details will be loaded here -->
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary">
                        <i class="fas fa-edit"></i> Edit Student
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const students = <?php echo json_encode($students); ?>;
        let currentViewingStudentId = null;

        function testViewModal(id) {
            console.log('=== TESTING SIMPLIFIED MODAL ===');
            console.log('Student ID:', id);
            
            const student = students.find(s => s.id == id);
            console.log('Found student:', student);
            
            if (student) {
                currentViewingStudentId = id;
                
                // Simple details HTML
                const detailsHTML = `
                    <div class="text-center">
                        <h4>${student.full_name || 'N/A'}</h4>
                        <p><strong>Admission No:</strong> ${student.admission_number || 'N/A'}</p>
                        <p><strong>Class:</strong> ${student.class || 'N/A'}</p>
                        <p><strong>Branch:</strong> ${student.branch_name || 'N/A'}</p>
                    </div>
                `;
                
                document.getElementById('studentDetailsContent').innerHTML = detailsHTML;
                
                // Try to show modal with Bootstrap
                try {
                    console.log('Attempting Bootstrap modal...');
                    const modalElement = document.getElementById('viewStudentModal');
                    const modal = new bootstrap.Modal(modalElement);
                    modal.show();
                    console.log('✅ Bootstrap modal shown successfully');
                } catch (error) {
                    console.error('❌ Bootstrap modal failed:', error);
                    alert('Modal error: ' + error.message);
                }
            } else {
                alert('Student not found with ID: ' + id);
            }
        }
    </script>
</body>
</html>
