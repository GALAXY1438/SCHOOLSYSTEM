<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h3>Checking SMS Settings:</h3>";

// Check if table exists
try {
    $stmt = $db->query("SHOW TABLES LIKE 'sms_settings'");
    $table_exists = $stmt->rowCount() > 0;
    
    if ($table_exists) {
        echo "✅ sms_settings table exists<br><br>";
        
        // Get settings
        $stmt = $db->query("SELECT * FROM sms_settings WHERE id = 1");
        $settings = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($settings) {
            echo "<h4>SMS Settings Found:</h4>";
            echo "<pre>";
            echo "API Key: " . (empty($settings['api_key']) ? 'NOT SET' : substr($settings['api_key'], 0, 10) . '...') . "\n";
            echo "Sender ID: " . ($settings['sender_id'] ?? 'NOT SET') . "\n";
            echo "Provider: " . ($settings['provider'] ?? 'NOT SET') . "\n";
            echo "</pre>";
            
            // Try to get balance
            if (!empty($settings['api_key'])) {
                echo "<h4>Testing Balance Retrieval:</h4>";
                try {
                    require_once 'includes/sms_helper.php';
                    $sms = new BlessedTextsSMS($settings['api_key'], $settings['sender_id']);
                    $balance_result = $sms->getBalance();
                    
                    echo "<pre>";
                    print_r($balance_result);
                    echo "</pre>";
                } catch (Exception $e) {
                    echo "<span style='color: red;'>Error: " . $e->getMessage() . "</span>";
                }
            } else {
                echo "<span style='color: orange;'>⚠️ API Key not configured</span>";
            }
        } else {
            echo "<span style='color: red;'>❌ No settings record found (id=1)</span><br>";
            echo "<a href='settings.php'>Configure SMS Settings</a>";
        }
    } else {
        echo "<span style='color: red;'>❌ sms_settings table does not exist</span><br>";
        echo "Please run the SMS setup script or create the table.";
    }
} catch (Exception $e) {
    echo "<span style='color: red;'>Error: " . $e->getMessage() . "</span>";
}
?>
