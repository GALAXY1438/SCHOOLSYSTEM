<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Setting up SMS Recharge System...</h2>";

try {
    // Add school_sms_balance column to school_settings
    echo "<p>Adding school_sms_balance column...</p>";
    
    $stmt = $db->query("SHOW COLUMNS FROM school_settings LIKE 'school_sms_balance'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE school_settings ADD COLUMN school_sms_balance INT DEFAULT 0");
        echo "✓ Added school_sms_balance column<br>";
    } else {
        echo "- school_sms_balance column already exists<br>";
    }
    
    // Set initial balance to 3
    $db->exec("UPDATE school_settings SET school_sms_balance = 3 WHERE id = 1");
    echo "✓ SMS balance set to 3<br>";
    
    // Create sms_recharge_payments table
    echo "<p>Creating sms_recharge_payments table...</p>";
    
    $db->exec("CREATE TABLE IF NOT EXISTS sms_recharge_payments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        reference VARCHAR(50) UNIQUE NOT NULL,
        phone_number VARCHAR(20) NOT NULL,
        package VARCHAR(50) NOT NULL,
        amount DECIMAL(10,2) NOT NULL,
        credits INT NOT NULL,
        status ENUM('pending', 'completed', 'failed') DEFAULT 'pending',
        mpesa_receipt VARCHAR(50) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        completed_at TIMESTAMP NULL,
        INDEX idx_reference (reference),
        INDEX idx_status (status)
    )");
    
    echo "✓ sms_recharge_payments table created<br>";
    
    echo "<br><h3 style='color: green;'>✓ SMS Recharge system setup complete!</h3>";
    echo "<p>Current SMS Balance: 0 credits</p>";
    echo "<p><a href='sms.php' style='display: inline-block; padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px; margin-top: 10px;'>Go to SMS Communication</a></p>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}
?>
