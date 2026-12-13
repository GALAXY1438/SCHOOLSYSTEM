<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "=== Teacher and Parent Accounts ===\n\n";

$stmt = $db->query("SELECT username, role, status FROM users WHERE role IN ('teacher', 'parent') ORDER BY role, username");
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($users)) {
    echo "❌ No teacher or parent accounts found.\n\n";
    echo "You need to create teacher and parent accounts to test the login pages.\n";
} else {
    echo "Found " . count($users) . " accounts:\n\n";
    printf("%-25s | %-10s | %-10s\n", "Username", "Role", "Status");
    echo str_repeat('-', 50) . "\n";
    
    foreach ($users as $user) {
        printf("%-25s | %-10s | %-10s\n", $user['username'], $user['role'], $user['status']);
    }
}

echo "\n=== Login URLs ===\n\n";
echo "Teacher Login: http://localhost/Humanresourse/sms/teacher_login.php\n";
echo "Parent Login:  http://localhost/Humanresourse/sms/parent_login.php\n";
echo "Admin Login:   http://localhost/Humanresourse/sms/admin_login.php\n";
