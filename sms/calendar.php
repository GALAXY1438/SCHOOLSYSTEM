<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/notification_helper.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';
$activeTab = $_GET['tab'] ?? 'events';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $tab = $_POST['tab'] ?? 'events';
    $activeTab = $tab;
    
    try {
        if ($tab == 'add_event') {
            $event_title = sanitize($_POST['event_title']);
            $event_description = sanitize($_POST['event_description']);
            $event_date = sanitize($_POST['event_date']);
            $event_time = sanitize($_POST['event_time']);
            $event_type = sanitize($_POST['event_type']);
            $event_location = sanitize($_POST['event_location']);
            
            $stmt = $db->prepare("INSERT INTO calendar_events (title, description, event_date, event_time, event_type, location, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$event_title, $event_description, $event_date, $event_time, $event_type, $event_location, $_SESSION['user_id']]);
            
            // Create notification for all users
            $event_date_formatted = date('M d, Y', strtotime($event_date));
            $notification_message = "New event scheduled: {$event_title} on {$event_date_formatted}";
            if ($event_location) {
                $notification_message .= " at {$event_location}";
            }
            notifyAllUsers($db, "New Event Added", $notification_message, 'info');
            
            $message = "Event added successfully!";
            $message_type = 'success';
            $activeTab = 'events';
        }
        
        if ($tab == 'edit_event') {
            $event_id = (int)$_POST['event_id'];
            $event_title = sanitize($_POST['event_title']);
            $event_description = sanitize($_POST['event_description']);
            $event_date = sanitize($_POST['event_date']);
            $event_time = sanitize($_POST['event_time']);
            $event_type = sanitize($_POST['event_type']);
            $event_location = sanitize($_POST['event_location']);
            
            $stmt = $db->prepare("UPDATE calendar_events SET title = ?, description = ?, event_date = ?, event_time = ?, event_type = ?, location = ? WHERE id = ?");
            $stmt->execute([$event_title, $event_description, $event_date, $event_time, $event_type, $event_location, $event_id]);
            
            $message = "Event updated successfully!";
            $message_type = 'success';
            $activeTab = 'events';
        }
        
        if ($tab == 'delete_event') {
            $event_id = (int)$_POST['event_id'];
            
            $stmt = $db->prepare("DELETE FROM calendar_events WHERE id = ?");
            $stmt->execute([$event_id]);
            
            $message = "Event deleted successfully!";
            $message_type = 'success';
            $activeTab = 'events';
        }

        
        if ($tab == 'add_newsletter') {
            $newsletter_title = sanitize($_POST['newsletter_title']);
            $newsletter_content = $_POST['newsletter_content']; // Keep HTML
            
            // Handle file upload
            $file_path = null;
            if (isset($_FILES['newsletter_file']) && $_FILES['newsletter_file']['error'] == 0) {
                $allowed = ['pdf', 'doc', 'docx'];
                $filename = $_FILES['newsletter_file']['name'];
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                
                if (in_array($ext, $allowed)) {
                    $upload_dir = 'uploads/newsletters/';
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0777, true);
                    }
                    
                    $new_filename = 'newsletter_' . time() . '.' . $ext;
                    $upload_path = $upload_dir . $new_filename;
                    
                    if (move_uploaded_file($_FILES['newsletter_file']['tmp_name'], $upload_path)) {
                        $file_path = $upload_path;
                    }
                }
            }
            
            $stmt = $db->prepare("INSERT INTO newsletters (title, content, file_path, created_by) VALUES (?, ?, ?, ?)");
            $stmt->execute([$newsletter_title, $newsletter_content, $file_path, $_SESSION['user_id']]);
            
            // Create notification for all users
            notifyAllUsers($db, "New Newsletter Published", "A new newsletter '{$newsletter_title}' has been published. Check it out now!", 'info');
            
            $message = "Newsletter added successfully!";
            $message_type = 'success';
            $activeTab = 'newsletters';
        }
        
        if ($tab == 'delete_newsletter') {
            $newsletter_id = (int)$_POST['newsletter_id'];
            
            // Get file path to delete
            $stmt = $db->prepare("SELECT file_path FROM newsletters WHERE id = ?");
            $stmt->execute([$newsletter_id]);
            $newsletter = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($newsletter && $newsletter['file_path'] && file_exists($newsletter['file_path'])) {
                unlink($newsletter['file_path']);
            }
            
            $stmt = $db->prepare("DELETE FROM newsletters WHERE id = ?");
            $stmt->execute([$newsletter_id]);
            
            $message = "Newsletter deleted successfully!";
            $message_type = 'success';
            $activeTab = 'newsletters';
        }
        
    } catch (Exception $e) {
        $message = "Error: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Get all events
try {
    $stmt = $db->query("SELECT e.*, u.full_name as created_by_name FROM calendar_events e LEFT JOIN users u ON e.created_by = u.id ORDER BY e.event_date DESC, e.event_time DESC");
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $events = [];
}

// Get all newsletters
try {
    $stmt = $db->query("SELECT n.*, u.full_name as created_by_name FROM newsletters n LEFT JOIN users u ON n.created_by = u.id ORDER BY n.created_at DESC");
    $newsletters = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $newsletters = [];
}

$page_title = "Calendar & Events";
include 'includes/header.php';
?>


<style>
.calendar-container {
    max-width: 100%;
    margin: 0 auto;
}

.calendar-tabs {
    display: flex;
    gap: 0;
    border-bottom: 2px solid #e0e0e0;
    margin-bottom: 24px;
    background: white;
    border-radius: 8px 8px 0 0;
}

.tab-button {
    flex: 1;
    padding: 20px;
    background: white;
    border: none;
    cursor: pointer;
    font-size: 16px;
    font-weight: 500;
    color: white;
    transition: all 0.2s;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
}

.tab-button:first-child {
    background: #2e7d32;
    border-radius: 8px 0 0 0;
}

.tab-button:last-child {
    background: #2e7d32;
    border-radius: 0 8px 0 0;
}

.tab-button:hover {
    background: #1b5e20;
}

.tab-button.active {
    background: #1b5e20;
}

.tab-content {
    display: none;
}

.tab-content.active {
    display: block;
}

.calendar-grid {
    display: grid;
    grid-template-columns: 2fr 1fr;
    gap: 24px;
    margin-bottom: 24px;
}

.calendar-widget {
    background: white;
    border-radius: 8px;
    padding: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.calendar-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
}

.calendar-nav {
    display: flex;
    gap: 8px;
}

.calendar-nav button {
    padding: 8px;
    border: none;
    background: #f5f5f5;
    border-radius: 4px;
    cursor: pointer;
    display: flex;
    align-items: center;
}

.calendar-nav button:hover {
    background: #e0e0e0;
}

.calendar-table {
    width: 100%;
    border-collapse: collapse;
}

.calendar-table th {
    padding: 12px;
    text-align: center;
    font-weight: 500;
    color: #5f6368;
    font-size: 12px;
    text-transform: uppercase;
}

.calendar-table td {
    padding: 12px;
    text-align: center;
    border: 1px solid #f0f0f0;
    cursor: pointer;
    transition: all 0.2s;
}

.calendar-table td:hover {
    background: #f8f9fa;
}

.calendar-day {
    width: 40px;
    height: 40px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto;
    border-radius: 50%;
}

.calendar-day.today {
    background: #2e7d32;
    color: white;
    font-weight: 500;
}

.calendar-day.has-event {
    background: #e8f5e9;
    color: #2e7d32;
    font-weight: 500;
}

.event-card, .newsletter-card {
    background: white;
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 16px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    transition: all 0.2s;
}

.event-card:hover, .newsletter-card:hover {
    box-shadow: 0 4px 8px rgba(0,0,0,0.15);
    transform: translateY(-2px);
}

.event-header, .newsletter-header {
    display: flex;
    justify-content: space-between;
    align-items: start;
    margin-bottom: 12px;
}

.event-title, .newsletter-title {
    font-size: 18px;
    font-weight: 500;
    color: #202124;
    margin: 0;
}

.event-meta {
    display: flex;
    gap: 16px;
    margin-top: 12px;
    flex-wrap: wrap;
}

.meta-item {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 14px;
    color: #5f6368;
}

.event-actions, .newsletter-actions {
    display: flex;
    gap: 8px;
}

.btn {
    padding: 8px 16px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: all 0.2s;
}

.btn-primary { background: #2e7d32; color: white; }
.btn-primary:hover { background: #1b5e20; }

.btn-info { background: #1976d2; color: white; }
.btn-info:hover { background: #1565c0; }

.btn-warning { background: #f57c00; color: white; }
.btn-warning:hover { background: #e65100; }

.btn-danger { background: #d32f2f; color: white; }
.btn-danger:hover { background: #c62828; }

.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.5);
    z-index: 1000;
    align-items: center;
    justify-content: center;
}

.modal.show {
    display: flex;
}

.modal-content {
    background: white;
    border-radius: 8px;
    padding: 24px;
    max-width: 600px;
    width: 90%;
    max-height: 90vh;
    overflow-y: auto;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    font-weight: 500;
    margin-bottom: 8px;
    color: #202124;
    font-size: 14px;
}

.form-control {
    width: 100%;
    padding: 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    box-sizing: border-box;
}

.form-control:focus {
    outline: none;
    border-color: #2e7d32;
    box-shadow: 0 0 0 2px rgba(46, 125, 50, 0.2);
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
}

.alert {
    padding: 16px;
    border-radius: 4px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 12px;
}

.alert-success {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 4px solid #4caf50;
}

.alert-error {
    background: #ffebee;
    color: #c62828;
    border-left: 4px solid #f44336;
}

.file-icon {
    width: 60px;
    height: 60px;
    background: #e3f2fd;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 16px;
}

.file-icon .material-icons {
    font-size: 32px;
    color: #1976d2;
}

.newsletter-content {
    display: flex;
    align-items: start;
}

@media (max-width: 968px) {
    .calendar-grid {
        grid-template-columns: 1fr;
    }
    
    .form-row {
        grid-template-columns: 1fr;
    }
    
    .calendar-tabs {
        flex-direction: column;
    }
    
    .tab-button:first-child {
        border-radius: 8px 8px 0 0;
    }
    
    .tab-button:last-child {
        border-radius: 0 0 8px 8px;
    }
}
</style>

<style>
/* Compact monochrome calendar */
.calendar-tabs {
    border: 1px solid var(--mono-border);
    border-radius: 10px;
    background: transparent;
    padding: 6px;
    gap: 4px;
    margin-bottom: 16px;
}
.tab-button {
    flex: 1;
    padding: 7px 14px;
    border: 1px solid transparent !important;
    border-radius: 7px;
    background: transparent !important;
    color: var(--mono-text-2) !important;
    font-size: 12px;
    font-weight: 500;
    gap: 6px;
}
.tab-button:first-child, .tab-button:last-child {
    border-radius: 7px;
    background: transparent !important;
}
.tab-button:hover {
    background: var(--mono-hover) !important;
    color: var(--mono-text) !important;
}
.tab-button.active {
    background: var(--mono-solid) !important;
    color: var(--mono-on-solid) !important;
    border-color: var(--mono-border-strong) !important;
}
.tab-button .material-icons { font-size: 16px; }
.calendar-widget {
    padding: 16px;
    border: 1px solid var(--mono-border);
    border-radius: 10px;
    box-shadow: none;
    background: var(--mono-surface);
    color: var(--mono-text);
}
.calendar-header h3, .calendar-widget > h3 {
    font-size: 14px !important;
    font-weight: 600;
}
.calendar-nav button {
    width: 28px;
    height: 28px;
    padding: 0;
    align-items: center;
    justify-content: center;
    background: var(--mono-surface-2);
    border: 1px solid var(--mono-border);
    border-radius: 6px;
    color: var(--mono-text);
}
.calendar-nav button:hover { background: var(--mono-hover); }
.calendar-nav .material-icons { font-size: 18px; }
.calendar-table th {
    padding: 8px;
    font-size: 10.5px;
    font-weight: 600;
    letter-spacing: .5px;
    color: var(--mono-muted);
}
.calendar-table td { padding: 6px; }
.calendar-day { width: 34px; height: 34px; font-size: 12.5px; }
.calendar-day.today {
    background: var(--mono-solid);
    color: var(--mono-on-solid);
    font-weight: 600;
}
.calendar-day.has-event {
    background: var(--mono-surface-2);
    color: var(--mono-text);
    border: 1px dashed var(--mono-border-strong);
}
.event-card, .newsletter-card {
    padding: 14px;
    border-radius: 10px;
    margin-bottom: 10px;
    box-shadow: none;
    background: var(--mono-surface);
    border: 1px solid var(--mono-border);
    color: var(--mono-text);
}
.event-card:hover, .newsletter-card:hover {
    box-shadow: none;
    transform: none;
}
.event-title, .newsletter-title {
    font-size: 13.5px;
    font-weight: 600;
    color: var(--mono-text);
}
.event-meta { gap: 10px; margin-top: 8px; }
.meta-item { font-size: 11.5px; color: var(--mono-muted); }
.meta-item .material-icons { font-size: 14px; }
#upcomingEvents > div {
    padding: 10px 12px !important;
    border-radius: 8px !important;
    margin-bottom: 8px !important;
}
#upcomingEvents p {
    font-size: 12.5px !important;
    color: var(--mono-muted) !important;
    padding: 12px !important;
}
.cal-empty {
    text-align: center;
    padding: 40px 20px;
    background: var(--mono-surface);
    border: 1px solid var(--mono-border);
    border-radius: 10px;
}
.cal-empty .material-icons {
    font-size: 44px;
    color: var(--mono-muted);
}
.cal-empty h3 {
    font-size: 14px;
    font-weight: 600;
    color: var(--mono-text);
    margin: 8px 0 4px;
}
.cal-empty p {
    font-size: 12.5px;
    color: var(--mono-muted);
    margin: 0;
}
.file-icon {
    width: 40px;
    height: 40px;
    margin-right: 10px;
    background: var(--mono-surface-2);
    border: 1px solid var(--mono-border);
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
}
.file-icon .material-icons {
    font-size: 20px;
    color: var(--mono-text);
}
</style>

<div class="calendar-container">
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <span class="material-icons"><?php echo $message_type == 'success' ? 'check_circle' : 'error'; ?></span>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>

    <div class="calendar-tabs">
        <button class="tab-button <?php echo $activeTab == 'events' ? 'active' : ''; ?>" onclick="switchTab('events')">
            <span class="material-icons">event</span>
            <span>Manage Events</span>
        </button>
        <button class="tab-button <?php echo $activeTab == 'newsletters' ? 'active' : ''; ?>" onclick="switchTab('newsletters')">
            <span class="material-icons">article</span>
            <span>Newsletters</span>
        </button>
    </div>

    <!-- Events Tab -->
    <div id="events-tab" class="tab-content <?php echo $activeTab == 'events' ? 'active' : ''; ?>">
        
        <div class="calendar-grid">
            <!-- Calendar Widget -->
            <div class="calendar-widget">
                <div class="calendar-header">
                    <h3 style="margin: 0;" id="currentMonth"></h3>
                    <div class="calendar-nav">
                        <button onclick="previousMonth()">
                            <span class="material-icons">chevron_left</span>
                        </button>
                        <button onclick="nextMonth()">
                            <span class="material-icons">chevron_right</span>
                        </button>
                    </div>
                </div>
                
                <table class="calendar-table" id="calendarTable">
                    <thead>
                        <tr>
                            <th>Sun</th>
                            <th>Mon</th>
                            <th>Tue</th>
                            <th>Wed</th>
                            <th>Thu</th>
                            <th>Fri</th>
                            <th>Sat</th>
                        </tr>
                    </thead>
                    <tbody id="calendarBody">
                    </tbody>
                </table>
            </div>
            
            <!-- Upcoming Events -->
            <div class="calendar-widget">
                <h3 style="margin: 0 0 20px 0;">Upcoming Events</h3>
                <div id="upcomingEvents" style="max-height: 400px; overflow-y: auto;">
                    <?php
                    $today = date('Y-m-d');
                    $upcoming = array_filter($events, fn($e) => $e['event_date'] >= $today);
                    usort($upcoming, fn($a, $b) => strcmp($a['event_date'], $b['event_date']));
                    $upcoming = array_slice($upcoming, 0, 5);
                    
                    if (empty($upcoming)): ?>
                        <p style="color: #5f6368; text-align: center; padding: 20px;">No upcoming events</p>
                    <?php else: ?>
                        <?php foreach ($upcoming as $event): ?>
                        <div style="padding: 12px; border-left: 3px solid #2e7d32; background: #f8f9fa; margin-bottom: 12px; border-radius: 4px;">
                            <div style="font-weight: 500; margin-bottom: 4px;"><?php echo htmlspecialchars($event['title']); ?></div>
                            <div style="font-size: 13px; color: #5f6368;">
                                <span class="material-icons" style="font-size: 14px; vertical-align: middle;">event</span>
                                <?php echo date('M d, Y', strtotime($event['event_date'])); ?>
                                <?php if ($event['event_time']): ?>
                                    at <?php echo date('g:i A', strtotime($event['event_time'])); ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="margin: 0;">All Events</h3>
            <button onclick="openAddEventModal()" class="btn btn-primary">
                <span class="material-icons">add</span>
                Add Event
            </button>
        </div>
        
        <?php if (empty($events)): ?>
        <div class="cal-empty">
            <span class="material-icons">event_busy</span>
            <h3>No Events Yet</h3>
            <p>Start by adding your first event</p>
        </div>
        <?php else: ?>
            <?php foreach ($events as $event): ?>
            <div class="event-card">
                <div class="event-header">
                    <div>
                        <h4 class="event-title"><?php echo htmlspecialchars($event['title']); ?></h4>
                        <div class="event-meta">
                            <div class="meta-item">
                                <span class="material-icons">event</span>
                                <span><?php echo date('M d, Y', strtotime($event['event_date'])); ?></span>
                            </div>
                            <?php if ($event['event_time']): ?>
                            <div class="meta-item">
                                <span class="material-icons">schedule</span>
                                <span><?php echo date('g:i A', strtotime($event['event_time'])); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if ($event['location']): ?>
                            <div class="meta-item">
                                <span class="material-icons">place</span>
                                <span><?php echo htmlspecialchars($event['location']); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if ($event['event_type']): ?>
                            <div class="meta-item">
                                <span class="material-icons">label</span>
                                <span><?php echo htmlspecialchars($event['event_type']); ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php if ($event['description']): ?>
                        <p style="margin: 12px 0 0 0; color: #5f6368; font-size: 14px;"><?php echo htmlspecialchars($event['description']); ?></p>
                        <?php endif; ?>
                        <p style="margin: 8px 0 0 0; font-size: 12px; color: #9aa0a6;">
                            Created by <?php echo htmlspecialchars($event['created_by_name'] ?? 'Unknown'); ?>
                        </p>
                    </div>
                    <div class="event-actions">
                        <button onclick='editEvent(<?php echo json_encode($event); ?>)' class="btn btn-warning">
                            <span class="material-icons">edit</span>
                        </button>
                        <button onclick="deleteEvent(<?php echo $event['id']; ?>, '<?php echo htmlspecialchars($event['title']); ?>')" class="btn btn-danger">
                            <span class="material-icons">delete</span>
                        </button>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>


    <!-- Newsletters Tab -->
    <div id="newsletters-tab" class="tab-content <?php echo $activeTab == 'newsletters' ? 'active' : ''; ?>">
        
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="margin: 0;">Newsletter(s)</h3>
            <button onclick="openAddNewsletterModal()" class="btn btn-primary">
                <span class="material-icons">add</span>
                Add Newsletter
            </button>
        </div>
        
        <?php if (empty($newsletters)): ?>
        <div class="cal-empty">
            <span class="material-icons">article</span>
            <h3>No Newsletters Yet</h3>
            <p>Start by adding your first newsletter</p>
        </div>
        <?php else: ?>
            <?php foreach ($newsletters as $newsletter): ?>
            <div class="newsletter-card">
                <div class="newsletter-content">
                    <div class="file-icon">
                        <span class="material-icons">
                            <?php 
                            if ($newsletter['file_path']) {
                                $ext = pathinfo($newsletter['file_path'], PATHINFO_EXTENSION);
                                echo $ext == 'pdf' ? 'picture_as_pdf' : 'description';
                            } else {
                                echo 'article';
                            }
                            ?>
                        </span>
                    </div>
                    <div style="flex: 1;">
                        <div class="newsletter-header">
                            <div>
                                <h4 class="newsletter-title"><?php echo htmlspecialchars($newsletter['title']); ?></h4>
                                <p style="margin: 4px 0 0 0; font-size: 13px; color: #5f6368;">
                                    Created By: <?php echo htmlspecialchars($newsletter['created_by_name'] ?? 'Unknown'); ?>
                                </p>
                                <p style="margin: 4px 0 0 0; font-size: 13px; color: #5f6368;">
                                    Created On: <?php echo date('M d, Y', strtotime($newsletter['created_at'])); ?>
                                </p>
                            </div>
                            <div class="newsletter-actions">
                                <?php if ($newsletter['file_path']): ?>
                                <a href="<?php echo htmlspecialchars($newsletter['file_path']); ?>" target="_blank" class="btn btn-info">
                                    <span class="material-icons">visibility</span>
                                    View
                                </a>
                                <?php endif; ?>
                                <button onclick="deleteNewsletter(<?php echo $newsletter['id']; ?>, '<?php echo htmlspecialchars($newsletter['title']); ?>')" class="btn btn-danger">
                                    <span class="material-icons">delete</span>
                                    Delete
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>


<!-- Add Event Modal -->
<div id="addEventModal" class="modal">
    <div class="modal-content">
        <h3 style="margin: 0 0 20px 0;">Add New Event</h3>
        
        <form method="POST">
            <input type="hidden" name="tab" value="add_event">
            
            <div class="form-group">
                <label>Event Title *</label>
                <input type="text" name="event_title" class="form-control" required>
            </div>
            
            <div class="form-group">
                <label>Description</label>
                <textarea name="event_description" class="form-control" rows="3"></textarea>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Event Date *</label>
                    <input type="date" name="event_date" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label>Event Time</label>
                    <input type="time" name="event_time" class="form-control">
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Event Type</label>
                    <select name="event_type" class="form-control">
                        <option value="">Select Type</option>
                        <option value="Academic">Academic</option>
                        <option value="Sports">Sports</option>
                        <option value="Cultural">Cultural</option>
                        <option value="Meeting">Meeting</option>
                        <option value="Holiday">Holiday</option>
                        <option value="Exam">Exam</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Location</label>
                    <input type="text" name="event_location" class="form-control" placeholder="e.g., School Hall">
                </div>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px;">
                <button type="button" onclick="closeAddEventModal()" class="btn" style="background: #f5f5f5; color: #202124;">Cancel</button>
                <button type="submit" class="btn btn-primary">Add Event</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Event Modal -->
<div id="editEventModal" class="modal">
    <div class="modal-content">
        <h3 style="margin: 0 0 20px 0;">Edit Event</h3>
        
        <form method="POST">
            <input type="hidden" name="tab" value="edit_event">
            <input type="hidden" name="event_id" id="edit_event_id">
            
            <div class="form-group">
                <label>Event Title *</label>
                <input type="text" name="event_title" id="edit_event_title" class="form-control" required>
            </div>
            
            <div class="form-group">
                <label>Description</label>
                <textarea name="event_description" id="edit_event_description" class="form-control" rows="3"></textarea>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Event Date *</label>
                    <input type="date" name="event_date" id="edit_event_date" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label>Event Time</label>
                    <input type="time" name="event_time" id="edit_event_time" class="form-control">
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Event Type</label>
                    <select name="event_type" id="edit_event_type" class="form-control">
                        <option value="">Select Type</option>
                        <option value="Academic">Academic</option>
                        <option value="Sports">Sports</option>
                        <option value="Cultural">Cultural</option>
                        <option value="Meeting">Meeting</option>
                        <option value="Holiday">Holiday</option>
                        <option value="Exam">Exam</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Location</label>
                    <input type="text" name="event_location" id="edit_event_location" class="form-control">
                </div>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px;">
                <button type="button" onclick="closeEditEventModal()" class="btn" style="background: #f5f5f5; color: #202124;">Cancel</button>
                <button type="submit" class="btn btn-primary">Update Event</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Event Modal -->
<div id="deleteEventModal" class="modal">
    <div class="modal-content" style="max-width: 400px;">
        <h3 style="margin: 0 0 16px 0; color: #d32f2f;">Delete Event</h3>
        <p style="color: #5f6368; margin-bottom: 20px;">Are you sure you want to delete <strong id="delete_event_name"></strong>?</p>
        
        <form method="POST">
            <input type="hidden" name="tab" value="delete_event">
            <input type="hidden" name="event_id" id="delete_event_id">
            
            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" onclick="closeDeleteEventModal()" class="btn" style="background: #f5f5f5; color: #202124;">Cancel</button>
                <button type="submit" class="btn btn-danger">Delete</button>
            </div>
        </form>
    </div>
</div>

<!-- Add Newsletter Modal -->
<div id="addNewsletterModal" class="modal">
    <div class="modal-content">
        <h3 style="margin: 0 0 20px 0;">Add New Newsletter</h3>
        
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="tab" value="add_newsletter">
            
            <div class="form-group">
                <label>Newsletter Title *</label>
                <input type="text" name="newsletter_title" class="form-control" required>
            </div>
            
            <div class="form-group">
                <label>Content</label>
                <textarea name="newsletter_content" class="form-control" rows="5" placeholder="Newsletter content..."></textarea>
            </div>
            
            <div class="form-group">
                <label>Upload File (PDF, DOC, DOCX)</label>
                <input type="file" name="newsletter_file" class="form-control" accept=".pdf,.doc,.docx">
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px;">
                <button type="button" onclick="closeAddNewsletterModal()" class="btn" style="background: #f5f5f5; color: #202124;">Cancel</button>
                <button type="submit" class="btn btn-primary">Add Newsletter</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Newsletter Modal -->
<div id="deleteNewsletterModal" class="modal">
    <div class="modal-content" style="max-width: 400px;">
        <h3 style="margin: 0 0 16px 0; color: #d32f2f;">Delete Newsletter</h3>
        <p style="color: #5f6368; margin-bottom: 20px;">Are you sure you want to delete <strong id="delete_newsletter_name"></strong>?</p>
        
        <form method="POST">
            <input type="hidden" name="tab" value="delete_newsletter">
            <input type="hidden" name="newsletter_id" id="delete_newsletter_id">
            
            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" onclick="closeDeleteNewsletterModal()" class="btn" style="background: #f5f5f5; color: #202124;">Cancel</button>
                <button type="submit" class="btn btn-danger">Delete</button>
            </div>
        </form>
    </div>
</div>

<script>
// Tab switching
function switchTab(tabName) {
    document.querySelectorAll('.tab-button').forEach(btn => btn.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
    
    event.target.closest('.tab-button').classList.add('active');
    document.getElementById(tabName + '-tab').classList.add('active');
}

// Event modals
function openAddEventModal() {
    document.getElementById('addEventModal').classList.add('show');
}

function closeAddEventModal() {
    document.getElementById('addEventModal').classList.remove('show');
}

function editEvent(event) {
    document.getElementById('edit_event_id').value = event.id;
    document.getElementById('edit_event_title').value = event.title;
    document.getElementById('edit_event_description').value = event.description || '';
    document.getElementById('edit_event_date').value = event.event_date;
    document.getElementById('edit_event_time').value = event.event_time || '';
    document.getElementById('edit_event_type').value = event.event_type || '';
    document.getElementById('edit_event_location').value = event.location || '';
    
    document.getElementById('editEventModal').classList.add('show');
}

function closeEditEventModal() {
    document.getElementById('editEventModal').classList.remove('show');
}

function deleteEvent(id, name) {
    document.getElementById('delete_event_id').value = id;
    document.getElementById('delete_event_name').textContent = name;
    document.getElementById('deleteEventModal').classList.add('show');
}

function closeDeleteEventModal() {
    document.getElementById('deleteEventModal').classList.remove('show');
}

// Newsletter modals
function openAddNewsletterModal() {
    document.getElementById('addNewsletterModal').classList.add('show');
}

function closeAddNewsletterModal() {
    document.getElementById('addNewsletterModal').classList.remove('show');
}

function deleteNewsletter(id, name) {
    document.getElementById('delete_newsletter_id').value = id;
    document.getElementById('delete_newsletter_name').textContent = name;
    document.getElementById('deleteNewsletterModal').classList.add('show');
}

function closeDeleteNewsletterModal() {
    document.getElementById('deleteNewsletterModal').classList.remove('show');
}

// Close modals on outside click
window.onclick = function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
    }
}

// Calendar functionality
let currentMonth = new Date().getMonth();
let currentYear = new Date().getFullYear();

const eventsData = <?php echo json_encode($events); ?>;

function renderCalendar() {
    const monthNames = ["January", "February", "March", "April", "May", "June",
        "July", "August", "September", "October", "November", "December"];
    
    document.getElementById('currentMonth').textContent = monthNames[currentMonth] + ' ' + currentYear;
    
    const firstDay = new Date(currentYear, currentMonth, 1).getDay();
    const daysInMonth = new Date(currentYear, currentMonth + 1, 0).getDate();
    
    let html = '';
    let day = 1;
    
    for (let i = 0; i < 6; i++) {
        html += '<tr>';
        for (let j = 0; j < 7; j++) {
            if (i === 0 && j < firstDay) {
                html += '<td></td>';
            } else if (day > daysInMonth) {
                html += '<td></td>';
            } else {
                const dateStr = currentYear + '-' + String(currentMonth + 1).padStart(2, '0') + '-' + String(day).padStart(2, '0');
                const isToday = dateStr === new Date().toISOString().split('T')[0];
                
                // Find events for this date
                const dayEvents = eventsData.filter(e => e.event_date === dateStr);
                const hasEvent = dayEvents.length > 0;
                
                let className = 'calendar-day';
                if (isToday) className += ' today';
                else if (hasEvent) className += ' has-event';
                
                // Create tooltip content
                let tooltip = '';
                if (hasEvent) {
                    tooltip = dayEvents.map(e => {
                        let eventText = e.title;
                        if (e.event_time) {
                            const time = new Date('2000-01-01 ' + e.event_time);
                            eventText += ' at ' + time.toLocaleTimeString('en-US', {hour: 'numeric', minute: '2-digit', hour12: true});
                        }
                        return eventText;
                    }).join('\n');
                }
                
                html += '<td' + (hasEvent ? ' title="' + tooltip.replace(/"/g, '&quot;') + '"' : '') + '><div class="' + className + '">' + day + '</div></td>';
                day++;
            }
        }
        html += '</tr>';
        if (day > daysInMonth) break;
    }
    
    document.getElementById('calendarBody').innerHTML = html;
}

function previousMonth() {
    currentMonth--;
    if (currentMonth < 0) {
        currentMonth = 11;
        currentYear--;
    }
    renderCalendar();
}

function nextMonth() {
    currentMonth++;
    if (currentMonth > 11) {
        currentMonth = 0;
        currentYear++;
    }
    renderCalendar();
}

// Initialize calendar
renderCalendar();
</script>

<?php include 'includes/footer.php'; ?>
