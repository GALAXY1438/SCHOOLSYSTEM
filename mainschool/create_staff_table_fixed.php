<?php
require_once 'config/database.php';

$db = (new Database())->connect();

try {
    // Create staff table
    $sql = "CREATE TABLE IF NOT EXISTS staff (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNIQUE NOT NULL,
        staff_id VARCHAR(20) UNIQUE NOT NULL,
        department VARCHAR(100),
        position VARCHAR(100),
        joining_date DATE,
        salary DECIMAL(10,2),
        national_id VARCHAR(50),
        address TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        INDEX idx_staff_id (staff_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql);
    
    echo "✅ Staff table created successfully!<br>";
    echo "You can now use the staff management system.<br>";
    echo "<a href='staff.php'>Go to Staff Management</a>";
    
} catch (PDOException $e) {
    echo "❌ Error creating staff table: " . $e->getMessage();
}
?>
