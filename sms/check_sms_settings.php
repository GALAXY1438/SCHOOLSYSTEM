<?php
require_once 'config/database.php';
require_once 'includes/sms_helper.php';

$db = (new Database())->connect();

echo "<h3>Checking SMS Settings:</h3>";

try {
    $stmt = $db->query("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
    $settings = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$settings) {
        echo "<span style='color: red;'>❌ No SMS settings record found.</span><br>";
        echo "<a href='settings.php'>Configure SMS Settings</a>";
        exit;
    }

    // Reflect the configured provider (own vs system)
    $mode = sms_delivery_mode($settings);
    $active_key = $mode === 'own'
        ? ($_SESSION['own_sms_api_key'] ?? ($settings['own_api_key'] ?? ''))
        : ($settings['api_key'] ?? '');
    $sender = $mode === 'own'
        ? (($settings['own_sender_id'] ?? '') ?: ($settings['sender_id'] ?? ''))
        : ($settings['sender_id'] ?? '');

    echo "<h4>SMS Settings Found:</h4>";
    echo "<pre>";
    echo "Mode: " . htmlspecialchars($mode) . "\n";
    echo "API Key: " . ($active_key === '' ? 'NOT SET' : substr($active_key, 0, 10) . '...') . "\n";
    echo "Sender ID: " . ($sender === '' ? 'NOT SET' : $sender) . "\n";
    echo "Provider: " . ($settings['provider'] ?? 'NOT SET') . "\n";
    echo "</pre>";

    // Try to get balance from the configured provider
    if ($active_key !== '') {
        echo "<h4>Testing Balance Retrieval:</h4>";
        try {
            $sms = sms_gateway($settings);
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
} catch (Exception $e) {
    echo "<span style='color: red;'>Error: " . $e->getMessage() . "</span>";
}
?>
