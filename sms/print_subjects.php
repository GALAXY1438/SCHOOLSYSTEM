<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

// Get all subjects with proper ordering
$stmt = $db->query("
    SELECT s.*,
           ps.subject_name as parent_name,
           CASE 
               WHEN s.parent_subject_id IS NULL THEN s.id
               ELSE s.parent_subject_id
           END as sort_group,
           CASE 
               WHEN s.parent_subject_id IS NULL THEN 0
               ELSE 1
           END as is_component
    FROM subjects s
    LEFT JOIN subjects ps ON s.parent_subject_id = ps.id
    ORDER BY sort_group, is_component, s.display_order, s.subject_name
");
$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);


// Get school settings from school_settings table
$stmt = $db->query("SELECT * FROM school_settings LIMIT 1");
$school_settings = $stmt->fetch(PDO::FETCH_ASSOC);

$school_name = $school_settings['school_name'] ?? 'School Management System';
$school_logo = $school_settings['school_logo'] ?? '';
$school_address = $school_settings['school_address'] ?? '';
$school_phone = $school_settings['school_phone'] ?? '';
$school_email = $school_settings['school_email'] ?? '';
$school_motto = $school_settings['school_motto'] ?? '';
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>All Subjects - Print</title>
    <style>
        @media print {
            @page {
                size: A4;
                margin: 15mm;
            }
            body {
                margin: 0;
                padding: 0;
            }
            .no-print {
                display: none !important;
            }
        }
        
        body {
            font-family: Arial, sans-serif;
            font-size: 12px;
            margin: 20px;
        }
        
        .header {
            text-align: center;
            margin-bottom: 30px;
            border-bottom: 2px solid #333;
            padding-bottom: 15px;
        }
        
        .header-top {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 20px;
            margin-bottom: 15px;
        }
        
        .header-logo {
            width: 80px;
            height: 80px;
            object-fit: contain;
        }
        
        .header-info {
            text-align: center;
        }
        
        .header h1 {
            margin: 0 0 10px 0;
            font-size: 24px;
            font-weight: bold;
            text-transform: uppercase;
        }
        
        .header h2 {
            margin: 0 0 5px 0;
            font-size: 18px;
            color: #555;
        }
        
        .header p {
            margin: 5px 0;
            font-size: 12px;
            color: #666;
        }
        
        .school-contact {
            font-size: 11px;
            color: #666;
            margin: 5px 0;
        }
        
        .print-btn {
            position: fixed;
            top: 10px;
            right: 10px;
            padding: 12px 24px;
            background: #d32f2f;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            z-index: 1000;
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
        }
        
        .print-btn:hover {
            background: #b71c1c;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        
        th, td {
            border: 1px solid #333;
            padding: 10px;
            text-align: left;
        }
        
        th {
            background: #f0f0f0;
            font-weight: bold;
            font-size: 13px;
        }
        
        td {
            font-size: 12px;
        }
        
        .subject-component {
            padding-left: 30px;
        }
        
        .subject-component::before {
            content: "→ ";
            color: #666;
        }
        
        .badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 3px;
            font-size: 10px;
            font-weight: bold;
        }
        
        .badge-core {
            background: #4caf50;
            color: white;
        }
        
        .badge-elective {
            background: #2196f3;
            color: white;
        }
        
        .badge-active {
            background: #4caf50;
            color: white;
        }
        
        .badge-inactive {
            background: #f44336;
            color: white;
        }
        
        .footer {
            margin-top: 30px;
            text-align: center;
            font-size: 10px;
            color: #666;
            border-top: 1px solid #ddd;
            padding-top: 15px;
        }
        
        .stats {
            margin: 20px 0;
            padding: 15px;
            background: #f5f5f5;
            border-radius: 4px;
        }
        
        .stats p {
            margin: 5px 0;
            font-size: 13px;
        }
    </style>
</head>
<body>
    <button class="print-btn no-print" onclick="window.print()">🖨️ Print / Save as PDF</button>
    
    <div class="header">
        <div class="header-top">
            <?php if (!empty($school_logo)): ?>
            <img src="<?php echo htmlspecialchars($school_logo); ?>" alt="School Logo" class="header-logo">
            <?php endif; ?>
            <div class="header-info">
                <h1><?php echo htmlspecialchars($school_name); ?></h1>
                <?php if (!empty($school_address)): ?>
                <p class="school-contact"><?php echo htmlspecialchars($school_address); ?></p>
                <?php endif; ?>
                <?php if (!empty($school_phone) || !empty($school_email)): ?>
                <p class="school-contact">
                    <?php if (!empty($school_phone)): ?>Tel: <?php echo htmlspecialchars($school_phone); ?><?php endif; ?>
                    <?php if (!empty($school_phone) && !empty($school_email)): ?> | <?php endif; ?>
                    <?php if (!empty($school_email)): ?>Email: <?php echo htmlspecialchars($school_email); ?><?php endif; ?>
                </p>
                <?php endif; ?>
            </div>
            <?php if (!empty($school_logo)): ?>
            <img src="<?php echo htmlspecialchars($school_logo); ?>" alt="School Logo" class="header-logo">
            <?php endif; ?>
        </div>
        <h2>All Subjects</h2>
        <p><strong>Print Date:</strong> <?php echo date('d/m/Y H:i'); ?></p>
    </div>
    
    <div class="stats no-print">
        <p><strong>Total Subjects:</strong> <?php echo count($subjects); ?></p>
        <p><strong>Core Subjects:</strong> <?php echo count(array_filter($subjects, function($s) { return $s['is_core'] == 1; })); ?></p>
        <p><strong>Elective Subjects:</strong> <?php echo count(array_filter($subjects, function($s) { return $s['is_core'] == 0; })); ?></p>
        <p><strong>Active Subjects:</strong> <?php echo count(array_filter($subjects, function($s) { return $s['is_active'] == 1; })); ?></p>
    </div>
    
    <table>
        <thead>
            <tr>
                <th style="width: 5%;">No.</th>
                <th style="width: 30%;">Subject Name</th>
                <th style="width: 15%;">Subject Code</th>
                <th style="width: 10%;">Type</th>
                <th style="width: 15%;">Description</th>
                <th style="width: 10%;">Status</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $counter = 1;
            foreach ($subjects as $subject): 
                $is_component = !empty($subject['parent_subject_id']);
            ?>
            <tr>
                <td><?php echo $counter++; ?></td>
                <td class="<?php echo $is_component ? 'subject-component' : ''; ?>">
                    <?php echo htmlspecialchars($subject['subject_name']); ?>
                    <?php if ($is_component && $subject['parent_name']): ?>
                        <br><small style="color: #666;">Component of: <?php echo htmlspecialchars($subject['parent_name']); ?></small>
                    <?php endif; ?>
                </td>
                <td><?php echo htmlspecialchars($subject['subject_code']); ?></td>
                <td>
                    <span class="badge badge-<?php echo $subject['is_core'] ? 'core' : 'elective'; ?>">
                        <?php echo $subject['is_core'] ? 'CORE' : 'ELECTIVE'; ?>
                    </span>
                </td>
                <td><?php echo htmlspecialchars($subject['description'] ?? '-'); ?></td>
                <td>
                    <span class="badge badge-<?php echo $subject['is_active'] ? 'active' : 'inactive'; ?>">
                        <?php echo $subject['is_active'] ? 'ACTIVE' : 'INACTIVE'; ?>
                    </span>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    
    <div class="footer">
        <p>Generated by <?php echo htmlspecialchars($school_name); ?> - School Management System</p>
        <p>This is a computer-generated document. No signature is required.</p>
    </div>
</body>
</html>
