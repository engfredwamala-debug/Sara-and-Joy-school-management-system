<?php
// Simple database test
echo "<h2>Database Connection Test</h2>";

try {
    $pdo = new PDO("mysql:host=localhost;dbname=sara_joy_schools", 'root', '');
    echo "<p style='color: green;'>✓ Database connection successful</p>";
    
    // Check if users table exists
    $stmt = $pdo->query("SHOW TABLES LIKE 'users'");
    if ($stmt->rowCount() > 0) {
        echo "<p style='color: green;'>✓ Users table exists</p>";
        
        // Check Director user
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = 'director'");
        $stmt->execute();
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user) {
            echo "<p style='color: green;'>✓ Director user found</p>";
            echo "<pre>";
            print_r($user);
            echo "</pre>";
            
            // Test password verification
            if (password_verify('password123', $user['password_hash'])) {
                echo "<p style='color: green;'>✓ Password verification PASSED</p>";
            } else {
                echo "<p style='color: red;'>✗ Password verification FAILED</p>";
                echo "<p>Updating password hash...</p>";
                
                $new_hash = password_hash('password123', PASSWORD_DEFAULT);
                $update = $pdo->prepare("UPDATE users SET password_hash = :hash WHERE username = 'director'");
                $update->bindParam(':hash', $new_hash);
                $update->execute();
                
                echo "<p style='color: green;'>✓ Password updated successfully</p>";
                echo "<p><strong>Now try logging in with:</strong></p>";
                echo "<p>Username: director</p>";
                echo "<p>Password: password123</p>";
            }
        } else {
            echo "<p style='color: red;'>✗ Director user not found</p>";
        }
    } else {
        echo "<p style='color: red;'>✗ Users table doesn't exist</p>";
    }
    
} catch(PDOException $e) {
    echo "<p style='color: red;'>✗ Database error: " . $e->getMessage() . "</p>";
}
?>
