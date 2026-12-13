# Notifications System - Complete Implementation

## Overview
The notifications system has been fully implemented with real database integration. Users receive notifications for important system events like new calendar events and newsletters.

## Setup Instructions

### 1. Create Notifications Table
Run this file once to set up the database table:
```
http://localhost/Humanresourse/sms/setup_notifications_table.php
```

This creates the `notifications` table with the following structure:
- `id` - Auto-increment primary key
- `user_id` - User ID (NULL means notification for all users)
- `title` - Notification title
- `message` - Notification message
- `type` - Notification type (success, info, warning, error)
- `is_read` - Read status (0 = unread, 1 = read)
- `created_at` - Timestamp

### 2. Access Notifications
- **Header Dropdown**: Click the bell icon in the top bar to see recent notifications
- **Full Page**: Visit `http://localhost/Humanresourse/sms/notifications.php` to see all notifications

## Features

### Header Notification Dropdown
- Shows unread count badge
- **Displays upcoming events (next 7 days)** in a highlighted section
- Shows 3 most recent notifications
- Click notification to mark as read and view details
- "Mark all as read" button
- "View All Notifications" link

### Notifications Page
- **Upcoming Events Section** showing events in the next 30 days with:
  - Color-coded badges (Today, Tomorrow, In X days)
  - Full event details (date, time, location, type)
  - Quick link to calendar page
- View all notifications (read and unread)
- Mark individual notifications as read
- Mark all notifications as read
- Delete individual notifications
- Time ago display (e.g., "2 hours ago", "1 day ago")
- Color-coded notification types:
  - **Success** (Green): Successful operations
  - **Info** (Blue): General information
  - **Warning** (Orange): Important notices
  - **Error** (Red): Error messages

## Automatic Notifications

The system automatically creates notifications for:

### 1. Calendar Events
When a new event is added:
- **Title**: "New Event Added"
- **Message**: "New event scheduled: [Event Title] on [Date] at [Location]"
- **Type**: Info
- **Recipients**: All users

### 2. Newsletters
When a new newsletter is published:
- **Title**: "New Newsletter Published"
- **Message**: "A new newsletter '[Title]' has been published. Check it out now!"
- **Type**: Info
- **Recipients**: All users

### 3. Upcoming Events (Manual/Cron)
Run `notify_upcoming_events.php` to notify users about events in the next 7 days:
- **Title**: "Upcoming Event: [Event Title]"
- **Message**: "Don't forget! [Event Title] is scheduled for [Date] at [Time] at [Location]"
- **Type**: Info
- **Recipients**: All users
- **Note**: This should be run daily via cron job or manually

### 4. Exam Marks Entry
When exam marks are saved:
- **Title**: "Exam Marks Entered"
- **Message**: "Marks for '[Exam Name]' ([Class]) have been entered. [X] results saved."
- **Type**: Success
- **Recipients**: Super Admin

### 5. Exam Results Published
When exam results are published (via `publish_exam_results.php`):
- **Title**: "Exam Results Published" (for parents)
- **Title**: "Exam Results Available" (for all users)
- **Message**: "Exam results for '[Exam Name]' ([Class]) are now available."
- **Type**: Success/Info
- **Recipients**: Parents and All Users

### 6. System Checks (Run `check_system_notifications.php`)

#### SMS Balance Low
- **Title**: "SMS Balance Low"
- **Message**: "Your SMS balance is running low. Current balance: [X] SMS. Please recharge."
- **Type**: Warning
- **Recipients**: Super Admin
- **Frequency**: Once per 24 hours

#### Subscription Expiring
- **Title**: "Subscription Expiring Soon"
- **Message**: "Your school subscription will expire in [X] days. Please renew."
- **Type**: Warning
- **Recipients**: Super Admin
- **Frequency**: Once per 24 hours when within 7 days of expiry

#### Subscription Expired
- **Title**: "Subscription Expired"
- **Message**: "Your school subscription has expired. Please renew to continue using all features."
- **Type**: Error
- **Recipients**: Super Admin
- **Frequency**: Once per 24 hours

#### Pending Exam Marks
- **Title**: "Pending Exam Marks Entry"
- **Message**: "Exam '[Name]' has [X] student(s) with missing marks. Please complete the marks entry."
- **Type**: Warning
- **Recipients**: Super Admin and Teachers
- **Frequency**: Once per 7 days per exam

## Upcoming Events Display

### In Header Dropdown
- Shows 2 upcoming events in the next 7 days
- Highlighted in green section at top of dropdown
- Shows "Today", "Tomorrow", or "In X days"
- Displays event time if available

### In Notifications Page
- Shows up to 10 upcoming events in the next 30 days
- Color-coded badges:
  - **Red**: Today
  - **Orange**: Tomorrow
  - **Green**: Within 7 days
  - **Blue**: More than 7 days away
