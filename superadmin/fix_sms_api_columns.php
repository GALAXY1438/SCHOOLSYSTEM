<?php
/**
 * Fix SMS API column references
 */

require_once 'config/database.php';

try {
    $db = (new SuperAdminDatabase())->connect();
    
    echo "<h2>Fixing SMS API Column Issues</h2>";
    echo "<hr>";
    
    // 1. Check if sms_api_settings table exists
    echo "<h3>1. Checking sms_api_settings table...</h3>";
    try {
        $stmt = $db->query("DESCRIBE sms_api_settings");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo "✅ Table exists with columns:<br>";
        foreach ($columns as $column) {
            echo "- " . $column['Field'] . " (" . $column['Type'] . ")<br>";
        }
        echo "<br>";
    } catch (Exception $e) {
        echo "❌ Table doesn't exist. Creating it...<br>";
        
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
        echo "✅ Created sms_api_settings table<br><br>";
    }
    
    // 2. Import existing SMS settings from sms1 database
    echo "<h3>2. Importing SMS settings from sms1 database...</h3>";
    try {
        $sms_db = new PDO('mysql:host=localhost;dbname=sms1', 'root', '');
        $sms_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        $stmt = $sms_db->query("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
        $sms_config = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($sms_config) {
            echo "✅ Found SMS configuration:<br>";
            echo "- Provider: " . htmlspecialchars($sms_config['provider'] ?? 'BlessedTexts') . "<br>";
            echo "- API Key: " . htmlspecialchars(substr($sms_config['api_key'] ?? '', 0, 20)) . "...<br>";
            echo "- Sender ID: " . htmlspecialchars($sms_config['sender_id'] ?? '') . "<br>";
            
            // Check if already exists
            $stmt = $db->prepare("SELECT id FROM sms_api_settings WHERE provider_name = 'BlessedTexts' LIMIT 1");
            $stmt->execute();
            $exists = $stmt->fetch();
            
            if ($exists) {
                // Update existing
                $stmt = $db->prepare("
                    UPDATE sms_api_settings 
                    SET api_key = ?, sender_id = ?, api_url = ?, is_active = 1
                    WHERE provider_name = 'BlessedTexts'
                ");
                $stmt->execute([
                    $sms_config['api_key'],
                    $sms_config['sender_id'],
                    'https://api.blessedtexts.com/sms/send'
                ]);
                echo "✅ Updated existing SMS settings<br><br>";
            } else {
                // Insert new
                $stmt = $db->prepare("
                    INSERT INTO sms_api_settings 
                    (provider_name, api_key, sender_id, api_url, is_active, created_at)
                    VALUES ('BlessedTexts', ?, ?, 'https://api.blessedtexts.com/sms/send', 1, NOW())
                ");
                $stmt->execute([
                    $sms_config['api_key'],
                    $sms_config['sender_id']
                ]);
                echo "✅ Imported SMS settings<br><br>";
            }
        } else {
            echo "ℹ️ No SMS configuration found in sms1 database<br>";
            
            // Insert default BlessedTexts entry
            $stmt = $db->prepare("SELECT id FROM sms_api_settings WHERE provider_name = 'BlessedTexts' LIMIT 1");
            $stmt->execute();
            $exists = $stmt->fetch();
            
            if (!$exists) {
                $stmt = $db->prepare("
                    INSERT INTO sms_api_settings 
                    (provider_name, api_key, sender_id, api_url, is_active, created_at)
                    VALUES ('BlessedTexts', '', '', 'https://api.blessedtexts.com/sms/send', 0, NOW())
                ");
                $stmt->execute();
                echo "✅ Created default BlessedTexts entry<br><br>";
            }
        }
    } catch (Exception $e) {
        echo "❌ Error importing SMS settings: " . $e->getMessage() . "<br><br>";
    }
    
    // 3. Show current settings
    echo "<h3>3. Current SMS API Settings:</h3>";
    $stmt = $db->query("SELECT * FROM sms_api_settings");
    $settings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if ($settings) {
        foreach ($settings as $setting) {
            echo "- ID: " . $setting['id'] . "<br>";
            echo "- Provider: " . htmlspecialchars($setting['provider_name']) . "<br>";
            echo "- API Key: " . htmlspecialchars(substr($setting['api_key'], 0, 20)) . "...<br>";
            echo "- Sender ID: " . htmlspecialchars($setting['sender_id']) . "<br>";
            echo "- API URL: " . htmlspecialchars($setting['api_url']) . "<br>";
            echo "- Status: " . ($setting['is_active'] ? 'Active' : 'Inactive') . "<br><br>";
        }
    } else {
        echo "No SMS settings found<br><br>";
    }
    
    echo "<hr>";
    echo "<h2 style='color: green;'>✅ SMS API columns fixed!</h2>";
    echo "<p><a href='sms_api.php'>Go to SMS API Settings</a> | ";
    echo "<a href='payment_api.php'>Go to Payment API Settings</a> | ";
    echo "<a href='index.php'>Go to Dashboard</a></p>";
    
} catch (PDOException $e) {
    echo "<h2 style='color: red;'>❌ Database Error: " . $e->getMessage() . "</h2>";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fix SMS API Columns</title>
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