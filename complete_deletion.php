<?php
// Complete the deletion of remaining students
$host = 'localhost';
$user = 'root';
$pass = '';
$dbname = 'sara_joy_schools';

try {
    $conn = new PDO("mysql:host=$host;dbname=$dbname", $user, $pass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "=== Final Student Deletion ===\n";
    
    // Delete any remaining students
    $delete_query = "DELETE FROM students";
    $delete_stmt = $conn->prepare($delete_query);
    $delete_stmt->execute();
    
    $deleted_count = $delete_stmt->rowCount();
    
    // Reset auto-increment
    $reset_query = "ALTER TABLE students AUTO_INCREMENT = 1";
    $reset_stmt = $conn->prepare($reset_query);
    $reset_stmt->execute();
    
    echo "Deleted $deleted_count remaining students.\n";
    echo "Reset auto-increment value.\n";
    
    // Verify final count
    $count_query = "SELECT COUNT(*) as total FROM students";
    $count_stmt = $conn->prepare($count_query);
    $count_stmt->execute();
    $final_count = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    echo "Final student count: $final_count\n";
    
    if ($final_count == 0) {
        echo "✓ SUCCESS: All students have been completely deleted from the system.\n";
    } else {
        echo "✗ WARNING: $final_count students still remain.\n";
    }
    
    echo "\n=== Process Complete ===\n";
    
} catch(PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
