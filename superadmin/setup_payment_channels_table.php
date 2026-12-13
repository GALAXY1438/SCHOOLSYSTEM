<?php
/**
 * Setup Payment Channels Table
 * Run this once to create the payment_channels table
 */

require_once 'config/database.php';

try {
    $db = (new SuperAdminDatabase())->connect();
    
    // Create payment_channels table
    $sql = "CREATE TABLE IF NOT EXISTS payment_channels (
        id INT AUTO_INCREMENT PRIMARY KEY,
        channel_id INT NOT NULL UNIQUE,
        channel_type VARCHAR(20) NOT NULL,
        short_code VARCHAR(50) NOT NULL,
        account_number VARCHAR(100) DEFAULT NULL,
        description VARCHAR(255) NOT NULL,
        balance DECIMAL(15,2) DEFAULT 0.00,
        is_active TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_channel_id (channel_id),
        INDEX idx_channel_type (channel_type),
        INDEX idx_is_active (is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql);
    
    echo "✓ Payment Channels table created successfully!\n";
    echo "\nTable Structure:\n";
    echo "- id: Primary key\n";
    echo "- channel_id: PayHero channel ID (unique)\n";
    echo "- channel_type: Type of channel (till, paybill, bank)\n";
    echo "- short_code: Till/Paybill number or bank paybill\n";
    echo "- account_number: Bank account number (for bank channels)\n";
    echo "- description: Channel description\n";
    echo "- balance: Current channel balance\n";
    echo "- is_active: Whether this channel is active\n";
    echo "- created_at: Record creation timestamp\n";
    echo "- updated_at: Last update timestamp\n";
    
    echo "\n✓ Setup completed successfully!\n";
    echo "\nNext steps:\n";
    echo "1. Login to super admin portal\n";
    echo "2. Navigate to Payment API menu\n";
    echo "3. Scroll to Payment Channels section\n";
    echo "4. Register your payment channels\n";
    
} catch (PDOException $e) {
    echo "✗ Error creating table: " . $e->getMessage() . "\n";
    exit(1);
}
