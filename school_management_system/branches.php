<?php
require_once 'config.php';

// Check if user is Director
check_role('director');

$database = new Database();
$db = $database->connect();

$message = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_branch':
                $name = sanitize_input($_POST['name']);
                $address = sanitize_input($_POST['address']);
                $phone = sanitize_input($_POST['phone']);
                $email = sanitize_input($_POST['email']);
                
                if (empty($name)) {
                    $error = 'Branch name is required.';
                } else {
                    try {
                        $query = "INSERT INTO branches (name, address, phone, email) VALUES (:name, :address, :phone, :email)";
                        $stmt = $db->prepare($query);
                        $stmt->bindParam(':name', $name);
                        $stmt->bindParam(':address', $address);
                        $stmt->bindParam(':phone', $phone);
                        $stmt->bindParam(':email', $email);
                        $stmt->execute();
                        $message = 'Branch added successfully!';
                    } catch(PDOException $e) {
                        $error = 'Error adding branch: ' . $e->getMessage();
                    }
                }
                break;
                
            case 'edit_branch':
                $id = $_POST['branch_id'];
                $name = sanitize_input($_POST['name']);
                $address = sanitize_input($_POST['address']);
                $phone = sanitize_input($_POST['phone']);
                $email = sanitize_input($_POST['email']);
                
                if (empty($name)) {
                    $error = 'Branch name is required.';
                } else {
                    try {
                        $query = "UPDATE branches SET name = :name, address = :address, phone = :phone, email = :email WHERE id = :id";
                        $stmt = $db->prepare($query);
                        $stmt->bindParam(':name', $name);
                        $stmt->bindParam(':address', $address);
                        $stmt->bindParam(':phone', $phone);
                        $stmt->bindParam(':email', $email);
                        $stmt->bindParam(':id', $id);
                        $stmt->execute();
                        $message = 'Branch updated successfully!';
                    } catch(PDOException $e) {
                        $error = 'Error updating branch: ' . $e->getMessage();
                    }
                }
                break;
                
            case 'delete_branch':
                $id = $_POST['branch_id'];
                try {
                    // Check if branch has users or students
                    $check_users = "SELECT COUNT(*) as count FROM users WHERE branch_id = :id";
                    $stmt = $db->prepare($check_users);
                    $stmt->bindParam(':id', $id);
                    $stmt->execute();
                    $users_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
                    
                    $check_students = "SELECT COUNT(*) as count FROM students WHERE branch_id = :id";
                    $stmt = $db->prepare($check_students);
                    $stmt->bindParam(':id', $id);
                    $stmt->execute();
                    $students_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
                    
                    if ($users_count > 0 || $students_count > 0) {
                        $error = 'Cannot delete branch. It has associated users or students.';
                    } else {
                        $query = "DELETE FROM branches WHERE id = :id";
                        $stmt = $db->prepare($query);
                        $stmt->bindParam(':id', $id);
                        $stmt->execute();
                        $message = 'Branch deleted successfully!';
                    }
                } catch(PDOException $e) {
                    $error = 'Error deleting branch: ' . $e->getMessage();
                }
                break;
        }
    }
}

// Get all branches
$query = "SELECT * FROM branches ORDER BY name";
$stmt = $db->prepare($query);
$stmt->execute();
$branches = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get branch for editing
$editing_branch = null;
if (isset($_GET['edit'])) {
    $edit_id = $_GET['edit'];
    $query = "SELECT * FROM branches WHERE id = :id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':id', $edit_id);
    $stmt->execute();
    $editing_branch = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Branch Management - <?php echo APP_NAME; ?></title>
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
                <a class="nav-link" href="users.php">Users</a>
                <a class="nav-link" href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2>Branch Management</h2>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addBranchModal">
                        <i class="fas fa-plus"></i> Add New Branch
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

                <!-- Branches Table -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">All Branches</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Name</th>
                                        <th>Address</th>
                                        <th>Phone</th>
                                        <th>Email</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($branches as $branch): ?>
                                        <tr>
                                            <td><?php echo $branch['id']; ?></td>
                                            <td><strong><?php echo htmlspecialchars($branch['name']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($branch['address'] ?? 'N/A'); ?></td>
                                            <td><?php echo htmlspecialchars($branch['phone'] ?? 'N/A'); ?></td>
                                            <td><?php echo htmlspecialchars($branch['email'] ?? 'N/A'); ?></td>
                                            <td>
                                                <button class="btn btn-sm btn-outline-primary" 
                                                        onclick="editBranch(<?php echo $branch['id']; ?>)">
                                                    <i class="fas fa-edit"></i> Edit
                                                </button>
                                                <button class="btn btn-sm btn-outline-danger" 
                                                        onclick="deleteBranch(<?php echo $branch['id']; ?>, '<?php echo htmlspecialchars($branch['name']); ?>')">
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

    <!-- Add Branch Modal -->
    <div class="modal fade" id="addBranchModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Branch</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add_branch">
                        <div class="mb-3">
                            <label for="name" class="form-label">Branch Name *</label>
                            <input type="text" class="form-control" id="name" name="name" required>
                        </div>
                        <div class="mb-3">
                            <label for="address" class="form-label">Address</label>
                            <textarea class="form-control" id="address" name="address" rows="3"></textarea>
                        </div>
                        <div class="mb-3">
                            <label for="phone" class="form-label">Phone</label>
                            <input type="tel" class="form-control" id="phone" name="phone">
                        </div>
                        <div class="mb-3">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" class="form-control" id="email" name="email">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add Branch</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Branch Modal -->
    <div class="modal fade" id="editBranchModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Branch</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="" id="editBranchForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="edit_branch">
                        <input type="hidden" name="branch_id" id="edit_branch_id">
                        <div class="mb-3">
                            <label for="edit_name" class="form-label">Branch Name *</label>
                            <input type="text" class="form-control" id="edit_name" name="name" required>
                        </div>
                        <div class="mb-3">
                            <label for="edit_address" class="form-label">Address</label>
                            <textarea class="form-control" id="edit_address" name="address" rows="3"></textarea>
                        </div>
                        <div class="mb-3">
                            <label for="edit_phone" class="form-label">Phone</label>
                            <input type="tel" class="form-control" id="edit_phone" name="phone">
                        </div>
                        <div class="mb-3">
                            <label for="edit_email" class="form-label">Email</label>
                            <input type="email" class="form-control" id="edit_email" name="email">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Branch</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteBranchModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Confirm Delete</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete the branch "<span id="delete_branch_name"></span>"?</p>
                    <p class="text-danger">This action cannot be undone.</p>
                </div>
                <form method="POST" action="" id="deleteBranchForm">
                    <input type="hidden" name="action" value="delete_branch">
                    <input type="hidden" name="branch_id" id="delete_branch_id">
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">Delete Branch</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function editBranch(id) {
            // Fetch branch data via AJAX or use inline data
            const branches = <?php echo json_encode($branches); ?>;
            const branch = branches.find(b => b.id == id);
            
            if (branch) {
                document.getElementById('edit_branch_id').value = branch.id;
                document.getElementById('edit_name').value = branch.name;
                document.getElementById('edit_address').value = branch.address || '';
                document.getElementById('edit_phone').value = branch.phone || '';
                document.getElementById('edit_email').value = branch.email || '';
                
                new bootstrap.Modal(document.getElementById('editBranchModal')).show();
            }
        }

        function deleteBranch(id, name) {
            document.getElementById('delete_branch_id').value = id;
            document.getElementById('delete_branch_name').textContent = name;
            new bootstrap.Modal(document.getElementById('deleteBranchModal')).show();
        }
    </script>
</body>
</html>
