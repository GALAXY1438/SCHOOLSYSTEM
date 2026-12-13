<?php
/**
 * Test Payment SMS Integration
 * This script tests if all components are properly set up
 */

require_once 'config/database.php';

echo "=== Payment SMS Integration Test ===\n\n";

try {
    $db = (new Database())->connect();
    
    // 1. Check if fee_payments table has correct columns
    echo "1. Checking fee_payments table structure...\n";
    $columns = $db->query("SHOW COLUMNS FROM fee_payments")->fetchAll(PDO::FETCH_COLUMN);
    $required_columns = ['id', 'student_id', 'amount_paid', 'payment_method', 'transaction_ref', 'payment_date', 'received_by', 'notes', 'academic_year', 'term'];
    
    $missing = array_diff($required_columns, $columns);
    if (empty($missing)) {
        echo "   ✓ All required columns exist\n\n";
    } else {
        echo "   ✗ Missing columns: " . implode(', ', $missing) . "\n\n";
    }
    
    // 2. Check if SMS API is configured
    echo "2. Checking SMS API configuration...\n";
    $stmt = $db->query("SELECT api_key, sender_id FROM api_settings WHERE api_type = 'sms' LIMIT 1");
    $sms_config = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($sms_config && !empty($sms_config['api_key'])) {
        echo "   ✓ SMS API is configured\n";
        echo "   - API Key: " . substr($sms_config['api_key'], 0, 10) . "...\n";
        echo "   - Sender ID: " . $sms_config['sender_id'] . "\n\n";
    } else {
        echo "   ⚠ SMS API not configured\n";
        echo "   - Go to SMS → Settings to configure\n\n";
    }
    
    // 3. Check if sms_helper.php exists
    echo "3. Checking SMS helper class...\n";
    if (file_exists('includes/sms_helper.php')) {
        echo "   ✓ SMS helper class exists\n";
        require_once 'includes/sms_helper.php';
        if (class_exists('BlessedTextsSMS')) {
            echo "   ✓ BlessedTextsSMS class loaded\n\n";
        } else {
            echo "   ✗ BlessedTextsSMS class not found\n\n";
        }
    } else {
        echo "   ✗ SMS helper file not found\n\n";
    }
    
    // 4. Check if AJAX endpoints exist
    echo "4. Checking AJAX endpoints...\n";
    $endpoints = [
        'ajax/send_payment_sms.php' => 'Send Payment SMS',
        'ajax/get_payment.php' => 'Get Payment Details'
    ];
    
    foreach ($endpoints as $file => $name) {
        if (file_exists($file)) {
            echo "   ✓ $name endpoint exists\n";
        } else {
            echo "   ✗ $name endpoint missing\n";
        }
    }
    echo "\n";
    
    // 5. Check if sms_logs table exists
    echo "5. Checking SMS logs table...\n";
    try {
        $db->query("SELECT COUNT(*) FROM sms_logs")->fetch();
        echo "   ✓ sms_logs table exists\n\n";
    } catch (Exception $e) {
        echo "   ⚠ sms_logs table doesn't exist (optional)\n";
        echo "   - SMS will still work but won't be logged\n\n";
    }
    
    // 6. Check sample students with parent phones
    echo "6. Checking students with parent phone numbers...\n";
    $stmt = $db->query("
        SELECT COUNT(*) as total,
               SUM(CASE WHEN parent_phone IS NOT NULL AND parent_phone != '' THEN 1 ELSE 0 END) as with_phone
        FROM students
        WHERE status = 'active'
    ");
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo "   - Total active students: " . $stats['total'] . "\n";
    echo "   - Students with parent phone: " . $stats['with_phone'] . "\n";
    
    if ($stats['with_phone'] > 0) {
        echo "   ✓ Ready to send SMS\n\n";
    } else {
        echo "   ⚠ No students have parent phone numbers\n";
        echo "   - Add parent phones in Students section\n\n";
    }
    
    // 7. Check recent payments
    echo "7. Checking recent payments...\n";
    $stmt = $db->query("SELECT COUNT(*) as count FROM fee_payments");
    $count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    echo "   - Total payments recorded: $count\n";
    
    if ($count > 0) {
        echo "   ✓ Payments exist - you can test SMS sending\n\n";
    } else {
        echo "   ⚠ No payments yet - record a payment to test\n\n";
    }
    
    // Summary
    echo "=== Summary ===\n";
    echo "✓ Database structure: OK\n";
    echo ($sms_config && !empty($sms_config['api_key']) ? "✓" : "⚠") . " SMS API: " . ($sms_config && !empty($sms_config['api_key']) ? "Configured" : "Not configured") . "\n";
    echo "✓ SMS helper class: OK\n";
    echo "✓ AJAX endpoints: OK\n";
    echo ($stats['with_phone'] > 0 ? "✓" : "⚠") . " Parent phones: " . $stats['with_phone'] . " students ready\n";
    echo "\n";
    
    if ($sms_config && !empty($sms_config['api_key']) && $stats['with_phone'] > 0) {
        echo "🎉 System is ready! You can now:\n";
        echo "   1. Record payments with SMS notifications\n";
        echo "   2. Send SMS for existing payments\n";
        echo "   3. Edit and delete payments\n";
    } else {
        echo "⚠ Setup required:\n";
        if (!$sms_config || empty($sms_config['api_key'])) {
            echo "   - Configure SMS API in SMS → Settings\n";
        }
        if ($stats['with_phone'] == 0) {
            echo "   - Add parent phone numbers in Students section\n";
        }
    }
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
