-- Create grade scales table for configurable grading
CREATE TABLE IF NOT EXISTS grade_scales (
    id INT AUTO_INCREMENT PRIMARY KEY,
    exam_id INT NULL,
    grade_letter VARCHAR(5) NOT NULL,
    min_percentage DECIMAL(5,2) NOT NULL,
    max_percentage DECIMAL(5,2) NOT NULL,
    description VARCHAR(100),
    is_default BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
    INDEX idx_exam_id (exam_id),
    INDEX idx_grade_letter (grade_letter),
    UNIQUE KEY unique_exam_grade (exam_id, grade_letter)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert default grade scale (global)
INSERT IGNORE INTO grade_scales (exam_id, grade_letter, min_percentage, max_percentage, description, is_default) VALUES
(NULL, 'A', 80.00, 100.00, 'Excellent', TRUE),
(NULL, 'B', 70.00, 79.99, 'Very Good', TRUE),
(NULL, 'C', 60.00, 69.99, 'Good', TRUE),
(NULL, 'D', 50.00, 59.99, 'Satisfactory', TRUE),
(NULL, 'E', 0.00, 49.99, 'Needs Improvement', TRUE);