<?php
$db = new PDO('mysql:host=localhost;dbname=sms', 'root', '');
$tables = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
echo "Tables in SMS database:\n";
foreach($tables as $table) {
    echo "- $table\n";
}
