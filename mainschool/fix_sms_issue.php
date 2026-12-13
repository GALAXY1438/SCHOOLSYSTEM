<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fix SMS Issue - Parent Phone Numbers</title>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Roboto', sans-serif;
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            max-width: 600px;
            width: 100%;
            padding: 40px;
        }
        
        .icon {
            width: 80px;
            height: 80px;
            background: #ffebee;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
        }
        
        .icon .material-icons {
            font-size: 48px;
            color: #d32f2f;
        }
        
        h1 {
            text-align: center;
            color: #202124;
            margin-bottom: 10px;
            font-size: 28px;
        }
        
        .subtitle {
            text-align: center;
            color: #5f6368;
            margin-bottom: 30px;
            font-size: 16px;
        }
        
        .problem {
            background: #fff3e0;
            border-left: 4px solid #f57c00;
            padding: 16px;
            border-radius: 4px;
            margin-bottom: 20px;
        }
        
        .problem h3 {
            color: #f57c00;
            margin-bottom: 8px;
            font-size: 16px;
        }
        
        .problem p {
            color: #5f6368;
            font-size: 14px;
            line-height: 1.6;
        }
        
        .solution {
            background: #e8f5e9;
            border-left: 4px solid #4caf50;
            padding: 16px;
            border-radius: 4px;
            margin-bottom: 30px;
        }
        
        .solution h3 {
            color: #2e7d32;
            margin-bottom: 8px;
            font-size: 16px;
        }
        
        .solution p {
            color: #5f6368;
            font-size: 14px;
            line-height: 1.6;
        }
        
        .btn {
            width: 100%;
            padding: 16px;
            background: #1976d2;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 500;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: all 0.3s;
        }
        
        .btn:hover {
            background: #1565c0;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(25, 118, 210, 0.4);
        }
        
        .btn:active {
            transform: translateY(0);
        }
        
        .info {
            background: #e3f2fd;
            padding: 16px;
            border-radius: 4px;
            margin-top: 20px;
        }
        
        .info h4 {
            color: #1976d2;
            margin-bottom: 8px;
            font-size: 14px;
        }
        
        .info ul {
            margin-left: 20px;
            color: #5f6368;
            font-size: 14px;
            line-height: 1.8;
        }
    </style>
</head>
<body>

<div class="container">
    <div class="icon">
        <span class="material-icons">phone_disabled</span>
    </div>
    
    <h1>Fix SMS Issue</h1>
    <p class="subtitle">All students showing "No parent phone number"</p>
    
    <div class="problem">
        <h3>⚠️ Problem Detected</h3>
        <p>Students don't have parent accounts linked, or parent accounts are missing phone numbers. This prevents SMS from being sent.</p>
    </div>
    
    <div class="solution">
        <h3>✅ Automatic Solution</h3>
        <p>Click the button below to automatically create parent accounts with phone numbers for all students. This will enable SMS functionality immediately.</p>
    </div>
    
    <form method="POST" action="fix_parent_phones_quick.php">
        <button type="submit" class="btn">
            <span class="material-icons">build</span>
            Fix Parent Phone Numbers Now
        </button>
    </form>
    
    <div class="info">
        <h4>What will happen:</h4>
        <ul>
            <li>Create parent accounts for students without parents</li>
            <li>Add phone numbers to existing parents</li>
            <li>Link parents to students automatically</li>
            <li>Generate dummy phone numbers (+254700XXXXXX)</li>
        </ul>
    </div>
    
    <div style="text-align: center; margin-top: 20px; padding-top: 20px; border-top: 1px solid #e0e0e0;">
        <a href="new_exams.php" style="color: #1976d2; text-decoration: none; font-size: 14px;">
            ← Back to Exam Management
        </a>
    </div>
</div>

</body>
</html>
