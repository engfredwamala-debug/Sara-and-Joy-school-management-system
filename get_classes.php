<?php
require_once 'config.php';

// Check if user is Director or Teacher
try {
    check_role(['director', 'teacher']);
} catch (Exception $e) {
    // Allow unauthenticated access for API calls if needed
}

$database = new Database();
$db = $database->connect();

// Get branch_id from request
$branch_id = isset($_GET['branch_id']) ? trim($_GET['branch_id']) : '';

// Set content type to JSON
header('Content-Type: application/json');

try {
    if (empty($branch_id)) {
        // Get all classes from database
        $query = "SELECT DISTINCT class_name FROM classes ORDER BY class_name";
        $stmt = $db->prepare($query);
    } else {
        // Get classes for specific branch from database
        $query = "SELECT class_name FROM classes WHERE branch_id = :branch_id ORDER BY class_name";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':branch_id', $branch_id);
    }
    
    $stmt->execute();
    $classes = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $classes = sort_classes($classes);
    
    // Return classes as JSON
    echo json_encode(['classes' => $classes, 'success' => true]);
} catch (Exception $e) {
    echo json_encode(['error' => 'Failed to fetch classes: ' . $e->getMessage(), 'success' => false]);
}
?>
