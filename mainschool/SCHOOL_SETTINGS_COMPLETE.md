# School Settings System - Complete ✅

## Overview
Comprehensive school configuration system for managing school information, logo, signatures, and contact details.

## Setup Instructions

### Step 1: Create Database Table
Run this file once to create the school_settings table:
```
http://localhost/Humanresourse/sms/create_school_settings_table.php
```

This will:
- Create the `school_settings` table
- Initialize with default values
- Ready for configuration

### Step 2: Access School Settings
```
http://localhost/Humanresourse/sms/school_settings.php
```

## Features

### 1. Basic Information Tab
Configure core school details:
- School Name *
- School Motto
- School Website

### 2. Contact Details Tab
Manage all contact information:
- School Email
- School Phone
- School Mobile
- School Address (full postal address)

### 3. Academic Info Tab
Set academic year and leadership:
- Principal Name
- Deputy Principal Name
- Academic Year * (e.g., 2026)
- Current Term * (Term 1, Term 2, Term 3)

### 4. Logo & Branding Tab
Upload school branding materials:
- **School Logo**
  - Recommended: 200x200px
  - Formats: PNG, JPG, GIF
  - Used in: Headers, reports, certificates
  
- **School Stamp/Signature**
  - For official documents
  - Formats: PNG, JPG, GIF
  - Used in: Certificates, official letters

### 5. Signatures Tab
Upload digital signatures:
- **Principal Signature**
  - For report cards
  - For official documents
  - Formats: PNG, JPG, GIF
  - Tip: Use transparent background PNG for best results

## File Upload Guidelines

### Logo Requirements:
- Size: 200x200px (recommended)
- Format: PNG (preferred), JPG, GIF
- Background: Transparent PNG works best
- Max file size: 5MB

### Signature Requirements:
- Scan on white paper
- Save as PNG with transparent background
- Clear and legible
- Format: PNG (preferred), JPG, GIF
- Max file size: 2MB

## Database Structure

### school_settings Table
```sql
- id                      - Primary key
- school_name             - School name
- school_motto            - School motto/slogan
- school_email            - Contact email
- school_phone            - Main phone number
- school_mobile           - Mobile number
- school_address          - Full postal address
- school_website          - Website URL
- school_logo             - Path to logo file
- school_signature        - Path to school stamp
- principal_name          - Principal's full name
- principal_signature     - Path to principal signature
- deputy_principal_name   - Deputy principal's name
- academic_year           - Current academic year
- current_term            - Current term (1, 2, or 3)
- currency                - Currency code (KES)
- timezone                - Timezone (Africa/Nairobi)
- created_at              - Creation timestamp
- updated_at              - Last update timestamp
```

## Upload Directory Structure
```
sms/
└── uploads/
    └── school/
        ├── school_logo_[timestamp].png
        ├── school_signature_[timestamp].png
        └── principal_signature_[timestamp].png
```

## Usage in System

### Logo Usage:
- Admin dashboard header
- Report cards
- Certificates
- Official letters
- Student ID cards

### Signature Usage:
- Report cards (principal signature)
- Certificates (school stamp)
- Official documents
- Transfer certificates
- Character certificates

## Security Features
- Only super_admin can access settings
- File type validation (images only)
- Secure file upload with timestamp naming
- Directory permissions managed automatically
- SQL injection prevention

## Best Practices

### For Logo:
1. Use high-resolution image (at least 200x200px)
2. PNG format with transparent background
3. Keep file size under 500KB
4. Use school colors

### For Signatures:
1. Scan original signature on white paper
2. Remove background using image editor
3. Save as PNG with transparency
4. Ensure signature is clear and legible
5. Keep file size under 200KB

### For School Information:
1. Use official school name
2. Include complete postal address
3. Verify phone numbers are correct
4. Update academic year at start of year
5. Change term as needed

## Accessing Settings in Code

To use school settings in your PHP files:

```php
$db = (new Database())->connect();
$stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
$settings = $stmt->fetch(PDO::FETCH_ASSOC);

// Use settings
echo $settings['school_name'];
echo $settings['school_logo'];
echo $settings['principal_name'];
```

## Status: READY TO USE! 🎉

The school settings system is complete and ready for configuration. Run the setup script, then configure your school information!

## Quick Links
- **Setup**: `create_school_settings_table.php`
- **Settings Page**: `school_settings.php`
- **Admin Dashboard**: `admin_dashboard.php`
