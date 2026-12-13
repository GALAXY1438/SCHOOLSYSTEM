<?php
require_once 'config/database.php';
require_once 'config/session.php';

$db = (new Database())->connect();

if (!$db) {
    die("Database connection failed!");
}

echo "<h2>Inserting Grade 9 Students...</h2>";

// Phone numbers to randomize
$phone_numbers = ['0790554926', '0706039116', '0704887377', '0702361603'];

// Student data - 24 students (6 per stream)
$students_data = [
    // Stream 1 (class_id = 1)
    ['G9-001', 'John', 'Kamau', 'Male', '2010-03-15', 1, 'Mary Wanjiru', 'mary.wanjiru@email.com', 'Nairobi'],
    ['G9-002', 'Sarah', 'Akinyi', 'Female', '2010-05-22', 1, 'Peter Omondi', 'peter.omondi@email.com', 'Kisumu'],
    ['G9-003', 'David', 'Mwangi', 'Male', '2010-01-10', 1, 'Grace Njeri', 'grace.njeri@email.com', 'Nakuru'],
    ['G9-004', 'Faith', 'Chebet', 'Female', '2010-07-18', 1, 'James Kipchoge', 'james.kipchoge@email.com', 'Eldoret'],
    ['G9-005', 'Brian', 'Otieno', 'Male', '2010-04-25', 1, 'Lucy Adhiambo', 'lucy.adhiambo@email.com', 'Mombasa'],
    ['G9-006', 'Mercy', 'Wambui', 'Female', '2010-09-30', 1, 'Joseph Kariuki', 'joseph.kariuki@email.com', 'Thika'],
    
    // Stream 2 (class_id = 2)
    ['G9-007', 'Kevin', 'Mutua', 'Male', '2010-02-14', 2, 'Jane Muthoni', 'jane.muthoni@email.com', 'Machakos'],
    ['G9-008', 'Grace', 'Nyambura', 'Female', '2010-06-08', 2, 'Daniel Kimani', 'daniel.kimani@email.com', 'Kiambu'],
    ['G9-009', 'Michael', 'Odhiambo', 'Male', '2010-08-20', 2, 'Rose Auma', 'rose.auma@email.com', 'Nairobi'],
    ['G9-010', 'Ann', 'Wanjiku', 'Female', '2010-11-12', 2, 'Patrick Maina', 'patrick.maina@email.com', 'Nyeri'],
    ['G9-011', 'Peter', 'Kiplagat', 'Male', '2010-03-05', 2, 'Susan Jepkoech', 'susan.jepkoech@email.com', 'Kericho'],
    ['G9-012', 'Lucy', 'Njoki', 'Female', '2010-10-28', 2, 'Francis Githinji', 'francis.githinji@email.com', "Murang'a"],
    
    // Stream 3 (class_id = 3)
    ['G9-013', 'James', 'Wekesa', 'Male', '2010-04-17', 3, 'Margaret Nafula', 'margaret.nafula@email.com', 'Bungoma'],
    ['G9-014', 'Jane', 'Wairimu', 'Female', '2010-12-03', 3, 'Simon Karanja', 'simon.karanja@email.com', 'Nairobi'],
    ['G9-015', 'Daniel', 'Koech', 'Male', '2010-01-22', 3, 'Alice Chepkemoi', 'alice.chepkemoi@email.com', 'Bomet'],
    ['G9-016', 'Mary', 'Achieng', 'Female', '2010-07-09', 3, 'Thomas Ouma', 'thomas.ouma@email.com', 'Siaya'],
    ['G9-017', 'Joseph', 'Njoroge', 'Male', '2010-05-14', 3, 'Elizabeth Wangari', 'elizabeth.wangari@email.com', 'Nairobi'],
    ['G9-018', 'Ruth', 'Chepngetich', 'Female', '2010-09-26', 3, 'John Kiprotich', 'john.kiprotich@email.com', 'Nandi'],
    
    // Stream 4 (class_id = 4)
    ['G9-019', 'Samuel', 'Maina', 'Male', '2010-02-08', 4, 'Hannah Wanjiru', 'hannah.wanjiru@email.com', 'Nairobi'],
    ['G9-020', 'Esther', 'Atieno', 'Female', '2010-06-19', 4, 'George Ochieng', 'george.ochieng@email.com', 'Kisumu'],
    ['G9-021', 'Paul', 'Kimutai', 'Male', '2010-08-11', 4, 'Catherine Jebet', 'catherine.jebet@email.com', 'Uasin Gishu'],
    ['G9-022', 'Rebecca', 'Nyokabi', 'Female', '2010-11-04', 4, 'Anthony Kamau', 'anthony.kamau@email.com', 'Kirinyaga'],
    ['G9-023', 'Isaac', 'Onyango', 'Male', '2010-03-27', 4, 'Beatrice Akoth', 'beatrice.akoth@email.com', 'Homa Bay'],
    ['G9-024', 'Lydia', 'Wangui', 'Female', '2010-10-15', 4, 'Stephen Ndungu', 'stephen.ndungu@email.com', 'Nairobi'],
];

