<?php
require_once 'config/database.php';

try {
    // Connect to HR database
    $hr_db = new PDO('mysql:host=localhost;dbname=hrms_db', 'root', 'Daniel2#143812345');
    
    // Check if HR system has SMS settings
    $stmt = $hr_db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
    $stmt->execute();
    $hr_sms = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($hr_sms) {
        echo "HR SMS Settings found:\n";
        echo "Provider: " . $hr_sms['provider'] . "\n";
        echo "Sender ID: " . $hr_sms['sender_id'] . "\n";
        echo "API Key: " . substr($hr_sms['api_key'], 0, 10) . "...\n";
        
        // Copy to SMS system
        $sms_db = (new Database())->connect();
        $stmt2 = $sms_db->prepare("INSERT INTO api_settings (api_type, provider, api_key, sender_id) VALUES ('sms', ?, ?, ?) ON DUPLICATE KEY UPDATE provider = VALUES(provider), api_key = VALUES(api_key), sender_id = VALUES(sender_id)");
        $stmt2->execute([$hr_sms['provider'], $hr_sms['api_key'], $hr_sms['sender_id']]);
        
        echo "\n✅ SMS settings copied to SMS system!\n";
        echo "You can now send SMS messages.\n";
    } else {
        echo "No SMS settings found in HR system.\n";
        echo "Please configure manually through the SMS page:\n";
        echo "1. Go to SMS page\n";
        echo "2. Click 'Configure API'\n";
        echo "3. Enter your BlessedTexts API key and sender ID\n";
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    echo "\nManual configuration required:\n";
    echo "1. Go to SMS page\n";
    echo "2. Click 'Configure API'\n";
    echo "3. Enter your BlessedTexts API details\n";
}
?>