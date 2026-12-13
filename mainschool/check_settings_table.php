<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "Checking for settings tables...\n\n";

$tables = $db->query("SHOW TABLES LIKE '%setting%'")->fetchAll(PDO::FETCH_COLUMN);

if (empty($tables)) {
    echo "No settings table found. Creating settings table...\n\n";
    
    // Create settings table
    $sql = "CREATE TABLE IF NOT EXISTS settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        setting_name VARCHAR(100) UNIQUE NOT NULL,
        setting_value TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )";
    
    $db->exec($sql);
    echo "✓ Settings table created!\n\n";
    
    // Insert default settings
    $defaults = [
        ['school_name', 'School Management System'],
        ['school_phone', '+254 700 000 000'],
        ['school_email', 'info@school.com'],
        ['school_address', 'Nairobi, Kenya']
    ];
    
    $stmt = $db->prepare("INSERT INTO settings (setting_name, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    
    foreach ($defaults as $setting) {
        $stmt->execute($setting);
    }
    
    echo "✓ Default settings inserted!\n";
} else {
    echo "Found tables:\n";
    foreach ($tables as $table) {
        echo "- $table\n";
    }
}
