<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h3>Students Table Structure:</h3>";
$stmt = $db->query("DESCRIBE students");
$columns = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<pre>";
foreach ($columns as $col) {
    echo $col['Field'] . " - " . $col['Type'] . "\n";
}
echo "</pre>";
