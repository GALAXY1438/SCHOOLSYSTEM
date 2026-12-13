<?php
/**
 * System Test - Verify SMS Installation
 */

echo "<!DOCTYPE html>
<html>
<head>
    <title>SMS System Test</title>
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
        <h1>🏫 SMS System Test</h1>
        <p>Testing School Management System installation...</p>";

$tests_passed = 0;
$total_tests = 0;

// Test 1: Check PHP version
$total_tests++;
echo "<div class='test-item'>";
echo "<strong>Test 1: PHP Version</strong><br>";
$php_version = phpversion();
if (version_compare($php_version, '7.4.0', '>=')) {
    echo "<div class='success'>✓ PHP $php_version (Compatible)</div>";
    $tests_passed++;
} else {
    echo "<div class='error'>✗ PHP $php_version (Requires 7.4+)</div>";
}
echo "</div>";

// Test 2: Check required files
$total_tests++;
echo "<div class='test-item'>";
echo "<strong>Test 2: Required Files</strong><br>";
$required_files = [
    'config/database.php',
    'config/env.php', 
    'config/session.php',
    'includes/functions.php',
    'includes/security.php',
    'database_schema.sql',
    'index.php',
    'admin_login.php',
    'teacher_login.php',
    'parent_login.php',
    'admin_dashboard.php',
    'teacher_dashboard.php',
    'parent_dashboard.php',
    'logout.php',
    '.env'
];

$missing_files = [];
foreach ($required_files as $file) {
    if (!file_exists($file)) {
        $missing_files[] = $file;
    }
}

if (empty($missing_files)) {
    echo "<div class='success'>✓ All required files present (" . count($required_files) . " files)</div>";
    $tests_passed++;
} else {
    echo "<div class='error'>✗ Missing files: " . implode(', ', $missing_files) . "</div>";
}
echo "</div>";

// Test 3: Check directories
$total_tests++;
echo "<div class='test-item'>";
echo "<strong>Test 3: Required Directories</strong><br>";
$required_dirs = ['config', 'includes', 'assets', 'uploads', 'reports'];
$missing_dirs = [];
foreach ($required_dirs as $dir) {
    if (!is_dir($dir)) {
        $missing_dirs[] = $dir;
    }
}

if (empty($missing_dirs)) {
    echo "<div class='success'>✓ All required directories present</div>";
    $tests_passed++;
} else {
    echo "<div class='error'>✗ Missing directories: " . implode(', ', $missing_dirs) . "</div>";
}
echo "</div>";

// Test 4: Check .env file
$total_tests++;
echo "<div class='test-item'>";
echo "<strong>Test 4: Environment Configuration</strong><br>";
if (file_exists('.env')) {
    $env_content = file_get_contents('.env');
    if (strpos($env_content, 'DB_HOST') !== false && strpos($env_content, 'DB_NAME') !== false) {
        echo "<div class='success'>✓ Environment file configured</div>";
        $tests_passed++;
    } else {
        echo "<div class='error'>✗ Environment file missing required settings</div>";
    }
} else {
    echo "<div class='error'>✗ Environment file (.env) not found</div>";
}
echo "</div>";

// Test 5: Check PHP extensions
$total_tests++;
echo "<div class='test-item'>";
echo "<strong>Test 5: PHP Extensions</strong><br>";
$required_extensions = ['pdo', 'pdo_mysql', 'session', 'json'];
$missing_extensions = [];
foreach ($required_extensions as $ext) {
    if (!extension_loaded($ext)) {
        $missing_extensions[] = $ext;
    }
}

if (empty($missing_extensions)) {
    echo "<div class='success'>✓ All required PHP extensions loaded</div>";
    $tests_passed++;
} else {
    echo "<div class='error'>✗ Missing PHP extensions: " . implode(', ', $missing_extensions) . "</div>";
}
echo "</div>";

// Test 6: Check file permissions
$total_tests++;
echo "<div class='test-item'>";
echo "<strong>Test 6: File Permissions</strong><br>";
$writable_dirs = ['uploads', 'reports'];
$permission_issues = [];
foreach ($writable_dirs as $dir) {
    if (is_dir($dir) && !is_writable($dir)) {
        $permission_issues[] = $dir;
    }
}

if (empty($permission_issues)) {
    echo "<div class='success'>✓ Required directories are writable</div>";
    $tests_passed++;
} else {
    echo "<div class='error'>✗ Permission issues with: " . implode(', ', $permission_issues) . "</div>";
}
echo "</div>";

// Summary
echo "<div style='margin-top: 30px; padding: 20px; background: " . ($tests_passed == $total_tests ? '#e8f5e9' : '#fff3e0') . "; border-radius: 8px;'>";
echo "<h2>Test Results</h2>";
echo "<p><strong>Passed:</strong> $tests_passed / $total_tests tests</p>";

if ($tests_passed == $total_tests) {
    echo "<div class='success'>";
    echo "<strong>🎉 All tests passed!</strong><br>";
    echo "Your SMS system is properly installed and ready for database setup.";
    echo "</div>";
    echo "<p><strong>Next Steps:</strong></p>";
    echo "<ol>";
    echo "<li>Configure your database credentials in the .env file</li>";
    echo "<li>Run the database setup: <a href='setup_database.php' class='btn'>Setup Database</a></li>";
    echo "<li>Access the system: <a href='index.php' class='btn'>Go to SMS</a></li>";
    echo "</ol>";
} else {
    echo "<div class='error'>";
    echo "<strong>⚠ Some tests failed!</strong><br>";
    echo "Please fix the issues above before proceeding with database setup.";
    echo "</div>";
}
echo "</div>";

echo "<div style='margin-top: 20px; text-align: center;'>";
echo "<a href='index.php' class='btn'>View SMS Portal</a>";
echo "<a href='setup_database.php' class='btn'>Database Setup</a>";
echo "<a href='README.md' class='btn' target='_blank'>View Documentation</a>";
echo "</div>";

echo "</div></body></html>";
?>