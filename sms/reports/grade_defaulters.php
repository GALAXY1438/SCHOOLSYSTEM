<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../includes/functions.php';

requireLogin();

// Allow super_admin or custom role users with finance permissions
if ($_SESSION['role'] !== 'super_admin') {
    if ($_SESSION['role'] !== 'custom' || !userHasPermission('finance.view')) {
        header('Location: ../index');
        exit;
    }
}

$db = (new Database())->connect();

// Get filter parameters
$grade_filter = isset($_GET['grade']) ? $_GET['grade'] : '';
$min_balance = isset($_GET['min_balance']) ? (float)$_GET['min_balance'] : 0;

// Get current academic year and term
$current_year = getCurrentAcademicYear();
$current_term = getCurrentTerm();

// Build query to get students with outstanding balances
$query = "
    SELECT 
        s.id,
        s.admission_number,
        s.first_name,
        s.last_name,
        c.class_name,
        c.id as class_id,
        COALESCE(
            fs.tuition_fee + fs.boarding_fee + fs.transport_fee + fs.lunch_fee + 
            fs.activity_fee + fs.exam_fee + fs.library_fee + fs.other_fees, 0
        ) as expected_fee,
        COALESCE(SUM(fp.amount_paid), 0) as total_paid,
        COALESCE(SUM(fd.discount_value), 0) as total_discounts,
        (COALESCE(
            fs.tuition_fee + fs.boarding_fee + fs.transport_fee + fs.lunch_fee + 
            fs.activity_fee + fs.exam_fee + fs.library_fee + fs.other_fees, 0
        ) - COALESCE(SUM(fp.amount_paid), 0) - COALESCE(SUM(fd.discount_value), 0)) as balance
    FROM students s
    LEFT JOIN classes c ON s.class_id = c.id
    LEFT JOIN fee_structures fs ON c.id = fs.grade_id AND fs.academic_year = ? AND fs.term = ?
    LEFT JOIN fee_payments fp ON s.id = fp.student_id AND fp.academic_year = ? AND fp.term = ?
    LEFT JOIN fee_discounts fd ON s.id = fd.student_id AND fd.academic_year = ? AND fd.term = ? AND fd.is_active = 1
    WHERE s.status = 'active'
";

$params = [$current_year, $current_term, $current_year, $current_term, $current_year, $current_term];

if (!empty($grade_filter)) {
    $query .= " AND c.class_name = ?";
    $params[] = $grade_filter;
}

$query .= " GROUP BY s.id, s.admission_number, s.first_name, s.last_name, c.class_name, c.id, 
    fs.tuition_fee, fs.boarding_fee, fs.transport_fee, fs.lunch_fee, 
    fs.activity_fee, fs.exam_fee, fs.library_fee, fs.other_fees";
$query .= " HAVING (COALESCE(
    fs.tuition_fee + fs.boarding_fee + fs.transport_fee + fs.lunch_fee +
    fs.activity_fee + fs.exam_fee + fs.library_fee + fs.other_fees, 0
) - COALESCE(SUM(fp.amount_paid), 0) - COALESCE(SUM(fd.discount_value), 0)) > ?";
$params[] = $min_balance;
$query .= " ORDER BY balance DESC, c.class_name, s.first_name";

$stmt = $db->prepare($query);
$stmt->execute($params);
$defaulters = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate totals
$total_expected = 0;
$total_paid = 0;
$total_balance = 0;

foreach ($defaulters as $student) {
    $total_expected += $student['expected_fee'];
    $total_paid += $student['total_paid'];
    $total_balance += $student['balance'];
}

