<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$structure_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($structure_id <= 0) {
    die('Invalid fee structure ID');
}

// Fetch fee structure
$stmt = $db->prepare("
    SELECT fs.*, g.grade_name 
    FROM fee_structures fs
    LEFT JOIN cbc_grades g ON fs.grade_id = g.id
    WHERE fs.id = ?
");
$stmt->execute([$structure_id]);
$structure = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$structure) {
    die('Fee structure not found');
}

// Get school settings
$school_settings = $db->query("SELECT * FROM school_settings LIMIT 1")->fetch(PDO::FETCH_ASSOC);
if (!$school_settings) {
    $school_settings = [];
}

// Signatures uploaded on Settings -> School Signatures. Prefer the principal's
// signature for the approval block, falling back to the general school signature.
$principal_signature = '';
if (!empty($school_settings['principal_signature']) && file_exists($school_settings['principal_signature'])) {
    $principal_signature = $school_settings['principal_signature'];
} elseif (!empty($school_settings['school_signature']) && file_exists($school_settings['school_signature'])) {
    $principal_signature = $school_settings['school_signature'];
}

$school_signature = '';
if (!empty($school_settings['school_signature']) && file_exists($school_settings['school_signature'])) {
    $school_signature = $school_settings['school_signature'];
}

$principal_name = trim((string)($school_settings['principal_name'] ?? ''));
if ($principal_name === '') {
    $principal_name = 'Principal';
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Fee Structure - <?php echo htmlspecialchars($structure['grade_name']); ?></title>
    <link href="assets/css/icons.css?v=3" rel="stylesheet">
    <style>
        @media print {
            .no-print { display: none; }
            @page { margin: 15mm; }
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Roboto', Arial, sans-serif;
            margin: 0;
            padding: 20px;
            color: #202124;
            background: white;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        
        .document-container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            padding: 30px;
        }
        
        .header {
            display: flex;
            align-items: center;
            gap: 20px;
            padding-bottom: 20px;
            border-bottom: 2px solid #333;
            margin-bottom: 30px;
        }
        
        .logo-section {
            flex-shrink: 0;
        }
        
        .school-logo {
            width: 80px;
            height: 80px;
            object-fit: contain;
        }
        
        .logo-placeholder {
            width: 80px;
            height: 80px;
            background: #f5f5f5;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .logo-placeholder .mi {
            font-size: 48px;
            color: #9e9e9e;
        }
        
        .school-info {
            flex: 1;
            text-align: center;
        }
        
        .school-name {
            font-size: 22px;
            font-weight: 700;
            color: #202124;
            margin-bottom: 8px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .school-motto {
            font-size: 12px;
            color: #5f6368;
            font-style: italic;
            margin-bottom: 8px;
        }
        
        .school-contact {
            font-size: 11px;
            color: #5f6368;
            line-height: 1.6;
        }
        
        .document-title {
            font-size: 18px;
            font-weight: 600;
            text-align: center;
            margin: 25px 0;
            color: #202124;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        .info-section {
            background: #fafafa;
            padding: 20px;
            border-radius: 4px;
            margin-bottom: 25px;
            border: 1px solid #e0e0e0;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
        }
        
        .info-item {
            display: flex;
            gap: 8px;
        }
        
        .info-label {
            font-weight: 500;
            color: #5f6368;
            font-size: 13px;
        }
        
        .info-value {
            color: #202124;
            font-size: 13px;
            font-weight: 500;
        }
        
        .fee-table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
            border: 1px solid #e0e0e0;
        }
        
        .fee-table th {
            background: #f5f5f5;
            color: #202124;
            padding: 14px;
            text-align: left;
            font-weight: 600;
            font-size: 13px;
            border-bottom: 2px solid #333;
        }
        
        .fee-table td {
            padding: 12px 14px;
            border-bottom: 1px solid #e0e0e0;
            font-size: 13px;
        }
        
        .fee-table tbody tr:hover {
            background: #fafafa;
        }
        
        .amount {
            text-align: right;
            font-weight: 500;
            font-family: 'Courier New', monospace;
        }
        
        .total-row {
            background: #f5f5f5;
            font-weight: 700;
            font-size: 15px;
            border-top: 2px solid #333;
        }
        
        .total-row td {
            padding: 16px 14px;
            color: #202124;
        }
        
        .footer {
            margin-top: 50px;
            padding-top: 20px;
            border-top: 1px solid #e0e0e0;
            text-align: center;
            color: #5f6368;
            font-size: 11px;
        }

        .signature-section {
            display: flex;
            justify-content: space-between;
            gap: 40px;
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
        
        .print-btn {
            background: #202124;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
            margin: 0 5px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        
        .print-btn:hover {
            background: #000;
        }
        
        .close-btn {
            background: #5f6368;
        }
        
        .close-btn:hover {
            background: #3c4043;
        }
    </style>
</head>
<body>
    <div class="no-print" style="text-align: center;">
        <button onclick="window.print()" class="print-btn">
            <span class="mi mi-print" style="font-size: 18px;"></span>
            Print Fee Structure
        </button>
        <button onclick="window.close()" class="print-btn close-btn">
            <span class="mi mi-close" style="font-size: 18px;"></span>
            Close
        </button>
    </div>

    <div class="document-container">
        <div class="header">
            <div class="logo-section">
                <?php if (!empty($school_settings['school_logo']) && file_exists($school_settings['school_logo'])): ?>
                    <img src="<?php echo htmlspecialchars($school_settings['school_logo']); ?>" alt="School Logo" class="school-logo">
                <?php else: ?>
                    <div class="logo-placeholder">
                        <span class="mi mi-school"></span>
                    </div>
                <?php endif; ?>
            </div>
            
            <div class="school-info">
                <div class="school-name"><?php echo htmlspecialchars($school_settings['school_name'] ?? 'School Name'); ?></div>
                <?php if (!empty($school_settings['school_motto'])): ?>
                    <div class="school-motto"><?php echo htmlspecialchars($school_settings['school_motto']); ?></div>
                <?php endif; ?>
                <div class="school-contact">
                    <?php if (!empty($school_settings['school_address'])): ?>
                        <?php echo htmlspecialchars($school_settings['school_address']); ?><br>
                    <?php endif; ?>
                    <?php if (!empty($school_settings['school_phone'])): ?>
                        Tel: <?php echo htmlspecialchars($school_settings['school_phone']); ?>
                    <?php endif; ?>
                    <?php if (!empty($school_settings['school_mobile'])): ?>
                        | Mobile: <?php echo htmlspecialchars($school_settings['school_mobile']); ?>
                    <?php endif; ?>
                    <?php if (!empty($school_settings['school_email'])): ?>
                        <br>Email: <?php echo htmlspecialchars($school_settings['school_email']); ?>
                    <?php endif; ?>
                    <?php if (!empty($school_settings['school_website'])): ?>
                        | Web: <?php echo htmlspecialchars($school_settings['school_website']); ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="document-title">FEE STRUCTURE</div>

        <div class="info-section">
            <div class="info-grid">
                <div class="info-item">
                    <div class="info-label">Grade Level:</div>
                    <div class="info-value"><?php echo htmlspecialchars($structure['grade_name']); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Student Type:</div>
                    <div class="info-value"><?php echo htmlspecialchars(ucfirst($structure['student_type'])); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Academic Year:</div>
                    <div class="info-value"><?php echo htmlspecialchars($structure['academic_year']); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Term:</div>
                    <div class="info-value">Term <?php echo $structure['term']; ?></div>
                </div>
            </div>
        </div>

    <table class="fee-table">
        <thead>
            <tr>
                <th>Fee Component</th>
                <th class="amount">Amount (KES)</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($structure['tuition_fee'] > 0): ?>
            <tr>
                <td>Tuition Fee</td>
                <td class="amount"><?php echo number_format($structure['tuition_fee'], 2); ?></td>
            </tr>
            <?php endif; ?>
            
            <?php if ($structure['boarding_fee'] > 0): ?>
            <tr>
                <td>Boarding Fee</td>
                <td class="amount"><?php echo number_format($structure['boarding_fee'], 2); ?></td>
            </tr>
            <?php endif; ?>
            
            <?php if ($structure['transport_fee'] > 0): ?>
            <tr>
                <td>Transport Fee</td>
                <td class="amount"><?php echo number_format($structure['transport_fee'], 2); ?></td>
            </tr>
            <?php endif; ?>
            
            <?php if ($structure['lunch_fee'] > 0): ?>
            <tr>
                <td>Lunch Fee</td>
                <td class="amount"><?php echo number_format($structure['lunch_fee'], 2); ?></td>
            </tr>
            <?php endif; ?>
            
            <?php if ($structure['activity_fee'] > 0): ?>
            <tr>
                <td>Activity Fee</td>
                <td class="amount"><?php echo number_format($structure['activity_fee'], 2); ?></td>
            </tr>
            <?php endif; ?>
            
            <?php if ($structure['exam_fee'] > 0): ?>
            <tr>
                <td>Exam Fee</td>
                <td class="amount"><?php echo number_format($structure['exam_fee'], 2); ?></td>
            </tr>
            <?php endif; ?>
            
            <?php if ($structure['library_fee'] > 0): ?>
            <tr>
                <td>Library Fee</td>
                <td class="amount"><?php echo number_format($structure['library_fee'], 2); ?></td>
            </tr>
            <?php endif; ?>
            
            <?php if ($structure['other_fees'] > 0): ?>
            <tr>
                <td>Other Fees</td>
                <td class="amount"><?php echo number_format($structure['other_fees'], 2); ?></td>
            </tr>
            <?php endif; ?>
            
            <tr class="total-row">
                <td>TOTAL AMOUNT</td>
                <td class="amount">KES <?php echo number_format($structure['total_amount'], 2); ?></td>
            </tr>
        </tbody>
    </table>

    <div class="signature-section">
        <div class="signature-block">
            <div class="signature-img-wrap">
                <?php if ($school_signature): ?>
                    <img src="<?php echo htmlspecialchars($school_signature); ?>" alt="School Signature" class="signature-img">
                <?php endif; ?>
            </div>
            <div class="signature-line"></div>
            <div class="signature-name">School Finance Office</div>
            <div class="signature-role">Prepared By</div>
        </div>
        <div class="signature-block">
            <div class="signature-img-wrap">
                <?php if ($principal_signature): ?>
                    <img src="<?php echo htmlspecialchars($principal_signature); ?>" alt="Principal Signature" class="signature-img">
                <?php endif; ?>
            </div>
            <div class="signature-line"></div>
            <div class="signature-name"><?php echo htmlspecialchars($principal_name); ?></div>
            <div class="signature-role">Principal / School Administrator</div>
        </div>
    </div>

    <div class="footer">
        <p style="margin-bottom: 8px;">Printed on: <?php echo date('l, F j, Y \a\t g:i A'); ?></p>
        <p style="font-weight: 500;"><?php echo htmlspecialchars($school_settings['school_name'] ?? ''); ?></p>
        <p style="margin-top: 8px; font-size: 10px;">This is an official document.</p>
    </div>
    </div>

    <script>
        // Auto-print when opened
        // window.onload = function() { window.print(); }
    </script>
</body>
</html>
