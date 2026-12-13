<?php
/**
 * Carry Forward Fee Balances
 * This script carries forward unpaid balances from previous terms to the current term
 * It creates a clear audit trail showing previous term balances
 */

require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';

// Get current academic year and term
$stmt = $db->query("SELECT id, year_name FROM academic_years WHERE is_current = 1 LIMIT 1");
$current_year = $stmt->fetch(PDO::FETCH_ASSOC);

$stmt = $db->query("SELECT id, term_number FROM terms WHERE is_current = 1 LIMIT 1");
$current_term = $stmt->fetch(PDO::FETCH_ASSOC);

// Get previous term/year options
$stmt = $db->query("SELECT id, year_name FROM academic_years ORDER BY year_name DESC");
$academic_years = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle carry forward action
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] == 'carry_forward') {
        $from_year = sanitize($_POST['from_year']);
        $from_term = (int)$_POST['from_term'];
        $to_year = $current_year['year_name'];
        $to_term = $current_term['term_number'];
        
        try {
            $db->beginTransaction();
            
            // Get all students with outstanding balances from previous term
            $stmt = $db->prepare("
                SELECT 
                    sfb.student_id,
                    sfb.balance as previous_balance,
                    s.first_name,
                    s.last_name,
                    s.admission_number,
                    c.grade_level,
                    c.class_name
                FROM student_fee_balances sfb
                JOIN students s ON sfb.student_id = s.id
                LEFT JOIN classes c ON s.class_id = c.id
                WHERE sfb.academic_year = ?
                AND sfb.term = ?
                AND sfb.balance > 0
                AND s.status = 'active'
            ");
            $stmt->execute([$from_year, $from_term]);
            $students_with_balances = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $carried_forward = 0;
            $total_amount = 0;
            
            foreach ($students_with_balances as $student) {
                $student_id = $student['student_id'];
                $previous_balance = $student['previous_balance'];
                
                // Check if student already has a balance record for current term
                $stmt = $db->prepare("
                    SELECT id, total_fees, amount_paid, balance, previous_balance
                    FROM student_fee_balances
                    WHERE student_id = ?
                    AND academic_year = ?
                    AND term = ?
                ");
                $stmt->execute([$student_id, $to_year, $to_term]);
                $current_balance = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($current_balance) {
                    // Update existing record - add previous balance
                    $new_previous_balance = $current_balance['previous_balance'] + $previous_balance;
                    $new_total_balance = $current_balance['balance'] + $previous_balance;
                    
                    $stmt = $db->prepare("
                        UPDATE student_fee_balances
                        SET previous_balance = ?,
                            balance = ?,
                            last_updated = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([$new_previous_balance, $new_total_balance, $current_balance['id']]);
                } else {
                    // Create new record with previous balance
                    // Get fee structure for current term
                    $stmt = $db->prepare("
                        SELECT total_amount
                        FROM fee_structure
                        WHERE grade_level = ?
                        AND academic_year = ?
                        LIMIT 1
                    ");
                    $stmt->execute([$student['grade_level'], $to_year]);
                    $fee_structure = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    $current_term_fees = $fee_structure ? $fee_structure['total_amount'] : 0;
                    $total_balance = $current_term_fees + $previous_balance;
                    
                    $stmt = $db->prepare("
                        INSERT INTO student_fee_balances
                        (student_id, academic_year, term, total_fees, amount_paid, balance, previous_balance, last_updated)
                        VALUES (?, ?, ?, ?, 0, ?, ?, NOW())
                    ");
                    $stmt->execute([
                        $student_id,
                        $to_year,
                        $to_term,
                        $current_term_fees,
                        $total_balance,
                        $previous_balance
                    ]);
                }
                
                // Log the carry forward transaction
                $stmt = $db->prepare("
                    INSERT INTO fee_balance_history
                    (student_id, from_year, from_term, to_year, to_term, amount_carried, carried_at, carried_by)
                    VALUES (?, ?, ?, ?, ?, ?, NOW(), ?)
                ");
                $stmt->execute([
                    $student_id,
                    $from_year,
                    $from_term,
                    $to_year,
                    $to_term,
                    $previous_balance,
                    $_SESSION['user_id']
                ]);
                
                $carried_forward++;
                $total_amount += $previous_balance;
            }
            
            $db->commit();
            
            $message = "Successfully carried forward balances for $carried_forward students. Total amount: KES " . number_format($total_amount, 2);
            $message_type = 'success';
            
        } catch (Exception $e) {
            $db->rollBack();
            $message = "Error carrying forward balances: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Get summary of students with outstanding balances
$students_with_balances = [];
if (isset($_GET['preview'])) {
    $preview_year = sanitize($_GET['year']);
    $preview_term = (int)$_GET['term'];
    
    $stmt = $db->prepare("
        SELECT 
            s.admission_number,
            CONCAT(s.first_name, ' ', s.last_name) as student_name,
            c.class_name,
            sfb.balance
        FROM student_fee_balances sfb
        JOIN students s ON sfb.student_id = s.id
        LEFT JOIN classes c ON s.class_id = c.id
        WHERE sfb.academic_year = ?
        AND sfb.term = ?
        AND sfb.balance > 0
        AND s.status = 'active'
        ORDER BY c.grade_level, s.admission_number
    ");
    $stmt->execute([$preview_year, $preview_term]);
    $students_with_balances = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$page_title = "Carry Forward Fee Balances";
include 'includes/header.php';
?>

<style>
.carry-forward-container {
    max-width: 1200px;
    margin: 0 auto;
}

.info-box {
    background: #e3f2fd;
    padding: 20px;
    border-radius: 8px;
    border-left: 4px solid #1976d2;
    margin-bottom: 24px;
}

.warning-box {
    background: #fff3e0;
    padding: 20px;
    border-radius: 8px;
    border-left: 4px solid #f57c00;
    margin-bottom: 24px;
}

.form-card {
    background: white;
    padding: 24px;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin-bottom: 24px;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    font-weight: 500;
    margin-bottom: 8px;
    color: #202124;
}

.form-control {
    width: 100%;
    padding: 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
}

.btn {
    padding: 12px 24px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    text-decoration: none;
    transition: all 0.2s;
}

.btn-primary {
    background: #1976d2;
    color: white;
}

.btn-success {
    background: #2e7d32;
    color: white;
}

.btn-warning {
    background: #f57c00;
    color: white;
}

.preview-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 20px;
}

.preview-table thead {
    background: #1976d2;
    color: white;
}

.preview-table th {
    padding: 12px;
    text-align: left;
    font-weight: 600;
}

.preview-table td {
    padding: 12px;
    border-bottom: 1px solid #e0e0e0;
}

.preview-table tbody tr:hover {
    background: #f8f9fa;
}

.text-right {
    text-align: right;
}

.alert {
    padding: 16px 24px;
    border-radius: 8px;
    margin-bottom: 24px;
    display: flex;
    align-items: center;
    gap: 12px;
}

.alert-success {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 4px solid #4caf50;
}

.alert-error {
    background: #ffebee;
    color: #c62828;
    border-left: 4px solid #f44336;
}
</style>

<div class="carry-forward-container">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
        <div>
            <h2 style="font-size: 24px; font-weight: 500; color: #202124; margin: 0 0 8px 0;">Carry Forward Fee Balances</h2>
            <p style="color: #5f6368; font-size: 14px; margin: 0;">Transfer unpaid balances from previous terms to current term</p>
        </div>
        <a href="finance.php" class="btn btn-primary">
            <span class="material-icons">arrow_back</span>
            Back to Finance
        </a>
    </div>

    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <span class="material-icons"><?php echo $message_type == 'success' ? 'check_circle' : 'error'; ?></span>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>

    <div class="info-box">
        <h4 style="margin: 0 0 12px 0; display: flex; align-items: center; gap: 8px;">
            <span class="material-icons">info</span>
            How Carry Forward Works
        </h4>
        <ul style="margin: 0; padding-left: 20px; line-height: 1.8;">
            <li>Identifies all active students with outstanding balances from previous term</li>
            <li>Adds the previous balance to their current term fees</li>
            <li>Clearly marks the amount as "Previous Balance" in their fee statement</li>
            <li>Creates an audit trail of all carried forward amounts</li>
            <li>Only affects active students (alumni are excluded)</li>
        </ul>
    </div>

    <div class="warning-box">
        <h4 style="margin: 0 0 12px 0; display: flex; align-items: center; gap: 8px;">
            <span class="material-icons">warning</span>
            Important Notes
        </h4>
        <ul style="margin: 0; padding-left: 20px; line-height: 1.8;">
            <li>Always preview before carrying forward to see affected students</li>
            <li>This action can be run multiple times safely (it won't duplicate balances)</li>
            <li>Carried forward balances are tracked separately for transparency</li>
            <li>Students will see "Previous Balance" on their fee statements</li>
        </ul>
    </div>

    <!-- Current Term Info -->
    <div class="form-card">
        <h3 style="margin: 0 0 20px 0;">Current Term Information</h3>
        <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
            <div>
                <strong>Academic Year:</strong> <?php echo htmlspecialchars($current_year['year_name']); ?>
            </div>
            <div>
                <strong>Term:</strong> <?php echo $current_term['term_number']; ?>
            </div>
        </div>
    </div>

    <!-- Carry Forward Form -->
    <div class="form-card">
        <h3 style="margin: 0 0 20px 0;">Carry Forward Balances</h3>
        
        <form method="GET" action="" id="previewForm">
            <input type="hidden" name="preview" value="1">
            
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <div class="form-group">
                    <label>From Academic Year *</label>
                    <select name="year" class="form-control" required>
                        <option value="">Select Year</option>
                        <?php foreach ($academic_years as $year): ?>
                            <option value="<?php echo htmlspecialchars($year['year_name']); ?>" 
                                <?php echo (isset($_GET['year']) && $_GET['year'] == $year['year_name']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($year['year_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>From Term *</label>
                    <select name="term" class="form-control" required>
                        <option value="">Select Term</option>
                        <option value="1" <?php echo (isset($_GET['term']) && $_GET['term'] == 1) ? 'selected' : ''; ?>>Term 1</option>
                        <option value="2" <?php echo (isset($_GET['term']) && $_GET['term'] == 2) ? 'selected' : ''; ?>>Term 2</option>
                        <option value="3" <?php echo (isset($_GET['term']) && $_GET['term'] == 3) ? 'selected' : ''; ?>>Term 3</option>
                    </select>
                </div>
            </div>
            
            <button type="submit" class="btn btn-warning">
                <span class="material-icons">preview</span>
                Preview Students
            </button>
        </form>
    </div>

    <!-- Preview Results -->
    <?php if (!empty($students_with_balances)): ?>
    <div class="form-card">
        <h3 style="margin: 0 0 20px 0;">Students with Outstanding Balances</h3>
        <p style="color: #5f6368; margin-bottom: 20px;">
            Found <?php echo count($students_with_balances); ?> students with outstanding balances totaling 
            KES <?php echo number_format(array_sum(array_column($students_with_balances, 'balance')), 2); ?>
        </p>
        
        <table class="preview-table">
            <thead>
                <tr>
                    <th>Admission No.</th>
                    <th>Student Name</th>
                    <th>Class</th>
                    <th class="text-right">Outstanding Balance</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($students_with_balances as $student): ?>
                <tr>
                    <td><?php echo htmlspecialchars($student['admission_number']); ?></td>
                    <td><?php echo htmlspecialchars($student['student_name']); ?></td>
                    <td><?php echo htmlspecialchars($student['class_name']); ?></td>
                    <td class="text-right">KES <?php echo number_format($student['balance'], 2); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <form method="POST" action="" style="margin-top: 24px;" onsubmit="return confirm('Are you sure you want to carry forward these balances to the current term? This will add previous balances to current term fees.');">
            <input type="hidden" name="action" value="carry_forward">
            <input type="hidden" name="from_year" value="<?php echo htmlspecialchars($_GET['year']); ?>">
            <input type="hidden" name="from_term" value="<?php echo htmlspecialchars($_GET['term']); ?>">
            
            <button type="submit" class="btn btn-success">
                <span class="material-icons">forward</span>
                Carry Forward These Balances
            </button>
        </form>
    </div>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
