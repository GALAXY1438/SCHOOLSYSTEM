<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Quick Fix: Add Parent Phone Numbers</h2>";
echo "<p>This script will automatically create parent accounts with phone numbers for all students.</p>";

try {
    $db->beginTransaction();
    
    // Get all active students
    $stmt = $db->query("
        SELECT s.id, s.admission_number, s.first_name, s.last_name
        FROM students s
        WHERE s.status = 'active'
    ");
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $created = 0;
    $updated = 0;
    $skipped = 0;
    
    foreach ($students as $student) {
        // Check if student already has a parent with phone
        $check = $db->prepare("
            SELECT u.phone
            FROM student_parents sp
            JOIN parents p ON sp.parent_id = p.id
            JOIN users u ON p.user_id = u.id
            WHERE sp.student_id = ? AND u.phone IS NOT NULL AND u.phone != ''
            LIMIT 1
        ");
        $check->execute([$student['id']]);
        $existing_phone = $check->fetchColumn();
        
        if ($existing_phone) {
            $skipped++;
            continue;
        }
        
        // Check if student has a parent link without phone
        $check = $db->prepare("
            SELECT p.id, u.id as user_id
            FROM student_parents sp
            JOIN parents p ON sp.parent_id = p.id
            JOIN users u ON p.user_id = u.id
            WHERE sp.student_id = ? AND (u.phone IS NULL OR u.phone = '')
            LIMIT 1
        ");
        $check->execute([$student['id']]);
        $parent_without_phone = $check->fetch(PDO::FETCH_ASSOC);
        
        if ($parent_without_phone) {
            // Update existing parent with phone number
            $phone = '+254700' . str_pad($student['id'], 6, '0', STR_PAD_LEFT);
            $stmt = $db->prepare("UPDATE users SET phone = ? WHERE id = ?");
            $stmt->execute([$phone, $parent_without_phone['user_id']]);
            $updated++;
        } else {
            // Create new parent account
            $username = 'parent_' . $student['admission_number'];
            $email = 'parent_' . $student['admission_number'] . '@school.com';
            $password = password_hash('parent123', PASSWORD_DEFAULT);
            $full_name = "Parent of {$student['first_name']} {$student['last_name']}";
            $phone = '+254700' . str_pad($student['id'], 6, '0', STR_PAD_LEFT);
            
            // Check if username exists
            $check = $db->prepare("SELECT id FROM users WHERE username = ?");
            $check->execute([$username]);
            
            if ($check->fetch()) {
                // Username exists, try with student ID
                $username = 'parent_' . $student['id'];
                $email = 'parent_' . $student['id'] . '@school.com';
            }
            
            // Create user
            $stmt = $db->prepare("
                INSERT INTO users (username, email, password, full_name, phone, role, status)
                VALUES (?, ?, ?, ?, ?, 'parent', 'active')
            ");
            $stmt->execute([$username, $email, $password, $full_name, $phone]);
            $user_id = $db->lastInsertId();
            
            // Create parent
            $stmt = $db->prepare("INSERT INTO parents (user_id) VALUES (?)");
            $stmt->execute([$user_id]);
            $parent_id = $db->lastInsertId();
            
            // Link to student
            $stmt = $db->prepare("
                INSERT INTO student_parents (student_id, parent_id, relationship, is_primary)
                VALUES (?, ?, 'Guardian', 1)
            ");
            $stmt->execute([$student['id'], $parent_id]);
            
            $created++;
        }
    }
    
    $db->commit();
    
    echo "<div style='background: #e8f5e9; color: #2e7d32; padding: 20px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #4caf50;'>";
    echo "<h3 style='margin: 0 0 10px 0;'>✅ Success!</h3>";
    echo "<p style='margin: 5px 0;'><strong>Created:</strong> $created new parent accounts</p>";
    echo "<p style='margin: 5px 0;'><strong>Updated:</strong> $updated existing parents with phone numbers</p>";
    echo "<p style='margin: 5px 0;'><strong>Skipped:</strong> $skipped students (already have parent with phone)</p>";
    echo "<p style='margin: 15px 0 0 0;'><strong>Total Students Processed:</strong> " . count($students) . "</p>";
    echo "</div>";
    
    echo "<div style='background: #e3f2fd; padding: 20px; border-radius: 8px; margin: 20px 0;'>";
    echo "<h4 style='margin: 0 0 10px 0;'>📱 Phone Number Format</h4>";
    echo "<p>All phone numbers are in format: <code>+254700XXXXXX</code> (where XXXXXX is the student ID)</p>";
    echo "<p style='margin: 10px 0 0 0;'><strong>Note:</strong> These are dummy phone numbers for testing. Replace with real phone numbers in production.</p>";
    echo "</div>";
    
    echo "<div style='margin: 20px 0;'>";
    echo "<a href='send_results_sms.php' style='display: inline-block; padding: 12px 24px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px; font-weight: 500;'>";
    echo "Go to Send SMS →";
    echo "</a>";
    echo "</div>";
    
    // Show sample of created data
    echo "<hr style='margin: 30px 0;'>";
    echo "<h3>Sample Parent Data (First 10)</h3>";
    
    $stmt = $db->query("
        SELECT 
            s.admission_number,
            CONCAT(s.first_name, ' ', s.last_name) as student_name,
            u.username,
            u.phone,
            u.full_name as parent_name
        FROM students s
        JOIN student_parents sp ON s.id = sp.student_id
        JOIN parents p ON sp.parent_id = p.id
        JOIN users u ON p.user_id = u.id
        WHERE s.status = 'active' AND u.phone IS NOT NULL
        LIMIT 10
    ");
    
    echo "<table border='1' cellpadding='8' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr style='background: #f5f5f5;'>
        <th>Admission No</th>
        <th>Student Name</th>
        <th>Parent Username</th>
        <th>Parent Name</th>
        <th>Phone Number</th>
    </tr>";
    
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo "<tr>";
        echo "<td>{$row['admission_number']}</td>";
        echo "<td>{$row['student_name']}</td>";
        echo "<td>{$row['username']}</td>";
        echo "<td>{$row['parent_name']}</td>";
        echo "<td><strong>{$row['phone']}</strong></td>";
        echo "</tr>";
    }
    
    echo "</table>";
    
} catch (Exception $e) {
    $db->rollBack();
    echo "<div style='background: #ffebee; color: #c62828; padding: 20px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #f44336;'>";
    echo "<h3 style='margin: 0 0 10px 0;'>❌ Error</h3>";
    echo "<p>" . htmlspecialchars($e->getMessage()) . "</p>";
    echo "</div>";
}
?>
