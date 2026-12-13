# 🏫 School Management System (SMS)

A comprehensive web-based School Management System built with PHP, MySQL, and Material Design UI.

## 📋 Features

### 🔐 Multi-Role Authentication
- **Super Admin**: Complete system management
- **Teachers**: Class and student management
- **Parents**: Child progress tracking

### 👥 User Management
- User registration and authentication
- Role-based access control
- Profile management
- Security logging and rate limiting

### 🎓 Academic Management
- Student enrollment and management
- Class and subject management
- Teacher assignments
- Academic year and term management

### 📊 Attendance System
- Daily attendance marking
- Attendance reports
- Parent notifications

### 📝 Examination & Grading
- Exam management
- Grade entry and calculation
- Report card generation
- Performance analytics

### 💰 Fee Management
- Fee structure setup
- Payment tracking
- Fee statements
- Payment reminders

### 📅 Timetable Management
- Class scheduling
- Teacher timetables
- Room assignments

### 📢 Communication
- Announcements system
- Parent-teacher communication
- SMS notifications (optional)

### 📈 Reports & Analytics
- Student performance reports
- Attendance reports
- Financial reports
- Custom report generation

## 🚀 Installation

### Prerequisites
- PHP 7.4 or higher
- MySQL 5.7 or higher
- Web server (Apache/Nginx)

### Step 1: Download and Extract
1. Download the SMS system files
2. Extract to your web server directory (e.g., `htdocs/sms/`)

### Step 2: Database Setup
1. Create a MySQL database named `sms`
2. Navigate to `http://yourserver/sms/setup_database.php`
3. Follow the setup wizard to create tables and default admin user

### Step 3: Environment Configuration
1. Copy `.env.example` to `.env`
2. Update database credentials and other settings:
```env
DB_HOST=localhost
DB_USER=your_db_user
DB_PASS=your_db_password
DB_NAME=sms
SCHOOL_NAME="Your School Name"
```

### Step 4: File Permissions
Ensure the following directories are writable:
- `uploads/`
- `reports/`
- `logs/` (if exists)

### Step 5: Access the System
1. Navigate to `http://yourserver/sms/`
2. Login with default credentials:
   - **Username**: `admin`
   - **Password**: `password`
3. **Important**: Change the default password immediately!

## 🎨 Design Features

### Material Design UI
- Modern, responsive interface
- Material Icons and typography
- Consistent color scheme
- Mobile-friendly design

### Color Palette
- **Super Admin**: Blue gradient (#667eea to #764ba2)
- **Teacher**: Pink gradient (#f093fb to #f5576c)
- **Parent**: Cyan gradient (#4facfe to #00f2fe)

## 🔒 Security Features

### Authentication & Authorization
- Secure password hashing (bcrypt)
- Session management with regeneration
- Role-based access control
- CSRF protection

### Rate Limiting
- Login attempt limiting (5 attempts per 5 minutes)
- IP blocking for excessive attempts
- Security event logging

### Input Validation
- SQL injection prevention
- XSS protection
- Input sanitization
- File upload validation

## 📁 File Structure

```
sms/
├── config/
│   ├── database.php      # Database configuration
│   ├── env.php          # Environment loader
│   └── session.php      # Session management
├── includes/
│   ├── functions.php    # Common functions
│   └── security.php     # Security helpers
├── assets/
│   ├── css/            # Stylesheets
│   ├── js/             # JavaScript files
│   └── images/         # Images and icons
├── uploads/            # File uploads
├── reports/            # Generated reports
├── database_schema.sql # Database structure
├── setup_database.php # Database setup wizard
├── .env               # Environment configuration
├── index.php          # Main portal page
├── admin_login.php    # Super admin login
├── teacher_login.php  # Teacher login
├── parent_login.php   # Parent login
├── admin_dashboard.php # Admin dashboard
├── teacher_dashboard.php # Teacher dashboard
├── parent_dashboard.php # Parent dashboard
└── logout.php         # Logout handler
```

## 🛠️ Configuration

### Environment Variables (.env)
```env
# Application Settings
APP_NAME="School Management System"
APP_ENV=production
APP_DEBUG=false
SCHOOL_NAME="Your School Name"

# Database Configuration
DB_HOST=localhost
DB_USER=root
DB_PASS=your_password
DB_NAME=sms

# Academic Settings
ACADEMIC_YEAR=2026
CURRENT_TERM=1

# Security Settings
RATE_LIMIT_ATTEMPTS=5
RATE_LIMIT_WINDOW=300

# SMS API (Optional)
SMS_API_KEY=your_api_key
SMS_API_URL=https://api.provider.com/send
```

### Database Tables
The system creates 18+ tables including:
- `users` - System users (admin, teachers, parents)
- `teachers` - Teacher profiles and information
- `students` - Student records
- `parents` - Parent information
- `classes` - Class management
- `subjects` - Subject definitions
- `attendance` - Daily attendance records
- `exams` - Examination management
- `exam_results` - Student grades
- `fee_structure` - Fee definitions
- `fee_payments` - Payment records
- `timetable` - Class schedules
- `announcements` - System announcements
- `security_logs` - Security events
- And more...

## 👤 Default Users

### Super Admin
- **Username**: `admin`
- **Password**: `password`
- **Role**: Super Administrator
- **Access**: Full system management

**⚠️ Important**: Change the default password immediately after first login!

## 🔧 Customization

### Adding New Features
1. Create new PHP files in appropriate directories
2. Follow the existing code structure and security practices
3. Update navigation menus as needed
4. Add database tables if required

### Styling
- CSS files are located in `assets/css/`
- The system uses Material Design principles
- Responsive design for mobile compatibility

### Database Schema
- Modify `database_schema.sql` for structural changes
- Run setup wizard after changes
- Backup existing data before modifications

## 🐛 Troubleshooting

### Common Issues

**Database Connection Failed**
- Check `.env` file database credentials
- Ensure MySQL server is running
- Verify database exists

**Permission Denied**
- Check file permissions on upload directories
- Ensure web server has write access
- Verify PHP configuration

**Login Issues**
- Clear browser cache and cookies
- Check if account is active
- Verify rate limiting hasn't blocked IP

**Setup Wizard Fails**
- Check MySQL user privileges
- Ensure database doesn't already exist
- Review error logs

## 📞 Support

### Getting Help
1. Check this README for common solutions
2. Review error logs in browser console
3. Check PHP error logs on server
4. Verify database connectivity

### System Requirements
- **PHP**: 7.4+ (8.0+ recommended)
- **MySQL**: 5.7+ (8.0+ recommended)
- **Web Server**: Apache 2.4+ or Nginx 1.18+
- **Browser**: Modern browsers (Chrome, Firefox, Safari, Edge)

## 📄 License

This School Management System is provided as-is for educational and commercial use. Please ensure compliance with local data protection regulations when handling student and parent information.

## 🔄 Updates

### Version History
- **v1.0.0**: Initial release with core functionality
- Multi-role authentication system
- Basic academic management
- Material Design UI
- Security features

### Future Enhancements
- Mobile app integration
- Advanced reporting
- Online examination system
- Library management
- Transport management
- Hostel management

---

**📧 For technical support or customization requests, please contact your system administrator.**