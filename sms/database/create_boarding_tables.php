<?php
require_once __DIR__ . '/../config/database.php';

$db = (new Database())->connect();

echo "<h2>Creating Boarding Management Tables...</h2>";

try {
    // Create hostels table
    $sql = "CREATE TABLE IF NOT EXISTS hostels (
        id INT AUTO_INCREMENT PRIMARY KEY,
        hostel_name VARCHAR(100) NOT NULL,
        hostel_type ENUM('boys', 'girls') NOT NULL,
        capacity INT NOT NULL DEFAULT 0,
        description TEXT,
        status ENUM('active', 'inactive') DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_type (hostel_type),
        INDEX idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql);
    echo "<p style='color: green;'>✅ Created hostels table</p>";
    
    // Create boarding_assignments table
    $sql = "CREATE TABLE IF NOT EXISTS boarding_assignments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id INT NOT NULL,
        hostel_id INT NOT NULL,
        room_number VARCHAR(20) NOT NULL,
        bed_number VARCHAR(20) NOT NULL,
        start_date DATE NOT NULL,
        end_date DATE NULL,
        status ENUM('active', 'inactive') DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
        FOREIGN KEY (hostel_id) REFERENCES hostels(id) ON DELETE CASCADE,
        INDEX idx_student (student_id),
        INDEX idx_hostel (hostel_id),
        INDEX idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql);
    echo "<p style='color: green;'>✅ Created boarding_assignments table</p>";
    
    echo "<h3 style='color: green;'>✅ All tables created successfully!</h3>";
    echo "<p><a href='../boarding_management.php' style='padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px;'>Go to Boarding Management</a></p>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Error: " . $e->getMessage() . "</p>";
}
?>
