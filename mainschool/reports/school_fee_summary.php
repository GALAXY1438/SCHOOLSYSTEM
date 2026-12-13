<?php
require_once '../config/database.php';
require_once '../config/session.php';
require_once '../includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

// Get school settings
$stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
$school = $stmt->fetch(PDO::FETCH_ASSOC);

// Get current academic year and term
$stmt = $db->query("SELECT year_name FROM academic_years WHERE is_current = 1 LIMIT 1");
$current_year = $stmt->fetch(PDO::FETCH_ASSOC);

$stmt = $db->query("SELECT term_number FROM terms WHERE is_current = 1 LIMIT 1");
$current_term = $stmt->fetch(PDO::FETCH_ASSOC);

// Get summary statistics
$stmt = $db->prepare("
    SELECT 
        COUNT(DISTINCT s.id) as total_students,
        SUM(COALESCE(sfb.total_fees, 0)) as total_expected,
        SUM(COALESCE(sfb.amount_paid, 0)) as total_collected,
        SUM(COALESCE(sfb.balance, 0)) as total_outstanding
    FROM students s
    LEFT JOIN student_fee_balances sfb ON s.id = sfb.student_id 
        AND sfb.academic_year = ? 
        AND sfb.term = ?
    WHERE s.status = 'active'
");
$stmt->execute([$current_year['year_name'], $current_term['term_number']]);
$summary = $stmt->fetch(PDO::FETCH_ASSOC);

// Get breakdown by grade
$stmt = $db->prepare("
    SELECT 
        c.grade_level,
        COUNT(DISTINCT s.id) as student_count,
        SUM(COALESCE(sfb.total_fees, 0)) as expected,
        SUM(COALESCE(sfb.amount_paid, 0)) as collected,
        SUM(COALESCE(sfb.balance, 0)) as outstanding
    FROM students s
    LEFT JOIN classes c ON s.class_id = c.id
    LEFT JOIN student_fee_balances sfb ON s.id = sfb.student_id 
        AND sfb.academic_year = ? 
        AND sfb.term = ?
    WHERE s.status = 'active'
    GROUP BY c.grade_level
    ORDER BY c.grade_level
");
$stmt->execute([$current_year['year_name'], $current_term['term_number']]);
$grade_breakdown = $stmt->fetchAll(PDO::FETCH_ASSOC);

$collection_rate = $summary['total_expected'] > 0 ? ($summary['total_collected'] / $summary['total_expected']) * 100 : 0;
?>

<!DOCTYPE html>
<html>
<head>
    <title>School Fee Summary Report</title>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Roboto', sans-serif;
            padding: 40px;
            background: #f5f5f5;
        }
        
        .container {
            max-width: 1000px;
            margin: 0 auto;
            background: white;
            padding: 40px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .school-header {
            text-align: center;
            margin-bottom: 30px;
            border-bottom: 3px solid #1976d2;
            padding-bottom: 20px;
        }
        
        .school-logo {
            width: 80px;
            height: 80px;
            margin-bottom: 10px;
        }
        
        .school-name {
            font-size: 24px;
            font-weight: 700;
            color: #1976d2;
            margin: 10px 0 5px 0;
        }
        
        .school-details {
            font-size: 14px;
            color: #5f6368;
            margin: 5px 0;
        }
        
        .report-title {
            font-size: 20px;
            font-weight: 600;
            text-align: center;
            margin: 20px 0;
            color: #202124;
        }
        
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            margin: 30px 0;
        }
        
        .summary-card {
            padding: 20px;
            border-radius: 8px;
            border-left: 4px solid #1976d2;
            background: #f8f9fa;
        }
        
        .summary-card.collected {
            border-left-color: #2e7d32;
        }
        
        .summary-card.outstanding {
            border-left-color: #d32f2f;
        }
        
        .summary-card.rate {
            border-left-color: #f57c00;
        }
        
        .summary-label {
            font-size: 14px;
            color: #5f6368;
            margin-bottom: 8px;
        }
        
        .summary-value {
            font-size: 28px;
            font-weight: 700;
            color: #202124;
        }
        
        .breakdown-table {
            width: 100%;
            border-collapse: collapse;
            margin: 30px 0;
        }
        
        .breakdown-table thead {
            background: #1976d2;
            color: white;
        }
        
        .breakdown-table th {
            padding: 12px;
            text-align: left;
            font-weight: 600;
        }
        
        .breakdown-table td {
            padding: 12px;
            border-bottom: 1px solid #e0e0e0;
        }
        
        .breakdown-table tbody tr:hover {
            background: #f8f9fa;
        }
        
        .text-right {
            text-align: right;
        }
        
        .no-print {
            margin-bottom: 20px;
        }
        
        @media print {
            body {
                padding: 0;
                background: white;
            }
            
            .no-print {
                display: none;
            }
        }
        
        .btn {
            padding: 10px 20px;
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
    </style>
</head>
<body>
    <div class="no-print" style="text-align: center;">
        <button onclick="window.print()" class="btn btn-success">
            <span class="material-icons">print</span>
            Print Report
        </button>
        <button onclick="window.close()" class="btn btn-primary">
            <span class="material-icons">close</span>
            Close
        </button>
    </div>

    <div class="container">
        <!-- School Header -->
        <div class="school-header">
            <?php if (!empty($school['school_logo']) && file_exists('../' . $school['school_logo'])): ?>
                <img src="../<?php echo htmlspecialchars($school['school_logo']); ?>" alt="School Logo" class="school-logo">
            <?php endif; ?>
            <div class="school-name"><?php echo htmlspecialchars($school['school_name'] ?? 'School Management System'); ?></div>
            <?php if (!empty($school['school_address'])): ?>
                <div class="school-details"><?php echo htmlspecialchars($school['school_address']); ?></div>
            <?php endif; ?>
        </div>

        <div class="report-title">FEE COLLECTION SUMMARY REPORT</div>
        
        <div style="text-align: center; margin-bottom: 30px; color: #5f6368;">
            <div>Academic Year: <?php echo htmlspecialchars($current_year['year_name']); ?> | Term: <?php echo $current_term['term_number']; ?></div>
            <div>Generated: <?php echo date('d M Y, g:i A'); ?></div>
        </div>

        <!-- Summary Cards -->
        <div class="summary-grid">
            <div class="summary-card">
                <div class="summary-label">Total Expected</div>
                <div class="summary-value">KES <?php echo number_format($summary['total_expected'], 2); ?></div>
                <div style="font-size: 12px; color: #5f6368; margin-top: 8px;">
                    <?php echo number_format($summary['total_students']); ?> Active Students
                </div>
            </div>
            
            <div class="summary-card collected">
                <div class="summary-label">Total Collected</div>
                <div class="summary-value">KES <?php echo number_format($summary['total_collected'], 2); ?></div>
            </div>
            
            <div class="summary-card outstanding">
                <div class="summary-label">Outstanding Balance</div>
                <div class="summary-value">KES <?php echo number_format($summary['total_outstanding'], 2); ?></div>
            </div>
            
            <div class="summary-card rate">
                <div class="summary-label">Collection Rate</div>
                <div class="summary-value"><?php echo number_format($collection_rate, 1); ?>%</div>
            </div>
        </div>

        <!-- Grade Breakdown -->
        <h3 style="margin: 30px 0 15px 0;">Breakdown by Grade</h3>
        <table class="breakdown-table">
            <thead>
                <tr>
                    <th>Grade</th>
                    <th class="text-right">Students</th>
                    <th class="text-right">Expected</th>
                    <th class="text-right">Collected</th>
                    <th class="text-right">Outstanding</th>
                    <th class="text-right">Rate</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($grade_breakdown as $grade): 
                    $grade_rate = $grade['expected'] > 0 ? ($grade['collected'] / $grade['expected']) * 100 : 0;
                ?>
                <tr>
                    <td><?php echo htmlspecialchars($grade['grade_level']); ?></td>
                    <td class="text-right"><?php echo number_format($grade['student_count']); ?></td>
                    <td class="text-right">KES <?php echo number_format($grade['expected'], 2); ?></td>
                    <td class="text-right">KES <?php echo number_format($grade['collected'], 2); ?></td>
                    <td class="text-right">KES <?php echo number_format($grade['outstanding'], 2); ?></td>
                    <td class="text-right"><?php echo number_format($grade_rate, 1); ?>%</td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div style="margin-top: 40px; padding-top: 20px; border-top: 1px solid #e0e0e0; font-size: 12px; color: #5f6368;">
            <p>Generated by <?php echo htmlspecialchars($_SESSION['full_name']); ?> on <?php echo date('l, F j, Y \a\t g:i A'); ?></p>
        </div>
    </div>
</body>
</html>
