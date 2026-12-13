<?php
/**
 * Notify Upcoming Events
 * This script checks for upcoming events and creates notifications
 * Run this daily via cron job or manually
 */

require_once 'config/database.php';
require_once 'includes/notification_helper.php';

try {
    $db = (new Database())->connect();
    
    // Get today's date
    $today = date('Y-m-d');
    
    // Get events happening in the next 7 days
    $stmt = $db->prepare("
        SELECT * FROM calendar_events 
        WHERE event_date >= ? 
        AND event_date <= DATE_ADD(?, INTERVAL 7 DAY)
        AND id NOT IN (
            SELECT (SUBSTRING_INDEX(message, 'Event ID: ', -1))::int 
            FROM notifications 
            WHERE title LIKE 'Upcoming Event:%' 
            AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        )
        ORDER BY event_date ASC
    ");
    $stmt->execute([$today, $today]);
    $upcoming_events = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $notification_count = 0;
    
    foreach ($upcoming_events as $event) {
        $event_date = strtotime($event['event_date']);
        $days_until = floor(($event_date - strtotime($today)) / 86400);
        
        // Create notification based on how far away the event is
        if ($days_until == 0) {
            $time_text = "today";
        } elseif ($days_until == 1) {
            $time_text = "tomorrow";
        } else {
            $time_text = "in {$days_until} days";
        }
        
        $title = "Upcoming Event: " . $event['title'];
        $message = "Don't forget! {$event['title']} is scheduled for " . date('l, M d, Y', $event_date);
        
        if ($event['event_time']) {
            $message .= " at " . date('g:i A', strtotime($event['event_time']));
        }
        
        if ($event['location']) {
            $message .= " at {$event['location']}";
        }
        
        $message .= ". Event ID: {$event['id']}";
        
        // Notify all users
        if (notifyAllUsers($db, $title, $message, 'info')) {
            $notification_count++;
        }
    }
    
    echo "✓ Successfully created {$notification_count} notification(s) for upcoming events.<br>";
    echo "<br><a href='notifications.php'>View Notifications</a>";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>
