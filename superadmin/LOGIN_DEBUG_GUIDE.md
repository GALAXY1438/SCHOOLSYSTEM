# SuperAdmin Login Debug Guide

## Issue
Getting "Login failed. Please try again." error when trying to log in to SuperAdmin portal.

## Quick Access
**Diagnostics Dashboard:** `http://localhost/schoolmanagementsystem/superadmin/diagnostics.php`

This page provides easy access to all diagnostic tools with descriptions and troubleshooting steps.

## Diagnostic Tools Created

### 1. Check User Script
**File:** `superadmin/check_user.php`
**Purpose:** Verifies that the superadmin user exists and password is correct
**URL:** `http://localhost/schoolmanagementsystem/superadmin/check_user.php`

**What it checks:**
- ✅ Database table exists
- ✅ Table structure is correct
- ✅ User exists in database
- ✅ Password verification works

### 2. Test Login Script
**File:** `superadmin/test_login.php`
**Purpose:** Tests the complete login flow without redirects
**URL:** `http://localhost/schoolmanagementsystem/superadmin/test_login.php`

**What it tests:**
- ✅ Database connection
- ✅ User query
- ✅ Password verification
- ✅ Session setting
- ✅ Session check functions

### 3. Debug Login Script
**File:** `superadmin/debug_login.php`
**Purpose:** Shows step-by-step login process with detailed output
**URL:** `http://localhost/schoolmanagementsystem/superadmin/debug_login.php`

**What it shows:**
- Session initialization
- Config loading
- Database connection
- Login processing
- Session variable setting
- Each step's success/failure

## Testing Steps

### Step 1: Verify User Exists
1. Open: `http://localhost/schoolmanagementsystem/superadmin/check_user.php`
2. Should show:
   - ✅ Table exists
   - ✅ User: superadmin
   - ✅ Password 'admin123' is correct

### Step 2: Test Login Flow
1. Open: `http://localhost/schoolmanagementsystem/superadmin/test_login.php`
2. Should show:
   - ✅ Database connected
   - ✅ User found
   - ✅ Password verified
   - ✅ Session variables set
   - ✅ All Tests Passed

### Step 3: Debug Actual Login
1. Open: `http://localhost/schoolmanagementsystem/superadmin/debug_login.php`
2. Form is pre-filled with credentials
3. Click "Login" button
4. Watch the step-by-step output
5. If successful, click "Go to Dashboard"

### Step 4: Try Normal Login
1. Open: `http://localhost/schoolmanagementsystem/superadmin/login.php`
2. Enter credentials:
   - **Username:** superadmin
   - **Password:** admin123
3. Click "Sign In"
4. Should redirect to dashboard

## Common Issues & Solutions

### Issue 1: Session Not Persisting
**Symptom:** Login seems to work but redirects back to login page
**Solution:** 
- Check browser cookies are enabled
- Clear browser cache and cookies
- Try in incognito/private mode

### Issue 2: Database Connection Error
**Symptom:** "Connection Error" message
**Solution:**
- Verify MySQL is running
- Check database credentials in `config/database.php`
- Ensure `superadminapi` database exists

### Issue 3: User Not Found
**Symptom:** "Invalid username or password"
**Solution:**
- Run `setup_superadmin_database.php` to recreate database
- Run `check_user.php` to verify user exists

### Issue 4: Password Verification Fails
**Symptom:** User exists but password doesn't match
**Solution:**
- Run `check_user.php` - it will automatically reset the password
- Try logging in again with: admin123

## Changes Made

### 1. Enhanced Error Messages
- Changed generic error to show actual error message
- Added error logging for debugging

### 2. Session Configuration
- Added session security settings
- Ensured session starts properly
- Added session cookie configuration

### 3. Debug Tools
- Created 3 diagnostic scripts
- Each tests different part of login flow
- Provides detailed output for troubleshooting

## Default Credentials

```
Username: superadmin
Password: admin123
```

## Next Steps After Login Works

Once login is working, we'll continue with:
1. ✅ Update subscription modal to add activation key input
2. ✅ Create activation key validation script
3. ✅ Add activation check to school system
4. ✅ Create school management UI with key generation
5. ✅ Test complete activation flow

## Support

If login still doesn't work after trying all diagnostic tools:
1. Check PHP error logs: `C:\xampp\php\logs\php_error_log`
2. Check Apache error logs: `C:\xampp\apache\logs\error.log`
3. Verify PHP session directory is writable
4. Try restarting Apache server
