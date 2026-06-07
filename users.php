<?php
require_once 'config.php';

// Check if user is Director
check_role('director');

$database = new Database();
$db = $database->connect();

$message = '';
$error = '';

// Get all branches for dropdown
$query = "SELECT * FROM branches ORDER BY name";
$stmt = $db->prepare($query);
$stmt->execute();
$branches = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_user':
                $username = sanitize_input($_POST['username']);
                $email = sanitize_input($_POST['email']);
                $password = $_POST['password'];
                $full_name = sanitize_input($_POST['full_name']);
                $role = sanitize_input($_POST['role']);
                $branch_id = !empty($_POST['branch_id']) ? $_POST['branch_id'] : null;
                $is_global_bursar = isset($_POST['is_global_bursar']) ? 1 : 0;
                
                if (empty($username) || empty($email) || empty($password) || empty($full_name) || empty($role)) {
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
                            
                            $query = "INSERT INTO users (username, email, password_hash, full_name, role, branch_id, is_global_bursar) 
                                     VALUES (:username, :email, :password_hash, :full_name, :role, :branch_id, :is_global_bursar)";
                            $stmt = $db->prepare($query);
                            $stmt->bindParam(':username', $username);
                            $stmt->bindParam(':email', $email);
                            $stmt->bindParam(':password_hash', $password_hash);
                            $stmt->bindParam(':full_name', $full_name);
                            $stmt->bindParam(':role', $role);
                            $stmt->bindParam(':branch_id', $branch_id);
                            $stmt->bindParam(':is_global_bursar', $is_global_bursar);
                            $stmt->execute();
                            $message = 'User added successfully!';
                        }
                    } catch(PDOException $e) {
                        $error = 'Error adding user: ' . $e->getMessage();
                    }
                }
                break;
                
            case 'edit_user':
                $id = $_POST['user_id'];
                $username = sanitize_input($_POST['username']);
                $email = sanitize_input($_POST['email']);
                $full_name = sanitize_input($_POST['full_name']);
                $role = sanitize_input($_POST['role']);
                $branch_id = !empty($_POST['branch_id']) ? $_POST['branch_id'] : null;
                $is_global_bursar = isset($_POST['is_global_bursar']) ? 1 : 0;
                $is_active = isset($_POST['is_active']) ? 1 : 0;
                
                if (empty($username) || empty($email) || empty($full_name) || empty($role)) {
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
                                     role = :role, branch_id = :branch_id, is_global_bursar = :is_global_bursar, is_active = :is_active 
                                     WHERE id = :id";
                            $stmt = $db->prepare($query);
                            $stmt->bindParam(':username', $username);
                            $stmt->bindParam(':email', $email);
                            $stmt->bindParam(':full_name', $full_name);
                            $stmt->bindParam(':role', $role);
                            $stmt->bindParam(':branch_id', $branch_id);
                            $stmt->bindParam(':is_global_bursar', $is_global_bursar);
                            $stmt->bindParam(':is_active', $is_active);
                            $stmt->bindParam(':id', $id);
                            $stmt->execute();
                            $message = 'User updated successfully!';
                        }
                    } catch(PDOException $e) {
                        $error = 'Error updating user: ' . $e->getMessage();
                    }
                }
                break;
                
            case 'delete_user':
                $id = $_POST['user_id'];
                try {
                    // Don't allow deletion of the current director
                    if ($id == $_SESSION['user_id']) {
                        $error = 'Cannot delete your own account.';
                    } else {
                        $query = "DELETE FROM users WHERE id = :id";
                        $stmt = $db->prepare($query);
                        $stmt->bindParam(':id', $id);
                        $stmt->execute();
                        $message = 'User deleted successfully!';
                    }
                } catch(PDOException $e) {
                    $error = 'Error deleting user: ' . $e->getMessage();
                }
                break;
                
            case 'reset_password':
                $id = $_POST['user_id'];
                $new_password = $_POST['new_password'];
                
                if (empty($new_password) || strlen($new_password) < MIN_PASSWORD_LENGTH) {
                    $error = 'Password must be at least ' . MIN_PASSWORD_LENGTH . ' characters long.';
                } else {
                    try {
                        $password_hash = password_hash($new_password, HASH_ALGORITHM);
                        $query = "UPDATE users SET password_hash = :password_hash WHERE id = :id";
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

// Get all users
$query = "SELECT u.*, b.name as branch_name FROM users u 
          LEFT JOIN branches b ON u.branch_id = b.id 
          ORDER BY u.role, u.full_name";
$stmt = $db->prepare($query);
$stmt->execute();
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get user for editing
$editing_user = null;
if (isset($_GET['edit'])) {
    $edit_id = $_GET['edit'];
    $query = "SELECT * FROM users WHERE id = :id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':id', $edit_id);
    $stmt->execute();
    $editing_user = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - <?php echo APP_NAME; ?></title>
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
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 18px 12px 14px;
            background: linear-gradient(160deg, #0d1b4b, #1a3a8f);
            border-bottom: 3px solid #f0c040;
            text-decoration: none;
        }
        .sidebar-brand img {
            width: 72px;
            height: 72px;
            object-fit: contain;
            mix-blend-mode: lighten;
            margin-bottom: 8px;
        }
        .sidebar-brand .school-name {
            color: #fff;
            font-size: 0.78rem;
            font-weight: 700;
            text-align: center;
            letter-spacing: 0.5px;
            line-height: 1.3;
        }
        .sidebar-brand .school-motto {
            color: #f0c040;
            font-size: 0.65rem;
            font-style: italic;
            text-align: center;
            margin-top: 3px;
        }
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
            padding: 65px 20px 20px 20px;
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
            <a class="nav-link active" href="users.php">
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
            <a class="nav-link" href="academic_director.php">
                <i class="fas fa-chart-line"></i> Academic
            </a>
            <div class="mt-auto">
                <a class="nav-link text-danger" href="logout.php">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
        <div class="container-fluid">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2>User Management</h2>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
                    <i class="fas fa-user-plus"></i> Add New User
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

                <!-- Users Table -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">All Users</h5>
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
                                        <th>Role</th>
                                        <th>Branch</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($users as $user): ?>
                                        <tr>
                                            <td><?php echo $user['id']; ?></td>
                                            <td><strong><?php echo htmlspecialchars($user['full_name']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($user['username']); ?></td>
                                            <td><?php echo htmlspecialchars($user['email']); ?></td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $user['role'] == 'director' ? 'danger' : 
                                                         ($user['role'] == 'admin' ? 'primary' : 
                                                         ($user['role'] == 'bursar' ? 'success' : 'warning')); 
                                                ?>">
                                                    <?php echo ucfirst($user['role']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php 
                                                if ($user['role'] == 'director') {
                                                    echo '<span class="text-muted">All Branches</span>';
                                                } elseif ($user['is_global_bursar']) {
                                                    echo '<span class="text-info">Global</span>';
                                                } else {
                                                    echo htmlspecialchars($user['branch_name'] ?? 'Not Assigned');
                                                }
                                                ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php echo $user['is_active'] ? 'success' : 'secondary'; ?>">
                                                    <?php echo $user['is_active'] ? 'Active' : 'Inactive'; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <button class="btn btn-sm btn-outline-primary" 
                                                        onclick="editUser(<?php echo $user['id']; ?>)">
                                                    <i class="fas fa-edit"></i> Edit
                                                </button>
                                                <button class="btn btn-sm btn-outline-warning" 
                                                        onclick="resetPassword(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['full_name']); ?>')">
                                                    <i class="fas fa-key"></i> Reset
                                                </button>
                                                <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                                    <button class="btn btn-sm btn-outline-danger" 
                                                            onclick="deleteUser(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['full_name']); ?>')">
                                                        <i class="fas fa-trash"></i> Delete
                                                    </button>
                                                <?php endif; ?>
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

    <!-- Add User Modal -->
    <div class="modal fade" id="addUserModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add New User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add_user">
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
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="role" class="form-label">Role *</label>
                                    <select class="form-control" id="role" name="role" required onchange="toggleBranchField()">
                                        <option value="">Select Role</option>
                                        <option value="admin">Admin</option>
                                        <option value="bursar">Bursar</option>
                                        <option value="teacher">Teacher</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3" id="branch_field" style="display: none;">
                                    <label for="branch_id" class="form-label">Branch</label>
                                    <select class="form-control" id="branch_id" name="branch_id">
                                        <option value="">Select Branch</option>
                                        <?php foreach ($branches as $branch): ?>
                                            <option value="<?php echo $branch['id']; ?>"><?php echo htmlspecialchars($branch['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3" id="global_bursar_field" style="display: none;">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="is_global_bursar" name="is_global_bursar">
                                <label class="form-check-label" for="is_global_bursar">
                                    Global Bursar (can access all branches)
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add User</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit User Modal -->
    <div class="modal fade" id="editUserModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="" id="editUserForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="edit_user">
                        <input type="hidden" name="user_id" id="edit_user_id">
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
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_email" class="form-label">Email *</label>
                                    <input type="email" class="form-control" id="edit_email" name="email" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_role" class="form-label">Role *</label>
                                    <select class="form-control" id="edit_role" name="role" required onchange="toggleEditBranchField()">
                                        <option value="">Select Role</option>
                                        <option value="admin">Admin</option>
                                        <option value="bursar">Bursar</option>
                                        <option value="teacher">Teacher</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3" id="edit_branch_field" style="display: none;">
                                    <label for="edit_branch_id" class="form-label">Branch</label>
                                    <select class="form-control" id="edit_branch_id" name="branch_id">
                                        <option value="">Select Branch</option>
                                        <?php foreach ($branches as $branch): ?>
                                            <option value="<?php echo $branch['id']; ?>"><?php echo htmlspecialchars($branch['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3" id="edit_global_bursar_field" style="display: none;">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="edit_is_global_bursar" name="is_global_bursar">
                                        <label class="form-check-label" for="edit_is_global_bursar">
                                            Global Bursar (can access all branches)
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="edit_is_active" name="is_active">
                                <label class="form-check-label" for="edit_is_active">
                                    Active User
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update User</button>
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
                        <input type="hidden" name="user_id" id="reset_user_id">
                        <p>Reset password for: <strong id="reset_user_name"></strong></p>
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
    <div class="modal fade" id="deleteUserModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Confirm Delete</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete user "<span id="delete_user_name"></span>"?</p>
                    <p class="text-danger">This action cannot be undone.</p>
                </div>
                <form method="POST" action="" id="deleteUserForm">
                    <input type="hidden" name="action" value="delete_user">
                    <input type="hidden" name="user_id" id="delete_user_id">
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Delete User</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/mobile.js"></script>
    <script>
        function toggleBranchField() {
            const role = document.getElementById('role').value;
            const branchField = document.getElementById('branch_field');
            const globalBursarField = document.getElementById('global_bursar_field');
            
            if (role === 'bursar') {
                branchField.style.display = 'block';
                globalBursarField.style.display = 'block';
            } else if (role === 'admin' || role === 'teacher') {
                branchField.style.display = 'block';
                globalBursarField.style.display = 'none';
            } else {
                branchField.style.display = 'none';
                globalBursarField.style.display = 'none';
            }
        }

        function toggleEditBranchField() {
            const role = document.getElementById('edit_role').value;
            const branchField = document.getElementById('edit_branch_field');
            const globalBursarField = document.getElementById('edit_global_bursar_field');
            
            if (role === 'bursar') {
                branchField.style.display = 'block';
                globalBursarField.style.display = 'block';
            } else if (role === 'admin' || role === 'teacher') {
                branchField.style.display = 'block';
                globalBursarField.style.display = 'none';
            } else {
                branchField.style.display = 'none';
                globalBursarField.style.display = 'none';
            }
        }

        function editUser(id) {
            const users = <?php echo json_encode($users); ?>;
            const user = users.find(u => u.id == id);
            
            if (user) {
                document.getElementById('edit_user_id').value = user.id;
                document.getElementById('edit_full_name').value = user.full_name;
                document.getElementById('edit_username').value = user.username;
                document.getElementById('edit_email').value = user.email;
                document.getElementById('edit_role').value = user.role;
                document.getElementById('edit_is_active').checked = user.is_active;
                
                toggleEditBranchField();
                
                if (user.role !== 'director') {
                    document.getElementById('edit_branch_id').value = user.branch_id || '';
                    if (user.role === 'bursar') {
                        document.getElementById('edit_is_global_bursar').checked = user.is_global_bursar;
                    }
                }
                
                new bootstrap.Modal(document.getElementById('editUserModal')).show();
            }
        }

        function deleteUser(id, name) {
            document.getElementById('delete_user_id').value = id;
            document.getElementById('delete_user_name').textContent = name;
            new bootstrap.Modal(document.getElementById('deleteUserModal')).show();
        }

        function resetPassword(id, name) {
            document.getElementById('reset_user_id').value = id;
            document.getElementById('reset_user_name').textContent = name;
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

