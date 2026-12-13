<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();
$fee_id = $_GET['id'] ?? '';

if (empty($fee_id)) {
    die("Fee structure ID is required");
}

$stmt = $db->prepare("
    SELECT fs.*, g.grade_name 
    FROM fee_structures fs
    JOIN cbc_grades g ON fs.grade_id = g.id
    WHERE fs.id = ?
");
$stmt->execute([$fee_id]);
$fee = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$fee) {
    die("Fee structure not found");
}

$page_title = "View Fee Structure";
include 'includes/header.php';
?>

<style>
.view-container {
    max-width: 900px;
    margin: 40px auto;
    padding: 24px;
}

.fee-card {
    background: white;
    border-radius: 8px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    padding: 32px;
}

.fee-header {
    border-bottom: 3px solid #1976d2;
    padding-bottom: 16px;
    margin-bottom: 24px;
}

.fee-header h2 {
    color: #1976d2;
    margin: 0 0 8px 0;
}

.fee-info {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
    margin-bottom: 32px;
}

.info-item {
    padding: 12px;
    background: #f8f9fa;
    border-radius: 4px;
}

.info-label {
    font-size: 12px;
    color: #5f6368;
    font-weight: 500;
    text-transform: uppercase;
    margin-bottom: 4px;
}

.info-value {
    font-size: 16px;
    color: #202124;
    font-weight: 600;
}

.fee-breakdown {
    margin-top: 24px;
}

.fee-breakdown h3 {
    margin-bottom: 16px;
    color: #202124;
}

.fee-table {
    width: 100%;
    border-collapse: collapse;
}

.fee-table th,
.fee-table td {
    padding: 12px;
    text-align: left;
    border-bottom: 1px solid #e0e0e0;
}

.fee-table th {
    background: #f8f9fa;
    font-weight: 600;
    color: #5f6368;
}

.fee-table tr:last-child td {
    border-bottom: none;
}

.total-row {
    background: #e3f2fd;
    font-weight: 700;
    font-size: 18px;
}

.total-row td {
    color: #1976d2;
}

.btn {
    padding: 10px 20px;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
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

.btn-secondary {
    background: #5f6368;
    color: white;
}

.btn-secondary:hover {
    background: #3c4043;
}
</style>

<div class="view-container">
    <div class="fee-card">
        <div class="fee-header">
            <h2>Fee Structure Details</h2>
            <p style="color: #5f6368; margin: 0;">Complete breakdown of fee components</p>
        </div>
        
        <div class="fee-info">
            <div class="info-item">
                <div class="info-label">Grade</div>
                <div class="info-value"><?php echo htmlspecialchars($fee['grade_name']); ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">Student Type</div>
                <div class="info-value"><?php echo htmlspecialchars($fee['student_type']); ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">Academic Year</div>
                <div class="info-value"><?php echo htmlspecialchars($fee['academic_year']); ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">Term</div>
                <div class="info-value">Term <?php echo $fee['term']; ?></div>
            </div>
        </div>
        
        <div class="fee-breakdown">
            <h3>Fee Breakdown</h3>
            <table class="fee-table">
                <thead>
                    <tr>
                        <th>Fee Component</th>
                        <th style="text-align: right;">Amount (KES)</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Tuition Fee</td>
                        <td style="text-align: right;"><?php echo number_format($fee['tuition_fee'], 2); ?></td>
                    </tr>
                    <tr>
                        <td>Boarding Fee</td>
                        <td style="text-align: right;"><?php echo number_format($fee['boarding_fee'], 2); ?></td>
                    </tr>
                    <tr>
                        <td>Transport Fee</td>
                        <td style="text-align: right;"><?php echo number_format($fee['transport_fee'], 2); ?></td>
                    </tr>
                    <tr>
                        <td>Lunch Fee</td>
                        <td style="text-align: right;"><?php echo number_format($fee['lunch_fee'], 2); ?></td>
                    </tr>
                    <tr>
                        <td>Activity Fee</td>
                        <td style="text-align: right;"><?php echo number_format($fee['activity_fee'], 2); ?></td>
                    </tr>
                    <tr>
                        <td>Exam Fee</td>
                        <td style="text-align: right;"><?php echo number_format($fee['exam_fee'], 2); ?></td>
                    </tr>
                    <tr>
                        <td>Library Fee</td>
                        <td style="text-align: right;"><?php echo number_format($fee['library_fee'], 2); ?></td>
                    </tr>
                    <tr>
                        <td>Other Fees</td>
                        <td style="text-align: right;"><?php echo number_format($fee['other_fees'], 2); ?></td>
                    </tr>
                    <tr class="total-row">
                        <td>TOTAL AMOUNT</td>
                        <td style="text-align: right;">KES <?php echo number_format($fee['total_amount'], 2); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
        
        <div style="margin-top: 32px; display: flex; gap: 12px;">
            <a href="print_fee_structure.php?id=<?php echo $fee['id']; ?>" target="_blank" class="btn btn-primary">
                <span class="material-icons">print</span>
                Print
            </a>
            <a href="finance.php?tab=configuration" class="btn btn-secondary">
                <span class="material-icons">arrow_back</span>
                Back to Finance
            </a>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
