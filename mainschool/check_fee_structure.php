<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "Fee Structure Table:\n";
echo "====================\n\n";

try {
    $stmt = $db->query('DESCRIBE fee_structure');
    while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo $row['Field'] . " - " . $row['Type'] . "\n";
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
