<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "Student Fee Balances Table Structure:\n";
echo "=====================================\n\n";

try {
    $stmt = $db->query('DESCRIBE student_fee_balances');
    while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo $row['Field'] . " - " . $row['Type'] . "\n";
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
