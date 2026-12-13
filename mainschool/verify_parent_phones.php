<?php
require_once 'config/database.php';

$db = (new Database())->connect();
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Verify Parent Phone Numbers</title>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Roboto', sans-serif;
        }
        
        body {
            background: #f5f5f5;
            padding: 20px;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            border-radius: 8px;
            padding: 30px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        h1 {
            color: #202124;
            margin-bottom: 10px;
        }
        
        .subtitle {
            color: #5f6368;
            margin-bottom: 30px;
        }
        
        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            border-left: 4px solid #1976d2;
        }
        
        .stat-value {
            font-size: 32px;
            font-weight: 700;
            color: #1976d2;
            margin-bottom: 5px;
        }
        
        .stat-label {
            font-size: 14px;
            color: #5f6368;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        
        th {
            background: #f8f9fa;
            padding: 12px;
            text-align: left;
            font-weight: 600;
            border-bottom: 2px solid #e0e0e0;
        }
        
        td {
            padding: 12px;
            border-bottom: 1px solid #f0f0f0;
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        .has-phone {
            color: #2e7d32;
            font-weight: 600;
        }
        
        .no-phone {
            color: #d32f2f;
            font-weight: 600;
        }
        
        .btn {
            display: inline-block;
            padding: 12px 24px;
            background: #1976d2;
            color: white;
            text-decoration: none;
            border-radius: 4px;
            font-weight: 500;
            margin-top: 20px;
        }
        
        .btn:hover {
            background: #1565c0;
        }
    </style>
</head>
<body>

<div class="container">
    <h1>Parent Phone Number Verification</h1>
    <p class="subtitle">Checking phone numbers from student registration (parents.phone field)</p>
    
    <?php
    // Get statistics
    $total_students = $db->query("SELECT COUNT(*) FROM students WHERE status = 'active'")->fetchColumn();
    
    $students_with_parents = $db->query("
        SELECT COUNT(DISTINCT s.id)
        FROM students s
        JOIN student_parents sp ON s.id = sp.student_id
        WHERE s.status = 'active'
    ")->fetchColumn();
    
    $students_with_phones = $db->query("
        SELECT COUNT(DISTINCT s.id)
        FROM students s
        JOIN student_parents sp ON s.id = sp.student_id
        JOIN parents p ON sp.parent_id = p.id
        WHERE s.status = 'active' AND p.phone IS NOT NULL AND p.phone != ''
    ")->fetchColumn();
    
    $students_without_phones = $total_students - $students_with_phones;
    ?>
    
    <div class="stats">
        <div class="stat-card">
            <div class="stat-value"><?php echo $total_students; ?></div>
            <div class="stat-label">Total Active Students</div>
        </div>
        
        <div class="stat-card">
            <div class="stat-value"><?php echo $students_with_parents; ?></div>
            <div class="stat-label">Students with Parent Links</div>
        </div>
        
        <div class="stat-card" style="border-left-color: #2e7d32;">
            <div class="stat-value" style="color: #2e7d32;"><?php echo $students_with_phones; ?></div>
            <div class="stat-label">With Parent Phone Numbers</div>
        </div>
        
        <div class="stat-card" style="border-left-color: #d32f2f;">
            <div class="stat-value" style="color: #d32f2f;"><?php echo $students_without_phones; ?></div>
            <div class="stat-label">Without Phone Numbers</div>
        </div>
    </div>
    
    <h3 style="margin: 30px 0 15px 0;">Student Details (First 20)</h3>
    
    <table>
        <thead>
            <tr>
                <th>Admission No</th>
                <th>Student Name</th>
                <th>Class</th>
                <th>Parent Name</th>
                <th>Relationship</th>
                <th>Phone Number</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $stmt = $db->query("
                SELECT 
                    s.admission_number,
                    CONCAT(s.first_name, ' ', s.last_name) as student_name,
                    c.class_name,
                    u.full_name as parent_name,
                    sp.relationship,
                    COALESCE(p.phone, u.phone) as parent_phone,
                    p.phone as parents_table_phone,
                    u.phone as users_table_phone
                FROM students s
                JOIN classes c ON s.class_id = c.id
                LEFT JOIN student_parents sp ON s.id = sp.student_id AND sp.is_primary = 1
                LEFT JOIN parents p ON sp.parent_id = p.id
                LEFT JOIN users u ON p.user_id = u.id
                WHERE s.status = 'active'
                ORDER BY s.admission_number
                LIMIT 20
            ");
            
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $has_phone = !empty($row['parent_phone']);
                $status_class = $has_phone ? 'has-phone' : 'no-phone';
                $status_text = $has_phone ? '✅ Has Phone' : '❌ No Phone';
                
                $phone_source = '';
                if ($row['parents_table_phone']) {
                    $phone_source = ' (from parents table)';
                } elseif ($row['users_table_phone']) {
                    $phone_source = ' (from users table)';
                }
                
                echo "<tr>";
                echo "<td>{$row['admission_number']}</td>";
                echo "<td>{$row['student_name']}</td>";
                echo "<td>{$row['class_name']}</td>";
                echo "<td>" . ($row['parent_name'] ?: '-') . "</td>";
                echo "<td>" . ($row['relationship'] ?: '-') . "</td>";
                echo "<td>" . ($row['parent_phone'] ?: '-') . "<small style='color: #5f6368;'>$phone_source</small></td>";
                echo "<td class='$status_class'>$status_text</td>";
                echo "</tr>";
            }
            ?>
        </tbody>
    </table>
    
    <?php if ($students_with_phones > 0): ?>
        <div style="background: #e8f5e9; padding: 20px; border-radius: 8px; margin-top: 30px; border-left: 4px solid #4caf50;">
            <h3 style="color: #2e7d32; margin: 0 0 10px 0;">✅ Ready to Send SMS!</h3>
            <p style="color: #5f6368; margin: 0;">
                You have <?php echo $students_with_phones; ?> students with parent phone numbers. 
                The SMS system will now work correctly using phone numbers from student registration.
            </p>
            <a href="new_exams.php" class="btn">Go to Send SMS →</a>
        </div>
    <?php else: ?>
        <div style="background: #fff3e0; padding: 20px; border-radius: 8px; margin-top: 30px; border-left: 4px solid #f57c00;">
            <h3 style="color: #f57c00; margin: 0 0 10px 0;">⚠️ No Phone Numbers Found</h3>
            <p style="color: #5f6368; margin: 0 0 15px 0;">
                No students have parent phone numbers in the database. 
                Phone numbers should be entered when adding students in the "Parent/Guardian Information" section.
            </p>
            <a href="students.php" class="btn">Add Students with Parent Info →</a>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
