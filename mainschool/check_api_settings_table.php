<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "API Settings Table Structure:\n";
echo "=============================\n\n";

$stmt = $db->query('DESCRIBE api_settings');
while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo $row['Field'] . " - " . $row['Type'] . "\n";
}

echo "\n\nExisting Records:\n";
echo "=================\n\n";

$stmt = $db->query('SELECT * FROM api_settings');
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($records)) {
    echo "No records found.\n";
} else {
    foreach ($records as $record) {
        echo "ID: " . $record['id'] . "\n";
        echo "API Type: " . $record['api_type'] . "\n";
        foreach ($record as $key => $value) {
            if ($key !== 'id' && $key !== 'api_type') {
                echo "$key: " . (strlen($value) > 50 ? substr($value, 0, 50) . '...' : $value) . "\n";
            }
        }
        echo "\n";
    }
}
