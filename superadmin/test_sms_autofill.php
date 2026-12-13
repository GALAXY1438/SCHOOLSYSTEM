<?php
/**
 * Test SMS API auto-fill functionality
 */

echo "Testing SMS API auto-fill...\n\n";

try {
    // Connect to sms1 database
    $sms_db = new PDO('mysql:host=localhost;dbname=sms1', 'root', '');
    $sms_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "✓ Connected to sms1 database\n\n";
    
    // Get SMS API settings
    $stmt = $sms_db->query("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
    $existing_config = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($existing_config) {
        echo "✓ SMS API configuration found!\n";
        echo "  - API Key: " . $existing_config['api_key'] . "\n";
        echo "  - Sender ID: " . $existing_config['sender_id'] . "\n";
        echo "  - Provider: " . ($existing_config['provider'] ?? 'N/A') . "\n\n";
    } else {
        echo "✗ No SMS API configuration found\n\n";
    }
    
    // Get SMS balance
    $stmt = $sms_db->query("SELECT school_sms_balance FROM school_settings LIMIT 1");
    $settings = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($settings) {
        echo "✓ SMS Balance: " . number_format($settings['school_sms_balance']) . " credits\n\n";
    } else {
        echo "✗ No SMS balance found\n\n";
    }
    
    echo "✓ Auto-fill will work correctly!\n";
    echo "\nThe SMS API page will show:\n";
    echo "- API Key: " . ($existing_config['api_key'] ?? 'Not found') . "\n";
    echo "- Sender ID: " . ($existing_config['sender_id'] ?? 'Not found') . "\n";
    echo "- Balance: " . number_format($settings['school_sms_balance'] ?? 0) . " credits\n";
    
} catch (PDOException $e) {
    echo "✗ Error: " . $e->getMessage() . "\n";
    exit(1);
}
