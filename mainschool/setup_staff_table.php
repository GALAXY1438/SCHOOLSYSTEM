<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Setting Up Staff Management System</h2>";

try {
    // Create staff table
    $db->exec("
        CREATE TABLE IF NOT EXISTS staff (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNIQUE NOT NULL,
            staff_id VARCHAR(20) UNIQUE NOT NULL,
            department VARCHAR(100),
            position VARCHAR(100),
            joining_date DATE,
            salary DECIMAL(10,2),
            national_id VARCHAR(50),
            address TEXT,
            emergency_contact VARCHAR(20),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_staff_id (staff_id),
            INDEX idx_department (department)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    
    echo "<p style='color: #2e7d32;'>✅ Staff table created successfully!</p>";
    
    // Check if table has data
    $stmt = $db->query("SELECT COUNT(*) FROM staff");
    $count = $stmt->fetchColumn();
    
    echo "<p>Current staff members: <strong>$count</strong></p>";
    
    echo "<hr>";
    echo "<div style='background: #e8f5e9; padding: 20px; border-radius: 8px; margin-top: 20px;'>";
    echo "<h3 style='color: #2e7d32; margin: 0 0 10px 0;'>✅ Staff Management System Ready!</h3>";
    echo "<p style='color: #5f6368; margin: 0;'>The staff table has been created. You can now manage staff members.</p>";
    echo "</div>";
    
    echo "<div style='margin-top: 20px;'>";
    echo "<a href='staff.php' style='display: inline-block; padding: 12px 24px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px; font-weight: 500;'>Go to Staff Management →</a>";
    echo "</div>";
    
} catch (Exception $e) {
    echo "<div style='background: #ffebee; padding: 20px; border-radius: 8px; margin-top: 20px;'>";
    echo "<h3 style='color: #d32f2f; margin: 0 0 10px 0;'>❌ Error</h3>";
    echo "<p style='color: #5f6368; margin: 0;'>" . htmlspecialchars($e->getMessage()) . "</p>";
    echo "</div>";
}
?>
