<?php
/**
 * Test Activation System
 */
session_start();

echo "<h2>🔍 Testing Activation System</h2>";
echo "<hr>";

// Step 1: Check database name
echo "<h3>Step 1: Database Configuration</h3>";
require_once 'config/database.php';
echo "✅ Database Name: <strong>" . DB_NAME . "</strong><br>";
echo "<hr>";

// Step 2: Check activation config
echo "<h3>Step 2: Activation Configuration</h3>";
require_once 'config/activation_config.php';
echo "✅ School DB Name: <strong>" . SCHOOL_DB_NAME . "</strong><br>";
echo "✅ SuperAdmin API URL: <strong>" . superadmin_api_base_url() . "</strong><br>";
echo "✅ Check Activation URL: <strong>" . superadmin_api_base_url() . "/check_activation.php</strong><br>";
echo "<hr>";

// Step 3: Test API connection
echo "<h3>Step 3: Test API Connection</h3>";
$url = superadmin_api_base_url() . '/check_activation.php?db_name=' . urlencode(SCHOOL_DB_NAME);
echo "Testing URL: <code>{$url}</code><br><br>";

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 10);
$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curl_error = curl_error($ch);
curl_close($ch);

echo "HTTP Code: <strong>{$http_code}</strong><br>";

if ($curl_error) {
    echo "<p style='color: red;'>❌ CURL Error: {$curl_error}</p>";
} else {
    echo "✅ CURL executed successfully<br>";
}

if ($response) {
    echo "<br><strong>Response:</strong><br>";
    echo "<pre style='background: #f5f5f5; padding: 16px; border-radius: 4px; overflow-x: auto;'>";
    $data = json_decode($response, true);
    if ($data) {
        print_r($data);
    } else {
        echo htmlspecialchars($response);
    }
    echo "</pre>";
} else {
    echo "<p style='color: red;'>❌ No response from API</p>";
}

echo "<hr>";

// Step 4: Test activation check function
echo "<h3>Step 4: Test Activation Check Function</h3>";
$status = checkSchoolActivation();
echo "<pre style='background: #f5f5f5; padding: 16px; border-radius: 4px;'>";
print_r($status);
echo "</pre>";

if (isset($status['is_activated'])) {
    if ($status['is_activated']) {
        echo "<p style='color: green; font-size: 18px;'>✅ School is ACTIVATED</p>";
    } else {
        echo "<p style='color: red; font-size: 18px;'>❌ School is NOT ACTIVATED</p>";
    }
}

echo "<hr>";

// Step 5: Test requires activation
echo "<h3>Step 5: Test Requires Activation</h3>";
$requires = requiresActivation();
echo "Requires Activation: <strong>" . ($requires ? 'YES' : 'NO') . "</strong><br>";

if ($requires) {
    echo "<p style='color: orange;'>⚠️ Activation overlay SHOULD be shown</p>";
} else {
    echo "<p style='color: green;'>✅ Activation overlay should NOT be shown</p>";
}

echo "<hr>";

// Step 6: Links
echo "<h3>Step 6: Quick Links</h3>";
echo "<a href='super_admin_dashboard' style='display: inline-block; padding: 12px 24px; background: #2196f3; color: white; text-decoration: none; border-radius: 4px; margin-right: 10px;'>Go to Dashboard</a>";
echo "<a href='activate_school' style='display: inline-block; padding: 12px 24px; background: #4caf50; color: white; text-decoration: none; border-radius: 4px; margin-right: 10px;'>Go to Activation Page</a>";
echo "<a href='../superadmin/schools' style='display: inline-block; padding: 12px 24px; background: #ff9800; color: white; text-decoration: none; border-radius: 4px;'>SuperAdmin Schools</a>";

?>

<style>
    body { font-family: Arial, sans-serif; padding: 20px; max-width: 1000px; margin: 0 auto; }
    h2, h3 { color: #2196f3; }
    hr { margin: 20px 0; border: none; border-top: 2px solid #e0e0e0; }
    code { background: #f5f5f5; padding: 2px 6px; border-radius: 3px; font-family: monospace; }
</style>
