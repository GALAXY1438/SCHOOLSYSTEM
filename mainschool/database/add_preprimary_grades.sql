-- Add Pre-Primary grades (PP1 and PP2) to CBC grades system

-- Insert PP1 and PP2 grades with negative grade numbers to maintain order
INSERT IGNORE INTO cbc_grades (grade_name, grade_number, description) VALUES
('PP1', -1, 'Pre-Primary 1 - Early childhood development'),
('PP2', 0, 'Pre-Primary 2 - Kindergarten preparation');

-- Update existing grades to ensure proper ordering
-- PP1 = -1, PP2 = 0, Grade 1 = 1, Grade 2 = 2, etc.