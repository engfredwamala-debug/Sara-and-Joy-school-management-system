<?php
// Simple test to check if view student functionality works
require_once 'config.php';

// Check if user is Director
check_role('director');

$database = new Database();
$db = $database->connect();

// Get a sample student for testing
$query = "SELECT s.*, b.name as branch_name FROM students s 
          LEFT JOIN branches b ON s.branch_id = b.id 
          LIMIT 1";
$stmt = $db->prepare($query);
$stmt->execute();
$student = $stmt->fetch(PDO::FETCH_ASSOC);

// Get all students for the viewStudent function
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
    <title>Test View Student Functionality</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-4">
        <h2>Test View Student Functionality</h2>
        
        <?php if ($student): ?>
        <div class="alert alert-info">
            <h5>Sample Student Found:</h5>
            <p><strong>Name:</strong> <?php echo htmlspecialchars($student['full_name']); ?></p>
            <p><strong>ID:</strong> <?php echo $student['id']; ?></p>
            <p><button class="btn btn-primary" onclick="testViewStudent(<?php echo $student['id']; ?>)">
                <i class="fas fa-eye"></i> Click to Test View Function
            </button></p>
        </div>
        <?php else: ?>
        <div class="alert alert-warning">
            <h5>No Students Found</h5>
            <p>Please add some students to the database first.</p>
        </div>
        <?php endif; ?>
        
        <div class="mt-4">
            <h4>Test Results:</h4>
            <div id="testResults" class="alert alert-secondary">
                Click the "Test View Function" button above to test the view student functionality.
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
                    <button type="button" class="btn btn-primary" onclick="editStudentFromView()">
                        <i class="fas fa-edit"></i> Edit Student
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let currentViewingStudentId = null;

        const students = <?php echo json_encode($students); ?>;

        function testViewStudent(id) {
            console.log('=== TESTING VIEW STUDENT FUNCTION ===');
            console.log('Student ID:', id);
            
            // Update test results
            document.getElementById('testResults').innerHTML = '<div class="alert alert-info">Testing viewStudent(' + id + ') function...</div>';
            
            // Clean up any existing backdrop
            document.querySelectorAll('.modal-backdrop').forEach(backdrop => backdrop.remove());
            document.body.classList.remove('modal-open');
            
            const student = students.find(s => s.id == id);
            console.log('Found student:', student);
            
            if (student) {
                currentViewingStudentId = id;
                
                // Format student details HTML
                const detailsHTML = `
                    <div class="row">
                        <div class="col-md-6">
                            <h6 class="text-primary">Personal Information</h6>
                            <table class="table table-sm">
                                <tr><td><strong>Admission No:</strong></td><td>${student.admission_number || 'N/A'}</td></tr>
                                <tr><td><strong>Full Name:</strong></td><td>${student.full_name || 'N/A'}</td></tr>
                                <tr><td><strong>Date of Birth:</strong></td><td>${student.date_of_birth || 'N/A'}</td></tr>
                                <tr><td><strong>Age:</strong></td><td>${student.age || 'N/A'}</td></tr>
                                <tr><td><strong>Gender:</strong></td><td>${student.gender ? student.gender.charAt(0).toUpperCase() + student.gender.slice(1) : 'N/A'}</td></tr>
                                <tr><td><strong>Address:</strong></td><td>${student.address || 'N/A'}</td></tr>
                                <tr><td><strong>Place of Residence:</strong></td><td>${student.place_of_residence || 'N/A'}</td></tr>
                                <tr><td><strong>Tribe/Nationality:</strong></td><td>${student.tribe_nationality || 'N/A'}</td></tr>
                                <tr><td><strong>Religion:</strong></td><td>${student.religion || 'N/A'}</td></tr>
                            </table>
                        </div>
                        <div class="col-md-6">
                            <h6 class="text-primary">Academic Information</h6>
                            <table class="table table-sm">
                                <tr><td><strong>Class:</strong></td><td>${student.class || 'N/A'}${student.section ? ' - ' + student.section : ''}</td></tr>
                                <tr><td><strong>Admission Date:</strong></td><td>${student.admission_date || 'N/A'}</td></tr>
                                <tr><td><strong>Branch:</strong></td><td>${student.branch_name || 'N/A'}</td></tr>
                                <tr><td><strong>Status:</strong></td><td><span class="badge bg-${student.is_active ? 'success' : 'secondary'}">${student.is_active ? 'Active' : 'Inactive'}</span></td></tr>
                            </table>
                        </div>
                    </div>
                    <div class="row mt-3">
                        <div class="col-md-6">
                            <h6 class="text-primary">Father's Details</h6>
                            <table class="table table-sm">
                                <tr><td><strong>Name:</strong></td><td>${student.parent_name || 'N/A'}</td></tr>
                                <tr><td><strong>Phone:</strong></td><td>${student.parent_phone || 'N/A'}</td></tr>
                                <tr><td><strong>Occupation:</strong></td><td>${student.parent_occupation || 'N/A'}</td></tr>
                                <tr><td><strong>Email:</strong></td><td>${student.parent_email || 'N/A'}</td></tr>
                            </table>
                        </div>
                        <div class="col-md-6">
                            <h6 class="text-primary">Mother's Details</h6>
                            <table class="table table-sm">
                                <tr><td><strong>Name:</strong></td><td>${student.mother_name || 'N/A'}</td></tr>
                                <tr><td><strong>Phone:</strong></td><td>${student.mother_phone || 'N/A'}</td></tr>
                                <tr><td><strong>Occupation:</strong></td><td>${student.mother_occupation || 'N/A'}</td></tr>
                            </table>
                        </div>
                    </div>
                `;
                
                document.getElementById('studentDetailsContent').innerHTML = detailsHTML;
                
                // Show modal using Bootstrap
                const viewModalElement = document.getElementById('viewStudentModal');
                console.log('Modal element found:', viewModalElement);
                console.log('Bootstrap available:', typeof bootstrap !== 'undefined');
                
                // Remove any existing backdrops
                document.querySelectorAll('.modal-backdrop').forEach(el => el.remove());
                
                try {
                    const modal = new bootstrap.Modal(viewModalElement);
                    modal.show();
                    console.log('✅ Modal show attempted - should be visible now');
                    document.getElementById('testResults').innerHTML = '<div class="alert alert-success">✅ SUCCESS: Modal opened successfully! Student details should be visible.</div>';
                } catch (error) {
                    console.error('❌ Bootstrap modal error:', error);
                    document.getElementById('testResults').innerHTML = '<div class="alert alert-danger">❌ ERROR: Bootstrap modal failed - ' + error.message + '</div>';
                    // Fallback to jQuery
                    try {
                        $(viewModalElement).modal('show');
                        document.getElementById('testResults').innerHTML = '<div class="alert alert-warning">⚠️ jQuery fallback used</div>';
                    } catch (jqError) {
                        console.error('❌ jQuery modal error:', jqError);
                        document.getElementById('testResults').innerHTML = '<div class="alert alert-danger">❌ ERROR: Both Bootstrap and jQuery failed</div>';
                        // Manual fallback
                        viewModalElement.style.display = 'block';
                        viewModalElement.classList.add('show');
                        document.body.classList.add('modal-open');
                        const backdrop = document.createElement('div');
                        backdrop.className = 'modal-backdrop fade show';
                        document.body.appendChild(backdrop);
                    }
                }
            } else {
                console.error('❌ Student not found with ID:', id);
                document.getElementById('testResults').innerHTML = '<div class="alert alert-danger">❌ ERROR: Student not found with ID ' + id + '</div>';
            }
        }

        function editStudentFromView() {
            if (currentViewingStudentId) {
                // Close view modal first
                const viewModalElement = document.getElementById('viewStudentModal');
                if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    let viewModal = bootstrap.Modal.getInstance(viewModalElement);
                    if (viewModal) {
                        viewModal.hide();
                    }
                }
                
                // Open edit modal
                setTimeout(() => {
                    // This would normally call editStudent() function
                    console.log('Would open edit modal for student:', currentViewingStudentId);
                }, 300);
            }
        }
    </script>
</body>
</html>
