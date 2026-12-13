# Quick Fix: SMS Button Not Working

## Immediate Steps to Fix

### 1. Clear Browser Cache
Press: **Ctrl + Shift + Delete**
- Select "Cached images and files"
- Click "Clear data"

### 2. Hard Refresh the Page
Press: **Ctrl + F5** (or Ctrl + Shift + R)

This forces the browser to reload all JavaScript files.

### 3. Check Browser Console
Press: **F12** → Click "Console" tab

You should see:
```
Initializing SMS buttons...
Found X SMS buttons
```

If you see errors in red, that's the problem.

### 4. Test with Debug Page

Open this URL in your browser:
```
http://localhost/Humanresourse/sms/test_payment_sms_debug.php
```

This page will:
- Show if SMS is configured ✓
- List recent payments with phone numbers
- Provide "Send Test SMS" buttons
- Show detailed error messages

Click "Send Test SMS" on any payment to test if SMS works.

### 5. Verify Parent Phone

If button is grayed out (disabled):
1. Go to Students page
2. Find the student
3. Click Edit
4. Add parent/guardian information
5. Enter phone number (e.g., 0722123456)
6. Mark as "Primary Contact"
7. Save

### 6. Check SMS Configuration

1. Go to: SMS → Settings
2. Verify:
   - API Key is entered
   - Sender ID is entered
3. Click "Test Connection"
4. Check SMS balance

## What Was Fixed

✅ Changed SMS button from inline onclick to event listeners (prevents quote issues)
✅ Added console logging for debugging
✅ Fixed parent phone retrieval (now uses parents table)
✅ Added proper error handling
✅ Created debug tools

## Testing the Fix

After clearing cache and refreshing:

1. Go to Finance → Record Payment tab
2. Scroll down to "Recent Payments"
3. Find a payment with a phone number
4. Click the green SMS button (📱 icon)
5. You should see a confirmation dialog
6. Click OK
7. Button should show loading icon briefly
8. You should see "SMS sent successfully!" message

## If Still Not Working

Open browser console (F12) and look for:
- Red error messages
- "Initializing SMS buttons..." message
- "SMS button clicked!" when you click

If you see "SMS button clicked!" but nothing happens:
- Check the AJAX response in Network tab
- Look for errors in ajax/send_payment_sms.php

If you don't see "SMS button clicked!":
- The event listener isn't attached
- Try the test page: test_sms_button.html

## Contact Support

If none of these steps work, provide:
1. Screenshot of browser console (F12)
2. Screenshot of Network tab showing the AJAX request
3. Any error messages displayed

---

**Quick Test URL:** `test_payment_sms_debug.php`
**Last Updated:** March 23, 2026
