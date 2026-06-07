<?php
require_once 'config.php';

// Check if user is Admin or Director (Directors can see all branches)
if (!is_logged_in()) {
    redirect('login.php');
}

$user_role = get_user_role();
$branch_id = get_user_branch();
$is_director = ($user_role === 'director');

$database = new Database();
$db = $database->connect();

$message = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_student':
                $admission_number = sanitize_input($_POST['admission_number']);
                $full_name = sanitize_input($_POST['full_name']);
                $date_of_birth = $_POST['date_of_birth'];
                $gender = sanitize_input($_POST['gender']);
                $address = sanitize_input($_POST['address']);
                $parent_name = sanitize_input($_POST['parent_name']);
                $parent_phone = sanitize_input($_POST['parent_phone']);
                $parent_email = sanitize_input($_POST['parent_email']);
                $class = sanitize_input($_POST['class']);
                $section = sanitize_input($_POST['section']);
                $admission_date = $_POST['admission_date'];
                $student_branch_id = $is_director ? $_POST['branch_id'] : $branch_id;
                
                if (empty($admission_number) || empty($full_name) || empty($class)) {
                    $error = 'Admission number, full name, and class are required.';
                } else {
                    try {
                        // Check if admission number already exists
                        $check_query = "SELECT COUNT(*) as count FROM students WHERE admission_number = :admission_number";
                        $check_stmt = $db->prepare($check_query);
                        $check_stmt->bindParam(':admission_number', $admission_number);
                        $check_stmt->execute();
                        
                        if ($check_stmt->fetch(PDO::FETCH_ASSOC)['count'] > 0) {
                            $error = 'Admission number already exists.';
                        } else {
                            $query = "INSERT INTO students (admission_number, full_name, date_of_birth, gender, address, 
                                     parent_name, parent_phone, parent_email, branch_id, class, section, admission_date) 
                                     VALUES (:admission_number, :full_name, :date_of_birth, :gender, :address, 
                                     :parent_name, :parent_phone, :parent_email, :branch_id, :class, :section, :admission_date)";
                            $stmt = $db->prepare($query);
                            $stmt->bindParam(':admission_number', $admission_number);
                            $stmt->bindParam(':full_name', $full_name);
                            $stmt->bindParam(':date_of_birth', $date_of_birth);
                            $stmt->bindParam(':gender', $gender);
                            $stmt->bindParam(':address', $address);
                            $stmt->bindParam(':parent_name', $parent_name);
                            $stmt->bindParam(':parent_phone', $parent_phone);
                            $stmt->bindParam(':parent_email', $parent_email);
                            $stmt->bindParam(':branch_id', $student_branch_id);
                            $stmt->bindParam(':class', $class);
                            $stmt->bindParam(':section', $section);
                            $stmt->bindParam(':admission_date', $admission_date);
                            $stmt->execute();
                            $message = 'Student added successfully!';
                        }
                    } catch(PDOException $e) {
                        $error = 'Error adding student: ' . $e->getMessage();
                    }
                }
                break;
                
            case 'edit_student':
                $id = $_POST['student_id'];
                $admission_number = sanitize_input($_POST['admission_number']);
                $full_name = sanitize_input($_POST['full_name']);
                $date_of_birth = $_POST['date_of_birth'];
                $gender = sanitize_input($_POST['gender']);
                $address = sanitize_input($_POST['address']);
                $parent_name = sanitize_input($_POST['parent_name']);
                $parent_phone = sanitize_input($_POST['parent_phone']);
                $parent_email = sanitize_input($_POST['parent_email']);
                $class = sanitize_input($_POST['class']);
                $section = sanitize_input($_POST['section']);
                $is_active = isset($_POST['is_active']) ? 1 : 0;
                
                if (empty($admission_number) || empty($full_name) || empty($class)) {
                    $error = 'Admission number, full name, and class are required.';
                } else {
                    try {
                        // Check if admission number already exists (excluding current student)
                        $check_query = "SELECT COUNT(*) as count FROM students WHERE admission_number = :admission_number AND id != :id";
                        $check_stmt = $db->prepare($check_query);
                        $check_stmt->bindParam(':admission_number', $admission_number);
                        $check_stmt->bindParam(':id', $id);
                        $check_stmt->execute();
                        
                        if ($check_stmt->fetch(PDO::FETCH_ASSOC)['count'] > 0) {
                            $error = 'Admission number already exists.';
                        } else {
                            $query = "UPDATE students SET admission_number = :admission_number, full_name = :full_name, 
                                     date_of_birth = :date_of_birth, gender = :gender, address = :address, 
                                     parent_name = :parent_name, parent_phone = :parent_phone, parent_email = :parent_email, 
                                     class = :class, section = :section, is_active = :is_active WHERE id = :id";
                            $stmt = $db->prepare($query);
                            $stmt->bindParam(':admission_number', $admission_number);
                            $stmt->bindParam(':full_name', $full_name);
                            $stmt->bindParam(':date_of_birth', $date_of_birth);
                            $stmt->bindParam(':gender', $gender);
                            $stmt->bindParam(':address', $address);
                            $stmt->bindParam(':parent_name', $parent_name);
                            $stmt->bindParam(':parent_phone', $parent_phone);
                            $stmt->bindParam(':parent_email', $parent_email);
                            $stmt->bindParam(':class', $class);
                            $stmt->bindParam(':section', $section);
                            $stmt->bindParam(':is_active', $is_active);
                            $stmt->bindParam(':id', $id);
                            $stmt->execute();
                            $message = 'Student updated successfully!';
                        }
                    } catch(PDOException $e) {
                        $error = 'Error updating student: ' . $e->getMessage();
                    }
                }
                break;
                
            case 'delete_student':
                $id = $_POST['student_id'];
                try {
                    $query = "DELETE FROM students WHERE id = :id";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':id', $id);
                    $stmt->execute();
                    $message = 'Student deleted successfully!';
                } catch(PDOException $e) {
                    $error = 'Error deleting student: ' . $e->getMessage();
                }
                break;
        }
    }
}

