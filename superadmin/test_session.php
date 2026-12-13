<?php
/**
 * Test Session Functionality
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h2>🔍 Testing PHP Session</h2>";
echo "<hr>";

// Test 1: Session Status
echo "<h3>Test 1: Session Status</h3>";
echo "Session Status Before: " . session_status() . "<br>";
echo "- 0 = PHP_SESSION_DISABLED<br>";
echo "- 1 = PHP_SESSION_NONE<br>";
echo "- 2 = PHP_SESSION_ACTIVE<br>";
echo "<br>";

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
    echo "✅ Session started<br>";
} else {
    echo "✅ Session already active<br>";
}

echo "Session Status After: " . session_status() . "<br>";
echo "Session ID: " . session_id() . "<br>";
echo "<hr>";

// Test 2: Session Save Path
echo "<h3>Test 2: Session Configuration</h3>";
echo "Session Save Path: " . session_save_path() . "<br>";
echo "Session Name: " . session_name() . "<br>";
echo "Session Cookie Params:<br>";
$params = session_get_cookie_params();
echo "<pre>";
print_r($params);
echo "</pre>";
echo "<hr>";

// Test 3: Set Session Variable
echo "<h3>Test 3: Set Session Variable</h3>";
if (!isset($_SESSION['test_counter'])) {
    $_SESSION['test_counter'] = 1;
    echo "✅ Created test_counter = 1<br>";
} else {
    $_SESSION['test_counter']++;
    echo "✅ Incremented test_counter = {$_SESSION['test_counter']}<br>";
}

$_SESSION['test_time'] = date('Y-m-d H:i:s');
$_SESSION['test_data'] = [
    'username' => 'testuser',
    'email' => 'test@example.com'
];

echo "<br>";
echo "Current Session Data:<br>";
echo "<pre>";
print_r($_SESSION);
echo "</pre>";
echo "<hr>";

// Test 4: Session Write
echo "<h3>Test 4: Session Persistence</h3>";
echo "Refresh this page to see if session persists.<br>";
echo "Counter should increment on each refresh.<br>";
echo "<br>";

if (isset($_SESSION['test_counter']) && $_SESSION['test_counter'] > 1) {
    echo "✅ Session is persisting! Counter = {$_SESSION['test_counter']}<br>";
} else {
    echo "⚠️ First visit or session not persisting<br>";
}
echo "<hr>";

// Test 5: Session File
echo "<h3>Test 5: Session File Check</h3>";
$session_file = session_save_path() . '/sess_' . session_id();
echo "Expected session file: $session_file<br>";

if (file_exists($session_file)) {
    echo "✅ Session file exists<br>";
    echo "File size: " . filesize($session_file) . " bytes<br>";
    echo "Last modified: " . date('Y-m-d H:i:s', filemtime($session_file)) . "<br>";
} else {
    echo "⚠️ Session file not found (might be in different location)<br>";
    echo "Checking alternative locations...<br>";
    
    // Check common session paths
    $common_paths = [
        sys_get_temp_dir(),
        'C:/xampp/tmp',
        'C:/Windows/Temp',
        '/tmp'
    ];
    
    foreach ($common_paths as $path) {
        $alt_file = $path . '/sess_' . session_id();
        if (file_exists($alt_file)) {
            echo "✅ Found in: $path<br>";
            break;
        }
    }
}
echo "<hr>";

// Test 6: Clear Session
if (isset($_GET['clear'])) {
    session_destroy();
    echo "<h3>✅ Session Cleared</h3>";
    echo "<a href='test_session.php'>Start New Test</a><br>";
} else {
    echo "<h3>Actions</h3>";
    echo "<a href='test_session.php' style='display: inline-block; padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px; margin-right: 10px;'>Refresh Page</a>";
    echo "<a href='test_session.php?clear=1' style='display: inline-block; padding: 10px 20px; background: #d32f2f; color: white; text-decoration: none; border-radius: 4px;'>Clear Session</a>";
}

echo "<br><br>";
echo "<a href='debug_login.php' style='display: inline-block; padding: 10px 20px; background: #2e7d32; color: white; text-decoration: none; border-radius: 4px;'>Test Login</a>";
?>

<style>
    body { font-family: Arial, sans-serif; padding: 20px; max-width: 900px; margin: 0 auto; }
    h2, h3 { color: #1976d2; }
    hr { margin: 20px 0; border: none; border-top: 2px solid #e0e0e0; }
    pre { background: #f5f5f5; padding: 15px; border-radius: 4px; overflow-x: auto; }
</style>
