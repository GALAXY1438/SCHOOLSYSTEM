# Login Fix Tools - Complete Guide

## Overview
Comprehensive tools to debug and fix login issues for teachers and parents in the School Management System.

## Quick Fix Tools

### For Teachers
**Fix All Teacher Passwords (RECOMMENDED)**
- URL: `http://localhost/Humanresourse/sms/fix_all_teacher_passwords.php`
- Resets ALL teacher passwords to their Teacher IDs
- Updates usernames to match Teacher IDs
- Shows all credentials after fixing
- **Use this first!**

### For Parents
**Fix All Parent Passwords (RECOMMENDED)**
- URL: `http://localhost/Humanresourse/sms/fix_all_parent_passwords.php`
- Resets ALL parent passwords to their phone numbers
- Sets usernames to student admission numbers
- Shows all credentials after fixing
- **Use this first!**

## Debug Tools

### Teacher Login Debug
- URL: `http://localhost/Humanresourse/sms/debug_login.php`
- Tests login for specific teacher (default: TCH002)
- Shows if user exists and password matches
- Lists all teachers with quick fix links
- Verifies password hashing

### Parent Login Debug
- URL: `http://localhost/Humanresourse/sms/debug_parent_login.php`
- Tests login for specific parent
- Interactive form to test any username/password
- Shows parent details and linked children
- Lists all parents with test links

## Management Tools

### Manage Credentials Page
- URL: `http://localhost/Humanresourse/sms/manage_credentials.php`
- User-friendly interface for credential management
- Two tabs: Teachers and Parents
- Features:
  - Edit username and password
  - Reset password to default
  - View all users with their credentials
  - See status and contact information

## Default Credentials

### Teachers
- **Username**: Teacher ID (e.g., `TCH001`, `TCH002`)
- **Password**: Teacher ID (same as username)
- **Example**: Username: `TCH002`, Password: `TCH002`

### Parents
- **Username**: Student Admission Number (e.g., `ADM001`)
- **Password**: Parent Phone Number (e.g., `254712345678`)
- **Example**: Username: `ADM001`, Password: `254712345678`

## Step-by-Step Fix Guide

### Fixing Teacher Login Issues

1. **Run the fix tool**:
   ```
   http://localhost/Humanresourse/sms/fix_all_teacher_passwords.php
   ```

2. **Review the results**:
   - Green boxes = Success
   - Red boxes = Failed
   - Note the credentials shown

3. **Test login**:
   - Logout from admin
   - Go to login page
   - Use Teacher ID as both username and password
   - Should access teacher dashboard

4. **If still failing**:
   - Run debug tool: `debug_login.php`
   - Check if user exists
   - Verify password hash
   - Use "Fix Password" link

### Fixing Parent Login Issues

1. **Run the fix tool**:
   ```
   http://localhost/Humanresourse/sms/fix_all_parent_passwords.php
   ```

2. **Review the results**:
   - Green boxes = Success
   - Orange boxes = Skipped (no phone or no children)
   - Red boxes = Failed
   - Note the credentials shown

3. **Handle skipped parents**:
   - If parent has no phone: Add phone in Students page
   - If parent has no children: Link student in Students page
   - Run fix tool again

4. **Test login**:
   - Logout from admin
   - Go to login page
   - Use Student Admission Number as username
   - Use Parent Phone as password
   - Should access parent dashboard

5. **If still failing**:
   - Run debug tool: `debug_parent_login.php`
   - Enter username and password to test
   - Check parent details and linked children
   - Use "Test Login" links in the table

## Common Issues and Solutions

### Issue: "Invalid credentials"
**Solution**: Run the appropriate fix tool (fix_all_teacher_passwords.php or fix_all_parent_passwords.php)

### Issue: Teacher username doesn't match Teacher ID
**Solution**: Fix tool updates both username and password to match Teacher ID

### Issue: Parent has no phone number
**Solution**: 
1. Go to Students page
2. Edit the student
3. Update parent phone number
4. Run fix_all_parent_passwords.php again

### Issue: Parent has no children linked
**Solution**:
1. Go to Students page
2. Register a student with this parent
3. Or edit existing student to link this parent
4. Run fix_all_parent_passwords.php again

### Issue: Password hash doesn't verify
**Solution**: This is automatically fixed by the fix tools which regenerate the password hash

### Issue: Multiple parents with same username
**Solution**: Fix tool automatically appends `_P{user_id}` to make usernames unique

## Files Created

### Fix Tools
1. `fix_all_teacher_passwords.php` - Batch fix for all teachers
2. `fix_all_parent_passwords.php` - Batch fix for all parents
3. `fix_teacher_password.php` - Fix individual teacher (called from debug tool)

### Debug Tools
1. `debug_login.php` - Debug teacher login issues
2. `debug_parent_login.php` - Debug parent login issues

### Management Tools
1. `manage_credentials.php` - User-friendly credential management interface

## Security Notes

- All passwords are hashed using PHP's `PASSWORD_DEFAULT` (bcrypt)
- Passwords are never stored in plain text
- Fix tools show plain passwords only in the success message for admin reference
- Users can change their passwords after first login via "My Account" page

## Testing Checklist

### Teacher Login Test
- [ ] Run fix_all_teacher_passwords.php
- [ ] Note credentials for TCH001
- [ ] Logout from admin
- [ ] Login with TCH001 / TCH001
- [ ] Verify teacher dashboard loads
- [ ] Check access to classes, students, grades

### Parent Login Test
- [ ] Run fix_all_parent_passwords.php
- [ ] Note credentials for a parent (e.g., ADM001 / phone)
- [ ] Logout from admin
- [ ] Login with admission number / phone
- [ ] Verify parent dashboard loads
- [ ] Check access to child's information

## Maintenance

### Regular Tasks
1. After adding new teachers: Run fix_all_teacher_passwords.php
2. After adding new students with parents: Run fix_all_parent_passwords.php
3. If users forget passwords: Use manage_credentials.php to reset

### Troubleshooting
1. Always start with the fix tools
2. Use debug tools to identify specific issues
3. Check database directly if needed
4. Verify user role matches expected portal access

## Support

If login issues persist after using these tools:
1. Check database connection
2. Verify session configuration
3. Check PHP error logs
4. Ensure password_hash and password_verify functions are available
5. Verify user status is 'active' in database

## Status
✅ Teacher password fix tool created
✅ Parent password fix tool created
✅ Teacher login debug tool created
✅ Parent login debug tool created
✅ Credential management interface created
✅ Batch processing for all users
✅ Individual user fixes available
✅ Password verification included
✅ Comprehensive error handling
✅ User-friendly success messages
