<?php
/**
 * Setup System Settings Table for Super Admin
 */

require_once 'config/database.php';

try {
    $database = new SuperAdminDatabase();
    $conn = $database->connect();
    
    if (!$conn) {
        throw new Exception("Database connection failed");
    }
    
    // Create system_settings table
    $sql = "CREATE TABLE IF NOT EXISTS system_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        setting_key VARCHAR(100) UNIQUE NOT NULL,
        setting_value TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )";
    
    $conn->exec($sql);
    
    // Insert default settings if they don't exist
    $default_settings = [
        'system_name' => 'School Management System',
        'system_email' => 'dantech1438@gmail.com',
        'system_phone' => '0706039116',
        'maintenance_mode' => '0',
        'sms_api_url' => '',
        'sms_api_key' => '',
        'sms_sender_id' => 'SCHOOL',
        'default_sms_credits' => '3',
        'payment_api_url' => '',
        'payment_api_key' => '',
        'payment_callback_url' => '',
        'currency' => 'KES'
    ];
    
    $stmt = $conn->prepare("INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES (?, ?)");
    
    foreach ($default_settings as $key => $value) {
        $stmt->execute([$key, $value]);
    }
    
    echo "✅ System settings table created successfully!<br>";
    echo "✅ Default settings inserted!<br>";
    echo "<br><a href='settings.php'>Go to Settings Page</a>";
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage();
}
?>