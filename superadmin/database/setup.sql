-- Super Admin Database Setup
-- Create separate database for managing all schools

CREATE DATABASE IF NOT EXISTS sms_superadmin;
USE sms_superadmin;

-- Super Admin Users Table
CREATE TABLE IF NOT EXISTS superadmin_users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) UNIQUE NOT NULL,
    email VARCHAR(255) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(255) NOT NULL,
    phone VARCHAR(20),
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_login TIMESTAMP NULL,
    INDEX idx_username (username),
    INDEX idx_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Registered Schools Table
CREATE TABLE IF NOT EXISTS registered_schools (
    id INT AUTO_INCREMENT PRIMARY KEY,
    school_name VARCHAR(255) NOT NULL,
    school_code VARCHAR(50) UNIQUE NOT NULL,
    activation_key VARCHAR(512) UNIQUE NOT NULL,
    database_name VARCHAR(100) NOT NULL,
    
    -- Contact Information
    contact_person VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    address TEXT,
    
    -- Subscription Details
    subscription_status ENUM('active', 'suspended', 'expired', 'trial') DEFAULT 'trial',
    subscription_plan ENUM('basic', 'standard', 'premium', 'enterprise') DEFAULT 'basic',
    subscription_start DATE,
    subscription_end DATE,
    
    -- Limits based on plan
    max_students INT DEFAULT 100,
    max_teachers INT DEFAULT 10,
    max_classes INT DEFAULT 10,
    
    -- Usage tracking
    current_students INT DEFAULT 0,
    current_teachers INT DEFAULT 0,
    current_classes INT DEFAULT 0,
    
    -- Status
    is_active BOOLEAN DEFAULT TRUE,
    activation_date TIMESTAMP NULL,
    last_activity TIMESTAMP NULL,
    
    -- Metadata
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_by INT,
    
    INDEX idx_school_code (school_code),
    INDEX idx_activation_key (activation_key),
    INDEX idx_subscription_status (subscription_status),
    INDEX idx_is_active (is_active),
    FOREIGN KEY (created_by) REFERENCES superadmin_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Subscription Plans Table
CREATE TABLE IF NOT EXISTS subscription_plans (
    id INT AUTO_INCREMENT PRIMARY KEY,
    plan_name VARCHAR(50) UNIQUE NOT NULL,
    plan_code VARCHAR(20) UNIQUE NOT NULL,
    description TEXT,
    
    -- Limits
    max_students INT NOT NULL,
    max_teachers INT NOT NULL,
    max_classes INT NOT NULL,
    
    -- Features
    features JSON,
    
    -- Pricing
    monthly_price DECIMAL(10,2) DEFAULT 0.00,
    yearly_price DECIMAL(10,2) DEFAULT 0.00,
    
    -- Status
    is_active BOOLEAN DEFAULT TRUE,
    display_order INT DEFAULT 0,
    
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Activity Logs Table
CREATE TABLE IF NOT EXISTS activity_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    school_id INT,
    admin_id INT,
    action VARCHAR(100) NOT NULL,
    description TEXT,
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    INDEX idx_school_id (school_id),
    INDEX idx_admin_id (admin_id),
    INDEX idx_created_at (created_at),
    FOREIGN KEY (school_id) REFERENCES registered_schools(id) ON DELETE CASCADE,
    FOREIGN KEY (admin_id) REFERENCES superadmin_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert default super admin user (password: admin123)
INSERT INTO superadmin_users (username, email, password, full_name, phone) VALUES
('superadmin', 'admin@schoolsystem.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Super Administrator', '+254700000000');

-- Insert default subscription plans
INSERT INTO subscription_plans (plan_name, plan_code, description, max_students, max_teachers, max_classes, monthly_price, yearly_price, features) VALUES
('Basic', 'BASIC', 'Perfect for small schools', 100, 10, 10, 2000.00, 20000.00, '["Student Management", "Teacher Management", "Basic Reports"]'),
('Standard', 'STANDARD', 'For growing schools', 500, 50, 30, 5000.00, 50000.00, '["All Basic Features", "Fee Management", "SMS Notifications", "Advanced Reports"]'),
('Premium', 'PREMIUM', 'For established schools', 1000, 100, 50, 10000.00, 100000.00, '["All Standard Features", "Exam Management", "Timetable", "Parent Portal", "Mobile App"]'),
('Enterprise', 'ENTERPRISE', 'Unlimited for large institutions', 999999, 999999, 999999, 20000.00, 200000.00, '["All Premium Features", "Custom Branding", "API Access", "Priority Support", "Custom Integrations"]');
