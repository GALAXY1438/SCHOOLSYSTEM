<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

// Get filter parameters
$grade_filter = isset($_GET['grade']) ? sanitize($_GET['grade']) : 'all';
$class_filter = isset($_GET['class']) ? (int)$_GET['class'] : 0;
$stream_filter = isset($_GET['stream']) ? sanitize($_GET['stream']) : 'all';
$status_filter = isset($_GET['status']) ? sanitize($_GET['status']) : 'all';

// Get school settings
$stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
$school = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$school) {
    $school = [];
}

// Signatures uploaded on Settings -> School Signatures (used in the footer).
$principal_signature = '';
if (!empty($school['principal_signature']) && file_exists($school['principal_signature'])) {
    $principal_signature = $school['principal_signature'];
} elseif (!empty($school['school_signature']) && file_exists($school['school_signature'])) {
    $principal_signature = $school['school_signature'];
}
$school_signature = '';
if (!empty($school['school_signature']) && file_exists($school['school_signature'])) {
    $school_signature = $school['school_signature'];
}
$principal_name = trim((string)($school['principal_name'] ?? ''));
if ($principal_name === '') {
    $principal_name = 'Principal';
}

// Get current academic year and term (Settings is authoritative)
$current_year = ['year_name' => getCurrentAcademicYear()];
$current_term = ['term_number' => getCurrentTerm()];

// Build query based on filters
$query = "SELECT 
            s.id,
            s.admission_number,
            s.first_name,
            s.last_name,
            s.student_type,
            c.class_name,
            c.grade_level,
            c.stream_name,
            COALESCE(fs.total_amount, 0) as total_fees,
            COALESCE(SUM(fp.amount_paid), 0) as amount_paid,
            COALESCE(SUM(fd.discount_value), 0) as total_discount,
            (COALESCE(fs.total_amount, 0) - COALESCE(SUM(fp.amount_paid), 0) - COALESCE(SUM(fd.discount_value), 0)) as balance
          FROM students s
          LEFT JOIN classes c ON s.class_id = c.id
          LEFT JOIN fee_structures fs ON c.grade_level = (SELECT grade_name FROM cbc_grades WHERE id = fs.grade_id)
              AND s.student_type = fs.student_type
              AND fs.academic_year = ?
              AND fs.term = ?
          LEFT JOIN fee_payments fp ON s.id = fp.student_id
              AND fp.academic_year = ?
              AND fp.term = ?
          LEFT JOIN fee_discounts fd ON s.id = fd.student_id
              AND fd.academic_year = ?
              AND fd.term = ?
              AND fd.is_active = 1
          WHERE s.status = 'active'";

$params = [
    $current_year['year_name'], 
    $current_term['term_number'],
    $current_year['year_name'], 
    $current_term['term_number'],
    $current_year['year_name'], 
    $current_term['term_number']
];

// Optional filters (must be added to the WHERE clause, before GROUP BY / ORDER BY).
if ($grade_filter != 'all' && $grade_filter !== '') {
    $query .= " AND c.grade_level = ?";
    $params[] = $grade_filter;
}

if ($class_filter > 0) {
    $query .= " AND s.class_id = ?";
    $params[] = $class_filter;
}

if ($stream_filter != 'all' && $stream_filter !== '') {
    $query .= " AND c.stream_name = ?";
    $params[] = $stream_filter;
}

$query .= " GROUP BY s.id, s.admission_number, s.first_name, s.last_name, s.student_type,
                   c.class_name, c.grade_level, c.stream_name, fs.total_amount
          ORDER BY c.grade_level, c.stream_name, s.admission_number";

$stmt = $db->prepare($query);
$stmt->execute($params);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Status filter (depends on computed balance, so applied after fetching)
if (in_array($status_filter, ['paid', 'partial', 'unpaid'], true)) {
    $students = array_values(array_filter($students, function ($row) use ($status_filter) {
        $balance = (float)$row['balance'];
        $paid = (float)$row['amount_paid'];
        if ($balance <= 0) {
            $status = 'paid';
        } elseif ($paid > 0) {
            $status = 'partial';
        } else {
            $status = 'unpaid';
        }
        return $status === $status_filter;
    }));
}

// Calculate totals
$total_fees_sum = 0;
$total_paid_sum = 0;
$total_balance_sum = 0;

foreach ($students as $student) {
    $total_fees_sum += $student['total_fees'];
    $total_paid_sum += $student['amount_paid'];
    $total_balance_sum += $student['balance'];
}

