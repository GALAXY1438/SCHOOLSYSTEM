<?php
try {
    $db = new PDO('mysql:host=localhost;dbname=sms1', 'root', '');
    $tables = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    echo "✅ Connected to sms1 database successfully!\n";
    echo "Total tables: " . count($tables) . "\n\n";
    echo "Tables:\n";
    foreach($tables as $table) {
        echo "- $table\n";
    }
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
}
