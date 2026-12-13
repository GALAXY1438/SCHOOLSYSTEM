<?php
/**
 * Simple Database Setup Script
 * Direct execution of SQL statements
 */

require_once 'config/database.php';

echo "<!DOCTYPE html>
<html>
<head>
    <title>SMS Database Setup - Simple</title>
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
        pre { background: #f5f5f5; padding: 15px; border-radius: 4px; overflow-x: auto; font-size: 12px; }
    </style>
</head>
<body>
    <div class='container'>
        <h1>🏫 SMS Database Setup - Simple Version</h1>
        <p>This script will create the database and tables directly.</p>
";

try {
    // Connect to MySQL
    $host = DB_HOST;
    $user = DB_USER;
    $pass = DB_PASS;
    $dbname = DB_NAME;
    
    echo "<div class='step'>";
    echo "<h3>Step 1: Connecting to MySQL</h3>";
    
    $pdo = new PDO("mysql:host=$host", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "<div class='success'>✓ Connected to MySQL server</div>";
    echo "</div>";
    
    // Create database
    echo "<div class='step'>";
    echo "<h3>Step 2: Creating Database</h3>";
    
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbname` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `$dbname`");
    
    echo "<div class='success'>✓ Database '$dbname' created and selected</div>";
    echo "</div>";
    
    // Create tables directly
    echo "<div class='step'>";
    echo "<h3>Step 3: Creating Tables</h3>";
    
    $tables_created = 0;
    
    // Users table
    $sql = "CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) UNIQUE NOT NULL,
        email VARCHAR(100) UNIQUE NOT NULL,
        password VARCHAR(255) NOT NULL,
        full_name VARCHAR(100) NOT NULL,
        phone VARCHAR(20),
        role ENUM('super_admin', 'teacher', 'parent') NOT NULL,
        status ENUM('active', 'inactive', 'suspended') DEFAULT 'active',
        profile_photo VARCHAR(255),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        last_login TIMESTAMP NULL,
        INDEX idx_username (username),
        INDEX idx_email (email),
        INDEX idx_role (role),
        INDEX idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $pdo->exec($sql);
    echo "<div style='font-size: 12px; color: #666;'>✓ users table created</div>";
    $tables_created++;
    
    // Teachers table
    $sql = "CREATE TABLE IF NOT EXISTS teachers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNIQUE NOT NULL,
        teacher_id VARCHAR(20) UNIQUE NOT NULL,
        subject VARCHAR(100),
        qualification VARCHAR(255),
        experience_years INT DEFAULT 0,
        joining_date DATE,
        salary DECIMAL(10,2),
        address TEXT,
        emergency_contact VARCHAR(20),
        national_id VARCHAR(50),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        INDEX idx_teacher_id (teacher_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $pdo->exec($sql);
    echo "<div style='font-size: 12px; color: #666;'>✓ teachers table created</div>";
    $tables_created++;
    
    // Students table
    $sql = "CREATE TABLE IF NOT EXISTS students (
        id INT AUTO_INCREMENT PRIMARY KEY,
        admission_number VARCHAR(20) UNIQUE NOT NULL,
        first_name VARCHAR(50) NOT NULL,
        last_name VARCHAR(50) NOT NULL,
        date_of_birth DATE,
        gender ENUM('Male', 'Female', 'Other'),
        class_id INT,
        stream VARCHAR(20),
        admission_date DATE,
        status ENUM('active', 'graduated', 'transferred', 'expelled') DEFAULT 'active',
        photo VARCHAR(255),
        address TEXT,
        medical_info TEXT,
        INDEX idx_admission (admission_number),
        INDEX idx_class (class_id),
        INDEX idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $pdo->exec($sql);
    echo "<div style='font-size: 12px; color: #666;'>✓ students table created</div>";
    $tables_created++;
    
    // Parents table
    $sql = "CREATE TABLE IF NOT EXISTS parents (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNIQUE NOT NULL,
        national_id VARCHAR(50),
        occupation VARCHAR(100),
        address TEXT,
        emergency_contact VARCHAR(20),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $pdo->exec($sql);
    echo "<div style='font-size: 12px; color: #666;'>✓ parents table created</div>";
    $tables_created++;
    
    // Student-Parent Relationship
    $sql = "CREATE TABLE IF NOT EXISTS student_parents (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id INT NOT NULL,
        parent_id INT NOT NULL,
        relationship ENUM('Father', 'Mother', 'Guardian', 'Other') NOT NULL,
        is_primary BOOLEAN DEFAULT FALSE,
        FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
        FOREIGN KEY (parent_id) REFERENCES parents(id) ON DELETE CASCADE,
        INDEX idx_student (student_id),
        INDEX idx_parent (parent_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $pdo->exec($sql);
    echo "<div style='font-size: 12px; color: #666;'>✓ student_parents table created</div>";
    $tables_created++;
    
    // Classes table
    $sql = "CREATE TABLE IF NOT EXISTS classes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        class_name VARCHAR(50) NOT NULL,
        class_teacher_id INT,
        capacity INT DEFAULT 40,
        academic_year VARCHAR(10),
        FOREIGN KEY (class_teacher_id) REFERENCES teachers(id) ON DELETE SET NULL,
        INDEX idx_class_name (class_name),
        INDEX idx_year (academic_year)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $pdo->exec($sql);
    echo "<div style='font-size: 12px; color: #666;'>✓ classes table created</div>";
    $tables_created++;
    
    // Continue with remaining tables...
    $remaining_tables = [
        "subjects" => "CREATE TABLE IF NOT EXISTS subjects (
            id INT AUTO_INCREMENT PRIMARY KEY,
            subject_name VARCHAR(100) NOT NULL,
            subject_code VARCHAR(20) UNIQUE,
            description TEXT,
            INDEX idx_code (subject_code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        
        "class_subjects" => "CREATE TABLE IF NOT EXISTS class_subjects (
            id INT AUTO_INCREMENT PRIMARY KEY,
            class_id INT NOT NULL,
            subject_id INT NOT NULL,
            teacher_id INT,
            FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
            FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
            FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE SET NULL,
            UNIQUE KEY unique_class_subject (class_id, subject_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        
        "attendance" => "CREATE TABLE IF NOT EXISTS attendance (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_id INT NOT NULL,
            attendance_date DATE NOT NULL,
            status ENUM('Present', 'Absent', 'Late', 'Excused') NOT NULL,
            remarks TEXT,
            marked_by INT,
            FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
            FOREIGN KEY (marked_by) REFERENCES users(id) ON DELETE SET NULL,
            UNIQUE KEY unique_student_date (student_id, attendance_date),
            INDEX idx_date (attendance_date),
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        
        "security_logs" => "CREATE TABLE IF NOT EXISTS security_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            event_type VARCHAR(100) NOT NULL,
            ip_address VARCHAR(45) NOT NULL,
            user_id INT NULL,
            user_agent TEXT,
            details TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_event_type (event_type),
            INDEX idx_ip (ip_address),
            INDEX idx_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        
        "login_attempts" => "CREATE TABLE IF NOT EXISTS login_attempts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ip_address VARCHAR(45) NOT NULL,
            username VARCHAR(255) DEFAULT NULL,
            attempt_time DATETIME NOT NULL,
            success TINYINT(1) DEFAULT 0,
            user_agent TEXT,
            INDEX idx_ip (ip_address),
            INDEX idx_username (username),
            INDEX idx_time (attempt_time)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        
        "blocked_ips" => "CREATE TABLE IF NOT EXISTS blocked_ips (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ip_address VARCHAR(45) NOT NULL UNIQUE,
            blocked_at DATETIME NOT NULL,
            blocked_until DATETIME NOT NULL,
            reason VARCHAR(255),
            attempts_count INT DEFAULT 0,
            INDEX idx_ip (ip_address),
            INDEX idx_until (blocked_until)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];
    
    foreach ($remaining_tables as $table_name => $sql) {
        $pdo->exec($sql);
        echo "<div style='font-size: 12px; color: #666;'>✓ $table_name table created</div>";
        $tables_created++;
    }
    
    echo "<div class='success'>✓ Created $tables_created tables successfully</div>";
    echo "</div>";
    
    // Create default admin user
    echo "<div class='step'>";
    echo "<h3>Step 4: Creating Default Admin User</h3>";
    
    // Check if admin already exists
    $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'super_admin'");
    $admin_count = $stmt->fetchColumn();
    
    if ($admin_count == 0) {
        $default_password = password_hash('password', PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO users (username, email, password, full_name, role, status) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute(['admin', 'admin@school.com', $default_password, 'Super Administrator', 'super_admin', 'active']);
        
        echo "<div class='success'>✓ Default Super Admin created</div>";
        echo "<div class='info'>";
        echo "<strong>Default Login Credentials:</strong><br>";
        echo "Username: <code>admin</code><br>";
        echo "Password: <code>password</code><br>";
        echo "<strong>⚠ Please change this password after first login!</strong>";
        echo "</div>";
    } else {
        echo "<div class='success'>✓ Super Admin user already exists</div>";
    }
    echo "</div>";
    
    // Verify tables
    echo "<div class='step'>";
    echo "<h3>Step 5: Verifying Installation</h3>";
    
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    echo "<p>Found " . count($tables) . " tables in the database:</p>";
    
    echo "<div style='display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin: 10px 0;'>";
    foreach ($tables as $table) {
        echo "<div style='padding: 5px; background: #e8f5e9; color: #2e7d32; border-radius: 3px; font-size: 12px;'>✓ $table</div>";
    }
    echo "</div>";
    
    echo "<div class='success'>✓ Database setup completed successfully!</div>";
    echo "</div>";
    
    // Success message
    echo "<div class='step'>";
    echo "<h3>🎉 Setup Complete!</h3>";
    echo "<div class='success'>";
    echo "<strong>Your School Management System is now ready!</strong><br><br>";
    echo "<strong>Next Steps:</strong><br>";
    echo "1. <a href='index.php' class='btn'>Go to SMS Portal</a><br><br>";
    echo "2. Login as Super Admin to configure the system<br>";
    echo "3. Change the default password immediately<br>";
    echo "4. Add teachers, students, and parents<br>";
    echo "5. Configure classes and subjects<br>";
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
    echo "<strong>Error Details:</strong><br>";
    echo "Message: " . htmlspecialchars($e->getMessage()) . "<br>";
    echo "File: " . $e->getFile() . "<br>";
    echo "Line: " . $e->getLine() . "<br><br>";
    
    echo "<strong>Current Configuration:</strong><br>";
    echo "Database Host: " . DB_HOST . "<br>";
    echo "Database User: " . DB_USER . "<br>";
    echo "Database Name: " . DB_NAME . "<br>";
    echo "</div>";
    echo "</div>";
}

echo "</div></body></html>";
?>