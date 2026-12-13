-- Create table for grade-specific subject settings
-- This allows the same subject to have different pass marks and total marks per grade

CREATE TABLE IF NOT EXISTS grade_subject_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    grade_id INT NOT NULL,
    subject_id INT NOT NULL,
    pass_mark INT DEFAULT 40,
    total_marks INT DEFAULT 100,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_grade_subject (grade_id, subject_id),
    FOREIGN KEY (grade_id) REFERENCES cbc_grades(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add index for faster lookups
CREATE INDEX idx_grade_id ON grade_subject_settings(grade_id);
CREATE INDEX idx_subject_id ON grade_subject_settings(subject_id);
