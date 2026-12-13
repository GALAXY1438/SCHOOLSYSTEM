<?php
/**
 * Import existing SMS and Payment settings from SMS folder to SuperAdmin
 */

require_once 'config/database.php';

try {
    // Connect to SuperAdmin database
    $superadmin_db = (new SuperAdminDatabase())->connect();
    
    // Connect to SMS database
    $sms_db = new PDO('mysql:host=localhost;dbname=sms1', 'root', '');
    $sms_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "<h2>Importing SMS and Payment Settings from SMS Folder</h2>";
    echo "<hr>";
    
    // 1. Import SMS API settings
    echo "<h3>1. Importing SMS API Settings...</h3>";
    try {
        $stmt = $sms_db->query("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
        $sms_config = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($sms_config) {
            echo "✅ Found SMS configuration in sms1 database:<br>";
            echo "- Provider: " . htmlspecialchars($sms_config['provider'] ?? 'N/A') . "<br>";
            echo "- API Key: " . htmlspecialchars(substr($sms_config['api_key'] ?? 'N/A', 0, 20)) . "...<br>";
            echo "- Sender ID: " . htmlspecialchars($sms_config['sender_id'] ?? 'N/A') . "<br>";
            
            // Check if already exists in SuperAdmin
            $stmt = $superadmin_db->prepare("SELECT id FROM sms_api_settings WHERE provider_name = 'BlessedTexts' LIMIT 1");
            $stmt->execute();
            $exists = $stmt->fetch();
            
            if ($exists) {
                // Update existing
                $stmt = $superadmin_db->prepare("
                    UPDATE sms_api_settings 
                    SET api_key = ?, sender_id = ?, api_url = ?, is_active = 1
                    WHERE provider_name = 'BlessedTexts'
                ");
                $stmt->execute([
                    $sms_config['api_key'],
                    $sms_config['sender_id'],
                    'https://api.blessedtexts.com/sms'
                ]);
                echo "✅ Updated existing SMS settings in SuperAdmin<br><br>";
            } else {
                // Insert new
                $stmt = $superadmin_db->prepare("
                    INSERT INTO sms_api_settings 
                    (provider_name, api_key, sender_id, api_url, is_active, created_at)
                    VALUES ('BlessedTexts', ?, ?, 'https://api.blessedtexts.com/sms', 1, NOW())
                ");
                $stmt->execute([
                    $sms_config['api_key'],
                    $sms_config['sender_id']
                ]);
                echo "✅ Imported SMS settings to SuperAdmin<br><br>";
            }
        } else {
            echo "ℹ️ No SMS configuration found in sms1 database<br><br>";
        }
    } catch (Exception $e) {
        echo "❌ Error importing SMS settings: " . $e->getMessage() . "<br><br>";
    }
    
    // 2. Import Payment API settings (if any exist)
    echo "<h3>2. Checking for Payment API Settings...</h3>";
    try {
        // Check if payment settings exist in sms1
        $stmt = $sms_db->query("SELECT * FROM api_settings WHERE api_type = 'payment' LIMIT 1");
        $payment_config = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($payment_config) {
            echo "✅ Found payment configuration:<br>";
            echo "- Provider: " . htmlspecialchars($payment_config['provider'] ?? 'N/A') . "<br>";
            echo "- API Key: " . htmlspecialchars(substr($payment_config['api_key'] ?? 'N/A', 0, 20)) . "...<br>";
            
            // Import to SuperAdmin
            $stmt = $superadmin_db->prepare("SELECT id FROM payment_api_settings WHERE provider_name = 'PayHero' LIMIT 1");
            $stmt->execute();
            $exists = $stmt->fetch();
            
            if ($exists) {
                $stmt = $superadmin_db->prepare("
                    UPDATE payment_api_settings 
                    SET api_key = ?, is_active = 1
                    WHERE provider_name = 'PayHero'
                ");
                $stmt->execute([$payment_config['api_key']]);
                echo "✅ Updated payment settings in SuperAdmin<br><br>";
            } else {
                $stmt = $superadmin_db->prepare("
                    INSERT INTO payment_api_settings 
                    (provider_name, api_key, callback_url, is_active, created_at)
                    VALUES ('PayHero', ?, 'https://yourdomain.com/callback', 1, NOW())
                ");
                $stmt->execute([$payment_config['api_key']]);
                echo "✅ Imported payment settings to SuperAdmin<br><br>";
            }
        } else {
            echo "ℹ️ No payment configuration found in sms1 database<br><br>";
        }
    } catch (Exception $e) {
        echo "ℹ️ No payment settings table found (this is normal)<br><br>";
    }
    
    // 3. Check for existing PayHero configuration in finance.php or other files
    echo "<h3>3. Checking for hardcoded PayHero settings...</h3>";
    $finance_file = '../sms/finance.php';
    if (file_exists($finance_file)) {
        $content = file_get_contents($finance_file);
        
        // Look for PayHero credentials
        if (preg_match('/api_username.*?["\']([^"\']+)["\']/', $content, $matches)) {
            $api_username = $matches[1];
            echo "✅ Found PayHero API Username: " . htmlspecialchars($api_username) . "<br>";
            
            // Look for other PayHero settings
            if (preg_match('/api_password.*?["\']([^"\']+)["\']/', $content, $matches)) {
                $api_password = $matches[1];
                echo "✅ Found PayHero API Password<br>";
            }
            
            if (preg_match('/account_id.*?["\']([^"\']+)["\']/', $content, $matches)) {
                $account_id = $matches[1];
                echo "✅ Found PayHero Account ID: " . htmlspecialchars($account_id) . "<br>";
            }
            
            // Import to SuperAdmin if we have the credentials
            if (isset($api_username) && isset($api_password)) {
                $stmt = $superadmin_db->prepare("SELECT id FROM payment_api_settings WHERE provider_name = 'PayHero' LIMIT 1");
                $stmt->execute();
                $exists = $stmt->fetch();
                
                if ($exists) {
                    $stmt = $superadmin_db->prepare("
                        UPDATE payment_api_settings 
                        SET api_key = ?, api_secret = ?, is_active = 1
                        WHERE provider_name = 'PayHero'
                    ");
                    $stmt->execute([$api_username, $api_password]);
                    echo "✅ Updated PayHero settings in SuperAdmin<br><br>";
                } else {
                    $stmt = $superadmin_db->prepare("
                        INSERT INTO payment_api_settings 
                        (provider_name, api_key, api_secret, callback_url, is_active, created_at)
                        VALUES ('PayHero', ?, ?, 'https://yourdomain.com/callback', 1, NOW())
                    ");
                    $stmt->execute([$api_username, $api_password]);
                    echo "✅ Imported PayHero settings to SuperAdmin<br><br>";
                }
            }
        } else {
            echo "ℹ️ No hardcoded PayHero settings found in finance.php<br><br>";
        }
    } else {
        echo "ℹ️ finance.php file not found<br><br>";
    }
    
    // 4. Show current SuperAdmin settings
    echo "<h3>4. Current SuperAdmin Settings:</h3>";
    
    echo "<h4>SMS API Settings:</h4>";
    $stmt = $superadmin_db->query("SELECT * FROM sms_api_settings");
    $sms_settings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if ($sms_settings) {
        foreach ($sms_settings as $setting) {
            echo "- Provider: " . htmlspecialchars($setting['provider_name']) . "<br>";
            echo "- API Key: " . htmlspecialchars(substr($setting['api_key'], 0, 20)) . "...<br>";
            echo "- Sender ID: " . htmlspecialchars($setting['sender_id']) . "<br>";
            echo "- Status: " . ($setting['is_active'] ? 'Active' : 'Inactive') . "<br><br>";
        }
    } else {
        echo "No SMS settings found<br><br>";
    }
    
    echo "<h4>Payment API Settings:</h4>";
    $stmt = $superadmin_db->query("SELECT * FROM payment_api_settings");
    $payment_settings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if ($payment_settings) {
        foreach ($payment_settings as $setting) {
            echo "- Provider: " . htmlspecialchars($setting['provider_name']) . "<br>";
            echo "- API Key: " . htmlspecialchars(substr($setting['api_key'], 0, 20)) . "...<br>";
            echo "- Status: " . ($setting['is_active'] ? 'Active' : 'Inactive') . "<br><br>";
        }
    } else {
        echo "No payment settings found<br><br>";
    }
    
    echo "<hr>";
    echo "<h2 style='color: green;'>✅ Import completed!</h2>";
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
    <title>Import SMS & Payment Settings</title>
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