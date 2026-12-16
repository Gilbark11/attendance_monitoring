<?php
if (php_sapi_name() !== 'cli') { http_response_code(403); exit('Forbidden: CLI only.'); }
/**
 * Database Setup Script - Direct Execution
 */

$host = 'localhost';
$username = 'root';
$password = '';

try {
    // Connect without database
    $pdo = new PDO("mysql:host=$host;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    
    echo "<h2>Connected to MySQL successfully</h2>";
    
    // Step 1: Create database
    try {
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `ojt_attendance` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        echo "<span style='color:green'>✓ Database created/verified</span><br>";
    } catch (PDOException $e) {
        echo "<span style='color:red'>✗ Create DB error: " . htmlspecialchars($e->getMessage()) . "</span><br>";
    }
    
    // Step 2: Connect to the database
    $pdo = new PDO("mysql:host=$host;dbname=ojt_attendance;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    
    echo "<span style='color:green'>✓ Connected to ojt_attendance</span><br>";
    
    // Step 3: Read and execute schema (skip CREATE DATABASE and USE lines)
    $sql = file_get_contents(__DIR__ . '/sql/schema.sql');
    
    // Remove CREATE DATABASE, USE, START TRANSACTION, COMMIT, SET lines
    $lines = explode("\n", $sql);
    $filtered = [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if (empty($trimmed)) continue;
        if (str_starts_with($trimmed, '--')) continue;
        if (stripos($trimmed, 'CREATE DATABASE') === 0) continue;
        if (stripos($trimmed, 'USE ') === 0) continue;
        if (stripos($trimmed, 'START TRANSACTION') === 0) continue;
        if (stripos($trimmed, 'COMMIT') === 0) continue;
        if (stripos($trimmed, 'SET SQL_MODE') === 0) continue;
        if (stripos($trimmed, 'SET time_zone') === 0) continue;
        $filtered[] = $line;
    }
    
    $cleanSql = implode("\n", $filtered);
    
    // Split by semicolon
    $statements = array_filter(array_map('trim', explode(';', $cleanSql)));
    
    $success = 0;
    foreach ($statements as $stmt) {
        if (empty($stmt)) continue;
        try {
            $pdo->exec($stmt);
            $success++;
        } catch (PDOException $e) {
            $code = $e->getCode();
            if ($code !== '42S01') { // Ignore "table exists"
                echo "<span style='color:orange'>Warning: " . htmlspecialchars($e->getMessage()) . " in " . substr($stmt, 0, 80) . "</span><br>";
            }
        }
    }
    
    echo "<h3>Executed $success table/insert statements</h3>";
    
    // Verify
    $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM users WHERE role='student'");
    $count = $stmt->fetch()['cnt'];
    
    echo "<h2 style='color:green'>✓ Database setup complete! Students: $count</h2>";
    echo "<p><a href='login.php' class='btn btn-primary'>Go to Login</a></p>";
    echo "<hr><small>Admin: ADMIN001 / admin123</small><br>";
    echo "<small>Students: 2023-0001 to 2023-0005 / student123</small>";
    
} catch (PDOException $e) {
    echo "<h2 style='color:red'>Setup Failed: " . htmlspecialchars($e->getMessage()) . "</h2>";
    echo "<ul><li>Is MySQL running in XAMPP?</li><li>Check credentials (root / empty)</li></ul>";
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Database Setup</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="container py-5">
</body>
</html>