try {
    $db->beginTransaction();
    
    $inserted_count = 0;
    $parent_count = 0;
    
    foreach ($students_data as $index => $student) {
        list($admission_no, $first_name, $last_name, $gender, $dob, $class_id, $parent_name, $parent_email, $address) = $student;
        
        // Randomize phone number
        $parent_phone = $phone_numbers[array_rand($phone_numbers)];
        
        // Check if student already exists
        $stmt = $db->prepare("SELECT COUNT(*) FROM students WHERE admission_number = ?");
        $stmt->execute([$admission_no]);
        if ($stmt->fetchColumn() > 0) {
            echo "<p style='color: orange;'>⚠️ Skipped $admission_no - Already exists</p>";
            continue;
        }
        
        // Insert student
        $stmt = $db->prepare("INSERT INTO students (admission_number, first_name, last_name, gender, date_of_birth, class_id, address, status, admission_date) VALUES (?, ?, ?, ?, ?, ?, ?, 'active', NOW())");
        $stmt->execute([$admission_no, $first_name, $last_name, $gender, $dob, $class_id, $address]);
        
        $student_id = $db->lastInsertId();
        $inserted_count++;
        
        // Check if parent user exists by phone
        $stmt = $db->prepare("SELECT id FROM users WHERE phone = ? AND role = 'parent'");
        $stmt->execute([$parent_phone]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            // Create parent user
            $default_password = password_hash('parent123', PASSWORD_DEFAULT);
            $username = strtolower(str_replace(' ', '', $parent_name)) . rand(100, 999);
            
            $stmt = $db->prepare("INSERT INTO users (username, full_name, email, phone, password, role, status) VALUES (?, ?, ?, ?, ?, 'parent', 'active')");
            $stmt->execute([$username, $parent_name, $parent_email, $parent_phone, $default_password]);
            
            $user_id = $db->lastInsertId();
            
            // Create parent record
            $national_id = 'ID-' . rand(10000000, 99999999);
            $stmt = $db->prepare("INSERT INTO parents (user_id, national_id, phone, address) VALUES (?, ?, ?, ?)");
            $stmt->execute([$user_id, $national_id, $parent_phone, $address]);
            
            $parent_id = $db->lastInsertId();
            $parent_count++;
            
            echo "<p style='color: green;'>✅ Created parent: $parent_name ($parent_phone)</p>";
        } else {
            // Get existing parent
            $stmt = $db->prepare("SELECT id FROM parents WHERE user_id = ?");
            $stmt->execute([$user['id']]);
            $parent = $stmt->fetch(PDO::FETCH_ASSOC);
            $parent_id = $parent['id'];
        }
        
        // Link student to parent
        $stmt = $db->prepare("INSERT INTO student_parents (student_id, parent_id, relationship) VALUES (?, ?, 'Parent')");
        $stmt->execute([$student_id, $parent_id]);
        
        echo "<p style='color: blue;'>✅ Added student: $admission_no - $first_name $last_name (Class $class_id)</p>";
    }
    
    $db->commit();
    
    echo "<h3 style='color: green;'>✅ SUCCESS!</h3>";
    echo "<p><strong>Total Students Inserted:</strong> $inserted_count</p>";
    echo "<p><strong>Total Parents Created:</strong> $parent_count</p>";
    echo "<p><strong>Phone Numbers Used:</strong> " . implode(', ', $phone_numbers) . "</p>";
    echo "<br><p><a href='students.php' style='padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px;'>Go to Students Management</a></p>";
    
} catch (Exception $e) {
    $db->rollBack();
    echo "<h3 style='color: red;'>❌ ERROR!</h3>";
    echo "<p style='color: red;'>" . $e->getMessage() . "</p>";
}
?>
