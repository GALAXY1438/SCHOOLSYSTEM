<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

echo "<!DOCTYPE html><html><head><title>SMS Debug</title>";
echo "<link href='https://fonts.googleapis.com/icon?family=Material+Icons' rel='stylesheet'>";
echo "<style>body{font-family:Arial;padding:20px;} .success{color:green;} .error{color:red;} .info{color:blue;}</style>";
echo "</head><body>";

echo "<h2>Payment SMS Debug Tool</h2>";

// Check SMS settings
echo "<h3>1. SMS Configuration</h3>";
$stmt = $db->query("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
$sms_settings = $stmt->fetch(PDO::FETCH_ASSOC);

if ($sms_settings && !empty($sms_settings['api_key'])) {
    echo "<p class='success'>✓ SMS API configured</p>";
    echo "<p>API Key: " . substr($sms_settings['api_key'], 0, 10) . "...</p>";
    echo "<p>Sender ID: " . htmlspecialchars($sms_settings['sender_id']) . "</p>";
} else {
    echo "<p class='error'>✗ SMS API not configured</p>";
    echo "<p>Please configure SMS settings first</p>";
}

// Check recent payments
echo "<h3>2. Recent Payments with Parent Phone</h3>";
$payments = $db->query("
    SELECT fp.id, fp.amount_paid, fp.payment_date,
           s.first_name, s.last_name, s.admission_number,
           p.phone as parent_phone
    FROM fee_payments fp
    JOIN students s ON fp.student_id = s.id
    LEFT JOIN student_parents sp ON s.id = sp.student_id AND sp.is_primary = 1
    LEFT JOIN parents p ON sp.parent_id = p.id
    ORDER BY fp.id DESC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

if (empty($payments)) {
    echo "<p class='info'>No payments found</p>";
} else {
    echo "<table border='1' cellpadding='10' style='border-collapse:collapse;'>";
    echo "<tr><th>ID</th><th>Student</th><th>Amount</th><th>Date</th><th>Parent Phone</th><th>Test SMS</th></tr>";
    
    foreach ($payments as $payment) {
        $phone_status = !empty($payment['parent_phone']) ? 
            "<span class='success'>✓ " . htmlspecialchars($payment['parent_phone']) . "</span>" : 
            "<span class='error'>✗ No phone</span>";
        
        echo "<tr>";
        echo "<td>" . $payment['id'] . "</td>";
        echo "<td>" . htmlspecialchars($payment['first_name'] . ' ' . $payment['last_name']) . "</td>";
        echo "<td>KES " . number_format($payment['amount_paid'], 2) . "</td>";
        echo "<td>" . date('d/m/Y', strtotime($payment['payment_date'])) . "</td>";
        echo "<td>" . $phone_status . "</td>";
        echo "<td>";
        
        if (!empty($payment['parent_phone'])) {
            echo "<button onclick='testSMS(" . $payment['id'] . ", \"" . htmlspecialchars($payment['parent_phone']) . "\")'>Send Test SMS</button>";
        } else {
            echo "<button disabled>No Phone</button>";
        }
        
        echo "</td>";
        echo "</tr>";
    }
    
    echo "</table>";
}

// Check if sms_helper.php exists
echo "<h3>3. SMS Helper File</h3>";
if (file_exists('includes/sms_helper.php')) {
    echo "<p class='success'>✓ sms_helper.php exists</p>";
} else {
    echo "<p class='error'>✗ sms_helper.php not found</p>";
}

// Check if ajax endpoints exist
echo "<h3>4. AJAX Endpoints</h3>";
if (file_exists('ajax/send_payment_sms.php')) {
    echo "<p class='success'>✓ ajax/send_payment_sms.php exists</p>";
} else {
    echo "<p class='error'>✗ ajax/send_payment_sms.php not found</p>";
}

if (file_exists('ajax/get_payment.php')) {
    echo "<p class='success'>✓ ajax/get_payment.php exists</p>";
} else {
    echo "<p class='error'>✗ ajax/get_payment.php not found</p>";
}

echo "<div id='smsResult' style='margin-top:20px;padding:10px;background:#f5f5f5;display:none;'></div>";

echo "<script>
function testSMS(paymentId, phone) {
    console.log('Testing SMS for payment:', paymentId, 'phone:', phone);
    
    const resultDiv = document.getElementById('smsResult');
    resultDiv.style.display = 'block';
    resultDiv.innerHTML = 'Sending SMS...';
    
    const formData = new FormData();
    formData.append('payment_id', paymentId);
    formData.append('phone', phone);
    
    fetch('ajax/send_payment_sms.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        console.log('SMS Response:', data);
        
        if (data.success) {
            resultDiv.innerHTML = '<span class=\"success\">✓ SMS sent successfully!</span><br>' + data.message;
            resultDiv.style.background = '#e8f5e9';
        } else {
            resultDiv.innerHTML = '<span class=\"error\">✗ Failed to send SMS</span><br>' + (data.error || 'Unknown error');
            resultDiv.style.background = '#ffebee';
        }
    })
    .catch(error => {
        console.error('Error:', error);
        resultDiv.innerHTML = '<span class=\"error\">✗ Error: ' + error.message + '</span>';
        resultDiv.style.background = '#ffebee';
    });
}
</script>";

echo "</body></html>";
?>
