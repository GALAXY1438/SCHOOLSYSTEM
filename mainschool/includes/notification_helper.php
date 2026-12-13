<?php
/**
 * Notification Helper Functions
 * Used to create notifications throughout the system
 */

/**
 * Create a notification for a specific user or all users
 * 
 * @param PDO $db Database connection
 * @param string $title Notification title
 * @param string $message Notification message
 * @param string $type Notification type: success, info, warning, error
 * @param int|null $user_id User ID (NULL for all users)
 * @return bool Success status
 */
function createNotification($db, $title, $message, $type = 'info', $user_id = null) {
    try {
        $stmt = $db->prepare("
            INSERT INTO notifications (user_id, title, message, type, created_at)
            VALUES (?, ?, ?, ?, NOW())
        ");
        
        return $stmt->execute([$user_id, $title, $message, $type]);
    } catch (Exception $e) {
        error_log("Notification creation failed: " . $e->getMessage());
        return false;
    }
}

/**
 * Create notification for all users
 */
function notifyAllUsers($db, $title, $message, $type = 'info') {
    return createNotification($db, $title, $message, $type, null);
}

/**
 * Create notification for specific user
 */
function notifyUser($db, $user_id, $title, $message, $type = 'info') {
    return createNotification($db, $title, $message, $type, $user_id);
}

/**
 * Create notification for all users with a specific role
 */
function notifyRole($db, $role, $title, $message, $type = 'info') {
    try {
        $stmt = $db->prepare("SELECT id FROM users WHERE role = ?");
        $stmt->execute([$role]);
        $users = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        $success = true;
        foreach ($users as $user_id) {
            if (!createNotification($db, $title, $message, $type, $user_id)) {
                $success = false;
            }
        }
        
        return $success;
    } catch (Exception $e) {
        error_log("Role notification failed: " . $e->getMessage());
        return false;
    }
}

/**
 * Get unread notification count for a user
 */
function getUnreadCount($db, $user_id) {
    try {
        $stmt = $db->prepare("
            SELECT COUNT(*) FROM notifications 
            WHERE (user_id = ? OR user_id IS NULL) AND is_read = 0
        ");
        $stmt->execute([$user_id]);
        return (int)$stmt->fetchColumn();
    } catch (Exception $e) {
        return 0;
    }
}

/**
 * Get recent notifications for a user
 */
function getRecentNotifications($db, $user_id, $limit = 5) {
    try {
        $stmt = $db->prepare("
            SELECT * FROM notifications 
            WHERE user_id = ? OR user_id IS NULL
            ORDER BY created_at DESC
            LIMIT ?
        ");
        $stmt->execute([$user_id, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return [];
    }
}

/**
 * Mark notification as read
 */
function markAsRead($db, $notification_id, $user_id) {
    try {
        $stmt = $db->prepare("
            UPDATE notifications 
            SET is_read = 1 
            WHERE id = ? AND (user_id = ? OR user_id IS NULL)
        ");
        return $stmt->execute([$notification_id, $user_id]);
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Mark all notifications as read for a user
 */
function markAllAsRead($db, $user_id) {
    try {
        $stmt = $db->prepare("
            UPDATE notifications 
            SET is_read = 1 
            WHERE (user_id = ? OR user_id IS NULL) AND is_read = 0
        ");
        return $stmt->execute([$user_id]);
    } catch (Exception $e) {
        return false;
    }
}
?>
