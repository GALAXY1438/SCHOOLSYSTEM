# MainSchool Template

This is the template folder for creating new schools.

## How to Use This Template

### For New School Setup:

1. **Copy this folder** and rename it (e.g., `greenvalley`, `hillside`, etc.)

2. **Create a new database** in cPanel or phpMyAdmin
   - Database name: `schoolname_db` (e.g., `greenvalley_db`)

3. **Update database configuration** in the new folder
   - Look for database connection files
   - Update: host, database name, username, password

4. **Import database structure**
   - Use the SQL file from backups folder
   - Or run setup scripts

5. **Register school in SuperAdmin**
   - Go to SuperAdmin portal
   - Add new school
   - Get activation key

6. **Activate the school**
   - Open the school's URL
   - Enter activation key
   - Start using!

## Folder Structure

```
mainschool/
├── admin_login.php       # Admin login page
├── super_admin_dashboard.php  # Main dashboard
├── students.php          # Student management
├── teachers.php          # Teacher management
├── classes.php           # Class management
├── fees.php              # Fee management
├── sms.php               # SMS management
├── activate_school.php   # Activation page
├── includes/             # Shared includes
├── ajax/                 # AJAX handlers
├── assets/               # CSS, JS, images
└── config/               # Configuration files
```

## Important Files to Update for New School

1. **Database Configuration**
   - Update connection details
   - Change database name

2. **School Settings**
   - School name
   - Contact information
   - Logo/branding

3. **Activation Configuration**
   - SuperAdmin API URL (if different)

## Support

For help with setup:
- Phone: 0706039116
- Email: dantech1438@gmail.com