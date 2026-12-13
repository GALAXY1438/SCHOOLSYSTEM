<?php
/**
 * Test Activation API Locally
 * This simulates what a school's system would do
 */

echo "<h2>Testing School Activation API</h2>";
echo "<hr>";

// Test API Key (you'll get this after registering a school)
$test_api_key = isset($_GET['api_key']) ? $_GET['api_key'] : 'test_key_here';

echo "<p><strong>Testing with API Key:</strong> <code>{$test_api_key}</code></p>";

// Call the activation check API
$api_url = 'http://localhost/Humanresourse/superadmin/api/check_activation.php';

$ch = curl_init($api_url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode(['api_key' => $test_api_key]),
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_TIMEOUT => 10
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

echo "<h3>API Response:</h3>";
echo "<p><strong>HTTP Code:</strong> {$httpCode}</p>";

if ($curlError) {
    echo "<p style='color: red;'><strong>cURL Error:</strong> {$curlError}</p>";
} else {
    echo "<pre style='background: #f5f5f5; padding: 15px; border-radius: 4px;'>";
    echo htmlspecialchars($response);
    echo "</pre>";
    
    $result = json_decode($response, true);
    
    if ($result) {
        echo "<h3>Parsed Response:</h3>";
        echo "<table border='1' cellpadding='10' style='border-collapse: collapse;'>";
        foreach ($result as $key => $value) {
            $displayValue = is_bool($value) ? ($value ? 'true' : 'false') : htmlspecialchars($value);
            echo "<tr>";
            echo "<td><strong>{$key}</strong></td>";
            echo "<td>{$displayValue}</td>";
            echo "</tr>";
        }
        echo "</table>";
        
        // Show activation status
        if (isset($result['is_active'])) {
            if ($result['is_active']) {
                echo "<div style='background: #e8f5e9; color: #2e7d32; padding: 20px; margin-top: 20px; border-radius: 4px; border-left: 4px solid #4caf50;'>";
                echo "<h3 style='margin: 0 0 10px 0;'>✓ School is ACTIVE</h3>";
                echo "<p style='margin: 0;'>The school can access their system.</p>";
                echo "</div>";
            } else {
                echo "<div style='background: #ffebee; color: #c62828; padding: 20px; margin-top: 20px; border-radius: 4px; border-left: 4px solid #f44336;'>";
                echo "<h3 style='margin: 0 0 10px 0;'>✗ School is DEACTIVATED</h3>";
                echo "<p style='margin: 0;'>The school is blocked from accessing their system.</p>";
                echo "</div>";
            }
        }
    }
}

echo "<hr>";
echo "<h3>How to Test:</h3>";
echo "<ol>";
echo "<li>Go to <a href='http://localhost/Humanresourse/superadmin/schools_api.php' target='_blank'>Schools API</a></li>";
echo "<li>Register a test school</li>";
echo "<li>Copy the API key from the success message</li>";
echo "<li>Come back here and add ?api_key=YOUR_API_KEY to the URL</li>";
echo "<li>Try activating/deactivating the school and refresh this page</li>";
echo "</ol>";
?>
