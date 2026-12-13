<?php
/**
 * Deactivate School for Testing
 */
require_once 'config/database.php';

echo "<h2>🔄 Deactivate School for Testing</h2>";
echo "<hr>";

try {
    $db = (new SuperAdminDatabase())->connect();
    
    // Get school
    $stmt = $db->prepare("SELECT * FROM schools WHERE database_name = ?");
    $stmt->execute(['sms1']);
    $school = $stmt->fetch();
    
    if (!$school) {
        echo "<p style='color: red;'>❌ School not found with database 'sms1'</p>";
        echo "<p><a href='import_existing_school.php'>Import School</a></p>";
        exit;
    }
    
    echo "<h3>Current School Status:</h3>";
    echo "<table border='1' cellpadding='10' style='border-collapse: collapse;'>";
    echo "<tr><th>Field</th><th>Value</th></tr>";
    echo "<tr><td><strong>School Name</strong></td><td>{$school['school_name']}</td></tr>";
    echo "<tr><td><strong>Database</strong></td><td><code>{$school['database_name']}</code></td></tr>";
    echo "<tr><td><strong>Activation Key</strong></td><td><code style='background: #fff3e0; padding: 6px; color: #ff9800; font-weight: bold;'>{$school['activation_key']}</code></td></tr>";
    echo "<tr><td><strong>Is Activated</strong></td><td>" . ($school['is_activated'] ? '✅ Yes' : '❌ No') . "</td></tr>";
    echo "<tr><td><strong>Activated At</strong></td><td>" . ($school['activated_at'] ?? 'Not activated') . "</td></tr>";
    echo "</table>";
    
    echo "<hr>";
    
    if ($school['is_activated']) {
        echo "<h3>Deactivating School...</h3>";
        
        // Deactivate
        $stmt = $db->prepare("UPDATE schools SET is_activated = 0, activated_at = NULL WHERE id = ?");
        $stmt->execute([$school['id']]);
        
        echo "<p style='color: green;'>✅ School deactivated successfully!</p>";
        
        echo "<div style='background: #e3f2fd; padding: 24px; border-radius: 8px; border-left: 4px solid #2196f3; margin: 24px 0;'>";
        echo "<h3 style='margin-top: 0;'>✅ Ready to Test Activation!</h3>";
        echo "<p><strong>Activation Key:</strong></p>";
        echo "<div style='background: #fff3e0; padding: 16px; border-radius: 8px; text-align: center; font-size: 24px; font-weight: bold; color: #ff9800; letter-spacing: 4px; font-family: monospace; margin: 16px 0;'>";
        echo $school['activation_key'];
        echo "</div>";
        echo "<p><strong>Next Steps:</strong></p>";
        echo "<ol style='line-height: 2;'>";
        echo "<li>Go to: <a href='../sms/test_activation.php' target='_blank'>Test Activation</a> - Should show NOT ACTIVATED</li>";
        echo "<li>Go to: <a href='../sms/super_admin_dashboard.php' target='_blank'>School Dashboard</a> - Should show overlay</li>";
        echo "<li>Click 'Activate Now' and enter the key above</li>";
        echo "<li>School will be activated!</li>";
        echo "</ol>";
        echo "</div>";
        
    } else {
        echo "<p style='color: orange;'>⚠️ School is already deactivated</p>";
        echo "<p>Go to dashboard to see the activation overlay:</p>";
        echo "<a href='../sms/super_admin_dashboard.php' style='display: inline-block; padding: 12px 24px; background: #ff9800; color: white; text-decoration: none; border-radius: 4px;'>Go to Dashboard</a>";
    }
    
    echo "<hr>";
    echo "<a href='schools.php' style='display: inline-block; padding: 12px 24px; background: #2196f3; color: white; text-decoration: none; border-radius: 4px; margin-right: 10px;'>View All Schools</a>";
    echo "<a href='../sms/test_activation.php' style='display: inline-block; padding: 12px 24px; background: #4caf50; color: white; text-decoration: none; border-radius: 4px;'>Test Activation</a>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Error: " . $e->getMessage() . "</p>";
}
?>

<style>
    body { font-family: Arial, sans-serif; padding: 20px; max-width: 1000px; margin: 0 auto; }
    h2, h3 { color: #2196f3; }
    hr { margin: 20px 0; border: none; border-top: 2px solid #e0e0e0; }
    table { margin-top: 16px; }
    code { background: #f5f5f5; padding: 4px 8px; border-radius: 3px; font-family: monospace; }
    ol { padding-left: 24px; }
</style>
