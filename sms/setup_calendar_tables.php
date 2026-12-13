<?php
require_once 'config/database.php';

$db = (new Database())->connect();

try {
    // Create calendar_events table
    $db->exec("CREATE TABLE IF NOT EXISTS calendar_events (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        description TEXT,
        event_date DATE NOT NULL,
        event_time TIME,
        event_type VARCHAR(50),
        location VARCHAR(255),
        created_by INT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
        INDEX idx_event_date (event_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    echo "✅ Created calendar_events table<br>";
    
    // Create newsletters table
    $db->exec("CREATE TABLE IF NOT EXISTS newsletters (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        content TEXT,
        file_path VARCHAR(255),
        created_by INT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    echo "✅ Created newsletters table<br>";
    
    // Create uploads directory
    if (!file_exists('uploads/newsletters')) {
        mkdir('uploads/newsletters', 0777, true);
        echo "✅ Created uploads/newsletters directory<br>";
    }
    
    echo "<br>✅ Setup complete! You can now use the Calendar & Events page.<br>";
    echo "<a href='calendar.php' style='display: inline-block; margin-top: 10px; padding: 10px 20px; background: #2e7d32; color: white; text-decoration: none; border-radius: 4px;'>Go to Calendar</a>";
    
} catch (PDOException $e) {
    echo "❌ Error: " . $e->getMessage();
}
?>
