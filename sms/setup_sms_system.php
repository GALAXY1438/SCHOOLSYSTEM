<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "Setting up SMS system tables...\n";
    
    // Create api_settings table
    $sql1 = "CREATE TABLE IF NOT EXISTS api_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        api_type VARCHAR(50) NOT NULL,
        provider VARCHAR(100) NOT NULL,
        api_key TEXT NOT NULL,
        sender_id VARCHAR(50),
        is_active BOOLEAN DEFAULT TRUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_api_type (api_type)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql1);
    echo "✓ Created api_settings table\n";
    
    // Create sms_logs table
    $sql2 = "CREATE TABLE IF NOT EXISTS sms_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        recipient_type VARCHAR(50) NOT NULL,
        recipients_count INT DEFAULT 1,
        message TEXT NOT NULL,
        status ENUM('sent', 'failed', 'pending') DEFAULT 'pending',
        cost DECIMAL(10,2) DEFAULT 0.00,
        message_id VARCHAR(100),
        error_message TEXT,
        sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_status (status),
        INDEX idx_sent_at (sent_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql2);
    echo "✓ Created sms_logs table\n";
    
    // Create sms_templates table
    $sql3 = "CREATE TABLE IF NOT EXISTS sms_templates (
        id INT AUTO_INCREMENT PRIMARY KEY,
        template_name VARCHAR(100) NOT NULL,
        category VARCHAR(50) NOT NULL,
        message TEXT NOT NULL,
        placeholders TEXT COMMENT 'JSON array of available placeholders',
        is_active BOOLEAN DEFAULT TRUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_category (category),
        INDEX idx_active (is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql3);
    echo "✓ Created sms_templates table\n";
    
    // Add phone columns to existing tables if they don't exist
    try {
        $db->exec("ALTER TABLE parents ADD COLUMN phone VARCHAR(20) AFTER national_id");
        echo "✓ Added phone column to parents table\n";
    } catch (Exception $e) {
        echo "Phone column in parents: " . $e->getMessage() . "\n";
    }
    
    try {
        $db->exec("ALTER TABLE users ADD COLUMN phone VARCHAR(20) AFTER email");
        echo "✓ Added phone column to users table\n";
    } catch (Exception $e) {
        echo "Phone column in users: " . $e->getMessage() . "\n";
    }
    
    // Insert some default SMS templates
    $templates = [
        [
            'Welcome Message',
            'General',
            'Welcome to {school_name}! Your account has been created. Username: {username}, Password: {password}',
            '["school_name", "username", "password"]'
        ],
        [
            'Fee Reminder',
            'Finance',
            'Dear {parent_name}, this is a reminder that {student_name} has pending fees of KES {amount}. Please pay by {due_date}.',
            '["parent_name", "student_name", "amount", "due_date"]'
        ],
        [
            'Exam Results',
            'Academic',
            'Dear {parent_name}, {student_name} exam results are ready. Please check the parent portal or visit the school.',
            '["parent_name", "student_name"]'
        ],
        [
            'Meeting Notice',
            'General',
            'Dear {recipient_name}, you are invited to attend a meeting on {date} at {time}. Venue: {venue}. Thank you.',
            '["recipient_name", "date", "time", "venue"]'
        ],
        [
            'Holiday Notice',
            'General',
            'Dear parents, the school will be closed from {start_date} to {end_date} for {reason}. Classes resume on {resume_date}.',
            '["start_date", "end_date", "reason", "resume_date"]'
        ]
    ];
    
    $stmt = $db->prepare("INSERT IGNORE INTO sms_templates (template_name, category, message, placeholders) VALUES (?, ?, ?, ?)");
    
    foreach ($templates as $template) {
        $stmt->execute($template);
    }
    
    echo "✓ Inserted default SMS templates\n";
    
    // Verify tables
    $tables = ['api_settings', 'sms_logs', 'sms_templates'];
    foreach ($tables as $table) {
        try {
            $result = $db->query("SELECT COUNT(*) as count FROM $table");
            $count = $result->fetch()['count'];
            echo "✓ Table '$table' exists with $count records\n";
        } catch (Exception $e) {
            echo "❌ Table '$table' error: " . $e->getMessage() . "\n";
        }
    }
    
    echo "\n✅ SMS system setup completed successfully!\n";
    echo "Next steps:\n";
    echo "1. Configure your BlessedTexts API key in the SMS page\n";
    echo "2. Test sending SMS messages\n";
    
} catch (Exception $e) {
    echo "❌ Error setting up SMS system: " . $e->getMessage() . "\n";
}
?>