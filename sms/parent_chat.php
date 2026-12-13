<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('parent');

$db = (new Database())->connect();

// Get parent information
$stmt = $db->prepare("SELECT id FROM parents WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$parent = $stmt->fetch();

if (!$parent) {
    die("Parent record not found");
}

$message = '';
$message_type = '';

// Handle sending message
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'send_message') {
        $teacher_id = (int)$_POST['teacher_id'];
        $message_text = sanitize($_POST['message']);
        
        if (!empty($message_text) && $teacher_id > 0) {
            try {
                $stmt = $db->prepare("
                    INSERT INTO parent_teacher_messages (parent_id, teacher_id, sender_type, message, created_at)
                    VALUES (?, ?, 'parent', ?, NOW())
                ");
                $result = $stmt->execute([$parent['id'], $teacher_id, $message_text]);
                
                if ($result) {
                    $message = "Message sent successfully!";
                    $message_type = 'success';
                    // Redirect to avoid form resubmission
                    header("Location: parent_chat.php?teacher_id=" . $teacher_id . "&sent=1");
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

// Get children's teachers
$stmt = $db->prepare("
    SELECT DISTINCT t.id, t.teacher_id, u.full_name as teacher_name, s.subject_name
    FROM students st
    JOIN student_parents sp ON st.id = sp.student_id
    JOIN teacher_subject_assignments tsa ON st.class_id = tsa.class_id
    JOIN teachers t ON tsa.teacher_id = t.id
    JOIN users u ON t.user_id = u.id
    JOIN subjects s ON tsa.subject_id = s.id
    WHERE sp.parent_id = ? AND tsa.is_active = TRUE
    ORDER BY u.full_name, s.subject_name
");
$stmt->execute([$parent['id']]);
$teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get selected teacher
$selected_teacher_id = $_GET['teacher_id'] ?? ($teachers[0]['id'] ?? 0);

// Get messages with selected teacher
$messages = [];
if ($selected_teacher_id) {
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
    $stmt->execute([$parent['id'], $selected_teacher_id]);
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$page_title = "Chat with Teachers";
$show_back_button = true;
$back_url = "parent_dashboard.php";
include 'includes/parent_material_header.php';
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

@media (min-width: 769px) {
    .chat-container {
        height: calc(100vh - 200px);
        margin-left: 0;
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

.teachers-sidebar {
    width: 380px;
    border-right: 1px solid #e0e0e0;
    overflow-y: auto;
    background: #fafafa;
    flex-shrink: 0;
}

.sidebar-header {
    padding: 24px 20px;
    background: linear-gradient(135deg, #9c27b0 0%, #7b1fa2 100%);
    color: white;
    font-weight: 500;
    font-size: 18px;
    display: flex;
    align-items: center;
    gap: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}

.sidebar-header .material-icons {
    font-size: 28px;
}

.teacher-item {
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
}

.teacher-item:hover {
    background: #f5f5f5;
    transform: translateX(4px);
    border-color: #e0e0e0;
}

.teacher-item.active {
    background: linear-gradient(135deg, #f3e5f5 0%, #e1bee7 100%);
    border-left: 4px solid #9c27b0;
    box-shadow: 0 2px 8px rgba(156, 39, 176, 0.2);
}

.teacher-name {
    font-weight: 600;
    color: #202124;
    margin-bottom: 6px;
    font-size: 16px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.teacher-name .material-icons {
    font-size: 20px;
    color: #9c27b0;
}

.teacher-subject {
    font-size: 13px;
    color: #5f6368;
    display: flex;
    align-items: center;
    gap: 6px;
    margin-top: 4px;
}

.teacher-subject .material-icons {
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

.chat-header .teacher-name {
    font-size: 20px;
    font-weight: 600;
    color: #202124;
    margin-bottom: 4px;
}

.chat-header .teacher-subject {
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
    background: linear-gradient(135deg, #9c27b0 0%, #7b1fa2 100%);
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
    border-color: #9c27b0;
    background: white;
    box-shadow: 0 0 0 4px rgba(156, 39, 176, 0.1);
}

.send-btn {
    width: 56px;
    height: 56px;
    border-radius: 50%;
    background: linear-gradient(135deg, #9c27b0 0%, #7b1fa2 100%);
    color: white;
    border: none;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s;
    box-shadow: 0 4px 12px rgba(156, 39, 176, 0.3);
}

.send-btn:hover {
    transform: scale(1.05);
    box-shadow: 0 6px 16px rgba(156, 39, 176, 0.4);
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
.teachers-sidebar::-webkit-scrollbar,
.messages-container::-webkit-scrollbar {
    width: 8px;
}

.teachers-sidebar::-webkit-scrollbar-track,
.messages-container::-webkit-scrollbar-track {
    background: #f5f5f5;
}

.teachers-sidebar::-webkit-scrollbar-thumb,
.messages-container::-webkit-scrollbar-thumb {
    background: #bdbdbd;
    border-radius: 4px;
}

.teachers-sidebar::-webkit-scrollbar-thumb:hover,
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
    
    .teachers-sidebar {
        width: 100%;
        max-height: 25vh;
        border-right: none;
        border-bottom: 2px solid #e0e0e0;
        overflow-y: auto;
        flex-shrink: 0;
    }
    
    .teacher-item {
        margin: 4px 8px;
        padding: 12px;
    }
    
    .chat-area {
        flex: 1;
        display: flex;
        flex-direction: column;
        min-height: 0;
        overflow: hidden;
    }
    
    .chat-header {
        padding: 10px 12px;
        flex-shrink: 0;
    }
    
    .message-bubble {
        max-width: 80%;
        font-size: 13px;
        padding: 8px 12px;
    }
    
    .message-time {
        font-size: 10px;
    }
    
    .messages-container {
        padding: 12px;
        padding-bottom: 90px;
        flex: 1;
        overflow-y: auto;
        -webkit-overflow-scrolling: touch;
    }
    
    .message-input-area {
        padding: 10px 12px;
        flex-shrink: 0;
        background: white;
        border-top: 2px solid #e0e0e0;
        position: fixed;
        bottom: 60px;
        left: 0;
        right: 0;
        z-index: 10000;
        box-shadow: 0 -2px 8px rgba(0,0,0,0.1);
    }
    
    .message-input {
        font-size: 13px;
        padding: 8px 14px;
    }
    
    .send-btn {
        width: 40px;
        height: 40px;
    }
    
    .send-btn .material-icons {
        font-size: 20px;
    }
}
</style>

<?php if ($message): ?>
<div style="padding: 12px 16px; background: <?php echo $message_type === 'success' ? '#c8e6c9' : '#ffcdd2'; ?>; color: <?php echo $message_type === 'success' ? '#2e7d32' : '#c62828'; ?>; border-radius: 4px; margin-bottom: 16px;">
    <?php echo htmlspecialchars($message); ?>
</div>
<?php endif; ?>

<div class="chat-container">
        <!-- Teachers Sidebar -->
        <div class="teachers-sidebar">
            <div class="sidebar-header">
                <span class="material-icons" style="vertical-align: middle; margin-right: 8px;">school</span>
                Teachers
            </div>
            <?php if (empty($teachers)): ?>
            <div style="padding: 20px; text-align: center; color: #5f6368;">
                <p>No teachers found</p>
            </div>
            <?php else: ?>
                <?php foreach ($teachers as $teacher): ?>
                <a href="?teacher_id=<?php echo $teacher['id']; ?>" 
                   class="teacher-item <?php echo $teacher['id'] == $selected_teacher_id ? 'active' : ''; ?>">
                    <div class="teacher-name">
                        <span class="material-icons">person</span>
                        <?php echo htmlspecialchars($teacher['teacher_name']); ?>
                    </div>
                    <div class="teacher-subject">
                        <span class="material-icons">book</span>
                        <?php echo htmlspecialchars($teacher['subject_name']); ?>
                    </div>
                </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        
        <!-- Chat Area -->
        <div class="chat-area">
            <?php if ($selected_teacher_id): 
                $current_teacher = array_filter($teachers, fn($t) => $t['id'] == $selected_teacher_id);
                $current_teacher = reset($current_teacher);
            ?>
            <div class="chat-header">
                <div style="display: flex; align-items: center; gap: 16px;">
                    <div style="width: 56px; height: 56px; border-radius: 50%; background: linear-gradient(135deg, #9c27b0 0%, #7b1fa2 100%); display: flex; align-items: center; justify-content: center; color: white; font-size: 24px; font-weight: 600; box-shadow: 0 4px 12px rgba(156, 39, 176, 0.3);">
                        <?php 
                        $names = explode(' ', $current_teacher['teacher_name'] ?? 'T');
                        echo strtoupper(substr($names[0], 0, 1) . (isset($names[1]) ? substr($names[1], 0, 1) : ''));
                        ?>
                    </div>
                    <div>
                        <div class="teacher-name" style="font-size: 20px; margin-bottom: 4px;">
                            <?php echo htmlspecialchars($current_teacher['teacher_name'] ?? 'Teacher'); ?>
                        </div>
                        <div class="teacher-subject" style="display: flex; align-items: center; gap: 6px;">
                            <span class="material-icons" style="font-size: 16px;">book</span>
                            <?php echo htmlspecialchars($current_teacher['subject_name'] ?? ''); ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="messages-container" id="messagesContainer">
                <?php if (empty($messages)): ?>
                <div class="empty-state">
                    <span class="material-icons" style="font-size: 64px; color: #dadce0;">chat_bubble_outline</span>
                    <h3>No messages yet</h3>
                    <p>Start a conversation with your child's teacher</p>
                </div>
                <?php else: ?>
                    <?php foreach ($messages as $msg): ?>
                    <div class="message <?php echo $msg['sender_type'] === 'parent' ? 'sent' : 'received'; ?>">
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
                    <input type="hidden" name="teacher_id" value="<?php echo $selected_teacher_id; ?>">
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
                <h3>Select a teacher</h3>
                <p>Choose a teacher from the sidebar to start chatting</p>
            </div>
            <?php endif; ?>
        </div>
</div>

<script>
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
const teacherId = <?php echo $selected_teacher_id; ?>;
let isRefreshing = false;

function formatMessageTime(dateString) {
    const date = new Date(dateString);
    const options = { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', hour12: true };
    return date.toLocaleString('en-US', options);
}

async function refreshMessages() {
    if (!teacherId || isRefreshing) return;
    
    isRefreshing = true;
    
    try {
        const response = await fetch('api_get_messages.php?teacher_id=' + teacherId + '&type=parent');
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
                            <p>Start a conversation with your child's teacher</p>
                        </div>
                    `;
                } else {
                    data.messages.forEach(msg => {
                        const messageDiv = document.createElement('div');
                        messageDiv.className = 'message ' + (msg.sender_type === 'parent' ? 'sent' : 'received');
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
    } catch (error) {
        console.error('Error refreshing messages:', error);
    } finally {
        isRefreshing = false;
    }
}

// Check for new messages every 3 seconds
setInterval(refreshMessages, 3000);

// Handle form submission via AJAX
document.getElementById('messageForm')?.addEventListener('submit', async function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    const messageText = formData.get('message');
    
    if (!messageText.trim()) return;
    
    try {
        const response = await fetch('parent_chat.php', {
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

<?php include 'includes/parent_bottom_nav.php'; ?>

</body>
</html>
