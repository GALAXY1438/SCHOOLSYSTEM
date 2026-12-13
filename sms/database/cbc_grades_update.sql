-- Update classes table to support CBC grades and streams
ALTER TABLE classes 
ADD COLUMN grade_level VARCHAR(20) AFTER class_name,
ADD COLUMN stream_name VARCHAR(20) AFTER grade_level,
ADD COLUMN is_cbc BOOLEAN DEFAULT TRUE AFTER stream_name;

-- Update class_name to be more descriptive
ALTER TABLE classes 
MODIFY COLUMN class_name VARCHAR(100) NOT NULL;

-- Add index for better performance
ALTER TABLE classes 
ADD INDEX idx_grade_stream (grade_level, stream_name);

-- Insert sample CBC grades if table is empty
INSERT IGNORE INTO classes (class_name, grade_level, stream_name, capacity, academic_year, is_cbc) VALUES
('Grade 1 - Red Stream', 'Grade 1', 'Red', 35, '2026', TRUE),
('Grade 1 - Blue Stream', 'Grade 1', 'Blue', 35, '2026', TRUE),
('Grade 2 - Green Stream', 'Grade 2', 'Green', 35, '2026', TRUE),
('Grade 2 - Yellow Stream', 'Grade 2', 'Yellow', 35, '2026', TRUE),
('Grade 3 - Purple Stream', 'Grade 3', 'Purple', 35, '2026', TRUE),
('Grade 4 - Orange Stream', 'Grade 4', 'Orange', 35, '2026', TRUE),
('Grade 5 - Silver Stream', 'Grade 5', 'Silver', 35, '2026', TRUE),
('Grade 6 - Gold Stream', 'Grade 6', 'Gold', 35, '2026', TRUE),
('Grade 7 - Diamond Stream', 'Grade 7', 'Diamond', 40, '2026', TRUE),
('Grade 8 - Platinum Stream', 'Grade 8', 'Platinum', 40, '2026', TRUE),
('Grade 9 - East Stream', 'Grade 9', 'East', 40, '2026', TRUE),
('Grade 10 - West Stream', 'Grade 10', 'West', 40, '2026', TRUE),
('Grade 11 - North Stream', 'Grade 11', 'North', 40, '2026', TRUE),
('Grade 12 - South Stream', 'Grade 12', 'South', 40, '2026', TRUE);