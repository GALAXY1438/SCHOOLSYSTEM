<?php
/**
 * Test Payment Channels Setup
 */

require_once 'config/database.php';

try {
    $db = (new SuperAdminDatabase())->connect();
    
    echo "Testing Payment Channels Setup...\n\n";
    
    // Check if table exists
    $stmt = $db->query("SHOW TABLES LIKE 'payment_channels'");
    if ($stmt->rowCount() === 0) {
        echo "✗ Table 'payment_channels' does not exist!\n";
        echo "Run: php superadmin/setup_payment_channels_table.php\n";
        exit(1);
    }
    echo "✓ Table exists\n";
    
    // Check for registered channels
    $stmt = $db->query("SELECT * FROM payment_channels ORDER BY created_at DESC");
    $channels = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (count($channels) > 0) {
        echo "✓ Found " . count($channels) . " registered channel(s)\n\n";
        echo "Registered Channels:\n";
        echo str_repeat('-', 80) . "\n";
        foreach ($channels as $channel) {
            echo "Channel ID: {$channel['channel_id']}\n";
            echo "Type: {$channel['channel_type']}\n";
            echo "Short Code: {$channel['short_code']}\n";
            echo "Account Number: " . ($channel['account_number'] ?: 'N/A') . "\n";
            echo "Description: {$channel['description']}\n";
            echo "Balance: KES " . number_format($channel['balance'], 2) . "\n";
            echo "Status: " . ($channel['is_active'] ? 'Active' : 'Inactive') . "\n";
            echo "Registered: {$channel['created_at']}\n";
            echo str_repeat('-', 80) . "\n";
        }
    } else {
        echo "ℹ No payment channels registered yet\n";
        echo "\nTo register a channel:\n";
        echo "1. Login to super admin portal\n";
        echo "2. Navigate to Payment API menu\n";
        echo "3. Scroll to Payment Channels section\n";
        echo "4. Fill in the registration form\n";
    }
    
    echo "\n✓ Test completed successfully!\n";
    
} catch (PDOException $e) {
    echo "✗ Error: " . $e->getMessage() . "\n";
    exit(1);
}
