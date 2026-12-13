<?php
/**
 * Clear All Student Data
 * This script removes all student records and related data
 * WARNING: This action cannot be undone!
 */

require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Only allow admin access
requireLogin();
requireRole('admin');

$db = (new Database())->connect();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clear All Student Data</title>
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
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        h1 {
            color: #d32f2f;
            margin-bottom: 20px;
        }
        .warning {
            background: #fff3cd;
            border: 2px solid #ffc107;
            padding: 15px;
            border-radius: 4px;
            margin: 20px 0;
        }
        .danger {
            background: #f8d7da;
            border: 2px solid #dc3545;
            padding: 15px;
            border-radius: 4px;
            margin: 20px 0;
        }
        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 4px;
            font-size: 16px;
            cursor: pointer;
            margin: 10px 5px;
            text-decoration: none;
            display: inline-block;
        }
        .btn-danger {
            background: #dc3545;
            color: white;
        }
        .btn-danger:hover {
            background: #c82333;
        }
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        .btn-secondary:hover {
            background: #5a6268;
        }
        .success {
            background: #d4edda;
            border: 2px solid #28a745;
            padding: 15px;
            border-radius: 4px;
            margin: 20px 0;
            color: #155724;
        }
        ul {
            line-height: 1.8;
        }
        .confirm-box {
            margin: 20px 0;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 4px;
        }
        input[type="text"] {
            padding: 10px;
            font-size: 16px;
            width: 300px;
            border: 2px solid #ddd;
            border-radius: 4px;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>⚠️ Clear All Student Data</h1>
        
        <?php
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm'])) {
            $confirmation = $_POST['confirmation'] ?? '';
            
            if ($confirmation === 'DELETE ALL STUDENTS') {
                try {
                    $db->beginTransaction();
                    
                    echo "<div class='success'>";
                    echo "<h3>Clearing student data...</h3>";
                    echo "<ul>";
                    
                    // Disable foreign key checks temporarily
                    $db->exec("SET FOREIGN_KEY_CHECKS = 0");
                    
                    // Clear student-related tables
                    $tables = [
                        'student_fee_balances' => 'Student fee balances',
                        'fee_balance_history' => 'Fee balance history',
                        'fee_payments' => 'Fee payments',
                        'fee_discounts' => 'Fee discounts',
                        'assignment_submissions' => 'Assignment submissions',
                        'exam_positions_new' => 'Exam positions',
                        'exam_results' => 'Exam results',
                        'attendance' => 'Attendance records',
                        'student_documents' => 'Student documents',
                        'student_parents' => 'Student-parent relationships',
                        'students' => 'Students'
                    ];
                    
                    foreach ($tables as $table => $description) {
                        // Check if table exists
                        $stmt = $db->query("SHOW TABLES LIKE '$table'");
                        if ($stmt->rowCount() > 0) {
                            $stmt = $db->query("SELECT COUNT(*) as count FROM $table");
                            $count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
                            
                            $db->exec("TRUNCATE TABLE $table");
                            echo "<li>✓ Cleared $description ($count records)</li>";
                        } else {
                            echo "<li>⚠ Table $table does not exist (skipped)</li>";
                        }
                    }
                    
                    // Re-enable foreign key checks
                    $db->exec("SET FOREIGN_KEY_CHECKS = 1");
                    
                    $db->commit();
                    
                    echo "</ul>";
                    echo "<h3>✓ All student data has been cleared successfully!</h3>";
                    echo "<p>You can now import fresh student data.</p>";
                    echo "</div>";
                    
                    echo "<a href='students.php' class='btn btn-secondary'>Go to Students Page</a>";
                    echo "<a href='import_students.php' class='btn btn-secondary'>Import Students</a>";
                    
                } catch (Exception $e) {
                    $db->rollBack();
                    echo "<div class='danger'>";
                    echo "<h3>❌ Error occurred:</h3>";
                    echo "<p>" . htmlspecialchars($e->getMessage()) . "</p>";
                    echo "</div>";
                }
            } else {
                echo "<div class='danger'>";
                echo "<h3>❌ Confirmation text incorrect!</h3>";
                echo "<p>You must type exactly: <strong>DELETE ALL STUDENTS</strong></p>";
                echo "</div>";
            }
        } else {
        ?>
        
        <div class="danger">
            <h3>⚠️ DANGER ZONE</h3>
            <p><strong>This action will permanently delete:</strong></p>
            <ul>
                <li>All student records</li>
                <li>All student fee balances and payment history</li>
                <li>All exam results and grades</li>
                <li>All attendance records</li>
                <li>All assignment submissions</li>
                <li>All student documents</li>
                <li>All student-parent relationships</li>
            </ul>
            <p><strong style="color: #d32f2f;">THIS CANNOT BE UNDONE!</strong></p>
        </div>
        
        <div class="warning">
            <h3>📋 What will NOT be deleted:</h3>
            <ul>
                <li>Classes and grade structures</li>
                <li>Fee structures and configurations</li>
                <li>Teachers and staff</li>
                <li>Parents (they will remain but won't be linked to students)</li>
                <li>Subjects and curriculum</li>
                <li>System settings</li>
            </ul>
        </div>
        
        <form method="POST" onsubmit="return confirm('Are you absolutely sure? This will delete ALL student data permanently!');">
            <div class="confirm-box">
                <h3>To confirm, type: <code>DELETE ALL STUDENTS</code></h3>
                <input type="text" name="confirmation" placeholder="Type here..." required autocomplete="off">
            </div>
            
            <button type="submit" name="confirm" class="btn btn-danger">
                🗑️ DELETE ALL STUDENT DATA
            </button>
            <a href="students.php" class="btn btn-secondary">Cancel</a>
        </form>
        
        <?php } ?>
    </div>
</body>
</html>
