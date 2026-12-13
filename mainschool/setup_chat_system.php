<?php
require_once 'config/database.php';

$db = (new Database())->connect();

try {
    // Drop existing table if it exists
    $db->exec("DROP TABLE IF EXISTS chat_messages");
    
    // Create chat_messages table with new structure
    $db->exec("
        CREATE TABLE chat_messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            sender_type ENUM('teacher', 'student') NOT NULL,
            sender_id INT NOT NULL,
            receiver_type ENUM('teacher', 'student') NOT NULL,
            receiver_id INT NOT NULL,
            message TEXT NOT NULL,
            is_read BOOLEAN DEFAULT FALSE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_sender (sender_type, sender_id),
            INDEX idx_receiver (receiver_type, receiver_id),
            INDEX idx_conversation (sender_type, sender_id, receiver_type, receiver_id),
            INDEX idx_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    
    echo "✓ Chat system setup completed successfully!<br>";
    echo "✓ chat_messages table created with new structure<br>";
    echo "<br><a href='teacher_chat.php'>Go to Live Chat</a>";
    
} catch (PDOException $e) {
    echo "Error setting up chat system: " . $e->getMessage();
}
