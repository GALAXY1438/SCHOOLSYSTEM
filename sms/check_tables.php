<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    $tables = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    echo "Tables in " . DB_NAME . " (PostgreSQL):\n";
    foreach ($tables as $table) {
        echo "- $table\n";
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
