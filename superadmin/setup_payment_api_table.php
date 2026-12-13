<?php
/**
 * Setup Payment API Settings Table
 * Run this once to create the payment_api_settings table
 */

require_once 'config/database.php';

try {
    $db = (new SuperAdminDatabase())->connect();
    
    // Create payment_api_settings table
    $sql = "CREATE TABLE IF NOT EXISTS payment_api_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        provider VARCHAR(50) NOT NULL UNIQUE,
        api_username VARCHAR(255) NOT NULL,
        api_password VARCHAR(255) NOT NULL,
        account_id VARCHAR(100) NOT NULL,
        auth_token TEXT NOT NULL,
        callback_url VARCHAR(500) NOT NULL,
        is_active TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_provider (provider),
        INDEX idx_is_active (is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql);
    
    echo "✓ Payment API Settings table created successfully!\n";
    echo "\nTable Structure:\n";
    echo "- id: Primary key\n";
    echo "- provider: Payment provider name (e.g., 'payhero')\n";
    echo "- api_username: API username/key\n";
    echo "- api_password: API password/secret\n";
    echo "- account_id: Account ID from payment provider\n";
    echo "- auth_token: Basic auth token for API requests\n";
    echo "- callback_url: URL to receive payment notifications\n";
    echo "- is_active: Whether this configuration is active\n";
    echo "- created_at: Record creation timestamp\n";
    echo "- updated_at: Last update timestamp\n";
    
    echo "\n✓ Setup completed successfully!\n";
    echo "\nNext steps:\n";
    echo "1. Login to super admin portal\n";
    echo "2. Navigate to Payment API menu\n";
    echo "3. Enter your PayHero credentials\n";
    echo "4. Save the configuration\n";
    
} catch (PDOException $e) {
    echo "✗ Error creating table: " . $e->getMessage() . "\n";
    exit(1);
}
