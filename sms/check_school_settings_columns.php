<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "School Settings Table Structure:\n";
echo "=================================\n\n";

$stmt = $db->query('DESCRIBE school_settings');
while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo $row['Field'] . " - " . $row['Type'] . "\n";
}

echo "\n\nCurrent Data:\n";
echo "=============\n\n";

$stmt = $db->query('SELECT * FROM school_settings LIMIT 5');
$data = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($data)) {
    echo "No data found.\n";
} else {
    print_r($data);
}
