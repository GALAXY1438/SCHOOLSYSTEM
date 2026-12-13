# Staff Management System - Updated ✅

## What's New

The staff management system has been updated to support both teaching staff and administrative staff including BOM members, Headteacher, Deputy Principal, etc.

## Setup Instructions

### Step 1: Create Staff Table
Run this file once to create the staff table:
```
http://localhost/Humanresourse/sms/create_staff_table_fixed.php
```

### Step 2: Access Staff Management
```
http://localhost/Humanresourse/sms/staff.php
```

## Features

### 1. View All Staff
- Shows both teachers (from teachers table) and other staff (from staff table)
- Combined view of all staff members
- Search across all fields

### 2. Add Staff Member
Click "Add Staff Member" button to add:

#### Position/Designation Options:

**School Leadership:**
- Headteacher
- Deputy Headteacher
- Principal
- Deputy Principal
- Director

**Board of Management (BOM):**
- BOM Chairperson
- BOM Vice Chairperson
- BOM Secretary
- BOM Treasurer
- BOM Member

**Academic Staff:**
- Senior Teacher
- Head of Department
- Subject Teacher
- Class Teacher

**Administrative Staff:**
- School Administrator
- Office Manager
- Secretary
- Receptionist
- Clerk

**Finance & Accounts:**
- Accountant
- Bursar
- Finance Officer

**Support Services:**
- Librarian
- Lab Technician
- ICT Officer
- Nurse
- Counselor
- Sports Coach

**Operations:**
- Security Officer
- Watchman
- Driver
- Cleaner
- Cook
- Groundskeeper

### 3. Role Options
- Admin
- Teacher
- Accountant
- Librarian
- Nurse
- Security
- Support Staff

### 4. Required Fields
- Full Name *
- Staff ID * (e.g., STF001, BOM001, HT001)
- Email *
- Role *
- Position/Designation *

### 5. Optional Fields
- Phone
- Department
- Joining Date
- Salary
- National ID
- Address

## How It Works

### Teachers
- Teachers added via Teachers page automatically appear in Staff page
- Marked as "teacher" type internally
- Cannot be deleted if assigned to classes

### Other Staff
- Added via Staff page "Add Staff Member" button
- Marked as "staff" type internally
- Can be deleted anytime

### View, Edit, Delete
- All staff members can be viewed, edited, or deleted
- Teachers with class assignments cannot be deleted
- Confirmation required before deletion

## Default Credentials
- Username: Generated from email (part before @)
- Password: staff123 (should be changed on first login)

## Database Tables Used
1. `teachers` - For teaching staff
2. `staff` - For administrative and other staff
3. `users` - For login credentials

## Status: READY TO USE! 🎉

Run the setup file first, then start adding staff members with their proper designations!
