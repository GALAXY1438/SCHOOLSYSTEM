<?php
/**
 * Create student_fee_balances table
 * This table tracks individual student fee balances per term
 */

require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "<h2>Setting up Student Fee Balances Table...</h2>";
    echo "<pre>";
    
    // Create student_fee_balances table
    echo "\n1. Creating student_fee_balances table...\n";
    $create_table = "
        CREATE TABLE IF NOT EXISTS student_fee_balances (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_id INT NOT NULL,
            academic_year VARCHAR(20) NOT NULL,
            term INT NOT NULL,
            total_fees DECIMAL(10,2) NOT NULL DEFAULT 0,
            amount_paid DECIMAL(10,2) NOT NULL DEFAULT 0,
            balance DECIMAL(10,2) NOT NULL DEFAULT 0,
            previous_balance DECIMAL(10,2) NOT NULL DEFAULT 0,
            last_updated DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
            UNIQUE KEY unique_student_term (student_id, academic_year, term),
            INDEX idx_student (student_id),
            INDEX idx_year_term (academic_year, term)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ";
    $db->exec($create_table);
    echo "✓ student_fee_balances table created successfully\n";
    
    // Create fee_balance_history table
    echo "\n2. Creating fee_balance_history table...\n";
    $create_history_table = "
        CREATE TABLE IF NOT EXISTS fee_balance_history (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_id INT NOT NULL,
            from_year VARCHAR(20) NOT NULL,
            from_term INT NOT NULL,
            to_year VARCHAR(20) NOT NULL,
            to_term INT NOT NULL,
            amount_carried DECIMAL(10,2) NOT NULL,
            carried_at DATETIME NOT NULL,
            carried_by INT NOT NULL,
            notes TEXT,
            FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
            FOREIGN KEY (carried_by) REFERENCES users(id),
            INDEX idx_student (student_id),
            INDEX idx_from (from_year, from_term),
            INDEX idx_to (to_year, to_term)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ";
    $db->exec($create_history_table);
    echo "✓ fee_balance_history table created successfully\n";
    
    // Populate with existing student data
    echo "\n3. Populating with existing student data...\n";
    
    // Get current academic year and term
    $stmt = $db->query("SELECT year_name FROM academic_years WHERE is_current = 1 LIMIT 1");
    $current_year = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $stmt = $db->query("SELECT term_number FROM terms WHERE is_current = 1 LIMIT 1");
    $current_term = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($current_year && $current_term) {
        $academic_year = $current_year['year_name'];
        $term = $current_term['term_number'];
        
        // Get all active students
        $stmt = $db->query("
            SELECT s.id, s.student_type, c.grade_level
            FROM students s
            LEFT JOIN classes c ON s.class_id = c.id
            WHERE s.status = 'active'
        ");
        $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $inserted = 0;
        foreach ($students as $student) {
            $is_boarding = ($student['student_type'] == 'Boarding' || $student['student_type'] == 'Boarder');
            
            // Get fee structure
            $stmt = $db->prepare("
                SELECT total_amount 
                FROM fee_structures 
                WHERE grade_id = ? 
                AND student_type = ? 
                AND academic_year = ?
                LIMIT 1
            ");
            $student_type = $is_boarding ? 'Boarding' : 'Day Scholar';
            $stmt->execute([$student['grade_level'], $student_type, $academic_year]);
            $fee_structure = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($fee_structure) {
                $total_fees = $fee_structure['total_amount'];
                
                // Check if already exists
                $stmt = $db->prepare("
                    SELECT id FROM student_fee_balances 
                    WHERE student_id = ? AND academic_year = ? AND term = ?
                ");
                $stmt->execute([$student['id'], $academic_year, $term]);
                
                if (!$stmt->fetch()) {
                    // Insert new balance record
                    $stmt = $db->prepare("
                        INSERT INTO student_fee_balances 
                        (student_id, academic_year, term, total_fees, amount_paid, balance, previous_balance)
                        VALUES (?, ?, ?, ?, 0, ?, 0)
                    ");
                    $stmt->execute([$student['id'], $academic_year, $term, $total_fees, $total_fees]);
                    $inserted++;
                }
            }
        }
        
        echo "✓ Created balance records for $inserted students\n";
    } else {
        echo "⚠ No current academic year/term set. Skipping student data population.\n";
    }
    
    echo "\n";
    echo "========================================\n";
    echo "✓ Setup completed successfully!\n";
    echo "========================================\n";
    echo "\nTables created:\n";
    echo "- student_fee_balances\n";
    echo "- fee_balance_history\n";
    echo "\n";
    echo "</pre>";
    
    echo "<p><a href='setup_balance_carryforward.php' style='padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px; display: inline-block; margin-top: 20px;'>Continue to Balance Carry Forward Setup</a></p>";
    echo "<p><a href='finance.php' style='padding: 10px 20px; background: #2e7d32; color: white; text-decoration: none; border-radius: 4px; display: inline-block; margin-top: 10px;'>Go to Finance Page</a></p>";
    
} catch (PDOException $e) {
    echo "<pre>";
    echo "❌ Error: " . $e->getMessage() . "\n";
    echo "\nStack trace:\n";
    echo $e->getTraceAsString();
    echo "</pre>";
}
?>
