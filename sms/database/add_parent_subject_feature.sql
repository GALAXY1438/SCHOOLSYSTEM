-- Add Parent Subject Feature
-- This allows core subjects to be divided into multiple components
-- Example: English (parent) → English Composition, English Grammar, English Literature (children)

-- Add parent_subject_id column to subjects table
ALTER TABLE subjects 
ADD COLUMN parent_subject_id INT NULL AFTER subject_code,
ADD COLUMN display_order INT DEFAULT 0 AFTER parent_subject_id,
ADD COLUMN show_in_report_card BOOLEAN DEFAULT TRUE COMMENT 'Whether to show this subject separately in report cards',
ADD FOREIGN KEY (parent_subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
ADD INDEX idx_parent_subject (parent_subject_id);

-- Update existing subjects to ensure they can be parents
-- No changes needed for existing data, they will have parent_subject_id = NULL (meaning they are parent subjects)

-- Example: How to create subject components
-- First, create the parent subject (if not exists):
-- INSERT INTO subjects (subject_name, subject_code, description, is_core) 
-- VALUES ('English', 'ENG', 'English Language', TRUE);

-- Then, create the child subjects:
-- INSERT INTO subjects (subject_name, subject_code, parent_subject_id, description, is_core, display_order) 
-- VALUES 
-- ('English Composition', 'ENG-COMP', 1, 'English Composition and Writing', TRUE, 1),
-- ('English Grammar', 'ENG-GRAM', 1, 'English Grammar and Usage', TRUE, 2),
-- ('English Literature', 'ENG-LIT', 1, 'English Literature and Reading', TRUE, 3);

-- Notes:
-- 1. Parent subjects (parent_subject_id = NULL) are the main subjects
-- 2. Child subjects (parent_subject_id != NULL) are components of the parent
-- 3. Both parent and child can be marked as is_core = TRUE
-- 4. display_order determines the order of child subjects under their parent
-- 5. show_in_report_card determines if the subject appears separately in reports
-- 6. In exam cards, you can choose to show either:
--    - Only parent subject (aggregated marks)
--    - All child subjects separately
--    - Both parent and children
