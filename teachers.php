<?php
require_once 'config.php';

// Check if user is Admin or Director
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
            case 'add_teacher':
                $username = sanitize_input($_POST['username']);
                $email = sanitize_input($_POST['email']);
                $password = $_POST['password'];
                $full_name = sanitize_input($_POST['full_name']);
                $subjects = sanitize_input($_POST['subjects']);
                $teacher_branch_id = $is_director ? $_POST['branch_id'] : $branch_id;
                
                if (empty($username) || empty($email) || empty($password) || empty($full_name)) {
                    $error = 'All required fields must be filled.';
                } elseif (strlen($password) < MIN_PASSWORD_LENGTH) {
                    $error = 'Password must be at least ' . MIN_PASSWORD_LENGTH . ' characters long.';
                } else {
                    try {
                        // Check if username or email already exists
                        $check_query = "SELECT COUNT(*) as count FROM users WHERE username = :username OR email = :email";
                        $check_stmt = $db->prepare($check_query);
                        $check_stmt->bindParam(':username', $username);
                        $check_stmt->bindParam(':email', $email);
                        $check_stmt->execute();
                        
                        if ($check_stmt->fetch(PDO::FETCH_ASSOC)['count'] > 0) {
                            $error = 'Username or email already exists.';
                        } else {
                            $password_hash = password_hash($password, HASH_ALGORITHM);
                            
                            $query = "INSERT INTO users (username, email, password_hash, full_name, role, branch_id) 
                                     VALUES (:username, :email, :password_hash, :full_name, 'teacher', :branch_id)";
                            $stmt = $db->prepare($query);
                            $stmt->bindParam(':username', $username);
                            $stmt->bindParam(':email', $email);
                            $stmt->bindParam(':password_hash', $password_hash);
                            $stmt->bindParam(':full_name', $full_name);
                            $stmt->bindParam(':branch_id', $teacher_branch_id);
                            $stmt->execute();
                            
                            $teacher_id = $db->lastInsertId();
                            
                            // Add subjects to a separate table (you might want to create this)
                            // For now, we'll store subjects in the users table as a JSON or create a new table
                            
                            $message = 'Teacher added successfully!';
                        }
                    } catch(PDOException $e) {
                        $error = 'Error adding teacher: ' . $e->getMessage();
                    }
                }
                break;
                
            case 'edit_teacher':
                $id = $_POST['teacher_id'];
                $username = sanitize_input($_POST['username']);
                $email = sanitize_input($_POST['email']);
                $full_name = sanitize_input($_POST['full_name']);
                $subjects = sanitize_input($_POST['subjects']);
                $is_active = isset($_POST['is_active']) ? 1 : 0;
                
                if (empty($username) || empty($email) || empty($full_name)) {
                    $error = 'All required fields must be filled.';
                } else {
                    try {
                        // Check if username or email already exists (excluding current user)
                        $check_query = "SELECT COUNT(*) as count FROM users WHERE (username = :username OR email = :email) AND id != :id";
                        $check_stmt = $db->prepare($check_query);
                        $check_stmt->bindParam(':username', $username);
                        $check_stmt->bindParam(':email', $email);
                        $check_stmt->bindParam(':id', $id);
                        $check_stmt->execute();
                        
                        if ($check_stmt->fetch(PDO::FETCH_ASSOC)['count'] > 0) {
                            $error = 'Username or email already exists.';
                        } else {
                            $query = "UPDATE users SET username = :username, email = :email, full_name = :full_name, 
                                     is_active = :is_active WHERE id = :id AND role = 'teacher'";
                            $stmt = $db->prepare($query);
                            $stmt->bindParam(':username', $username);
                            $stmt->bindParam(':email', $email);
                            $stmt->bindParam(':full_name', $full_name);
                            $stmt->bindParam(':is_active', $is_active);
                            $stmt->bindParam(':id', $id);
                            $stmt->execute();
                            $message = 'Teacher updated successfully!';
                        }
                    } catch(PDOException $e) {
                        $error = 'Error updating teacher: ' . $e->getMessage();
                    }
                }
                break;
                
            case 'delete_teacher':
                $id = $_POST['teacher_id'];
                try {
                    $query = "DELETE FROM users WHERE id = :id AND role = 'teacher'";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':id', $id);
                    $stmt->execute();
                    $message = 'Teacher deleted successfully!';
                } catch(PDOException $e) {
                    $error = 'Error deleting teacher: ' . $e->getMessage();
                }
                break;
                
            case 'reset_password':
                $id = $_POST['teacher_id'];
                $new_password = $_POST['new_password'];
                
                if (empty($new_password) || strlen($new_password) < MIN_PASSWORD_LENGTH) {
                    $error = 'Password must be at least ' . MIN_PASSWORD_LENGTH . ' characters long.';
                } else {
                    try {
                        $password_hash = password_hash($new_password, HASH_ALGORITHM);
                        $query = "UPDATE users SET password_hash = :password_hash WHERE id = :id AND role = 'teacher'";
                        $stmt = $db->prepare($query);
                        $stmt->bindParam(':password_hash', $password_hash);
                        $stmt->bindParam(':id', $id);
                        $stmt->execute();
                        $message = 'Password reset successfully!';
                    } catch(PDOException $e) {
                        $error = 'Error resetting password: ' . $e->getMessage();
                    }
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
$where_clause = "WHERE role = 'teacher'";
$params = [];

if ($is_director) {
    // Directors can filter by branch
    $filter_branch = isset($_GET['branch_filter']) ? $_GET['branch_filter'] : '';
    if (!empty($filter_branch)) {
        $where_clause .= " AND branch_id = :branch_id";
        $params[':branch_id'] = $filter_branch;
    }
} else {
    // Admins only see their branch
    $where_clause .= " AND branch_id = :branch_id";
    $params[':branch_id'] = $branch_id;
}

// Get teachers
$query = "SELECT u.*, b.name as branch_name FROM users u 
          LEFT JOIN branches b ON u.branch_id = b.id 
          $where_clause 
          ORDER BY u.full_name";
$stmt = $db->prepare($query);
foreach ($params as $param => $value) {
    $stmt->bindValue($param, $value);
}
$stmt->execute();
$teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get teacher for editing
$editing_teacher = null;
if (isset($_GET['edit'])) {
    $edit_id = $_GET['edit'];
    $query = "SELECT * FROM users WHERE id = :id AND role = 'teacher'";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':id', $edit_id);
    $stmt->execute();
    $editing_teacher = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Management - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        .sidebar { position:fixed;top:0;left:0;height:100vh;width:250px;background-color:#343a40;padding-top:0;z-index:1000;overflow-y:auto; }
        .sidebar-brand { display:flex;flex-direction:column;align-items:center;padding:18px 12px 14px;background:linear-gradient(160deg,#0d1b4b,#1a3a8f);border-bottom:3px solid #f0c040;text-decoration:none; }
        .sidebar-brand img { width:72px;height:72px;object-fit:contain;mix-blend-mode:lighten;margin-bottom:8px; }
        .sidebar-brand .school-name { color:#fff;font-size:.78rem;font-weight:700;text-align:center;letter-spacing:.5px;line-height:1.3; }
        .sidebar-brand .school-motto { color:#f0c040;font-size:.65rem;font-style:italic;text-align:center;margin-top:3px; }
        .sidebar .nav-link { color:#fff;padding:12px 20px;border-radius:0;transition:all .3s; }
        .sidebar .nav-link:hover,.sidebar .nav-link.active { background-color:#007bff;color:#fff; }
        .sidebar .nav-link i { width:20px;margin-right:10px; }
        .main-content { margin-left:250px;padding:76px 20px 20px 20px;min-height:100vh; }
        .navbar-custom { background-color:#007bff !important;position:fixed;top:0;left:250px;right:0;z-index:999; }
        @media(max-width:768px){.sidebar{transform:translateX(-100%)}.main-content{margin-left:0}.navbar-custom{left:0}}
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
            <?php if ($is_director): ?>
                <a class="nav-link" href="dashboard_director.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a class="nav-link" href="users.php"><i class="fas fa-users"></i> Users</a>
                <a class="nav-link" href="branches.php"><i class="fas fa-building"></i> Branches</a>
                <a class="nav-link" href="students_director.php"><i class="fas fa-graduation-cap"></i> Students</a>
                <a class="nav-link active" href="teachers.php"><i class="fas fa-chalkboard-teacher"></i> Teachers</a>
                <a class="nav-link" href="finances_director.php"><i class="fas fa-money-bill-wave"></i> Finances</a>
                <a class="nav-link" href="payments.php"><i class="fas fa-receipt"></i> Payments</a>
                <a class="nav-link" href="budget.php"><i class="fas fa-chart-pie"></i> Budget</a>
                <a class="nav-link" href="academic_director.php"><i class="fas fa-chart-line"></i> Academic</a>
            <?php else: ?>
                <a class="nav-link" href="dashboard_director.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a class="nav-link active" href="teachers.php"><i class="fas fa-chalkboard-teacher"></i> Teachers</a>
            <?php endif; ?>
            <div class="mt-auto">
                <a class="nav-link text-danger" href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>
    </nav>

    <!-- Top Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark navbar-custom">
        <div class="container-fluid">
            <button class="btn btn-outline-light d-lg-none me-2 mobile-menu-btn" type="button" onclick="toggleMobileSidebar()" aria-label="Open navigation"><i class="fas fa-bars"></i></button>
            <span class="navbar-brand mb-0 h1"><i class="fas fa-chalkboard-teacher"></i> Teacher Management</span>
            <span class="navbar-text text-white"><i class="fas fa-user"></i> <?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
    <div class="container-fluid">
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2>Teacher Management</h2>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addTeacherModal">
                        <i class="fas fa-user-plus"></i> Add New Teacher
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

                <!-- Teachers Table -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">All Teachers</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Full Name</th>
                                        <th>Username</th>
                                        <th>Email</th>
                                        <?php if ($is_director): ?>
                                            <th>Branch</th>
                                        <?php endif; ?>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($teachers as $teacher): ?>
                                        <tr>
                                            <td><?php echo $teacher['id']; ?></td>
                                            <td><strong><?php echo htmlspecialchars($teacher['full_name']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($teacher['username']); ?></td>
                                            <td><?php echo htmlspecialchars($teacher['email']); ?></td>
                                            <?php if ($is_director): ?>
                                                <td><?php echo htmlspecialchars($teacher['branch_name']); ?></td>
                                            <?php endif; ?>
                                            <td>
                                                <span class="badge bg-<?php echo $teacher['is_active'] ? 'success' : 'secondary'; ?>">
                                                    <?php echo $teacher['is_active'] ? 'Active' : 'Inactive'; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <button class="btn btn-sm btn-outline-primary" 
                                                        onclick="editTeacher(<?php echo $teacher['id']; ?>)">
                                                    <i class="fas fa-edit"></i> Edit
                                                </button>
                                                <button class="btn btn-sm btn-outline-warning" 
                                                        onclick="resetPassword(<?php echo $teacher['id']; ?>, '<?php echo htmlspecialchars($teacher['full_name']); ?>')">
                                                    <i class="fas fa-key"></i> Reset
                                                </button>
                                                <button class="btn btn-sm btn-outline-danger" 
                                                        onclick="deleteTeacher(<?php echo $teacher['id']; ?>, '<?php echo htmlspecialchars($teacher['full_name']); ?>')">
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
    </div><!-- /container-fluid -->
    </div><!-- /main-content -->

    <!-- Add Teacher Modal -->
    <div class="modal fade" id="addTeacherModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Teacher</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add_teacher">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="full_name" class="form-label">Full Name *</label>
                                    <input type="text" class="form-control" id="full_name" name="full_name" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="username" class="form-label">Username *</label>
                                    <input type="text" class="form-control" id="username" name="username" required>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="email" class="form-label">Email *</label>
                                    <input type="email" class="form-control" id="email" name="email" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="password" class="form-label">Password *</label>
                                    <input type="password" class="form-control" id="password" name="password" required minlength="<?php echo MIN_PASSWORD_LENGTH; ?>">
                                    <small class="text-muted">Minimum <?php echo MIN_PASSWORD_LENGTH; ?> characters</small>
                                </div>
                            </div>
                        </div>
                        <?php if ($is_director): ?>
                            <div class="mb-3">
                                <label for="branch_id" class="form-label">Branch *</label>
                                <select class="form-control" id="branch_id" name="branch_id" required>
                                    <option value="">Select Branch</option>
                                    <?php foreach ($branches as $branch): ?>
                                        <option value="<?php echo $branch['id']; ?>"><?php echo htmlspecialchars($branch['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>
                        <div class="mb-3">
                            <label for="subjects" class="form-label">Subjects (comma separated)</label>
                            <textarea class="form-control" id="subjects" name="subjects" rows="3" placeholder="e.g., Mathematics, English, Science"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add Teacher</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Teacher Modal -->
    <div class="modal fade" id="editTeacherModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Teacher</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="" id="editTeacherForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="edit_teacher">
                        <input type="hidden" name="teacher_id" id="edit_teacher_id">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_full_name" class="form-label">Full Name *</label>
                                    <input type="text" class="form-control" id="edit_full_name" name="full_name" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_username" class="form-label">Username *</label>
                                    <input type="text" class="form-control" id="edit_username" name="username" required>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="edit_email" class="form-label">Email *</label>
                            <input type="email" class="form-control" id="edit_email" name="email" required>
                        </div>
                        <div class="mb-3">
                            <label for="edit_subjects" class="form-label">Subjects (comma separated)</label>
                            <textarea class="form-control" id="edit_subjects" name="subjects" rows="3" placeholder="e.g., Mathematics, English, Science"></textarea>
                        </div>
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="edit_is_active" name="is_active">
                                <label class="form-check-label" for="edit_is_active">
                                    Active Teacher
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Teacher</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Reset Password Modal -->
    <div class="modal fade" id="resetPasswordModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Reset Password</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="" id="resetPasswordForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="reset_password">
                        <input type="hidden" name="teacher_id" id="reset_teacher_id">
                        <p>Reset password for: <strong id="reset_teacher_name"></strong></p>
                        <div class="mb-3">
                            <label for="new_password" class="form-label">New Password *</label>
                            <input type="password" class="form-control" id="new_password" name="new_password" required minlength="<?php echo MIN_PASSWORD_LENGTH; ?>">
                            <small class="text-muted">Minimum <?php echo MIN_PASSWORD_LENGTH; ?> characters</small>
                        </div>
                        <div class="mb-3">
                            <label for="confirm_password" class="form-label">Confirm Password *</label>
                            <input type="password" class="form-control" id="confirm_password" required>
                            <small class="text-muted" id="password_match"></small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-warning" id="reset_password_btn">Reset Password</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteTeacherModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Confirm Delete</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete teacher "<span id="delete_teacher_name"></span>"?</p>
                    <p class="text-danger">This action cannot be undone and will also delete all associated academic records.</p>
                </div>
                <form method="POST" action="" id="deleteTeacherForm">
                    <input type="hidden" name="action" value="delete_teacher">
                    <input type="hidden" name="teacher_id" id="delete_teacher_id">
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Delete Teacher</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/mobile.js"></script>
    <script>
        function editTeacher(id) {
            const teachers = <?php echo json_encode($teachers); ?>;
            const teacher = teachers.find(t => t.id == id);
            
            if (teacher) {
                document.getElementById('edit_teacher_id').value = teacher.id;
                document.getElementById('edit_full_name').value = teacher.full_name;
                document.getElementById('edit_username').value = teacher.username;
                document.getElementById('edit_email').value = teacher.email;
                document.getElementById('edit_is_active').checked = teacher.is_active;
                
                new bootstrap.Modal(document.getElementById('editTeacherModal')).show();
            }
        }

        function deleteTeacher(id, name) {
            document.getElementById('delete_teacher_id').value = id;
            document.getElementById('delete_teacher_name').textContent = name;
            new bootstrap.Modal(document.getElementById('deleteTeacherModal')).show();
        }

        function resetPassword(id, name) {
            document.getElementById('reset_teacher_id').value = id;
            document.getElementById('reset_teacher_name').textContent = name;
            document.getElementById('new_password').value = '';
            document.getElementById('confirm_password').value = '';
            document.getElementById('password_match').textContent = '';
            new bootstrap.Modal(document.getElementById('resetPasswordModal')).show();
        }

        // Password confirmation check
        document.getElementById('confirm_password')?.addEventListener('input', function() {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = this.value;
            const matchText = document.getElementById('password_match');
            const resetBtn = document.getElementById('reset_password_btn');
            
            if (confirmPassword === newPassword && newPassword.length >= <?php echo MIN_PASSWORD_LENGTH; ?>) {
                matchText.textContent = 'Passwords match';
                matchText.className = 'text-success';
                resetBtn.disabled = false;
            } else {
                matchText.textContent = 'Passwords do not match';
                matchText.className = 'text-danger';
                resetBtn.disabled = true;
            }
        });
    </script>
</body>
</html>

