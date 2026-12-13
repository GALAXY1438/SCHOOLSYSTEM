<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h3>Checking exam_positions table structure:</h3>";

try {
    $stmt = $db->query('DESCRIBE exam_positions');
    echo "<pre>";
    while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo $row['Field'] . " - " . $row['Type'] . "\n";
    }
    echo "</pre>";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "<br>";
    echo "<br>Trying exam_positions_new table:<br>";
    try {
        $stmt = $db->query('DESCRIBE exam_positions_new');
        echo "<pre>";
        while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            echo $row['Field'] . " - " . $row['Type'] . "\n";
        }
        echo "</pre>";
    } catch (Exception $e2) {
        echo "Error: " . $e2->getMessage();
    }
}
?>
