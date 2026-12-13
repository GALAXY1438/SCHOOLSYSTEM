<?php
/**
 * Setup Payment API and SMS API Tables for SuperAdmin
 * Run this once to create the required tables
 */

require_once 'config/database.php';

try {
    $db = (new SuperAdminDatabase())->connect();
    
    echo "<h2>Setting up Payment API and SMS API Tables</h2>";
    echo "<hr>";
    
    // Create payment_api_settings table
    echo "<h3>1. Creating payment_api_settings table...</h3>";
    $sql = "CREATE TABLE IF NOT EXISTS payment_api_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        provider_name VARCHAR(100) NOT NULL,
        api_key VARCHAR(255) NOT NULL,
        api_secret VARCHAR(255),
        callback_url VARCHAR(255),
        is_active TINYINT(1) DEFAULT 1,
        is_test_mode TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        created_by INT,
        INDEX idx_provider (provider_name),
        INDEX idx_active (is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql);
    echo "✅ payment_api_settings table created successfully!<br><br>";
    
    // Create sms_api_settings table
    echo "<h3>2. Creating sms_api_settings table...</h3>";
    $sql = "CREATE TABLE IF NOT EXISTS sms_api_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        provider_name VARCHAR(100) NOT NULL,
        api_key VARCHAR(255) NOT NULL,
        api_secret VARCHAR(255),
        sender_id VARCHAR(50),
        api_url VARCHAR(255),
        is_active TINYINT(1) DEFAULT 1,
        is_test_mode TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        created_by INT,
        INDEX idx_provider (provider_name),
        INDEX idx_active (is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql);
    echo "✅ sms_api_settings table created successfully!<br><br>";
    
    // Create payment_channels table (if not exists)
    echo "<h3>3. Creating payment_channels table...</h3>";
    $sql = "CREATE TABLE IF NOT EXISTS payment_channels (
        id INT AUTO_INCREMENT PRIMARY KEY,
        channel_name VARCHAR(100) NOT NULL,
        channel_type ENUM('mobile_money', 'bank', 'card', 'cash') NOT NULL,
        provider VARCHAR(100),
        account_number VARCHAR(100),
        account_name VARCHAR(200),
        is_active TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        created_by INT,
        INDEX idx_type (channel_type),
        INDEX idx_active (is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql);
    echo "✅ payment_channels table created successfully!<br><br>";
    
    // Insert default payment API settings (PayHero example)
    echo "<h3>4. Inserting default payment API settings...</h3>";
    $stmt = $db->prepare("SELECT COUNT(*) FROM payment_api_settings");
    $stmt->execute();
    $count = $stmt->fetchColumn();
    
    if ($count == 0) {
        $stmt = $db->prepare("
            INSERT INTO payment_api_settings 
            (provider_name, api_key, api_secret, callback_url, is_active, is_test_mode) 
            VALUES 
            ('PayHero', 'your_payhero_api_key', 'your_payhero_api_secret', 'https://yourdomain.com/callback', 0, 1)
        ");
        $stmt->execute();
        echo "✅ Default PayHero settings inserted!<br><br>";
    } else {
        echo "ℹ️ Payment API settings already exist. Skipping...<br><br>";
    }
    
    // Insert default SMS API settings (BlessedTexts example)
    echo "<h3>5. Inserting default SMS API settings...</h3>";
    $stmt = $db->prepare("SELECT COUNT(*) FROM sms_api_settings");
    $stmt->execute();
    $count = $stmt->fetchColumn();
    
    if ($count == 0) {
        $stmt = $db->prepare("
            INSERT INTO sms_api_settings 
            (provider_name, api_key, api_secret, sender_id, api_url, is_active, is_test_mode) 
            VALUES 
            ('BlessedTexts', 'your_blessedtexts_api_key', 'your_blessedtexts_api_secret', 'SCHOOL', 'https://api.blessedtexts.com/sms', 0, 1)
        ");
        $stmt->execute();
        echo "✅ Default BlessedTexts settings inserted!<br><br>";
    } else {
        echo "ℹ️ SMS API settings already exist. Skipping...<br><br>";
    }
    
    // Insert default payment channels
    echo "<h3>6. Inserting default payment channels...</h3>";
    $stmt = $db->prepare("SELECT COUNT(*) FROM payment_channels");
    $stmt->execute();
    $count = $stmt->fetchColumn();
    
    if ($count == 0) {
        $channels = [
            ['M-Pesa', 'mobile_money', 'Safaricom', '254700000000', 'School M-Pesa'],
            ['Bank Transfer', 'bank', 'Equity Bank', '0123456789', 'School Account'],
            ['Cash', 'cash', NULL, NULL, 'Cash Payments']
        ];
        
        $stmt = $db->prepare("
            INSERT INTO payment_channels 
            (channel_name, channel_type, provider, account_number, account_name, is_active) 
            VALUES (?, ?, ?, ?, ?, 1)
        ");
        
        foreach ($channels as $channel) {
            $stmt->execute($channel);
        }
        echo "✅ Default payment channels inserted!<br><br>";
    } else {
        echo "ℹ️ Payment channels already exist. Skipping...<br><br>";
    }
    
    echo "<hr>";
    echo "<h2 style='color: green;'>✅ All tables created successfully!</h2>";
    echo "<p><a href='payment_api.php'>Go to Payment API Settings</a> | ";
    echo "<a href='sms_api.php'>Go to SMS API Settings</a> | ";
    echo "<a href='index.php'>Go to Dashboard</a></p>";
    
} catch (PDOException $e) {
    echo "<h2 style='color: red;'>❌ Error: " . $e->getMessage() . "</h2>";
    echo "<p>Please check your database connection and try again.</p>";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup Payment & SMS Tables</title>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Roboto', sans-serif;
            max-width: 800px;
            margin: 50px auto;
            padding: 20px;
            background: #f5f5f5;
        }
        h2 {
            color: #1976d2;
        }
        h3 {
            color: #424242;
            margin-top: 20px;
        }
        a {
            color: #1976d2;
            text-decoration: none;
            font-weight: 500;
        }
        a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
</body>
</html>
