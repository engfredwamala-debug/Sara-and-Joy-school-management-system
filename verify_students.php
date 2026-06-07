<?php
// Verify student deletion
$host = 'localhost';
$user = 'root';
$pass = '';
$dbname = 'sara_joy_schools';

try {
    $conn = new PDO("mysql:host=$host;dbname=$dbname", $user, $pass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Count students after deletion
    $count_query = "SELECT COUNT(*) as total FROM students";
    $count_stmt = $conn->prepare($count_query);
    $count_stmt->execute();
    $student_count = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    echo "=== Verification Results ===\n";
    echo "Current number of students in database: $student_count\n";
    
    if ($student_count == 0) {
        echo "✓ SUCCESS: All students have been successfully deleted.\n";
    } else {
        echo "✗ WARNING: There are still $student_count students in the database.\n";
        
        // Show remaining students
        $list_query = "SELECT id, admission_number, full_name FROM students LIMIT 5";
        $list_stmt = $conn->prepare($list_query);
        $list_stmt->execute();
        $students = $list_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo "Remaining students (up to 5):\n";
        foreach ($students as $student) {
            echo "- ID: {$student['id']}, Admission: {$student['admission_number']}, Name: {$student['full_name']}\n";
        }
    }
    
    echo "\n=== Verification Complete ===\n";
    
} catch(PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
