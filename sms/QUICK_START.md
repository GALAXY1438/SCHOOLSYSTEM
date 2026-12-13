# Quick Start Guide - Fee System

## 🚀 Get Started in 3 Steps

### Step 1: Check System Status
Visit: `http://localhost/Humanresourse/sms/check_system_status.php`

This shows you:
- Which tables exist
- What data you have
- What needs to be set up

### Step 2: Run Setup (if needed)
Visit: `http://localhost/Humanresourse/sms/setup_guide.php`

Follow the visual guide to:
1. Create fee balance tables
2. Add previous balance column

### Step 3: Start Using
Go to: `http://localhost/Humanresourse/sms/finance.php?tab=components`

Now you can:
- Add fee structures with all components
- Edit existing structures
- Delete structures
- Carry forward balances

## 📋 Common Tasks

### Add Fee Structure
1. Finance → Fee Components tab
2. Select Grade and Student Type
3. Enter all fee amounts
4. Select Year and Term
5. Click Save

### Edit Fee Structure
1. Find structure in table
2. Click orange Edit button
3. Form fills with data
4. Modify values
5. Click Save

### Delete Fee Structure
1. Find structure in table
2. Click red Delete button
3. Confirm deletion

### Carry Forward Balances
1. Finance page → "Carry Forward Balances" button
2. Select previous term
3. Preview balances
4. Confirm to execute

## 🔧 Troubleshooting

### Error: "Table student_fee_balances doesn't exist"
**Solution:** Run `setup_fee_balances_table.php`

### Error: "Column grade_level not found"
**Solution:** Already fixed! Just refresh the page.

### Can't add fee components
**Solution:** Make sure you've run both setup scripts first.

### Previous balances not showing
**Solution:** Run `setup_balance_carryforward.php` to add the column.

## 📁 Important Files

- `finance.php` - Main finance dashboard
- `setup_guide.php` - Visual setup wizard
- `check_system_status.php` - System status checker
- `carry_forward_balances.php` - Balance carry forward tool
- `FEE_SYSTEM_FIXES_SUMMARY.md` - Complete documentation

## ✅ What's Fixed

✓ Database query errors (line 306)
✓ Fee Components CRUD functionality
✓ Edit and delete buttons now work
✓ Proper table structure (fee_structures)
✓ Balance carry forward system
✓ Previous balance tracking
✓ Alumni exclusion from reports

## 🎯 Key Features

- **8 Fee Components:** Tuition, Boarding, Transport, Lunch, Activity, Exam, Library, Other
- **Full CRUD:** Add, Edit, Delete fee structures
- **Balance Tracking:** Automatic carry forward of unpaid balances
- **Audit Trail:** Complete history of all operations
- **Reports:** Generate by school, grade, or student
- **Smart Filtering:** Exclude alumni automatically

## 💡 Tips

- Each structure is unique per: Grade + Type + Year + Term
- Editing updates the existing record (no duplicates)
- Previous balances show in orange on statements
- Alumni are automatically excluded from reports
- Fee structures apply to new students automatically

## 🆘 Need Help?

1. Check `FEE_SYSTEM_FIXES_SUMMARY.md` for detailed info
2. Run `check_system_status.php` to diagnose issues
3. Visit `setup_guide.php` for step-by-step setup
4. Read `BALANCE_CARRYFORWARD_GUIDE.md` for balance system details
