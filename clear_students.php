<?php
// Direct database connection without session requirements
$host = 'localhost';
$user = 'root';
$pass = '';
$dbname = 'sara_joy_schools';

try {
    $conn = new PDO("mysql:host=$host;dbname=$dbname", $user, $pass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Count students before deletion
    $count_query = "SELECT COUNT(*) as total FROM students";
    $count_stmt = $conn->prepare($count_query);
    $count_stmt->execute();
    $student_count = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    echo "=== Student Deletion Process ===\n";
    echo "Found $student_count students in the database.\n";
    
    if ($student_count > 0) {
        // Delete all students
        $delete_query = "DELETE FROM students";
        $delete_stmt = $conn->prepare($delete_query);
        $delete_stmt->execute();
        
        $deleted_count = $delete_stmt->rowCount();
        
        // Reset auto-increment
        $reset_query = "ALTER TABLE students AUTO_INCREMENT = 1";
        $reset_stmt = $conn->prepare($reset_query);
        $reset_stmt->execute();
        
        echo "Successfully deleted $deleted_count students from the database.\n";
        echo "Reset auto-increment value for students table.\n";
    } else {
        echo "No students found to delete.\n";
    }
    
    echo "\n=== Process Complete ===\n";
    echo "All students have been successfully deleted from the system.\n";
    
} catch(PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
