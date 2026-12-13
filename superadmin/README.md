# Super Admin Dashboard - SaaS School Management System

## Overview
This is the Super Admin portal for managing multiple schools in a SaaS (Software as a Service) model. Each school requires an activation key to use the system.

## Features
- ✅ Separate database for super admin
- ✅ School registration and management
- ✅ Activation key system
- ✅ Subscription management (Basic, Standard, Premium, Enterprise)
- ✅ Enable/Disable schools
- ✅ Activity logging
- ✅ Usage tracking per school

## Setup Instructions

### 1. Run Database Setup
```bash
php superadmin/setup_database.php
```

This creates:
- Database: `sms_superadmin`
- Tables: superadmin_users, registered_schools, subscription_plans, activity_logs
- Default super admin user

### 2. Login Credentials
```
URL: http://localhost/Humanresourse/superadmin/login.php
Username: superadmin
Password: admin123
```

⚠️ **IMPORTANT**: Change the default password after first login!

## How It Works

### For Super Admin:
1. Login to super admin dashboard
2. Add new schools with activation keys
3. Manage subscriptions (activate/suspend/expire)
4. Monitor school usage
5. View activity logs

### For Schools:
1. School receives activation key from super admin
2. School enters activation key in their dashboard
3. System validates key and activates school
4. School can use system based on subscription plan limits

## Subscription Plans

| Plan | Students | Teachers | Classes | Price/Month |
|------|----------|----------|---------|-------------|
| Basic | 100 | 10 | 10 | KES 2,000 |
| Standard | 500 | 50 | 30 | KES 5,000 |
| Premium | 1,000 | 100 | 50 | KES 10,000 |
| Enterprise | Unlimited | Unlimited | Unlimited | KES 20,000 |

## Database Structure

### sms_superadmin Database
- `superadmin_users` - Super admin accounts
- `registered_schools` - All registered schools
- `subscription_plans` - Available plans
- `activity_logs` - All activities

### School Databases
Each school has its own database (e.g., `sms`, `school_abc`, etc.)

## File Structure
```
superadmin/
├── config/
│   ├── database.php       # Super admin DB connection
│   └── session.php        # Session management
├── database/
│   └── setup.sql          # Database schema
├── includes/
│   ├── header.php         # Dashboard header
│   └── footer.php         # Dashboard footer
├── login.php              # Super admin login
├── index.php              # Dashboard home
├── schools.php            # Manage schools
├── add_school.php         # Add new school
├── school_details.php     # School details & activation key
├── activation_keys.php    # Manage activation keys
├── subscription_plans.php # Manage plans
├── activity_logs.php      # View logs
├── logout.php             # Logout
└── setup_database.php     # Database setup script
```

## Next Steps

### 1. Add Activation Key Input to School Dashboard
Add a banner at the top of school dashboard:
```php
if (!isSchoolActivated()) {
    // Show activation key input form
}
```

### 2. Create Activation Validation
Check activation key against super admin database

### 3. Enforce Subscription Limits
- Check student count before adding new student
- Check teacher count before adding new teacher
- Show upgrade prompt when limit reached

### 4. Add Subscription Expiry Checks
- Daily cron job to check expiring subscriptions
- Send email notifications
- Auto-suspend expired schools

## Security Notes
- Super admin database is separate from school databases
- Activation keys are unique and cannot be reused
- All activities are logged
- Password hashing using bcrypt
- Session management with secure cookies

## Support
For issues or questions, contact the development team.
