<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();

$db = (new Database())->connect();
$user_role = $_SESSION['role'];
$user_id = $_SESSION['user_id'];

$page_title = "Learning Management";
include 'includes/header.php';
?>

<style>
/* Override container to be full width */
.content-wrapper {
    width: 100%;
    max-width: 100%;
    padding: 0;
}

.learning-container {
    width: 100%;
    padding: 24px;
}
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Roboto', sans-serif;
            background: #f5f5f5;
            color: #212121;
        }
        
        /* Top App Bar - Hide since we have header */
        .app-bar {
            display: none;
        }
        
        /* Container */
        .learning-container {
            width: 100%;
            padding: 24px;
        }
        
        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }
        
        .stat-card {
            background: white;
            border-radius: 4px;
            padding: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            gap: 16px;
        }
        
        .stat-icon {
            width: 56px;
            height: 56px;
            border-radius: 50%;
            background: #e3f2fd;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .stat-icon .material-icons {
            font-size: 32px;
            color: #1976d2;
        }
        
        .stat-content {
            flex: 1;
        }
        
        .stat-value {
            font-size: 32px;
            font-weight: 500;
            color: #212121;
            line-height: 1;
        }
        
        .stat-label {
            font-size: 14px;
            color: #757575;
            margin-top: 4px;
        }
        
        /* Tabs */
        .tabs {
            background: white;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 24px;
        }
        
        .tabs-wrapper {
            display: flex;
            overflow-x: auto;
            border-bottom: 1px solid #e0e0e0;
        }
        
        .tab {
            padding: 16px 24px;
            background: none;
            border: none;
            border-bottom: 2px solid transparent;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
            color: #757575;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 8px;
            white-space: nowrap;
        }
        
        .tab:hover {
            background: #f5f5f5;
            color: #1976d2;
        }
        
        .tab.active {
            color: #1976d2;
            border-bottom-color: #1976d2;
        }
        
        .tab-content {
            display: none;
            padding: 24px;
            background: white;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .tab-content.active {
            display: block;
        }
        
        /* Cards Grid */
        .cards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 16px;
        }
        
        .card {
            background: white;
            border-radius: 4px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            transition: box-shadow 0.3s;
        }
        
        .card:hover {
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }
        
        .card-media {
            height: 180px;
            background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .card-media .material-icons {
            font-size: 64px;
            color: white;
        }
        
        .card-content {
            padding: 16px;
        }
        
        .card-title {
            font-size: 18px;
            font-weight: 500;
            color: #212121;
            margin-bottom: 8px;
        }
        
        .card-text {
            font-size: 14px;
            color: #757575;
            line-height: 1.5;
            margin-bottom: 16px;
        }
        
        .card-actions {
            padding: 8px 16px;
            border-top: 1px solid #e0e0e0;
            display: flex;
            gap: 8px;
        }
        
        /* Buttons */
        .btn {
            padding: 8px 16px;
            border: none;
            border-radius: 4px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }
        
        .btn-primary {
            background: #1976d2;
            color: white;
        }
        
        .btn-primary:hover {
            background: #1565c0;
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
        }
        
        .btn-text {
            background: none;
            color: #1976d2;
        }
        
        .btn-text:hover {
            background: rgba(25, 118, 210, 0.08);
        }
        
        .btn-fab {
            width: 56px;
            height: 56px;
            border-radius: 50%;
            background: #1976d2;
            color: white;
            position: fixed;
            bottom: 24px;
            right: 24px;
            box-shadow: 0 4px 8px rgba(0,0,0,0.3);
            display: flex;
            align-items: center;
            justify-content: center;
            border: none;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .btn-fab:hover {
            background: #1565c0;
            box-shadow: 0 6px 12px rgba(0,0,0,0.4);
        }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 80px 20px;
        }
        
        .empty-state .material-icons {
            font-size: 96px;
            color: #bdbdbd;
            margin-bottom: 16px;
        }
        
        .empty-state h3 {
            font-size: 20px;
            font-weight: 500;
            color: #212121;
            margin-bottom: 8px;
        }
        
        .empty-state p {
            font-size: 14px;
            color: #757575;
            margin-bottom: 24px;
        }
        /* Compact monochrome tabs */
        .tabs {
            border: 1px solid var(--mono-border);
            border-radius: 10px;
            box-shadow: none;
            background: transparent;
            margin-bottom: 16px;
        }
        .tabs-wrapper {
            padding: 6px;
            gap: 4px;
            border-bottom: none;
        }
        .tab {
            padding: 8px 14px;
            border: 1px solid transparent;
            border-bottom: 1px solid transparent;
            border-radius: 7px;
            font-size: 12px;
            font-weight: 500;
            letter-spacing: 0;
            text-transform: none;
            color: var(--mono-text-2);
            gap: 6px;
        }
        .tab .material-icons { font-size: 16px; }
        .tab:hover { background: var(--mono-hover); color: var(--mono-text); border-color: transparent; }
        .tab.active {
            background: var(--mono-solid);
            color: var(--mono-on-solid);
            border-color: var(--mono-border-strong);
        }
        .tab.active .material-icons { color: var(--mono-on-solid); }
        .tab-content {
            padding: 16px;
            border: 1px solid var(--mono-border);
            border-radius: 10px;
            box-shadow: none;
            background: var(--mono-surface);
        }

        /* Compact monochrome stat cards */
        .stats-grid {
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 10px;
            margin-bottom: 16px;
        }
        .stat-card {
            padding: 12px 14px;
            border-radius: 10px;
            box-shadow: none !important;
            gap: 12px;
        }
        .stat-icon {
            width: 34px;
            height: 34px;
            border-radius: 8px;
        }
        .stat-icon .material-icons { font-size: 18px; }
        .stat-value { font-size: 20px; font-weight: 600; }
        .stat-label {
            font-size: 9.5px;
            font-weight: 600;
            letter-spacing: .5px;
            text-transform: uppercase;
            margin-top: 2px;
        }
    </style>
</head>
<body>

<div class="learning-container">
        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">
                    <span class="material-icons">school</span>
                </div>
                <div class="stat-content">
                    <div class="stat-value">0</div>
                    <div class="stat-label">Active Courses</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <span class="material-icons">menu_book</span>
                </div>
                <div class="stat-content">
                    <div class="stat-value">0</div>
                    <div class="stat-label">Total Lessons</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <span class="material-icons">assignment</span>
                </div>
                <div class="stat-content">
                    <div class="stat-value">0</div>
                    <div class="stat-label">Assignments</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <span class="material-icons">folder</span>
                </div>
                <div class="stat-content">
                    <div class="stat-value">0</div>
                    <div class="stat-label">Resources</div>
                </div>
            </div>
        </div>

        <!-- Tabs -->
        <div class="tabs">
            <div class="tabs-wrapper">
                <button class="tab active" onclick="switchTab('courses')">
                    <span class="material-icons">school</span>
                    Courses
                </button>
                <button class="tab" onclick="switchTab('lessons')">
                    <span class="material-icons">menu_book</span>
                    Lessons
                </button>
                <button class="tab" onclick="switchTab('assignments')">
                    <span class="material-icons">assignment</span>
                    Assignments
                </button>
                <button class="tab" onclick="switchTab('resources')">
                    <span class="material-icons">folder</span>
                    Resources
                </button>
                <button class="tab" onclick="switchTab('quizzes')">
                    <span class="material-icons">quiz</span>
                    Quizzes
                </button>
            </div>
        </div>

        <!-- Courses Tab -->
        <div id="courses" class="tab-content active">
            <div class="empty-state">
                <span class="material-icons">school</span>
                <h3>No Courses Available</h3>
                <p>Courses will appear here once they are created by teachers</p>
                <?php if ($user_role === 'teacher'): ?>
                <button class="btn btn-primary">
                    <span class="material-icons">add</span>
                    Create Course
                </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Lessons Tab -->
        <div id="lessons" class="tab-content">
            <div class="empty-state">
                <span class="material-icons">menu_book</span>
                <h3>No Lessons Available</h3>
                <p>Lessons will appear here once courses are created</p>
            </div>
        </div>

        <!-- Assignments Tab -->
        <div id="assignments" class="tab-content">
            <div class="empty-state">
                <span class="material-icons">assignment</span>
                <h3>No Assignments</h3>
                <p>Assignments will appear here once they are posted</p>
                <?php if ($user_role === 'teacher'): ?>
                <a href="teacher_homework.php" class="btn btn-primary">
                    <span class="material-icons">add</span>
                    Create Assignment
                </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Resources Tab -->
        <div id="resources" class="tab-content">
            <div class="empty-state">
                <span class="material-icons">folder</span>
                <h3>No Resources Available</h3>
                <p>Learning resources and materials will appear here</p>
                <?php if ($user_role === 'teacher'): ?>
                <button class="btn btn-primary">
                    <span class="material-icons">upload</span>
                    Upload Resource
                </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Quizzes Tab -->
        <div id="quizzes" class="tab-content">
            <div class="empty-state">
                <span class="material-icons">quiz</span>
                <h3>No Quizzes Available</h3>
                <p>Online quizzes and tests will appear here</p>
                <?php if ($user_role === 'teacher'): ?>
                <button class="btn btn-primary">
                    <span class="material-icons">add</span>
                    Create Quiz
                </button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Floating Action Button -->
    <?php if ($user_role === 'teacher'): ?>
    <button class="btn-fab" title="Create New">
        <span class="material-icons">add</span>
    </button>
    <?php endif; ?>

    <script>
    function switchTab(tabName) {
        // Hide all tab contents
        document.querySelectorAll('.tab-content').forEach(content => {
            content.classList.remove('active');
        });
        
        // Remove active class from all tabs
        document.querySelectorAll('.tab').forEach(tab => {
            tab.classList.remove('active');
        });
        
        // Show selected tab content
        document.getElementById(tabName).classList.add('active');
        
        // Add active class to clicked tab
        event.target.closest('.tab').classList.add('active');
    }
    </script>

<?php include 'includes/footer.php'; ?>
