-- Update teachers table structure for SMS system
-- Remove HR-related fields and add phone field

-- Add phone column if it doesn't exist
ALTER TABLE teachers 
ADD COLUMN IF NOT EXISTS phone VARCHAR(20) AFTER teacher_id;

-- Rename subject to subject_specialization for consistency
ALTER TABLE teachers 
CHANGE COLUMN subject subject_specialization VARCHAR(100);

-- Remove HR-related columns that should be in HR system
ALTER TABLE teachers 
DROP COLUMN IF EXISTS experience_years,
DROP COLUMN IF EXISTS joining_date,
DROP COLUMN IF EXISTS salary,
DROP COLUMN IF EXISTS address,
DROP COLUMN IF EXISTS emergency_contact,
DROP COLUMN IF EXISTS national_id;

-- Final teachers table structure should be:
-- id, user_id, teacher_id, phone, subject_specialization, qualification