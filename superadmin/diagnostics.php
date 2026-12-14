<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SuperAdmin Diagnostics</title>
    <script>(function(){var t=localStorage.getItem('sms_theme')||'light';document.documentElement.classList.add('theme-booting');document.documentElement.setAttribute('data-theme',t);})();</script>
    <link rel="stylesheet" href="assets/css/mono-theme.css?v=1">
    <link rel="stylesheet" href="assets/css/icons.css?v=1">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 40px 20px;
        }
        
        .container {
            max-width: 1000px;
            margin: 0 auto;
        }
        
        .header {
            text-align: center;
            color: white;
            margin-bottom: 48px;
        }
        
        .header h1 {
            font-size: 42px;
            font-weight: 600;
            margin-bottom: 12px;
            text-shadow: 0 2px 4px rgba(0,0,0,0.2);
        }
        
        .header p {
            font-size: 18px;
            opacity: 0.95;
        }
        
        .tools-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 24px;
            margin-bottom: 32px;
        }
        
        .tool-card {
            background: white;
            border-radius: 12px;
            padding: 32px;
            box-shadow: 0 8px 24px rgba(0,0,0,0.15);
            transition: all 0.3s ease;
            text-decoration: none;
            color: inherit;
            display: block;
        }
        
        .tool-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 12px 32px rgba(0,0,0,0.2);
        }
        
        .tool-icon {
            width: 64px;
            height: 64px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 20px;
        }
        
        .tool-icon .mi {
            font-size: 36px;
            color: white;
        }
        
        .icon-blue { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
        .icon-green { background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%); }
        .icon-orange { background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); }
        .icon-purple { background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%); }
        .icon-red { background: linear-gradient(135deg, #fa709a 0%, #fee140 100%); }
        
        .tool-title {
            font-size: 22px;
            font-weight: 600;
            color: #202124;
            margin-bottom: 12px;
        }
        
        .tool-description {
            font-size: 14px;
            color: #5f6368;
            line-height: 1.6;
            margin-bottom: 16px;
        }
        
        .tool-status {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 16px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .status-check { background: #e8f5e9; color: #2e7d32; }
        .status-test { background: #e3f2fd; color: #1976d2; }
        .status-debug { background: #fff3e0; color: #f57c00; }
        
        .main-actions {
            display: flex;
            gap: 16px;
            justify-content: center;
            flex-wrap: wrap;
        }
        
        .btn {
            padding: 16px 32px;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            transition: all 0.3s ease;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(0,0,0,0.2);
        }
        
        .btn-primary {
            background: white;
            color: #667eea;
        }
        
        .btn-success {
            background: #2e7d32;
            color: white;
        }
        
        .info-box {
            background: white;
            border-radius: 12px;
            padding: 24px;
            margin-top: 32px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        
        .info-box h3 {
            color: #202124;
            margin-bottom: 16px;
            font-size: 20px;
        }
        
        .info-box p {
            color: #5f6368;
            line-height: 1.6;
            margin-bottom: 12px;
        }
        
        .credentials {
            background: #f8f9fa;
            padding: 16px;
            border-radius: 8px;
            border-left: 4px solid #667eea;
            margin-top: 16px;
        }
        
        .credentials strong {
            color: #202124;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🔧 SuperAdmin Diagnostics</h1>
            <p>Troubleshooting tools for login and system issues</p>
        </div>
        
        <div class="tools-grid">
            <a href="test_session.php" class="tool-card">
                <div class="tool-icon icon-blue">
                    <span class="mi mi-settings"></span>
                </div>
                <div class="tool-title">Session Test</div>
                <div class="tool-description">
                    Test if PHP sessions are working correctly. Checks session configuration, persistence, and file storage.
                </div>
                <span class="tool-status status-test">Basic Test</span>
            </a>
            
            <a href="check_user.php" class="tool-card">
                <div class="tool-icon icon-green">
                    <span class="mi mi-person_search"></span>
                </div>
                <div class="tool-title">Check User</div>
                <div class="tool-description">
                    Verify that the superadmin user exists in the database and the password is correct. Auto-fixes password if needed.
                </div>
                <span class="tool-status status-check">User Check</span>
            </a>
            
            <a href="test_login.php" class="tool-card">
                <div class="tool-icon icon-orange">
                    <span class="mi mi-login"></span>
                </div>
                <div class="tool-title">Test Login</div>
                <div class="tool-description">
                    Test the complete login flow without redirects. Shows if authentication, session setting, and checks work properly.
                </div>
                <span class="tool-status status-test">Flow Test</span>
            </a>
            
            <a href="debug_login.php" class="tool-card">
                <div class="tool-icon icon-purple">
                    <span class="mi mi-bug_report"></span>
                </div>
                <div class="tool-title">Debug Login</div>
                <div class="tool-description">
                    Step-by-step login process with detailed output. Shows exactly where the login process succeeds or fails.
                </div>
                <span class="tool-status status-debug">Debug Mode</span>
            </a>
            
            <a href="setup_superadmin_database.php" class="tool-card">
                <div class="tool-icon icon-red">
                    <span class="mi mi-storage"></span>
                </div>
                <div class="tool-title">Setup Database</div>
                <div class="tool-description">
                    Recreate the SuperAdmin database from scratch. Creates all tables and default user. Use if database is corrupted.
                </div>
                <span class="tool-status status-check">Database Setup</span>
            </a>
            
            <a href="reset_database.php" class="tool-card">
                <div class="tool-icon icon-green">
                    <span class="mi mi-refresh"></span>
                </div>
                <div class="tool-title">Reset Database</div>
                <div class="tool-description">
                    Drop and recreate the entire SuperAdmin database. Warning: This deletes all data! Only use for fresh start.
                </div>
                <span class="tool-status status-debug">Reset All</span>
            </a>
        </div>
        
        <div class="main-actions">
            <a href="login.php" class="btn btn-primary">
                <span class="mi mi-login"></span>
                Go to Login Page
            </a>
            <a href="index.php" class="btn btn-success">
                <span class="mi mi-dashboard"></span>
                Go to Dashboard
            </a>
        </div>
        
        <div class="info-box">
            <h3>📋 Default Credentials</h3>
            <div class="credentials">
                <p><strong>Username:</strong> superadmin</p>
                <p style="margin-bottom: 0;"><strong>Password:</strong> admin123</p>
            </div>
        </div>
        
        <div class="info-box">
            <h3>🔍 Troubleshooting Steps</h3>
            <p><strong>1. Test Sessions:</strong> Run "Session Test" to verify PHP sessions work</p>
            <p><strong>2. Check User:</strong> Run "Check User" to verify the superadmin account exists</p>
            <p><strong>3. Test Login:</strong> Run "Test Login" to test authentication without redirects</p>
            <p><strong>4. Debug Login:</strong> Run "Debug Login" to see detailed step-by-step process</p>
            <p style="margin-bottom: 0;"><strong>5. Try Normal Login:</strong> If all tests pass, try the normal login page</p>
        </div>
        
        <div class="info-box">
            <h3>⚠️ Common Issues</h3>
            <p><strong>Session not persisting:</strong> Clear browser cookies, try incognito mode, or check session save path</p>
            <p><strong>Database connection error:</strong> Verify MySQL is running and credentials are correct</p>
            <p><strong>User not found:</strong> Run "Setup Database" to create the default user</p>
            <p style="margin-bottom: 0;"><strong>Password incorrect:</strong> Run "Check User" to auto-reset the password</p>
        </div>
    </div>
</body>
</html>
