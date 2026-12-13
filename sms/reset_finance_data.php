<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || ($_POST['confirm'] ?? '') !== 'RESET') {
    echo "<!DOCTYPE html><html><head><meta charset='UTF-8'><title>Reset Finance Data</title></head>
    <body style='font-family:Arial,sans-serif;max-width:640px;margin:50px auto;padding:20px;'>
        <h1 style='color:#d32f2f;'>Reset Finance Data</h1>
        <p>This permanently deletes <strong>all fee structures, fee payments and fee discounts</strong>.</p>
        <form method='post'>
            <p>Type <strong>RESET</strong> to confirm:
            <input type='text' name='confirm' autocomplete='off' required></p>
            <button type='submit' style='padding:10px 20px;background:#d32f2f;color:#fff;border:0;border-radius:4px;'>Delete finance data</button>
            <a href='finance.php' style='margin-left:12px;'>Cancel</a>
        </form>
    </body></html>";
    exit;
}

$db = (new Database())->connect();

try {
    echo "<!DOCTYPE html>
    <html>
    <head>
        <meta charset='UTF-8'>
        <title>Reset Finance Data</title>
        <style>
            body {
                font-family: Arial, sans-serif;
                max-width: 800px;
                margin: 50px auto;
                padding: 20px;
                background: #f5f5f5;
            }
            .container {
                background: white;
                padding: 30px;
                border-radius: 8px;
                box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            }
            h1 {
                color: #d32f2f;
                margin-bottom: 20px;
            }
            .success {
                color: #2e7d32;
                padding: 10px;
                background: #e8f5e9;
                border-left: 4px solid #4caf50;
                margin: 10px 0;
            }
            .warning {
                color: #f57c00;
                padding: 10px;
                background: #fff3e0;
                border-left: 4px solid #ff9800;
                margin: 10px 0;
            }
            .btn {
                display: inline-block;
                padding: 12px 24px;
                background: #1976d2;
                color: white;
                text-decoration: none;
                border-radius: 4px;
                margin-top: 20px;
            }
            .btn:hover {
                background: #1565c0;
            }
        </style>
    </head>
    <body>
        <div class='container'>
            <h1>🔄 Reset Finance Data</h1>";
    
    // Start transaction
    $db->beginTransaction();
    
    // Get counts before deletion
    $fee_structures_count = $db->query("SELECT COUNT(*) FROM fee_structures")->fetchColumn();
    $fee_payments_count = $db->query("SELECT COUNT(*) FROM fee_payments")->fetchColumn();
    $fee_discounts_count = $db->query("SELECT COUNT(*) FROM fee_discounts")->fetchColumn();
    
    echo "<div class='warning'>";
    echo "<strong>Data to be deleted:</strong><br>";
    echo "• Fee Structures: $fee_structures_count records<br>";
    echo "• Fee Payments: $fee_payments_count records<br>";
    echo "• Fee Discounts: $fee_discounts_count records<br>";
    echo "</div>";
    
    // Delete all finance data
    echo "<h3>Deleting data...</h3>";
    
    // 1. Delete fee payments
    $db->exec("DELETE FROM fee_payments");
    echo "<div class='success'>✓ Deleted all fee payments ($fee_payments_count records)</div>";
    
    // 2. Delete fee discounts
    $db->exec("DELETE FROM fee_discounts");
    echo "<div class='success'>✓ Deleted all fee discounts ($fee_discounts_count records)</div>";
    
    // 3. Delete fee structures
    $db->exec("DELETE FROM fee_structures");
    echo "<div class='success'>✓ Deleted all fee structures ($fee_structures_count records)</div>";
    
    // Reset auto-increment IDs
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
        foreach (['fee_payments', 'fee_discounts', 'fee_structures'] as $tbl) {
            $db->exec("SELECT setval(pg_get_serial_sequence('$tbl', 'id'), 1, false)");
        }
    } else {
        $db->exec("ALTER TABLE fee_payments AUTO_INCREMENT = 1");
        $db->exec("ALTER TABLE fee_discounts AUTO_INCREMENT = 1");
        $db->exec("ALTER TABLE fee_structures AUTO_INCREMENT = 1");
    }
    echo "<div class='success'>✓ Reset auto-increment IDs</div>";
    
    // Commit transaction
    $db->commit();
    
    echo "<h3 style='color: #2e7d32; margin-top: 30px;'>✅ Finance data reset successfully!</h3>";
    echo "<p>All fee structures, payments, and discounts have been deleted. You can now start fresh.</p>";
    echo "<a href='finance.php' class='btn'>Go to Finance Management</a>";
    
    echo "</div></body></html>";
    
} catch (Exception $e) {
    // Rollback on error
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    
    echo "<div style='color: #d32f2f; padding: 20px; background: #ffebee; border-radius: 4px;'>";
    echo "<h3>❌ Error resetting finance data</h3>";
    echo "<p>" . htmlspecialchars($e->getMessage()) . "</p>";
    echo "</div>";
    echo "<a href='finance.php' class='btn'>Back to Finance</a>";
    echo "</div></body></html>";
}
?>
