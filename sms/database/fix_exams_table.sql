-- Fix exams table structure to match exams.php requirements
-- Add missing columns that are expected by the exams management system

-- Add class_id column if it doesn't exist
ALTER TABLE exams 
ADD COLUMN IF NOT EXISTS class_id INT AFTER exam_type,
ADD COLUMN IF NOT EXISTS subject_id INT AFTER class_id,
ADD COLUMN IF NOT EXISTS exam_date DATE AFTER subject_id,
ADD COLUMN IF NOT EXISTS total_marks DECIMAL(5,2) DEFAULT 100.00 AFTER exam_date,
ADD COLUMN IF NOT EXISTS duration_minutes INT DEFAULT 60 AFTER total_marks,
ADD COLUMN IF NOT EXISTS instructions TEXT AFTER duration_minutes,
ADD COLUMN IF NOT EXISTS status ENUM('scheduled', 'ongoing', 'completed', 'cancelled') DEFAULT 'scheduled' AFTER instructions,
ADD COLUMN IF NOT EXISTS created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP AFTER status;

-- Add foreign key constraints if they don't exist
-- Note: We'll handle this separately to avoid errors if constraints already exist

-- Add indexes for better performance
CREATE INDEX IF NOT EXISTS idx_exam_date ON exams(exam_date);
CREATE INDEX IF NOT EXISTS idx_status ON exams(status);
CREATE INDEX IF NOT EXISTS idx_class_id ON exams(class_id);

-- Update exam_type enum to match the expected values
ALTER TABLE exams MODIFY COLUMN exam_type ENUM('CAT', 'Mid Term', 'End Term', 'Mock', 'KCPE', 'Other') NOT NULL;