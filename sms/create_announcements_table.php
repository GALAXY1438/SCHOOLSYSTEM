<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "<h2>Setting up Announcements Table</h2>";
    
    // Drop existing table if it exists
    echo "<p>Dropping old table if exists...</p>";
    $db->exec("DROP TABLE IF EXISTS announcements");
    echo "<p style='color: green;'>✓ Old table dropped</p>";
    
    // Create announcements table
    echo "<p>Creating new announcements table...</p>";
    $sql = "CREATE TABLE IF NOT EXISTS announcements (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(200) NOT NULL,
        message TEXT NOT NULL,
        target_audience ENUM('all', 'teachers', 'parents', 'students') DEFAULT 'all',
        priority ENUM('low', 'normal', 'high', 'urgent') DEFAULT 'normal',
        announcement_status ENUM('active', 'archived') DEFAULT 'active',
        created_by INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        expires_at TIMESTAMP NULL,
        FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE,
        INDEX idx_target (target_audience),
        INDEX idx_status (announcement_status),
        INDEX idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql);
    echo "<p style='color: green;'>✓ Announcements table created successfully!</p>";
    
    echo "<br><a href='announcements.php' style='padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px;'>Go to Announcements</a>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}
?>
