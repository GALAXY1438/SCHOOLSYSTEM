# Academic Year Management Guide

## 🎯 What Happens When the Academic Year Changes?

### Automatic Process

When you create a new academic year, the system **automatically creates 3 terms** (Term 1, Term 2, Term 3) for that year!

## 📋 How to Manage Academic Years

### Access the Page
Navigate to: `http://localhost/schoolmanagementsystem/sms/academic_year_management.php`

### Creating a New Academic Year

1. **Click "Create New Academic Year"** button
2. **Fill in the details:**
   - **Year Name**: e.g., "2027"
   - **Start Date**: e.g., January 1, 2027
   - **End Date**: e.g., December 31, 2027
   - **Set as Current**: Check this box if you want to make it the active year immediately

3. **Click "Create Year"**

### What Happens Automatically:
✅ **3 Terms are created automatically:**
- **Term 1**: First 4 months (e.g., Jan 15 - Apr 15)
- **Term 2**: Next 4 months (e.g., May 1 - Aug 15)
- **Term 3**: Remaining months (e.g., Sep 1 - Dec 15)

✅ If you checked "Set as Current":
- The new year becomes the current academic year
- Term 1 is automatically set as the current term
- All previous years/terms are marked as inactive

## 🔄 Switching Between Years

### Set a Different Year as Current
1. Find the year you want to activate
2. Click **"Set as Current"** button
3. The system will:
   - Mark that year as current
   - Set Term 1 of that year as current
   - Deactivate all other years/terms

### Change Current Term
1. Within the current academic year
2. Find the term you want to activate
3. Click **"Set as Current"** button under that term
4. Only one term can be current at a time

## 📊 Example Workflow

### Year 2026 → Year 2027 Transition

**Step 1: End of 2026**
- Current: 2026 - Term 3
- Students complete their exams
- Results are entered

**Step 2: Create 2027**
- Click "Create New Academic Year"
- Enter: Year Name = "2027"
- Start Date = 2027-01-01
- End Date = 2027-12-31
- ✅ Check "Set as current"
- Click "Create Year"

**Step 3: Automatic Setup**
- System creates:
  - 2027 - Term 1 (Jan 15 - Apr 15) ✓ Current
  - 2027 - Term 2 (May 1 - Aug 15)
  - 2027 - Term 3 (Sep 1 - Dec 15)

**Step 4: Start Using**
- Go to Exam Management
- Create exams for 2027 - Term 1
- All dropdowns now show the new terms!

## 🎓 Benefits

### 1. **No Manual Term Creation**
- You don't need to create terms one by one
- All 3 terms are created automatically

### 2. **Consistent Structure**
- Every year has exactly 3 terms
- Dates are calculated automatically

### 3. **Easy Switching**
- Switch between years with one click
- Switch between terms with one click

### 4. **Historical Data**
- All previous years remain in the system
- You can view old exam results anytime
- Just switch back to that year

## 📝 Important Notes

### Current Year vs Current Term
- **Current Year**: The academic year you're currently working in
- **Current Term**: The specific term within that year (Term 1, 2, or 3)

### Data Preservation
- Creating a new year doesn't delete old data
- All exam results, student records, etc. are preserved
- You can always switch back to view historical data

### Best Practice
- Create the new academic year **before** the current one ends
- This gives you time to set up classes, subjects, and exams
- Students can be promoted to new classes for the new year

## 🔗 Related Pages

- **Exam Management**: Create exams for specific terms
- **Student Promotion**: Move students to next grade/year
- **Fee Management**: Set fees for new academic year
- **Class Management**: Create classes for new year

## 🆘 Troubleshooting

### "No terms showing in exam creation"
→ Run: `setup_default_terms.php` or create a new academic year

### "Need to change term dates"
→ Currently requires database update. Feature coming soon!

### "Want to add Term 4"
→ Currently system supports 3 terms. Contact admin for customization.

## 📞 Need Help?

If you need to customize:
- Number of terms per year
- Term date calculations
- Academic year structure

Contact your system administrator.
