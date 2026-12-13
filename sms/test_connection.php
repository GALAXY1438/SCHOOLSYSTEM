<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    $tables = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    echo "✅ Connected to " . DB_NAME . " (PostgreSQL) successfully!\n";
    echo "Total tables: " . count($tables) . "\n\n";
    echo "Tables:\n";
    foreach ($tables as $table) {
        echo "- $table\n";
    }
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
}
