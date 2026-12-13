<?php
session_start();
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Must be logged in to see this page
requireLogin();

// Pull details — prefer session cache, fall back to DB
$expiry_date  = $_SESSION['_sub_expiry_date']  ?? null;
$days_overdue = $_SESSION['_sub_days_overdue'] ?? 0;

if (!$expiry_date) {
    try {
        $db   = (new Database())->connect();
        $stmt = $db->query("SELECT subscription_expiry FROM school_settings WHERE id = 1 LIMIT 1");
        $row  = $stmt->fetch(PDO::FETCH_ASSOC);
        $expiry_date = $row['subscription_expiry'] ?? null;
        if ($expiry_date) {
            $diff = (new DateTime())->diff(new DateTime($expiry_date));
            $days_overdue = (int)$diff->days;
        }
    } catch (Exception $e) {
        // ignore
    }
}

$expiry_formatted = $expiry_date ? date('d M Y', strtotime($expiry_date)) : 'Unknown';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Subscription Expired</title>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Roboto', sans-serif;
            background: #f5f5f5;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
        }
        .card {
            background: white;
            border-radius: 8px;
            box-shadow: 0 8px 32px rgba(0,0,0,0.15);
            max-width: 480px;
            width: 90%;
            overflow: hidden;
        }
        .card-header {
            background: linear-gradient(135deg, #d32f2f 0%, #c62828 100%);
            color: white;
            padding: 32px 24px;
            text-align: center;
        }
        .card-header .material-icons { font-size: 64px; display: block; margin-bottom: 12px; }
        .card-header h1 { font-size: 24px; font-weight: 500; }
        .card-body { padding: 32px 24px; text-align: center; }
        .card-body p {
            font-size: 16px;
            color: #5f6368;
            margin-bottom: 24px;
            line-height: 1.6;
        }
        .card-body strong { color: #d32f2f; }
        .expiry-box {
            background: #ffebee;
            border-left: 4px solid #d32f2f;
            border-radius: 4px;
            padding: 16px;
            margin-bottom: 24px;
            text-align: left;
        }
        .expiry-box p { margin: 0; font-size: 14px; color: #c62828; }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            padding: 14px 24px;
            border: none;
            border-radius: 4px;
            font-size: 15px;
            font-weight: 500;
            cursor: pointer;
            text-decoration: none;
            margin-bottom: 12px;
            transition: opacity 0.2s;
        }
        .btn:hover { opacity: 0.9; }
        .btn-primary { background: #00897b; color: white; }
        .btn-secondary { background: #1976d2; color: white; }
        .help-text { font-size: 12px; color: #9e9e9e; margin-top: 8px; }
    </style>
</head>
<body>
    <div class="card">
        <div class="card-header">
            <span class="material-icons">lock</span>
            <h1>Subscription Expired</h1>
        </div>
        <div class="card-body">
            <p>
                Your subscription expired
                <strong><?php echo $days_overdue; ?> day<?php echo $days_overdue !== 1 ? 's' : ''; ?> ago</strong>.
                Please renew your subscription to continue using the system.
            </p>

            <div class="expiry-box">
                <p><strong>Expiry Date:</strong> <?php echo htmlspecialchars($expiry_formatted); ?></p>
            </div>

            <a href="subscription_payment.php" class="btn btn-primary">
                <span class="material-icons">payment</span>
                Renew Subscription Now
            </a>

            <a href="manual_subscription_payment.php" class="btn btn-secondary">
                <span class="material-icons">account_balance</span>
                Pay Manually via Till
            </a>

            <p class="help-text">Contact support if you need assistance</p>
        </div>
    </div>
</body>
</html>
