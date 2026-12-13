-- Subjects System Database Schema

-- Subjects table - stores all subjects in the school
CREATE TABLE IF NOT EXISTS subjects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subject_name VARCHAR(100) NOT NULL,
    subject_code VARCHAR(20) UNIQUE NOT NULL,
    description TEXT,
    is_core BOOLEAN DEFAULT TRUE COMMENT 'Core subjects are mandatory, elective are optional',
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_subject_code (subject_code),
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Grade Subjects table - assigns subjects to specific grades
CREATE TABLE IF NOT EXISTS grade_subjects (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Teacher Subject Assignments table - assigns teachers to teach specific subjects in specific classes
CREATE TABLE IF NOT EXISTS teacher_subject_assignments (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert some common CBC subjects
INSERT IGNORE INTO subjects (subject_name, subject_code, description, is_core) VALUES
('English', 'ENG', 'English Language and Literature', TRUE),
('Kiswahili', 'KIS', 'Kiswahili Language and Literature', TRUE),
('Mathematics', 'MATH', 'Mathematics', TRUE),
('Science and Technology', 'SCI', 'Integrated Science and Technology', TRUE),
('Social Studies', 'SS', 'Social Studies', TRUE),
('Creative Arts', 'CA', 'Creative Arts and Sports', TRUE),
('Religious Education', 'RE', 'Christian Religious Education', TRUE),
('Physical Education', 'PE', 'Physical Education and Sports', TRUE),
('Life Skills', 'LS', 'Life Skills Education', TRUE),
('Computer Studies', 'CS', 'Computer Studies and ICT', FALSE),
('French', 'FR', 'French Language', FALSE),
('German', 'GER', 'German Language', FALSE),
('Arabic', 'AR', 'Arabic Language', FALSE),
('Music', 'MUS', 'Music Education', FALSE),
('Art and Craft', 'ART', 'Art and Craft', FALSE);