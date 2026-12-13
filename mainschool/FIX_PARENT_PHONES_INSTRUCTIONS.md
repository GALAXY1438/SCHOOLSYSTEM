# Fix Parent Phone Numbers - Instructions

## Problem
All students showing "⚠️ No parent phone number" in the SMS sending interface.

## Cause
Students don't have parent accounts linked, or parent accounts don't have phone numbers.

## Solution
Run the quick fix script to automatically create parent accounts with phone numbers.

## Steps

### 1. Run the Fix Script
Open your browser and navigate to:
```
http://localhost/Humanresourse/sms/fix_parent_phones_quick.php
```

### 2. What It Does
The script will automatically:
- ✅ Create parent accounts for students without parents
- ✅ Add phone numbers to existing parents without phones
- ✅ Link parents to students with `is_primary = 1`
- ✅ Generate dummy phone numbers in format: `+254700XXXXXX`

### 3. Expected Results
After running the script, you should see:
- Number of parent accounts created
- Number of existing parents updated
- Sample data showing student-parent-phone links

### 4. Verify the Fix
1. Go back to: `http://localhost/Humanresourse/sms/new_exams.php`
2. Click the "Send SMS" tab
3. Select an exam
4. You should now see phone numbers like: `📱 +254700000123 (Parent of John Doe)`

## Phone Number Format

The script generates dummy phone numbers:
- Format: `+254700XXXXXX`
- Where `XXXXXX` is the student ID (padded to 6 digits)
- Example: Student ID 123 → `+254700000123`

## Important Notes

### For Testing
- These are dummy phone numbers for testing the SMS interface
- SMS won't actually be delivered to these numbers
- Perfect for testing the UI and selection features

### For Production
You need to replace dummy phone numbers with real ones:

**Option 1: Manual Update**
```sql
UPDATE users 
SET phone = '+254712345678' 
WHERE username = 'parent_ADM001';
```

**Option 2: Bulk Import**
Create a CSV file with real phone numbers and import them.

**Option 3: Parent Portal**
Let parents update their own phone numbers through the parent portal.

## Troubleshooting

### Script shows errors?
- Check database connection in `config/database.php`
- Ensure you have write permissions
- Check MySQL error logs

### Still showing "No parent phone number"?
1. Run diagnostic: `http://localhost/Humanresourse/sms/check_parent_phones.php`
2. Check if `student_parents` table has records
3. Verify `users.phone` field is not NULL

### Want to reset and try again?
```sql
-- Delete dummy parent accounts (CAREFUL!)
DELETE u FROM users u
JOIN parents p ON u.id = p.user_id
WHERE u.username LIKE 'parent_%';

-- Then run the fix script again
```

## Next Steps

After fixing parent phones:
1. ✅ Test SMS interface with dummy numbers
2. ✅ Configure SMS gateway (see SMS_INTEGRATION_README.md)
3. ✅ Replace dummy numbers with real ones
4. ✅ Test sending to 1-2 real numbers
5. ✅ Go live with bulk SMS sending

## Quick Links

- **Fix Script**: `fix_parent_phones_quick.php`
- **Diagnostic**: `check_parent_phones.php`
- **SMS Interface**: `new_exams.php` → Send SMS tab
- **Integration Guide**: `SMS_INTEGRATION_README.md`
