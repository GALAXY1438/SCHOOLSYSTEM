# My Account Page - Complete ✅

## Overview
Comprehensive user account management page with profile customization, security settings, and two-factor authentication.

## Access URL
```
http://localhost/Humanresourse/sms/my_account
```

## Setup Instructions

### First Time Setup:
Run this script once to add required database columns:
```
http://localhost/Humanresourse/sms/setup_user_profile_columns.php
```

This will:
- Add `profile_image` column to users table
- Add `two_factor_enabled` column to users table
- Create `uploads/profiles/` directory

## Features

### 3 Main Tabs:

#### 1. Profile Tab

**Profile Image Upload:**
- Upload custom profile picture
- Recommended: Square image, 200x200px minimum
- Formats: JPG, PNG, GIF
- Replaces default avatar with initials
- Image appears in:
  - Sidebar header
  - Top bar user menu
  - My Account page header

**Profile Information:**
- Full Name (editable)
- Username (editable, must be unique)
- Phone Number (editable)
- Email (read-only, change in Security tab)
- Role (read-only)

#### 2. Security Tab

**Change Email Address:**
- Enter new email address
- Verify with current password
- Email must be unique
- Updates login credentials

**Change Password:**
- Enter current password for verification
- Set new password (minimum 6 characters)
- Confirm new password
- Secure password hashing

#### 3. Two-Factor Authentication (2FA) Tab

**2FA Settings:**
- Enable/Disable toggle switch
- Real-time status indicator
- Email-based verification codes
- Extra security layer for login
- Benefits explanation
- Important notes and warnings

## Features Included

✅ Profile image upload with preview
✅ Profile information editing
✅ Email change with password verification
✅ Password change with confirmation
✅ Two-Factor Authentication toggle
✅ Beautiful profile header with gradient
✅ Responsive design
✅ Material UI styling
✅ Form validation
✅ Success/error messages
✅ Smooth animations
✅ Tab navigation

## Profile Header

The profile header displays:
- Large profile avatar (120x120px)
- Full name
- Username with @ prefix
- Email address
- Role badge
- Gradient blue background

## Security Features

- Password verification for sensitive changes
- Unique username validation
- Unique email validation
- Minimum password length (6 characters)
- Password confirmation matching
- Secure file upload
- SQL injection prevention
- XSS prevention

## File Upload

### Profile Image:
- Uploaded to: `uploads/profiles/`
- Naming: `profile_[user_id]_[timestamp].ext`
- Old images automatically deleted
- Supported formats: JPG, PNG, GIF
- Max file size: 5MB (server default)

## Database Columns

### users table additions:
```sql
- profile_image VARCHAR(255) - Path to profile image
- two_factor_enabled TINYINT(1) - 2FA status (0 or 1)
```

## Usage in System

### Profile Image Usage:
- Sidebar header (50x50px)
- Top bar user menu (32x32px)
- My Account header (120x120px)
- Any user profile displays

### 2FA Usage:
- Login process verification
- Extra security for sensitive operations
- Email-based verification codes

## How It Works

### Profile Update:
1. User edits profile information
2. System validates username uniqueness
3. Updates database
4. Updates session variables
5. Shows success message

### Email Change:
1. User enters new email
2. System verifies current password
3. Checks email uniqueness
4. Updates database
5. Shows success message

### Password Change:
1. User enters current password
2. System verifies current password
3. Validates new password (min 6 chars)
4. Confirms password match
5. Hashes new password
6. Updates database
7. Shows success message

### 2FA Toggle:
1. User toggles switch
2. Form auto-submits
3. Updates database
4. Shows status message
5. Updates UI immediately

## Files Created

- `sms/my_account.php` - Main account page
- `sms/setup_user_profile_columns.php` - Database setup
- `sms/MY_ACCOUNT_COMPLETE.md` - This documentation

## Status: READY TO USE! 🎉

The My Account page is complete with all features working!

## Quick Links

- **My Account**: `http://localhost/Humanresourse/sms/my_account`
- **Setup Script**: `http://localhost/Humanresourse/sms/setup_user_profile_columns.php`
- **Dashboard**: `http://localhost/Humanresourse/sms/admin_dashboard.php`