// Get all grades for filter
$grades = $db->query("SELECT DISTINCT grade_level FROM classes ORDER BY grade_level")->fetchAll(PDO::FETCH_COLUMN);

// Get all classes for filter
$classes = $db->query("SELECT id, class_name, grade_level FROM classes ORDER BY grade_level, stream_name")->fetchAll(PDO::FETCH_ASSOC);

// Get all streams for filter
$streams = $db->query("SELECT DISTINCT stream_name FROM classes WHERE stream_name IS NOT NULL AND stream_name <> '' ORDER BY stream_name")->fetchAll(PDO::FETCH_COLUMN);

$page_title = "Fee Balances Report";
include 'includes/header.php';
?>

<style>
.signature-section {
    display: flex;
    justify-content: space-between;
    gap: 60px;
    margin-top: 60px;
    page-break-inside: avoid;
}

.signature-block {
    flex: 1;
    text-align: center;
}

.signature-img-wrap {
    height: 60px;
    display: flex;
    align-items: flex-end;
    justify-content: center;
}

.signature-img {
    max-height: 60px;
    max-width: 200px;
    object-fit: contain;
}

.signature-line {
    border-top: 1px solid #333;
    width: 80%;
    margin: 6px auto 8px;
}

.signature-name {
    font-size: 13px;
    font-weight: 600;
    color: #202124;
}

.signature-role {
    font-size: 11px;
    color: #5f6368;
}

@media print {
    .no-print,
    .sidebar,
    .sidebar-overlay,
    .top-bar,
    .app-header {
        display: none !important;
    }

    .app-container {
        display: block !important;
    }

    .main-content {
        margin: 0 !important;
        padding: 0 !important;
        width: 100% !important;
    }

    .content-area {
        padding: 0 !important;
        background: #fff !important;
    }

    body {
        margin: 0;
        padding: 0;
        background: #fff;
    }

    .print-container {
        width: 100%;
        max-width: none;
        padding: 0;
        box-shadow: none;
    }
}

