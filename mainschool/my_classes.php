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

// Get teacher's assigned classes with subjects
$stmt = $db->prepare("
    SELECT 
        c.id as class_id,
        c.class_name,
        c.grade_level,
        GROUP_CONCAT(DISTINCT s.subject_name ORDER BY s.subject_name SEPARATOR ', ') as subjects,
        COUNT(DISTINCT st.id) as student_count
    FROM teacher_subject_assignments tsa
    JOIN classes c ON tsa.class_id = c.id
    JOIN subjects s ON tsa.subject_id = s.id
    LEFT JOIN students st ON st.class_id = c.id AND st.status = 'active'
    WHERE tsa.teacher_id = ? AND tsa.is_active = TRUE
    GROUP BY c.id, c.class_name, c.grade_level
    ORDER BY c.class_name
");
$stmt->execute([$teacher['id']]);
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "My Classes";
$page_subtitle = "Classes you are teaching this academic year";

include 'includes/teacher_material_header.php';
?>
    <style>
        .classes-container {
            padding: 0;
            max-width: 100%;
            margin: 0;
            padding-bottom: 80px;
        }
        
        /* Gradient Header Section */
        .page-header-section {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 32px 24px;
            margin: -32px -32px 32px -32px;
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
        
        .classes-grid {
            display: grid;
            gap: 24px;
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 24px;
        }
        
        .empty-state {
            text-align: center;
            padding: 80px 20px;
            color: #5f6368;
            background: white;
            border-radius: 16px;
            max-width: 600px;
            margin: 0 auto;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
        }
        
        .empty-state .material-icons {
            font-size: 80px;
            color: #e0e0e0;
            margin-bottom: 20px;
        }
        
        .empty-state h3 {
            font-size: 22px;
            font-weight: 600;
            color: #202124;
            margin-bottom: 8px;
        }
        
        .empty-state p {
            font-size: 15px;
        }
        
        /* Class Card */
        .class-card {
            background: white;
            border-radius: 16px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
            overflow: hidden;
            width: 100%;
            transition: all 0.3s;
            border: 1px solid #f0f0f0;
        }
        
        .class-card:hover {
            box-shadow: 0 8px 24px rgba(102, 126, 234, 0.15);
            transform: translateY(-2px);
            border-color: #667eea;
        }
        
        .class-header {
            padding: 24px;
            display: flex;
            align-items: center;
            gap: 20px;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.05) 0%, rgba(118, 75, 162, 0.05) 100%);
        }
        
        .class-icon {
            width: 64px;
            height: 64px;
            border-radius: 16px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.3);
        }
        
        .class-icon .material-icons {
            font-size: 36px;
            color: white;
        }
        
        .class-info {
            flex: 1;
            min-width: 0;
        }
        
        .class-name {
            font-size: 22px;
            font-weight: 600;
            color: #202124;
            margin-bottom: 8px;
        }
        
        .class-grade {
            display: inline-block;
            padding: 6px 16px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 500;
        }
        
        .class-body {
            padding: 24px;
        }
        
        .class-detail {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
            font-size: 15px;
            color: #5f6368;
        }
        
        .class-detail .material-icons {
            font-size: 22px;
            color: #667eea;
        }
        
        .class-detail strong {
            color: #202124;
            font-weight: 600;
        }
        
        .class-actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            padding: 24px;
            background: #f8f9fa;
        }
        
        .action-button {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 14px 20px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 8px;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.3s;
            cursor: pointer;
            box-shadow: 0 2px 8px rgba(102, 126, 234, 0.2);
        }
        
        .action-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 16px rgba(102, 126, 234, 0.3);
        }
        
        .action-button:active {
            transform: scale(0.98);
        }
        
        .action-button.secondary {
            background: white;
            color: #667eea;
            border: 2px solid #667eea;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
        }
        
        .action-button.secondary:hover {
            background: #f8f9fa;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.12);
        }
        
        .action-button .material-icons {
            font-size: 20px;
        }
        
        /* Mobile */
        @media (max-width: 768px) {
            .classes-container {
                padding: 16px;
                padding-bottom: 80px;
            }
            
            .page-header-section {
                margin: -16px -16px 24px -16px;
                padding: 24px 16px;
            }
            
            .page-header h2 {
                font-size: 24px;
            }
            
            .classes-grid {
                padding: 0;
            }
            
            .class-actions {
                grid-template-columns: 1fr;
            }
        }
        
        /* Desktop */
        @media (min-width: 769px) {
            body {
                padding-bottom: 0;
            }
            
            .classes-container {
                padding: 0;
            }
            
            .page-header-section {
                margin: -32px -32px 40px -32px;
                padding: 40px 32px;
            }
            
            .page-header h2 {
                font-size: 32px;
            }
            
            .classes-grid {
                grid-template-columns: repeat(auto-fill, minmax(500px, 1fr));
            }
            
            .class-card {
                margin-bottom: 0;
            }
            
            .class-header {
                padding: 28px;
            }
            
            .class-body {
                padding: 28px;
            }
            
            .class-actions {
                padding: 28px;
            }
        }
    </style>
</head>
<body>
    <div class="classes-container">
        <!-- Gradient Header Section -->
        <div class="page-header-section">
            <div class="page-header">
                <h2>My Classes</h2>
                <p>Classes you are teaching this academic year</p>
            </div>
        </div>
        
        <?php if (empty($classes)): ?>
            <!-- Empty State -->
            <div class="empty-state">
                <span class="material-icons">school</span>
                <h3>No Classes Assigned</h3>
                <p>You don't have any classes assigned yet. Please contact the administrator.</p>
            </div>
        <?php else: ?>
            <!-- Classes Grid -->
            <div class="classes-grid">
                <?php foreach ($classes as $class): ?>
                <div class="class-card">
                    <div class="class-header">
                        <div class="class-icon">
                            <span class="material-icons">school</span>
                        </div>
                        <div class="class-info">
                            <div class="class-name"><?php echo htmlspecialchars($class['class_name']); ?></div>
                            <span class="class-grade">Grade <?php echo htmlspecialchars($class['grade_level']); ?></span>
                        </div>
                    </div>
                    
                    <div class="class-body">
                        <div class="class-detail">
                            <span class="material-icons">groups</span>
                            <span><strong><?php echo number_format($class['student_count']); ?></strong> Students</span>
                        </div>
                        
                        <div class="class-detail">
                            <span class="material-icons">book</span>
                            <span><strong>Subjects:</strong> <?php echo htmlspecialchars($class['subjects'] ?: 'None'); ?></span>
                        </div>
                    </div>
                    
                    <div class="class-actions">
                        <a href="my_students.php?class_id=<?php echo $class['class_id']; ?>" class="action-button">
                            <span class="material-icons">groups</span>
                            <span>View Students</span>
                        </a>
                        <a href="mark_attendance.php?class_id=<?php echo $class['class_id']; ?>" class="action-button secondary">
                            <span class="material-icons">how_to_reg</span>
                            <span>Attendance</span>
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Material Bottom Navigation -->
    <?php include 'includes/teacher_bottom_nav.php'; ?>
</body>
</html>
