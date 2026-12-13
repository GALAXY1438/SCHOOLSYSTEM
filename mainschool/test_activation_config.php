<?php
/**
 * Test Activation Configuration
 * Quick test to verify activation check is working in SMS system
 */

echo "<h2>SMS System - Activation Check Test</h2>";
echo "<hr>";

// Load configuration
require_once 'config/school_config.php';

echo "<h3>Configuration:</h3>";
echo "<table border='1' cellpadding='10' style='border-collapse: collapse;'>";
echo "<tr><td><strong>Central API URL:</strong></td><td>" . CENTRAL_API_URL . "</td></tr>";
echo "<tr><td><strong>School API Key:</strong></td><td><code>" . SCHOOL_API_KEY . "</code></td></tr>";
echo "<tr><td><strong>Activation Check:</strong></td><td>" . (ENABLE_ACTIVATION_CHECK ? 'Enabled' : 'Disabled') . "</td></tr>";
echo "</table>";

echo "<hr>";
echo "<h3>Testing Activation Check:</h3>";

// Load activation check
require_once 'includes/check_school_activation.php';

$status = checkSchoolActivation();

echo "<pre style='background: #f5f5f5; padding: 15px; border-radius: 4px;'>";
print_r($status);
echo "</pre>";

if ($status['success'] && $status['is_active']) {
    echo "<div style='background: #e8f5e9; color: #2e7d32; padding: 20px; border-radius: 8px; border-left: 4px solid #4caf50;'>";
    echo "<h3 style='margin: 0 0 10px 0;'>✓ School is ACTIVE</h3>";
    echo "<p style='margin: 0;'>The SMS system will work normally.</p>";
    echo "</div>";
} else {
    echo "<div style='background: #ffebee; color: #c62828; padding: 20px; border-radius: 8px; border-left: 4px solid #f44336;'>";
    echo "<h3 style='margin: 0 0 10px 0;'>✗ School is DEACTIVATED</h3>";
    echo "<p style='margin: 0;'>The SMS system will show blocking screen.</p>";
    echo "</div>";
}

echo "<hr>";
echo "<h3>Next Steps:</h3>";
echo "<ol>";
echo "<li>Go to <a href='http://localhost/Humanresourse/sms/' target='_blank'>SMS System</a> - should work normally</li>";
echo "<li>Go to <a href='http://localhost/Humanresourse/superadmin/schools_api.php' target='_blank'>Super Admin</a> and deactivate test_school</li>";
echo "<li>Refresh the SMS System - should show blocking screen</li>";
echo "<li>Go back to Super Admin and activate test_school</li>";
echo "<li>Refresh SMS System - should work again</li>";
echo "</ol>";
?>
