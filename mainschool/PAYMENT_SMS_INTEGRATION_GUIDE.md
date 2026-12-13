# Payment SMS Integration Guide

## Overview
The Record Payment feature now includes full SMS integration, allowing you to automatically notify parents when payments are received. This guide explains all the new features.

## Features Implemented

### 1. Record Payment with SMS Option
When recording a new payment, you can now:
- Fill in all payment details (student, amount, method, date, etc.)
- Check the "Send SMS to Parent" checkbox to automatically send a notification
- The SMS will be sent immediately after the payment is recorded
- If SMS fails, the payment is still recorded successfully

### 2. Recent Payments List
The Record Payment tab now shows the last 50 payments with:
- Receipt number
- Payment date
- Student name and admission number
- Class
- Amount paid
- Payment method
- Transaction reference
- Action buttons (Print, SMS, Edit, Delete)

### 3. Action Buttons

#### Print Receipt
- Opens the payment receipt in a new window
- Ready to print with all payment details
- Includes school information and receipt number

#### Send SMS
- Sends payment confirmation to parent's phone
- Disabled if no parent phone number is available
- Shows loading state while sending
- Displays success/error message
- SMS includes:
  - Student name
  - Amount paid
  - Receipt number
  - New balance
  - Thank you message

#### Edit Payment
- Loads payment details into the form
- Changes form to "Update" mode
- Highlights form with orange border
- Adds "Cancel" button to exit edit mode
- Updates payment when submitted

#### Delete Payment
- Shows confirmation dialog
- Permanently removes payment from database
- Cannot be undone

## SMS Message Format

When a payment SMS is sent, the parent receives:

```
Payment received for [Student Name]. Amount: KES [Amount]. Receipt No: [Receipt#]. New Balance: KES [Balance]. Thank you!
```

Example:
```
Payment received for John Doe. Amount: KES 5,000.00. Receipt No: 000123. New Balance: KES 15,000.00. Thank you!
```

## How to Use

### Recording a New Payment with SMS

1. Go to Finance → Record Payment tab
2. Select the student from the dropdown
3. Enter the amount paid
4. Select payment date and method
5. Add transaction reference (optional)
6. Add notes (optional)
7. **Check "Send SMS to Parent" checkbox**
8. Click "Record Payment"
9. Receipt will open automatically
10. SMS will be sent to parent's phone

### Sending SMS for Existing Payment
 MOSTOF THINGS ARE NOT VISIBLE PLEASE 
 

1. Go to Finance → Record Payment tab
2. Find the payment in the "Recent Payments" list
3. Click the green SMS button (📱 icon)
4. Confirm the action
5. Wait for success message

### Editing a Payment

1. Go to Finance → Record Payment tab
2. Find the payment in the "Recent Payments" list
3. Click the orange Edit button (✏️ icon)
4. Form will populate with existing data
5. Make your changes
6. Click "Update Payment"
7. Or click "Cancel" to exit edit mode

### Deleting a Payment

1. Go to Finance → Record Payment tab
2. Find the payment in the "Recent Payments" list
3. Click the red Delete button (🗑️ icon)
4. Confirm the deletion
5. Payment will be removed

## SMS Configuration

For SMS to work, you need to configure your SMS API settings:

1. Go to SMS → Settings tab
2. Enter your BlessedTexts API credentials:
   - API Key
   - Sender ID
3. Save settings
4. Test the connection

The system uses the BlessedTexts SMS API (https://sms.blessedtexts.com).

## SMS Logging

All SMS messages are logged in the `sms_logs` table with:
- Recipient phone number
- Message content
- Status (sent/failed)
- Timestamp
- Category (fee_payment)
- Reference ID (payment ID)

## Technical Details

### Backend Handlers
- `record_payment` - Creates new payment with optional SMS
- `update_payment` - Updates existing payment
- `delete_payment` - Deletes payment

### AJAX Endpoints
- `ajax/send_payment_sms.php` - Sends SMS for existing payment
- `ajax/get_payment.php` - Fetches payment details for editing

### JavaScript Functions
- `printReceipt(paymentId)` - Opens receipt in new window
- `sendPaymentSMS(paymentId, phone, studentName, amount)` - Sends SMS via AJAX
- `editPayment(paymentId)` - Loads payment into form for editing
- `deletePayment(paymentId)` - Deletes payment with confirmation
- `cancelEditPayment()` - Exits edit mode

### Database Tables Used
- `fee_payments` - Stores payment records
- `students` - Student information
- `parents` - Parent/guardian information including phone numbers
- `student_parents` - Links students to their parents (supports multiple parents)
- `fee_structures` - Expected fees for balance calculation
- `api_settings` - SMS API credentials
- `sms_logs` - SMS sending history

## Troubleshooting

### SMS Not Sending
1. Check if SMS API is configured (Finance → SMS Settings)
2. Verify parent phone number is entered for the student
3. Check SMS balance in your BlessedTexts account
4. Review error message displayed

### Parent Phone Number Missing
1. Go to Students → Edit Student
2. Click "Add Parent/Guardian" or edit existing parent
3. Add parent phone number in correct format (0722XXXXXX or 254722XXXXXX)
4. Mark as "Primary Contact" if this is the main parent
5. Save changes
6. Try sending SMS again

Note: The system uses the primary parent's phone number for SMS notifications.

### Edit Not Working
1. Make sure you're clicking the Edit button (orange icon)
2. Form should highlight with orange border
3. Submit button should change to "Update Payment"
4. If issues persist, refresh the page

### Delete Not Working
1. Confirm you have super_admin role
2. Check if payment is referenced elsewhere
3. Review error message if displayed

## Best Practices

1. **Always verify payment details** before recording
2. **Use SMS notifications** for better parent communication
3. **Keep transaction references** for audit trail
4. **Add notes** for special circumstances
5. **Print receipts** for record keeping
6. **Review recent payments** regularly for accuracy

## Security Notes

- Only super_admin users can record, edit, or delete payments
- All actions are logged with user ID
- SMS sending doesn't block payment recording
- Phone numbers are formatted automatically
- API credentials are stored securely in database

## Future Enhancements

Potential improvements:
- Bulk SMS for multiple payments
- SMS templates customization
- Payment reminders for outstanding balances
- SMS delivery reports
- Payment analytics dashboard
- Export payment history

---

**Last Updated:** March 22, 2026
**Version:** 1.0
