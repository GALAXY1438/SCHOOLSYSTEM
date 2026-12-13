<?php
/**
 * Get existing SMS configuration from sms project
 */

// Connect to the SMS database (not super admin database)
$host = 'localhost';
$dbname = 'sms1';
$username = 'root';
$password = '';

try {
    $db = new PDO("mysql:host={$host};dbname={$dbname}", $username, $password);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "Fetching SMS API configuration from sms project...\n\n";
    
    // Get SMS settings
    $stmt = $db->query("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
    $sms_config = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($sms_config) {
        echo "✓ SMS API configuration found!\n\n";
        echo "Configuration Details:\n";
        echo "- Provider: " . ($sms_config['provider'] ?? 'N/A') . "\n";
        echo "- API Key: " . $sms_config['api_key'] . "\n";
        echo "- Sender ID: " . $sms_config['sender_id'] . "\n";
        echo "- Is Active: " . ($sms_config['is_active'] ? 'Yes' : 'No') . "\n";
        
        // Get SMS balance from school_settings
        $stmt = $db->query("SELECT school_sms_balance FROM school_settings LIMIT 1");
        $settings = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($settings) {
            echo "\n✓ SMS Balance: " . number_format($settings['school_sms_balance']) . " credits\n";
        }
    } else {
        echo "✗ No SMS API configuration found in sms project\n";
    }
    
} catch (PDOException $e) {
    echo "✗ Error: " . $e->getMessage() . "\n";
    exit(1);
}
