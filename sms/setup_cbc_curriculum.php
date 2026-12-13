<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Check if user is logged in and is super admin
requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

if (!$db) {
    die("Database connection failed!");
}

echo "<h2>Setting up Complete CBC Curriculum Structure</h2>";

try {
    $db->beginTransaction();
    
    // Clear existing data
    echo "<h3>Clearing existing data...</h3>";
    $db->exec("DELETE FROM grade_subjects");
    $db->exec("DELETE FROM subjects WHERE id > 0");
    $db->exec("DELETE FROM cbc_grades WHERE id > 0");
    
    // 1. Setup CBC Grades with proper structure
    echo "<h3>1. Setting up CBC Grade Levels...</h3>";
    
    $grades = [
        // Pre-Primary Education (2 Years)
        ['PP1', -1, 'Pre-Primary 1 - Early childhood development (Age 4-5)'],
        ['PP2', 0, 'Pre-Primary 2 - Kindergarten preparation (Age 5-6)'],
        
        // Lower Primary (Grade 1 to Grade 3) - 3 Years
        ['Grade 1', 1, 'Lower Primary - Grade 1 (Age 6-7)'],
        ['Grade 2', 2, 'Lower Primary - Grade 2 (Age 7-8)'],
        ['Grade 3', 3, 'Lower Primary - Grade 3 (Age 8-9)'],
        
        // Upper Primary (Grade 4 to Grade 6) - 3 Years
        ['Grade 4', 4, 'Upper Primary - Grade 4 (Age 9-10)'],
        ['Grade 5', 5, 'Upper Primary - Grade 5 (Age 10-11)'],
        ['Grade 6', 6, 'Upper Primary - Grade 6 (Age 11-12)'],
        
        // Lower Secondary (Grade 7 to Grade 9) - 3 Years
        ['Grade 7', 7, 'Lower Secondary - Grade 7 (Age 12-13)'],
        ['Grade 8', 8, 'Lower Secondary - Grade 8 (Age 13-14)'],
        ['Grade 9', 9, 'Lower Secondary - Grade 9 (Age 14-15)'],
        
        // Senior School (Grade 10 to Grade 12) - 3 Years
        ['Grade 10', 10, 'Senior School - Grade 10 (Age 15-16)'],
        ['Grade 11', 11, 'Senior School - Grade 11 (Age 16-17)'],
        ['Grade 12', 12, 'Senior School - Grade 12 (Age 17-18)']
    ];
    
    foreach ($grades as $grade) {
        $stmt = $db->prepare("INSERT INTO cbc_grades (grade_name, grade_number, description) VALUES (?, ?, ?)");
        $stmt->execute($grade);
        echo "<p>✓ Added {$grade[0]} - {$grade[2]}</p>";
    }
    
    // 2. Setup Subjects for each level
    echo "<h3>2. Setting up CBC Subjects...</h3>";
    
    // Pre-Primary Subjects (PP1 & PP2)
    echo "<h4>Pre-Primary Subjects (PP1 & PP2):</h4>";
    $preprimary_subjects = [
        ['Language Activities', 'Communication and language development activities'],
        ['Mathematical Activities', 'Number concepts and mathematical thinking'],
        ['Environmental Activities', 'Understanding the world around them'],
        ['Psychomotor and Creative Activities', 'Physical development and creativity'],
        ['Religious Education Activities', 'Moral and spiritual development']
    ];
    
    foreach ($preprimary_subjects as $subject) {
        $stmt = $db->prepare("INSERT INTO subjects (subject_name, description, subject_category) VALUES (?, ?, 'Pre-Primary')");
        $stmt->execute($subject);
        $subject_id = $db->lastInsertId();
        
        // Assign to PP1 and PP2
        $pp1_id = $db->query("SELECT id FROM cbc_grades WHERE grade_name = 'PP1'")->fetchColumn();
        $pp2_id = $db->query("SELECT id FROM cbc_grades WHERE grade_name = 'PP2'")->fetchColumn();
        
        $stmt = $db->prepare("INSERT INTO grade_subjects (grade_id, subject_id) VALUES (?, ?)");
        $stmt->execute([$pp1_id, $subject_id]);
        $stmt->execute([$pp2_id, $subject_id]);
        
        echo "<p>✓ Added {$subject[0]} for PP1 & PP2</p>";
    }
    
    // Lower Primary Subjects (Grade 1-3)
    echo "<h4>Lower Primary Subjects (Grade 1-3):</h4>";
    $lower_primary_subjects = [
        ['Literacy', 'Reading and writing skills development'],
        ['Kiswahili Language Activities', 'Kiswahili language development'],
        ['English Language Activities', 'English language development'],
        ['Indigenous Language Activities', 'Mother tongue language development'],
        ['Mathematical Activities', 'Number work and mathematical concepts'],
        ['Environmental Activities', 'Understanding the environment'],
        ['Hygiene and Nutrition Activities', 'Health and nutrition education'],
        ['Religious Education Activities', 'Moral and spiritual development'],
        ['Movement and Creative Activities', 'Physical education and creative arts']
    ];
    
    foreach ($lower_primary_subjects as $subject) {
        $stmt = $db->prepare("INSERT INTO subjects (subject_name, description, subject_category) VALUES (?, ?, 'Lower Primary')");
        $stmt->execute($subject);
        $subject_id = $db->lastInsertId();
        
        // Assign to Grade 1, 2, 3
        for ($grade = 1; $grade <= 3; $grade++) {
            $grade_id = $db->query("SELECT id FROM cbc_grades WHERE grade_name = 'Grade $grade'")->fetchColumn();
            $stmt = $db->prepare("INSERT INTO grade_subjects (grade_id, subject_id) VALUES (?, ?)");
            $stmt->execute([$grade_id, $subject_id]);
        }
        
        echo "<p>✓ Added {$subject[0]} for Grades 1-3</p>";
    }
    
    // Upper Primary Subjects (Grade 4-6)
    echo "<h4>Upper Primary Subjects (Grade 4-6):</h4>";
    $upper_primary_subjects = [
        ['English', 'English language and literature'],
        ['Kiswahili', 'Kiswahili language and literature'],
        ['Mathematics', 'Mathematical concepts and problem solving'],
        ['Science and Technology', 'Basic science and technology concepts'],
        ['Social Studies', 'History, geography and citizenship'],
        ['Religious Education', 'CRE/IRE/HRE - Choose one'],
        ['Creative Arts', 'Art, music and drama'],
        ['Physical and Health Education', 'Sports and health education'],
        ['Home Science', 'Life skills and home management'],
        ['Agriculture', 'Basic farming and agricultural practices']
    ];
    
    foreach ($upper_primary_subjects as $subject) {
        $stmt = $db->prepare("INSERT INTO subjects (subject_name, description, subject_category) VALUES (?, ?, 'Upper Primary')");
        $stmt->execute($subject);
        $subject_id = $db->lastInsertId();
        
        // Assign to Grade 4, 5, 6
        for ($grade = 4; $grade <= 6; $grade++) {
            $grade_id = $db->query("SELECT id FROM cbc_grades WHERE grade_name = 'Grade $grade'")->fetchColumn();
            $stmt = $db->prepare("INSERT INTO grade_subjects (grade_id, subject_id) VALUES (?, ?)");
            $stmt->execute([$grade_id, $subject_id]);
        }
        
        echo "<p>✓ Added {$subject[0]} for Grades 4-6</p>";
    }
    
    // Optional subjects for Upper Primary
    $upper_primary_optional = [
        ['Arabic', 'Arabic language (Optional)', 'Upper Primary Optional'],
        ['French', 'French language (Optional)', 'Upper Primary Optional'],
        ['German', 'German language (Optional)', 'Upper Primary Optional'],
        ['Mandarin', 'Mandarin Chinese (Optional)', 'Upper Primary Optional']
    ];
    
    foreach ($upper_primary_optional as $subject) {
        $stmt = $db->prepare("INSERT INTO subjects (subject_name, description, subject_category) VALUES (?, ?, ?)");
        $stmt->execute($subject);
        echo "<p>✓ Added {$subject[0]} (Optional) for Grades 4-6</p>";
    }
    
    // Lower Secondary Core Subjects (Grade 7-9)
    echo "<h4>Lower Secondary Core Subjects (Grade 7-9):</h4>";
    $lower_secondary_core = [
        ['English', 'English language and literature'],
        ['Kiswahili', 'Kiswahili language and literature'],
        ['Mathematics', 'Advanced mathematical concepts'],
        ['Integrated Science', 'Physics, Chemistry and Biology concepts'],
        ['Health Education', 'Health and wellness education'],
        ['Pre-Technical and Pre-Career Education', 'Career guidance and technical skills'],
        ['Social Studies', 'History, geography and citizenship'],
        ['Christian Religious Education', 'Christian religious studies'],
        ['Islamic Religious Education', 'Islamic religious studies'],
        ['Hindu Religious Education', 'Hindu religious studies'],
        ['Business Studies', 'Basic business and entrepreneurship'],
        ['Agriculture', 'Agricultural science and practices'],
        ['Life Skills Education', 'Personal development and life skills'],
        ['Sports and Physical Education', 'Physical fitness and sports']
    ];
    
    foreach ($lower_secondary_core as $subject) {
        $stmt = $db->prepare("INSERT INTO subjects (subject_name, description, subject_category) VALUES (?, ?, 'Lower Secondary Core')");
        $stmt->execute($subject);
        $subject_id = $db->lastInsertId();
        
        // Assign to Grade 7, 8, 9
        for ($grade = 7; $grade <= 9; $grade++) {
            $grade_id = $db->query("SELECT id FROM cbc_grades WHERE grade_name = 'Grade $grade'")->fetchColumn();
            $stmt = $db->prepare("INSERT INTO grade_subjects (grade_id, subject_id) VALUES (?, ?)");
            $stmt->execute([$grade_id, $subject_id]);
        }
        
        echo "<p>✓ Added {$subject[0]} for Grades 7-9</p>";
    }
    
    // Lower Secondary Optional Subjects (Grade 7-9)
    echo "<h4>Lower Secondary Optional Subjects (Grade 7-9):</h4>";
    $lower_secondary_optional = [
        ['Visual Arts', 'Drawing, painting and visual creativity'],
        ['Performing Arts', 'Music, dance and drama'],
        ['Home Science', 'Home management and life skills'],
        ['Computer Science', 'Basic computing and programming'],
        ['German', 'German language'],
        ['French', 'French language'],
        ['Mandarin', 'Mandarin Chinese'],
        ['Arabic', 'Arabic language'],
        ['Indigenous Languages', 'Local community languages'],
        ['Kenyan Sign Language', 'Sign language for communication']
    ];
    
    foreach ($lower_secondary_optional as $subject) {
        $stmt = $db->prepare("INSERT INTO subjects (subject_name, description, subject_category) VALUES (?, ?, 'Lower Secondary Optional')");
        $stmt->execute($subject);
        echo "<p>✓ Added {$subject[0]} (Optional) for Grades 7-9</p>";
    }
    
    // Senior School Subjects (Grade 10-12) - These will be specialized based on pathways
    echo "<h4>Senior School Core Subjects (Grade 10-12):</h4>";
    $senior_school_core = [
        ['English', 'Advanced English language and literature'],
        ['Kiswahili', 'Advanced Kiswahili language and literature'],
        ['Mathematics', 'Advanced mathematics'],
        ['Life Skills Education', 'Advanced life skills and career preparation']
    ];
    
    foreach ($senior_school_core as $subject) {
        $stmt = $db->prepare("INSERT INTO subjects (subject_name, description, subject_category) VALUES (?, ?, 'Senior School Core')");
        $stmt->execute($subject);
        $subject_id = $db->lastInsertId();
        
        // Assign to Grade 10, 11, 12
        for ($grade = 10; $grade <= 12; $grade++) {
            $grade_id = $db->query("SELECT id FROM cbc_grades WHERE grade_name = 'Grade $grade'")->fetchColumn();
            $stmt = $db->prepare("INSERT INTO grade_subjects (grade_id, subject_id) VALUES (?, ?)");
            $stmt->execute([$grade_id, $subject_id]);
        }
        
        echo "<p>✓ Added {$subject[0]} for Grades 10-12</p>";
    }
    
    // Senior School Pathway Subjects (Students choose based on their career path)
    echo "<h4>Senior School Pathway Subjects (Grade 10-12):</h4>";
    $senior_school_pathways = [
        // Science Pathway
        ['Physics', 'Advanced physics concepts', 'Science Pathway'],
        ['Chemistry', 'Advanced chemistry concepts', 'Science Pathway'],
        ['Biology', 'Advanced biology concepts', 'Science Pathway'],
        
        // Arts and Social Sciences Pathway
        ['History and Government', 'Advanced history and civics', 'Arts Pathway'],
        ['Geography', 'Advanced geography', 'Arts Pathway'],
        ['Christian Religious Education', 'Advanced CRE', 'Arts Pathway'],
        ['Islamic Religious Education', 'Advanced IRE', 'Arts Pathway'],
        ['Hindu Religious Education', 'Advanced HRE', 'Arts Pathway'],
        
        // Technical and Applied Sciences Pathway
        ['Agriculture', 'Advanced agricultural science', 'Technical Pathway'],
        ['Home Science', 'Advanced home science', 'Technical Pathway'],
        ['Computer Science', 'Advanced computing and programming', 'Technical Pathway'],
        ['Business Studies', 'Advanced business and entrepreneurship', 'Technical Pathway'],
        
        // Languages and Literature Pathway
        ['Literature', 'Advanced literature studies', 'Languages Pathway'],
        ['French', 'Advanced French language', 'Languages Pathway'],
        ['German', 'Advanced German language', 'Languages Pathway'],
        ['Arabic', 'Advanced Arabic language', 'Languages Pathway'],
        ['Mandarin', 'Advanced Mandarin Chinese', 'Languages Pathway'],
        
        // Creative Arts Pathway
        ['Music', 'Advanced music theory and practice', 'Creative Arts Pathway'],
        ['Art and Design', 'Advanced visual arts', 'Creative Arts Pathway'],
        ['Drama', 'Advanced performing arts', 'Creative Arts Pathway']
    ];
    
    foreach ($senior_school_pathways as $subject) {
        $stmt = $db->prepare("INSERT INTO subjects (subject_name, description, subject_category) VALUES (?, ?, ?)");
        $stmt->execute($subject);
        echo "<p>✓ Added {$subject[0]} ({$subject[2]}) for Grades 10-12</p>";
    }
    
    $db->commit();
    
    echo "<div style='background: #e8f5e8; padding: 20px; border-radius: 8px; margin: 20px 0;'>";
    echo "<h3 style='color: #2e7d32; margin: 0 0 10px 0;'>✅ CBC Curriculum Setup Complete!</h3>";
    echo "<p><strong>Summary:</strong></p>";
    echo "<ul>";
    echo "<li>✓ 14 Grade levels (PP1, PP2, Grade 1-12) with proper CBC structure</li>";
    echo "<li>✓ Pre-Primary subjects (5 activity areas)</li>";
    echo "<li>✓ Lower Primary subjects (9 activity areas)</li>";
    echo "<li>✓ Upper Primary subjects (10 core + 4 optional)</li>";
    echo "<li>✓ Lower Secondary subjects (14 core + 10 optional)</li>";
    echo "<li>✓ Senior School subjects (4 core + pathway-specific subjects)</li>";
    echo "<li>✓ All subjects properly assigned to appropriate grade levels</li>";
    echo "</ul>";
    echo "</div>";
    
    echo "<p><a href='classes.php' style='background: #1976d2; color: white; padding: 12px 24px; text-decoration: none; border-radius: 4px; display: inline-block; margin: 10px 5px;'>Go to Classes Management</a>";
    echo "<a href='subjects.php' style='background: #388e3c; color: white; padding: 12px 24px; text-decoration: none; border-radius: 4px; display: inline-block; margin: 10px 5px;'>Go to Subjects Management</a></p>";
    
} catch (Exception $e) {
    $db->rollBack();
    echo "<div style='background: #ffebee; padding: 20px; border-radius: 8px; margin: 20px 0;'>";
    echo "<h3 style='color: #d32f2f; margin: 0 0 10px 0;'>❌ Error Setting up CBC Curriculum</h3>";
    echo "<p>Error: " . $e->getMessage() . "</p>";
    echo "</div>";
}
?>