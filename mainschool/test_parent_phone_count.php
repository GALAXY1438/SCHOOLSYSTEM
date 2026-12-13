<?php
require_once 'config/database.php';
$db = (new Database())->connect();

$stmt = $db->query("SELECT COUNT(*) as count FROM parents WHERE phone IS NOT NULL AND phone != ''");
$result = $stmt->fetch(PDO::FETCH_ASSOC);
echo "Parents with phone numbers: " . $result['count'] . "\n";

$stmt = $db->query("SELECT id, phone FROM parents WHERE phone IS NOT NULL AND phone != '' LIMIT 5");
$parents = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo "\nSample parent phones:\n";
foreach ($parents as $p) {
    echo "Parent ID " . $p['id'] . ": " . $p['phone'] . "\n";
}
?>
