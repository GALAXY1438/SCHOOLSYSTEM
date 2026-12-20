<?php
/**
 * Setup SuperAdmin Database (PostgreSQL)
 * Creates the `superadminapi` database and all SuperAdmin tables.
 *
 * This portal belongs to the OWNER only and is never shipped to schools.
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/config/database.php';

$host = SA_DB_HOST;
$port = SA_DB_PORT;
$user = SA_DB_USER;
$pass = SA_DB_PASS;
$dbName = SA_DB_NAME;

echo "<!DOCTYPE html>
<html>
<head>
    <title>SuperAdmin Database Setup</title>
    <style>
        body { font-family: Arial, sans-serif; padding: 40px; background: #f5f5f5; }
        .container { max-width: 800px; margin: 0 auto; background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        h1 { color: #333; }
        .success { color: #2e7d32; padding: 10px; background: #e8f5e9; border-radius: 4px; margin: 10px 0; }
        .error { color: #c62828; padding: 10px; background: #ffebee; border-radius: 4px; margin: 10px 0; }
        .info { color: #1565c0; padding: 10px; background: #e3f2fd; border-radius: 4px; margin: 10px 0; }
        .step { margin: 20px 0; padding: 15px; background: #f9f9f9; border-left: 4px solid #1976d2; }
        code { background: #e0e0e0; padding: 2px 6px; border-radius: 3px; }
    </style>
    <script>(function(){var t=localStorage.getItem('sms_theme')||'light';document.documentElement.classList.add('theme-booting');document.documentElement.setAttribute('data-theme',t);})();</script>
    <link rel='stylesheet' href='assets/css/mono-theme.css?v=1'>
</head>
<body>
<div class='container'>
<h1>🔧 SuperAdmin Database Setup (PostgreSQL)</h1>";

try {
    echo "<div class='step'><strong>Step 1:</strong> Connecting to PostgreSQL...</div>";
    $pdo = new PDO("pgsql:host={$host};port={$port};dbname=postgres", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    echo "<div class='success'>✓ Connected to PostgreSQL at {$host}:{$port} as {$user}</div>";

    echo "<div class='step'><strong>Step 2:</strong> Creating database '{$dbName}'...</div>";
    $exists = $pdo->query("SELECT 1 FROM pg_database WHERE datname = " . $pdo->quote($dbName))->fetchColumn();
    if (!$exists) {
        $pdo->exec("CREATE DATABASE \"{$dbName}\"");
        echo "<div class='success'>✓ Database '{$dbName}' created</div>";
    } else {
        echo "<div class='success'>✓ Database '{$dbName}' already exists</div>";
    }
    $pdo = null;

    echo "<div class='step'><strong>Step 3:</strong> Connecting to '{$dbName}' and creating tables...</div>";
    $db = new PDO("pgsql:host={$host};port={$port};dbname={$dbName}", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    // ── superadmin_users ───────────────────────────────────────────────────
    $db->exec("
        CREATE TABLE IF NOT EXISTS superadmin_users (
            id          SERIAL PRIMARY KEY,
            username    VARCHAR(100) UNIQUE NOT NULL,
            password    VARCHAR(255) NOT NULL,
            full_name   VARCHAR(255) NOT NULL,
            email       VARCHAR(255) UNIQUE NOT NULL,
            phone       VARCHAR(30),
            status      VARCHAR(20) DEFAULT 'active',
            created_at  TIMESTAMP DEFAULT NOW(),
            last_login  TIMESTAMP
        )
    ");
    echo "<div class='success'>✓ superadmin_users table ready</div>";

    // ── schools ────────────────────────────────────────────────────────────
    // activation_key holds a signed offline license key which can be long,
    // so the column is generously sized.
    $db->exec("
        CREATE TABLE IF NOT EXISTS schools (
            id                  SERIAL PRIMARY KEY,
            school_name         VARCHAR(255) NOT NULL,
            school_code         VARCHAR(50) UNIQUE,
            activation_key      TEXT UNIQUE,
            database_name       VARCHAR(100),
            contact_person      VARCHAR(255),
            email               VARCHAR(255),
            phone               VARCHAR(50),
            address             TEXT,
            subscription_plan   VARCHAR(50) DEFAULT 'basic',
            subscription_status VARCHAR(50) DEFAULT 'trial',
            subscription_start  DATE,
            subscription_end    DATE,
            activation_expiry   DATE,
            max_students        INT DEFAULT 100,
            max_teachers        INT DEFAULT 10,
            max_classes         INT DEFAULT 10,
            is_active           SMALLINT DEFAULT 1,
            is_activated        SMALLINT DEFAULT 0,
            activated_at        TIMESTAMP,
            last_seen           TIMESTAMP,
            app_version         VARCHAR(20),
            created_at          TIMESTAMP DEFAULT NOW(),
            created_by          INT
        )
    ");
    echo "<div class='success'>✓ schools table ready</div>";

    // Tracking columns for existing installs (idempotent).
    $db->exec("ALTER TABLE schools ADD COLUMN IF NOT EXISTS last_seen TIMESTAMP NULL");
    $db->exec("ALTER TABLE schools ADD COLUMN IF NOT EXISTS app_version VARCHAR(20) NULL");

    // ── subscription_plans ─────────────────────────────────────────────────
    $db->exec("
        CREATE TABLE IF NOT EXISTS subscription_plans (
            id            SERIAL PRIMARY KEY,
            plan_name     VARCHAR(50) UNIQUE NOT NULL,
            plan_code     VARCHAR(20) UNIQUE NOT NULL,
            monthly_price DECIMAL(10,2) DEFAULT 0.00,
            max_students  INT NOT NULL,
            max_teachers  INT NOT NULL,
            max_classes   INT NOT NULL,
            features      TEXT,
            is_active     SMALLINT DEFAULT 1,
            display_order INT DEFAULT 0,
            created_at    TIMESTAMP DEFAULT NOW()
        )
    ");
    echo "<div class='success'>✓ subscription_plans table ready</div>";

    // ── activity_logs ──────────────────────────────────────────────────────
    $db->exec("
        CREATE TABLE IF NOT EXISTS activity_logs (
            id          SERIAL PRIMARY KEY,
            school_id   INT,
            admin_id    INT,
            action      VARCHAR(100) NOT NULL,
            description TEXT,
            ip_address  VARCHAR(45),
            user_agent  TEXT,
            created_at  TIMESTAMP DEFAULT NOW()
        )
    ");
    echo "<div class='success'>✓ activity_logs table ready</div>";

    // ── system_settings ────────────────────────────────────────────────────
    $db->exec("
        CREATE TABLE IF NOT EXISTS system_settings (
            id            SERIAL PRIMARY KEY,
            setting_key   VARCHAR(100) UNIQUE NOT NULL,
            setting_value TEXT,
            created_at    TIMESTAMP DEFAULT NOW(),
            updated_at    TIMESTAMP DEFAULT NOW()
        )
    ");
    $default_settings = [
        'system_name'          => 'School Management System',
        'system_email'         => 'dantech1438@gmail.com',
        'system_phone'         => '0706039116',
        'maintenance_mode'     => '0',
        'sms_api_url'          => '',
        'sms_api_key'          => '',
        'sms_sender_id'        => 'SCHOOL',
        'default_sms_credits'  => '3',
        'payment_api_url'      => '',
        'payment_api_key'      => '',
        'payment_callback_url' => '',
        'currency'             => 'KES',
        'till_number'          => '4086450',
    ];
    $stmt = $db->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON CONFLICT (setting_key) DO NOTHING");
    foreach ($default_settings as $k => $v) { $stmt->execute([$k, $v]); }
    echo "<div class='success'>✓ system_settings table ready</div>";

    // ── payment_api_settings ───────────────────────────────────────────────
    $db->exec("
        CREATE TABLE IF NOT EXISTS payment_api_settings (
            id            SERIAL PRIMARY KEY,
            provider_name VARCHAR(50) UNIQUE NOT NULL,
            api_username  VARCHAR(255),
            api_password  VARCHAR(255),
            account_id    VARCHAR(100),
            auth_token    TEXT,
            callback_url  VARCHAR(500),
            is_active     SMALLINT DEFAULT 1,
            created_at    TIMESTAMP DEFAULT NOW(),
            updated_at    TIMESTAMP DEFAULT NOW()
        )
    ");
    echo "<div class='success'>✓ payment_api_settings table ready</div>";

    // ── sms_api_settings ───────────────────────────────────────────────────
    $db->exec("
        CREATE TABLE IF NOT EXISTS sms_api_settings (
            id            SERIAL PRIMARY KEY,
            provider_name VARCHAR(50) UNIQUE NOT NULL,
            api_key       VARCHAR(255),
            sender_id     VARCHAR(11),
            api_url       VARCHAR(500),
            is_active     SMALLINT DEFAULT 1,
            created_at    TIMESTAMP DEFAULT NOW(),
            updated_at    TIMESTAMP DEFAULT NOW()
        )
    ");
    echo "<div class='success'>✓ sms_api_settings table ready</div>";

    // ── Seed the owner account ─────────────────────────────────────────────
    echo "<div class='step'><strong>Step 4:</strong> Creating default owner account...</div>";
    $stmt = $db->prepare("
        INSERT INTO superadmin_users (username, password, full_name, email)
        VALUES ('superadmin', ?, 'Super Administrator', 'admin@schoolsms.com')
        ON CONFLICT (username) DO NOTHING
    ");
    $stmt->execute([password_hash('admin123', PASSWORD_BCRYPT)]);
    echo "<div class='success'>✓ Owner account ready (username: <code>superadmin</code>, password: <code>admin123</code>)</div>";

    // ── Seed subscription plans ────────────────────────────────────────────
    echo "<div class='step'><strong>Step 5:</strong> Creating subscription plans...</div>";
    $plans = [
        ['Basic', 'BASIC', 2000, 100, 10, 10, 'Basic features for small schools', 1],
        ['Standard', 'STANDARD', 5000, 500, 50, 30, 'Standard features for medium schools', 2],
        ['Premium', 'PREMIUM', 10000, 1000, 100, 50, 'Premium features for large schools', 3],
        ['Enterprise', 'ENTERPRISE', 20000, 999999, 999999, 999999, 'Unlimited access for enterprise schools', 4],
    ];
    $stmt = $db->prepare("
        INSERT INTO subscription_plans
        (plan_name, plan_code, monthly_price, max_students, max_teachers, max_classes, features, display_order)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ON CONFLICT (plan_name) DO NOTHING
    ");
    foreach ($plans as $plan) {
        $stmt->execute($plan);
    }
    echo "<div class='success'>✓ Subscription plans ready</div>";

    echo "<div class='info' style='margin-top: 24px;'>
        <strong>🎉 SuperAdmin database setup complete!</strong><br>
        Database: <code>{$dbName}</code> (PostgreSQL)<br>
        Login: <a href='login.php'>superadmin/login.php</a> — username <code>superadmin</code>, password <code>admin123</code>
    </div>";
    echo "<div class='error' style='margin-top: 12px;'><strong>⚠️ IMPORTANT:</strong> Change the default password after your first login.</div>";

} catch (PDOException $e) {
    echo "<div class='error'><strong>Error:</strong> " . htmlspecialchars($e->getMessage()) . "</div>";
    echo "<div class='info'>If database creation failed, make sure the user <code>" . htmlspecialchars($user) . "</code> has CREATEDB rights.</div>";
}

echo "</div></body></html>";
