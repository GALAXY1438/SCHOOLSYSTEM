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

$page_title = "Teacher Tools";
$page_subtitle = "Quick access to teaching resources and utilities";
include 'includes/teacher_material_header.php';
?>

<style>
.tools-container {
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

.page-header h1 {
    font-size: 28px;
    font-weight: 600;
    color: white;
    margin: 0 0 8px 0;
}

.page-subtitle {
    font-size: 15px;
    color: rgba(255, 255, 255, 0.9);
    margin: 0;
}

.tools-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 24px;
    max-width: 1400px;
    margin: 0 auto;
    padding: 0 24px;
}

.tool-card {
    background: white;
    border-radius: 16px;
    padding: 28px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.08);
    transition: all 0.3s;
    text-decoration: none;
    display: block;
    border: 1px solid #f0f0f0;
}

.tool-card:hover {
    box-shadow: 0 8px 24px rgba(102, 126, 234, 0.15);
    transform: translateY(-4px);
    border-color: #667eea;
}

.tool-icon {
    width: 64px;
    height: 64px;
    border-radius: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 16px;
}

.tool-icon .material-icons {
    font-size: 36px;
    color: white;
}

.tool-icon.green {
    background: linear-gradient(135deg, #2e7d32 0%, #4caf50 100%);
}

.tool-icon.blue {
    background: linear-gradient(135deg, #1565c0 0%, #1976d2 100%);
}

.tool-icon.orange {
    background: linear-gradient(135deg, #e65100 0%, #f57c00 100%);
}

.tool-icon.purple {
    background: linear-gradient(135deg, #6a1b9a 0%, #7b1fa2 100%);
}

.tool-icon.teal {
    background: linear-gradient(135deg, #00695c 0%, #00796b 100%);
}

.tool-icon.red {
    background: linear-gradient(135deg, #c62828 0%, #d32f2f 100%);
}

.tool-card h3 {
    font-size: 18px;
    font-weight: 600;
    color: #202124;
    margin-bottom: 8px;
}

.tool-card p {
    font-size: 14px;
    color: #5f6368;
    line-height: 1.6;
}

.section-title {
    font-size: 16px;
    font-weight: 600;
    color: #202124;
    margin: 40px 24px 20px 24px;
    padding-bottom: 12px;
    border-bottom: 2px solid #e0e0e0;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.section-title:first-of-type {
    margin-top: 0;
}
</style>

<div class="tools-container">
    <!-- Gradient Header Section -->
    <div class="page-header-section">
        <div class="page-header">
            <h1>Teacher Tools</h1>
            <p class="page-subtitle">Quick access to teaching resources and utilities</p>
        </div>
    </div>
    
    <div class="section-title">Teaching & Learning</div>
    <div class="tools-grid">
        <a href="teacher_homework.php" class="tool-card">
            <div class="tool-icon green">
                <span class="material-icons">assignment</span>
            </div>
            <h3>Homework & Assignments</h3>
            <p>Create, manage, and grade student assignments</p>
        </a>
        
        <a href="my_classes.php" class="tool-card">
            <div class="tool-icon blue">
                <span class="material-icons">school</span>
            </div>
            <h3>My Classes</h3>
            <p>View all your assigned classes and subjects</p>
        </a>
        
        <a href="my_students.php" class="tool-card">
            <div class="tool-icon purple">
                <span class="material-icons">groups</span>
            </div>
            <h3>My Students</h3>
            <p>View and manage students in your classes</p>
        </a>
        
        <a href="grades.php" class="tool-card">
            <div class="tool-icon orange">
                <span class="material-icons">grade</span>
            </div>
            <h3>Enter Exam Marks</h3>
            <p>Enter and manage student exam marks and grades</p>
        </a>
        
        <a href="teacher_chat.php" class="tool-card">
            <div class="tool-icon teal">
                <span class="material-icons">chat</span>
            </div>
            <h3>Live Chat</h3>
            <p>Chat with your students in real-time</p>
        </a>
    </div>
    
    <div class="section-title">Attendance & Records</div>
    <div class="tools-grid">
        <a href="mark_attendance.php" class="tool-card">
            <div class="tool-icon teal">
                <span class="material-icons">how_to_reg</span>
            </div>
            <h3>Mark Attendance</h3>
            <p>Record daily student attendance for your classes</p>
        </a>
        
        <a href="attendance.php" class="tool-card">
            <div class="tool-icon blue">
                <span class="material-icons">event_note</span>
            </div>
            <h3>Attendance Reports</h3>
            <p>View attendance history and generate reports</p>
        </a>
    </div>
    
    <div class="section-title">Planning & Schedule</div>
    <div class="tools-grid">
        <a href="my_timetable.php" class="tool-card">
            <div class="tool-icon green">
                <span class="material-icons">schedule</span>
            </div>
            <h3>My Timetable</h3>
            <p>View your teaching schedule and class periods</p>
        </a>
        
        <a href="calendar.php" class="tool-card">
            <div class="tool-icon purple">
                <span class="material-icons">event</span>
            </div>
            <h3>Calendar</h3>
            <p>View school events and important dates</p>
        </a>
    </div>
    
    <div class="section-title">Resources & Settings</div>
    <div class="tools-grid">
        <a href="learning.php" class="tool-card">
            <div class="tool-icon orange">
                <span class="material-icons">menu_book</span>
            </div>
            <h3>Learning Resources</h3>
            <p>Access teaching materials and resources</p>
        </a>
        
        <a href="my_account.php" class="tool-card">
            <div class="tool-icon blue">
                <span class="material-icons">account_circle</span>
            </div>
            <h3>My Account</h3>
            <p>Manage your profile and account settings</p>
        </a>
    </div>
</div>

<?php include 'includes/teacher_bottom_nav.php'; ?>
