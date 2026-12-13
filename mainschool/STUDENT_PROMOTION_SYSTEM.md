# Student Promotion & Graduation System - Complete

## Overview
Added a comprehensive student promotion system that allows administrators to promote students from one grade to the next at the end of the academic year, or graduate Grade 12 students.

## Location
**File:** `sms/classes.php`
**Tab:** "Student Promotion" (4th tab)

## Features

### 1. Promotion Interface
- Clean, user-friendly interface for bulk student promotion
- Warning message about the irreversible nature of the action
- Form with grade selection and academic year selection
- Real-time preview of promotion details

### 2. Promotion Preview
- Shows current grade
- Displays number of students to be promoted
- Shows next grade level
- Updates dynamically when grade is selected

### 3. Promotion Logic
- **PP1 → PP2**: Pre-primary progression
- **PP2 → Grade 1**: Transition to primary
- **Grade 1-11 → Next Grade**: Standard progression
- **Grade 12 → Graduated**: Marks students as graduated

### 4. Smart Class Assignment
- Automatically finds or creates classes in the next grade
- Maintains stream assignments (e.g., Stream A students stay in Stream A)
- Handles multiple streams within a grade

### 5. Safety Features
- Confirmation dialog before promotion
- Transaction-based database updates (all or nothing)
- Error handling and rollback on failure
- Clear success/failure messages

## How It Works

### Promotion Process
1. Admin selects the grade to promote (e.g., Grade 5)
2. Selects the academic year being completed
3. System shows preview:
   - Current grade
   - Number of students
   - Next grade destination
4. Admin confirms the promotion
5. System:
   - Finds all active students in that grade
   - Determines next grade level
   - Updates each student's class to next grade (same stream)
   - For Grade 12: marks students as "graduated"

### Database Changes
- Updates `students.class_id` to new class in next grade
- For Grade 12: Updates `students.status` to 'graduated'
- Maintains all other student data (admission number, etc.)

## Grade Progression Rules

| Current Grade | Next Grade | Action |
|--------------|------------|---------|
| PP1 | PP2 | Promote |
| PP2 | Grade 1 | Promote |
| Grade 1 | Grade 2 | Promote |
| Grade 2 | Grade 3 | Promote |
| ... | ... | ... |
| Grade 11 | Grade 12 | Promote |
| Grade 12 | Graduated | Mark as graduated |

## Prerequisites

### Before Promoting Students:
1. **Next grade must exist** in CBC Grades
2. **Classes must be created** for the next grade level
3. **Streams should match** between current and next grade
4. **Academic year** should be properly set up

### Example Setup:
If promoting Grade 5 students:
- Grade 6 must exist in CBC Grades
- Grade 6 classes must be created (e.g., Grade 6 Stream A, Grade 6 Stream B)
- Students in Grade 5 Stream A will move to Grade 6 Stream A

## User Interface

### Promotion Tab Components:
1. **Warning Banner**: Yellow alert about irreversible action
2. **Promotion Form**:
   - Grade dropdown (all grades)
   - Academic year dropdown
   - Preview section (shows after selection)
3. **Action Buttons**:
   - Reset: Clears the form
   - Promote Students: Executes the promotion
4. **Promotion History**: Placeholder for future feature

### Preview Display:
```
┌─────────────────────────────────────────────┐
│ Promotion Preview                            │
├─────────────────────────────────────────────┤
│ Current Grade: Grade 5                       │
│ Students to Promote: 120                     │
│ Next Grade: Grade 6                          │
└─────────────────────────────────────────────┘
```

## Technical Implementation

### AJAX Endpoint
- **URL**: `classes.php?ajax=get_promotion_preview&grade_id=X`
- **Response**: JSON with student count
- **Purpose**: Real-time preview without page reload

### JavaScript Functions
- `loadPromotionPreview()`: Fetches and displays preview
- `confirmPromotion()`: Shows confirmation dialog
- `resetPromotionForm()`: Resets the form

### PHP Backend
- **Action**: `promote_students`
- **Method**: POST
- **Transaction**: Yes (ensures data integrity)
- **Error Handling**: Try-catch with rollback

## Success Messages

### Promotion Success:
```
✓ 120 students promoted from Grade 5 to Grade 6!
```

### Graduation Success:
```
✓ 45 students graduated from Grade 12!
```

### Error Messages:
```
✗ Error promoting students: Next grade not found. Please create the next grade level first.
✗ Error promoting students: Please select both grade and academic year.
```

## Future Enhancements (Optional)

1. **Promotion History**:
   - Log all promotions with date, user, and details
   - Display recent promotions in the history section
   - Allow viewing promotion details

2. **Selective Promotion**:
   - Promote specific students only
   - Hold back students who didn't meet requirements
   - Bulk select/deselect students

3. **Promotion Reports**:
   - Generate promotion summary report
   - Export list of promoted students
   - Print promotion certificates

4. **Automatic Promotion**:
   - Schedule promotions for specific date
   - Auto-promote based on academic year end
   - Email notifications to parents

5. **Rollback Feature**:
   - Undo recent promotions
   - Restore students to previous grade
   - Audit trail of changes

## Notes

- **Irreversible**: Promotions cannot be easily undone (requires manual database changes)
- **Backup Recommended**: Take database backup before mass promotions
- **Test First**: Test with a small grade before promoting entire school
- **Stream Matching**: Ensure next grade has matching streams
- **Class Capacity**: Check class capacity before promotion
- **Status**: Only promotes students with status = 'active'

## Security

- Requires super_admin role
- Login authentication required
- SQL injection protection (prepared statements)
- Transaction-based updates
- Confirmation dialog before execution

## Database Tables Used

- `students` - Student records (class_id, status updated)
- `classes` - Class assignments
- `cbc_grades` - Grade definitions
- `academic_years` - Academic year tracking

## Access

**URL**: `http://localhost/Humanresourse/sms/classes.php?tab=promotion`
**Or**: Click "Student Promotion" tab in Classes page
