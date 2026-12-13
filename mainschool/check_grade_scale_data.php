<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Grade Scale Data</h2>";

$stmt = $db->query("SELECT * FROM grade_scale ORDER BY display_order");
$grades = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<pre>";
print_r($grades);
echo "</pre>";
