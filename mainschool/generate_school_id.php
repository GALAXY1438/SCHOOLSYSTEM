<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/barcode_generator.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$student_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($student_id <= 0) {
    die("Invalid student ID");
}

// Get student details
$stmt = $db->prepare("
    SELECT s.*, c.class_name, c.grade_level, c.stream_name
    FROM students s
    LEFT JOIN classes c ON s.class_id = c.id
    WHERE s.id = ?
");
$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    die("Student not found");
}

// Get school settings
$stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
$school = $stmt->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School ID Card - <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Roboto', Arial, sans-serif;
            background: #f5f5f5;
            padding: 40px 20px;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
        }
        
        @media print {
            body {
                background: white;
                padding: 0;
            }
            .no-print {
                display: none !important;
            }
        }
        
        .id-card-container {
            display: flex;
            gap: 40px;
            flex-wrap: wrap;
            justify-content: center;
        }
        
        .id-card {
            width: 350px;
            height: 550px;
            background: white;
            border-radius: 15px;
            box-shadow: 0 8px 24px rgba(0,0,0,0.15);
            overflow: hidden;
            position: relative;
        }
        
        .id-card-front, .id-card-back {
            width: 100%;
            height: 100%;
            position: relative;
        }
        
        .id-header {
            background: linear-gradient(135deg, #2e7d32 0%, #66bb6a 100%);
            padding: 20px 20px 50px 20px;
            text-align: center;
            color: white;
            position: relative;
        }
        
        .school-logo-id {
            width: 60px;
            height: 60px;
            object-fit: contain;
            margin-bottom: 10px;
            background: white;
            border-radius: 50%;
            padding: 8px;
        }
        
        .school-name-id {
            font-size: 16px;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .id-title {
            font-size: 12px;
            font-weight: 500;
            opacity: 0.9;
        }
        
        .student-photo-id {
            width: 140px;
            height: 160px;
            object-fit: cover;
            border: 4px solid #2e7d32;
            border-radius: 10px;
            margin: 0 auto 20px auto;
            display: block;
            background: white;
            position: relative;
            top: -30px;
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }
        
        .id-content {
            padding: 0 20px 20px 20px;
            margin-top: -10px;
        }
        
        .student-name-id {
            text-align: center;
            font-size: 20px;
            font-weight: 700;
            color: #2e7d32;
            margin-bottom: 5px;
        }
        
        .student-class-id {
            text-align: center;
            font-size: 14px;
            color: #666;
            margin-bottom: 20px;
        }
        
        .id-field {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #e0e0e0;
        }
        
        .id-field:last-child {
            border-bottom: none;
        }
        
        .id-label {
            font-size: 12px;
            color: #666;
            font-weight: 500;
        }
        
        .id-value {
            font-size: 12px;
            color: #202124;
            font-weight: 600;
        }
        
        .id-footer {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            background: #f5f5f5;
            padding: 15px;
            text-align: center;
        }
        
        .barcode {
            width: 200px;
            height: 60px;
            margin: 10px auto;
            border-radius: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .barcode img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }
        
        .admission-number-large {
            font-size: 16px;
            font-weight: 700;
            color: #2e7d32;
            letter-spacing: 2px;
        }
        
        /* Back of ID Card */
        .id-card-back {
            background: linear-gradient(to bottom, #f9f9f9 0%, #ffffff 100%);
            padding: 20px;
        }
        
        .back-header {
            text-align: center;
            margin-bottom: 20px;
            padding: 15px;
            background: linear-gradient(135deg, #2e7d32 0%, #66bb6a 100%);
            border-radius: 8px;
            color: white;
        }
        
        .back-title {
            font-size: 16px;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .emergency-section {
            background: white;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 12px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.08);
            border-left: 4px solid #2e7d32;
        }
        
        .section-title {
            font-size: 13px;
            font-weight: 600;
            color: #2e7d32;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .emergency-field {
            margin-bottom: 10px;
            font-size: 11px;
            line-height: 1.6;
        }
        
        .emergency-label {
            color: #666;
            font-weight: 600;
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 2px;
        }
        
        .emergency-value {
            color: #202124;
            font-weight: 500;
            font-size: 11px;
            word-break: break-word;
        }
        
        .instructions {
            background: #fff9e6;
            padding: 12px;
            border-radius: 8px;
            font-size: 9px;
            color: #856404;
            line-height: 1.5;
            border: 1px solid #ffeaa7;
        }
        
        .instructions ul {
            margin: 5px 0 0 15px;
            padding: 0;
        }
        
        .instructions li {
            margin-bottom: 4px;
        }
        
        .signature-section {
            margin-top: 15px;
            padding-top: 15px;
            border-top: 2px dashed #e0e0e0;
            text-align: center;
        }
        
        .signature-title {
            font-size: 11px;
            font-weight: 600;
            color: #2e7d32;
            margin-bottom: 10px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .signature-line {
            margin: 0;
            text-align: center;
        }
        
        .signature-image {
            max-width: 120px;
            max-height: 50px;
            object-fit: contain;
            margin: 0 auto;
            display: block;
            background: transparent;
            padding: 0;
            border: none;
        }
        
        .signature-label {
            font-size: 9px;
            color: #999;
            padding-top: 5px;
            display: block;
            font-weight: 400;
            font-style: italic;
        }
        
        .print-btn {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 12px 24px;
            background: #2e7d32;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
            box-shadow: 0 2px 8px rgba(0,0,0,0.2);
            z-index: 1000;
        }
        
        .print-btn:hover {
            background: #1b5e20;
        }
        
        @media print {
            .id-card-container {
                gap: 0;
                page-break-after: always;
            }
            
            .id-card {
                box-shadow: none;
                page-break-inside: avoid;
            }
        }
    </style>
</head>
<body>
    <button class="print-btn no-print" onclick="window.print()">🖨️ Print ID Card</button>
    
    <div class="id-card-container">
        <!-- Front of ID Card -->
        <div class="id-card">
            <div class="id-card-front">
                <div class="id-header">
                    <?php if (!empty($school['school_logo']) && file_exists($school['school_logo'])): ?>
                        <img src="<?php echo htmlspecialchars($school['school_logo']); ?>" alt="Logo" class="school-logo-id">
                    <?php endif; ?>
                    <div class="school-name-id"><?php echo htmlspecialchars($school['school_name'] ?? 'School Name'); ?></div>
                    <div class="id-title">STUDENT IDENTIFICATION CARD</div>
                </div>
                
                <?php if (!empty($student['photo']) && file_exists($student['photo'])): ?>
                    <img src="<?php echo htmlspecialchars($student['photo']); ?>" alt="Student Photo" class="student-photo-id">
                <?php else: ?>
                    <div class="student-photo-id" style="display: flex; align-items: center; justify-content: center; color: #999; font-size: 12px;">
                        No Photo
                    </div>
                <?php endif; ?>
                
                <div class="id-content">
                    <div class="student-name-id"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></div>
                    
                    <div class="id-field">
                        <span class="id-label">Admission No:</span>
                        <span class="id-value"><?php echo htmlspecialchars($student['admission_number']); ?></span>
                    </div>
                    
                    <div class="id-field">
                        <span class="id-label">Date of Birth:</span>
                        <span class="id-value"><?php echo $student['date_of_birth'] ? date('d M Y', strtotime($student['date_of_birth'])) : 'N/A'; ?></span>
                    </div>
                    
                    <?php if (!empty($student['blood_group'])): ?>
                    <div class="id-field">
                        <span class="id-label">Blood Group:</span>
                        <span class="id-value"><?php echo htmlspecialchars($student['blood_group']); ?></span>
                    </div>
                    <?php endif; ?>
                    
                    <div class="id-field">
                        <span class="id-label">Student Type:</span>
                        <span class="id-value"><?php echo htmlspecialchars($student['student_type']); ?></span>
                    </div>
                    
                    <?php if ($student['student_type'] == 'Boarding' && !empty($student['house'])): ?>
                    <div class="id-field">
                        <span class="id-label">House:</span>
                        <span class="id-value"><?php echo htmlspecialchars($student['house']); ?></span>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="id-footer">
                    <div class="barcode">
                        <!-- Scannable Barcode - Contains Name # Admission Number -->
                        <?php 
                        $barcodeData = $student['first_name'] . ' ' . $student['last_name'] . ' # ' . $student['admission_number'];
                        ?>
                        <img src="https://barcode.tec-it.com/barcode.ashx?data=<?php echo urlencode($barcodeData); ?>&code=Code128&translate-esc=on&unit=Fit&dpi=96&imagetype=Gif&rotation=0&color=%23000000&bgcolor=%23ffffff&qunit=Mm&quiet=0" 
                             alt="Barcode"
                             onerror="this.src='<?php echo generateBarcodeDataURL($barcodeData, 200, 50); ?>'">
                    </div>
                    <div class="admission-number-large"><?php echo htmlspecialchars($student['admission_number']); ?></div>
                    <div style="font-size: 10px; color: #666; margin-top: 5px;">Valid from <?php echo date('Y'); ?></div>
                </div>
            </div>
        </div>
        
        <!-- Back of ID Card -->
        <div class="id-card">
            <div class="id-card-back">
                <div class="back-header">
                    <div class="back-title">IMPORTANT INFORMATION</div>
                    <div style="font-size: 10px; opacity: 0.9;">Keep this card safe at all times</div>
                </div>
                
                <div class="emergency-section">
                    <div class="section-title">
                        🚨 Emergency Contact
                    </div>
                    <div class="emergency-field">
                        <div class="emergency-label">School Phone</div>
                        <div class="emergency-value"><?php echo htmlspecialchars($school['school_phone'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="emergency-field">
                        <div class="emergency-label">School Email</div>
                        <div class="emergency-value" style="font-size: 10px;"><?php echo htmlspecialchars($school['school_email'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="emergency-field" style="margin-bottom: 0;">
                        <div class="emergency-label">Address</div>
                        <div class="emergency-value" style="font-size: 10px; line-height: 1.4;"><?php echo htmlspecialchars($school['school_address'] ?? 'N/A'); ?></div>
                    </div>
                </div>
                
                <div class="emergency-section">
                    <div class="section-title">
                        📋 Instructions
                    </div>
                    <div class="instructions">
                        <ul>
                            <li>This card must be carried at all times on school premises</li>
                            <li>Report immediately if lost or damaged</li>
                            <li>Not transferable to another person</li>
                            <li>Must be presented when requested by school staff</li>
                            <li>Replacement fee applies for lost cards</li>
                        </ul>
                    </div>
                </div>
                
                <div class="signature-section">
                    <div class="signature-title">Authorized Signature</div>
                    <div class="signature-line">
                        <?php 
                        $signature_path = '';
                        // Check for principal signature first, then school signature
                        if (!empty($school['principal_signature']) && file_exists($school['principal_signature'])) {
                            $signature_path = $school['principal_signature'];
                        } elseif (!empty($school['school_signature']) && file_exists($school['school_signature'])) {
                            $signature_path = $school['school_signature'];
                        }
                        
                        if ($signature_path): ?>
                            <img src="<?php echo htmlspecialchars($signature_path); ?>" alt="Signature" class="signature-image">
                            <div class="signature-label"><?php echo htmlspecialchars($school['principal_name'] ?? 'Principal'); ?></div>
                        <?php else: ?>
                            <div style="height: 50px; display: flex; align-items: center; justify-content: center; color: #ddd; font-size: 10px; font-style: italic; margin: 0 auto;">
                                [No signature uploaded]
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
