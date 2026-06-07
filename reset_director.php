<?php
// Comprehensive Director account reset script
// This will recreate the Director account with correct password hash

echo "<h2>Director Account Reset</h2>";

// Database configuration
$host = 'localhost';
$user = 'root';
$pass = '';
$dbname = 'sara_joy_schools';

try {
    // Connect to database
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "<p style='color: green;'>✓ Connected to database successfully</p>";
    
    // Check if Director user exists
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM users WHERE username = 'director'");
    $stmt->execute();
    $count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    echo "<p>Director users found: $count</p>";
    
    // Delete existing Director users
    $stmt = $pdo->prepare("DELETE FROM users WHERE username = 'director'");
    $stmt->execute();
    echo "<p style='color: orange;'>⚠ Removed existing Director accounts</p>";
    
    // Create new Director user with fresh password hash
    $password = 'password123';
    $password_hash = password_hash($password, PASSWORD_DEFAULT);
    
    $stmt = $pdo->prepare("INSERT INTO users (username, email, password_hash, full_name, role, branch_id, is_active) VALUES (:username, :email, :password_hash, :full_name, :role, :branch_id, :is_active)");
    $stmt->bindParam(':username', $username);
    $stmt->bindParam(':email', $email);
    $stmt->bindParam(':password_hash', $password_hash);
    $stmt->bindParam(':full_name', $full_name);
    $stmt->bindParam(':role', $role);
    $stmt->bindParam(':branch_id', $branch_id);
    $stmt->bindParam(':is_active', $is_active);
    
    $username = 'director';
    $email = 'director@sarajoyschools.edu';
    $full_name = 'System Director';
    $role = 'director';
    $branch_id = null;
    $is_active = 1;
    
    $stmt->execute();
    
    echo "<p style='color: green;'>✓ Director account created successfully</p>";
    
    // Test the password hash
    $test_password = 'password123';
    $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE username = 'director'");
    $stmt->execute();
    $stored_hash = $stmt->fetch(PDO::FETCH_ASSOC)['password_hash'];
    
    if (password_verify($test_password, $stored_hash)) {
        echo "<p style='color: green;'>✓ Password verification test PASSED</p>";
    } else {
        echo "<p style='color: red;'>✗ Password verification test FAILED</p>";
    }
    
    echo "<div style='background: #f0f0f0; padding: 20px; margin: 20px 0; border-radius: 5px;'>";
    echo "<h3>Login Credentials:</h3>";
    echo "<p><strong>Username:</strong> director</p>";
    echo "<p><strong>Password:</strong> password123</p>";
    echo "<p><strong>Login URL:</strong> Your local URL or the ngrok URL followed by <code>/school_management_system/</code></p>";
    echo "</div>";
    
    echo "<h3>Next Steps:</h3>";
    echo "<ol>";
    echo "<li>Open your local URL or the ngrok URL, then append <code>/school_management_system/</code></li>";
    echo "<li>Login with: director / password123</li>";
    echo "<li><strong>IMPORTANT:</strong> Delete this file (reset_director.php) for security!</li>";
    echo "</ol>";
    
} catch(PDOException $e) {
    echo "<p style='color: red;'>Database Error: " . $e->getMessage() . "</p>";
    echo "<p>Please check:</p>";
    echo "<ul>";
    echo "<li>XAMPP MySQL service is running</li>";
    echo "<li>Database 'sara_joy_schools' exists</li>";
    echo "<li>Database was imported correctly</li>";
    echo "</ul>";
}
?>
