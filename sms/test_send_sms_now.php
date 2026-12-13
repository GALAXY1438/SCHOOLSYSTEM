<?php
require_once 'config/database.php';
require_once 'includes/sms_helper.php';

$db = (new Database())->connect();

echo "<h2>Test SMS Sending</h2>";

// Get SMS settings (honour the configured provider mode)
$stmt = $db->query("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
$sms_settings = $stmt->fetch(PDO::FETCH_ASSOC);

$sms_mode = $sms_settings ? sms_delivery_mode($sms_settings) : 'system';
$active_key = $sms_settings
    ? ($sms_mode === 'own'
        ? ($_SESSION['own_sms_api_key'] ?? ($sms_settings['own_api_key'] ?? ''))
        : ($sms_settings['api_key'] ?? ''))
    : '';

if ($active_key === '') {
    echo "<p style='color: red;'>SMS API not configured!</p>";
    exit;
}

echo "<p style='color: green;'>✓ SMS API configured (mode: " . htmlspecialchars($sms_mode) . ")</p>";
echo "<p>Sender ID: " . htmlspecialchars($sms_mode === 'own'
        ? (($sms_settings['own_sender_id'] ?? '') ?: ($sms_settings['sender_id'] ?? ''))
        : ($sms_settings['sender_id'] ?? '')) . "</p>";

// Get one parent with phone
$stmt = $db->query("SELECT phone FROM parents WHERE phone IS NOT NULL AND phone != '' LIMIT 1");
$parent = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$parent) {
    echo "<p style='color: red;'>No parent phone numbers found!</p>";
    exit;
}

echo "<p>Test phone: " . htmlspecialchars($parent['phone']) . "</p>";

// Initialize SMS using the configured provider (own vs system)
$sms = sms_gateway($sms_settings);

// Format phone
$phone = BlessedTextsSMS::formatPhoneNumber($parent['phone']);
echo "<p>Formatted phone: " . htmlspecialchars($phone) . "</p>";

// Send test SMS
echo "<h3>Sending test SMS...</h3>";
$message = "Test SMS from School Management System. This is a test message.";
$result = $sms->sendSMS($phone, $message);

echo "<pre>";
print_r($result);
echo "</pre>";

if ($result['success']) {
    echo "<p style='color: green; font-size: 18px; font-weight: bold;'>✓ SMS SENT SUCCESSFULLY!</p>";
    echo "<p>Message ID: " . ($result['message_id'] ?? 'N/A') . "</p>";
    echo "<p>Cost: KES " . ($result['cost'] ?? '0') . "</p>";
} else {
    echo "<p style='color: red; font-size: 18px; font-weight: bold;'>✗ SMS FAILED</p>";
    echo "<p>Error: " . ($result['error'] ?? 'Unknown error') . "</p>";
}
?>
