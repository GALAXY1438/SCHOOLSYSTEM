# Import/Export Students Feature - Complete Guide

## ✅ Features Added

### 1. Export Students Button
- Location: Students Management page (top right)
- Exports all students to CSV file
- Includes: Admission number, names, gender, DOB, class, parents, contact info

### 2. Import Students Button
- Location: Students Management page (top right)
- Imports students from CSV file
- Automatically creates parent accounts
- Links students to parents

### 3. Sample CSV Template
- Pre-filled with 24 Grade 9 students (6 per stream)
- Randomized parent names and phone numbers
- Uses only the 4 phone numbers you provided

## 📥 How to Import Students

### Step 1: Download Template
1. Go to Students Management page
2. Click "Import" button
3. Click "Download Sample CSV Template"
4. Save the file

### Step 2: Edit Template (Optional)
- Open the CSV file in Excel or any spreadsheet program
- Modify student data as needed
- Add more students following the same format
- Save as CSV

### Step 3: Upload File
1. Click "Import" button again
2. Click "Choose File" and select your CSV
3. Check "Skip duplicate admission numbers" (recommended)
4. Click "Import Students"

### Step 4: Review Results
- Success message shows: Imported, Skipped, Errors
- Check Students list to verify import

## 📤 How to Export Students

1. Go to Students Management page
2. Click "Export" button
3. CSV file downloads automatically
4. File name: `students_export_YYYY-MM-DD.csv`

## 📋 Sample Data Included

### Grade 9 Students (24 total)
- 6 students per stream (4 streams)
- Mixed gender (Male/Female)
- Ages: 13-14 years (born in 2010)
- Randomized Kenyan names

### Parent Phone Numbers (Randomized)
- 0790554926
- 0706039116
- 0704887377
- 0702361603

### Class IDs
- Stream 1: class_id = 1
- Stream 2: class_id = 2
- Stream 3: class_id = 3
- Stream 4: class_id = 4

## 📝 CSV Format

```csv
admission_number,first_name,last_name,gender,date_of_birth,class_id,parent_name,parent_phone,parent_email,address,status
G9-001,John,Kamau,Male,2010-03-15,1,Mary Wanjiru,0790554926,mary.wanjiru@email.com,Nairobi,active
```

### Required Fields
- admission_number
- first_name
- last_name
- gender
- date_of_birth
- class_id
- parent_name
- parent_phone

### Optional Fields
- parent_email
- address
- status (defaults to 'active')

## 🔧 Features

### Automatic Parent Creation
- Creates parent user account if doesn't exist
- Default password: `parent123`
- Links student to parent automatically
- Handles multiple students per parent

### Duplicate Handling
- Checks admission numbers
- Skips duplicates if checkbox checked
- Shows error if duplicates not allowed

### Error Handling
- Validates CSV format
- Checks required fields
- Reports errors by row number
- Transaction rollback on failure

## 📊 Import Results

After import, you'll see:
```
Import completed!
Imported: 24
Skipped: 0
Errors: 0
```

## 🎯 Use Cases

### 1. Bulk Student Registration
- Import entire class at once
- Save time vs manual entry
- Ensure data consistency

### 2. Data Migration
- Move from another system
- Export from old system
- Import to new system

### 3. Backup & Restore
- Export students regularly
- Keep backup copies
- Restore if needed

## ⚠️ Important Notes

1. **Class IDs**: Make sure class_id matches your classes table
2. **Phone Format**: Use format 07XXXXXXXX or 01XXXXXXXX
3. **Date Format**: Use YYYY-MM-DD (e.g., 2010-03-15)
4. **Gender**: Use "Male" or "Female"
5. **Status**: Use "active" or "inactive"

## 🔒 Security

- Only Super Admin can import/export
- Parent passwords are hashed
- Duplicate checks prevent conflicts
- Transaction ensures data integrity

## 📁 Files Created

1. `sample_students_import.csv` - Template with 24 students
2. `import_students.php` - Import handler
3. Updated `students.php` - Added Import/Export buttons

## 🚀 Quick Start

1. Click "Import" button
2. Download template
3. Click "Import" again
4. Upload template (no changes needed)
5. Click "Import Students"
6. Done! 24 Grade 9 students added

All students will have parents linked with the 4 phone numbers you provided!
