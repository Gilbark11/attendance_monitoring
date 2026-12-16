<?php
if (php_sapi_name() !== 'cli') { http_response_code(403); exit('Forbidden: CLI only.'); }
/**
 * Update passwords in existing database
 */

$host = 'localhost';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=ojt_attendance;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    
    echo "<h2>Connected to database</h2>";
    
    // Admin password: admin123
    $adminHash = password_hash('admin123', PASSWORD_BCRYPT, ['cost' => 10]);
    $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE student_id = 'ADMIN001'");
    $stmt->execute([$adminHash]);
    echo "<span style='color:green'>✓ Admin password updated</span><br>";
    
    // Student password: student123
    $studentHash = password_hash('student123', PASSWORD_BCRYPT, ['cost' => 10]);
    $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE role = 'student'");
    $stmt->execute([$studentHash]);
    echo "<span style='color:green'>✓ Student passwords updated (" . $stmt->rowCount() . " rows)</span><br>";
    
    // Verify
    $stmt = $pdo->query("SELECT student_id, password FROM users");
    echo "<h3>Current users:</h3><ul>";
    foreach ($stmt->fetchAll() as $row) {
        echo "<li>{$row['student_id']} - " . substr($row['password'], 0, 30) . "...</li>";
    }
    echo "</ul>";
    
    echo "<h2 style='color:green'>✓ Passwords fixed!</h2>";
    echo "<p><a href='login.php' class='btn btn-primary'>Go to Login</a></p>";
    echo "<hr>";
    echo "<strong>Login credentials:</strong><br>";
    echo "Admin: ADMIN001 / admin123<br>";
    echo "Students: 2023-0001 to 2023-0005 / student123<br>";
    echo "<br><strong>Note:</strong> Students must change password on first login";
    
} catch (PDOException $e) {
    echo "<h2 style='color:red'>Error: " . htmlspecialchars($e->getMessage()) . "</h2>";
}
?>