<?php
require_once 'config/database.php';

$db = (new Database())->connect();

$sql = "CREATE TABLE IF NOT EXISTS parent_teacher_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    parent_id INT NOT NULL,
    teacher_id INT NOT NULL,
    sender_type ENUM('parent', 'teacher') NOT NULL,
    message TEXT NOT NULL,
    is_read BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (parent_id) REFERENCES parents(id),
    FOREIGN KEY (teacher_id) REFERENCES teachers(id),
    INDEX idx_parent_teacher (parent_id, teacher_id),
    INDEX idx_created (created_at)
)";

try {
    $db->exec($sql);
    echo "✓ Parent-teacher messages table created successfully!\n";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
