# Balance Carry Forward System - Complete Guide

## Overview
The Balance Carry Forward system automatically transfers unpaid fee balances from previous terms/years to the current term, ensuring accurate fee tracking across academic periods.

## Key Features

### 1. **Automatic Balance Tracking**
- Tracks unpaid balances from previous terms
- Clearly separates current term fees from previous balances
- Maintains complete audit trail

### 2. **Transparent Display**
- Previous balances shown separately on fee statements
- Highlighted in orange for easy identification
- Clear labeling: "Previous Balance (Carried Forward)"

### 3. **Safe Operation**
- Preview before carrying forward
- Can be run multiple times without duplication
- Only affects active students (alumni excluded)

## How It Works

### Scenario Example:

**Term 1, 2026:**
- Student John Doe
- Total Fees: KES 15,000
- Amount Paid: KES 10,000
- Balance: KES 5,000 (unpaid)

**Term 2, 2026 (After Carry Forward):**
- Previous Balance: KES 5,000 (from Term 1)
- Current Term Fees: KES 15,000 (Term 2 fees)
- Total Amount Due: KES 20,000
- Amount Paid: KES 0
- Total Balance: KES 20,000

**On Fee Statement:**
```
Previous Balance (Carried Forward): KES 5,000
Current Term Fees: KES 15,000
Amount Paid: KES 0
Total Balance: KES 20,000
```

## Setup Instructions

### Step 1: Run Database Setup
1. Open browser and navigate to:
   ```
   http://localhost/Humanresourse/sms/setup_balance_carryforward.php
   ```
2. This will:
   - Add `previous_balance` column to `student_fee_balances` table
   - Create `fee_balance_history` table for audit trail
   - Initialize existing records

### Step 2: Verify Setup
Check that you see:
- ✓ previous_balance column added
- ✓ fee_balance_history table created
- ✓ Existing records initialized

## Using the Carry Forward Feature

### Access the Feature
1. Go to **Finance** page
2. Click **"Carry Forward Balances"** button (orange button at top)

### Carry Forward Process

#### Step 1: Select Source Term
- Choose **From Academic Year** (e.g., 2026)
- Choose **From Term** (e.g., Term 1)
- Click **"Preview Students"**

#### Step 2: Review Preview
The system shows:
- Number of students with outstanding balances
- Total amount to be carried forward
- List of all affected students with their balances

Example Preview:
```
Found 45 students with outstanding balances totaling KES 225,000.00

Admission No. | Student Name      | Class      | Outstanding Balance
001          | John Doe          | Grade 3 A  | KES 5,000.00
002          | Jane Smith        | Grade 4 B  | KES 3,500.00
...
```

#### Step 3: Carry Forward
- Review the list carefully
- Click **"Carry Forward These Balances"**
- Confirm the action
- System processes all balances

#### Step 4: Confirmation
Success message shows:
```
Successfully carried forward balances for 45 students. 
Total amount: KES 225,000.00
```

## What Happens During Carry Forward

### For Each Student:

1. **System Checks:**
   - Is student active? (alumni excluded)
   - Does student have unpaid balance?
   - Does student have current term record?

2. **Balance Calculation:**
   ```
   Previous Balance = Unpaid amount from selected term
   Current Term Fees = Fee structure for current term
   Total Balance = Previous Balance + Current Term Fees
   ```

3. **Database Updates:**
   - Updates `student_fee_balances` table
   - Adds entry to `fee_balance_history` table
   - Records who carried forward and when

4. **Audit Trail Created:**
   - Student ID
   - From: Year & Term
   - To: Year & Term
   - Amount carried
   - Date and time
   - User who performed action

## Viewing Carried Forward Balances

### On Fee Statements
Parents and admins see:
```
┌─────────────────────────────────────────────┐
│ Previous Balance (Carried Forward)          │
│ KES 5,000.00                                │
├─────────────────────────────────────────────┤
│ Current Term Fees                           │
│ KES 15,000.00                               │
├─────────────────────────────────────────────┤
│ Amount Paid                                 │
│ KES 0.00                                    │
├─────────────────────────────────────────────┤
│ Total Balance                               │
│ KES 20,000.00                               │
└─────────────────────────────────────────────┘
```

### On Finance Dashboard
- Student Balances tab shows total balance (including previous)
- Reports include previous balances in calculations
- Print receipts show breakdown

## Important Notes

### ✅ Safe to Run Multiple Times
- System checks if balance already carried forward
- Won't duplicate amounts
- Updates existing records if needed

### ✅ Only Active Students
- Alumni (graduated) are automatically excluded
- Transferred students excluded
- Suspended students excluded

### ✅ Complete Audit Trail
Every carry forward action is logged:
- Who performed it
- When it was done
- Which term to which term
- Amount carried for each student

### ⚠️ Best Practices

1. **Always Preview First**
   - Check the list of students
   - Verify amounts are correct
   - Ensure you selected correct term

2. **Run at Term Start**
   - Best time: Beginning of new term
   - After fee structures are set
   - Before recording new payments

3. **Communicate with Parents**
   - Inform parents about carried balances
   - Explain previous term arrears
   - Provide updated fee statements

4. **Regular Reconciliation**
   - Check balance history regularly
   - Verify carried amounts match records
   - Investigate any discrepancies

## Database Tables

### student_fee_balances
```sql
- id
- student_id
- academic_year
- term
- total_fees (current term fees)
- amount_paid
- balance (total balance including previous)
- previous_balance (carried forward amount)
- last_updated
```

### fee_balance_history
```sql
- id
- student_id
- from_year
- from_term
- to_year
- to_term
- amount_carried
- carried_at
- carried_by (user_id)
- notes
```

## Troubleshooting

### Issue: No students showing in preview
**Cause:** No students have outstanding balances for selected term
**Solution:** Check different term or verify fee records

### Issue: Amounts seem incorrect
**Cause:** Fee structure might have changed
**Solution:** Verify fee structures for both terms

### Issue: Student balance not updating
**Cause:** Student might not be active
**Solution:** Check student status in Students page

### Issue: Duplicate balances
**Cause:** Shouldn't happen, but if it does:
**Solution:** Contact system administrator to check database

## Reports Including Previous Balances

All financial reports now include previous balances:

1. **Fee Balances Report**
   - Shows total balance (current + previous)
   - Can filter by grade/class

2. **Fee Collection Summary**
   - Includes previous balances in totals
   - Shows collection rate accurately

3. **Student Fee Statement**
   - Clearly separates previous from current
   - Shows complete payment history

4. **Grade Reports**
   - Aggregates all balances
   - Useful for grade-level analysis

## Benefits

### For School Administration
- ✓ Accurate fee tracking across terms
- ✓ No manual balance transfers needed
- ✓ Complete audit trail
- ✓ Better financial reporting

### For Parents
- ✓ Clear visibility of previous balances
- ✓ Understand total amount due
- ✓ See payment history
- ✓ Transparent fee breakdown

### For Accountants
- ✓ Automated process
- ✓ Reduced errors
- ✓ Easy reconciliation
- ✓ Historical tracking

## Support

For issues or questions:
1. Check this guide first
2. Verify database setup completed
3. Check student status (active/alumni)
4. Review audit trail in fee_balance_history table

## Summary

The Balance Carry Forward system ensures:
- **Accuracy**: No balances lost between terms
- **Transparency**: Clear display of previous vs current fees
- **Automation**: One-click process for all students
- **Audit**: Complete tracking of all carry forwards
- **Safety**: Preview before action, no duplicates

This system is essential for schools with term-based fee structures and ensures accurate financial tracking across academic periods.
