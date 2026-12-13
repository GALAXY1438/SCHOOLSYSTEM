<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>🏗️ CREATING PROPER EXAM SYSTEM TABLES</h2>";

try {
    // 1. Academic Years Table
    echo "Creating academic_years table...<br>";
    $db->exec("
        CREATE TABLE IF NOT EXISTS academic_years (
            id INT PRIMARY KEY AUTO_INCREMENT,
            year_name VARCHAR(20) NOT NULL UNIQUE,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            is_current BOOLEAN DEFAULT FALSE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");
    
    // 2. Terms Table
    echo "Creating terms table...<br>";
    $db->exec("
        CREATE TABLE IF NOT EXISTS terms (
            id INT PRIMARY KEY AUTO_INCREMENT,
            academic_year_id INT NOT NULL,
            term_number INT NOT NULL,
            term_name VARCHAR(50) NOT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            is_current BOOLEAN DEFAULT FALSE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE CASCADE,
            UNIQUE KEY unique_term_per_year (academic_year_id, term_number)
        )
    ");
    
    // 3. Exam Types Table
    echo "Creating exam_types table...<br>";
    $db->exec("
        CREATE TABLE IF NOT EXISTS exam_types (
            id INT PRIMARY KEY AUTO_INCREMENT,
            type_name VARCHAR(50) NOT NULL UNIQUE,
            type_code VARCHAR(10) NOT NULL UNIQUE,
            description TEXT,
            sort_order INT DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");
    
    // 4. Enhanced Exams Table
    echo "Creating exams_new table...<br>";
    $db->exec("
        CREATE TABLE IF NOT EXISTS exams_new (
            id INT PRIMARY KEY AUTO_INCREMENT,
            exam_name VARCHAR(100) NOT NULL,
            exam_type_id INT NOT NULL,
            grade_id INT NOT NULL,
            academic_year_id INT NOT NULL,
            term_id INT NOT NULL,
            exam_date DATE NOT NULL,
            instructions TEXT,
            status ENUM('scheduled', 'ongoing', 'completed', 'cancelled') DEFAULT 'scheduled',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (exam_type_id) REFERENCES exam_types(id),
            FOREIGN KEY (grade_id) REFERENCES cbc_grades(id),
            FOREIGN KEY (academic_year_id) REFERENCES academic_years(id),
            FOREIGN KEY (term_id) REFERENCES terms(id),
            UNIQUE KEY unique_exam_per_grade_term (exam_type_id, grade_id, term_id)
        )
    ");
    
    // 5. Enhanced Exam Subjects
    echo "Creating exam_subjects_new table...<br>";
    $db->exec("
        CREATE TABLE IF NOT EXISTS exam_subjects_new (
            id INT PRIMARY KEY AUTO_INCREMENT,
            exam_id INT NOT NULL,
            subject_id INT NOT NULL,
            total_marks DECIMAL(5,2) DEFAULT 100.00,
            pass_percentage DECIMAL(5,2) DEFAULT 50.00,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (exam_id) REFERENCES exams_new(id) ON DELETE CASCADE,
            FOREIGN KEY (subject_id) REFERENCES subjects(id),
            UNIQUE KEY unique_subject_per_exam (exam_id, subject_id)
        )
    ");
    
    // 6. Enhanced Student Results
    echo "Creating student_exam_results_new table...<br>";
    $db->exec("
        CREATE TABLE IF NOT EXISTS student_exam_results_new (
            id INT PRIMARY KEY AUTO_INCREMENT,
            student_id INT NOT NULL,
            exam_id INT NOT NULL,
            subject_id INT NOT NULL,
            marks_obtained DECIMAL(5,2) NOT NULL,
            total_marks DECIMAL(5,2) NOT NULL,
            percentage DECIMAL(5,2) NOT NULL,
            grade VARCHAR(2) NOT NULL,
            remarks TEXT,
            teacher_id INT NULL,
            entered_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (student_id) REFERENCES students(id),
            FOREIGN KEY (exam_id) REFERENCES exams_new(id) ON DELETE CASCADE,
            FOREIGN KEY (subject_id) REFERENCES subjects(id),
            UNIQUE KEY unique_student_exam_subject (student_id, exam_id, subject_id)
        )
    ");
    
    // 7. Student Positions
    echo "Creating exam_positions_new table...<br>";
    $db->exec("
        CREATE TABLE IF NOT EXISTS exam_positions_new (
            id INT PRIMARY KEY AUTO_INCREMENT,
            exam_id INT NOT NULL,
            student_id INT NOT NULL,
            position INT NOT NULL,
            total_marks DECIMAL(8,2) NOT NULL,
            average_percentage DECIMAL(5,2) NOT NULL,
            subjects_count INT NOT NULL,
            calculated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (exam_id) REFERENCES exams_new(id) ON DELETE CASCADE,
            FOREIGN KEY (student_id) REFERENCES students(id),
            UNIQUE KEY unique_student_position (exam_id, student_id)
        )
    ");
    
    echo "<br><span style='color: green;'>✅ All tables created successfully!</span><br><br>";
    
    // Insert default data
    echo "<h3>📝 Inserting Default Data</h3>";
    
    // Insert exam types
    $stmt = $db->prepare("INSERT IGNORE INTO exam_types (type_name, type_code, description, sort_order) VALUES (?, ?, ?, ?)");
    $exam_types = [
        ['Opener Exam', 'OPN', 'Beginning of term assessment', 1],
        ['Mid Term Exam', 'MID', 'Middle of term assessment', 2],
        ['End Term Exam', 'END', 'End of term assessment', 3]
    ];
    
    foreach ($exam_types as $type) {
        $stmt->execute($type);
    }
    echo "Exam types inserted<br>";
    
    // Insert current academic year
    $stmt = $db->prepare("INSERT IGNORE INTO academic_years (year_name, start_date, end_date, is_current) VALUES (?, ?, ?, ?)");
    $stmt->execute(['2026', '2026-01-01', '2026-12-31', 1]);
    echo "Academic year 2026 inserted<br>";
    
    // Get the academic year ID
    $stmt = $db->prepare("SELECT id FROM academic_years WHERE year_name = ?");
    $stmt->execute(['2026']);
    $year_id = $stmt->fetchColumn();
    
    // Insert terms
    $stmt = $db->prepare("INSERT IGNORE INTO terms (academic_year_id, term_number, term_name, start_date, end_date, is_current) VALUES (?, ?, ?, ?, ?, ?)");
    $terms = [
        [$year_id, 1, 'Term 1', '2026-01-15', '2026-04-15', 1],
        [$year_id, 2, 'Term 2', '2026-05-01', '2026-08-15', 0],
        [$year_id, 3, 'Term 3', '2026-09-01', '2026-12-15', 0]
    ];
    
    foreach ($terms as $term) {
        $stmt->execute($term);
    }
    echo "Terms inserted<br>";
    
    echo "<br><span style='color: green; font-size: 18px; font-weight: bold;'>🎉 PROPER EXAM SYSTEM READY!</span><br>";
    
    // Show summary
    echo "<h3>📊 System Summary</h3>";
    echo "✅ Academic Year: 2026 (Current)<br>";
    echo "✅ Terms: 3 terms (Term 1 is current)<br>";
    echo "✅ Exam Types: 3 types (Opener, Mid Term, End Term)<br>";
    echo "✅ Ready for exam creation and result entry<br>";
    
} catch (Exception $e) {
    echo "<span style='color: red;'>❌ Error: " . $e->getMessage() . "</span><br>";
}
?>