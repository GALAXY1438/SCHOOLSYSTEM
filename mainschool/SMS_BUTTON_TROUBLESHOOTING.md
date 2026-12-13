# SMS Button Troubleshooting Guide

## Issue: SMS Button Not Working

If clicking the SMS button (green message icon) does nothing, follow these steps:

### Step 1: Check Browser Console

1. Open the finance page (finance.php?tab=payments)
2. Press F12 to open Developer Tools
3. Click on the "Console" tab
4. Click the SMS button
5. Look for any error messages in red

**Expected console output:**
```
Initializing SMS buttons...
Found X SMS buttons
SMS button clicked!
Payment data: {paymentId: 1, phone: "0790554926", studentName: "John Doe", amount: "5000"}
sendPaymentSMS called: {paymentId: 1, phone: "0790554926", ...}
Sending AJAX request to ajax/send_payment_sms.php
Response received: ...
```

### Step 2: Use Debug Tool

1. Open: `http://localhost/Humanresourse/sms/test_payment_sms_debug.php`
2. This page will show:
   - SMS configuration status
   - Recent payments with parent phone numbers
   - Test SMS buttons
3. Click "Send Test SMS" to test the functionality
4. Check the result message

### Step 3: Verify Parent Phone Numbers

Run this query in your database:
```sql
SELECT s.id, s.admission_number, s.first_name, s.last_name,
       p.phone as parent_phone
FROM students s
LEFT JOIN student_parents sp ON s.id = sp.student_id AND sp.is_primary = 1
LEFT JOIN parents p ON sp.parent_id = p.id
WHERE s.status = 'active'
LIMIT 10;
```

If parent_phone is NULL, you need to add parent information:
1. Go to Students page
2. Edit the student
3. Add parent/guardian with phone number
4. Mark as "Primary Contact"

### Step 4: Check SMS API Configuration

1. Go to SMS → Settings page
2. Verify API Key and Sender ID are configured
3. Test the connection
4. Check SMS balance

### Step 5: Test AJAX Endpoint Directly

Open browser console and run:
```javascript
fetch('ajax/send_payment_sms.php', {
    method: 'POST',
    body: new FormData(Object.assign(document.createElement('form'), {
        payment_id: {value: 1},
        phone: {value: '0790554926'}
    }))
})
.then(r => r.json())
.then(d => console.log(d));
```

### Common Issues and Solutions

#### Issue: Button does nothing, no console output
**Solution:** JavaScript not loading properly
- Clear browser cache (Ctrl + Shift + Delete)
- Hard refresh (Ctrl + F5)
- Check if there are JavaScript errors earlier in the page

#### Issue: "No parent phone number available"
**Solution:** Parent phone not set
- Add parent information in Students page
- Ensure phone number is in correct format (0722XXXXXX)
- Mark parent as "Primary Contact"

#### Issue: "SMS API not configured"
**Solution:** Configure SMS settings
- Go to SMS → Settings
- Enter BlessedTexts API credentials
- Save and test

#### Issue: "Failed to send SMS: Connection error"
**Solution:** Network or API issue
- Check internet connection
- Verify API credentials are correct
- Check SMS balance
- Contact BlessedTexts support

#### Issue: Button is grayed out (disabled)
**Solution:** No parent phone in database
- This is expected behavior
- Add parent phone number first
- Button will become active automatically

### Step 6: Manual Test

If all else fails, test manually:

1. Open: `http://localhost/Humanresourse/sms/test_sms_button.html`
2. Click the test button
3. Check console for detailed logs
4. This will help isolate if it's a page-specific issue

### Step 7: Check File Permissions

Ensure these files exist and are readable:
- `sms/ajax/send_payment_sms.php`
- `sms/ajax/get_payment.php`
- `sms/includes/sms_helper.php`

### Getting Help

If none of the above works:

1. Take a screenshot of the browser console (F12)
2. Note any error messages
3. Check the PHP error log at: `C:\xampp\htdocs\Humanresourse\sms\logs\`
4. Provide the error details for further assistance

## Quick Fix Checklist

- [ ] Browser console shows no JavaScript errors
- [ ] SMS API is configured in settings
- [ ] Parent phone number is set for the student
- [ ] Button is not disabled (grayed out)
- [ ] AJAX files exist in ajax/ folder
- [ ] SMS helper file exists
- [ ] Internet connection is working
- [ ] SMS balance is sufficient

---

**Last Updated:** March 23, 2026
