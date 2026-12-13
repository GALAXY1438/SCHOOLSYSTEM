<?php
require_once 'config/database.php';

$db = (new Database())->connect();

// Clear all products
$db->exec("SET FOREIGN_KEY_CHECKS = 0");
$db->exec("TRUNCATE TABLE shop_products");
$db->exec("SET FOREIGN_KEY_CHECKS = 1");

echo "✓ All products cleared successfully!\n";
echo "You can now add products from the super admin dashboard.\n";
