<?php
require_once 'config/database.php';

$db = (new SuperAdminDatabase())->connect();
$stmt = $db->query("SELECT * FROM schools WHERE subdomain = 'testschool' LIMIT 1");
$school = $stmt->fetch(PDO::FETCH_ASSOC);

if ($school) {
    echo "Test School Found!\n\n";
    echo "School Name: " . $school['school_name'] . "\n";
    echo "Subdomain: " . $school['subdomain'] . "\n";
    echo "Database: " . $school['db_name'] . "\n";
    echo "Status: " . ($school['is_active'] ? 'Active' : 'Inactive') . "\n\n";
    echo "API Key:\n";
    echo $school['api_key'] . "\n";
} else {
    echo "No test school found. Run quick_test_setup.php first.\n";
}
