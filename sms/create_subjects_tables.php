<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "Creating subjects system tables...\n";
    
    // Create subjects table
    $sql1 = "CREATE TABLE IF NOT EXISTS subjects (
        id INT AUTO_INCREMENT PRIMARY KEY,
        subject_name VARCHAR(100) NOT NULL,
        subject_code VARCHAR(20) UNIQUE NOT NULL,
        description TEXT,
        is_core BOOLEAN DEFAULT TRUE,
        is_active BOOLEAN DEFAULT TRUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_subject_code (subject_code),
        INDEX idx_active (is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql1);
    echo "✓ Created subjects table\n";
    
    // Create grade_subjects table
    $sql2 = "CREATE TABLE IF NOT EXISTS grade_subjects (
        id INT AUTO_INCREMENT PRIMARY KEY,
        grade_id INT NOT NULL,
        subject_id INT NOT NULL,
        is_mandatory BOOLEAN DEFAULT TRUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (grade_id) REFERENCES cbc_grades(id) ON DELETE CASCADE,
        FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
        UNIQUE KEY unique_grade_subject (grade_id, subject_id),
        INDEX idx_grade (grade_id),
        INDEX idx_subject (subject_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql2);
    echo "✓ Created grade_subjects table\n";
    
    // Create teacher_subject_assignments table
    $sql3 = "CREATE TABLE IF NOT EXISTS teacher_subject_assignments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        teacher_id INT NOT NULL,
        subject_id INT NOT NULL,
        class_id INT NOT NULL,
        academic_year VARCHAR(10) NOT NULL,
        is_active BOOLEAN DEFAULT TRUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE,
        FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
        FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
        UNIQUE KEY unique_teacher_subject_class (teacher_id, subject_id, class_id, academic_year),
        INDEX idx_teacher (teacher_id),
        INDEX idx_subject (subject_id),
        INDEX idx_class (class_id),
        INDEX idx_year (academic_year)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql3);
    echo "✓ Created teacher_subject_assignments table\n";
    
    // Insert common CBC subjects
    $subjects = [
        ['English', 'ENG', 'English Language and Literature', 1],
        ['Kiswahili', 'KIS', 'Kiswahili Language and Literature', 1],
        ['Mathematics', 'MATH', 'Mathematics', 1],
        ['Science and Technology', 'SCI', 'Integrated Science and Technology', 1],
        ['Social Studies', 'SS', 'Social Studies', 1],
        ['Creative Arts', 'CA', 'Creative Arts and Sports', 1],
        ['Religious Education', 'RE', 'Christian Religious Education', 1],
        ['Physical Education', 'PE', 'Physical Education and Sports', 1],
        ['Life Skills', 'LS', 'Life Skills Education', 1],
        ['Computer Studies', 'CS', 'Computer Studies and ICT', 0],
        ['French', 'FR', 'French Language', 0],
        ['German', 'GER', 'German Language', 0],
        ['Arabic', 'AR', 'Arabic Language', 0],
        ['Music', 'MUS', 'Music Education', 0],
        ['Art and Craft', 'ART', 'Art and Craft', 0]
    ];
    
    $stmt = $db->prepare("INSERT IGNORE INTO subjects (subject_name, subject_code, description, is_core) VALUES (?, ?, ?, ?)");
    
    foreach ($subjects as $subject) {
        $stmt->execute($subject);
    }
    
    echo "✓ Inserted common CBC subjects\n";
    
    // Verify tables
    $result = $db->query("SELECT COUNT(*) as count FROM subjects");
    $count = $result->fetch()['count'];
    echo "✓ Subjects table has $count records\n";
    
    echo "\n✅ Subjects system setup completed successfully!\n";
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
}
?>