- Full event details with description
- Link to calendar page for more details

### In Calendar Page
- Hover over any date with an event to see event details in tooltip
- Shows event title and time in the tooltip

## Helper Functions

The `includes/notification_helper.php` file provides these functions:

### Create Notifications
```php
// Notify all users
notifyAllUsers($db, "Title", "Message", "info");

// Notify specific user
notifyUser($db, $user_id, "Title", "Message", "success");

// Notify all users with specific role
notifyRole($db, "teacher", "Title", "Message", "warning");

// Generic notification creation
createNotification($db, "Title", "Message", "error", $user_id);
```

### Read Notifications
```php
// Get unread count
$count = getUnreadCount($db, $user_id);

// Get recent notifications
$notifications = getRecentNotifications($db, $user_id, 5);
```

### Mark as Read
```php
// Mark single notification as read
markAsRead($db, $notification_id, $user_id);

// Mark all as read
markAllAsRead($db, $user_id);
```

## Adding Notifications to Other Pages

To add notifications to other pages in the system:

1. Include the helper file:
```php
require_once 'includes/notification_helper.php';
```

2. Create notification after an action:
```php
// Example: After publishing exam results
notifyRole($db, 'parent', 'Exam Results Published', 'Grade 3 Term 1 results are now available', 'success');

// Example: After student registration
notifyUser($db, $parent_user_id, 'Student Registered', 'Your child has been successfully registered', 'success');

// Example: System-wide announcement
notifyAllUsers($db, 'System Maintenance', 'System will be down for maintenance on Sunday', 'warning');
```

## Notification Types

Use appropriate types for different scenarios:

- **success**: Successful operations (registrations, updates, completions)
- **info**: General information (new events, newsletters, announcements)
- **warning**: Important notices (upcoming deadlines, maintenance, reminders)
- **error**: Error messages (failed operations, system errors)

## Files Modified/Created

### Created Files:
1. `sms/setup_notifications_table.php` - Database setup script
2. `sms/includes/notification_helper.php` - Helper functions
3. `sms/notifications.php` - Full notifications page with upcoming events
4. `sms/notify_upcoming_events.php` - Script to notify users about upcoming events (run daily)
5. `sms/check_system_notifications.php` - Comprehensive system checker for SMS balance, subscriptions, pending exams
6. `sms/publish_exam_results.php` - Page to publish exam results and notify parents

### Modified Files:
1. `sms/includes/header.php` - Added real notification dropdown with database integration and upcoming events
2. `sms/calendar.php` - Added notification creation for events and newsletters, added event tooltips on hover
3. `sms/new_exams.php` - Added notification when exam marks are entered

## Future Enhancements

Consider adding notifications for:
- Fee payment reminders
- Attendance alerts
- Assignment deadlines
- Parent-teacher meeting schedules
- Student achievements/awards
- System announcements
- Low attendance warnings
- Birthday reminders

## Testing

1. **Setup**: Run `setup_notifications_table.php` to create table
2. **Calendar Events**: Add a new calendar event (should appear in upcoming events immediately and show tooltip on hover)
3. **Exam Marks**: Enter exam marks (should notify admin)
4. **Publish Results**: Visit `publish_exam_results.php` and publish completed exams (should notify parents)
5. **System Checks**: Run `check_system_notifications.php` to check SMS balance, subscriptions, and pending exams
6. **Header Dropdown**: Check notification bell icon - should show upcoming events section
7. **Notifications Page**: Visit notifications page - should see upcoming events at the top
8. **Mark as Read**: Test marking notifications as read
9. **Delete**: Test delete notification functionality
10. **Upcoming Events**: Run `notify_upcoming_events.php` to create reminders

## Cron Job Setup (Optional)

For automated notifications, set up these cron jobs:

```bash
# Check system notifications daily at 8 AM
0 8 * * * /usr/bin/php /path/to/sms/check_system_notifications.php

# Notify about upcoming events daily at 7 AM
0 7 * * * /usr/bin/php /path/to/sms/notify_upcoming_events.php
```

## Status
✅ Notifications table created
✅ Helper functions implemented
✅ Header dropdown connected to database
✅ Full notifications page created
✅ Calendar events trigger notifications
✅ Newsletters trigger notifications
✅ Upcoming events displayed in header dropdown
✅ Upcoming events displayed in notifications page
✅ Calendar hover shows event tooltips
✅ Exam marks entry triggers notifications
✅ Exam results publishing triggers notifications
✅ SMS balance checking implemented
✅ Subscription status checking implemented
✅ Pending exam marks checking implemented
✅ Script to notify about upcoming events created
✅ No dummy data - all real database queries
