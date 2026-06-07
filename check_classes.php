<?php
require_once 'config.php';

$database = new Database();
$db = $database->connect();

echo "<h2>Classes Available in System</h2>";

// Get all branches
$branches_query = "SELECT * FROM branches ORDER BY id";
$branches_stmt = $db->prepare($branches_query);
$branches_stmt->execute();
$branches = $branches_stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($branches as $branch) {
    echo "<h3>Branch: " . htmlspecialchars($branch['name']) . " (ID: " . $branch['id'] . ")</h3>";
    
    // Get classes for this branch
    $classes_query = "SELECT DISTINCT class FROM students WHERE branch_id = :branch_id AND class IS NOT NULL AND class != '' ORDER BY class";
    $classes_stmt = $db->prepare($classes_query);
    $classes_stmt->bindParam(':branch_id', $branch['id']);
    $classes_stmt->execute();
    $classes = $classes_stmt->fetchAll(PDO::FETCH_COLUMN);
    
    if (!empty($classes)) {
        echo "<ul>";
        foreach ($classes as $class) {
            echo "<li>" . htmlspecialchars($class) . "</li>";
        }
        echo "</ul>";
    } else {
        echo "<p>No classes found for this branch.</p>";
    }
    
    echo "<hr>";
}

// Also show what get_classes.php would return for each branch
echo "<h2>Classes Defined in get_classes.php</h2>";

foreach ($branches as $branch) {
    echo "<h4>" . htmlspecialchars($branch['name']) . " (Branch ID: " . $branch['id'] . ")</h4>";
    
    // Simulate get_classes.php logic
    $classes = [];
    if ($branch['id'] == 2) { // Signature Campus
        $classes = [
            'Primary One', 'Primary Two', 'Primary Three', 'Primary Four', 
            'Primary Five', 'Primary Six', 'Primary Seven'
        ];
    } elseif ($branch['id'] == 3) { // Kinder Craze Campus
        $classes = [
            'Kinder One', 'Kinder Two', 'Kinder Three'
        ];
    } elseif ($branch['id'] == 1) { // Paradise Campus
        $classes = [
            'Class One', 'Class Two', 'Class Three', 'Class Four', 
            'Class Five', 'Class Six', 'Class Seven'
        ];
    }
    
    if (!empty($classes)) {
        echo "<ul>";
        foreach ($classes as $class) {
            echo "<li>" . htmlspecialchars($class) . "</li>";
        }
        echo "</ul>";
    }
}

echo "<h2>Total Students per Class</h2>";
$stats_query = "SELECT class, COUNT(*) as student_count FROM students WHERE class IS NOT NULL AND class != '' GROUP BY class ORDER BY student_count DESC";
$stats_stmt = $db->prepare($stats_query);
$stats_stmt->execute();
$stats = $stats_stmt->fetchAll(PDO::FETCH_ASSOC);

if (!empty($stats)) {
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>Class</th><th>Number of Students</th></tr>";
    foreach ($stats as $stat) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($stat['class']) . "</td>";
        echo "<td>" . $stat['student_count'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>No students found in any class.</p>";
}
?>
