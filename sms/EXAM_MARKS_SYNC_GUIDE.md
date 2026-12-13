# Exam Marks Sync Guide

## Problem
When you set "out of" marks in Subject Settings for a grade (e.g., Kiswahili out of 20, Mathematics out of 50), but the exam was created BEFORE these settings were configured, the Key Results page shows different "out of" values (usually 100.00 for all subjects).

## Why This Happens
When an exam is created, it copies the subject marks into the `exam_subjects_new` table. If you create the exam before configuring Subject Settings, it uses default values (100 marks). Even after you configure Subject Settings, the existing exam still has the old values stored.

## Solution: Sync Exam Marks

### Option 1: Quick Sync Button (Recommended)
1. Go to **Exam Management** page (`new_exams.php`)
2. Find the exam you want to update
3. Click the **"Sync Marks"** button (blue button with sync icon)
4. Confirm the sync operation
5. The exam will now use the marks from Subject Settings

### Option 2: Dedicated Sync Page
1. Go to `sms/sync_exam_marks_with_settings.php`
2. You'll see all your exams listed
3. Click **"Sync Marks"** for each exam you want to update
4. The page shows how many subjects were updated

## What Gets Updated
- **Total Marks**: Updated from `grade_subject_settings.total_marks`
- **Pass Percentage**: Updated from `grade_subject_settings.pass_mark`

## Important Notes
1. **Only affects exams**: This only updates the exam configuration, not student results
2. **Grade-specific**: Only subjects with custom settings in `grade_subject_settings` are updated
3. **Safe operation**: Existing student results are preserved
4. **Automatic for new exams**: New exams created after configuring Subject Settings will automatically use the correct marks

## Workflow Recommendation
1. **First**: Configure Subject Settings for each grade
   - Go to Academic Configuration → Subject Settings
   - Select a grade
   - Set custom marks for each subject
   
2. **Then**: Create exams
   - New exams will automatically use the configured marks
   
3. **If needed**: Sync old exams
   - Use the Sync Marks button for exams created before configuration

## Example
**Before Sync:**
- Kiswahili: out of 100 (default)
- Mathematics: out of 100 (default)
- English: out of 100 (default)

**After Configuring Subject Settings:**
- Kiswahili: 20 marks, 40% pass
- Mathematics: 50 marks, 50% pass
- English: 30 marks, 45% pass

**After Sync:**
- Exam now shows correct "out of" marks
- Key Results page displays: "Kiswahili (out of 20)", "Mathematics (out of 50)", etc.

## Technical Details
- **Table**: `exam_subjects_new`
- **Columns Updated**: `total_marks`, `pass_percentage`
- **Source**: `grade_subject_settings` table
- **Match Criteria**: `grade_id` + `subject_id`
