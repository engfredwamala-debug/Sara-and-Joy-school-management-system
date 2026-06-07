<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test Student Buttons</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .modal { z-index: 1055; }
        .modal-backdrop { z-index: 1050; }
        .modal-dialog { z-index: 1060; }
        .modal.show { display: block !important; }
        .modal-backdrop.show { display: block !important; }
    </style>
</head>
<body>
    <div class="container mt-5">
        <h2>Student Button Functionality Test</h2>
        
        <div class="alert alert-info">
            <h5>Test Instructions:</h5>
            <p>Click each button below to test the functionality. Each button should:</p>
            <ul>
                <li><strong>View Button:</strong> Open modal with student details populated</li>
                <li><strong>Edit Button:</strong> Open modal with editable form fields</li>
                <li><strong>Delete Button:</strong> Open confirmation modal</li>
            </ul>
        </div>

        <div class="row">
            <div class="col-md-4">
                <div class="card">
                    <div class="card-body text-center">
                        <h5 class="card-title">Test Student 1</h5>
                        <p class="card-text">John Doe - Primary One</p>
                        <button class="btn btn-info btn-sm me-1" onclick="testView(1)">
                            <i class="fas fa-eye"></i> View
                        </button>
                        <button class="btn btn-primary btn-sm me-1" onclick="testEdit(1)">
                            <i class="fas fa-edit"></i> Edit
                        </button>
                        <button class="btn btn-danger btn-sm" onclick="testDelete(1, 'John Doe')">
                            <i class="fas fa-trash"></i> Delete
                        </button>
                    </div>
                </div>
            </div>
            
            <div class="col-md-4">
                <div class="card">
                    <div class="card-body text-center">
                        <h5 class="card-title">Test Student 2</h5>
                        <p class="card-text">Jane Smith - Kinder Two</p>
                        <button class="btn btn-info btn-sm me-1" onclick="testView(2)">
                            <i class="fas fa-eye"></i> View
                        </button>
                        <button class="btn btn-primary btn-sm me-1" onclick="testEdit(2)">
                            <i class="fas fa-edit"></i> Edit
                        </button>
                        <button class="btn btn-danger btn-sm" onclick="testDelete(2, 'Jane Smith')">
                            <i class="fas fa-trash"></i> Delete
                        </button>
                    </div>
                </div>
            </div>
            
            <div class="col-md-4">
                <div class="card">
                    <div class="card-body text-center">
                        <h5 class="card-title">Test Student 3</h5>
                        <p class="card-text">Bob Wilson - Primary Five</p>
                        <button class="btn btn-info btn-sm me-1" onclick="testView(3)">
                            <i class="fas fa-eye"></i> View
                        </button>
                        <button class="btn btn-primary btn-sm me-1" onclick="testEdit(3)">
                            <i class="fas fa-edit"></i> Edit
                        </button>
                        <button class="btn btn-danger btn-sm" onclick="testDelete(3, 'Bob Wilson')">
                            <i class="fas fa-trash"></i> Delete
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-4">
            <h4>Test Results:</h4>
            <div id="testResults"></div>
        </div>
    </div>

    <!-- View Modal -->
    <div class="modal fade" id="viewStudentModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Student Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="studentDetailsForm">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Admission Number</label>
                                    <input type="text" class="form-control" id="view_admission_number" readonly>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Full Name</label>
                                    <input type="text" class="form-control" id="view_full_name" readonly>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Class</label>
                                    <input type="text" class="form-control" id="view_class" readonly>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Branch</label>
                                    <input type="text" class="form-control" id="view_branch_name" readonly>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Gender</label>
                                    <input type="text" class="form-control" id="view_gender" readonly>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Status</label>
                                    <input type="text" class="form-control" id="view_status" readonly>
                                </div>
                            </div>
                        </div>
                    </form>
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

    <!-- Edit Modal -->
    <div class="modal fade" id="editStudentModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Student</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form>
                        <div class="mb-3">
                            <label class="form-label">Full Name</label>
                            <input type="text" class="form-control" id="edit_full_name">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Class</label>
                            <input type="text" class="form-control" id="edit_class">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Branch</label>
                            <select class="form-control" id="edit_branch_id">
                                <option value="1">Paradise Campus</option>
                                <option value="2">Signature Campus</option>
                                <option value="3">Kinder Craze Campus</option>
                            </select>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary">Save Changes</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Delete Modal -->
    <div class="modal fade" id="deleteStudentModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Delete Student</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete student "<span id="delete_student_name"></span>"?</p>
                    <p class="text-danger">This action cannot be undone.</p>
                </div>
                <form id="deleteStudentForm">
                    <input type="hidden" name="action" value="delete_student">
                    <input type="hidden" name="student_id" id="delete_student_id">
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Delete Student</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Test student data
        const testStudents = {
            1: { id: 1, full_name: 'John Doe', admission_number: '2024001', class: 'Primary One', branch_name: 'Signature Campus', gender: 'male', is_active: true },
            2: { id: 2, full_name: 'Jane Smith', admission_number: '2024002', class: 'Kinder Two', branch_name: 'Kinder Craze Campus', gender: 'female', is_active: true },
            3: { id: 3, full_name: 'Bob Wilson', admission_number: '2024003', class: 'Primary Five', branch_name: 'Paradise Campus', gender: 'male', is_active: false }
        };

        let currentViewingStudentId = null;

        function ucfirst(str) {
            if (!str) return str;
            return str.charAt(0).toUpperCase() + str.slice(1).toLowerCase();
        }

        function logResult(test, message, success = true) {
            const resultsDiv = document.getElementById('testResults');
            const alertClass = success ? 'alert-success' : 'alert-danger';
            const timestamp = new Date().toLocaleTimeString();
            resultsDiv.innerHTML += `<div class="alert ${alertClass} alert-dismissible fade show" role="alert">
                <strong>${timestamp} - ${test}:</strong> ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>`;
        }

        function testView(id) {
            try {
                const student = testStudents[id];
                if (!student) {
                    logResult('View Test', `Student ID ${id} not found`, false);
                    return;
                }

                currentViewingStudentId = id;
                
                // Populate view modal fields
                document.getElementById('view_admission_number').value = student.admission_number || 'N/A';
                document.getElementById('view_full_name').value = student.full_name || 'N/A';
                document.getElementById('view_class').value = student.class || 'N/A';
                document.getElementById('view_branch_name').value = student.branch_name || 'N/A';
                document.getElementById('view_gender').value = student.gender ? ucfirst(student.gender) : 'N/A';
                document.getElementById('view_status').value = student.is_active ? 'Active' : 'Inactive';
                
                // Show modal
                const viewModalElement = document.getElementById('viewStudentModal');
                const modal = new bootstrap.Modal(viewModalElement);
                modal.show();
                
                logResult('View Test', `✅ Successfully opened view modal for ${student.full_name}`);
            } catch (error) {
                logResult('View Test', `❌ Error: ${error.message}`, false);
            }
        }

        function testEdit(id) {
            try {
                const student = testStudents[id];
                if (!student) {
                    logResult('Edit Test', `Student ID ${id} not found`, false);
                    return;
                }

                // Populate edit modal fields
                document.getElementById('edit_full_name').value = student.full_name || '';
                document.getElementById('edit_class').value = student.class || '';
                document.getElementById('edit_branch_id').value = student.branch_name.includes('Paradise') ? 1 : (student.branch_name.includes('Signature') ? 2 : 3);
                
                // Show modal
                const editModalElement = document.getElementById('editStudentModal');
                const modal = new bootstrap.Modal(editModalElement);
                modal.show();
                
                logResult('Edit Test', `✅ Successfully opened edit modal for ${student.full_name}`);
            } catch (error) {
                logResult('Edit Test', `❌ Error: ${error.message}`, false);
            }
        }

        function testDelete(id, name) {
            try {
                // Set delete form values
                document.getElementById('delete_student_id').value = id;
                document.getElementById('delete_student_name').textContent = name;
                
                // Show modal
                const deleteModalElement = document.getElementById('deleteStudentModal');
                const modal = new bootstrap.Modal(deleteModalElement);
                modal.show();
                
                logResult('Delete Test', `✅ Successfully opened delete confirmation for ${name}`);
            } catch (error) {
                logResult('Delete Test', `❌ Error: ${error.message}`, false);
                // Fallback test
                if (confirm(`Fallback: Are you sure you want to delete student "${name}"?`)) {
                    logResult('Delete Test', `✅ Fallback confirmation worked for ${name}`);
                }
            }
        }

        function editStudentFromView() {
            if (currentViewingStudentId) {
                const viewModalElement = document.getElementById('viewStudentModal');
                if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    let viewModal = bootstrap.Modal.getInstance(viewModalElement);
                    if (viewModal) {
                        viewModal.hide();
                    }
                }
                
                setTimeout(() => {
                    testEdit(currentViewingStudentId);
                }, 300);
            }
        }
    </script>
</body>
</html>
