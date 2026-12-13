# Permissions Management System

## Overview
A comprehensive role-based access control (RBAC) system that allows you to create custom roles and assign specific permissions to users for different modules (Finance, HR, Students, Exams, etc.).

## Features

### 1. Role Management
- Create custom roles with specific permissions
- Edit existing roles and their permissions
- Delete custom roles (system roles are protected)
- View all roles with permission counts

### 2. Permission System
Permissions are organized by modules:

#### Finance Module
- View Finance Dashboard
- Manage Fee Structures
- Record Payments
- View Student Balances
- Manage Discounts
- M-Pesa Integration
- Print Receipts

#### HR Module
- View Staff
- Add Staff
- Edit Staff
- Delete Staff
- Manage Payroll
- View Attendance

#### Students Module
- View Students
- Add Students
- Edit Students
- Delete Students
- Manage Classes

#### Exams Module
- View Exams
- Create Exams
- Enter Results
- Print Reports

#### Academic Module
- Manage Subjects
- Manage Grades
- Academic Settings

#### System Module
- User Management
- Role Management
- System Settings
- View Reports
- Backup Database

### 3. User Role Assignment
- Assign multiple roles to a single user
- View current roles for each user
- Track who assigned roles and when

## Default Roles

### Super Admin
- Full system access with all permissions
- Cannot be deleted (system role)

### Finance Manager
- All Finance module permissions
- Can manage fee structures, payments, discounts

### HR Manager
- All HR module permissions
- Can manage staff and payroll

### Teacher
- Access to teaching and student management
- Limited permissions for classroom activities

### Accountant
- View and manage financial records
- Read-only access to most finance features

## Database Tables

### `roles`
Stores role definitions
- `id` - Primary key
- `role_name` - Unique role name
- `description` - Role description
- `is_system_role` - Protected system roles

### `permissions`
Stores all available permissions
- `id` - Primary key
- `permission_name` - Display name
- `permission_key` - Unique key (e.g., finance.view)
- `module` - Module grouping
- `description` - Permission description

### `role_permissions`
Many-to-many relationship between roles and permissions
- `role_id` - Foreign key to roles
- `permission_id` - Foreign key to permissions

### `user_roles`
Many-to-many relationship between users and roles
- `user_id` - Foreign key to users
- `role_id` - Foreign key to roles
- `assigned_by` - Who assigned the role
- `assigned_at` - When it was assigned

## Usage

### Creating a New Role
1. Go to Permissions page
2. Click "Create Role"
3. Enter role name and description
4. Select permissions from different modules
5. Click "Save Role"

### Assigning Roles to Users
1. Go to Permissions page
2. Click "User Permissions" tab
3. Click "Manage Roles" for a user
4. Select one or more roles
5. Click "Save Roles"

### Editing a Role
1. Go to Permissions page
2. Click "Edit" on the role
3. Modify name, description, or permissions
4. Click "Save Role"

## Access Control

To check if a user has a specific permission in your code:

```php
// Check if user has permission
function hasPermission($user_id, $permission_key) {
    global $db;
    
    $stmt = $db->prepare("
        SELECT COUNT(*) 
        FROM user_roles ur
        JOIN role_permissions rp ON ur.role_id = rp.role_id
        JOIN permissions p ON rp.permission_id = p.id
        WHERE ur.user_id = ? AND p.permission_key = ?
    ");
    $stmt->execute([$user_id, $permission_key]);
    
    return $stmt->fetchColumn() > 0;
}

// Usage
if (hasPermission($_SESSION['user_id'], 'finance.record_payments')) {
    // Allow payment recording
} else {
    // Deny access
}
```

## Security Notes

1. **System Roles**: Super Admin and other system roles cannot be deleted
2. **Permission Checks**: Always verify permissions before allowing actions
3. **Audit Trail**: All role assignments are tracked with user and timestamp
4. **Multiple Roles**: Users can have multiple roles, permissions are cumulative

## Future Enhancements

- [ ] Permission inheritance (role hierarchies)
- [ ] Time-based permissions (temporary access)
- [ ] IP-based restrictions
- [ ] Activity logging for permission changes
- [ ] Bulk role assignment
- [ ] Permission templates
- [ ] Custom permission creation

## Files

- `permissions.php` - Main permissions management page
- `get_role.php` - API endpoint for fetching role data
- `get_user_roles.php` - API endpoint for fetching user roles
- `database/create_permissions_tables.sql` - Database schema
- `setup_permissions.php` - Setup script

## Access

URL: `http://localhost/Humanresourse/sms/permissions.php`

Only accessible to Super Admin users.
