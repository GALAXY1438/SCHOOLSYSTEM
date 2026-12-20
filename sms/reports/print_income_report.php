<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$year = $_GET['year'] ?? date('Y');
$term = $_GET['term'] ?? null;

// Build query
$query = "SELECT * FROM school_income WHERE academic_year = ?";
$params = [$year];

if ($term) {
    $query .= " AND term = ?";
    $params[] = $term;
}

$query .= " ORDER BY income_date DESC";

$stmt = $db->prepare($query);
$stmt->execute($params);
$incomes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate totals
$total_income = array_sum(array_column($incomes, 'amount'));

// Calculate by source
$source_totals = [
    'School Fees' => 0,
    'Donations' => 0,
    'Grants' => 0,
    'Fundraising' => 0,
    'Rental' => 0,
    'Other' => 0
];

foreach ($incomes as $income) {
    $source = $income['source'];
    if (isset($source_totals[$source])) {
        $source_totals[$source] += $income['amount'];
    } else {
        $source_totals['Other'] += $income['amount'];
    }
}

// Get school info
$school_info = $db->query("SELECT * FROM school_settings LIMIT 1")->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Income Report - <?php echo $term ? "Term $term" : "All Terms"; ?> <?php echo $year; ?></title>
    <style>
        @media print {
            .no-print { display: none; }
            @page { margin: 1cm; }
        }

        body {
            font-family: Arial, sans-serif;
            margin: 20px;
            color: #333;
        }

        .header {
            text-align: center;
            margin-bottom: 30px;
            border-bottom: 3px solid #2e7d32;
            padding-bottom: 20px;
        }

        .header h1 {
            margin: 0;
            color: #2e7d32;
            font-size: 28px;
        }

        .header h2 {
            margin: 10px 0 0 0;
            color: #666;
            font-size: 18px;
            font-weight: normal;
        }

        .summary-cards {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }

        .summary-card {
            padding: 20px;
            border-radius: 8px;
            text-align: center;
            color: white;
        }

        .summary-card.total {
            background: linear-gradient(135deg, #2e7d32 0%, #43a047 100%);
        }

        .summary-card.count {
            background: linear-gradient(135deg, #1976d2 0%, #2196f3 100%);
        }

        .summary-card.avg {
            background: linear-gradient(135deg, #f57c00 0%, #ff9800 100%);
        }

        .summary-card h4 {
            margin: 0 0 10px 0;
            font-size: 14px;
            opacity: 0.9;
        }

        .summary-card .amount {
            font-size: 24px;
            font-weight: bold;
            margin: 0;
        }

        .source-summary {
            margin-bottom: 30px;
        }

        .source-summary h3 {
            color: #2e7d32;
            border-bottom: 2px solid #2e7d32;
            padding-bottom: 10px;
            margin-bottom: 15px;
        }

        .source-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
        }

        .source-item {
            padding: 15px;
            background: #f9f9f9;
            border-left: 4px solid #2e7d32;
            border-radius: 4px;
        }

        .source-item .name {
            font-size: 12px;
            color: #666;
            margin-bottom: 5px;
        }

        .source-item .amount {
            font-size: 16px;
            font-weight: bold;
            color: #2e7d32;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        table thead {
            background: #2e7d32;
            color: white;
        }

        table th {
            padding: 12px;
            text-align: left;
            font-weight: 600;
            font-size: 13px;
        }

        table td {
            padding: 10px 12px;
            border-bottom: 1px solid #e0e0e0;
            font-size: 12px;
        }

        table tbody tr:hover {
            background: #f5f5f5;
        }

        .amount-cell {
            font-weight: 600;
            color: #2e7d32;
        }

        .footer {
            margin-top: 40px;
            padding-top: 20px;
            border-top: 2px solid #e0e0e0;
            text-align: center;
            color: #666;
            font-size: 12px;
        }

        .print-btn {
            background: #1976d2;
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            margin-bottom: 20px;
        }

        .print-btn:hover {
            background: #1565c0;
        }
    </style>
</head>
<body>
    <div class="no-print">
        <button onclick="window.print()" class="print-btn">🖨️ Print Report</button>
    </div>

    <div class="header">
        <h1><?php echo htmlspecialchars($school_info['school_name'] ?? 'School'); ?></h1>
        <h2>Income Report - <?php echo $term ? "Term $term" : "All Terms"; ?> (<?php echo $year; ?>)</h2>
        <p style="margin: 5px 0 0 0; font-size: 13px; color: #666;">Generated on <?php echo date('d/m/Y H:i'); ?></p>
    </div>

    <div class="summary-cards">
        <div class="summary-card total">
            <h4>Total Income</h4>
            <p class="amount">KES <?php echo number_format($total_income, 2); ?></p>
        </div>
        <div class="summary-card count">
            <h4>Number of Records</h4>
            <p class="amount"><?php echo count($incomes); ?></p>
        </div>
        <div class="summary-card avg">
            <h4>Average Entry</h4>
            <p class="amount">KES <?php echo count($incomes) > 0 ? number_format($total_income / count($incomes), 2) : '0.00'; ?></p>
        </div>
    </div>

    <div class="source-summary">
        <h3>Income by Source</h3>
        <div class="source-grid">
            <?php foreach ($source_totals as $source => $amount): ?>
                <?php if ($amount > 0): ?>
                <div class="source-item">
                    <div class="name"><?php echo htmlspecialchars($source); ?></div>
                    <div class="amount">KES <?php echo number_format($amount, 2); ?></div>
                </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </div>

    <h3 style="color: #2e7d32; border-bottom: 2px solid #2e7d32; padding-bottom: 10px; margin-bottom: 15px;">Detailed Income List</h3>

    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>Source</th>
                <th>Description</th>
                <th>Reference</th>
                <th>Term</th>
                <th style="text-align: right;">Amount</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($incomes)): ?>
            <tr>
                <td colspan="6" style="text-align: center; padding: 40px; color: #999;">
                    No income records found for the selected period
                </td>
            </tr>
            <?php else: ?>
                <?php foreach ($incomes as $income): ?>
                <tr>
                    <td><?php echo date('d/m/Y', strtotime($income['income_date'])); ?></td>
                    <td><?php echo htmlspecialchars($income['source']); ?></td>
                    <td><?php echo htmlspecialchars($income['description'] ?? '-'); ?></td>
                    <td><?php echo htmlspecialchars($income['reference'] ?? '-'); ?></td>
                    <td>Term <?php echo htmlspecialchars($income['term']); ?></td>
                    <td class="amount-cell" style="text-align: right;">KES <?php echo number_format($income['amount'], 2); ?></td>
                </tr>
                <?php endforeach; ?>
                <tr style="background: #f5f5f5; font-weight: bold;">
                    <td colspan="5" style="text-align: right; padding: 15px;">TOTAL:</td>
                    <td class="amount-cell" style="text-align: right; padding: 15px; font-size: 14px;">KES <?php echo number_format($total_income, 2); ?></td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="footer">
        <p>This is a computer-generated report from <?php echo htmlspecialchars($school_info['school_name'] ?? 'School Management System'); ?></p>
        <p>Printed on <?php echo date('l, F j, Y \a\t g:i A'); ?></p>
    </div>
</body>
</html>
