<?php
require_once 'config/database.php';

$db = (new Database())->connect();

try {
    // Create notifications table
    $sql = "CREATE TABLE IF NOT EXISTS teacher_notifications (
        id INT PRIMARY KEY AUTO_INCREMENT,
        teacher_id INT NOT NULL,
        title VARCHAR(255) NOT NULL,
        message TEXT NOT NULL,
        target_type ENUM('specific_class', 'all_classes', 'specific_stream') NOT NULL,
        class_id INT NULL,
        stream_name VARCHAR(100) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE,
        FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE
    )";
    
    $db->exec($sql);
    
    echo "Notifications table created successfully!";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
