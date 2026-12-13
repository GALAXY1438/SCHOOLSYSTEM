<?php
/**
 * Setup SMS API Settings Table
 * Run this once to create the sms_api_settings table
 */

require_once 'config/database.php';

try {
    $db = (new SuperAdminDatabase())->connect();
    
    // Create sms_api_settings table
    $sql = "CREATE TABLE IF NOT EXISTS sms_api_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        provider VARCHAR(50) NOT NULL UNIQUE,
        api_key VARCHAR(255) NOT NULL,
        sender_id VARCHAR(11) NOT NULL,
        api_url VARCHAR(500) NOT NULL,
        is_active TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_provider (provider),
        INDEX idx_is_active (is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql);
    
    echo "✓ SMS API Settings table created successfully!\n";
    echo "\nTable Structure:\n";
    echo "- id: Primary key\n";
    echo "- provider: SMS provider name (e.g., 'blessedtexts')\n";
    echo "- api_key: API key from SMS provider\n";
    echo "- sender_id: Sender ID (max 11 characters)\n";
    echo "- api_url: API endpoint URL\n";
    echo "- is_active: Whether this configuration is active\n";
    echo "- created_at: Record creation timestamp\n";
    echo "- updated_at: Last update timestamp\n";
    
    echo "\n✓ Setup completed successfully!\n";
    echo "\nNext steps:\n";
    echo "1. Login to super admin portal\n";
    echo "2. Navigate to SMS API menu\n";
    echo "3. Enter your Blessed Texts credentials\n";
    echo "4. Save the configuration\n";
    
} catch (PDOException $e) {
    echo "✗ Error creating table: " . $e->getMessage() . "\n";
    exit(1);
}
