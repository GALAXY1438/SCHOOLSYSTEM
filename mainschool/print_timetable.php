<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$class_id = $_GET['class_id'] ?? '';

if (empty($class_id)) {
    die("Class ID is required");
}

// Get class details
$stmt = $db->prepare("SELECT * FROM classes WHERE id = ?");
$stmt->execute([$class_id]);
$class = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$class) {
    die("Class not found");
}

// Get school settings
$stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
$school = $stmt->fetch(PDO::FETCH_ASSOC);

// Get timetable lessons
$stmt = $db->prepare("
    SELECT 
        tt.*,
        s.subject_name,
        s.subject_code,
        u.full_name as teacher_name
    FROM timetable tt
    JOIN subjects s ON tt.subject_id = s.id
    JOIN users u ON tt.teacher_id = u.id
    WHERE tt.class_id = ?
    ORDER BY 
        FIELD(tt.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'),
        tt.period_number
");
$stmt->execute([$class_id]);
$lessons = $stmt->fetchAll(PDO::FETCH_ASSOC);

$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
$periods = [
    ['num' => 1, 'time' => '8:00 - 8:40'],
    ['num' => 2, 'time' => '8:40 - 9:20'],
    ['num' => 3, 'time' => '9:20 - 10:00'],
    ['num' => 4, 'time' => '10:00 - 10:40'],
    ['num' => 5, 'time' => '11:00 - 11:40'],
    ['num' => 6, 'time' => '11:40 - 12:20'],
    ['num' => 7, 'time' => '12:20 - 1:00'],
    ['num' => 8, 'time' => '2:00 - 2:40'],
    ['num' => 9, 'time' => '2:40 - 3:20']
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Timetable - <?php echo htmlspecialchars($class['class_name']); ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: Arial, sans-serif;
            padding: 20px;
        }
        
        @media print {
            body { padding: 0; }
            .no-print { display: none !important; }
        }
        
        .timetable-container {
            max-width: 297mm;
            margin: 0 auto;
            background: white;
        }
        
        .header {
            text-align: center;
            margin-bottom: 20px;
            border-bottom: 3px solid #1976d2;
            padding-bottom: 15px;
        }
        
        .school-logo {
            width: 80px;
            height: 80px;
            object-fit: contain;
            margin: 0 auto 10px auto;
            display: block;
        }
        
        .school-name {
            font-size: 24px;
            font-weight: 700;
            color: #1976d2;
            text-transform: uppercase;
            margin-bottom: 5px;
        }
        
        .document-title {
            font-size: 18px;
            font-weight: 600;
            color: #333;
            margin-bottom: 10px;
        }
        
        .class-info {
            font-size: 16px;
            color: #666;
        }
        
        .timetable-table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
        }
        
        .timetable-table th {
            background: #1976d2;
            color: white;
            padding: 12px;
            text-align: center;
            font-weight: 600;
            border: 1px solid #1565c0;
        }
        
        .timetable-table td {
            padding: 10px;
            border: 1px solid #ddd;
            text-align: center;
            min-height: 60px;
            vertical-align: middle;
        }
        
        .time-slot {
            background: #e3f2fd;
            font-weight: 600;
            color: #1976d2;
        }
        
        .lesson-cell {
            background: #f5f5f5;
        }
        
        .subject-name {
            font-weight: 600;
            color: #202124;
            margin-bottom: 4px;
        }
        
        .teacher-name {
            font-size: 12px;
            color: #5f6368;
        }
        
        .empty-cell {
            color: #ccc;
        }
        
        .break-cell {
            background: #fff3e0;
            color: #e65100;
            font-weight: 600;
        }
        
        .lunch-cell {
            background: #fce4ec;
            color: #c2185b;
            font-weight: 600;
        }
        
        .footer {
            text-align: center;
            margin-top: 30px;
            padding-top: 15px;
            border-top: 2px solid #1976d2;
            font-size: 12px;
            color: #666;
        }
        
        .print-btn {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 12px 24px;
            background: #1976d2;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.2);
            z-index: 1000;
        }
        
        .print-btn:hover {
            background: #1565c0;
        }
    </style>
</head>
<body>
    <button class="print-btn no-print" onclick="window.print()">🖨️ Print</button>
    
    <div class="timetable-container">
        <div class="header">
            <?php if (!empty($school['school_logo']) && file_exists($school['school_logo'])): ?>
                <img src="<?php echo htmlspecialchars($school['school_logo']); ?>" alt="Logo" class="school-logo">
            <?php endif; ?>
            <div class="school-name"><?php echo strtoupper(htmlspecialchars($school['school_name'] ?? 'School Name')); ?></div>
            <div class="document-title">CLASS TIMETABLE</div>
            <div class="class-info">
                <?php echo htmlspecialchars($class['class_name']); ?> - Academic Year <?php echo date('Y'); ?>
            </div>
        </div>
        
        <table class="timetable-table">
            <thead>
                <tr>
                    <th style="width: 120px;">Time</th>
                    <?php foreach ($days as $day): ?>
                    <th><?php echo $day; ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($periods as $period): ?>
                <tr>
                    <td class="time-slot">
                        <strong>Period <?php echo $period['num']; ?></strong><br>
                        <small><?php echo $period['time']; ?></small>
                    </td>
                    
                    <?php foreach ($days as $day): ?>
                    <td class="lesson-cell">
                        <?php
                        // Special breaks
                        if ($period['num'] == 4) {
                            echo '<div class="break-cell">BREAK<br><small>10:40 - 11:00</small></div>';
                        } elseif ($period['num'] == 7) {
                            echo '<div class="lunch-cell">LUNCH<br><small>1:00 - 2:00</small></div>';
                        } else {
                            // Find lesson for this slot
                            $lesson = null;
                            foreach ($lessons as $l) {
                                if ($l['day_of_week'] === $day && $l['period_number'] == $period['num']) {
                                    $lesson = $l;
                                    break;
                                }
                            }
                            
                            if ($lesson) {
                                echo '<div class="subject-name">' . htmlspecialchars($lesson['subject_name']) . '</div>';
                                echo '<div class="teacher-name">' . htmlspecialchars($lesson['teacher_name']) . '</div>';
                            } else {
                                echo '<div class="empty-cell">-</div>';
                            }
                        }
                        ?>
                    </td>
                    <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <div class="footer">
            <p><?php echo htmlspecialchars($school['school_name'] ?? 'School'); ?></p>
            <p>Generated on <?php echo date('F j, Y'); ?></p>
        </div>
    </div>
</body>
</html>