.print-container {
    background: white;
    padding: 40px;
    max-width: 1200px;
    margin: 0 auto;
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

.report-info {
    display: flex;
    justify-content: space-between;
    margin-bottom: 20px;
    padding: 15px;
    background: #f8f9fa;
    border-radius: 4px;
}

.info-item {
    font-size: 14px;
}

.info-label {
    font-weight: 600;
    color: #5f6368;
}

.fee-table {
    width: 100%;
    border-collapse: collapse;
    margin: 20px 0;
    font-size: 13px;
}

.fee-table thead {
    background: #1976d2;
    color: white;
}

.fee-table th {
    padding: 12px 8px;
    text-align: left;
    font-weight: 600;
    border: 1px solid #e0e0e0;
}

.fee-table td {
    padding: 10px 8px;
    border: 1px solid #e0e0e0;
}

.fee-table tbody tr:nth-child(even) {
    background: #f8f9fa;
}

.fee-table tbody tr:hover {
    background: #e3f2fd;
}

.text-right {
    text-align: right;
}

.text-center {
    text-align: center;
}

.balance-positive {
    color: #d32f2f;
    font-weight: 600;
}

.balance-zero {
    color: #2e7d32;
    font-weight: 600;
}

.totals-row {
    background: #e3f2fd !important;
    font-weight: 700;
    font-size: 14px;
}

.filter-section {
    background: white;
    padding: 20px;
    border-radius: 8px;
    margin-bottom: 20px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.filter-row {
    display: flex;
    gap: 15px;
    align-items: end;
    flex-wrap: wrap;
}

.filter-group {
    flex: 1;
    min-width: 200px;
}

.filter-group label {
    display: block;
    font-weight: 500;
    margin-bottom: 8px;
    color: #202124;
    font-size: 14px;
}

.filter-group select {
    width: 100%;
    padding: 10px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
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

.btn-primary:hover {
    background: #1565c0;
}

.btn-success {
    background: #2e7d32;
    color: white;
}

.btn-success:hover {
    background: #1b5e20;
}

.summary-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 15px;
    margin-bottom: 20px;
}

.summary-card {
    background: white;
    padding: 20px;
    border-radius: 8px;
    border-left: 4px solid #1976d2;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.summary-card.total {
    border-left-color: #1976d2;
}

.summary-card.paid {
    border-left-color: #2e7d32;
}

.summary-card.balance {
    border-left-color: #d32f2f;
}

.summary-label {
    font-size: 12px;
    color: #5f6368;
    margin-bottom: 8px;
}

.summary-value {
    font-size: 24px;
    font-weight: 700;
    color: #202124;
}
</style>

<div class="no-print">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
        <div>
            <h2 style="font-size: 24px; font-weight: 500; color: #202124; margin: 0 0 8px 0;">Fee Balances Report</h2>
            <p style="color: #5f6368; font-size: 14px; margin: 0;">View and print student fee balances by grade, stream and status</p>
        </div>
        <div style="display: flex; gap: 12px;">
            <button onclick="window.print()" class="btn btn-success">
                <span class="mi mi-print"></span>
                Print Report
            </button>
            <a href="finance" class="btn btn-primary">
                <span class="mi mi-arrow_back"></span>
                Back to Finance
            </a>
        </div>
    </div>

    <!-- Filters -->
    <div class="filter-section">
        <form method="GET" action="">
            <div class="filter-row">
                <div class="filter-group">
                    <label>Filter by Grade</label>
                    <select name="grade" onchange="this.form.submit()">
                        <option value="all" <?php echo $grade_filter == 'all' ? 'selected' : ''; ?>>All Grades</option>
                        <?php foreach ($grades as $grade): ?>
                            <option value="<?php echo htmlspecialchars($grade); ?>" <?php echo $grade_filter == $grade ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($grade); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label>Filter by Class</label>
                    <select name="class" onchange="this.form.submit()">
                        <option value="0">All Classes</option>
                        <?php foreach ($classes as $class): ?>
                            <option value="<?php echo $class['id']; ?>" <?php echo $class_filter == $class['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($class['class_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-group">
                    <label>Filter by Stream</label>
                    <select name="stream" onchange="this.form.submit()">
                        <option value="all" <?php echo $stream_filter == 'all' ? 'selected' : ''; ?>>All Streams</option>
                        <?php foreach ($streams as $stream): ?>
                            <option value="<?php echo htmlspecialchars($stream); ?>" <?php echo $stream_filter == $stream ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($stream); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-group">
                    <label>Filter by Status</label>
                    <select name="status" onchange="this.form.submit()">
                        <option value="all" <?php echo $status_filter == 'all' ? 'selected' : ''; ?>>All Statuses</option>
                        <option value="paid" <?php echo $status_filter == 'paid' ? 'selected' : ''; ?>>Fully Paid</option>
                        <option value="partial" <?php echo $status_filter == 'partial' ? 'selected' : ''; ?>>Partial Payment</option>
                        <option value="unpaid" <?php echo $status_filter == 'unpaid' ? 'selected' : ''; ?>>Unpaid</option>
                    </select>
                </div>
                
                <button type="submit" class="btn btn-primary">
                    <span class="mi mi-filter_list"></span>
                    Apply Filter
                </button>
            </div>
        </form>
    </div>

    <!-- Summary Cards -->
    <div class="summary-cards">
        <div class="summary-card total">
            <div class="summary-label">Total Fees Expected</div>
            <div class="summary-value">KES <?php echo number_format($total_fees_sum, 2); ?></div>
        </div>
        
        <div class="summary-card paid">
            <div class="summary-label">Total Amount Paid</div>
            <div class="summary-value">KES <?php echo number_format($total_paid_sum, 2); ?></div>
        </div>
        
        <div class="summary-card balance">
            <div class="summary-label">Total Outstanding Balance</div>
            <div class="summary-value">KES <?php echo number_format($total_balance_sum, 2); ?></div>
        </div>
        
        <div class="summary-card">
            <div class="summary-label">Active Students</div>
            <div class="summary-value"><?php echo count($students); ?></div>
        </div>
    </div>
</div>

<!-- Printable Report -->
<div class="print-container">
    <!-- School Header -->
    <div class="school-header">
        <?php if (!empty($school['school_logo']) && file_exists($school['school_logo'])): ?>
            <img src="<?php echo htmlspecialchars($school['school_logo']); ?>" alt="School Logo" class="school-logo">
        <?php endif; ?>
        <div class="school-name"><?php echo htmlspecialchars($school['school_name'] ?? 'School Management System'); ?></div>
        <?php if (!empty($school['school_address'])): ?>
            <div class="school-details"><?php echo htmlspecialchars($school['school_address']); ?></div>
        <?php endif; ?>
        <?php if (!empty($school['school_phone'])): ?>
            <div class="school-details">Tel: <?php echo htmlspecialchars($school['school_phone']); ?></div>
        <?php endif; ?>
        <?php if (!empty($school['school_email'])): ?>
            <div class="school-details">Email: <?php echo htmlspecialchars($school['school_email']); ?></div>
        <?php endif; ?>
    </div>

    <div class="report-title">STUDENT FEE BALANCES REPORT</div>

    <!-- Report Info -->
    <div class="report-info">
        <div class="info-item">
            <span class="info-label">Academic Year:</span> <?php echo htmlspecialchars($current_year['year_name']); ?>
        </div>
        <div class="info-item">
            <span class="info-label">Term:</span> <?php echo $current_term['term_number']; ?>
        </div>
        <div class="info-item">
            <span class="info-label">Grade:</span> <?php echo $grade_filter == 'all' ? 'All Grades' : htmlspecialchars($grade_filter); ?>
        </div>
        <div class="info-item">
            <span class="info-label">Generated:</span> <?php echo date('d M Y, g:i A'); ?>
        </div>
    </div>

    <!-- Fee Balances Table -->
    <table class="fee-table">
        <thead>
            <tr>
                <th style="width: 5%;">#</th>
                <th style="width: 12%;">Adm. No.</th>
                <th style="width: 20%;">Student Name</th>
                <th style="width: 15%;">Class</th>
                <th style="width: 10%;">Type</th>
                <th style="width: 13%;" class="text-right">Total Fees</th>
                <th style="width: 13%;" class="text-right">Amount Paid</th>
                <th style="width: 12%;" class="text-right">Balance</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($students)): ?>
                <tr>
                    <td colspan="8" class="text-center" style="padding: 40px;">
                        No active students found for the selected filters.
                    </td>
                </tr>
            <?php else: ?>
                <?php 
                $counter = 1;
                $current_grade = '';
                foreach ($students as $student): 
                    // Add grade separator
                    if ($current_grade != $student['grade_level']):
                        $current_grade = $student['grade_level'];
                ?>
                    <tr style="background: #e3f2fd;">
                        <td colspan="8" style="font-weight: 700; padding: 12px 8px;">
                            <?php echo htmlspecialchars($current_grade); ?>
                        </td>
                    </tr>
                <?php endif; ?>
                
                <tr>
                    <td class="text-center"><?php echo $counter++; ?></td>
                    <td><?php echo htmlspecialchars($student['admission_number']); ?></td>
                    <td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td>
                    <td><?php echo htmlspecialchars($student['class_name']); ?></td>
                    <td><?php echo htmlspecialchars($student['student_type']); ?></td>
                    <td class="text-right"><?php echo number_format($student['total_fees'], 2); ?></td>
                    <td class="text-right"><?php echo number_format($student['amount_paid'], 2); ?></td>
                    <td class="text-right <?php echo $student['balance'] > 0 ? 'balance-positive' : 'balance-zero'; ?>">
                        <?php echo number_format($student['balance'], 2); ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                
                <!-- Totals Row -->
                <tr class="totals-row">
                    <td colspan="5" class="text-right">GRAND TOTAL:</td>
                    <td class="text-right">KES <?php echo number_format($total_fees_sum, 2); ?></td>
                    <td class="text-right">KES <?php echo number_format($total_paid_sum, 2); ?></td>
                    <td class="text-right">KES <?php echo number_format($total_balance_sum, 2); ?></td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div style="margin-top: 40px; padding-top: 20px; border-top: 1px solid #e0e0e0;">
        <p style="font-size: 12px; color: #5f6368; margin: 0;">
            <strong>Note:</strong> This report shows only active students. Alumni (graduated students) are excluded from this report.
        </p>
        <p style="font-size: 12px; color: #5f6368; margin: 8px 0 0 0;">
            Generated by <?php echo htmlspecialchars($_SESSION['full_name']); ?> on <?php echo date('l, F j, Y \a\t g:i A'); ?>
        </p>
    </div>

    <!-- Signatures -->
    <div class="signature-section">
        <div class="signature-block">
            <div class="signature-img-wrap">
                <?php if (!empty($school_signature)): ?>
                    <img src="<?php echo htmlspecialchars($school_signature); ?>" alt="Finance Signature" class="signature-img">
                <?php endif; ?>
            </div>
            <div class="signature-line"></div>
            <div class="signature-name">School Finance Office</div>
            <div class="signature-role">Prepared By</div>
        </div>
        <div class="signature-block">
            <div class="signature-img-wrap">
                <?php if (!empty($principal_signature)): ?>
                    <img src="<?php echo htmlspecialchars($principal_signature); ?>" alt="Principal Signature" class="signature-img">
                <?php endif; ?>
            </div>
            <div class="signature-line"></div>
            <div class="signature-name"><?php echo htmlspecialchars($principal_name); ?></div>
            <div class="signature-role">Principal / School Administrator</div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
