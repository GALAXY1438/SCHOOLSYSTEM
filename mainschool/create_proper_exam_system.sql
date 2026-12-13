-- =====================================================
-- PROPER EXAM SYSTEM DATABASE STRUCTURE
-- =====================================================

-- 1. Academic Years Table
CREATE TABLE IF NOT EXISTS academic_years (
    id INT PRIMARY KEY AUTO_INCREMENT,
    year_name VARCHAR(20) NOT NULL UNIQUE, -- e.g., "2024", "2025"
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    is_current BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 2. Terms Table
CREATE TABLE IF NOT EXISTS terms (
    id INT PRIMARY KEY AUTO_INCREMENT,
    academic_year_id INT NOT NULL,
    term_number INT NOT NULL, -- 1, 2, 3
    term_name VARCHAR(50) NOT NULL, -- "Term 1", "Term 2", "Term 3"
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    is_current BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE CASCADE,
    UNIQUE KEY unique_term_per_year (academic_year_id, term_number)
);

-- 3. Exam Types Table (for the 3 main exams per term)
CREATE TABLE IF NOT EXISTS exam_types (
    id INT PRIMARY KEY AUTO_INCREMENT,
    type_name VARCHAR(50) NOT NULL UNIQUE, -- "Opener", "Mid Term", "End Term"
    type_code VARCHAR(10) NOT NULL UNIQUE, -- "OPN", "MID", "END"
    description TEXT,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 4. Enhanced Exams Table
CREATE TABLE IF NOT EXISTS exams_new (
    id INT PRIMARY KEY AUTO_INCREMENT,
    exam_name VARCHAR(100) NOT NULL,
    exam_type_id INT NOT NULL,
    grade_id INT NOT NULL, -- Links to cbc_grades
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
);

-- 5. Enhanced Exam Subjects (based on grade_subjects)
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
);

-- 6. Enhanced Student Results
CREATE TABLE IF NOT EXISTS student_exam_results_new (
    id INT PRIMARY KEY AUTO_INCREMENT,
    student_id INT NOT NULL,
    exam_id INT NOT NULL,
    subject_id INT NOT NULL,
    marks_obtained DECIMAL(5,2) NOT NULL,
    total_marks DECIMAL(5,2) NOT NULL,
    percentage DECIMAL(5,2) NOT NULL,
    grade VARCHAR(2) NOT NULL, -- CBC grades: 1, 2, 3, 4, 5, 6, 7
    remarks TEXT,
    teacher_id INT NULL, -- Who entered the marks
    entered_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES students(id),
    FOREIGN KEY (exam_id) REFERENCES exams_new(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id),
    FOREIGN KEY (teacher_id) REFERENCES teachers(id),
    UNIQUE KEY unique_student_exam_subject (student_id, exam_id, subject_id)
);

-- 7. Student Positions per Exam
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
);

-- Insert default data
INSERT IGNORE INTO exam_types (type_name, type_code, description, sort_order) VALUES
('Opener Exam', 'OPN', 'Beginning of term assessment', 1),
('Mid Term Exam', 'MID', 'Middle of term assessment', 2),
('End Term Exam', 'END', 'End of term assessment', 3);

-- Insert current academic year
INSERT IGNORE INTO academic_years (year_name, start_date, end_date, is_current) VALUES
('2026', '2026-01-01', '2026-12-31', TRUE);

-- Get the academic year ID
SET @year_id = (SELECT id FROM academic_years WHERE year_name = '2026');

-- Insert terms for 2026
INSERT IGNORE INTO terms (academic_year_id, term_number, term_name, start_date, end_date, is_current) VALUES
(@year_id, 1, 'Term 1', '2026-01-15', '2026-04-15', TRUE),
(@year_id, 2, 'Term 2', '2026-05-01', '2026-08-15', FALSE),
(@year_id, 3, 'Term 3', '2026-09-01', '2026-12-15', FALSE);