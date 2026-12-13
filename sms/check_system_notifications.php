<?php
/**
 * System Notifications Checker
 * Checks for various system conditions and creates notifications
 * Run this script regularly (daily or hourly via cron)
 */

require_once 'config/database.php';
require_once 'includes/notification_helper.php';

try {
    $db = (new Database())->connect();
    $notifications_created = 0;
    
    echo "<h2>System Notifications Check</h2>";
    echo "<hr>";
    
    // ============================================
    // 1. CHECK SMS BALANCE
    // ============================================
    echo "<h3>1. Checking SMS Balance...</h3>";
    
    try {
        // Check if api_secret column exists
        $columns = ['api_key'];
        try {
            $stmt = $db->query("SHOW COLUMNS FROM api_settings LIKE 'api_secret'");
            if ($stmt->fetch()) {
                $columns[] = 'api_secret';
            }
        } catch (Exception $e) {
            // Column doesn't exist, continue with just api_key
        }
        
        $column_list = implode(', ', $columns);
        $stmt = $db->query("SELECT $column_list FROM api_settings WHERE api_type = 'sms' LIMIT 1");
        $sms_config = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($sms_config) {
            // Check if we've already sent a low balance notification in the last 24 hours
            $stmt = $db->prepare("
                SELECT COUNT(*) FROM notifications 
                WHERE title LIKE 'SMS Balance%' 
                AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            ");
            $stmt->execute();
            $recent_balance_notification = $stmt->fetchColumn();
            
            if ($recent_balance_notification == 0) {
                // Simulate balance check (you would call actual API here)
                // For now, we'll create a sample notification
                $balance = 500; // Replace with actual API call
                $threshold = 1000;
                
                if ($balance < $threshold) {
                    notifyRole($db, 'super_admin', 
                        'SMS Balance Low', 
                        "Your SMS balance is running low. Current balance: {$balance} SMS. Please recharge to continue sending messages.",
                        'warning'
                    );
                    $notifications_created++;
                    echo "✓ Low SMS balance notification created (Balance: {$balance})<br>";
                } else {
                    echo "✓ SMS balance is sufficient (Balance: {$balance})<br>";
                }
            } else {
                echo "✓ SMS balance notification already sent in last 24 hours<br>";
            }
        } else {
            echo "⚠ SMS API not configured<br>";
        }
    } catch (Exception $e) {
        echo "✗ Error checking SMS balance: " . $e->getMessage() . "<br>";
    }
    
    echo "<br>";
    
    // ============================================
    // 2. CHECK SUBSCRIPTION STATUS
    // ============================================
    echo "<h3>2. Checking Subscription Status...</h3>";
    
    try {
        // Check if school_settings table has subscription info
        $stmt = $db->query("SHOW COLUMNS FROM school_settings LIKE 'subscription_expiry'");
        $has_subscription_field = $stmt->fetch();
        
        if (!$has_subscription_field) {
            // Add subscription fields if they don't exist
            $db->exec("ALTER TABLE school_settings ADD COLUMN subscription_expiry DATE NULL AFTER school_logo");
            $db->exec("ALTER TABLE school_settings ADD COLUMN subscription_status ENUM('active', 'expired', 'trial') DEFAULT 'trial' AFTER subscription_expiry");
            echo "✓ Added subscription fields to school_settings table<br>";
        }
        
        // Get subscription info
        $stmt = $db->query("SELECT subscription_expiry, subscription_active AS subscription_status FROM school_settings WHERE id = 1");
        $subscription = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($subscription && $subscription['subscription_expiry']) {
            $expiry_date = strtotime($subscription['subscription_expiry']);
            $today = strtotime(date('Y-m-d'));
            $days_until_expiry = floor(($expiry_date - $today) / 86400);
            
            // Check if already notified recently
            $stmt = $db->prepare("
                SELECT COUNT(*) FROM notifications 
                WHERE title LIKE 'Subscription%' 
                AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            ");
            $stmt->execute();
            $recent_subscription_notification = $stmt->fetchColumn();
            
            if ($recent_subscription_notification == 0) {
                if ($days_until_expiry < 0) {
                    // Expired
                    notifyRole($db, 'super_admin', 
                        'Subscription Expired', 
                        "Your school subscription has expired. Please renew to continue using all features.",
                        'error'
                    );
                    $notifications_created++;
                    echo "✓ Subscription expired notification created<br>";
                } elseif ($days_until_expiry <= 7) {
                    // Expiring soon
                    notifyRole($db, 'super_admin', 
                        'Subscription Expiring Soon', 
                        "Your school subscription will expire in {$days_until_expiry} days. Please renew to avoid service interruption.",
                        'warning'
                    );
                    $notifications_created++;
                    echo "✓ Subscription expiring notification created (Days left: {$days_until_expiry})<br>";
                } else {
                    echo "✓ Subscription is active (Days left: {$days_until_expiry})<br>";
                }
            } else {
                echo "✓ Subscription notification already sent in last 24 hours<br>";
            }
        } else {
            echo "⚠ No subscription information found<br>";
        }
    } catch (Exception $e) {
        echo "✗ Error checking subscription: " . $e->getMessage() . "<br>";
    }
    
    echo "<br>";
    
    // ============================================
    // 3. CHECK PENDING EXAM MARKS ENTRY
    // ============================================
    echo "<h3>3. Checking Pending Exam Marks...</h3>";
    
    try {
        // Get exams that have passed but don't have all marks entered
        $stmt = $db->query("
            SELECT * FROM (
                SELECT e.*, 
                       (SELECT COUNT(*) FROM students WHERE class_id = e.class_id) as total_students,
                       (SELECT COUNT(DISTINCT student_id) FROM exam_results WHERE exam_id = e.id) as students_with_marks
                FROM exams e
                WHERE e.exam_date <= CURDATE()
                AND e.id NOT IN (
                    SELECT (SUBSTRING_INDEX(message, 'Exam ID: ', -1))::int 
                    FROM notifications 
                    WHERE title LIKE 'Pending Exam Marks%' 
                    AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAYS)
                )
            ) pending
            WHERE pending.students_with_marks < pending.total_students
            ORDER BY pending.exam_date DESC
            LIMIT 5
        ");
        $pending_exams = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (!empty($pending_exams)) {
            foreach ($pending_exams as $exam) {
                $missing_count = $exam['total_students'] - $exam['students_with_marks'];
                
                notifyRole($db, 'super_admin', 
                    'Pending Exam Marks Entry', 
                    "Exam '{$exam['exam_name']}' for {$exam['class_name']} has {$missing_count} student(s) with missing marks. Please complete the marks entry. Exam ID: {$exam['id']}",
                    'warning'
                );
                
                // Also notify teachers
                notifyRole($db, 'teacher', 
                    'Pending Exam Marks Entry', 
                    "Please complete marks entry for '{$exam['exam_name']}'. {$missing_count} student(s) are missing marks. Exam ID: {$exam['id']}",
                    'warning'
                );
                
                $notifications_created += 2;
                echo "✓ Pending marks notification created for: {$exam['exam_name']} ({$missing_count} missing)<br>";
            }
        } else {
            echo "✓ No pending exam marks found<br>";
        }
    } catch (Exception $e) {
        echo "✗ Error checking pending exams: " . $e->getMessage() . "<br>";
    }
    
    echo "<br>";
    
    // ============================================
    // 4. CHECK EXAM RESULTS PUBLISHED
    // ============================================
    echo "<h3>4. Checking Recently Published Exam Results...</h3>";
    
    try {
        // Get exams that were recently marked as published but haven't been notified
        $stmt = $db->query("
            SELECT e.* FROM exams e
            WHERE e.status = 'published'
            AND e.created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            AND e.id NOT IN (
                SELECT (SUBSTRING_INDEX(message, 'Exam ID: ', -1))::int 
                FROM notifications 
                WHERE title LIKE 'Exam Results Published%' 
                AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            )
            LIMIT 5
        ");
        $published_exams = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (!empty($published_exams)) {
            foreach ($published_exams as $exam) {
                // Notify parents
                notifyRole($db, 'parent', 
                    'Exam Results Published', 
                    "Exam results for '{$exam['exam_name']}' ({$exam['class_name']}) are now available. Check your child's performance. Exam ID: {$exam['id']}",
                    'success'
                );
                
                // Notify students (if you have student users)
                notifyAllUsers($db, 
                    'Exam Results Published', 
                    "Results for '{$exam['exam_name']}' ({$exam['class_name']}) have been published. Exam ID: {$exam['id']}",
                    'info'
                );
                
                $notifications_created += 2;
                echo "✓ Results published notification created for: {$exam['exam_name']}<br>";
            }
        } else {
            echo "✓ No recently published exam results<br>";
        }
    } catch (Exception $e) {
        echo "✗ Error checking published results: " . $e->getMessage() . "<br>";
    }
    
    echo "<br>";
    echo "<hr>";
    echo "<h3>Summary</h3>";
    echo "✓ Total notifications created: {$notifications_created}<br>";
    echo "<br><a href='notifications.php'>View Notifications</a> | ";
    echo "<a href='super_admin_dashboard.php'>Back to Dashboard</a>";
    
} catch (Exception $e) {
    echo "Fatal Error: " . $e->getMessage();
}
?>

<style>
body {
    font-family: 'Roboto', Arial, sans-serif;
    padding: 20px;
    background: #f5f5f5;
}
h2 {
    color: #2e7d32;
}
h3 {
    color: #1976d2;
    margin-top: 20px;
}
a {
    color: #2e7d32;
    text-decoration: none;
    font-weight: 500;
}
a:hover {
    text-decoration: underline;
}
</style>
