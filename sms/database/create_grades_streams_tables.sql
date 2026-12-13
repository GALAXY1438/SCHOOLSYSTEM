-- Create separate tables for CBC grades and streams management

-- CBC Grades table
CREATE TABLE IF NOT EXISTS cbc_grades (
    id INT AUTO_INCREMENT PRIMARY KEY,
    grade_name VARCHAR(20) NOT NULL UNIQUE,
    grade_number INT NOT NULL UNIQUE,
    description TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- CBC Streams table
CREATE TABLE IF NOT EXISTS cbc_streams (
    id INT AUTO_INCREMENT PRIMARY KEY,
    stream_name VARCHAR(20) NOT NULL UNIQUE,
    stream_color VARCHAR(7) DEFAULT '#1976d2',
    description TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Insert default CBC grades
INSERT IGNORE INTO cbc_grades (grade_name, grade_number, description) VALUES
('Grade 1', 1, 'First grade of primary education'),
('Grade 2', 2, 'Second grade of primary education'),
('Grade 3', 3, 'Third grade of primary education'),
('Grade 4', 4, 'Fourth grade of primary education'),
('Grade 5', 5, 'Fifth grade of primary education'),
('Grade 6', 6, 'Sixth grade of primary education'),
('Grade 7', 7, 'Seventh grade - Junior Secondary'),
('Grade 8', 8, 'Eighth grade - Junior Secondary'),
('Grade 9', 9, 'Ninth grade - Junior Secondary'),
('Grade 10', 10, 'Tenth grade - Senior Secondary'),
('Grade 11', 11, 'Eleventh grade - Senior Secondary'),
('Grade 12', 12, 'Twelfth grade - Senior Secondary');

-- Insert default streams
INSERT IGNORE INTO cbc_streams (stream_name, stream_color, description) VALUES
('Red', '#f44336', 'Red stream for class organization'),
('Blue', '#2196f3', 'Blue stream for class organization'),
('Green', '#4caf50', 'Green stream for class organization'),
('Yellow', '#ffeb3b', 'Yellow stream for class organization'),
('Purple', '#9c27b0', 'Purple stream for class organization'),
('Orange', '#ff9800', 'Orange stream for class organization'),
('Pink', '#e91e63', 'Pink stream for class organization'),
('Cyan', '#00bcd4', 'Cyan stream for class organization'),
('East', '#795548', 'East stream for class organization'),
('West', '#607d8b', 'West stream for class organization'),
('North', '#3f51b5', 'North stream for class organization'),
('South', '#009688', 'South stream for class organization');