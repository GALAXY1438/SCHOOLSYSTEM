<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>SMS Configuration Check</h2>";

// Check API settings
$stmt = $db->query("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
$settings = $stmt->fetch(PDO::FETCH_ASSOC);

if ($settings) {
    echo "<p style='color: green;'>✓ SMS API Settings Found</p>";
    echo "<p>API Key: " . (empty($settings['api_key']) ? '<span style="color: red;">NOT SET</span>' : substr($settings['api_key'], 0, 10) . '...') . "</p>";
    echo "<p>Sender ID: " . (empty($settings['sender_id']) ? '<span style="color: red;">NOT SET</span>' : htmlspecialchars($settings['sender_id'])) . "</p>";
} else {
    echo "<p style='color: red;'>✗ NO SMS API SETTINGS FOUND</p>";
    echo "<p>You need to configure SMS API first. Run <a href='configure_sms_api.php'>configure_sms_api.php</a></p>";
}

// Check for parents with phone numbers
$stmt = $db->query("
    SELECT COUNT(DISTINCT u.id) as count
    FROM students s
    JOIN student_parents sp ON s.id = sp.student_id
    JOIN parents p ON sp.parent_id = p.id
    JOIN users u ON p.user_id = u.id
    WHERE s.status = 'active' 
    AND u.phone IS NOT NULL 
    AND u.phone != ''
");
$result = $stmt->fetch(PDO::FETCH_ASSOC);
echo "<p>Parents with phone numbers: " . $result['count'] . "</p>";

// Check for parents with fee balance
$stmt = $db->query("
    SELECT COUNT(DISTINCT u.id) as count
    FROM students s
    JOIN student_parents sp ON s.id = sp.student_id
    JOIN parents p ON sp.parent_id = p.id
    JOIN users u ON p.user_id = u.id
    LEFT JOIN student_fee_balances sfb ON s.id = sfb.student_id
    WHERE s.status = 'active' 
    AND u.phone IS NOT NULL 
    AND u.phone != ''
    AND COALESCE(sfb.balance, 0) > 0
");
$result = $stmt->fetch(PDO::FETCH_ASSOC);
echo "<p>Parents with fee balance: " . $result['count'] . "</p>";

// Check sms_helper.php
if (file_exists('includes/sms_helper.php')) {
    echo "<p style='color: green;'>✓ SMS Helper file exists</p>";
} else {
    echo "<p style='color: red;'>✗ SMS Helper file missing</p>";
}
?>
