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
$term_filter = isset($_GET['term']) ? (int)$_GET['term'] : 0;
$year_filter = isset($_GET['year']) ? (int)$_GET['year'] : date('Y');
$payment_method = isset($_GET['method']) ? $_GET['method'] : '';
$grade_filter = isset($_GET['grade']) ? $_GET['grade'] : '';
$student_filter = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;

// Build query
$query = "
    SELECT 
        fp.*,
        s.first_name,
        s.last_name,
        s.admission_number,
        c.class_name,
        c.grade_level
    FROM fee_payments fp
    JOIN students s ON fp.student_id = s.id
    LEFT JOIN classes c ON s.class_id = c.id
    WHERE 1=1
";

$params = [];

if ($term_filter > 0) {
    $query .= " AND fp.term = ?";
    $params[] = $term_filter;
}

if ($year_filter > 0) {
    $query .= " AND fp.academic_year = ?";
    $params[] = $year_filter;
}

if (!empty($payment_method)) {
    $query .= " AND fp.payment_method = ?";
    $params[] = $payment_method;
}

if ($grade_filter !== '') {
    $query .= " AND c.grade_level = ?";
    $params[] = $grade_filter;
}

if ($student_filter > 0) {
    $query .= " AND fp.student_id = ?";
    $params[] = $student_filter;
}

$query .= " ORDER BY fp.payment_date DESC, fp.id DESC";

$stmt = $db->prepare($query);
$stmt->execute($params);
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate totals
$total_amount = 0;
foreach ($payments as $payment) {
    $total_amount += $payment['amount_paid'];
}

// Get school settings
$stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
$school = $stmt->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Payment History Report</title>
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
            border-bottom: 3px solid #1976d2;
        }
        
        .school-logo {
            width: 80px;
            height: 80px;
            margin: 0 auto 15px;
        }
        
        .school-name {
            font-size: 24px;
            font-weight: bold;
            color: #1976d2;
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
            background: #f5f5f5;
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
        
        .filter-group select {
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
            background: #1976d2;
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
            background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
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
            background: #1976d2;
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
            background: #f5f5f5;
        }
        
        .no-data {
            text-align: center;
            padding: 40px;
            color: #666;
            font-size: 16px;
        }
        
        .amount {
            font-weight: 600;
            color: #1976d2;
        }
        
        .payment-method {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .method-cash {
            background: #e8f5e9;
            color: #2e7d32;
        }
        
        .method-mpesa {
            background: #e3f2fd;
            color: #1565c0;
        }
        
        .method-bank {
            background: #f3e5f5;
            color: #7b1fa2;
        }
        
        .method-cheque {
            background: #fff3e0;
            color: #e65100;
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
        <div class="report-title">Payment History Report</div>
        <div class="report-info">
            Generated on <?php echo date('F j, Y g:i A'); ?>
            <?php if ($term_filter > 0): ?>
                | Term <?php echo $term_filter; ?>
            <?php endif; ?>
            <?php if ($year_filter > 0): ?>
                | Year <?php echo $year_filter; ?>
            <?php endif; ?>
            <?php if ($grade_filter !== ''): ?>
                | Grade: <?php echo htmlspecialchars($grade_filter); ?>
            <?php endif; ?>
            <?php if ($student_filter > 0): ?>
                | Student ID: <?php echo (int)$student_filter; ?>
            <?php endif; ?>
        </div>
    </div>
    
    <div class="filters">
        <form method="GET" style="display: flex; gap: 15px; align-items: center; flex-wrap: wrap; width: 100%;">
            <?php if ($grade_filter !== ''): ?>
                <input type="hidden" name="grade" value="<?php echo htmlspecialchars($grade_filter); ?>">
            <?php endif; ?>
            <?php if ($student_filter > 0): ?>
                <input type="hidden" name="student_id" value="<?php echo (int)$student_filter; ?>">
            <?php endif; ?>
            <div class="filter-group">
                <label>Term:</label>
                <select name="term">
                    <option value="0">All Terms</option>
                    <option value="1" <?php echo $term_filter == 1 ? 'selected' : ''; ?>>Term 1</option>
                    <option value="2" <?php echo $term_filter == 2 ? 'selected' : ''; ?>>Term 2</option>
                    <option value="3" <?php echo $term_filter == 3 ? 'selected' : ''; ?>>Term 3</option>
                </select>
            </div>
            
            <div class="filter-group">
                <label>Year:</label>
                <select name="year">
                    <?php for ($y = date('Y'); $y >= date('Y') - 5; $y--): ?>
                        <option value="<?php echo $y; ?>" <?php echo $year_filter == $y ? 'selected' : ''; ?>><?php echo $y; ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            
            <div class="filter-group">
                <label>Payment Method:</label>
                <select name="method">
                    <option value="">All Methods</option>
                    <option value="Cash" <?php echo $payment_method == 'Cash' ? 'selected' : ''; ?>>Cash</option>
                    <option value="M-Pesa" <?php echo $payment_method == 'M-Pesa' ? 'selected' : ''; ?>>M-Pesa</option>
                    <option value="Bank Transfer" <?php echo $payment_method == 'Bank Transfer' ? 'selected' : ''; ?>>Bank Transfer</option>
                    <option value="Cheque" <?php echo $payment_method == 'Cheque' ? 'selected' : ''; ?>>Cheque</option>
                </select>
            </div>
            
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="payment_history" class="btn btn-secondary">Reset</a>
            <button type="button" onclick="window.print()" class="btn btn-secondary">Print</button>
        </form>
    </div>
    
    <div class="summary-cards">
        <div class="summary-card">
            <div class="summary-label">Total Payments</div>
            <div class="summary-value"><?php echo number_format(count($payments)); ?></div>
        </div>
        <div class="summary-card">
            <div class="summary-label">Total Amount</div>
            <div class="summary-value">KES <?php echo number_format($total_amount, 2); ?></div>
        </div>
    </div>
    
    <?php if (empty($payments)): ?>
        <div class="no-data">
            No payment records found for the selected filters.
        </div>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Date</th>
                    <th>Admission No.</th>
                    <th>Student Name</th>
                    <th>Class</th>
                    <th>Amount</th>
                    <th>Method</th>
                    <th>Reference</th>
                    <th>Term/Year</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($payments as $index => $payment): ?>
                    <tr>
                        <td><?php echo $index + 1; ?></td>
                        <td><?php echo date('d/m/Y', strtotime($payment['payment_date'])); ?></td>
                        <td><?php echo htmlspecialchars($payment['admission_number']); ?></td>
                        <td><?php echo htmlspecialchars($payment['first_name'] . ' ' . $payment['last_name']); ?></td>
                        <td><?php echo htmlspecialchars($payment['class_name']); ?></td>
                        <td class="amount">KES <?php echo number_format($payment['amount_paid'], 2); ?></td>
                        <td>
                            <span class="payment-method method-<?php echo strtolower(str_replace([' ', '-'], '', $payment['payment_method'])); ?>">
                                <?php echo htmlspecialchars($payment['payment_method']); ?>
                            </span>
                        </td>
                        <td><?php echo htmlspecialchars($payment['transaction_reference'] ?? $payment['transaction_ref'] ?? 'N/A'); ?></td>
                        <td>T<?php echo $payment['term']; ?>/<?php echo $payment['academic_year']; ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr style="background: #f5f5f5; font-weight: bold;">
                    <td colspan="5" style="text-align: right;">TOTAL:</td>
                    <td class="amount">KES <?php echo number_format($total_amount, 2); ?></td>
                    <td colspan="3"></td>
                </tr>
            </tfoot>
        </table>
    <?php endif; ?>
</body>
</html>
