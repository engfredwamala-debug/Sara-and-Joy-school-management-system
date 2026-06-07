<?php
// Debug script to check modal functionality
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
    <title>Debug Modal Issue</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .debug-info { 
            background: #f8f9fa; 
            border: 1px solid #dee2e6; 
            padding: 15px; 
            margin: 10px 0; 
            border-radius: 5px; 
        }
        .modal { z-index: 99999 !important; }
        .modal-backdrop { z-index: 99998 !important; }
    </style>
</head>
<body>
    <div class="container mt-4">
        <h2>Debug Modal Issue</h2>
        
        <div class="debug-info">
            <h5>Step 1: Check Bootstrap Loading</h5>
            <p>Bootstrap should be loaded: <span id="bootstrap-status">Checking...</span></p>
        </div>
        
        <div class="debug-info">
            <h5>Step 2: Test Modal Element</h5>
            <p>Modal element found: <span id="modal-status">Checking...</span></p>
        </div>
        
        <?php if ($student): ?>
        <div class="debug-info">
            <h5>Step 3: Test Student Data</h5>
            <p>Student found: <strong><?php echo htmlspecialchars($student['full_name']); ?></strong> (ID: <?php echo $student['id']; ?>)</p>
            <button class="btn btn-primary btn-lg" onclick="debugViewModal(<?php echo $student['id']; ?>)">
                <i class="fas fa-eye"></i> Debug View Modal
            </button>
        </div>
        <?php endif; ?>
        
        <div class="debug-info">
            <h5>Step 4: Modal Status</h5>
            <div id="debug-results">
                Click the button above to test modal functionality...
            </div>
        </div>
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

        // Check if Bootstrap is loaded
        document.addEventListener('DOMContentLoaded', function() {
            const bootstrapStatus = document.getElementById('bootstrap-status');
            const modalStatus = document.getElementById('modal-status');
            
            if (typeof bootstrap !== 'undefined') {
                bootstrapStatus.textContent = '✅ Loaded';
                bootstrapStatus.style.color = 'green';
            } else {
                bootstrapStatus.textContent = '❌ Not Loaded';
                bootstrapStatus.style.color = 'red';
            }
            
            const modalElement = document.getElementById('viewStudentModal');
            if (modalElement) {
                modalStatus.textContent = '✅ Found';
                modalStatus.style.color = 'green';
            } else {
                modalStatus.textContent = '❌ Not Found';
                modalStatus.style.color = 'red';
            }
        });

        function debugViewModal(id) {
            console.log('=== DEBUG VIEW MODAL START ===');
            console.log('Student ID:', id);
            
            const debugResults = document.getElementById('debug-results');
            debugResults.innerHTML = '<div class="alert alert-info">Testing modal functionality...</div>';
            
            const students = <?php echo json_encode($students); ?>;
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
                
                debugResults.innerHTML = '<div class="alert alert-warning">Attempting to show modal...</div>';
                
                // Check modal element
                const viewModalElement = document.getElementById('viewStudentModal');
                console.log('Modal element:', viewModalElement);
                console.log('Modal element classes:', viewModalElement.className);
                console.log('Modal element style:', viewModalElement.style.cssText);
                
                try {
                    console.log('Creating Bootstrap modal...');
                    const modal = new bootstrap.Modal(viewModalElement);
                    console.log('Modal instance created:', modal);
                    
                    modal.show();
                    console.log('Modal show() called');
                    
                    // Check if modal is actually visible
                    setTimeout(() => {
                        const isVisible = viewModalElement.classList.contains('show');
                        const hasBackdrop = document.querySelector('.modal-backdrop');
                        console.log('Modal visible:', isVisible);
                        console.log('Backdrop exists:', hasBackdrop);
                        console.log('Modal display:', viewModalElement.style.display);
                        console.log('Body classes:', document.body.className);
                        
                        if (isVisible && hasBackdrop) {
                            debugResults.innerHTML = '<div class="alert alert-success">✅ SUCCESS: Modal is visible and working!</div>';
                        } else {
                            debugResults.innerHTML = '<div class="alert alert-danger">❌ ISSUE: Modal not visible or no backdrop</div>';
                        }
                    }, 500);
                    
                } catch (error) {
                    console.error('Bootstrap modal error:', error);
                    debugResults.innerHTML = '<div class="alert alert-danger">❌ ERROR: ' + error.message + '</div>';
                }
            } else {
                debugResults.innerHTML = '<div class="alert alert-danger">❌ ERROR: Student not found with ID ' + id + '</div>';
            }
        }
    </script>
</body>
</html>