// Get branches for dropdown (only for Directors)
$branches = [];
if ($is_director) {
    $query = "SELECT * FROM branches ORDER BY name";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $branches = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Build query based on user role
$where_clause = "";
$params = [];

if ($is_director) {
    // Directors can filter by branch
    $filter_branch = isset($_GET['branch_filter']) ? $_GET['branch_filter'] : '';
    if (!empty($filter_branch)) {
        $where_clause = "WHERE s.branch_id = :branch_id";
        $params[':branch_id'] = $filter_branch;
    }
} else {
    // Admins only see their branch
    $where_clause = "WHERE s.branch_id = :branch_id";
    $params[':branch_id'] = $branch_id;
}

// Get students
$query = "SELECT s.*, b.name as branch_name FROM students s 
          LEFT JOIN branches b ON s.branch_id = b.id 
          $where_clause 
          ORDER BY s.full_name";
$stmt = $db->prepare($query);
foreach ($params as $param => $value) {
    $stmt->bindValue($param, $value);
}
$stmt->execute();
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get student for editing
$editing_student = null;
if (isset($_GET['edit'])) {
    $edit_id = $_GET['edit'];
    $query = "SELECT * FROM students WHERE id = :id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':id', $edit_id);
    $stmt->execute();
    $editing_student = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Management - <?php echo APP_NAME; ?></title>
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
                <?php if ($is_director): ?>
                    <a class="nav-link" href="branches.php">Branches</a>
                    <a class="nav-link" href="users.php">Users</a>
                <?php endif; ?>
                <a class="nav-link" href="teachers.php">Teachers</a>
                <a class="nav-link" href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2>Student Management</h2>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addStudentModal">
                        <i class="fas fa-user-plus"></i> Add New Student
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

                <!-- Branch Filter (for Directors) -->
                <?php if ($is_director): ?>
                    <div class="card mb-4">
                        <div class="card-body">
                            <form method="GET" class="row g-3">
                                <div class="col-md-4">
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
                            </form>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Students Table -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">All Students</h5>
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
                                        <?php if ($is_director): ?>
                                            <th>Branch</th>
                                        <?php endif; ?>
                                        <th>Status</th>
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
                                            <?php if ($is_director): ?>
                                                <td><?php echo htmlspecialchars($student['branch_name']); ?></td>
                                            <?php endif; ?>
                                            <td>
                                                <span class="badge bg-<?php echo $student['is_active'] ? 'success' : 'secondary'; ?>">
                                                    <?php echo $student['is_active'] ? 'Active' : 'Inactive'; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <button class="btn btn-sm btn-outline-primary" 
                                                        onclick="editStudent(<?php echo $student['id']; ?>)">
                                                    <i class="fas fa-edit"></i> Edit
                                                </button>
                                                <button class="btn btn-sm btn-outline-danger" 
                                                        onclick="deleteStudent(<?php echo $student['id']; ?>, '<?php echo htmlspecialchars($student['full_name']); ?>')">
                                                    <i class="fas fa-trash"></i> Delete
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

    <!-- Add Student Modal -->
    <div class="modal fade" id="addStudentModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Student</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add_student">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="admission_number" class="form-label">Admission Number *</label>
                                    <input type="text" class="form-control" id="admission_number" name="admission_number" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="full_name" class="form-label">Full Name *</label>
                                    <input type="text" class="form-control" id="full_name" name="full_name" required>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="date_of_birth" class="form-label">Date of Birth</label>
                                    <input type="date" class="form-control" id="date_of_birth" name="date_of_birth">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="gender" class="form-label">Gender</label>
                                    <select class="form-control" id="gender" name="gender">
                                        <option value="">Select Gender</option>
                                        <option value="male">Male</option>
                                        <option value="female">Female</option>
                                        <option value="other">Other</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="admission_date" class="form-label">Admission Date</label>
                                    <input type="date" class="form-control" id="admission_date" name="admission_date">
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="class" class="form-label">Class *</label>
                                    <input type="text" class="form-control" id="class" name="class" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="section" class="form-label">Section</label>
                                    <input type="text" class="form-control" id="section" name="section">
                                </div>
                            </div>
                            <?php if ($is_director): ?>
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label for="branch_id" class="form-label">Branch *</label>
                                        <select class="form-control" id="branch_id" name="branch_id" required>
                                            <option value="">Select Branch</option>
                                            <?php foreach ($branches as $branch): ?>
                                                <option value="<?php echo $branch['id']; ?>"><?php echo htmlspecialchars($branch['name']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="parent_name" class="form-label">Parent Name</label>
                                    <input type="text" class="form-control" id="parent_name" name="parent_name">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="parent_phone" class="form-label">Parent Phone</label>
                                    <input type="tel" class="form-control" id="parent_phone" name="parent_phone">
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="parent_email" class="form-label">Parent Email</label>
                            <input type="email" class="form-control" id="parent_email" name="parent_email">
                        </div>
                        <div class="mb-3">
                            <label for="address" class="form-label">Address</label>
                            <textarea class="form-control" id="address" name="address" rows="3"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add Student</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Student Modal -->
    <div class="modal fade" id="editStudentModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Student</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="" id="editStudentForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="edit_student">
                        <input type="hidden" name="student_id" id="edit_student_id">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_admission_number" class="form-label">Admission Number *</label>
                                    <input type="text" class="form-control" id="edit_admission_number" name="admission_number" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_full_name" class="form-label">Full Name *</label>
                                    <input type="text" class="form-control" id="edit_full_name" name="full_name" required>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_date_of_birth" class="form-label">Date of Birth</label>
                                    <input type="date" class="form-control" id="edit_date_of_birth" name="date_of_birth">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_gender" class="form-label">Gender</label>
                                    <select class="form-control" id="edit_gender" name="gender">
                                        <option value="">Select Gender</option>
                                        <option value="male">Male</option>
                                        <option value="female">Female</option>
                                        <option value="other">Other</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_admission_date" class="form-label">Admission Date</label>
                                    <input type="date" class="form-control" id="edit_admission_date" name="admission_date">
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_class" class="form-label">Class *</label>
                                    <input type="text" class="form-control" id="edit_class" name="class" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="edit_section" class="form-label">Section</label>
                                    <input type="text" class="form-control" id="edit_section" name="section">
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_parent_name" class="form-label">Parent Name</label>
                                    <input type="text" class="form-control" id="edit_parent_name" name="parent_name">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_parent_phone" class="form-label">Parent Phone</label>
                                    <input type="tel" class="form-control" id="edit_parent_phone" name="parent_phone">
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="edit_parent_email" class="form-label">Parent Email</label>
                            <input type="email" class="form-control" id="edit_parent_email" name="parent_email">
                        </div>
                        <div class="mb-3">
                            <label for="edit_address" class="form-label">Address</label>
                            <textarea class="form-control" id="edit_address" name="address" rows="3"></textarea>
                        </div>
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="edit_is_active" name="is_active">
                                <label class="form-check-label" for="edit_is_active">
                                    Active Student
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Student</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteStudentModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Confirm Delete</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete student "<span id="delete_student_name"></span>"?</p>
                    <p class="text-danger">This action cannot be undone and will also delete all associated academic and financial records.</p>
                </div>
                <form method="POST" action="" id="deleteStudentForm">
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
        function editStudent(id) {
            const students = <?php echo json_encode($students); ?>;
            const student = students.find(s => s.id == id);
            
            if (student) {
                document.getElementById('edit_student_id').value = student.id;
                document.getElementById('edit_admission_number').value = student.admission_number;
                document.getElementById('edit_full_name').value = student.full_name;
                document.getElementById('edit_date_of_birth').value = student.date_of_birth || '';
                document.getElementById('edit_gender').value = student.gender || '';
                document.getElementById('edit_admission_date').value = student.admission_date || '';
                document.getElementById('edit_class').value = student.class;
                document.getElementById('edit_section').value = student.section || '';
                document.getElementById('edit_parent_name').value = student.parent_name || '';
                document.getElementById('edit_parent_phone').value = student.parent_phone || '';
                document.getElementById('edit_parent_email').value = student.parent_email || '';
                document.getElementById('edit_address').value = student.address || '';
                document.getElementById('edit_is_active').checked = student.is_active;
                
                new bootstrap.Modal(document.getElementById('editStudentModal')).show();
            }
        }

        function deleteStudent(id, name) {
            document.getElementById('delete_student_id').value = id;
            document.getElementById('delete_student_name').textContent = name;
            new bootstrap.Modal(document.getElementById('deleteStudentModal')).show();
        }
    </script>
</body>
</html>
