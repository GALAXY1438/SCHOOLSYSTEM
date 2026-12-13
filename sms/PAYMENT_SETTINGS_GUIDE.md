# Payment Settings Configuration Guide

## Overview
The Payment Settings feature allows school administrators to configure M-Pesa payment details that will be displayed to parents when making fee payments.

## Setup Instructions

### Step 1: Add Payment Columns to Database
1. Navigate to: `http://localhost/Humanresourse/sms/add_payment_settings_columns.php`
2. This will add the necessary payment fields to your school_settings table
3. You only need to run this once

### Step 2: Configure Payment Settings
1. Log in as Super Admin
2. On the dashboard, click "Payment Settings" in the Quick Actions section
3. Fill in the following fields:

#### M-Pesa Paybill Number
- Enter your school's M-Pesa business paybill number
- Example: `123456`

#### Account Number Format
- Specify what parents should enter as the account number
- Common options:
  - "Student Admission Number"
  - "Student ID"
  - "Admission No"

#### M-Pesa Till Number (Optional)
- If you use a till number instead of paybill, enter it here
- Example: `789012`

#### Payment Instructions
- Add any additional instructions for parents
- Example:
  ```
  To pay school fees via M-Pesa:
  1. Go to M-Pesa menu
  2. Select Lipa na M-Pesa
  3. Select Pay Bill
  4. Enter Business Number: [Your Paybill]
  5. Enter Account Number: [Student Admission Number]
  6. Enter Amount
  7. Enter your M-Pesa PIN
  8. Confirm the transaction
  
  You will receive a confirmation SMS from M-Pesa and the school.
  ```

### Step 3: Save and Preview
1. Click "Save Settings" to save your configuration
2. The preview section shows how parents will see the payment information
3. You can update these settings anytime

## Where Payment Info is Displayed
- Parent dashboard (fee balance section)
- Fee payment pages
- Payment receipts
- SMS notifications

## Security Notes
- Only Super Admins can configure payment settings
- Payment information is stored securely in the database
- All changes are logged with timestamps

## Support
If you encounter any issues, contact your system administrator.
