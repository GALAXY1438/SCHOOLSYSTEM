<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Parent Phone Number Diagnostic</h2>";

// Check total students
$stmt = $db->query("SELECT COUNT(*) as count FROM students WHERE status = 'active'");
$total_students = $stmt->fetchColumn();
echo "<p><strong>Total Active Students:</strong> $total_students</p>";

// Check students with parent links
$stmt = $db->query("SELECT COUNT(DISTINCT student_id) as count FROM student_parents");
$students_with_parents = $stmt->fetchColumn();
echo "<p><strong>Students with Parent Links:</strong> $students_with_parents</p>";

// Check parents with phone numbers
$stmt = $db->query("
    SELECT COUNT(DISTINCT p.id) as count 
    FROM parents p 
    JOIN users u ON p.user_id = u.id 
    WHERE u.phone IS NOT NULL AND u.phone != ''
");
$parents_with_phones = $stmt->fetchColumn();
echo "<p><strong>Parents with Phone Numbers:</strong> $parents_with_phones</p>";

// Check students with parent phone numbers
$stmt = $db->query("
    SELECT COUNT(DISTINCT s.id) as count
    FROM students s
    JOIN student_parents sp ON s.id = sp.student_id
    JOIN parents p ON sp.parent_id = p.id
    JOIN users u ON p.user_id = u.id
    WHERE u.phone IS NOT NULL AND u.phone != '' AND s.status = 'active'
");
$students_with_parent_phones = $stmt->fetchColumn();
echo "<p><strong>Students with Parent Phone Numbers:</strong> $students_with_parent_phones</p>";

echo "<hr>";
echo "<h3>Sample Data Check</h3>";

// Show sample students without parent phones
$stmt = $db->query("
    SELECT 
        s.id,
        s.admission_number,
        CONCAT(s.first_name, ' ', s.last_name) as student_name,
        sp.id as link_id,
        p.id as parent_id,
        u.phone as parent_phone,
        u.full_name as parent_name
    FROM students s
    LEFT JOIN student_parents sp ON s.id = sp.student_id
    LEFT JOIN parents p ON sp.parent_id = p.id
    LEFT JOIN users u ON p.user_id = u.id
    WHERE s.status = 'active'
    LIMIT 10
");

echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
echo "<tr>
    <th>Student ID</th>
    <th>Admission No</th>
    <th>Student Name</th>
    <th>Link ID</th>
    <th>Parent ID</th>
    <th>Parent Name</th>
    <th>Parent Phone</th>
    <th>Status</th>
</tr>";

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $status = '';
    if (!$row['link_id']) {
        $status = '❌ No parent link';
    } elseif (!$row['parent_phone']) {
        $status = '⚠️ No phone number';
    } else {
        $status = '✅ Has phone';
    }
    
    echo "<tr>";
    echo "<td>{$row['id']}</td>";
    echo "<td>{$row['admission_number']}</td>";
    echo "<td>{$row['student_name']}</td>";
    echo "<td>" . ($row['link_id'] ?: '-') . "</td>";
    echo "<td>" . ($row['parent_id'] ?: '-') . "</td>";
    echo "<td>" . ($row['parent_name'] ?: '-') . "</td>";
    echo "<td>" . ($row['parent_phone'] ?: '-') . "</td>";
    echo "<td>$status</td>";
    echo "</tr>";
}

echo "</table>";

echo "<hr>";
echo "<h3>Quick Fix Options</h3>";
echo "<p>Choose one of the following options:</p>";

echo "<form method='POST' style='margin: 20px 0;'>";
echo "<button type='submit' name='action' value='add_dummy_parents' style='padding: 10px 20px; background: #1976d2; color: white; border: none; border-radius: 4px; cursor: pointer;'>";
echo "Option 1: Create Dummy Parents for All Students";
echo "</button>";
echo "<p style='color: #666; font-size: 14px;'>Creates a parent account for each student with a dummy phone number (+254700000XXX)</p>";
echo "</form>";

echo "<form method='POST' style='margin: 20px 0;'>";
echo "<button type='submit' name='action' value='add_phone_to_existing' style='padding: 10px 20px; background: #2e7d32; color: white; border: none; border-radius: 4px; cursor: pointer;'>";
echo "Option 2: Add Phone Numbers to Existing Parents";
echo "</button>";
echo "<p style='color: #666; font-size: 14px;'>Adds dummy phone numbers to existing parent accounts that don't have phones</p>";
echo "</form>";

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] == 'add_dummy_parents') {
        try {
            $db->beginTransaction();
            
            // Get students without parent links
            $stmt = $db->query("
                SELECT s.id, s.admission_number, s.first_name, s.last_name
                FROM students s
                LEFT JOIN student_parents sp ON s.id = sp.student_id
                WHERE sp.id IS NULL AND s.status = 'active'
            ");
            $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $created = 0;
            foreach ($students as $student) {
                // Create user account for parent
                $username = 'parent_' . $student['admission_number'];
                $email = 'parent_' . $student['admission_number'] . '@school.com';
                $password = password_hash('parent123', PASSWORD_DEFAULT);
                $full_name = "Parent of {$student['first_name']} {$student['last_name']}";
                $phone = '+254700' . str_pad($student['id'], 6, '0', STR_PAD_LEFT);
                
                // Check if user exists
                $check = $db->prepare("SELECT id FROM users WHERE username = ?");
                $check->execute([$username]);
                
                if (!$check->fetch()) {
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
            echo "<div style='background: #e8f5e9; color: #2e7d32; padding: 12px; border-radius: 4px; margin: 20px 0;'>";
            echo "✅ Successfully created $created parent accounts with phone numbers!";
            echo "</div>";
            echo "<script>setTimeout(() => location.reload(), 2000);</script>";
            
        } catch (Exception $e) {
            $db->rollBack();
            echo "<div style='background: #ffebee; color: #c62828; padding: 12px; border-radius: 4px; margin: 20px 0;'>";
            echo "❌ Error: " . $e->getMessage();
            echo "</div>";
        }
        
    } elseif ($_POST['action'] == 'add_phone_to_existing') {
        try {
            $db->beginTransaction();
            
            // Get parents without phone numbers
            $stmt = $db->query("
                SELECT p.id, u.id as user_id, u.full_name
                FROM parents p
                JOIN users u ON p.user_id = u.id
                WHERE u.phone IS NULL OR u.phone = ''
            ");
            $parents = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $updated = 0;
            foreach ($parents as $parent) {
                $phone = '+254700' . str_pad($parent['id'], 6, '0', STR_PAD_LEFT);
                
                $stmt = $db->prepare("UPDATE users SET phone = ? WHERE id = ?");
                $stmt->execute([$phone, $parent['user_id']]);
                $updated++;
            }
            
            $db->commit();
            echo "<div style='background: #e8f5e9; color: #2e7d32; padding: 12px; border-radius: 4px; margin: 20px 0;'>";
            echo "✅ Successfully added phone numbers to $updated parent accounts!";
            echo "</div>";
            echo "<script>setTimeout(() => location.reload(), 2000);</script>";
            
        } catch (Exception $e) {
            $db->rollBack();
            echo "<div style='background: #ffebee; color: #c62828; padding: 12px; border-radius: 4px; margin: 20px 0;'>";
            echo "❌ Error: " . $e->getMessage();
            echo "</div>";
        }
    }
}
?>
