<?php
/**
 * Import Existing Schools into Super Admin System
 * This script scans existing school databases and registers them
 */

require_once 'config/database.php';

// Connect to super admin database
$superadmin_db = (new SuperAdminDatabase())->connect();

// Connect to school database
$school_host = "localhost";
$school_username = "root";
$school_password = "";
$school_db_name = "sms1"; // Your current school database

try {
    $school_db = new PDO("mysql:host=$school_host;dbname=$school_db_name", $school_username, $school_password);
    $school_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "🔄 Importing existing schools...\n\n";
    
    // Get school settings from the school database
    $stmt = $school_db->query("SELECT * FROM school_settings LIMIT 1");
    $school_settings = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$school_settings) {
        echo "❌ No school settings found in database.\n";
        exit(1);
    }
    
    // Generate unique school code and activation key
    $school_code = strtoupper(substr(preg_replace('/[^A-Z0-9]/', '', strtoupper($school_settings['school_name'])), 0, 6)) . rand(100, 999);
    $activation_key = strtoupper(bin2hex(random_bytes(8))); // 16 character key
    
    // Check if school already exists
    $stmt = $superadmin_db->prepare("SELECT id FROM registered_schools WHERE database_name = ?");
    $stmt->execute([$school_db_name]);
    
    if ($stmt->fetch()) {
        echo "⚠️  School already registered in super admin system.\n";
        
        // Show existing details
        $stmt = $superadmin_db->prepare("SELECT * FROM registered_schools WHERE database_name = ?");
        $stmt->execute([$school_db_name]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);
        
        echo "\n📋 EXISTING SCHOOL DETAILS:\n";
        echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
        echo "School Name: {$existing['school_name']}\n";
        echo "School Code: {$existing['school_code']}\n";
        echo "Activation Key: {$existing['activation_key']}\n";
        echo "Status: {$existing['subscription_status']}\n";
        echo "Plan: {$existing['subscription_plan']}\n";
        echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
        exit(0);
    }
    
    // Get counts from school database
    $student_count = $school_db->query("SELECT COUNT(*) FROM students WHERE status = 'active'")->fetchColumn();
    $teacher_count = $school_db->query("SELECT COUNT(*) FROM users WHERE role = 'teacher' AND status = 'active'")->fetchColumn();
    $class_count = $school_db->query("SELECT COUNT(*) FROM classes")->fetchColumn();
    
    // Insert into super admin database
    $stmt = $superadmin_db->prepare("
        INSERT INTO registered_schools (
            school_name, school_code, activation_key, database_name,
            contact_person, email, phone, address,
            subscription_status, subscription_plan,
            subscription_start, subscription_end,
            max_students, max_teachers, max_classes,
            current_students, current_teachers, current_classes,
            is_active, activation_date, created_by
        ) VALUES (
            ?, ?, ?, ?,
            ?, ?, ?, ?,
            'active', 'premium',
            CURDATE(), DATE_ADD(CURDATE(), INTERVAL 1 YEAR),
            1000, 100, 50,
            ?, ?, ?,
            1, NOW(), 1
        )
    ");
    
    $stmt->execute([
        $school_settings['school_name'],
        $school_code,
        $activation_key,
        $school_db_name,
        $school_settings['school_name'] . ' Admin',
        $school_settings['email'] ?? 'admin@school.com',
        $school_settings['phone'] ?? 'N/A',
        $school_settings['address'] ?? 'N/A',
        $student_count,
        $teacher_count,
        $class_count
    ]);
    
    echo "✅ School registered successfully!\n\n";
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
    echo "📋 SCHOOL REGISTRATION DETAILS:\n";
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
    echo "School Name: {$school_settings['school_name']}\n";
    echo "School Code: $school_code\n";
    echo "Activation Key: $activation_key\n";
    echo "Database: $school_db_name\n";
    echo "\n📊 CURRENT USAGE:\n";
    echo "Students: $student_count / 1000\n";
    echo "Teachers: $teacher_count / 100\n";
    echo "Classes: $class_count / 50\n";
    echo "\n💳 SUBSCRIPTION:\n";
    echo "Plan: Premium\n";
    echo "Status: Active\n";
    echo "Valid Until: " . date('Y-m-d', strtotime('+1 year')) . "\n";
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";
    echo "✨ You can now view this school in the Super Admin Dashboard!\n";
    
} catch (PDOException $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
    exit(1);
}
