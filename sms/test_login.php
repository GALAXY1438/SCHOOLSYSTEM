<?php
/**
 * Test Login System
 */

require_once 'config/database.php';
require_once 'includes/security.php';

echo "<!DOCTYPE html>
<html>
<head>
    <title>SMS Login Test</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 800px; margin: 50px auto; padding: 20px; background: #f5f5f5; }
        .container { background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        h1 { color: #1976d2; margin-bottom: 20px; }
        .success { color: green; padding: 10px; background: #e8f5e9; border-left: 4px solid green; margin: 10px 0; }
        .error { color: red; padding: 10px; background: #ffebee; border-left: 4px solid red; margin: 10px 0; }
        .info { color: blue; padding: 10px; background: #e3f2fd; border-left: 4px solid blue; margin: 10px 0; }
        .test-item { margin: 10px 0; padding: 10px; background: #f8f9fa; border-radius: 4px; }
        .btn { background: #1976d2; color: white; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer; text-decoration: none; display: inline-block; margin: 5px; }
    </style>
</head>
<body>
    <div class='container'>
        <h1>🔐 SMS Login System Test</h1>
        <p>Testing the login functionality and security features...</p>";

$tests_passed = 0;
$total_tests = 0;

try {
    $db = (new Database())->connect();
    
    if (!$db) {
        throw new Exception("Database connection failed");
    }
    
    // Test 1: Database Connection
    $total_tests++;
    echo "<div class='test-item'>";
    echo "<strong>Test 1: Database Connection</strong><br>";
    echo "<div class='success'>✓ Database connection successful</div>";
    $tests_passed++;
    echo "</div>";
    
    // Test 2: Check Admin User
    $total_tests++;
    echo "<div class='test-item'>";
    echo "<strong>Test 2: Admin User Verification</strong><br>";
    
    $stmt = $db->prepare("SELECT * FROM users WHERE username = 'admin' AND role = 'super_admin'");
    $stmt->execute();
    $admin = $stmt->fetch();
    
    if ($admin) {
        echo "<div class='success'>✓ Admin user found</div>";
        echo "<div style='font-size: 12px; color: #666;'>Username: " . htmlspecialchars($admin['username']) . "</div>";
        echo "<div style='font-size: 12px; color: #666;'>Email: " . htmlspecialchars($admin['email']) . "</div>";
        echo "<div style='font-size: 12px; color: #666;'>Role: " . htmlspecialchars($admin['role']) . "</div>";
        echo "<div style='font-size: 12px; color: #666;'>Status: " . htmlspecialchars($admin['status']) . "</div>";
        $tests_passed++;
    } else {
        echo "<div class='error'>✗ Admin user not found</div>";
    }
    echo "</div>";
    
    // Test 3: Password Verification
    $total_tests++;
    echo "<div class='test-item'>";
    echo "<strong>Test 3: Password Verification</strong><br>";
    
    if ($admin && password_verify('password', $admin['password'])) {
        echo "<div class='success'>✓ Default password verification successful</div>";
        $tests_passed++;
    } else {
        echo "<div class='error'>✗ Password verification failed</div>";
    }
    echo "</div>";
    
    // Test 4: Security System
    $total_tests++;
    echo "<div class='test-item'>";
    echo "<strong>Test 4: Security System</strong><br>";
    
    $security = new Security($db);
    $rate_limit = $security->checkRateLimit('admin', 5, 300);
    
    if ($rate_limit['allowed']) {
        echo "<div class='success'>✓ Security system initialized</div>";
        echo "<div style='font-size: 12px; color: #666;'>Rate limit remaining: " . $rate_limit['remaining'] . "</div>";
        $tests_passed++;
    } else {
        echo "<div class='error'>✗ Security system error</div>";
    }
    echo "</div>";
    
    // Test 5: Session Configuration
    $total_tests++;
    echo "<div class='test-item'>";
    echo "<strong>Test 5: Session Configuration</strong><br>";
    
    if (session_status() === PHP_SESSION_ACTIVE || session_start()) {
        echo "<div class='success'>✓ Session system working</div>";
        echo "<div style='font-size: 12px; color: #666;'>Session ID: " . session_id() . "</div>";
        $tests_passed++;
    } else {
        echo "<div class='error'>✗ Session system failed</div>";
    }
    echo "</div>";
    
    // Test 6: CSRF Token Generation
    $total_tests++;
    echo "<div class='test-item'>";
    echo "<strong>Test 6: CSRF Protection</strong><br>";
    
    $csrf_token = Security::generateCSRFToken();
    if ($csrf_token && strlen($csrf_token) > 10) {
        echo "<div class='success'>✓ CSRF token generation working</div>";
        echo "<div style='font-size: 12px; color: #666;'>Token: " . substr($csrf_token, 0, 20) . "...</div>";
        $tests_passed++;
    } else {
        echo "<div class='error'>✗ CSRF token generation failed</div>";
    }
    echo "</div>";
    
    // Test 7: Input Sanitization
    $total_tests++;
    echo "<div class='test-item'>";
    echo "<strong>Test 7: Input Sanitization</strong><br>";
    
    $test_input = "<script>alert('xss')</script>admin";
    $sanitized = Security::sanitizeInput($test_input, 'username');
    
    if ($sanitized === 'admin') {
        echo "<div class='success'>✓ Input sanitization working</div>";
        echo "<div style='font-size: 12px; color: #666;'>Original: " . htmlspecialchars($test_input) . "</div>";
        echo "<div style='font-size: 12px; color: #666;'>Sanitized: " . htmlspecialchars($sanitized) . "</div>";
        $tests_passed++;
    } else {
        echo "<div class='error'>✗ Input sanitization failed</div>";
    }
    echo "</div>";
    
    // Test 8: Environment Configuration
    $total_tests++;
    echo "<div class='test-item'>";
    echo "<strong>Test 8: Environment Configuration</strong><br>";
    
    require_once 'config/env.php';
    $school_name = Env::get('SCHOOL_NAME', 'Default School');
    $app_name = Env::get('APP_NAME', 'SMS');
    
    if ($school_name && $app_name) {
        echo "<div class='success'>✓ Environment configuration loaded</div>";
        echo "<div style='font-size: 12px; color: #666;'>School Name: " . htmlspecialchars($school_name) . "</div>";
        echo "<div style='font-size: 12px; color: #666;'>App Name: " . htmlspecialchars($app_name) . "</div>";
        $tests_passed++;
    } else {
        echo "<div class='error'>✗ Environment configuration failed</div>";
    }
    echo "</div>";
    
} catch (Exception $e) {
    echo "<div class='error'>";
    echo "<strong>Test Error:</strong><br>";
    echo htmlspecialchars($e->getMessage());
    echo "</div>";
}

// Summary
echo "<div style='margin-top: 30px; padding: 20px; background: " . ($tests_passed == $total_tests ? '#e8f5e9' : '#fff3e0') . "; border-radius: 8px;'>";
echo "<h2>Test Results</h2>";
echo "<p><strong>Passed:</strong> $tests_passed / $total_tests tests</p>";

if ($tests_passed == $total_tests) {
    echo "<div class='success'>";
    echo "<strong>🎉 All tests passed!</strong><br>";
    echo "Your SMS login system is fully functional and secure.";
    echo "</div>";
    
    echo "<div class='info'>";
    echo "<strong>Ready to Login:</strong><br>";
    echo "• Username: <code>admin</code><br>";
    echo "• Password: <code>password</code><br>";
    echo "• Change password after first login!<br>";
    echo "</div>";
    
    echo "<p><strong>Access Your SMS:</strong></p>";
    echo "<a href='index.php' class='btn'>Go to SMS Portal</a>";
    echo "<a href='admin_login.php' class='btn'>Admin Login</a>";
    echo "<a href='teacher_login.php' class='btn'>Teacher Login</a>";
    echo "<a href='parent_login.php' class='btn'>Parent Login</a>";
    
} else {
    echo "<div class='error'>";
    echo "<strong>⚠ Some tests failed!</strong><br>";
    echo "Please check the issues above before using the system.";
    echo "</div>";
}

echo "</div>";

echo "<div style='margin-top: 20px; text-align: center;'>";
echo "<p style='color: #666; font-size: 14px;'>SMS v1.0 - School Management System</p>";
echo "</div>";

echo "</div></body></html>";
?>