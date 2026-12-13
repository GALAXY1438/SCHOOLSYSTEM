<?php
/**
 * Quick System Status Check
 * Shows current state of fee system tables and data
 */

require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "<h2>Fee System Status Check</h2>";
    echo "<style>
        body { font-family: Arial, sans-serif; padding: 20px; }
        .status-ok { color: green; font-weight: bold; }
        .status-error { color: red; font-weight: bold; }
        .status-warning { color: orange; font-weight: bold; }
        table { border-collapse: collapse; width: 100%; margin: 20px 0; }
        th, td { border: 1px solid #ddd; padding: 12px; text-align: left; }
        th { background: #1976d2; color: white; }
        .section { margin: 30px 0; padding: 20px; background: #f5f5f5; border-radius: 8px; }
    </style>";
    
    echo "<div class='section'>";
    echo "<h3>1. Database Tables Status</h3>";
    echo "<table>";
    echo "<tr><th>Table Name</th><th>Status</th><th>Row Count</th></tr>";
    
    $tables = [
        'fee_structure' => 'Old fee structure table',
        'fee_structures' => 'New fee structures with components',
        'student_fee_balances' => 'Student fee balances tracking',
        'fee_balance_history' => 'Balance carry forward history',
        'cbc_grades' => 'Grade levels',
        'students' => 'Students',
        'fee_payments' => 'Fee payments'
    ];
    
    foreach ($tables as $table => $description) {
        try {
            $stmt = $db->query("SELECT COUNT(*) as count FROM $table");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            echo "<tr>";
            echo "<td><strong>$table</strong><br><small>$description</small></td>";
            echo "<td class='status-ok'>✓ EXISTS</td>";
            echo "<td>" . number_format($result['count']) . " rows</td>";
            echo "</tr>";
        } catch (PDOException $e) {
            echo "<tr>";
            echo "<td><strong>$table</strong><br><small>$description</small></td>";
            echo "<td class='status-error'>✗ MISSING</td>";
            echo "<td>-</td>";
            echo "</tr>";
        }
    }
    echo "</table>";
    echo "</div>";
    
    // Check for previous_balance column
    echo "<div class='section'>";
    echo "<h3>2. Previous Balance Column</h3>";
    try {
        $stmt = $db->query("SHOW COLUMNS FROM student_fee_balances LIKE 'previous_balance'");
        if ($stmt->rowCount() > 0) {
            echo "<p class='status-ok'>✓ previous_balance column exists in student_fee_balances table</p>";
        } else {
            echo "<p class='status-warning'>⚠ previous_balance column NOT found - run setup_balance_carryforward.php</p>";
        }
    } catch (PDOException $e) {
        echo "<p class='status-error'>✗ Cannot check - student_fee_balances table doesn't exist</p>";
    }
    echo "</div>";
    
    // Check fee_structures data
    echo "<div class='section'>";
    echo "<h3>3. Fee Structures (with components)</h3>";
    try {
        $stmt = $db->query("
            SELECT fs.*, g.grade_name 
            FROM fee_structures fs
            LEFT JOIN cbc_grades g ON fs.grade_id = g.id
            ORDER BY fs.grade_id, fs.student_type, fs.academic_year DESC
            LIMIT 10
        ");
        $structures = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (empty($structures)) {
            echo "<p class='status-warning'>⚠ No fee structures found. Add them in Finance → Fee Components tab</p>";
        } else {
            echo "<table>";
            echo "<tr><th>Grade</th><th>Type</th><th>Year</th><th>Term</th><th>Tuition</th><th>Boarding</th><th>Total</th></tr>";
            foreach ($structures as $s) {
                echo "<tr>";
                echo "<td>" . htmlspecialchars($s['grade_name'] ?? 'N/A') . "</td>";
                echo "<td>" . htmlspecialchars($s['student_type']) . "</td>";
                echo "<td>" . htmlspecialchars($s['academic_year']) . "</td>";
                echo "<td>Term " . $s['term'] . "</td>";
                echo "<td>KES " . number_format($s['tuition_fee'], 0) . "</td>";
                echo "<td>KES " . number_format($s['boarding_fee'], 0) . "</td>";
                echo "<td><strong>KES " . number_format($s['total_amount'], 0) . "</strong></td>";
                echo "</tr>";
            }
            echo "</table>";
            echo "<p class='status-ok'>✓ Found " . count($structures) . " fee structure(s)</p>";
        }
    } catch (PDOException $e) {
        echo "<p class='status-error'>✗ Error: " . $e->getMessage() . "</p>";
    }
    echo "</div>";
    
    // Check active students
    echo "<div class='section'>";
    echo "<h3>4. Active Students</h3>";
    try {
        $stmt = $db->query("SELECT COUNT(*) as count FROM students WHERE status = 'active'");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        echo "<p class='status-ok'>✓ " . number_format($result['count']) . " active students</p>";
        
        $stmt = $db->query("SELECT COUNT(*) as count FROM students WHERE status = 'graduated'");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        echo "<p>Alumni (excluded from reports): " . number_format($result['count']) . " students</p>";
    } catch (PDOException $e) {
        echo "<p class='status-error'>✗ Error: " . $e->getMessage() . "</p>";
    }
    echo "</div>";
    
    // Recommendations
    echo "<div class='section'>";
    echo "<h3>5. Next Steps</h3>";
    echo "<ol>";
    
    try {
        $db->query("SELECT 1 FROM student_fee_balances LIMIT 1");
        echo "<li class='status-ok'>✓ Fee balance tables exist</li>";
    } catch (PDOException $e) {
        echo "<li class='status-error'>✗ Run <a href='setup_fee_balances_table.php'>setup_fee_balances_table.php</a></li>";
    }
    
    try {
        $stmt = $db->query("SHOW COLUMNS FROM student_fee_balances LIKE 'previous_balance'");
        if ($stmt->rowCount() > 0) {
            echo "<li class='status-ok'>✓ Previous balance column exists</li>";
        } else {
            echo "<li class='status-warning'>⚠ Run <a href='setup_balance_carryforward.php'>setup_balance_carryforward.php</a></li>";
        }
    } catch (PDOException $e) {
        echo "<li class='status-error'>✗ Complete step 1 first</li>";
    }
    
    try {
        $stmt = $db->query("SELECT COUNT(*) as count FROM fee_structures");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($result['count'] > 0) {
            echo "<li class='status-ok'>✓ Fee structures configured</li>";
        } else {
            echo "<li class='status-warning'>⚠ Add fee structures in <a href='finance.php?tab=components'>Finance → Fee Components</a></li>";
        }
    } catch (PDOException $e) {
        echo "<li class='status-error'>✗ Error checking fee structures</li>";
    }
    
    echo "</ol>";
    echo "</div>";
    
    echo "<div style='margin-top: 30px; padding: 20px; background: #e3f2fd; border-radius: 8px;'>";
    echo "<h3>Quick Links</h3>";
    echo "<p>";
    echo "<a href='setup_guide.php' style='padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px; margin-right: 10px;'>Setup Guide</a>";
    echo "<a href='finance.php?tab=components' style='padding: 10px 20px; background: #2e7d32; color: white; text-decoration: none; border-radius: 4px; margin-right: 10px;'>Fee Components</a>";
    echo "<a href='finance.php' style='padding: 10px 20px; background: #f57c00; color: white; text-decoration: none; border-radius: 4px;'>Finance Dashboard</a>";
    echo "</p>";
    echo "</div>";
    
} catch (PDOException $e) {
    echo "<pre style='color: red;'>";
    echo "Database Connection Error:\n";
    echo $e->getMessage();
    echo "</pre>";
}
?>
