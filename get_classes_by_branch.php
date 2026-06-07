<?php
require_once 'config.php';

// Check if user is Director
check_role('director');

$database = new Database();
$db = $database->connect();

$branch_id = isset($_GET['branch_id']) ? $_GET['branch_id'] : '';

header('Content-Type: application/json');

try {
    if (empty($branch_id)) {
        $query = "SELECT DISTINCT class_name FROM classes ORDER BY class_name";
        $stmt = $db->prepare($query);
    } else {
        $query = "SELECT class_name FROM classes WHERE branch_id = :branch_id ORDER BY class_name";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':branch_id', $branch_id);
    }

    $stmt->execute();
    $classes = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $classes = sort_classes($classes);

    echo json_encode(['classes' => $classes]);
} catch (Exception $e) {
    echo json_encode(['error' => 'Failed to fetch classes: ' . $e->getMessage(), 'classes' => []]);
}
?>
