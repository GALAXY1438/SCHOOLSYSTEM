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

$page_title = "Live Chat";
$page_subtitle = "Chat with your students in real-time";

include 'includes/teacher_material_header.php';
?>
    <style>
        .chat-container {
            padding: 0;
            max-width: 100%;
            margin: 0;
            height: calc(100vh - 170px);
            display: flex;
            flex-direction: column;
        }
        
        /* Gradient Header Section */
        .page-header-section {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 32px 24px;
            margin: -32px -32px 0 -32px;
            border-radius: 0;
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.2);
        }
        
        .page-header {
            max-width: 1400px;
            margin: 0 auto;
        }
        
        .page-header h2 {
            margin: 0;
            color: white;
            font-size: 28px;
            font-weight: 600;
        }
        
        .page-header p {
            color: rgba(255, 255, 255, 0.9);
            margin: 8px 0 0 0;
            font-size: 15px;
        }
        
        .chat-layout {
            display: flex;
            flex: 1;
            max-width: 1400px;
            margin: 0 auto;
            width: 100%;
            gap: 0;
            overflow: hidden;
        }
        
        /* Students List Sidebar */
        .students-sidebar {
            width: 320px;
            background: white;
            border-right: 1px solid #e0e0e0;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }
        
        .sidebar-header {
            padding: 20px;
            border-bottom: 1px solid #e0e0e0;
            background: #f8f9fa;
        }
        
        .sidebar-header h3 {
            margin: 0 0 12px 0;
            font-size: 16px;
            font-weight: 600;
            color: #202124;
        }
        
        .search-box {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            font-size: 14px;
        }
        
        .search-box:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        
        .students-list {
            flex: 1;
            overflow-y: auto;
        }
        
        .student-item {
            padding: 16px 20px;
            border-bottom: 1px solid #f0f0f0;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .student-item:hover {
            background: #f8f9fa;
        }
        
        .student-item.active {
            background: #e8eaf6;
            border-left: 4px solid #667eea;
        }
        
        .student-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 16px;
            flex-shrink: 0;
        }
        
        .student-info {
            flex: 1;
            min-width: 0;
        }
        
        .student-name {
            font-weight: 500;
            color: #202124;
            font-size: 14px;
            margin-bottom: 2px;
        }
        
        .student-class {
            font-size: 12px;
            color: #5f6368;
        }
        
        .unread-badge {
            background: #667eea;
            color: white;
            border-radius: 12px;
            padding: 2px 8px;
            font-size: 11px;
            font-weight: 600;
        }
        
        /* Chat Area */
        .chat-area {
            flex: 1;
            display: flex;
            flex-direction: column;
            background: white;
            overflow: hidden;
        }
        
        .chat-header {
            padding: 20px 24px;
            border-bottom: 1px solid #e0e0e0;
            background: white;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .chat-header h3 {
            margin: 0;
            font-size: 18px;
            font-weight: 600;
            color: #202124;
        }
        
        .chat-header p {
            margin: 2px 0 0 0;
            font-size: 13px;
            color: #5f6368;
        }
        
        .chat-messages {
            flex: 1;
            overflow-y: auto;
            padding: 24px;
            background: #f8f9fa;
        }
        
        .message {
            display: flex;
            margin-bottom: 16px;
            gap: 12px;
        }
        
        .message.sent {
            flex-direction: row-reverse;
        }
        
        .message-avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 14px;
            flex-shrink: 0;
        }
        
        .message.sent .message-avatar {
            background: #4caf50;
        }
        
        .message-content {
            max-width: 60%;
        }
        
        .message-bubble {
            background: white;
            padding: 12px 16px;
            border-radius: 16px;
            box-shadow: 0 1px 4px rgba(0,0,0,0.1);
            font-size: 14px;
            color: #202124;
            line-height: 1.5;
        }
        
        .message.sent .message-bubble {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        .message-time {
            font-size: 11px;
            color: #9aa0a6;
            margin-top: 4px;
            padding: 0 4px;
        }
        
        .chat-input-area {
            padding: 20px 24px;
            border-top: 1px solid #e0e0e0;
            background: white;
        }
        
        .chat-input-form {
            display: flex;
            gap: 12px;
            align-items: flex-end;
        }
        
        .chat-input {
            flex: 1;
            padding: 12px 16px;
            border: 1px solid #e0e0e0;
            border-radius: 24px;
            font-size: 14px;
            resize: none;
            max-height: 120px;
            font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
        }
        
        .chat-input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        
        .send-button {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
            flex-shrink: 0;
        }
        
        .send-button:hover {
            transform: scale(1.05);
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
        }
        
        .send-button:active {
            transform: scale(0.95);
        }
        
        .empty-chat {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            height: 100%;
            color: #9aa0a6;
        }
        
        .empty-chat .mi {
            font-size: 80px;
            color: #e0e0e0;
            margin-bottom: 16px;
        }
        
        .empty-chat h3 {
            font-size: 20px;
            color: #5f6368;
            margin-bottom: 8px;
        }
        
        .empty-chat p {
            font-size: 14px;
        }
        
        /* Mobile */
        @media (max-width: 768px) {
            .chat-container {
                height: calc(100vh - 140px);
                padding-bottom: 80px;
            }
            
            .page-header-section {
                margin: -16px -16px 0 -16px;
                padding: 24px 16px;
            }
            
            .page-header h2 {
                font-size: 24px;
            }
            
            .students-sidebar {
                display: none;
            }
            
            .chat-layout {
                padding: 0;
            }
            
            .message-content {
                max-width: 75%;
            }
        }
        
        /* Desktop */
        @media (min-width: 769px) {
            .chat-container {
                padding: 0;
                height: calc(100vh - 90px);
            }
            
            .page-header-section {
                margin: -32px -32px 0 -32px;
                padding: 40px 32px;
            }
            
            .page-header h2 {
                font-size: 32px;
            }
        }
    </style>
</head>
<body>
    <div class="chat-container">
        <!-- Gradient Header Section -->
        <div class="page-header-section">
            <div class="page-header">
                <h2>Live Chat</h2>
                <p>Chat with your students in real-time</p>
            </div>
        </div>
        
        <div class="chat-layout">
            <!-- Students Sidebar -->
            <div class="students-sidebar">
                <div class="sidebar-header">
                    <h3>Students</h3>
                    <input type="text" class="search-box" placeholder="Search students..." id="searchStudents">
                </div>
                
                <div class="students-list" id="studentsList">
                    <?php
                    // Get all students from teacher's classes
                    $stmt = $db->prepare("
                        SELECT DISTINCT
                            s.id,
                            s.first_name,
                            s.last_name,
                            s.admission_number,
                            c.class_name,
                            (SELECT COUNT(*) FROM chat_messages 
                             WHERE sender_type = 'student'
                             AND sender_id = s.id 
                             AND receiver_type = 'teacher'
                             AND receiver_id = ? 
                             AND is_read = FALSE) as unread_count
                        FROM students s
                        JOIN classes c ON s.class_id = c.id
                        JOIN teacher_subject_assignments tsa ON tsa.class_id = c.id
                        WHERE tsa.teacher_id = ? 
                        AND tsa.is_active = TRUE
                        AND s.status = 'active'
                        ORDER BY s.first_name, s.last_name
                    ");
                    $stmt->execute([$teacher['id'], $teacher['id']]);
                    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    if (empty($students)):
                    ?>
                        <div style="padding: 40px 20px; text-align: center; color: #9aa0a6;">
                            <span class="mi mi-school" style="font-size: 48px; color: #e0e0e0;"></span>
                            <p style="margin-top: 12px; font-size: 14px;">No students found</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($students as $student): 
                            $initials = strtoupper(substr($student['first_name'], 0, 1) . substr($student['last_name'], 0, 1));
                        ?>
                        <div class="student-item" onclick="selectStudent(<?php echo $student['id']; ?>, '<?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars($student['class_name'], ENT_QUOTES); ?>')">
                            <div class="student-avatar"><?php echo $initials; ?></div>
                            <div class="student-info">
                                <div class="student-name"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></div>
                                <div class="student-class"><?php echo htmlspecialchars($student['class_name']); ?></div>
                            </div>
                            <?php if ($student['unread_count'] > 0): ?>
                            <span class="unread-badge"><?php echo $student['unread_count']; ?></span>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Chat Area -->
            <div class="chat-area">
                <div id="chatHeader" class="chat-header" style="display: none;">
                    <div class="student-avatar" id="chatAvatar"></div>
                    <div>
                        <h3 id="chatStudentName"></h3>
                        <p id="chatStudentClass"></p>
                    </div>
                </div>
                
                <div class="chat-messages" id="chatMessages">
                    <div class="empty-chat">
                        <span class="mi mi-chat_bubble_outline"></span>
                        <h3>Select a Student</h3>
                        <p>Choose a student from the list to start chatting</p>
                    </div>
                </div>
                
                <div class="chat-input-area" id="chatInputArea" style="display: none;">
                    <form class="chat-input-form" onsubmit="sendMessage(event)">
                        <textarea class="chat-input" id="messageInput" placeholder="Type your message..." rows="1"></textarea>
                        <button type="submit" class="send-button">
                            <span class="mi mi-send"></span>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        let currentStudentId = null;
        let currentStudentUserId = null;
        let messagePolling = null;
        
        function selectStudent(studentId, studentName, studentClass) {
            currentStudentId = studentId;
            
            // Update active state
            document.querySelectorAll('.student-item').forEach(item => {
                item.classList.remove('active');
            });
            event.currentTarget.classList.add('active');
            
            // Show chat header and input
            document.getElementById('chatHeader').style.display = 'flex';
            document.getElementById('chatInputArea').style.display = 'block';
            
            // Update header
            const initials = studentName.split(' ').map(n => n[0]).join('');
            document.getElementById('chatAvatar').textContent = initials;
            document.getElementById('chatStudentName').textContent = studentName;
            document.getElementById('chatStudentClass').textContent = studentClass;
            
            // Load messages
            loadMessages(studentId);
            
            // Start polling for new messages
            if (messagePolling) clearInterval(messagePolling);
            messagePolling = setInterval(() => loadMessages(studentId), 3000);
        }
        
        function loadMessages(studentId) {
            fetch(`ajax/get_chat_messages.php?student_id=${studentId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        displayMessages(data.messages);
                    }
                })
                .catch(error => console.error('Error loading messages:', error));
        }
        
        function displayMessages(messages) {
            const container = document.getElementById('chatMessages');
            container.innerHTML = '';
            
            if (messages.length === 0) {
                container.innerHTML = `
                    <div class="empty-chat">
                        <span class="mi mi-chat_bubble_outline"></span>
                        <h3>No Messages Yet</h3>
                        <p>Start the conversation by sending a message</p>
                    </div>
                `;
                return;
            }
            
            messages.forEach(msg => {
                const isSent = msg.sender_type === 'teacher';
                const messageDiv = document.createElement('div');
                messageDiv.className = 'message' + (isSent ? ' sent' : '');
                
                const initials = msg.sender_name.split(' ').map(n => n[0]).join('');
                const time = new Date(msg.created_at).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
                
                messageDiv.innerHTML = `
                    <div class="message-avatar">${initials}</div>
                    <div class="message-content">
                        <div class="message-bubble">${escapeHtml(msg.message)}</div>
                        <div class="message-time">${time}</div>
                    </div>
                `;
                
                container.appendChild(messageDiv);
            });
            
            // Scroll to bottom
            container.scrollTop = container.scrollHeight;
        }
        
        function sendMessage(event) {
            event.preventDefault();
            
            const input = document.getElementById('messageInput');
            const message = input.value.trim();
            
            if (!message || !currentStudentId) return;
            
            const formData = new FormData();
            formData.append('student_id', currentStudentId);
            formData.append('message', message);
            
            fetch('ajax/send_chat_message.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    input.value = '';
                    loadMessages(currentStudentId);
                } else {
                    alert('Failed to send message: ' + (data.message || 'Unknown error'));
                }
            })
            .catch(error => {
                console.error('Error sending message:', error);
                alert('Failed to send message');
            });
        }
        
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
        
        // Search students
        document.getElementById('searchStudents').addEventListener('input', function(e) {
            const search = e.target.value.toLowerCase();
            document.querySelectorAll('.student-item').forEach(item => {
                const name = item.querySelector('.student-name').textContent.toLowerCase();
                item.style.display = name.includes(search) ? 'flex' : 'none';
            });
        });
        
        // Auto-resize textarea
        document.getElementById('messageInput').addEventListener('input', function() {
            this.style.height = 'auto';
            this.style.height = Math.min(this.scrollHeight, 120) + 'px';
        });
    </script>
    
    <!-- Material Bottom Navigation -->
    <?php include 'includes/teacher_bottom_nav.php'; ?>
</body>
</html>
