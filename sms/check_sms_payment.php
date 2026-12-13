<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>SMS Recharge Payment Status Check</h2>";

// Get the latest payment
$stmt = $db->query("SELECT * FROM sms_recharge_payments ORDER BY created_at DESC LIMIT 5");
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<h3>Recent SMS Recharge Payments:</h3>";
echo "<table border='1' cellpadding='10' style='border-collapse: collapse;'>";
echo "<tr><th>Reference</th><th>Phone</th><th>Package</th><th>Amount</th><th>Credits</th><th>Status</th><th>Receipt</th><th>Created</th></tr>";

foreach ($payments as $payment) {
    $statusColor = $payment['status'] === 'completed' ? 'green' : ($payment['status'] === 'failed' ? 'red' : 'orange');
    echo "<tr>";
    echo "<td>{$payment['reference']}</td>";
    echo "<td>{$payment['phone_number']}</td>";
    echo "<td>{$payment['package']}</td>";
    echo "<td>KES {$payment['amount']}</td>";
    echo "<td>{$payment['credits']}</td>";
    echo "<td style='color: {$statusColor}; font-weight: bold;'>{$payment['status']}</td>";
    echo "<td>{$payment['mpesa_receipt']}</td>";
    echo "<td>{$payment['created_at']}</td>";
    echo "</tr>";
}

echo "</table>";

// Check current SMS balance
$stmt = $db->query("SELECT sms_balance FROM school_settings WHERE id = 1");
$settings = $stmt->fetch(PDO::FETCH_ASSOC);

echo "<h3>Current SMS Balance: {$settings['sms_balance']} credits</h3>";

// Check if callback log exists
if (file_exists('sms_recharge_logs.txt')) {
    echo "<h3>Recent Callback Logs:</h3>";
    echo "<pre style='background: #f5f5f5; padding: 15px; border-radius: 4px; overflow-x: auto;'>";
    echo htmlspecialchars(file_get_contents('sms_recharge_logs.txt'));
    echo "</pre>";
} else {
    echo "<p style='color: red;'>No callback logs found. The callback might not be receiving data.</p>";
}

echo "<p><a href='sms.php' style='display: inline-block; padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px; margin-top: 10px;'>Back to SMS</a></p>";
?>
