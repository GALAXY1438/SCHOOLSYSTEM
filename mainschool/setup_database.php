<?php
/**
 * Database Setup Script
 * Run this file to create the database and tables
 */

require_once 'config/database.php';

echo "<!DOCTYPE html>
<html>
<head>
    <title>SMS Database Setup</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 800px; margin: 50px auto; padding: 20px; background: #f5f5f5; }
        .container { background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        h1 { color: #1976d2; margin-bottom: 20px; }
        .success { color: green; padding: 10px; background: #e8f5e9; border-left: 4px solid green; margin: 10px 0; }
        .error { color: red; padding: 10px; background: #ffebee; border-left: 4px solid red; margin: 10px 0; }
        .info { color: blue; padding: 10px; background: #e3f2fd; border-left: 4px solid blue; margin: 10px 0; }
        .step { margin: 20px 0; padding: 15px; background: #f8f9fa; border-radius: 4px; }
        .btn { background: #1976d2; color: white; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer; text-decoration: none; display: inline-block; }
        .btn:hover { background: #1565c0; }
        pre { background: #f5f5f5; padding: 15px; border-radius: 4px; overflow-x: auto; }
    </style>
</head>
<body>
    <div class='container'>
        <h1>🏫 School Management System - Database Setup</h1>
        <p>This script will create the database and all required tables for the SMS.</p>
";

try {
    // Read the SQL file
    $sql_file = __DIR__ . '/database_schema.sql';
    
    if (!file_exists($sql_file)) {
        throw new Exception("database_schema.sql file not found!");
    }
    
    $sql_content = file_get_contents($sql_file);
    
    if (empty($sql_content)) {
        throw new Exception("database_schema.sql file is empty!");
    }
    
    echo "<div class='step'>";
    echo "<h3>Step 1: Reading SQL Schema</h3>";
    echo "<div class='success'>✓ Successfully read database_schema.sql</div>";
    echo "</div>";
    
    // Connect to MySQL (without specifying database first)
    $host = DB_HOST;
    $user = DB_USER;
    $pass = DB_PASS;
    $dbname = DB_NAME;
    
    echo "<div class='step'>";
    echo "<h3>Step 2: Connecting to MySQL</h3>";
    
    // First, connect without database to create it if needed
    $pdo = new PDO("mysql:host=$host", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Create database if it doesn't exist
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbname` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    echo "<div class='success'>✓ Database '$dbname' created/verified</div>";
    
    // Now connect to the specific database
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "<div class='success'>✓ Connected to MySQL server</div>";
    echo "</div>";
    
    // Split SQL into individual statements
    // Remove comments and empty lines first
    $lines = explode("\n", $sql_content);
    $clean_sql = '';
    
    foreach ($lines as $line) {
        $line = trim($line);
        // Skip empty lines and comment lines
        if (empty($line) || strpos($line, '--') === 0) {
            continue;
        }
        $clean_sql .= $line . "\n";
    }
    
    // Split by semicolon and filter
    $statements = array_filter(
        array_map('trim', explode(';', $clean_sql)),
        function($stmt) {
            $stmt = trim($stmt);
            return !empty($stmt) && 
                   !preg_match('/^\s*--/', $stmt) && 
                   !preg_match('/^\s*\/\*/', $stmt) &&
                   strlen($stmt) > 10; // Ignore very short statements
        }
    );
    
    echo "<div class='step'>";
    echo "<h3>Step 3: Executing SQL Statements</h3>";
    echo "<p>Found " . count($statements) . " SQL statements to execute.</p>";
    
    // Debug: Show first few characters of each statement
    echo "<div style='font-size: 12px; color: #666; margin: 10px 0;'>";
    echo "<strong>Statements to execute:</strong><br>";
    foreach (array_slice($statements, 0, 5) as $i => $stmt) {
        $preview = substr(trim($stmt), 0, 80);
        echo ($i + 1) . ". " . htmlspecialchars($preview) . "...<br>";
    }
    if (count($statements) > 5) {
        echo "... and " . (count($statements) - 5) . " more statements<br>";
    }
    echo "</div>";
    
    $executed = 0;
    $errors = 0;
    
    foreach ($statements as $statement) {
        try {
            $pdo->exec($statement);
            $executed++;
            
            // Show what was executed (first 100 chars)
            $preview = substr(trim($statement), 0, 100);
            if (strlen($statement) > 100) $preview .= '...';
            echo "<div style='margin: 5px 0; font-size: 12px; color: #666;'>✓ " . htmlspecialchars($preview) . "</div>";
            
        } catch (PDOException $e) {
            $errors++;
            $preview = substr(trim($statement), 0, 100);
            if (strlen($statement) > 100) $preview .= '...';
            echo "<div style='margin: 5px 0; font-size: 12px; color: #d32f2f;'>✗ " . htmlspecialchars($preview) . "</div>";
            echo "<div style='margin: 5px 0; font-size: 11px; color: #d32f2f; margin-left: 20px;'>Error: " . htmlspecialchars($e->getMessage()) . "</div>";
        }
    }
    
    echo "<div class='success'>✓ Executed $executed statements successfully</div>";
    if ($errors > 0) {
        echo "<div class='error'>⚠ $errors statements had errors (this is normal for existing tables)</div>";
    }
    echo "</div>";
    
    // Verify database and tables
    echo "<div class='step'>";
    echo "<h3>Step 4: Verifying Database Structure</h3>";
    
    // Connect to the SMS database
    $db = new Database();
    $conn = $db->connect();
    
    if (!$conn) {
        throw new Exception("Could not connect to SMS database!");
    }
    
    // Check tables
    $tables = $conn->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    
    $expected_tables = [
        'users', 'teachers', 'students', 'parents', 'student_parents',
        'classes', 'subjects', 'class_subjects', 'attendance', 'exams',
        'exam_results', 'fee_structure', 'fee_payments', 'timetable',
        'announcements', 'security_logs', 'login_attempts', 'blocked_ips'
    ];
    
    echo "<p>Found " . count($tables) . " tables in the database:</p>";
    echo "<div style='display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin: 10px 0;'>";
    
    foreach ($expected_tables as $table) {
        if (in_array($table, $tables)) {
            echo "<div style='padding: 5px; background: #e8f5e9; color: #2e7d32; border-radius: 3px; font-size: 12px;'>✓ $table</div>";
        } else {
            echo "<div style='padding: 5px; background: #ffebee; color: #c62828; border-radius: 3px; font-size: 12px;'>✗ $table</div>";
        }
    }
    echo "</div>";
    
    // Check if admin user exists
    $admin_check = $conn->query("SELECT COUNT(*) FROM users WHERE role = 'super_admin'")->fetchColumn();
    
    if ($admin_check > 0) {
        echo "<div class='success'>✓ Super Admin user found in database</div>";
    } else {
        echo "<div class='error'>⚠ No Super Admin user found. Creating default admin...</div>";
        
        // Create default admin
        $default_password = password_hash('password', PASSWORD_DEFAULT);
        $stmt = $conn->prepare("INSERT INTO users (username, email, password, full_name, role, status) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute(['admin', 'admin@school.com', $default_password, 'Super Administrator', 'super_admin', 'active']);
        
        echo "<div class='success'>✓ Default Super Admin created</div>";
        echo "<div class='info'>";
        echo "<strong>Default Login Credentials:</strong><br>";
        echo "Username: <code>admin</code><br>";
        echo "Password: <code>password</code><br>";
        echo "<strong>⚠ Please change this password after first login!</strong>";
        echo "</div>";
    }
    
    echo "</div>";
    
    // Success message
    echo "<div class='step'>";
    echo "<h3>🎉 Setup Complete!</h3>";
    echo "<div class='success'>";
    echo "<strong>Database setup completed successfully!</strong><br><br>";
    echo "Your School Management System is now ready to use.<br><br>";
    echo "<strong>Next Steps:</strong><br>";
    echo "1. <a href='index.php' class='btn'>Go to Main Page</a><br><br>";
    echo "2. Login as Super Admin to configure the system<br>";
    echo "3. Add teachers, students, and parents<br>";
    echo "4. Configure classes and subjects<br>";
    echo "</div>";
    echo "</div>";
    
} catch (Exception $e) {
    echo "<div class='error'>";
    echo "<strong>Setup Failed!</strong><br>";
    echo "Error: " . htmlspecialchars($e->getMessage());
    echo "</div>";
    
    echo "<div class='step'>";
    echo "<h3>Troubleshooting</h3>";
    echo "<div class='info'>";
    echo "<strong>Common Issues:</strong><br>";
    echo "1. <strong>Database connection failed:</strong> Check your .env file settings<br>";
    echo "2. <strong>Permission denied:</strong> Make sure MySQL user has CREATE DATABASE privileges<br>";
    echo "3. <strong>File not found:</strong> Make sure database_schema.sql exists<br><br>";
    
    echo "<strong>Current Configuration:</strong><br>";
    echo "Database Host: " . DB_HOST . "<br>";
    echo "Database User: " . DB_USER . "<br>";
    echo "Database Name: " . DB_NAME . "<br>";
    echo "</div>";
    echo "</div>";
}

echo "</div></body></html>";
?>