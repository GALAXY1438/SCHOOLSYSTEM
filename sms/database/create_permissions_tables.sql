-- Roles Table
CREATE TABLE IF NOT EXISTS roles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    role_name VARCHAR(100) NOT NULL UNIQUE,
    description TEXT,
    is_system_role BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Permissions Table
CREATE TABLE IF NOT EXISTS permissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    permission_name VARCHAR(100) NOT NULL UNIQUE,
    permission_key VARCHAR(100) NOT NULL UNIQUE,
    module VARCHAR(50) NOT NULL,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Role Permissions Table (Many-to-Many)
CREATE TABLE IF NOT EXISTS role_permissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    role_id INT NOT NULL,
    permission_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE,
    UNIQUE KEY unique_role_permission (role_id, permission_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- User Roles Table (Many-to-Many)
CREATE TABLE IF NOT EXISTS user_roles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    role_id INT NOT NULL,
    assigned_by INT,
    assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL,
    UNIQUE KEY unique_user_role (user_id, role_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert default system roles
INSERT INTO roles (role_name, description, is_system_role) VALUES
('Super Admin', 'Full system access with all permissions', TRUE),
('Finance Manager', 'Manage all finance operations', FALSE),
('HR Manager', 'Manage human resources and staff', FALSE),
('Teacher', 'Access to teaching and student management', FALSE),
('Accountant', 'View and manage financial records', FALSE)
ON DUPLICATE KEY UPDATE role_name = role_name;

-- Insert default permissions
INSERT INTO permissions (permission_name, permission_key, module, description) VALUES
-- Finance Module
('View Finance Dashboard', 'finance.view', 'Finance', 'View finance dashboard and statistics'),
('Manage Fee Structures', 'finance.fee_structures', 'Finance', 'Create and edit fee structures'),
('Record Payments', 'finance.record_payments', 'Finance', 'Record student fee payments'),
('View Student Balances', 'finance.view_balances', 'Finance', 'View student fee balances'),
('Manage Discounts', 'finance.manage_discounts', 'Finance', 'Add and remove fee discounts'),
('M-Pesa Integration', 'finance.mpesa', 'Finance', 'Access M-Pesa payment integration'),
('Print Receipts', 'finance.print_receipts', 'Finance', 'Print payment receipts'),

-- HR Module
('View Staff', 'hr.view_staff', 'HR', 'View staff members'),
('Add Staff', 'hr.add_staff', 'HR', 'Add new staff members'),
('Edit Staff', 'hr.edit_staff', 'HR', 'Edit staff information'),
('Delete Staff', 'hr.delete_staff', 'HR', 'Delete staff members'),
('Manage Payroll', 'hr.payroll', 'HR', 'Manage staff payroll'),
('View Attendance', 'hr.view_attendance', 'HR', 'View staff attendance'),

-- Students Module
('View Students', 'students.view', 'Students', 'View student information'),
('Add Students', 'students.add', 'Students', 'Add new students'),
('Edit Students', 'students.edit', 'Students', 'Edit student information'),
('Delete Students', 'students.delete', 'Students', 'Delete students'),
('Manage Classes', 'students.manage_classes', 'Students', 'Manage classes and grades'),

-- Exams Module
('View Exams', 'exams.view', 'Exams', 'View exam results'),
('Create Exams', 'exams.create', 'Exams', 'Create new exams'),
('Enter Results', 'exams.enter_results', 'Exams', 'Enter exam results'),
('Print Reports', 'exams.print_reports', 'Exams', 'Print exam reports'),

-- Academic Module
('Manage Subjects', 'academic.subjects', 'Academic', 'Manage subjects'),
('Manage Grades', 'academic.grades', 'Academic', 'Manage grade levels'),
('Academic Settings', 'academic.settings', 'Academic', 'Configure academic settings'),

-- System Module
('User Management', 'system.users', 'System', 'Manage system users'),
('Role Management', 'system.roles', 'System', 'Manage roles and permissions'),
('System Settings', 'system.settings', 'System', 'Configure system settings'),
('View Reports', 'system.reports', 'System', 'Access system reports'),
('Backup Database', 'system.backup', 'System', 'Backup database')
ON DUPLICATE KEY UPDATE permission_name = permission_name;

-- Assign all permissions to Super Admin role
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
CROSS JOIN permissions p
WHERE r.role_name = 'Super Admin'
ON DUPLICATE KEY UPDATE role_id = role_id;

-- Assign Finance permissions to Finance Manager role
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
CROSS JOIN permissions p
WHERE r.role_name = 'Finance Manager' AND p.module = 'Finance'
ON DUPLICATE KEY UPDATE role_id = role_id;

-- Assign HR permissions to HR Manager role
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
CROSS JOIN permissions p
WHERE r.role_name = 'HR Manager' AND p.module = 'HR'
ON DUPLICATE KEY UPDATE role_id = role_id;
