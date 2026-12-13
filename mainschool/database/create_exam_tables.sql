-- Create additional tables required for the exams management system

-- Exam Subjects Table - stores subject-specific configurations for each exam
CREATE TABLE IF NOT EXISTS exam_subjects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    exam_id INT NOT NULL,
    subject_id INT NOT NULL,
    total_marks DECIMAL(5,2) DEFAULT 100.00,
    pass_percentage DECIMAL(5,2) DEFAULT 50.00,
    duration_minutes INT DEFAULT 60,
    instructions TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    UNIQUE KEY unique_exam_subject (exam_id, subject_id),
    INDEX idx_exam_id (exam_id),
    INDEX idx_subject_id (subject_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Student Exam Results Table - stores individual student results for each subject
CREATE TABLE IF NOT EXISTS student_exam_results (
    id INT AUTO_INCREMENT PRIMARY KEY,
    exam_id INT NOT NULL,
    student_id INT NOT NULL,
    subject_id INT NOT NULL,
    marks_obtained DECIMAL(5,2),
    total_marks DECIMAL(5,2) DEFAULT 100.00,
    percentage DECIMAL(5,2),
    grade VARCHAR(5),
    remarks TEXT,
    teacher_id INT,
    marked_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE SET NULL,
    UNIQUE KEY unique_student_exam_subject (exam_id, student_id, subject_id),
    INDEX idx_exam_student (exam_id, student_id),
    INDEX idx_student_subject (student_id, subject_id),
    INDEX idx_percentage (percentage)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Grade Subjects Table - links subjects to grade levels (if not exists)
CREATE TABLE IF NOT EXISTS grade_subjects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    grade_level INT NOT NULL,
    subject_id INT NOT NULL,
    is_compulsory BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    UNIQUE KEY unique_grade_subject (grade_level, subject_id),
    INDEX idx_grade_level (grade_level),
    INDEX idx_subject_id (subject_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Exam Positions Table - stores calculated positions for students
CREATE TABLE IF NOT EXISTS exam_positions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    exam_id INT NOT NULL,
    student_id INT NOT NULL,
    total_marks DECIMAL(8,2),
    average_percentage DECIMAL(5,2),
    position INT,
    class_position INT,
    grade_position INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    UNIQUE KEY unique_exam_student_position (exam_id, student_id),
    INDEX idx_exam_position (exam_id, position),
    INDEX idx_student_exam (student_id, exam_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Exam Reports Table - stores generated reports and analysis
CREATE TABLE IF NOT EXISTS exam_reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    exam_id INT NOT NULL,
    report_type ENUM('class_summary', 'subject_analysis', 'student_performance', 'grade_comparison') NOT NULL,
    report_data JSON,
    generated_by INT,
    generated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
    FOREIGN KEY (generated_by) REFERENCES teachers(id) ON DELETE SET NULL,
    INDEX idx_exam_type (exam_id, report_type),
    INDEX idx_generated_at (generated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;