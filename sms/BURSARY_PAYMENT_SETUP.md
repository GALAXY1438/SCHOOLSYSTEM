# Bursary Payment Method Setup

## Overview
Added "Bursary" as a payment method option for fee payments. This allows schools to track bursary/scholarship payments separately from other payment methods.

## Changes Made

### 1. Updated Finance Page
**File:** `sms/finance.php`
- Added "Bursary" option to the payment method dropdown when recording fee payments

### 2. Database Migration Script
**File:** `sms/add_bursary_payment_method.php`
- Created script to update the `fee_payments` table
- Updates `payment_method` column to include 'Bursary' as an option

## How to Apply Changes

### Step 1: Run the Database Migration
1. Open your browser and navigate to:
   ```
   http://localhost/Humanresourse/sms/add_bursary_payment_method.php
   ```
2. You should see a success message confirming the update

### Step 2: Verify the Changes
1. Go to Finance → Record Payment
2. Check the "Payment Method" dropdown
3. You should now see these options:
   - Cash
   - M-Pesa
   - Bank Transfer
   - Cheque
   - **Bursary** (NEW)

## Using Bursary Payments

### Recording a Bursary Payment
1. Navigate to **Finance** page
2. Click **Record Payment**
3. Fill in student details
4. Select **"Bursary"** as the payment method
5. Enter the bursary amount
6. Add transaction reference (e.g., "Government Bursary 2026", "NGO Scholarship")
7. Add notes if needed (e.g., bursary provider name, terms)
8. Click **Record Payment**

### Viewing Bursary Payments
- All bursary payments will appear in the payment history
- They will be marked with "Bursary" as the payment method
- You can filter and track bursary payments separately

### Reporting
- Bursary payments are included in all financial reports
- You can identify them by the "Bursary" payment method
- Useful for tracking scholarship/bursary fund utilization

## Benefits

1. **Clear Tracking**: Easily identify which payments came from bursaries/scholarships
2. **Financial Reporting**: Separate bursary funds from regular fee payments
3. **Accountability**: Track bursary utilization and beneficiaries
4. **Compliance**: Meet reporting requirements for bursary programs
5. **Transparency**: Clear audit trail for scholarship funds

## Notes

- Bursary payments work exactly like other payment methods
- They reduce the student's fee balance
- They appear on fee statements and receipts
- Transaction references can include bursary provider details

## Support

If you encounter any issues:
1. Check that the database migration ran successfully
2. Verify the payment_method column includes 'Bursary'
3. Clear your browser cache if the option doesn't appear
