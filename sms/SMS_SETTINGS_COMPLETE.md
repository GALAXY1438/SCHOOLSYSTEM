# SMS Settings Page - Complete ✅

## Overview
Created comprehensive settings page for the School Management System at `sms/settings.php`.

## Access URL
```
http://localhost/Humanresourse/sms/settings
```

## Features

### 3 Main Tabs:

#### 1. School Info Tab
Contains 3 sections:

**Basic Information:**
- School Name *
- School Motto
- School Website

**Contact Details:**
- School Email
- School Phone
- School Mobile
- School Address (full postal address)

**Academic Information:**
- Principal Name
- Deputy Principal Name
- Academic Year *
- Current Term * (Term 1/2/3)

#### 2. Logo & Branding Tab
**School Logo:**
- Upload school logo
- Preview current logo
- Recommended: 200x200px, PNG/JPG
- Used in: Headers, reports, certificates

**School Stamp/Signature:**
- Upload school official stamp
- Preview current stamp
- For official documents and certificates

#### 3. Signatures Tab
**Principal Signature:**
- Upload principal's signature
- Preview current signature
- For report cards and official documents
- Tip: Use PNG with transparent background

## Setup Instructions

### First Time Setup:
1. Run the database setup script:
   ```
   http://localhost/Humanresourse/sms/create_school_settings_table.php
   ```

2. Access the settings page:
   ```
   http://localhost/Humanresourse/sms/settings
   ```

3. Configure all school information

4. Upload logo and signatures

## Features Included

✅ Tabbed interface for easy navigation
✅ Form validation
✅ Image upload with preview
✅ File type validation (JPG, PNG, GIF)
✅ Automatic directory creation
✅ Success/error messages with animations
✅ Responsive design
✅ Material UI styling
✅ Smooth tab transitions
✅ Current image preview

## File Upload Guidelines

### Logo:
- Size: 200x200px (recommended)
- Format: PNG (preferred), JPG, GIF
- Background: Transparent PNG works best
- Max file size: 5MB

### Signatures:
- Scan on white paper
- Save as PNG with transparent background
- Clear and legible
- Format: PNG (preferred), JPG, GIF
- Max file size: 2MB

## Database Table
- `school_settings` - Stores all school configuration

## Upload Directory
```
sms/uploads/school/
├── school_logo_[timestamp].png
├── school_signature_[timestamp].png
└── principal_signature_[timestamp].png
```

## Usage in System

The school settings will be used in:
- Admin dashboard header
- Report cards
- Certificates
- Official letters
- Student ID cards
- Transfer certificates
- Character certificates

## Security Features
- Only super_admin can access
- File type validation
- Secure file upload
- SQL injection prevention
- XSS prevention

## Files Created
- `sms/settings.php` - Main settings page
- `sms/create_school_settings_table.php` - Database setup
- `sms/SMS_SETTINGS_COMPLETE.md` - This documentation

## Status: READY TO USE! 🎉

The SMS settings page is complete and ready for configuration!

## Quick Links
- **Settings Page**: `http://localhost/Humanresourse/sms/settings`
- **Setup Script**: `http://localhost/Humanresourse/sms/create_school_settings_table.php`
- **Admin Dashboard**: `http://localhost/Humanresourse/sms/admin_dashboard.php`
