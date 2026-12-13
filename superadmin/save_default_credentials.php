<?php
/**
 * Save Default PayHero Credentials
 * Run this to save the default PayHero credentials to database
 */

require_once 'config/database.php';

try {
    $db = (new SuperAdminDatabase())->connect();
    
    echo "Saving default PayHero credentials...\n\n";
    
    // Default credentials
    $api_username = 'vULTj5PJnPoAUFlzFzGo';
    $api_password = 'zvY7r3YH5NUEueXS56g0dK8UkizOWCJoS3kKpQ4';
    $account_id = '7092';
    $auth_token = 'Basic dlVMVGo1UEpuUG9BVUZsekZ6R286enZZN3IzWUg1TlVFdWVYUzU2ZzBkSzhVa2l6Y09XQ0pvUzNrS3BRNA==';
    $callback_url = 'https://6e67-129-222-187-247.ngrok-free.app/Humanresourse/sms/payment_callback.php';
    
    // Check if record exists
    $stmt = $db->query("SELECT id FROM payment_api_settings WHERE provider_name = 'PayHero' LIMIT 1");
    $exists = $stmt->fetch();
    
    if ($exists) {
        // Update existing
        $stmt = $db->prepare("
            UPDATE payment_api_settings 
            SET api_key = ?, 
                api_secret = ?, 
                callback_url = ?
            WHERE provider_name = 'PayHero'
        ");
        $stmt->execute([$api_username, $api_password, $callback_url]);
        echo "✓ Updated existing PayHero credentials\n";
    } else {
        // Insert new
        $stmt = $db->prepare("
            INSERT INTO payment_api_settings 
            (provider, api_username, api_password, account_id, auth_token, callback_url, is_active, created_at)
            VALUES ('payhero', ?, ?, ?, ?, ?, 1, NOW())
        ");
        $stmt->execute([$api_username, $api_password, $account_id, $auth_token, $callback_url]);
        echo "✓ Inserted new PayHero credentials\n";
    }
    
    echo "\nSaved Credentials:\n";
    echo "- API Username: {$api_username}\n";
    echo "- API Password: {$api_password}\n";
    echo "- Account ID: {$account_id}\n";
    echo "- Auth Token: {$auth_token}\n";
    echo "- Callback URL: {$callback_url}\n";
    
    echo "\n✓ Credentials saved successfully!\n";
    echo "\nYou can now:\n";
    echo "1. Edit payment channels\n";
    echo "2. Register new channels\n";
    echo "3. Test PayHero connection\n";
    
} catch (PDOException $e) {
    echo "✗ Error: " . $e->getMessage() . "\n";
    exit(1);
}
