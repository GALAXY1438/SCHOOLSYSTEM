<?php
/**
 * Test Payment API Configuration
 * Quick test to verify credentials are saved and can be retrieved
 */

require_once 'config/database.php';

try {
    $db = (new SuperAdminDatabase())->connect();
    
    echo "Testing Payment API Configuration...\n\n";
    
    // Check if table exists
    $stmt = $db->query("SHOW TABLES LIKE 'payment_api_settings'");
    if ($stmt->rowCount() === 0) {
        echo "✗ Table 'payment_api_settings' does not exist!\n";
        echo "Run: php superadmin/setup_payment_api_table.php\n";
        exit(1);
    }
    echo "✓ Table exists\n";
    
    // Check for PayHero configuration
    $stmt = $db->query("SELECT * FROM payment_api_settings WHERE provider_name = 'PayHero' LIMIT 1");
    $config = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($config) {
        echo "✓ PayHero configuration found\n\n";
        echo "Configuration Details:\n";
        echo "- Provider: " . $config['provider'] . "\n";
        echo "- API Username: " . $config['api_username'] . "\n";
        echo "- Account ID: " . $config['account_id'] . "\n";
        echo "- Callback URL: " . $config['callback_url'] . "\n";
        echo "- Is Active: " . ($config['is_active'] ? 'Yes' : 'No') . "\n";
        echo "- Created: " . $config['created_at'] . "\n";
        echo "- Updated: " . $config['updated_at'] . "\n";
    } else {
        echo "ℹ No PayHero configuration found yet\n";
        echo "\nDefault values will be shown in the form:\n";
        echo "- API Username: vULTj5PJnPoAUFlzFzGo\n";
        echo "- Account ID: 7092\n";
        echo "- Callback URL: https://6e67-129-222-187-247.ngrok-free.app/Humanresourse/sms/payment_callback.php\n";
    }
    
    echo "\n✓ Test completed successfully!\n";
    
} catch (PDOException $e) {
    echo "✗ Error: " . $e->getMessage() . "\n";
    exit(1);
}
