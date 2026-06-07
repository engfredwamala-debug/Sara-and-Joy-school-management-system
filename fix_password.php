<?php
// This script will update the Director password to 'password123'
// Run this once after importing the database

// Database configuration
$host = 'localhost';
$user = 'root';
$pass = '';
$dbname = 'sara_joy_schools';

try {
    // Connect to database
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Hash the password
    $password = 'password123';
    $password_hash = password_hash($password, PASSWORD_DEFAULT);
    
    // Update the Director's password
    $stmt = $pdo->prepare("UPDATE users SET password_hash = :password_hash WHERE username = 'director'");
    $stmt->bindParam(':password_hash', $password_hash);
    $stmt->execute();
    
    echo "Password updated successfully!\n";
    echo "Username: director\n";
    echo "Password: password123\n";
    echo "You can now login at: http://localhost/school_management_system/ or via your ngrok URL (/school_management_system/)\n";
    echo "\nIMPORTANT: Delete this file after use for security!";
    
} catch(PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>
