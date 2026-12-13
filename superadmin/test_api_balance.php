<?php
/**
 * Test fetching SMS balance from Blessed Texts API
 */

echo "Testing Blessed Texts API balance fetch...\n\n";

try {
    // Connect to sms1 database
    $sms_db = new PDO('mysql:host=localhost;dbname=sms1', 'root', '');
    $sms_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "✓ Connected to sms1 database\n\n";
    
    // Get API credentials
    $stmt = $sms_db->query("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
    $api_config = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($api_config && !empty($api_config['api_key'])) {
        echo "✓ API credentials found\n";
        echo "  - API Key: " . $api_config['api_key'] . "\n";
        echo "  - Sender ID: " . $api_config['sender_id'] . "\n\n";
        
        // Use the SMS helper to get balance from API
        require_once __DIR__ . '/../sms/includes/sms_helper.php';
        $sms = new BlessedTextsSMS($api_config['api_key'], $api_config['sender_id']);
        
        echo "Fetching balance from Blessed Texts API...\n";
        $balance_result = $sms->getBalance();
        
        if ($balance_result['success']) {
            echo "✓ Balance fetched successfully!\n";
            echo "\n";
            echo "╔════════════════════════════════════╗\n";
            echo "║   API SMS BALANCE: " . str_pad(number_format($balance_result['balance']), 14) . " ║\n";
            echo "╚════════════════════════════════════╝\n";
            echo "\n";
            echo "This is the balance from your Blessed Texts API account.\n";
        } else {
            echo "✗ Failed to fetch balance\n";
            echo "Error: " . ($balance_result['error'] ?? 'Unknown error') . "\n";
        }
    } else {
        echo "✗ No API credentials found\n";
    }
    
} catch (Exception $e) {
    echo "✗ Error: " . $e->getMessage() . "\n";
    exit(1);
}
