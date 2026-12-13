# Subject Components Feature - User Guide

## Overview
This feature allows you to divide CORE subjects into multiple components while maintaining them as a single subject group.

## Example Scenario
**English (CORE Subject)** can be divided into:
- English Composition
- English Grammar
- English Literature

All three components are CORE and mandatory, but they can be graded separately while still being part of the main English subject.

## How to Use

### Step 1: Create the Parent Subject
1. Go to Subjects Management
2. Click "Add Subject"
3. Fill in:
   - Subject Name: English
   - Subject Code: ENG
   - Description: English Language
   - Check "Core Subject"
   - Leave "Parent Subject" as "None"
4. Click "Add Subject"

### Step 2: Create Component Subjects
1. Click "Add Subject" again
2. Fill in:
   - Subject Name: English Composition
   - Subject Code: ENG-COMP
   - Parent Subject: Select "English (ENG)"
   - Display Order: 1
   - Description: English Composition and Writing
   - Check "Core Subject"
   - Check "Show separately in report cards"
3. Click "Add Subject"

Repeat for other components:
- English Grammar (ENG-GRAM, order 2)
- English Literature (ENG-LIT, order 3)

## Features

### Visual Indication
- Parent subjects appear normally
- Component subjects are indented with an arrow (→)
- Component subjects show "Component of: [Parent Name]"
- Parent subjects show component count

### Display Options
- **Show in Report Card**: If checked, component appears separately in reports
- **Display Order**: Controls the order of components (0 = first)

### Exam Cards
Components can be displayed in exam cards either:
1. Separately (each component with its own marks)
2. Combined under parent (aggregated marks)
3. Both (parent total + component breakdown)

## Benefits
1. Maintain subject organization
2. Grade components separately
3. Generate detailed reports
4. Track student performance per component
5. Flexible reporting options

## Notes
- Only parent subjects (no parent_subject_id) can have components
- Components inherit CORE status from parent
- Deleting a parent deletes all components (CASCADE)
- Components can be assigned to grades independently
