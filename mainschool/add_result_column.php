<?php
require_once 'config/database.php';

$db = (new Database())->connect();

try {
    $db->exec("ALTER TABLE assignment_submissions ADD COLUMN result ENUM('passed', 'failed') DEFAULT NULL AFTER marks_obtained");
    echo "✓ Result column added successfully!";
} catch (Exception $e) {
    if (strpos($e->getMessage(), 'Duplicate column') !== false) {
        echo "✓ Result column already exists";
    } else {
        echo "Error: " . $e->getMessage();
    }
}
