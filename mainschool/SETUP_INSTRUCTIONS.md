# Setup Instructions for Fee Balance System

## Important: Run These Scripts in Order

You need to run these setup scripts to enable the balance carry forward system:

### Step 1: Create Fee Balance Tables
**Run this first:** `http://localhost/Humanresourse/sms/setup_fee_balances_table.php`

This will:
- Create `student_fee_balances` table
- Create `fee_balance_history` table
- Populate with existing student data

### Step 2: Add Previous Balance Column
**Run this second:** `http://localhost/Humanresourse/sms/setup_balance_carryforward.php`

This will:
- Add `previous_balance` column to track carried forward balances
- Initialize existing records

### Step 3: Use the System
After running both scripts, you can:
1. Go to Finance page
2. Click "Carry Forward Balances" button
3. Select previous term and carry forward unpaid balances

## Fee Components System

The Fee Components tab now supports full CRUD operations:

### Adding Fee Components
1. Go to Finance → Fee Components tab
2. Select Grade Level and Student Type
3. Enter all fee components:
   - Tuition Fee
   - Boarding Fee
   - Transport Fee
   - Lunch Fee
   - Activity Fee
   - Exam Fee
   - Library Fee
   - Other Fees
4. Select Academic Year and Term
5. Click "Save Fee Structure"

### Editing Fee Components
1. Click the orange "Edit" button on any fee structure
2. Form will populate with existing data
3. Modify the values
4. Click "Save Fee Structure" to update

### Deleting Fee Components
1. Click the red "Delete" button on any fee structure
2. Confirm the deletion
3. Structure will be removed

## Notes

- The system uses the `fee_structures` table (plural) with all fee components
- Each structure is unique per: Grade + Student Type + Academic Year + Term
- Updating an existing structure will overwrite the previous values
- Alumni students are automatically excluded from fee balance reports
- Previous balances are tracked separately and highlighted in orange on fee statements
