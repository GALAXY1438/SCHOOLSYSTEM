# Automatic Fee Balance Assignment & Reporting

## Overview
Implemented automatic fee balance assignment when creating students and comprehensive fee balance reporting that excludes alumni.

## Changes Made

### 1. Automatic Fee Balance Assignment
**File:** `sms/students.php`

When a new student is created, the system now automatically:
1. Gets the student's grade level from their assigned class
2. Determines if they are boarding or day scholar
3. Fetches the current academic year and term
4. Looks up the fee structure for that grade and boarding status
5. Creates an initial fee balance record with:
   - Total fees from fee structure
   - Amount paid: 0
   - Balance: Total fees

**Benefits:**
- No manual fee balance entry needed
- Consistent fee assignment based on grade and boarding status
- Immediate fee tracking from student admission

### 2. Alumni Exclusion from Student Lists
**File:** `sms/students.php`

Updated student queries to filter by status:
- Active students: `status = 'active'`
- Alumni: `status = 'graduated'`
- Transferred: `status = 'transferred'`
- Suspended: `status = 'suspended'`

**Status Filter Tabs:**
- Active Students - Currently enrolled
- Alumni (Graduated) - Grade 9+ graduates
- Transferred - Students who moved to other schools
- Suspended - Suspended students

### 3. Fee Balances Report
**File:** `sms/print_fee_balances.php`

New comprehensive report showing:
- All active students (alumni excluded)
- Fee balances by grade
- Filterable by grade and class
- Summary statistics
- Printable format

**Features:**
- Filter by grade or class
- Shows: Admission number, name, class, type, total fees, paid, balance
- Grouped by grade level
- Grand totals at bottom
- Professional print layout with school header
- Summary cards showing totals

**Access:** Finance → Print Fee Balances button

## How It Works

### When Creating a Student:

1. **Fill Student Form** including:
   - Class (determines grade level)
   - Student Type (Day Scholar/Boarding)

2. **System Automatically:**
   ```
   - Gets grade level from class
   - Checks if boarding or day scholar
   - Finds fee structure for that combination
   - Creates fee balance record
   ```

3. **Result:**
   - Student has immediate fee balance
   - Balance = Total fees (no payments yet)
   - Ready for payment recording

### Fee Structure Requirements:

For automatic assignment to work, you must have fee structures set up in:
**Finance → Fee Structures**

Create structures for:
- Each grade level (PP1, PP2, Grade 1-9)
- Both boarding and day scholar options
- Current academic year

Example:
```
Grade 1 - Day Scholar - 2026: KES 15,000
Grade 1 - Boarding - 2026: KES 45,000
Grade 2 - Day Scholar - 2026: KES 16,000
Grade 2 - Boarding - 2026: KES 46,000
...
```

### Viewing Fee Balances:

**Option 1: Finance Page**
- Go to Finance → Student Balances tab
- View individual student balances
- Record payments

**Option 2: Print Report**
- Go to Finance → Click "Print Fee Balances"
- Filter by grade or class
- View summary statistics
- Print for records

## Important Notes

### Alumni Are Excluded
- Alumni (graduated students) do NOT appear in:
  - Active student lists
  - Fee balance reports
  - Payment recording
  - Class registers

- Alumni CAN be viewed in:
  - Students → Alumni (Graduated) tab
  - Historical records
  - Reports specifically for alumni

### Fee Balance Logic
```
Total Fees = From fee structure
Amount Paid = Sum of all payments
Balance = Total Fees - Amount Paid
```

### When Students Are Promoted
- Grade 1-8: Move to next grade, fees updated for new grade
- Grade 9: Marked as graduated (alumni), excluded from active lists

## Usage Examples

### Example 1: New Student Admission
```
1. Add student: John Doe
2. Class: Grade 3 East
3. Type: Day Scholar
4. System finds: Grade 3 Day Scholar = KES 18,000
5. Creates balance: Total: 18,000, Paid: 0, Balance: 18,000
```

### Example 2: Boarding Student
```
1. Add student: Jane Smith
2. Class: Grade 5 West
3. Type: Boarding
4. System finds: Grade 5 Boarding = KES 55,000
5. Creates balance: Total: 55,000, Paid: 0, Balance: 55,000
```

### Example 3: Print Report
```
1. Go to Finance
2. Click "Print Fee Balances"
3. Filter: Grade 4
4. See all Grade 4 students with balances
5. Print for bursar/accountant
```

## Troubleshooting

### Student Has No Fee Balance
**Cause:** No fee structure exists for that grade/type combination
**Solution:** Create fee structure in Finance → Fee Structures

### Wrong Fee Amount Assigned
**Cause:** Fee structure has incorrect amount
**Solution:** Update fee structure, manually adjust student balance

### Alumni Appearing in Reports
**Cause:** Student status not set to 'graduated'
**Solution:** Check student status in database, should be 'graduated' not 'active'

## Database Tables Used

- `students` - Student records with status field
- `classes` - Class information with grade_level
- `fee_structure` - Fee amounts by grade and boarding status
- `student_fee_balances` - Individual student fee balances
- `fee_payments` - Payment records
- `academic_years` - Current academic year
- `terms` - Current term

## Benefits

1. **Efficiency** - No manual fee entry when admitting students
2. **Accuracy** - Fees based on official fee structure
3. **Consistency** - All students in same grade/type get same fees
4. **Reporting** - Easy to print and track all balances
5. **Alumni Management** - Clear separation of active vs graduated students
6. **Audit Trail** - Complete fee history for each student
