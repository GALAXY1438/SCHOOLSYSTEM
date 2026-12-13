<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Setting up Subscription System...</h2>";

try {
    // Add subscription columns to school_settings
    echo "<p>Adding subscription columns to school_settings...</p>";
    
    $columns = [
        "subscription_active TINYINT(1) DEFAULT 0",
        "subscription_expiry DATE DEFAULT NULL",
        "subscription_plan VARCHAR(50) DEFAULT 'termly'"
    ];
    
    foreach ($columns as $column) {
        $columnName = explode(' ', $column)[0];
        $stmt = $db->query("SHOW COLUMNS FROM school_settings LIKE '$columnName'");
        if ($stmt->rowCount() == 0) {
            $db->exec("ALTER TABLE school_settings ADD COLUMN $column");
            echo "✓ Added column: $columnName<br>";
        } else {
            echo "- Column already exists: $columnName<br>";
        }
    }
    
    // Create subscription_payments table
    echo "<p>Creating subscription_payments table...</p>";
    
    $db->exec("CREATE TABLE IF NOT EXISTS subscription_payments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        reference VARCHAR(50) UNIQUE NOT NULL,
        phone_number VARCHAR(20) NOT NULL,
        amount DECIMAL(10,2) NOT NULL,
        period_months INT NOT NULL,
        status ENUM('pending', 'completed', 'failed') DEFAULT 'pending',
        mpesa_receipt VARCHAR(50) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        completed_at TIMESTAMP NULL,
        INDEX idx_reference (reference),
        INDEX idx_status (status)
    )");
    
    echo "✓ subscription_payments table created<br>";
    
    // Set initial subscription (EXPIRED - for testing)
    echo "<p>Setting subscription as expired...</p>";
    
    $expired_date = date('Y-m-d', strtotime('-5 days')); // Expired 5 days ago
    $stmt = $db->prepare("
        UPDATE school_settings 
        SET subscription_active = 0,
            subscription_expiry = ?,
            subscription_plan = 'expired'
        WHERE id = 1
    ");
    $stmt->execute([$expired_date]);
    
    echo "✓ Subscription set as EXPIRED (Expired: $expired_date)<br>";
    
    echo "<br><h3 style='color: green;'>✓ Subscription system setup complete!</h3>";
    echo "<p><a href='super_admin_dashboard.php' style='display: inline-block; padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px; margin-top: 10px;'>Go to Dashboard</a></p>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}
?>