// Get all classes for filter
$stmt = $db->query("SELECT DISTINCT class_name FROM classes ORDER BY class_name");
$classes = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Get school settings
$stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
$school = $stmt->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Fee Defaulters Report</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: Arial, sans-serif;
            padding: 20px;
            background: white;
        }
        
        .header {
            text-align: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 3px solid #d32f2f;
        }
        
        .school-logo {
            width: 80px;
            height: 80px;
            margin: 0 auto 15px;
        }
        
        .school-name {
            font-size: 24px;
            font-weight: bold;
            color: #d32f2f;
            margin-bottom: 5px;
        }
        
        .report-title {
            font-size: 20px;
            color: #333;
            margin: 10px 0;
        }
        
        .report-info {
            font-size: 14px;
            color: #666;
            margin-top: 10px;
        }
        
        .filters {
            background: #ffebee;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            gap: 15px;
            align-items: center;
            flex-wrap: wrap;
        }
        
        .filter-group {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .filter-group label {
            font-weight: 500;
            font-size: 14px;
        }
        
        .filter-group select,
        .filter-group input {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
        }
        
        .btn {
            padding: 8px 16px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .btn-primary {
            background: #d32f2f;
            color: white;
        }
        
        .btn-secondary {
            background: #5f6368;
            color: white;
        }
        
        .summary-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .summary-card {
            background: linear-gradient(135deg, #d32f2f 0%, #c62828 100%);
            color: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        .summary-label {
            font-size: 13px;
            opacity: 0.9;
            margin-bottom: 8px;
        }
        
        .summary-value {
            font-size: 28px;
            font-weight: bold;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            background: white;
        }
        
        th {
            background: #d32f2f;
            color: white;
            padding: 12px;
            text-align: left;
            font-weight: 500;
            font-size: 14px;
        }
        
        td {
            padding: 12px;
            border-bottom: 1px solid #e0e0e0;
            font-size: 14px;
        }
        
        tr:hover {
            background: #ffebee;
        }
        
        .no-data {
            text-align: center;
            padding: 40px;
            color: #666;
            font-size: 16px;
            background: #e8f5e9;
            border-radius: 8px;
            margin-top: 20px;
        }
        
        .amount {
            font-weight: 600;
        }
        
        .balance {
            color: #d32f2f;
            font-weight: bold;
        }
        
        .paid {
            color: #2e7d32;
        }
        
        .expected {
            color: #1565c0;
        }
        
        @media print {
            .filters, .btn {
                display: none !important;
            }
            
            body {
                padding: 0;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <?php if (!empty($school['school_logo']) && file_exists(__DIR__ . '/../' . $school['school_logo'])): ?>
            <img src="../<?php echo htmlspecialchars($school['school_logo']); ?>" alt="School Logo" class="school-logo">
        <?php endif; ?>
        <div class="school-name"><?php echo htmlspecialchars($school['school_name'] ?? 'School Management System'); ?></div>
        <div class="report-title">Fee Defaulters Report</div>
        <div class="report-info">
            Students with Outstanding Balances | Generated on <?php echo date('F j, Y g:i A'); ?>
            <br>Academic Year: <?php echo $current_year; ?> | Term: <?php echo $current_term; ?>
        </div>
    </div>
    
    <div class="filters">
        <form method="GET" style="display: flex; gap: 15px; align-items: center; flex-wrap: wrap; width: 100%;">
            <div class="filter-group">
                <label>Class/Grade:</label>
                <select name="grade">
                    <option value="">All Classes</option>
                    <?php foreach ($classes as $class): ?>
                        <option value="<?php echo htmlspecialchars($class); ?>" <?php echo $grade_filter == $class ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($class); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="filter-group">
                <label>Min Balance:</label>
                <input type="number" name="min_balance" value="<?php echo $min_balance; ?>" min="0" step="0.01" placeholder="0.00">
            </div>
            
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="grade_defaulters" class="btn btn-secondary">Reset</a>
            <button type="button" onclick="window.print()" class="btn btn-secondary">Print</button>
        </form>
    </div>
    
    <div class="summary-cards">
        <div class="summary-card">
            <div class="summary-label">Total Defaulters</div>
            <div class="summary-value"><?php echo number_format(count($defaulters)); ?></div>
        </div>
        <div class="summary-card">
            <div class="summary-label">Total Expected</div>
            <div class="summary-value">KES <?php echo number_format($total_expected, 2); ?></div>
        </div>
        <div class="summary-card">
            <div class="summary-label">Total Paid</div>
            <div class="summary-value">KES <?php echo number_format($total_paid, 2); ?></div>
        </div>
        <div class="summary-card">
            <div class="summary-label">Total Outstanding</div>
            <div class="summary-value">KES <?php echo number_format($total_balance, 2); ?></div>
        </div>
    </div>
    
    <?php if (empty($defaulters)): ?>
        <div class="no-data">
            🎉 Great news! No fee defaulters found. All students have cleared their balances!
        </div>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Admission No.</th>
                    <th>Student Name</th>
                    <th>Class</th>
                    <th>Expected Fee</th>
                    <th>Amount Paid</th>
                    <th>Discounts</th>
                    <th>Outstanding Balance</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($defaulters as $index => $student): ?>
                    <tr>
                        <td><?php echo $index + 1; ?></td>
                        <td><?php echo htmlspecialchars($student['admission_number']); ?></td>
                        <td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td>
                        <td><?php echo htmlspecialchars($student['class_name']); ?></td>
                        <td class="amount expected">KES <?php echo number_format($student['expected_fee'], 2); ?></td>
                        <td class="amount paid">KES <?php echo number_format($student['total_paid'], 2); ?></td>
                        <td class="amount">KES <?php echo number_format($student['total_discounts'], 2); ?></td>
                        <td class="amount balance">KES <?php echo number_format($student['balance'], 2); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr style="background: #ffebee; font-weight: bold;">
                    <td colspan="4" style="text-align: right;">TOTALS:</td>
                    <td class="amount expected">KES <?php echo number_format($total_expected, 2); ?></td>
                    <td class="amount paid">KES <?php echo number_format($total_paid, 2); ?></td>
                    <td class="amount">KES <?php echo number_format(array_sum(array_column($defaulters, 'total_discounts')), 2); ?></td>
                    <td class="amount balance">KES <?php echo number_format($total_balance, 2); ?></td>
                </tr>
            </tfoot>
        </table>
    <?php endif; ?>
</body>
</html>
