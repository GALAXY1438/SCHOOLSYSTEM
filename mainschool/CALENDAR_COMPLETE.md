# Calendar & Events System - Complete ✅

## Overview
Comprehensive calendar and event management system with newsletter functionality.

## Access URL
```
http://localhost/Humanresourse/sms/calendar
```

## Setup Instructions

### First Time Setup:
Run this script once to create database tables:
```
http://localhost/Humanresourse/sms/setup_calendar_tables.php
```

This will:
- Create `calendar_events` table
- Create `newsletters` table
- Create `uploads/newsletters/` directory

## Features

### 2 Main Tabs:

#### 1. Manage Events Tab

**Interactive Calendar Widget:**
- Month view with navigation
- Today's date highlighted in green
- Event dates highlighted
- Previous/Next month navigation
- Responsive design

**Upcoming Events Widget:**
- Shows next 5 upcoming events
- Event date and time
- Quick overview

**Event Management:**
- Add new events
- Edit existing events
- Delete events
- View all events in list

**Event Fields:**
- Event Title *
- Description
- Event Date *
- Event Time
- Event Type (Academic, Sports, Cultural, Meeting, Holiday, Exam, Other)
- Location

**Event Display:**
- Event cards with all details
- Date, time, location, type icons
- Creator information
- Edit and delete buttons

#### 2. Newsletters Tab

**Newsletter Management:**
- Add newsletters
- Upload files (PDF, DOC, DOCX)
- View newsletters
- Delete newsletters

**Newsletter Fields:**
- Newsletter Title *
- Content (text)
- File Upload (optional)

**Newsletter Display:**
- File icon (PDF or Document)
- Title and creator
- Creation date
- View and Delete buttons

## Features Included

✅ Interactive calendar widget
✅ Month navigation
✅ Event highlighting
✅ Upcoming events sidebar
✅ Add/Edit/Delete events
✅ Event types and categories
✅ Newsletter management
✅ File upload for newsletters
✅ Material UI design
✅ Green color scheme
✅ Responsive layout
✅ Form validation
✅ Success/error messages
✅ Smooth animations

## Calendar Features

### Visual Indicators:
- **Today**: Green circle background
- **Event Days**: Light green background
- **Regular Days**: Default styling

### Navigation:
- Previous month button (left arrow)
- Next month button (right arrow)
- Current month and year display

## Event Types

- Academic - School academic activities
- Sports - Sports events and competitions
- Cultural - Cultural programs and celebrations
- Meeting - Staff/parent meetings
- Holiday - School holidays
- Exam - Examination schedules
- Other - Miscellaneous events

## Database Tables

### calendar_events:
```sql
- id - Primary key
- title - Event title
- description - Event description
- event_date - Event date
- event_time - Event time
- event_type - Event category
- location - Event location
- created_by - User who created
- created_at - Creation timestamp
- updated_at - Update timestamp
```

### newsletters:
```sql
- id - Primary key
- title - Newsletter title
- content - Newsletter content
- file_path - Uploaded file path
- created_by - User who created
- created_at - Creation timestamp
- updated_at - Update timestamp
```

## File Upload

### Newsletter Files:
- Uploaded to: `uploads/newsletters/`
- Naming: `newsletter_[timestamp].ext`
- Supported formats: PDF, DOC, DOCX
- Max file size: Server default (usually 2MB)

## Usage in System

### Events Usage:
- School calendar
- Event notifications
- Parent portal
- Teacher schedules
- Student activities

### Newsletters Usage:
- School communications
- Parent updates
- Monthly newsletters
- Important announcements
- Document distribution

## Security Features

- Only super_admin can access
- File type validation
- Secure file upload
- SQL injection prevention
- XSS prevention
- Creator tracking

## Files Created

- `sms/calendar.php` - Main calendar page
- `sms/setup_calendar_tables.php` - Database setup
- `sms/CALENDAR_COMPLETE.md` - This documentation

## Status: READY TO USE! 🎉

The Calendar & Events system is complete with all features working!

## Quick Links

- **Calendar**: `http://localhost/Humanresourse/sms/calendar`
- **Setup Script**: `http://localhost/Humanresourse/sms/setup_calendar_tables.php`
- **Dashboard**: `http://localhost/Humanresourse/sms/admin_dashboard.php`
