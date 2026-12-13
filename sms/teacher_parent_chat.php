<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('teacher');

$db = (new Database())->connect();

// Get teacher information
$stmt = $db->prepare("SELECT id FROM teachers WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$teacher = $stmt->fetch();

if (!$teacher) {
    die("Teacher record not found");
}

$message = '';
$message_type = '';

// Handle sending message
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'send_message') {
        $parent_id = (int)$_POST['parent_id'];
        $message_text = sanitize($_POST['message']);
        
        if (!empty($message_text) && $parent_id > 0) {
            try {
                $stmt = $db->prepare("
                    INSERT INTO parent_teacher_messages (parent_id, teacher_id, sender_type, message, created_at)
                    VALUES (?, ?, 'teacher', ?, NOW())
                ");
                $result = $stmt->execute([$parent_id, $teacher['id'], $message_text]);
                
                if ($result) {
                    $message = "Message sent successfully!";
                    $message_type = 'success';
                    // Redirect to avoid form resubmission
                    header("Location: teacher_parent_chat.php?parent_id=" . $parent_id . "&sent=1");
                    exit;
                } else {
                    $message = "Failed to send message. Please try again.";
                    $message_type = 'error';
                }
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
        } else {
            $message = "Please enter a message.";
            $message_type = 'error';
        }
    }
}

// Show success message from redirect
if (isset($_GET['sent']) && $_GET['sent'] == '1') {
    $message = "Message sent successfully!";
    $message_type = 'success';
}

// Get parents who have children in teacher's classes
$stmt = $db->prepare("
    SELECT DISTINCT p.id, u.full_name as parent_name, u.email, u.phone,
           GROUP_CONCAT(DISTINCT CONCAT(s.first_name, ' ', s.last_name) SEPARATOR ', ') as children_names,
           (SELECT COUNT(*) FROM parent_teacher_messages 
            WHERE parent_id = p.id AND teacher_id = ? AND sender_type = 'parent' AND is_read = FALSE) as unread_count
    FROM parents p
    JOIN users u ON p.user_id = u.id
    JOIN student_parents sp ON p.id = sp.parent_id
    JOIN students s ON sp.student_id = s.id
    JOIN teacher_subject_assignments tsa ON s.class_id = tsa.class_id
    WHERE tsa.teacher_id = ? AND tsa.is_active = TRUE AND s.status = 'active'
    GROUP BY p.id, u.full_name, u.email, u.phone
    ORDER BY u.full_name
");
$stmt->execute([$teacher['id'], $teacher['id']]);
$parents = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get selected parent
$selected_parent_id = $_GET['parent_id'] ?? ($parents[0]['id'] ?? 0);

// Get messages with selected parent
$messages = [];
if ($selected_parent_id) {
    $stmt = $db->prepare("
        SELECT m.*, 
               CASE WHEN m.sender_type = 'parent' THEN pu.full_name ELSE tu.full_name END as sender_name
        FROM parent_teacher_messages m
        LEFT JOIN parents p ON m.parent_id = p.id
        LEFT JOIN users pu ON p.user_id = pu.id
        LEFT JOIN teachers t ON m.teacher_id = t.id
        LEFT JOIN users tu ON t.user_id = tu.id
        WHERE m.parent_id = ? AND m.teacher_id = ?
        ORDER BY m.created_at ASC
    ");
    $stmt->execute([$selected_parent_id, $teacher['id']]);
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Mark messages as read
    $stmt = $db->prepare("
        UPDATE parent_teacher_messages 
        SET is_read = TRUE 
        WHERE parent_id = ? AND teacher_id = ? AND sender_type = 'parent' AND is_read = FALSE
    ");
    $stmt->execute([$selected_parent_id, $teacher['id']]);
}

$page_title = "Parent Messages";
$show_back_button = true;
$back_url = "teacher_dashboard.php";
include 'includes/teacher_material_header.php';
?>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Roboto', sans-serif;
    background: #f5f5f5;
}

.chat-container {
    display: flex;
    height: calc(100vh - 280px);
    max-width: 100%;
    margin: 0;
    background: white;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 4px 16px rgba(0,0,0,0.1);
}

.parents-sidebar {
    width: 380px;
    border-right: 1px solid #e0e0e0;
    overflow-y: auto;
    background: #fafafa;
    flex-shrink: 0;
    order: 1;
}

.chat-area {
    flex: 1;
    display: flex;
    flex-direction: column;
    background: white;
    order: 2;
}

@media (min-width: 769px) {
    .chat-container {
        height: calc(100vh - 200px);
        margin-left: 0;
        flex-direction: row-reverse;
    }
    
    .parents-sidebar {
        border-right: none;
        border-left: 1px solid #e0e0e0;
        order: 2;
    }
    
    .chat-area {
        order: 1;
    }
    
    /* Hide navigation sidebar on chat page */
    .sidebar {
        display: none !important;
    }
    
    /* Adjust layout for full width without sidebar */
    body .app-bar {
        left: 0 !important;
        width: 100% !important;
    }
    
    body .container {
        margin-left: 0 !important;
        padding-left: 32px !important;
        padding-right: 32px !important;
        max-width: 100% !important;
    }
}

.parents-sidebar {
    width: 380px;
    border-right: 1px solid #e0e0e0;
    overflow-y: auto;
    background: #fafafa;
    flex-shrink: 0;
}

.sidebar-header {
    padding: 24px 20px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    font-weight: 500;
    font-size: 18px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    position: sticky;
    top: 0;
    z-index: 10;
}

.sidebar-header-left {
    display: flex;
    align-items: center;
    gap: 12px;
}

.sidebar-header .material-icons {
    font-size: 28px;
}

.toggle-sidebar-btn {
    display: none;
    background: rgba(255,255,255,0.2);
    border: none;
    color: white;
    padding: 8px;
    border-radius: 50%;
    cursor: pointer;
    width: 36px;
    height: 36px;
    align-items: center;
    justify-content: center;
}

.toggle-sidebar-btn .material-icons {
    font-size: 20px;
}

.search-box {
    padding: 12px 16px;
    background: white;
    border-bottom: 1px solid #e0e0e0;
    position: sticky;
    top: 0;
    z-index: 9;
}

.search-input {
    width: 100%;
    padding: 10px 12px 10px 40px;
    border: 1px solid #e0e0e0;
    border-radius: 20px;
    font-size: 14px;
    background: #f5f5f5;
    transition: all 0.2s;
}

.search-input:focus {
    outline: none;
    border-color: #667eea;
    background: white;
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

.search-wrapper {
    position: relative;
}

.search-wrapper .material-icons {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #9e9e9e;
    font-size: 20px;
}

.parent-item {
    padding: 20px;
    border-bottom: 1px solid #e0e0e0;
    cursor: pointer;
    transition: all 0.2s;
    text-decoration: none;
    display: block;
    color: inherit;
    background: white;
    margin: 8px;
    border-radius: 8px;
    border: 2px solid transparent;
    position: relative;
}

.parent-item:hover {
    background: #f5f5f5;
    transform: translateX(4px);
    border-color: #e0e0e0;
}

.parent-item.active {
    background: linear-gradient(135deg, #e8f5e9 0%, #f1f8e9 100%);
    border-left: 4px solid #4caf50;
    box-shadow: 0 2px 8px rgba(76, 175, 80, 0.2);
}

.parent-avatar {
    display: none;
}

.parent-info {
    flex: 1;
}

.unread-badge {
    position: absolute;
    top: 12px;
    right: 12px;
    background: #f44336;
    color: white;
    border-radius: 12px;
    padding: 2px 8px;
    font-size: 11px;
    font-weight: 600;
    min-width: 20px;
    text-align: center;
    box-shadow: 0 2px 4px rgba(244, 67, 54, 0.4);
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0%, 100% {
        transform: scale(1);
    }
    50% {
        transform: scale(1.1);
    }
}

.parent-name {
    font-weight: 600;
    color: #202124;
    margin-bottom: 6px;
    font-size: 16px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.parent-name .material-icons {
    font-size: 20px;
    color: #667eea;
}

.children-names {
    font-size: 13px;
    color: #5f6368;
    display: flex;
    align-items: center;
    gap: 6px;
    margin-top: 4px;
}

.children-names .material-icons {
    font-size: 16px;
    color: #9e9e9e;
}

.chat-area {
    flex: 1;
    display: flex;
    flex-direction: column;
    background: white;
}

.chat-header {
    padding: 24px;
    border-bottom: 1px solid #e0e0e0;
    background: white;
    box-shadow: 0 2px 4px rgba(0,0,0,0.05);
}

.chat-header .parent-name {
    font-size: 20px;
    font-weight: 600;
    color: #202124;
    margin-bottom: 4px;
}

.chat-header .children-names {
    font-size: 14px;
    color: #5f6368;
}

.messages-container {
    flex: 1;
    overflow-y: auto;
    padding: 24px;
    background: linear-gradient(to bottom, #f5f5f5 0%, #fafafa 100%);
}

.message {
    margin-bottom: 20px;
    display: flex;
    gap: 12px;
    animation: fadeIn 0.3s ease-in;
}

@keyframes fadeIn {
    from {
        opacity: 0;
        transform: translateY(10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.message.sent {
    flex-direction: row-reverse;
}

.message-bubble {
    max-width: 65%;
    padding: 14px 18px;
    border-radius: 16px;
    font-size: 15px;
    line-height: 1.5;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    word-wrap: break-word;
}

.message.received .message-bubble {
    background: white;
    border: 1px solid #e0e0e0;
    border-bottom-left-radius: 4px;
}

.message.sent .message-bubble {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-bottom-right-radius: 4px;
}

.message-time {
    font-size: 11px;
    color: #9e9e9e;
    margin-top: 6px;
    display: flex;
    align-items: center;
    gap: 4px;
}

.message-time .material-icons {
    font-size: 14px;
}

.message.sent .message-time {
    color: rgba(255,255,255,0.7);
    text-align: right;
    justify-content: flex-end;
}

.message-input-area {
    padding: 20px 24px;
    border-top: 1px solid #e0e0e0;
    background: white;
    box-shadow: 0 -2px 8px rgba(0,0,0,0.05);
}

.message-form {
    display: flex;
    gap: 12px;
    align-items: flex-end;
}

.message-input {
    flex: 1;
    padding: 14px 20px;
    border: 2px solid #e0e0e0;
    border-radius: 28px;
    font-size: 15px;
    font-family: inherit;
    resize: none;
    transition: all 0.2s;
    background: #fafafa;
}

.message-input:focus {
    outline: none;
    border-color: #667eea;
    background: white;
    box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
}

.send-btn {
    width: 56px;
    height: 56px;
    border-radius: 50%;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border: none;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s;
    box-shadow: 0 4px 12px rgba(102, 126, 234, 0.3);
}

.send-btn:hover {
    transform: scale(1.05);
    box-shadow: 0 6px 16px rgba(102, 126, 234, 0.4);
}

.send-btn:active {
    transform: scale(0.95);
}

.empty-state {
    text-align: center;
    padding: 80px 20px;
    color: #9e9e9e;
}

.empty-state .material-icons {
    font-size: 80px;
    color: #e0e0e0;
    margin-bottom: 20px;
}

.empty-state h3 {
    font-size: 22px;
    color: #5f6368;
    margin-bottom: 8px;
    font-weight: 500;
}

.empty-state p {
    font-size: 15px;
    color: #9e9e9e;
}

/* Scrollbar styling */
.parents-sidebar::-webkit-scrollbar,
.messages-container::-webkit-scrollbar {
    width: 8px;
}

.parents-sidebar::-webkit-scrollbar-track,
.messages-container::-webkit-scrollbar-track {
    background: #f5f5f5;
}

.parents-sidebar::-webkit-scrollbar-thumb,
.messages-container::-webkit-scrollbar-thumb {
    background: #bdbdbd;
    border-radius: 4px;
}

.parents-sidebar::-webkit-scrollbar-thumb:hover,
.messages-container::-webkit-scrollbar-thumb:hover {
    background: #9e9e9e;
}

@media (max-width: 768px) {
    body {
        padding-bottom: 0 !important;
    }
    
    .chat-container {
        height: calc(100vh - 60px);
        flex-direction: column;
        border-radius: 0;
        position: fixed;
        top: 60px;
        left: 0;
        right: 0;
        bottom: 0;
    }
    
    /* WhatsApp-style: Show only contacts list initially */
    .parents-sidebar {
        width: 100%;
        height: 100%;
        max-height: none;
        border-right: none;
        border-bottom: none;
        overflow-y: auto;
        display: block !important;
        flex-shrink: 0;
    }
    
    /* Hide chat area on mobile when no parent selected or show full screen when selected */
    .chat-area {
        display: none;
        position: fixed;
        top: 60px;
        left: 0;
        right: 0;
        bottom: 0;
        background: white;
        z-index: 1000;
        flex-direction: column;
    }
    
    /* Show chat area when parent is selected */
    .chat-area.active {
        display: flex !important;
    }
    
    /* Hide sidebar when chat is active */
    .parents-sidebar.chat-active {
        display: none !important;
    }
    
    .parents-sidebar.collapsed {
        max-height: 50px;
        overflow: hidden;
    }
    
    .parents-sidebar.collapsed #parentsList,
    .parents-sidebar.collapsed .search-box {
        display: none;
    }
    
    .toggle-sidebar-btn {
        display: none !important;
    }
    
    .sidebar-header {
        padding: 12px 16px;
        font-size: 16px;
        position: sticky;
        top: 0;
        z-index: 10;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    }
    
    .sidebar-header-left {
        gap: 8px;
    }
    
    .sidebar-header .material-icons {
        font-size: 22px;
    }
    
    .search-box {
        padding: 12px;
        background: white;
        position: sticky;
        top: 60px;
        z-index: 9;
    }
    
    .search-input {
        font-size: 14px;
        padding: 10px 12px 10px 40px;
    }
    
    .parent-item {
        margin: 0;
        padding: 14px 16px;
        display: flex !important;
        border-radius: 0;
        border-bottom: 1px solid #f0f0f0;
        align-items: center;
        gap: 12px;
    }
    
    .parent-item:active {
        background: #f5f5f5;
    }
    
    .parent-avatar {
        width: 50px;
        height: 50px;
        border-radius: 50%;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-weight: 600;
        font-size: 18px;
        flex-shrink: 0;
    }
    
    .parent-info {
        flex: 1;
        min-width: 0;
    }
    
    .parent-name {
        font-size: 15px;
        font-weight: 500;
        margin-bottom: 2px;
    }
    
    .parent-name .material-icons {
        display: none;
    }
    
    .children-names {
        font-size: 12px;
        color: #8e8e93;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    
    .children-names .material-icons {
        font-size: 14px;
        vertical-align: middle;
    }
    
    .unread-badge {
        position: static;
        margin-left: auto;
        font-size: 11px;
        padding: 3px 7px;
        min-width: 22px;
    }
    
    /* Chat header with back button */
    .chat-header {
        padding: 10px 12px;
        flex-shrink: 0;
        display: flex;
        align-items: center;
        gap: 12px;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
    }
    
    .back-to-contacts {
        background: rgba(255,255,255,0.2);
        border: none;
        color: white;
        padding: 8px;
        border-radius: 50%;
        width: 36px;
        height: 36px;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
    }
    
    .back-to-contacts .material-icons {
        font-size: 22px;
    }
    
    .chat-header > div:first-of-type {
        display: flex;
        align-items: center;
        gap: 12px;
        flex: 1;
    }
    
    .chat-header .parent-name {
        font-size: 16px;
        color: white;
        margin: 0;
    }
    
    .chat-header .children-names {
        font-size: 12px;
        color: rgba(255,255,255,0.9);
    }
    
    .message-bubble {
        max-width: 75%;
        font-size: 14px;
        padding: 8px 12px;
        border-radius: 8px;
        word-wrap: break-word;
        word-break: break-word;
        overflow-wrap: break-word;
        hyphens: auto;
    }
    
    .message.received .message-bubble {
        background: white;
        border: 1px solid #e5e5ea;
        border-radius: 18px;
        border-bottom-left-radius: 4px;
    }
    
    .message.sent .message-bubble {
        background: #667eea;
        color: white;
        border-radius: 18px;
        border-bottom-right-radius: 4px;
    }
    
    .message-time {
        font-size: 11px;
        margin-top: 4px;
    }
    
    .messages-container {
        padding: 12px;
        padding-bottom: 90px;
        flex: 1;
        overflow-y: auto;
        -webkit-overflow-scrolling: touch;
        background: #f0f0f5;
    }
    
    .message-input-area {
        padding: 8px 10px;
        flex-shrink: 0;
        background: #f8f8f8;
        border-top: 1px solid #e5e5ea;
        position: fixed;
        bottom: 60px;
        left: 0;
        right: 0;
        z-index: 10000;
    }
    
    .message-form {
        display: flex;
        gap: 8px;
        align-items: flex-end;
    }
    
    .message-input {
        font-size: 15px;
        padding: 10px 16px;
        border-radius: 20px;
        border: 1px solid #e5e5ea;
        background: white;
        max-height: 100px;
    }
    
    .send-btn {
        width: 42px;
        height: 42px;
        flex-shrink: 0;
        background: #667eea;
        border-radius: 50%;
    }
    
    .send-btn .material-icons {
        font-size: 22px;
    }
    
    .empty-state {
        padding: 60px 20px;
    }
    
    .empty-state .material-icons {
        font-size: 64px;
    }
    
    .empty-state h3 {
        font-size: 18px;
    }
    
    .empty-state p {
        font-size: 14px;
    }
}
</style>

<?php if ($message): ?>
<div style="padding: 12px 16px; background: <?php echo $message_type === 'success' ? '#c8e6c9' : '#ffcdd2'; ?>; color: <?php echo $message_type === 'success' ? '#2e7d32' : '#c62828'; ?>; border-radius: 4px; margin-bottom: 16px;">
    <?php echo htmlspecialchars($message); ?>
</div>
<?php endif; ?>

<div class="chat-container">
        <!-- Parents Sidebar -->
        <div class="parents-sidebar" id="parentsSidebar">
            <div class="sidebar-header">
                <div class="sidebar-header-left">
                    <span class="material-icons">family_restroom</span>
                    <span>Parents</span>
                </div>
                <button class="toggle-sidebar-btn" onclick="toggleSidebar()">
                    <span class="material-icons" id="toggleIcon">expand_less</span>
                </button>
            </div>
            
            <!-- Search Box -->
            <div class="search-box">
                <div class="search-wrapper">
                    <span class="material-icons">search</span>
                    <input type="text" id="searchInput" class="search-input" placeholder="Search parents or students...">
                </div>
            </div>
            
            <div id="parentsList">
            <?php if (empty($parents)): ?>
            <div style="padding: 20px; text-align: center; color: #5f6368;">
                <p>No parents found</p>
            </div>
            <?php else: ?>
                <?php foreach ($parents as $parent_item): ?>
                <a href="?parent_id=<?php echo $parent_item['id']; ?>" 
                   class="parent-item <?php echo $parent_item['id'] == $selected_parent_id ? 'active' : ''; ?>"
                   data-parent-name="<?php echo strtolower(htmlspecialchars($parent_item['parent_name'])); ?>"
                   data-children-names="<?php echo strtolower(htmlspecialchars($parent_item['children_names'])); ?>"
                   data-parent-id="<?php echo $parent_item['id']; ?>"
                   onclick="return handleParentClick(event, <?php echo $parent_item['id']; ?>)">
                    <div class="parent-avatar">
                        <?php 
                        $names = explode(' ', $parent_item['parent_name']);
                        echo strtoupper(substr($names[0], 0, 1) . (isset($names[1]) ? substr($names[1], 0, 1) : ''));
                        ?>
                    </div>
                    <div class="parent-info">
                        <div class="parent-name">
                            <span class="material-icons">account_circle</span>
                            <?php echo htmlspecialchars($parent_item['parent_name']); ?>
                        </div>
                        <div class="children-names">
                            <span class="material-icons">child_care</span>
                            <?php echo htmlspecialchars($parent_item['children_names']); ?>
                        </div>
                    </div>
                    <?php if ($parent_item['unread_count'] > 0 && $parent_item['id'] != $selected_parent_id): ?>
                    <span class="unread-badge" data-parent-id="<?php echo $parent_item['id']; ?>">
                        <?php echo $parent_item['unread_count']; ?>
                    </span>
                    <?php endif; ?>
                </a>
                <?php endforeach; ?>
            <?php endif; ?>
            </div>
        </div>
        
        <!-- Chat Area -->
        <div class="chat-area <?php echo $selected_parent_id ? 'active' : ''; ?>" id="chatArea">
            <?php if ($selected_parent_id): 
                $current_parent = array_filter($parents, fn($p) => $p['id'] == $selected_parent_id);
                $current_parent = reset($current_parent);
            ?>
            <div class="chat-header">
                <button class="back-to-contacts" onclick="goBackToContacts()">
                    <span class="material-icons">arrow_back</span>
                </button>
                <div style="display: flex; align-items: center; gap: 12px; flex: 1;">
                    <div style="width: 40px; height: 40px; border-radius: 50%; background: white; display: flex; align-items: center; justify-content: center; color: #667eea; font-size: 16px; font-weight: 600;">
                        <?php 
                        $names = explode(' ', $current_parent['parent_name'] ?? 'P');
                        echo strtoupper(substr($names[0], 0, 1) . (isset($names[1]) ? substr($names[1], 0, 1) : ''));
                        ?>
                    </div>
                    <div>
                        <div class="parent-name">
                            <?php echo htmlspecialchars($current_parent['parent_name'] ?? 'Parent'); ?>
                        </div>
                        <div class="children-names">
                            <?php echo htmlspecialchars($current_parent['children_names'] ?? ''); ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="messages-container" id="messagesContainer">
                <?php if (empty($messages)): ?>
                <div class="empty-state">
                    <span class="material-icons" style="font-size: 64px; color: #dadce0;">chat_bubble_outline</span>
                    <h3>No messages yet</h3>
                    <p>No conversation with this parent</p>
                </div>
                <?php else: ?>
                    <?php foreach ($messages as $msg): ?>
                    <div class="message <?php echo $msg['sender_type'] === 'teacher' ? 'sent' : 'received'; ?>">
                        <div>
                            <div class="message-bubble">
                                <?php echo nl2br(htmlspecialchars($msg['message'])); ?>
                            </div>
                            <div class="message-time">
                                <?php echo date('M j, g:i A', strtotime($msg['created_at'])); ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
            <div class="message-input-area">
                <form method="POST" class="message-form" id="messageForm">
                    <input type="hidden" name="action" value="send_message">
                    <input type="hidden" name="parent_id" value="<?php echo $selected_parent_id; ?>">
                    <textarea name="message" id="messageInput" class="message-input" rows="1" 
                              placeholder="Type your message..." required></textarea>
                    <button type="submit" class="send-btn">
                        <span class="material-icons">send</span>
                    </button>
                </form>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <span class="material-icons" style="font-size: 64px; color: #dadce0;">chat</span>
                <h3>Select a parent</h3>
                <p>Choose a parent from the sidebar to start chatting</p>
            </div>
            <?php endif; ?>
        </div>
</div>

<script>
// WhatsApp-style navigation for mobile
function handleParentClick(event, parentId) {
    if (window.innerWidth <= 768) {
        event.preventDefault();
        
        // Hide sidebar and show chat
        document.querySelector('.parents-sidebar').classList.add('chat-active');
        document.getElementById('chatArea').classList.add('active');
        
        // Load the chat for this parent
        window.location.href = '?parent_id=' + parentId;
        return false;
    }
    return true;
}

function goBackToContacts() {
    if (window.innerWidth <= 768) {
        // Show sidebar and hide chat
        document.querySelector('.parents-sidebar').classList.remove('chat-active');
        document.getElementById('chatArea').classList.remove('active');
        
        // Update URL to remove parent_id
        window.history.pushState({}, '', 'teacher_parent_chat.php');
    }
}

// On page load, check if we should show chat on mobile
window.addEventListener('DOMContentLoaded', function() {
    if (window.innerWidth <= 768) {
        const urlParams = new URLSearchParams(window.location.search);
        const parentId = urlParams.get('parent_id');
        
        if (parentId) {
            document.querySelector('.parents-sidebar')?.classList.add('chat-active');
            document.getElementById('chatArea')?.classList.add('active');
        }
    }
});

// Toggle sidebar on mobile
function toggleSidebar() {
    const sidebar = document.getElementById('parentsSidebar');
    const icon = document.getElementById('toggleIcon');
    
    if (sidebar.classList.contains('collapsed')) {
        sidebar.classList.remove('collapsed');
        icon.textContent = 'expand_less';
    } else {
        sidebar.classList.add('collapsed');
        icon.textContent = 'expand_more';
    }
}

// Search functionality
document.getElementById('searchInput')?.addEventListener('input', function(e) {
    const searchTerm = e.target.value.toLowerCase();
    const parentItems = document.querySelectorAll('.parent-item');
    
    parentItems.forEach(item => {
        const parentName = item.getAttribute('data-parent-name') || '';
        const childrenNames = item.getAttribute('data-children-names') || '';
        
        if (parentName.includes(searchTerm) || childrenNames.includes(searchTerm)) {
            item.style.display = 'block';
        } else {
            item.style.display = 'none';
        }
    });
});

// Auto-scroll to bottom of messages
function scrollToBottom() {
    const container = document.getElementById('messagesContainer');
    if (container) {
        container.scrollTop = container.scrollHeight;
    }
}

scrollToBottom();

// Auto-resize textarea
const messageInput = document.querySelector('.message-input');
messageInput?.addEventListener('input', function() {
    this.style.height = 'auto';
    this.style.height = Math.min(this.scrollHeight, 120) + 'px';
});

// Live message refresh
let lastMessageCount = <?php echo count($messages); ?>;
const parentId = <?php echo $selected_parent_id; ?>;
const teacherId = <?php echo $teacher['id']; ?>;
let isRefreshing = false;

function formatMessageTime(dateString) {
    const date = new Date(dateString);
    const options = { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', hour12: true };
    return date.toLocaleString('en-US', options);
}

// Update unread counts for all parents
async function updateUnreadCounts() {
    try {
        const response = await fetch('api_get_unread_counts.php?type=teacher');
        const data = await response.json();
        
        if (data.success) {
            // Update badges for each parent
            data.unread_counts.forEach(item => {
                const parentItem = document.querySelector(`.parent-item[data-parent-id="${item.parent_id}"]`);
                if (!parentItem) return;
                
                // Remove existing badge
                const existingBadge = parentItem.querySelector('.unread-badge');
                if (existingBadge) {
                    existingBadge.remove();
                }
                
                // Add new badge if there are unread messages and not currently selected
                if (item.unread_count > 0 && item.parent_id != parentId) {
                    const badge = document.createElement('span');
                    badge.className = 'unread-badge';
                    badge.setAttribute('data-parent-id', item.parent_id);
                    badge.textContent = item.unread_count;
                    parentItem.appendChild(badge);
                }
            });
        }
    } catch (error) {
        console.error('Error updating unread counts:', error);
    }
}

async function refreshMessages() {
    if (!parentId || isRefreshing) return;
    
    isRefreshing = true;
    
    try {
        const response = await fetch('api_get_messages.php?parent_id=' + parentId + '&type=teacher');
        const data = await response.json();
        
        if (data.success && data.messages.length !== lastMessageCount) {
            lastMessageCount = data.messages.length;
            
            // Update messages container
            const container = document.getElementById('messagesContainer');
            if (container) {
                const wasAtBottom = container.scrollHeight - container.scrollTop <= container.clientHeight + 100;
                
                // Clear and rebuild messages
                container.innerHTML = '';
                
                if (data.messages.length === 0) {
                    container.innerHTML = `
                        <div class="empty-state">
                            <span class="material-icons" style="font-size: 64px; color: #dadce0;">chat_bubble_outline</span>
                            <h3>No messages yet</h3>
                            <p>No conversation with this parent</p>
                        </div>
                    `;
                } else {
                    data.messages.forEach(msg => {
                        const messageDiv = document.createElement('div');
                        messageDiv.className = 'message ' + (msg.sender_type === 'teacher' ? 'sent' : 'received');
                        messageDiv.innerHTML = `
                            <div>
                                <div class="message-bubble">
                                    ${msg.message.replace(/\n/g, '<br>')}
                                </div>
                                <div class="message-time">
                                    ${formatMessageTime(msg.created_at)}
                                </div>
                            </div>
                        `;
                        container.appendChild(messageDiv);
                    });
                }
                
                // Scroll to bottom if user was already at bottom
                if (wasAtBottom) {
                    scrollToBottom();
                }
            }
        }
        
        // Update unread counts for other parents
        await updateUnreadCounts();
    } catch (error) {
        console.error('Error refreshing messages:', error);
    } finally {
        isRefreshing = false;
    }
}

// Check for new messages every 3 seconds
setInterval(refreshMessages, 3000);
// Initial unread count update
updateUnreadCounts();

// Handle form submission via AJAX
document.getElementById('messageForm')?.addEventListener('submit', async function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    const messageText = formData.get('message');
    
    if (!messageText.trim()) return;
    
    try {
        const response = await fetch('teacher_parent_chat.php', {
            method: 'POST',
            body: formData
        });
        
        // Clear input
        document.getElementById('messageInput').value = '';
        document.getElementById('messageInput').style.height = 'auto';
        
        // Refresh messages immediately
        setTimeout(refreshMessages, 300);
    } catch (error) {
        console.error('Error sending message:', error);
        alert('Failed to send message. Please try again.');
    }
});
</script>

<?php include 'includes/teacher_bottom_nav.php'; ?>

</body>
</html>
