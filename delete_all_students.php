<?php
require_once 'config.php';

// Check if user is Director
check_role('director');

$database = new Database();
$db = $database->connect();

try {
    // Start transaction
    $db->beginTransaction();
    
    // Count students before deletion
    $count_query = "SELECT COUNT(*) as total FROM students";
    $count_stmt = $db->prepare($count_query);
    $count_stmt->execute();
    $student_count = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    if ($student_count == 0) {
        echo "No students found in the database.<br>";
    } else {
        echo "Found $student_count students in the database.<br>";
        
        // Delete all students
        $delete_query = "DELETE FROM students";
        $delete_stmt = $db->prepare($delete_query);
        $delete_stmt->execute();
        
        $deleted_count = $delete_stmt->rowCount();
        
        // Commit transaction
        $db->commit();
        
        echo "Successfully deleted $deleted_count students from the database.<br>";
    }
    
    // Reset auto-increment
    $reset_query = "ALTER TABLE students AUTO_INCREMENT = 1";
    $reset_stmt = $db->prepare($reset_query);
    $reset_stmt->execute();
    
    echo "Reset auto-increment value for students table.<br>";
    
    echo "<br><strong>All students have been successfully deleted from the system.</strong><br>";
    echo "<a href='students_director.php'>Return to Students Management</a>";
    
} catch(PDOException $e) {
    // Rollback transaction on error
    $db->rollBack();
    echo "Error deleting students: " . $e->getMessage();
}
?>
