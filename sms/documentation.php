<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$page_title = 'System Documentation';
include 'includes/header.php';

// Get system info
$school = $db->query("SELECT school_name, school_email, school_phone FROM school_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
$total_students = $db->query("SELECT COUNT(*) FROM students WHERE status='active'")->fetchColumn();
$total_teachers = $db->query("SELECT COUNT(*) FROM users WHERE role='teacher' AND status='active'")->fetchColumn();
$total_parents  = $db->query("SELECT COUNT(*) FROM users WHERE role='parent'  AND status='active'")->fetchColumn();
?>

<style>
/* ── Layout ──────────────────────────────────────────────────────────────── */
.doc-page { display: flex; min-height: calc(100vh - 64px); }

.doc-sidebar {
    width: 260px;
    min-width: 260px;
    background: #1a237e;
    color: white;
    position: sticky;
    top: 64px;
    height: calc(100vh - 64px);
    overflow-y: auto;
    padding: 0;
    flex-shrink: 0;
}

.doc-sidebar::-webkit-scrollbar { width: 4px; }
.doc-sidebar::-webkit-scrollbar-thumb { background: rgba(255,255,255,.2); border-radius: 4px; }

.doc-sidebar-header {
    padding: 20px 20px 16px;
    border-bottom: 1px solid rgba(255,255,255,.12);
    background: #0d47a1;
}
.doc-sidebar-header h3 { margin: 0; font-size: 15px; font-weight: 600; }
.doc-sidebar-header p  { margin: 4px 0 0; font-size: 11px; opacity: .7; }

.doc-sidebar nav a {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 20px;
    color: rgba(255,255,255,.82);
    text-decoration: none;
    font-size: 13px;
    border-left: 3px solid transparent;
    transition: all .15s;
}
.doc-sidebar nav a:hover { background: rgba(255,255,255,.08); color: white; border-left-color: #64b5f6; }
.doc-sidebar nav a.active { background: rgba(255,255,255,.12); color: white; border-left-color: #42a5f5; font-weight: 500; }
.doc-sidebar nav .section-label {
    padding: 14px 20px 4px;
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1px;
    color: rgba(255,255,255,.4);
}
.doc-sidebar nav .material-icons { font-size: 18px; opacity: .8; }

.doc-content {
    flex: 1;
    padding: 32px 40px;
    max-width: 960px;
    overflow-y: auto;
    background: #fafafa;
}

/* ── Typography ──────────────────────────────────────────────────────────── */
.doc-section {
    scroll-margin-top: 20px;
    margin-bottom: 48px;
}

.doc-h1 {
    font-size: 30px; font-weight: 700; color: #0d47a1;
    margin: 0 0 6px; padding-bottom: 12px;
    border-bottom: 3px solid #0d47a1;
    display: flex; align-items: center; gap: 12px;
}
.doc-h2 {
    font-size: 21px; font-weight: 600; color: #202124;
    margin: 28px 0 14px; display: flex; align-items: center; gap: 8px;
}
.doc-h3 {
    font-size: 16px; font-weight: 600; color: #1565c0;
    margin: 20px 0 10px; display: flex; align-items: center; gap: 6px;
}
.doc-p  { font-size: 14px; color: #3c4043; line-height: 1.75; margin: 0 0 12px; }
.doc-li { font-size: 14px; color: #3c4043; line-height: 1.8; }

/* ── Hero ────────────────────────────────────────────────────────────────── */
.doc-hero {
    background: linear-gradient(135deg, #0d47a1 0%, #1565c0 50%, #1976d2 100%);
    color: white; border-radius: 10px; padding: 32px 36px;
    margin-bottom: 36px; box-shadow: 0 4px 16px rgba(13,71,161,.35);
    display: flex; gap: 24px; align-items: center; flex-wrap: wrap;
}
.doc-hero h1 { margin: 0 0 6px; font-size: 26px; font-weight: 700; }
.doc-hero p  { margin: 0; font-size: 14px; opacity: .88; line-height: 1.6; }
.doc-hero-icon { font-size: 64px; opacity: .85; }
.doc-hero-meta {
    margin-top: 16px; display: flex; gap: 20px; flex-wrap: wrap;
}
.doc-hero-meta span {
    background: rgba(255,255,255,.15); border-radius: 20px;
    padding: 4px 14px; font-size: 12px; font-weight: 500;
    display: flex; align-items: center; gap: 5px;
}

/* ── Cards ───────────────────────────────────────────────────────────────── */
.doc-card {
    background: white; border-radius: 8px; padding: 22px 26px;
    box-shadow: 0 1px 4px rgba(0,0,0,.1); margin-bottom: 18px;
    border-left: 4px solid #1976d2;
}
.doc-card.green  { border-left-color: #2e7d32; }
.doc-card.orange { border-left-color: #f57c00; }
.doc-card.purple { border-left-color: #6a1b9a; }
.doc-card.red    { border-left-color: #c62828; }
.doc-card.teal   { border-left-color: #00695c; }
.doc-card.indigo { border-left-color: #283593; }

/* ── Stats row ───────────────────────────────────────────────────────────── */
.stats-row { display: grid; grid-template-columns: repeat(auto-fit,minmax(140px,1fr)); gap: 14px; margin-bottom: 24px; }
.stat-box { background: white; border-radius: 8px; padding: 18px; text-align: center; box-shadow: 0 1px 4px rgba(0,0,0,.1); }
.stat-box .num { font-size: 32px; font-weight: 700; color: #1976d2; }
.stat-box .lbl { font-size: 12px; color: #5f6368; margin-top: 4px; }

/* ── URL table ───────────────────────────────────────────────────────────── */
.url-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.url-table th { background: #e8eaf6; padding: 10px 14px; text-align: left; font-weight: 600; color: #283593; }
.url-table td { padding: 10px 14px; border-bottom: 1px solid #f0f0f0; vertical-align: top; }
.url-table tr:hover td { background: #f8f9fa; }
.url-tag { display: inline-block; padding: 2px 8px; border-radius: 3px; font-size: 11px; font-weight: 600; text-transform: uppercase; }
.tag-admin   { background: #e3f2fd; color: #1565c0; }
.tag-teacher { background: #e8f5e9; color: #1b5e20; }
.tag-parent  { background: #fff3e0; color: #bf360c; }
.tag-all     { background: #f3e5f5; color: #4a148c; }
.url-code { font-family: monospace; background: #f5f5f5; padding: 2px 6px; border-radius: 3px; font-size: 12px; color: #c62828; }

/* ── Feature grid ────────────────────────────────────────────────────────── */
.feat-grid { display: grid; grid-template-columns: repeat(auto-fill,minmax(260px,1fr)); gap: 16px; }
.feat-card {
    background: white; border-radius: 8px; padding: 18px;
    box-shadow: 0 1px 4px rgba(0,0,0,.1);
    display: flex; gap: 12px;
}
.feat-card .material-icons { font-size: 28px; flex-shrink: 0; margin-top: 2px; }
.feat-card h4 { margin: 0 0 5px; font-size: 14px; font-weight: 600; color: #202124; }
.feat-card p  { margin: 0; font-size: 12px; color: #5f6368; line-height: 1.6; }

/* ── Steps ───────────────────────────────────────────────────────────────── */
.steps { counter-reset: step; }
.step { display: flex; gap: 16px; margin-bottom: 18px; }
.step::before {
    counter-increment: step;
    content: counter(step);
    width: 30px; height: 30px; min-width: 30px;
    background: #1976d2; color: white;
    border-radius: 50%; display: flex; align-items: center; justify-content: center;
    font-size: 13px; font-weight: 700; flex-shrink: 0; margin-top: 2px;
}
.step-body h4 { margin: 0 0 4px; font-size: 14px; font-weight: 600; color: #202124; }
.step-body p  { margin: 0; font-size: 13px; color: #5f6368; line-height: 1.6; }

/* ── Alert boxes ─────────────────────────────────────────────────────────── */
.doc-note { padding: 12px 16px; border-radius: 6px; font-size: 13px; margin-bottom: 14px; display: flex; gap: 10px; line-height: 1.6; }
.doc-note.info    { background: #e3f2fd; color: #0d47a1; border-left: 4px solid #1976d2; }
.doc-note.warning { background: #fff3e0; color: #bf360c; border-left: 4px solid #f57c00; }
.doc-note.success { background: #e8f5e9; color: #1b5e20; border-left: 4px solid #4caf50; }
.doc-note.danger  { background: #ffebee; color: #b71c1c; border-left: 4px solid #f44336; }
.doc-note .material-icons { font-size: 18px; flex-shrink: 0; margin-top: 1px; }

/* ── Print ───────────────────────────────────────────────────────────────── */
@media print {
    .doc-sidebar { display: none; }
    .doc-content { padding: 20px; max-width: 100%; }
    .doc-hero    { background: #0d47a1 !important; print-color-adjust: exact; }
}
@media (max-width: 768px) {
    .doc-page { flex-direction: column; }
    .doc-sidebar { width: 100%; height: auto; position: relative; top: 0; }
    .doc-content { padding: 20px; }
}
</style>

<div class="doc-page">

<!-- ── Sidebar ── -->
<div class="doc-sidebar">
    <div class="doc-sidebar-header">
        <h3>📘 Documentation</h3>
        <p>School Management System</p>
    </div>
    <nav>
        <div class="section-label">Overview</div>
        <a href="#overview"><span class="material-icons">home</span> System Overview</a>
        <a href="#portals"><span class="material-icons">account_circle</span> User Portals</a>
        <a href="#urls"><span class="material-icons">link</span> Login URLs</a>

        <div class="section-label">Admin Portal</div>
        <a href="#dashboard"><span class="material-icons">dashboard</span> Dashboard</a>
        <a href="#students"><span class="material-icons">groups</span> Students</a>
        <a href="#teachers"><span class="material-icons">school</span> Teachers & Staff</a>
        <a href="#parents"><span class="material-icons">family_restroom</span> Parents</a>
        <a href="#classes"><span class="material-icons">class</span> Classes & Grades</a>
        <a href="#exams"><span class="material-icons">quiz</span> Exams & Results</a>
        <a href="#finance"><span class="material-icons">account_balance_wallet</span> Finance & Fees</a>
        <a href="#attendance"><span class="material-icons">how_to_reg</span> Attendance</a>
        <a href="#timetable"><span class="material-icons">schedule</span> Timetable</a>
        <a href="#sms"><span class="material-icons">sms</span> SMS & Communication</a>
        <a href="#reports"><span class="material-icons">assessment</span> Reports & Prints</a>
        <a href="#settings"><span class="material-icons">settings</span> Settings</a>
        <a href="#backup"><span class="material-icons">backup</span> Backup & Recovery</a>

        <div class="section-label">Other Portals</div>
        <a href="#teacher-portal"><span class="material-icons">cast_for_education</span> Teacher Portal</a>
        <a href="#parent-portal"><span class="material-icons">person</span> Parent Portal</a>
        <a href="#superadmin"><span class="material-icons">admin_panel_settings</span> Super Admin</a>

        <div class="section-label">Technical</div>
        <a href="#pwa"><span class="material-icons">install_mobile</span> PWA & Mobile</a>
        <a href="#security"><span class="material-icons">security</span> Security</a>
        <a href="#troubleshoot"><span class="material-icons">build</span> Troubleshooting</a>

        <div style="padding:16px 20px;margin-top:8px;">
            <a href="super_admin_dashboard.php" style="display:flex;align-items:center;gap:8px;background:rgba(255,255,255,.15);padding:10px 14px;border-radius:6px;color:white;text-decoration:none;font-size:13px;">
                <span class="material-icons" style="font-size:18px;">arrow_back</span> Back to Dashboard
            </a>
            <button onclick="window.print()" style="width:100%;margin-top:8px;display:flex;align-items:center;gap:8px;justify-content:center;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.2);padding:10px 14px;border-radius:6px;color:white;font-size:13px;cursor:pointer;font-family:'Roboto',sans-serif;">
                <span class="material-icons" style="font-size:18px;">print</span> Print Docs
            </button>
        </div>
    </nav>
</div>

<!-- ── Main Content ── -->
<div class="doc-content">

<!-- Hero -->
<div class="doc-hero">
    <span class="material-icons doc-hero-icon">menu_book</span>
    <div style="flex:1;">
        <h1>School Management System — User Guide</h1>
        <p>Complete documentation covering all modules, portals, and features of the system.<br>
           School: <strong><?php echo htmlspecialchars($school['school_name'] ?? 'Your School'); ?></strong></p>
        <div class="doc-hero-meta">
            <span><span class="material-icons" style="font-size:14px;">groups</span> <?php echo number_format($total_students); ?> Students</span>
            <span><span class="material-icons" style="font-size:14px;">school</span> <?php echo number_format($total_teachers); ?> Teachers</span>
            <span><span class="material-icons" style="font-size:14px;">family_restroom</span> <?php echo number_format($total_parents); ?> Parents</span>
            <span><span class="material-icons" style="font-size:14px;">event</span> <?php echo date('F Y'); ?></span>
        </div>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     SECTION 1 — OVERVIEW
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="doc-section" id="overview">
    <h2 class="doc-h1"><span class="material-icons" style="color:#0d47a1;">info</span> 1. System Overview</h2>

    <p class="doc-p">
        The <strong>School Management System (SMS)</strong> is a comprehensive web-based platform built on PHP and MySQL,
        designed for CBC (Competency-Based Curriculum) schools in Kenya. It manages the complete school lifecycle —
        from student enrollment through exams, fee collection, SMS communication, and detailed reporting.
    </p>

    <div class="feat-grid">
        <div class="feat-card">
            <span class="material-icons" style="color:#1976d2;">groups</span>
            <div><h4>Student Management</h4><p>Enrollment, profiles, academic records, attendance tracking, and promotion</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#2e7d32;">school</span>
            <div><h4>Teacher Portal</h4><p>Class management, attendance marking, grade entry, homework, and parent chat</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#f57c00;">family_restroom</span>
            <div><h4>Parent Portal</h4><p>View children's results, attendance, fee balances, assignments, and communicate with teachers</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#6a1b9a;">quiz</span>
            <div><h4>Exams & Results</h4><p>Create exams, enter marks, publish results, generate report cards and merit lists</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#00695c;">account_balance_wallet</span>
            <div><h4>Finance</h4><p>Fee structures, payment tracking, M-Pesa integration, statements, and receipts</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#c62828;">sms</span>
            <div><h4>SMS Communication</h4><p>Bulk SMS to parents/teachers, fee reminders, exam results, and daily backup reminders</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#283593;">assessment</span>
            <div><h4>Reports & Analytics</h4><p>Report cards, transcripts, merit lists, subject analysis, fee statements, and attendance reports</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#37474f;">backup</span>
            <div><h4>Backup & Security</h4><p>One-click database backup, daily SMS reminder, role-based access control, and finance access key</p></div>
        </div>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     SECTION 2 — PORTALS
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="doc-section" id="portals">
    <h2 class="doc-h1"><span class="material-icons" style="color:#0d47a1;">account_circle</span> 2. User Portals & Roles</h2>

    <p class="doc-p">The system has four distinct portals, each for a different user type:</p>

    <div class="doc-card" style="border-left-color:#1976d2;">
        <h3 class="doc-h3"><span class="material-icons" style="color:#1976d2;">admin_panel_settings</span> Super Admin</h3>
        <p class="doc-p">The highest level of access. Manages everything in the school including students, teachers, finance, exams, settings, and system configuration. Only one or few users should have this role.</p>
    </div>

    <div class="doc-card green">
        <h3 class="doc-h3"><span class="material-icons" style="color:#2e7d32;">cast_for_education</span> Teacher</h3>
        <p class="doc-p">Accesses their own dashboard showing assigned classes, students, and subjects. Can mark attendance, enter exam marks, assign homework, view their timetable, and chat with parents.</p>
    </div>

    <div class="doc-card orange">
        <h3 class="doc-h3"><span class="material-icons" style="color:#f57c00;">family_restroom</span> Parent / Guardian</h3>
        <p class="doc-p">Accesses the parent portal to monitor their children's performance. Can view results, attendance, fee balances, assignments, and communicate with teachers via chat.</p>
    </div>

    <div class="doc-card purple">
        <h3 class="doc-h3"><span class="material-icons" style="color:#6a1b9a;">security</span> System Admin (superadmin portal)</h3>
        <p class="doc-p">A separate portal at <code class="url-code">/superadmin/</code> for managing multiple schools, SMS API credentials, payment API, and SMS credit recharging across all schools.</p>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     SECTION 3 — LOGIN URLS
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="doc-section" id="urls">
    <h2 class="doc-h1"><span class="material-icons" style="color:#0d47a1;">link</span> 3. Login URLs</h2>

    <div class="doc-note info">
        <span class="material-icons">info</span>
        Replace <code>localhost/schoolmanagementsystem</code> with your actual domain when deployed online.
    </div>

    <table class="url-table">
        <thead><tr><th>Portal</th><th>URL</th><th>Role</th></tr></thead>
        <tbody>
            <tr>
                <td><strong>Admin / Super Admin Login</strong></td>
                <td><span class="url-code">sms/admin_login.php</span></td>
                <td><span class="url-tag tag-admin">Admin</span></td>
            </tr>
            <tr>
                <td><strong>Teacher Login</strong></td>
                <td><span class="url-code">sms/teacher_login.php</span></td>
                <td><span class="url-tag tag-teacher">Teacher</span></td>
            </tr>
            <tr>
                <td><strong>Parent Login</strong></td>
                <td><span class="url-code">sms/parent_login.php</span></td>
                <td><span class="url-tag tag-parent">Parent</span></td>
            </tr>
            <tr>
                <td><strong>System Admin Login</strong></td>
                <td><span class="url-code">superadmin/login.php</span></td>
                <td><span class="url-tag tag-admin">SuperAdmin</span></td>
            </tr>
            <tr>
                <td><strong>Admin Dashboard</strong></td>
                <td><span class="url-code">sms/super_admin_dashboard.php</span></td>
                <td><span class="url-tag tag-admin">Admin</span></td>
            </tr>
            <tr>
                <td><strong>Teacher Dashboard</strong></td>
                <td><span class="url-code">sms/teacher_dashboard.php</span></td>
                <td><span class="url-tag tag-teacher">Teacher</span></td>
            </tr>
            <tr>
                <td><strong>Parent Dashboard</strong></td>
                <td><span class="url-code">sms/parent_dashboard.php</span></td>
                <td><span class="url-tag tag-parent">Parent</span></td>
            </tr>
        </tbody>
    </table>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     SECTION 4 — DASHBOARD
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="doc-section" id="dashboard">
    <h2 class="doc-h1"><span class="material-icons" style="color:#0d47a1;">dashboard</span> 4. Admin Dashboard</h2>

    <p class="doc-p">The admin dashboard (<code class="url-code">super_admin_dashboard.php</code>) is the main control centre for the super admin. It provides a real-time overview of the school.</p>

    <div class="doc-card">
        <h3 class="doc-h3"><span class="material-icons" style="color:#1976d2;">bar_chart</span> Statistics Cards</h3>
        <ul>
            <li class="doc-li"><strong>Total Users</strong> — all active user accounts</li>
            <li class="doc-li"><strong>Teachers</strong> — active teaching staff count</li>
            <li class="doc-li"><strong>Students</strong> — enrolled and active students</li>
            <li class="doc-li"><strong>Parents</strong> — registered parent/guardian accounts</li>
            <li class="doc-li"><strong>SMS Credits</strong> — current school SMS balance</li>
        </ul>
    </div>

    <div class="doc-card green">
        <h3 class="doc-h3"><span class="material-icons" style="color:#2e7d32;">speed</span> Quick Action Cards</h3>
        <p class="doc-p">Shortcut cards for the most-used areas: Manage Students, Teachers, Classes, Finance, Reports, Timetable, Payment Settings, School Resources.</p>
    </div>

    <div class="doc-card orange">
        <h3 class="doc-h3"><span class="material-icons" style="color:#f57c00;">warning</span> Daily Backup Banner</h3>
        <p class="doc-p">If no backup has been created today, an orange banner appears at the top of the dashboard with a direct "Backup Now" link. This disappears once a backup is made.</p>
    </div>

    <div class="doc-card purple">
        <h3 class="doc-h3"><span class="material-icons" style="color:#6a1b9a;">analytics</span> Analytics Charts</h3>
        <p class="doc-p">Six charts show: user distribution by role (pie), status distribution (doughnut), students per class (bar), user registration trend (line), student enrollment trend (area), and user growth by role (stacked bar).</p>
    </div>

    <div class="doc-card teal">
        <h3 class="doc-h3"><span class="material-icons" style="color:#00695c;">install_mobile</span> Install App Button (PWA)</h3>
        <p class="doc-p">The dashboard shows an "Install App" button when the browser supports installation. Click it to add the system to your home screen for app-like access on any device.</p>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     SECTION 5 — STUDENTS
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="doc-section" id="students">
    <h2 class="doc-h1"><span class="material-icons" style="color:#0d47a1;">groups</span> 5. Student Management</h2>

    <p class="doc-p">Access via <strong>Sidebar → Students</strong> or <code class="url-code">students.php</code></p>

    <div class="doc-card">
        <h3 class="doc-h3"><span class="material-icons" style="color:#1976d2;">person_add</span> Adding a Student</h3>
        <div class="steps">
            <div class="step"><div class="step-body"><h4>Go to Students page</h4><p>Navigate to Students from the sidebar or dashboard quick action.</p></div></div>
            <div class="step"><div class="step-body"><h4>Click "Add Student"</h4><p>Fill in first name, last name, date of birth, gender, admission number, class, and status.</p></div></div>
            <div class="step"><div class="step-body"><h4>Link to Parent</h4><p>After saving, link the student to an existing parent/guardian account or create a new parent.</p></div></div>
            <div class="step"><div class="step-body"><h4>Verify</h4><p>The student now appears in the Students list and in their class roster.</p></div></div>
        </div>
    </div>

    <div class="doc-card green">
        <h3 class="doc-h3"><span class="material-icons" style="color:#2e7d32;">manage_accounts</span> Student Actions</h3>
        <ul>
            <li class="doc-li"><strong>View Profile</strong> — Full student details, admission info, linked parents</li>
            <li class="doc-li"><strong>Edit</strong> — Update personal details, class assignment, status</li>
            <li class="doc-li"><strong>Academic Records</strong> — View all exam results across terms</li>
            <li class="doc-li"><strong>Fee Status</strong> — Current balance, payment history</li>
            <li class="doc-li"><strong>Attendance</strong> — Full attendance history with monthly breakdown</li>
            <li class="doc-li"><strong>Send Message</strong> — Direct SMS to the student's parent phone</li>
            <li class="doc-li"><strong>Transfer / Archive</strong> — Move to another school or deactivate</li>
        </ul>
    </div>

    <div class="doc-card orange">
        <h3 class="doc-h3"><span class="material-icons" style="color:#f57c00;">trending_up</span> Student Promotion</h3>
        <p class="doc-p">Found under <strong>Classes → Student Promotion tab</strong>. Select a grade and academic year, then click "Promote Students". Students move to the next grade. Graduation only occurs when the selected grade is the highest grade in the system (no higher grade exists in the database).</p>
        <div class="doc-note warning">
            <span class="material-icons">warning</span>
            Promotion cannot be easily undone. Always create a database backup before running bulk promotions.
        </div>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     SECTION 6 — TEACHERS & STAFF
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="doc-section" id="teachers">
    <h2 class="doc-h1"><span class="material-icons" style="color:#0d47a1;">school</span> 6. Teachers & Staff</h2>

    <p class="doc-p">Manage teaching staff via <code class="url-code">teachers.php</code> and general staff via <code class="url-code">staff.php</code>.</p>

    <div class="doc-card">
        <h3 class="doc-h3"><span class="material-icons" style="color:#1976d2;">person_add</span> Adding a Teacher</h3>
        <div class="steps">
            <div class="step"><div class="step-body"><h4>Teachers → Add Teacher</h4><p>Enter full name, email, phone, national ID, and employee ID.</p></div></div>
            <div class="step"><div class="step-body"><h4>Create User Account</h4><p>A user account is created automatically with the teacher role, allowing portal login.</p></div></div>
            <div class="step"><div class="step-body"><h4>Assign Classes & Subjects</h4><p>Use "Assign Teachers" to link the teacher to specific classes and subjects they teach.</p></div></div>
        </div>
    </div>

    <div class="doc-card green">
        <h3 class="doc-h3"><span class="material-icons" style="color:#2e7d32;">assignment</span> Teacher Subject Assignments</h3>
        <p class="doc-p">Use <code class="url-code">assign_teachers_quick.php</code> for quick bulk assignment. Each teacher can be assigned to multiple classes and subjects. The teacher portal then only shows classes and students they are assigned to.</p>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     SECTION 7 — PARENTS
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="doc-section" id="parents">
    <h2 class="doc-h1"><span class="material-icons" style="color:#0d47a1;">family_restroom</span> 7. Parent Management</h2>

    <p class="doc-p">Manage parents via <code class="url-code">parents.php</code>. Parents are linked to students through the student_parents table.</p>

    <div class="doc-card">
        <h3 class="doc-h3"><span class="material-icons" style="color:#1976d2;">send</span> Sending SMS to Parents</h3>
        <ul>
            <li class="doc-li"><strong>General Message</strong> — Select parents, type a message, click Send SMS</li>
            <li class="doc-li"><strong>Fee Reminder</strong> — Automatically generates a message with outstanding balance</li>
            <li class="doc-li"><strong>Exam Report</strong> — Sends exam scores summary per child</li>
        </ul>
        <div class="doc-note info"><span class="material-icons">info</span>
            The system checks SMS credits before sending. If balance is 0, sending is blocked. Recharge via Superadmin → SMS Management.
        </div>
    </div>

    <div class="doc-card green">
        <h3 class="doc-h3"><span class="material-icons" style="color:#2e7d32;">visibility</span> What Parents Can See</h3>
        <ul>
            <li class="doc-li">Children's exam results and report cards</li>
            <li class="doc-li">Attendance records per child</li>
            <li class="doc-li">Fee balance and payment history</li>
            <li class="doc-li">Homework and assignments</li>
            <li class="doc-li">School announcements</li>
            <li class="doc-li">Chat with class teacher</li>
            <li class="doc-li">Make fee payments via M-Pesa</li>
        </ul>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     SECTION 8 — CLASSES & GRADES
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="doc-section" id="classes">
    <h2 class="doc-h1"><span class="material-icons" style="color:#0d47a1;">class</span> 8. Classes & Grades (CBC)</h2>

    <p class="doc-p">Access via <code class="url-code">classes.php</code>. The system is built around the CBC curriculum structure.</p>

    <div class="doc-card">
        <h3 class="doc-h3"><span class="material-icons" style="color:#1976d2;">table_chart</span> CBC Grade Structure</h3>
        <ul>
            <li class="doc-li"><strong>Pre-Primary:</strong> PP1, PP2</li>
            <li class="doc-li"><strong>Lower Primary:</strong> Grade 1, 2, 3</li>
            <li class="doc-li"><strong>Upper Primary:</strong> Grade 4, 5, 6</li>
            <li class="doc-li"><strong>Junior Secondary:</strong> Grade 7, 8, 9</li>
            <li class="doc-li"><strong>Senior Secondary:</strong> Grade 10, 11, 12 (if applicable)</li>
        </ul>
    </div>

    <div class="doc-card green">
        <h3 class="doc-h3"><span class="material-icons" style="color:#2e7d32;">account_tree</span> Tabs in Classes Management</h3>
        <ul>
            <li class="doc-li"><strong>Grades Management</strong> — Add/edit CBC grade levels</li>
            <li class="doc-li"><strong>Streams Management</strong> — Add streams (e.g., East, West, North)</li>
            <li class="doc-li"><strong>Create Classes</strong> — Combine a grade + stream to form a class (e.g., Grade 5 East)</li>
            <li class="doc-li"><strong>Student Promotion</strong> — Promote entire grade to the next level</li>
        </ul>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     SECTION 9 — EXAMS & RESULTS
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="doc-section" id="exams">
    <h2 class="doc-h1"><span class="material-icons" style="color:#0d47a1;">quiz</span> 9. Exams & Results</h2>

    <div class="doc-card">
        <h3 class="doc-h3"><span class="material-icons" style="color:#1976d2;">add_circle</span> Creating an Exam</h3>
        <div class="steps">
            <div class="step"><div class="step-body"><h4>Go to Exams</h4><p>Navigate to <code class="url-code">new_exams.php</code> or <code class="url-code">exams.php</code>.</p></div></div>
            <div class="step"><div class="step-body"><h4>Create Exam</h4><p>Set exam name (e.g., Term 1 Exam 2026), type (CAT, End Term, Mid Term), academic year, and term.</p></div></div>
            <div class="step"><div class="step-body"><h4>Configure Subjects</h4><p>Set maximum marks for each subject per grade. Use <code class="url-code">configure_exam.php</code> for advanced configuration.</p></div></div>
            <div class="step"><div class="step-body"><h4>Enter Marks</h4><p>Teachers enter marks via <code class="url-code">grades.php</code> (teacher portal) or admin enters via the exam page.</p></div></div>
            <div class="step"><div class="step-body"><h4>Publish Results</h4><p>Use <code class="url-code">publish_exam_results.php</code> to make results visible to parents and students.</p></div></div>
        </div>
    </div>

    <div class="doc-card green">
        <h3 class="doc-h3"><span class="material-icons" style="color:#2e7d32;">print</span> Result Reports & Printouts</h3>
        <table class="url-table" style="margin-top:8px;">
            <thead><tr><th>Report</th><th>File</th></tr></thead>
            <tbody>
                <tr><td>Individual Report Card</td><td><span class="url-code">print_report_card.php</span></td></tr>
                <tr><td>Bulk Report Cards (all class)</td><td><span class="url-code">print_all_reports.php</span></td></tr>
                <tr><td>Merit List (class ranking)</td><td><span class="url-code">print_merit_list.php</span></td></tr>
                <tr><td>Subject Analysis</td><td><span class="url-code">print_subject_analysis.php</span></td></tr>
                <tr><td>Exam Results (printable)</td><td><span class="url-code">print_exam_results.php</span></td></tr>
                <tr><td>Progress Report</td><td><span class="url-code">print_progress_report.php</span></td></tr>
                <tr><td>Grade Report</td><td><span class="url-code">print_grade_report.php</span></td></tr>
                <tr><td>Student Transcript</td><td><span class="url-code">print_transcript.php</span></td></tr>
                <tr><td>Bulk Transcripts</td><td><span class="url-code">print_bulk_transcripts.php</span></td></tr>
            </tbody>
        </table>
    </div>

    <div class="doc-card orange">
        <h3 class="doc-h3"><span class="material-icons" style="color:#f57c00;">analytics</span> Exam Analytics</h3>
        <p class="doc-p"><code class="url-code">exam_analytics.php</code> — Shows class-wide performance charts, subject pass rates, top performers, and grade distribution. Useful for identifying students who need extra support.</p>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     SECTION 10 — FINANCE
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="doc-section" id="finance">
    <h2 class="doc-h1"><span class="material-icons" style="color:#0d47a1;">account_balance_wallet</span> 10. Finance & Fee Management</h2>

    <div class="doc-note warning">
        <span class="material-icons">lock</span>
        The Finance module is protected by an access key. Default key: <strong>FINANCE2026</strong>. Change this in <code class="url-code">config/finance_config.php</code>.
    </div>

    <div class="doc-card">
        <h3 class="doc-h3"><span class="material-icons" style="color:#1976d2;">list_alt</span> Fee Structure Setup</h3>
        <div class="steps">
            <div class="step"><div class="step-body"><h4>Define Fee Components</h4><p>Go to <code class="url-code">manage_fee_components.php</code> — add items like Tuition, Activity Fee, Meals, etc.</p></div></div>
            <div class="step"><div class="step-body"><h4>Set Amounts per Grade</h4><p>Use <code class="url-code">finance.php</code> to assign fee amounts per class/grade per term.</p></div></div>
            <div class="step"><div class="step-body"><h4>Download Fee Structure</h4><p><code class="url-code">download_fee_structure.php</code> — generates a printable PDF of the fee structure.</p></div></div>
        </div>
    </div>

    <div class="doc-card green">
        <h3 class="doc-h3"><span class="material-icons" style="color:#2e7d32;">payment</span> Fee Collection & Payments</h3>
        <ul>
            <li class="doc-li"><strong>Record Payment</strong> — Enter cash/bank payments against a student's account</li>
            <li class="doc-li"><strong>M-Pesa Integration</strong> — Online payment via PayHero gateway (<code class="url-code">process_payment.php</code>)</li>
            <li class="doc-li"><strong>Download Receipt</strong> — <code class="url-code">download_receipt.php</code> / <code class="url-code">print_receipt.php</code></li>
            <li class="doc-li"><strong>Fee Statements</strong> — Per-student statement of account (<code class="url-code">fee_statements.php</code>)</li>
            <li class="doc-li"><strong>Bulk Statements</strong> — Print all students' statements at once (<code class="url-code">print_bulk_fee_statements.php</code>)</li>
            <li class="doc-li"><strong>Fee Balances Report</strong> — Who owes what (<code class="url-code">print_fee_balances.php</code>)</li>
        </ul>
    </div>

    <div class="doc-card orange">
        <h3 class="doc-h3"><span class="material-icons" style="color:#f57c00;">forward</span> Balance Carry-Forward</h3>
        <p class="doc-p">At the end of each term, outstanding balances can be carried forward to the next term using <code class="url-code">carry_forward_balances.php</code>. This ensures unpaid amounts roll over automatically.</p>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     SECTION 11 — ATTENDANCE
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="doc-section" id="attendance">
    <h2 class="doc-h1"><span class="material-icons" style="color:#0d47a1;">how_to_reg</span> 11. Attendance</h2>

    <div class="doc-card">
        <h3 class="doc-h3"><span class="material-icons" style="color:#1976d2;">edit</span> Marking Attendance (Teacher)</h3>
        <p class="doc-p">Teachers mark daily attendance via <code class="url-code">mark_attendance.php</code> in their portal. They select a class, then mark each student as Present, Absent, or Late. Attendance is recorded with the date automatically.</p>
    </div>

    <div class="doc-card green">
        <h3 class="doc-h3"><span class="material-icons" style="color:#2e7d32;">bar_chart</span> Attendance Reports</h3>
        <ul>
            <li class="doc-li"><code class="url-code">all_attendance.php</code> — Admin view of all attendance records with filters</li>
            <li class="doc-li"><code class="url-code">student_attendance.php</code> — Per-student detailed attendance history</li>
            <li class="doc-li"><code class="url-code">print_attendance.php</code> — Printable attendance register per class</li>
            <li class="doc-li"><code class="url-code">print_class_register.php</code> — Class register printout</li>
        </ul>
        <div class="doc-note info"><span class="material-icons">info</span>Parents can view their child's attendance in the Parent Portal under the Attendance section.</div>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     SECTION 12 — TIMETABLE
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="doc-section" id="timetable">
    <h2 class="doc-h1"><span class="material-icons" style="color:#0d47a1;">schedule</span> 12. Timetable</h2>

    <div class="doc-card">
        <h3 class="doc-h3"><span class="material-icons" style="color:#1976d2;">table_view</span> Creating a Timetable</h3>
        <p class="doc-p">Go to <code class="url-code">timetable.php</code>. Select a class, then assign subjects to time slots for each day of the week. The timetable is visible to teachers in their portal and can be printed.</p>
        <ul>
            <li class="doc-li"><code class="url-code">print_timetable.php</code> — Print a class timetable</li>
            <li class="doc-li"><code class="url-code">my_timetable.php</code> — Teacher's personal timetable view</li>
            <li class="doc-li"><code class="url-code">api_timetable.php</code> — JSON API for mobile app access</li>
        </ul>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     SECTION 13 — SMS & COMMUNICATION
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="doc-section" id="sms">
    <h2 class="doc-h1"><span class="material-icons" style="color:#0d47a1;">sms</span> 13. SMS & Communication</h2>

    <p class="doc-p">The system uses <strong>BlessedTexts</strong> as the SMS provider. Credits are purchased centrally by the system administrator and distributed to schools.</p>

    <div class="doc-card">
        <h3 class="doc-h3"><span class="material-icons" style="color:#1976d2;">send</span> Bulk SMS (<code class="url-code">sms.php</code>)</h3>
        <ul>
            <li class="doc-li"><strong>Manual Numbers</strong> — Paste comma-separated phone numbers</li>
            <li class="doc-li"><strong>All Teachers</strong> — Send to entire teaching staff</li>
            <li class="doc-li"><strong>All Parents</strong> — Send to all registered parents</li>
            <li class="doc-li"><strong>Students by Grade</strong> — Target a specific class</li>
            <li class="doc-li"><strong>Students by Stream</strong> — Target a specific stream</li>
        </ul>
    </div>

    <div class="doc-card green">
        <h3 class="doc-h3"><span class="material-icons" style="color:#2e7d32;">account_balance_wallet</span> SMS Credits</h3>
        <ul>
            <li class="doc-li">Credits are stored in <code>school_settings.school_sms_balance</code></li>
            <li class="doc-li">1 credit = 1 SMS to 1 recipient</li>
            <li class="doc-li">Credits are deducted only on successful API send</li>
            <li class="doc-li">Recharge via <strong>Superadmin Panel → SMS Management</strong></li>
            <li class="doc-li">View balance on dashboard and SMS page</li>
        </ul>
    </div>

    <div class="doc-card orange">
        <h3 class="doc-h3"><span class="material-icons" style="color:#f57c00;">notifications_active</span> Daily Backup Reminder SMS</h3>
        <p class="doc-p">Configure in <code class="url-code">backup_settings.php</code>. Enable the toggle, enter your phone number, set the morning send time. Every morning at the configured time, an SMS is sent reminding the admin to create a backup.</p>
    </div>

    <div class="doc-card teal">
        <h3 class="doc-h3"><span class="material-icons" style="color:#00695c;">chat</span> Teacher–Parent Chat</h3>
        <p class="doc-p">Teachers and parents can exchange messages via the in-app chat (<code class="url-code">teacher_parent_chat.php</code> / <code class="url-code">parent_chat.php</code>). This is separate from SMS and uses no credits.</p>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     SECTION 14 — REPORTS
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="doc-section" id="reports">
    <h2 class="doc-h1"><span class="material-icons" style="color:#0d47a1;">assessment</span> 14. Reports & Printouts</h2>

    <p class="doc-p">All printout files open a print-optimised page. Use browser Print (Ctrl+P) or Save as PDF.</p>

    <div class="doc-card">
        <h3 class="doc-h3"><span class="material-icons" style="color:#1976d2;">school</span> Academic Reports</h3>
        <table class="url-table">
            <thead><tr><th>Report</th><th>Description</th></tr></thead>
            <tbody>
                <tr><td>Report Card</td><td>Individual student's full subject marks, grades, and teacher remarks</td></tr>
                <tr><td>Bulk Report Cards</td><td>All students in a class printed at once</td></tr>
                <tr><td>Merit List</td><td>Class ranking from 1st to last based on total marks</td></tr>
                <tr><td>Subject Analysis</td><td>Pass/fail rate, average, min, max per subject</td></tr>
                <tr><td>Transcript</td><td>Full academic history across all terms/years</td></tr>
                <tr><td>Progress Report</td><td>Term-on-term performance comparison</td></tr>
            </tbody>
        </table>
    </div>

    <div class="doc-card green">
        <h3 class="doc-h3"><span class="material-icons" style="color:#2e7d32;">account_balance_wallet</span> Finance Reports</h3>
        <table class="url-table">
            <thead><tr><th>Report</th><th>Description</th></tr></thead>
            <tbody>
                <tr><td>Fee Statement</td><td>Individual student account with all payments and balances</td></tr>
                <tr><td>Bulk Fee Statements</td><td>All students' statements for a class or entire school</td></tr>
                <tr><td>Fee Balance Report</td><td>Who owes fees — sorted by balance amount</td></tr>
                <tr><td>Fee Structure</td><td>Published fee breakdown per term/grade</td></tr>
                <tr><td>Payment Receipt</td><td>Official receipt for a specific payment</td></tr>
            </tbody>
        </table>
    </div>

    <div class="doc-card orange">
        <h3 class="doc-h3"><span class="material-icons" style="color:#f57c00;">how_to_reg</span> Attendance Reports</h3>
        <table class="url-table">
            <thead><tr><th>Report</th><th>Description</th></tr></thead>
            <tbody>
                <tr><td>Class Register</td><td>Printable daily/weekly attendance register per class</td></tr>
                <tr><td>Student Attendance</td><td>Individual student's monthly attendance summary</td></tr>
                <tr><td>All Attendance</td><td>School-wide attendance overview with filters</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     SECTION 15 — SETTINGS
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="doc-section" id="settings">
    <h2 class="doc-h1"><span class="material-icons" style="color:#0d47a1;">settings</span> 15. Settings & Configuration</h2>

    <div class="doc-card">
        <h3 class="doc-h3"><span class="material-icons" style="color:#1976d2;">business</span> School Settings (<code class="url-code">settings.php</code>)</h3>
        <ul>
            <li class="doc-li">School name, motto, email, phone, address</li>
            <li class="doc-li">School logo and principal signature (used on report cards)</li>
            <li class="doc-li">Academic year and current term</li>
            <li class="doc-li">Currency and timezone</li>
        </ul>
    </div>

    <div class="doc-card green">
        <h3 class="doc-h3"><span class="material-icons" style="color:#2e7d32;">date_range</span> Academic Configuration (<code class="url-code">academic_configuration.php</code>)</h3>
        <p class="doc-p">Set up academic years, terms, and their start/end dates. The system uses this to associate exams, fees, and attendance with the correct period.</p>
    </div>

    <div class="doc-card orange">
        <h3 class="doc-h3"><span class="material-icons" style="color:#f57c00;">payment</span> Payment Settings (<code class="url-code">payment_settings.php</code>)</h3>
        <p class="doc-p">Configure M-Pesa Paybill number, account number format, and PayHero API credentials for online fee payment processing.</p>
    </div>

    <div class="doc-card purple">
        <h3 class="doc-h3"><span class="material-icons" style="color:#6a1b9a;">lock</span> Finance Access Key</h3>
        <p class="doc-p">The finance module requires a separate access key for security. Default: <strong>FINANCE2026</strong>. To change it, edit <code class="url-code">config/finance_config.php</code> and update the <code>FINANCE_ACCESS_KEY</code> constant. Access expires after 1 hour of inactivity.</p>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     SECTION 16 — BACKUP
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="doc-section" id="backup">
    <h2 class="doc-h1"><span class="material-icons" style="color:#0d47a1;">backup</span> 16. Backup & Recovery</h2>

    <div class="doc-note danger">
        <span class="material-icons">warning</span>
        Always back up before: student promotions, bulk fee changes, restoring a backup, or system updates.
    </div>

    <div class="doc-card">
        <h3 class="doc-h3"><span class="material-icons" style="color:#1976d2;">save</span> Creating a Backup</h3>
        <div class="steps">
            <div class="step"><div class="step-body"><h4>Go to Backup</h4><p>Sidebar → System &amp; Data → Backup, or click "Backup Now" on the dashboard orange banner.</p></div></div>
            <div class="step"><div class="step-body"><h4>Click "Create Backup Now"</h4><p>A full database dump is generated including all tables and data.</p></div></div>
            <div class="step"><div class="step-body"><h4>Download the file</h4><p>Download the .backup file and store it off-server (USB drive, cloud storage, email it to yourself).</p></div></div>
        </div>
        <p class="doc-p">Backup files are stored in <code class="url-code">backups/</code> folder. They are named <code>backup_YYYY-MM-DD_HH-MM-SS.backup</code>.</p>
    </div>

    <div class="doc-card green">
        <h3 class="doc-h3"><span class="material-icons" style="color:#2e7d32;">restore</span> Restoring a Backup</h3>
        <p class="doc-p">Go to <code class="url-code">backup_settings.php</code>, find the backup in the list, and click Restore. You must confirm twice. Restoring replaces ALL current data — this cannot be undone.</p>
    </div>

    <div class="doc-card orange">
        <h3 class="doc-h3"><span class="material-icons" style="color:#f57c00;">alarm</span> Automatic Daily Reminder</h3>
        <p class="doc-p">Configure in <code class="url-code">backup_settings.php</code>:</p>
        <ul>
            <li class="doc-li">Enable the SMS toggle</li>
            <li class="doc-li">Enter the admin's phone number</li>
            <li class="doc-li">Set the morning send time (e.g., 7:00 AM)</li>
            <li class="doc-li">An SMS is sent each morning reminding you to back up</li>
            <li class="doc-li">An in-app banner also shows on the dashboard if no backup today</li>
        </ul>
        <p class="doc-p">For fully automatic SMS without opening the system, schedule this via Windows Task Scheduler:</p>
        <code style="display:block;background:#263238;color:#80cbc4;padding:10px 14px;border-radius:4px;font-size:12px;margin-top:8px;">
            php C:\xampp\htdocs\schoolmanagementsystem\sms\daily_backup_check.php
        </code>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     SECTION 17 — TEACHER PORTAL
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="doc-section" id="teacher-portal">
    <h2 class="doc-h1"><span class="material-icons" style="color:#6a1b9a;">cast_for_education</span> 17. Teacher Portal</h2>

    <p class="doc-p">Teachers log in at <code class="url-code">teacher_login.php</code>. The portal is mobile-optimised with a bottom navigation bar.</p>

    <div class="feat-grid">
        <div class="feat-card">
            <span class="material-icons" style="color:#673ab7;">dashboard</span>
            <div><h4>Dashboard</h4><p>Overview of assigned classes, students, subjects, and recent activity</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#673ab7;">class</span>
            <div><h4>My Classes</h4><p>All classes assigned to this teacher with student counts</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#673ab7;">groups</span>
            <div><h4>My Students</h4><p>Students across all assigned classes</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#673ab7;">how_to_reg</span>
            <div><h4>Mark Attendance</h4><p>Select a class and mark daily attendance</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#673ab7;">star</span>
            <div><h4>Enter Grades</h4><p>Enter exam marks for students in assigned subjects</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#673ab7;">assignment</span>
            <div><h4>Homework</h4><p>Create and manage homework assignments</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#673ab7;">schedule</span>
            <div><h4>My Timetable</h4><p>View personal teaching schedule</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#673ab7;">chat</span>
            <div><h4>Parent Chat</h4><p>Direct messaging with parents of students</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#673ab7;">campaign</span>
            <div><h4>Post Notification</h4><p>Send class announcements to parents</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#673ab7;">analytics</span>
            <div><h4>Teacher Analytics</h4><p>View class performance statistics and trends</p></div>
        </div>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     SECTION 18 — PARENT PORTAL
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="doc-section" id="parent-portal">
    <h2 class="doc-h1"><span class="material-icons" style="color:#f57c00;">person</span> 18. Parent Portal</h2>

    <p class="doc-p">Parents log in at <code class="url-code">parent_login.php</code>. The portal is mobile-first with a bottom navigation bar.</p>

    <div class="feat-grid">
        <div class="feat-card">
            <span class="material-icons" style="color:#ff9800;">home</span>
            <div><h4>Dashboard</h4><p>Children overview, recent activities, quick stats</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#ff9800;">groups</span>
            <div><h4>My Children</h4><p>Profile cards for all linked children</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#ff9800;">assessment</span>
            <div><h4>Exam Results</h4><p>View published exam results and report cards for each child</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#ff9800;">how_to_reg</span>
            <div><h4>Attendance</h4><p>Attendance history, present/absent days per month</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#ff9800;">account_balance_wallet</span>
            <div><h4>Fee Statements</h4><p>Outstanding balance, payment history, make payment via M-Pesa</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#ff9800;">assignment</span>
            <div><h4>Assignments</h4><p>Homework assigned by teachers for each child</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#ff9800;">chat</span>
            <div><h4>Chat with Teacher</h4><p>Message the class teacher directly in-app</p></div>
        </div>
        <div class="feat-card">
            <span class="material-icons" style="color:#ff9800;">campaign</span>
            <div><h4>Announcements</h4><p>School notices and class-specific announcements</p></div>
        </div>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     SECTION 19 — SUPER ADMIN PANEL
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="doc-section" id="superadmin">
    <h2 class="doc-h1"><span class="material-icons" style="color:#0d47a1;">admin_panel_settings</span> 19. Super Admin Panel</h2>

    <p class="doc-p">The superadmin panel (<code class="url-code">/superadmin/</code>) is a separate portal for managing the entire platform across all schools.</p>

    <div class="doc-card">
        <h3 class="doc-h3"><span class="material-icons" style="color:#1976d2;">business</span> School Management</h3>
        <ul>
            <li class="doc-li"><strong>All Schools</strong> — List of all registered schools with status</li>
            <li class="doc-li"><strong>Register School</strong> — Add a new school, generate activation key</li>
            <li class="doc-li"><strong>Activate/Suspend</strong> — Control school access</li>
        </ul>
    </div>

    <div class="doc-card green">
        <h3 class="doc-h3"><span class="material-icons" style="color:#2e7d32;">account_balance_wallet</span> SMS Management</h3>
        <ul>
            <li class="doc-li"><strong>View Balances</strong> — See SMS credits for each school</li>
            <li class="doc-li"><strong>Recharge</strong> — Add credits to any school's balance</li>
            <li class="doc-li"><strong>Deduct</strong> — Remove credits from a school's balance</li>
            <li class="doc-li"><strong>Reset to Zero</strong> — Clear a school's SMS balance (requires typing RESET)</li>
        </ul>
    </div>

    <div class="doc-card orange">
        <h3 class="doc-h3"><span class="material-icons" style="color:#f57c00;">api</span> API Configuration</h3>
        <ul>
            <li class="doc-li"><strong>SMS API</strong> — BlessedTexts API key and sender ID</li>
            <li class="doc-li"><strong>Payment API</strong> — PayHero credentials for M-Pesa</li>
        </ul>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     SECTION 20 — PWA
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="doc-section" id="pwa">
    <h2 class="doc-h1"><span class="material-icons" style="color:#0d47a1;">install_mobile</span> 20. PWA — Install on Any Device</h2>

    <p class="doc-p">All three portals (Admin, Teacher, Parent) are <strong>Progressive Web Apps</strong>. They can be installed on any device for an app-like experience — no App Store needed.</p>

    <div class="doc-card">
        <h3 class="doc-h3"><span class="material-icons" style="color:#1976d2;">android</span> Install on Android</h3>
        <div class="steps">
            <div class="step"><div class="step-body"><h4>Open in Chrome</h4><p>Visit the portal URL in Chrome on your Android phone.</p></div></div>
            <div class="step"><div class="step-body"><h4>Tap the Install banner</h4><p>An "Install App" banner appears at the bottom — tap Install.</p></div></div>
            <div class="step"><div class="step-body"><h4>Find on home screen</h4><p>The app icon appears on your home screen like a native app.</p></div></div>
        </div>
    </div>

    <div class="doc-card green">
        <h3 class="doc-h3"><span class="material-icons" style="color:#2e7d32;">apple</span> Install on iPhone (iOS)</h3>
        <div class="steps">
            <div class="step"><div class="step-body"><h4>Open in Safari</h4><p>Visit the portal URL in Safari (must use Safari on iOS).</p></div></div>
            <div class="step"><div class="step-body"><h4>Tap Share → Add to Home Screen</h4><p>Tap the share icon at the bottom, then "Add to Home Screen".</p></div></div>
            <div class="step"><div class="step-body"><h4>Confirm</h4><p>Tap Add — the app icon appears on your home screen.</p></div></div>
        </div>
    </div>

    <div class="doc-card orange">
        <h3 class="doc-h3"><span class="material-icons" style="color:#f57c00;">computer</span> Install on Desktop (Windows/Mac)</h3>
        <p class="doc-p">In Chrome or Edge, look for the install icon (⊕) in the address bar, or click the "Install App" button on the dashboard. The app opens in its own window without the browser chrome.</p>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     SECTION 21 — SECURITY
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="doc-section" id="security">
    <h2 class="doc-h1"><span class="material-icons" style="color:#0d47a1;">security</span> 21. Security</h2>

    <div class="doc-card">
        <h3 class="doc-h3"><span class="material-icons" style="color:#1976d2;">lock</span> Access Control</h3>
        <ul>
            <li class="doc-li">Every page checks session role before loading — unauthorised access redirects to login</li>
            <li class="doc-li">Finance module requires a separate access key (valid 1 hour)</li>
            <li class="doc-li">All database queries use parameterised statements (no SQL injection)</li>
            <li class="doc-li">Passwords are hashed using PHP's <code>password_hash()</code></li>
        </ul>
    </div>

    <div class="doc-card orange">
        <h3 class="doc-h3"><span class="material-icons" style="color:#f57c00;">vpn_key</span> Changing the Finance Key</h3>
        <p class="doc-p">Edit <code class="url-code">config/finance_config.php</code> and change the line:</p>
        <code style="display:block;background:#263238;color:#80cbc4;padding:10px 14px;border-radius:4px;font-size:12px;margin-top:6px;">
            define('FINANCE_ACCESS_KEY', 'YOUR_NEW_KEY_HERE');
        </code>
    </div>

    <div class="doc-card red">
        <h3 class="doc-h3"><span class="material-icons" style="color:#c62828;">warning</span> Security Best Practices</h3>
        <ul>
            <li class="doc-li">Delete all <code>add_*.php</code>, <code>fix_*.php</code>, <code>setup_*.php</code>, and migration scripts after running them</li>
            <li class="doc-li">Delete <code>add_backup_settings_columns.php</code> after running it</li>
            <li class="doc-li">Back up the <code>.env</code> file securely — it contains database credentials</li>
            <li class="doc-li">Do not expose the <code>backups/</code> folder publicly on a live server</li>
            <li class="doc-li">Change default passwords after initial setup</li>
        </ul>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════════════════════
     SECTION 22 — TROUBLESHOOTING
     ═══════════════════════════════════════════════════════════════════════ -->
<div class="doc-section" id="troubleshoot">
    <h2 class="doc-h1"><span class="material-icons" style="color:#0d47a1;">build</span> 22. Troubleshooting</h2>

    <table class="url-table">
        <thead><tr><th>Problem</th><th>Solution</th></tr></thead>
        <tbody>
            <tr>
                <td>SMS credits show 0 but I just recharged</td>
                <td>Recharge is done from the <strong>Superadmin Panel → SMS Management</strong>, not from within the school system. Check that the correct school database was selected when recharging.</td>
            </tr>
            <tr>
                <td>Students went to Alumni after promotion</td>
                <td>This happens when promoting the <em>highest</em> grade and no higher grade exists. Create the next grade level first (e.g., create Grade 10) before promoting Grade 9.</td>
            </tr>
            <tr>
                <td>"Database connection failed"</td>
                <td>Check the <code>.env</code> file — verify DB_HOST, DB_USER, DB_PASS, DB_NAME are correct. Ensure MySQL is running in XAMPP.</td>
            </tr>
            <tr>
                <td>Backup file is empty</td>
                <td>Ensure <code>mysqldump</code> is in your system PATH. On XAMPP: add <code>C:\xampp\mysql\bin</code> to Windows Environment Variables → PATH.</td>
            </tr>
            <tr>
                <td>Finance module access key not working</td>
                <td>Use the default key <strong>FINANCE2026</strong>. If changed, check <code>config/finance_config.php</code>. Clear browser cookies to reset the session.</td>
            </tr>
            <tr>
                <td>PWA Install button not showing</td>
                <td>Must be accessed via HTTPS on a live server, or via localhost in Chrome. Safari on iOS shows Add to Home Screen manually via the Share menu.</td>
            </tr>
            <tr>
                <td>Teacher can't see students</td>
                <td>The teacher has no class/subject assignments. Go to <strong>Assign Teachers</strong> and assign the teacher to their classes and subjects.</td>
            </tr>
            <tr>
                <td>Parent can't see results</td>
                <td>Results must be published first. Go to Exams → <strong>Publish Results</strong> to make them visible in the parent portal.</td>
            </tr>
            <tr>
                <td>M-Pesa payment not reflecting</td>
                <td>Check PayHero API credentials in Payment Settings. Ensure the callback URL is accessible from the internet. Check <code>payment_callback.php</code> error logs.</td>
            </tr>
        </tbody>
    </table>

    <div class="doc-note success" style="margin-top:20px;">
        <span class="material-icons">support_agent</span>
        <div>
            <strong>Need support?</strong> Contact the system administrator:<br>
            📞 <?php echo htmlspecialchars($school['school_phone'] ?? ''); ?>
            &nbsp;&nbsp;✉️ <?php echo htmlspecialchars($school['school_email'] ?? ''); ?>
        </div>
    </div>
</div>

<!-- Footer -->
<div style="margin-top:40px;padding:20px;background:#e8eaf6;border-radius:8px;text-align:center;font-size:13px;color:#3949ab;">
    <strong><?php echo htmlspecialchars($school['school_name'] ?? 'School Management System'); ?></strong>
    — System Documentation &nbsp;·&nbsp; Generated <?php echo date('d F Y'); ?>
    &nbsp;·&nbsp; <a href="super_admin_dashboard.php" style="color:#1565c0;">Back to Dashboard</a>
</div>

</div><!-- /doc-content -->
</div><!-- /doc-page -->

<script>
// Highlight active sidebar link based on scroll position
const sections = document.querySelectorAll('.doc-section');
const navLinks  = document.querySelectorAll('.doc-sidebar nav a[href^="#"]');

function updateActive() {
    let current = '';
    sections.forEach(sec => {
        if (window.scrollY >= sec.offsetTop - 60) current = '#' + sec.id;
    });
    navLinks.forEach(a => {
        a.classList.toggle('active', a.getAttribute('href') === current);
    });
}

// Use content area scroll if sidebar is sticky
document.querySelector('.doc-content')?.addEventListener('scroll', function() {
    let current = '';
    sections.forEach(sec => {
        if (this.scrollTop >= sec.offsetTop - 60) current = '#' + sec.id;
    });
    navLinks.forEach(a => {
        a.classList.toggle('active', a.getAttribute('href') === current);
    });
});

window.addEventListener('scroll', updateActive);
updateActive();
</script>

<?php include 'includes/footer.php'; ?>
