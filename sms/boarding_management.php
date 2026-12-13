<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Check if user is logged in and is super admin
requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

if (!$db) {
    die("Database connection failed!");
}

// Handle form submissions
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_hostel':
                $hostel_name = sanitize($_POST['hostel_name']);
                $hostel_type = sanitize($_POST['hostel_type']);
                $capacity = (int)$_POST['capacity'];
                $description = sanitize($_POST['description']);
                
                try {
                    $stmt = $db->prepare("INSERT INTO hostels (hostel_name, hostel_type, capacity, description, status) VALUES (?, ?, ?, ?, 'active')");
                    $stmt->execute([$hostel_name, $hostel_type, $capacity, $description]);
                    
                    $message = "Hostel '$hostel_name' added successfully!";
                    $message_type = 'success';
                } catch (Exception $e) {
                    $message = "Error adding hostel: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'update_hostel':
                $hostel_id = (int)$_POST['hostel_id'];
                $hostel_name = sanitize($_POST['hostel_name']);
                $hostel_type = sanitize($_POST['hostel_type']);
                $capacity = (int)$_POST['capacity'];
                $description = sanitize($_POST['description']);
                $status = sanitize($_POST['status']);
                
                try {
                    $stmt = $db->prepare("UPDATE hostels SET hostel_name = ?, hostel_type = ?, capacity = ?, description = ?, status = ? WHERE id = ?");
                    $stmt->execute([$hostel_name, $hostel_type, $capacity, $description, $status, $hostel_id]);
                    
                    $message = "Hostel updated successfully!";
                    $message_type = 'success';
                } catch (Exception $e) {
                    $message = "Error updating hostel: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'delete_hostel':
                $hostel_id = (int)$_POST['hostel_id'];
                
                try {
                    $stmt = $db->prepare("DELETE FROM hostels WHERE id = ?");
                    $stmt->execute([$hostel_id]);
                    
                    $message = "Hostel deleted successfully!";
                    $message_type = 'success';
                } catch (Exception $e) {
                    $message = "Error deleting hostel: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;

                
            case 'assign_student':
                $student_id = (int)$_POST['student_id'];
                $hostel_id = (int)$_POST['hostel_id'];
                $room_number = sanitize($_POST['room_number']);
                $bed_number = sanitize($_POST['bed_number']);
                $start_date = sanitize($_POST['start_date']);
                
                try {
                    // Check if student already assigned
                    $stmt = $db->prepare("SELECT COUNT(*) FROM boarding_assignments WHERE student_id = ? AND status = 'active'");
                    $stmt->execute([$student_id]);
                    if ($stmt->fetchColumn() > 0) {
                        $message = "Student is already assigned to a hostel!";
                        $message_type = 'error';
                        break;
                    }
                    
                    $stmt = $db->prepare("INSERT INTO boarding_assignments (student_id, hostel_id, room_number, bed_number, start_date, status) VALUES (?, ?, ?, ?, ?, 'active')");
                    $stmt->execute([$student_id, $hostel_id, $room_number, $bed_number, $start_date]);
                    
                    $message = "Student assigned to hostel successfully!";
                    $message_type = 'success';
                } catch (Exception $e) {
                    $message = "Error assigning student: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'end_assignment':
                $assignment_id = (int)$_POST['assignment_id'];
                $end_date = date('Y-m-d');
                
                try {
                    $stmt = $db->prepare("UPDATE boarding_assignments SET status = 'inactive', end_date = ? WHERE id = ?");
                    $stmt->execute([$end_date, $assignment_id]);
                    
                    $message = "Assignment ended successfully!";
                    $message_type = 'success';
                } catch (Exception $e) {
                    $message = "Error ending assignment: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
        }
    }
}

// Get all hostels
try {
    $hostels_query = "SELECT h.*, 
                             COUNT(DISTINCT ba.student_id) as current_occupancy
                      FROM hostels h
                      LEFT JOIN boarding_assignments ba ON h.id = ba.hostel_id AND ba.status = 'active'
                      GROUP BY h.id
                      ORDER BY h.hostel_type, h.hostel_name";
    $hostels = $db->query($hostels_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $hostels = [];
}

// Get all boarding assignments
try {
    $assignments_query = "SELECT ba.*, 
                                 s.first_name, s.last_name, s.admission_number,
                                 c.class_name,
                                 h.hostel_name, h.hostel_type
                          FROM boarding_assignments ba
                          INNER JOIN students s ON ba.student_id = s.id
                          LEFT JOIN classes c ON s.class_id = c.id
                          INNER JOIN hostels h ON ba.hostel_id = h.id
                          WHERE ba.status = 'active'
                          ORDER BY h.hostel_name, ba.room_number, ba.bed_number";
    $assignments = $db->query($assignments_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $assignments = [];
}

// Get all boarding students for assignment (not day scholars)
try {
    $students_query = "SELECT s.id, s.admission_number, s.first_name, s.last_name, 
                              c.class_name, c.grade_level
                       FROM students s
                       LEFT JOIN classes c ON s.class_id = c.id
                       WHERE s.status = 'active' AND s.student_type = 'Boarding'
                       ORDER BY c.grade_level, s.first_name, s.last_name";
    $students = $db->query($students_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $students = [];
}

// Get all grades for filter
try {
    $grades = $db->query("SELECT DISTINCT grade_number, grade_name FROM cbc_grades ORDER BY grade_number")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $grades = [];
}

// Summary figures
$total_capacity   = array_sum(array_column($hostels, 'capacity'));
$total_occupancy  = array_sum(array_column($hostels, 'current_occupancy'));
$boys_hostels     = array_filter($hostels, function ($h) { return $h['hostel_type'] == 'boys'; });
$girls_hostels    = array_filter($hostels, function ($h) { return $h['hostel_type'] == 'girls'; });
$boys_occupancy   = array_sum(array_column($boys_hostels, 'current_occupancy'));
$girls_occupancy  = array_sum(array_column($girls_hostels, 'current_occupancy'));
$boys_capacity    = array_sum(array_column($boys_hostels, 'capacity'));
$girls_capacity   = array_sum(array_column($girls_hostels, 'capacity'));
$occupancy_pct    = $total_capacity > 0 ? round(($total_occupancy / $total_capacity) * 100, 1) : 0;

// Build the grade filter from the boarding students actually listed
$student_grades = [];
foreach ($students as $s) {
    $g = trim((string)($s['grade_level'] ?? ''));
    if ($g !== '') {
        $student_grades[$g] = true;
    }
}
$grade_labels = [];
foreach ($grades as $g) {
    $grade_labels[(string)$g['grade_number']] = $g['grade_name'];
}

$page_title = "Boarding Management";
include 'includes/header.php';
?>

<style>
/* ── Boarding Management (mono theme aware) ── */
.bm-page { max-width: 1180px; }
.bm-header { display: flex; align-items: flex-end; justify-content: space-between; gap: 18px; flex-wrap: wrap; margin-bottom: 22px; }
.bm-header h1 { margin: 0; font-size: 26px; font-weight: 700; letter-spacing: -0.02em; color: var(--mono-text, #111); }
.bm-header p { margin: 6px 0 0; font-size: 13.5px; color: var(--mono-muted, #6b6b6b); }
.bm-actions { display: flex; gap: 10px; flex-wrap: wrap; }

.bm-btn { display: inline-flex; align-items: center; gap: 8px; padding: 10px 16px; border-radius: 10px; border: 1px solid var(--mono-border, #dcdcdc); background: var(--mono-surface, #fff); color: var(--mono-text, #111); font: inherit; font-size: 13.5px; font-weight: 600; line-height: 1; cursor: pointer; transition: background .18s, color .18s, border-color .18s, opacity .18s; text-decoration: none; }
.bm-btn .material-icons { font-size: 18px; }
.bm-btn:hover { background: var(--mono-hover, #eee); }
.bm-btn--primary { background: var(--mono-solid, #111) !important; color: var(--mono-on-solid, #fff) !important; border-color: var(--mono-solid, #111) !important; }
.bm-btn--primary:hover { opacity: .88; }
.bm-btn--danger { color: #c0392b; border-color: rgba(192, 57, 43, .35); }
.bm-btn--danger:hover { background: rgba(192, 57, 43, .08); }
.bm-btn--sm { padding: 7px 11px; font-size: 12.5px; border-radius: 8px; }

.bm-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; margin-bottom: 22px; }
.bm-stat { position: relative; overflow: hidden; padding: 20px 22px 18px; border: 1px solid var(--mono-border, #e6e6e6); border-radius: 14px; background: var(--mono-surface, #fff); box-shadow: var(--mono-shadow, 0 1px 2px rgba(0,0,0,.05)); }
.bm-stat::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 4px; background: var(--mono-solid, #111); opacity: .85; }
.bm-stat__lbl { font-size: 11.5px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--mono-muted, #6b6b6b); }
.bm-stat__val { margin-top: 8px; font-size: 34px; font-weight: 700; line-height: 1.12; letter-spacing: -0.02em; color: var(--mono-text, #111); }
.bm-stat__val small { font-size: 19px; font-weight: 600; color: var(--mono-muted, #8a8a8a); }
.bm-stat__sub { margin-top: 6px; font-size: 12.5px; color: var(--mono-muted, #7a7a7a); }

.bm-panel { border: 1px solid var(--mono-border, #e6e6e6); border-radius: 14px; background: var(--mono-surface, #fff); box-shadow: var(--mono-shadow, 0 1px 2px rgba(0,0,0,.05)); overflow: hidden; }
.bm-tabs { display: flex; border-bottom: 1px solid var(--mono-border, #e6e6e6); overflow-x: auto; }
.bm-tab { display: inline-flex; align-items: center; gap: 8px; padding: 14px 20px; border: 0; border-bottom: 2px solid transparent; background: transparent; color: var(--mono-muted, #6b6b6b); font: inherit; font-size: 13.5px; font-weight: 600; cursor: pointer; white-space: nowrap; transition: background .18s, color .18s; }
.bm-tab .material-icons { font-size: 18px; }
.bm-tab:hover { color: var(--mono-text, #111); background: var(--mono-hover, #f2f2f2); }
.bm-tab.active { background: var(--mono-solid, #111) !important; color: var(--mono-on-solid, #fff) !important; border-bottom-color: var(--mono-solid, #111) !important; }

.bm-pane { display: none; padding: 22px; }
.bm-pane.active { display: block; animation: bmFade .25s ease; }
@keyframes bmFade { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }

.bm-toolbar { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 18px; }
.bm-search { position: relative; flex: 1 1 260px; min-width: 200px; }
.bm-search .material-icons { position: absolute; left: 11px; top: 50%; transform: translateY(-50%); font-size: 18px; color: var(--mono-muted, #8a8a8a); pointer-events: none; }
.bm-search input { width: 100%; padding: 10px 12px 10px 38px; border: 1px solid var(--mono-border, #dcdcdc); border-radius: 10px; background: var(--mono-surface, #fff); color: var(--mono-text, #111); font: inherit; font-size: 13.5px; box-sizing: border-box; }
.bm-search input:focus { outline: none; box-shadow: 0 0 0 2px var(--mono-ring, rgba(0,0,0,.15)); }
.bm-select { padding: 10px 12px; border: 1px solid var(--mono-border, #dcdcdc); border-radius: 10px; background: var(--mono-surface, #fff); color: var(--mono-text, #111); font: inherit; font-size: 13.5px; cursor: pointer; }
.bm-select:focus { outline: none; box-shadow: 0 0 0 2px var(--mono-ring, rgba(0,0,0,.15)); }
.bm-count { font-size: 12.5px; color: var(--mono-muted, #7a7a7a); margin-left: auto; }

.bm-hostel-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 16px; }
.bm-hostel { border: 1px solid var(--mono-border, #e6e6e6); border-radius: 12px; padding: 18px; background: var(--mono-surface, #fff); transition: box-shadow .18s, border-color .18s; }
.bm-hostel:hover { box-shadow: var(--mono-shadow, 0 6px 20px rgba(0,0,0,.08)); }
.bm-hostel__top { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 14px; }
.bm-hostel__name { font-size: 16.5px; font-weight: 700; color: var(--mono-text, #111); }
.bm-tag { display: inline-flex; align-items: center; gap: 5px; margin-top: 7px; padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; border: 1px solid var(--mono-border, #dcdcdc); background: var(--mono-surface-2, #f0f0f0); color: var(--mono-text-2, #444); }
.bm-row-actions { display: flex; gap: 6px; flex-shrink: 0; }
.bm-icon-btn { display: inline-flex; align-items: center; justify-content: center; width: 34px; height: 34px; border-radius: 9px; border: 1px solid var(--mono-border, #dcdcdc); background: var(--mono-surface, #fff); color: var(--mono-text, #333); cursor: pointer; transition: background .18s, color .18s, border-color .18s; }
.bm-icon-btn:hover { background: var(--mono-hover, #eee); }
.bm-icon-btn.danger { color: #c0392b; border-color: rgba(192, 57, 43, .30); }
.bm-icon-btn.danger:hover { background: rgba(192, 57, 43, .10); }
.bm-icon-btn .material-icons { font-size: 18px; }
.bm-meta { display: flex; align-items: center; justify-content: space-between; font-size: 12.5px; color: var(--mono-muted, #6b6b6b); margin-bottom: 7px; }
.bm-meta strong { color: var(--mono-text, #222); }
.bm-bar { height: 8px; border-radius: 999px; background: var(--mono-surface-2, #ececec); overflow: hidden; }
.bm-bar > span { display: block; height: 100%; border-radius: 999px; background: var(--mono-solid, #111); transition: width .45s ease; }
.bm-bar > span.high { background: #e08a00; }
.bm-bar > span.full { background: #c0392b; }
.bm-hostel__desc { margin: 12px 0 0; font-size: 13px; color: var(--mono-muted, #6b6b6b); }

.bm-empty { text-align: center; padding: 64px 20px; color: var(--mono-muted, #8a8a8a); }
.bm-empty .material-icons { display: block; margin: 0 auto 14px; font-size: 60px; opacity: .32; }
.bm-empty h3 { margin: 0 0 6px; font-size: 16px; font-weight: 600; color: var(--mono-text, #333); }
.bm-empty p { margin: 0; font-size: 13.5px; }

.bm-tablewrap { overflow-x: auto; border: 1px solid var(--mono-border, #ececec); border-radius: 12px; }
.bm-table { width: 100%; border-collapse: collapse; min-width: 640px; }
.bm-table th { text-align: left; padding: 13px 16px; font-size: 11.5px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; }
.bm-table td { padding: 13px 16px; border-top: 1px solid var(--mono-border, #eee); font-size: 13.5px; vertical-align: middle; }
.bm-name { font-weight: 600; color: var(--mono-text, #111); }
.bm-muted { color: var(--mono-muted, #6b6b6b); font-size: 12px; }

.bm-modal { position: fixed; inset: 0; display: none; align-items: center; justify-content: center; padding: 20px; background: rgba(0, 0, 0, .55); z-index: 10000; }
.bm-modal.show { display: flex; }
.bm-modal__box { width: 100%; max-width: 620px; max-height: 92vh; display: flex; flex-direction: column; border: 1px solid var(--mono-border, #e0e0e0); border-radius: 16px; background: var(--mono-surface, #fff); color: var(--mono-text, #111); box-shadow: 0 24px 60px rgba(0, 0, 0, .35); animation: bmFade .25s ease; }
.bm-modal__head { display: flex; align-items: center; justify-content: space-between; padding: 18px 22px; border-bottom: 1px solid var(--mono-border, #e6e6e6); }
.bm-modal__head h3 { margin: 0; font-size: 17px; font-weight: 700; }
.bm-close { display: inline-flex; align-items: center; justify-content: center; width: 34px; height: 34px; border: 0; border-radius: 9px; background: transparent; color: var(--mono-muted, #777); cursor: pointer; }
.bm-close:hover { background: var(--mono-hover, #eee); color: var(--mono-text, #111); }
.bm-modal__body { padding: 22px; overflow-y: auto; }
.bm-modal__foot { display: flex; justify-content: flex-end; gap: 10px; padding: 16px 22px; border-top: 1px solid var(--mono-border, #e6e6e6); }

.bm-field { margin-bottom: 16px; }
.bm-field label { display: block; margin-bottom: 7px; font-size: 13px; font-weight: 600; color: var(--mono-text, #222); }
.bm-field input, .bm-field select, .bm-field textarea { width: 100%; padding: 11px 12px; border: 1px solid var(--mono-border, #dcdcdc); border-radius: 9px; background: var(--mono-surface, #fff); color: var(--mono-text, #111); font: inherit; font-size: 13.5px; box-sizing: border-box; }
.bm-field input:focus, .bm-field select:focus, .bm-field textarea:focus { outline: none; border-color: var(--mono-solid, #111); box-shadow: 0 0 0 2px var(--mono-ring, rgba(0,0,0,.15)); }
.bm-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
.bm-hint { margin-top: 5px; font-size: 12px; color: var(--mono-muted, #7a7a7a); }

.bm-alert { display: flex; align-items: center; gap: 10px; margin-bottom: 18px; padding: 13px 16px; border: 1px solid; border-radius: 11px; font-size: 13.5px; font-weight: 500; }
.bm-alert .material-icons { font-size: 20px; }
.bm-alert.success { background: rgba(46, 125, 50, .10); border-color: rgba(46, 125, 50, .35); color: #2e7d32; }
.bm-alert.error { background: rgba(211, 47, 47, .10); border-color: rgba(211, 47, 47, .35); color: #d32f2f; }
[data-theme="dark"] .bm-alert.success { color: #7ddc86; }
[data-theme="dark"] .bm-alert.error { color: #ff8a80; }

@media (max-width: 820px) {
    .bm-stats { grid-template-columns: 1fr; }
    .bm-grid-2 { grid-template-columns: 1fr; }
    .bm-header { align-items: flex-start; }
}
</style>

<div class="bm-page">
    <?php if ($message): ?>
    <div class="bm-alert <?php echo $message_type === 'success' ? 'success' : 'error'; ?>">
        <span class="material-icons"><?php echo $message_type === 'success' ? 'check_circle' : 'error'; ?></span>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>

    <!-- Page header -->
    <div class="bm-header">
        <div>
            <h1>Boarding Management</h1>
            <p>Manage hostels and student boarding assignments</p>
        </div>
        <div class="bm-actions">
            <button type="button" class="bm-btn bm-btn--primary" onclick="bmOpenModal('addHostelModal')">
                <span class="material-icons">add</span><span>Add Hostel</span>
            </button>
            <button type="button" class="bm-btn" onclick="bmOpenModal('assignStudentModal')">
                <span class="material-icons">person_add</span><span>Assign Student</span>
            </button>
        </div>
    </div>

    <!-- Statistics -->
    <div class="bm-stats">
        <div class="bm-stat">
            <div class="bm-stat__lbl">Boys Hostels</div>
            <div class="bm-stat__val"><?php echo count($boys_hostels); ?></div>
            <div class="bm-stat__sub"><?php echo $boys_occupancy; ?> students &middot; <?php echo $boys_capacity; ?> beds</div>
        </div>
        <div class="bm-stat">
            <div class="bm-stat__lbl">Girls Hostels</div>
            <div class="bm-stat__val"><?php echo count($girls_hostels); ?></div>
            <div class="bm-stat__sub"><?php echo $girls_occupancy; ?> students &middot; <?php echo $girls_capacity; ?> beds</div>
        </div>
        <div class="bm-stat">
            <div class="bm-stat__lbl">Total Occupancy</div>
            <div class="bm-stat__val"><?php echo $total_occupancy; ?> <small>/ <?php echo $total_capacity; ?></small></div>
            <div class="bm-stat__sub"><?php echo $occupancy_pct; ?>% occupied</div>
        </div>
    </div>

    <!-- Tabs -->
    <div class="bm-panel">
        <div class="bm-tabs" role="tablist">
            <button type="button" class="bm-tab active" data-bm-tab="hostels" onclick="bmSwitchTab('hostels', this)">
                <span class="material-icons">hotel</span><span>Hostels</span>
            </button>
            <button type="button" class="bm-tab" data-bm-tab="assignments" onclick="bmSwitchTab('assignments', this)">
                <span class="material-icons">people</span><span>Assignments</span>
            </button>
        </div>

        <!-- Hostels tab -->
        <div class="bm-pane active" id="bm-pane-hostels">
            <?php if (empty($hostels)): ?>
            <div class="bm-empty">
                <span class="material-icons">hotel</span>
                <h3>No hostels found</h3>
                <p>Click "Add Hostel" to create your first hostel.</p>
            </div>
            <?php else: ?>
            <div class="bm-toolbar">
                <div class="bm-search">
                    <span class="material-icons">search</span>
                    <input type="search" id="bmHostelSearch" placeholder="Search hostels..." oninput="bmFilterHostels()">
                </div>
                <select class="bm-select" id="bmHostelType" onchange="bmFilterHostels()">
                    <option value="">All types</option>
                    <option value="boys">Boys</option>
                    <option value="girls">Girls</option>
                </select>
                <span class="bm-count" id="bmHostelCount"></span>
            </div>

            <div class="bm-hostel-grid" id="bmHostelGrid">
                <?php foreach ($hostels as $hostel): ?>
                <?php
                $h_occ = (int)$hostel['current_occupancy'];
                $h_cap = (int)$hostel['capacity'];
                $h_pct = $h_cap > 0 ? ($h_occ / $h_cap) * 100 : 0;
                $h_fill = $h_pct >= 100 ? 'full' : ($h_pct >= 80 ? 'high' : '');
                ?>
                <div class="bm-hostel" data-name="<?php echo htmlspecialchars(strtolower($hostel['hostel_name'])); ?>" data-type="<?php echo htmlspecialchars($hostel['hostel_type']); ?>">
                    <div class="bm-hostel__top">
                        <div>
                            <div class="bm-hostel__name"><?php echo htmlspecialchars($hostel['hostel_name']); ?></div>
                            <span class="bm-tag"><?php echo htmlspecialchars(ucfirst($hostel['hostel_type'])); ?> hostel</span>
                        </div>
                        <div class="bm-row-actions">
                            <button type="button" class="bm-icon-btn" title="Edit hostel" onclick="editHostel(<?php echo (int)$hostel['id']; ?>)">
                                <span class="material-icons">edit</span>
                            </button>
                            <button type="button" class="bm-icon-btn danger" title="Delete hostel" onclick="deleteHostel(<?php echo (int)$hostel['id']; ?>, <?php echo htmlspecialchars(json_encode($hostel['hostel_name']), ENT_QUOTES); ?>)">
                                <span class="material-icons">delete</span>
                            </button>
                        </div>
                    </div>

                    <div class="bm-meta">
                        <span>Occupancy</span>
                        <span><strong><?php echo $h_occ; ?></strong> / <?php echo $h_cap; ?> &middot; <?php echo round($h_pct, 1); ?>%</span>
                    </div>
                    <div class="bm-bar">
                        <span class="<?php echo $h_fill; ?>" style="width: <?php echo min($h_pct, 100); ?>%;"></span>
                    </div>

                    <?php if (!empty($hostel['description'])): ?>
                    <p class="bm-hostel__desc"><?php echo htmlspecialchars($hostel['description']); ?></p>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="bm-empty" id="bmHostelNoMatch" style="display:none;">
                <span class="material-icons">search_off</span>
                <h3>No hostels match your search</h3>
                <p>Try a different name or type.</p>
            </div>
            <?php endif; ?>
        </div>

        <!-- Assignments tab -->
        <div class="bm-pane" id="bm-pane-assignments">
            <?php if (empty($assignments)): ?>
            <div class="bm-empty">
                <span class="material-icons">people</span>
                <h3>No boarding assignments found</h3>
                <p>Click "Assign Student" to assign students to hostels.</p>
            </div>
            <?php else: ?>
            <div class="bm-toolbar">
                <div class="bm-search">
                    <span class="material-icons">search</span>
                    <input type="search" id="bmAssignSearch" placeholder="Search by student, class or hostel..." oninput="bmFilterAssignments()">
                </div>
                <span class="bm-count" id="bmAssignCount"></span>
            </div>

            <div class="bm-tablewrap">
                <table class="bm-table">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Class</th>
                            <th>Hostel</th>
                            <th>Room</th>
                            <th>Bed</th>
                            <th>Start Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="bmAssignBody">
                        <?php foreach ($assignments as $assignment): ?>
                        <tr data-search="<?php echo htmlspecialchars(strtolower($assignment['first_name'] . ' ' . $assignment['last_name'] . ' ' . $assignment['admission_number'] . ' ' . ($assignment['class_name'] ?? '') . ' ' . $assignment['hostel_name'])); ?>">
                            <td>
                                <div class="bm-name"><?php echo htmlspecialchars($assignment['first_name'] . ' ' . $assignment['last_name']); ?></div>
                                <div class="bm-muted"><?php echo htmlspecialchars($assignment['admission_number']); ?></div>
                            </td>
                            <td><?php echo htmlspecialchars($assignment['class_name'] ?? 'N/A'); ?></td>
                            <td><span class="bm-tag"><?php echo htmlspecialchars($assignment['hostel_name']); ?></span></td>
                            <td><?php echo htmlspecialchars($assignment['room_number']); ?></td>
                            <td><?php echo htmlspecialchars($assignment['bed_number']); ?></td>
                            <td><?php echo $assignment['start_date'] ? date('M d, Y', strtotime($assignment['start_date'])) : '—'; ?></td>
                            <td>
                                <button type="button" class="bm-btn bm-btn--danger bm-btn--sm" onclick="endAssignment(<?php echo (int)$assignment['id']; ?>, <?php echo htmlspecialchars(json_encode($assignment['first_name'] . ' ' . $assignment['last_name']), ENT_QUOTES); ?>)">
                                    <span class="material-icons" style="font-size:16px;">exit_to_app</span><span>End</span>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="bm-empty" id="bmAssignNoMatch" style="display:none;">
                <span class="material-icons">search_off</span>
                <h3>No assignments match your search</h3>
                <p>Try a different student, class or hostel name.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Add Hostel Modal -->
<div id="addHostelModal" class="bm-modal">
    <div class="bm-modal__box">
        <div class="bm-modal__head">
            <h3>Add New Hostel</h3>
            <button type="button" class="bm-close" onclick="bmCloseModal('addHostelModal')"><span class="material-icons">close</span></button>
        </div>
        <form method="POST">
            <div class="bm-modal__body">
                <input type="hidden" name="action" value="add_hostel">

                <div class="bm-field">
                    <label for="hostel_name">Hostel Name *</label>
                    <input type="text" name="hostel_name" id="hostel_name" required>
                </div>

                <div class="bm-grid-2">
                    <div class="bm-field">
                        <label for="hostel_type">Hostel Type *</label>
                        <select name="hostel_type" id="hostel_type" required>
                            <option value="">Select Type</option>
                            <option value="boys">Boys Hostel</option>
                            <option value="girls">Girls Hostel</option>
                        </select>
                    </div>
                    <div class="bm-field">
                        <label for="capacity">Capacity *</label>
                        <input type="number" name="capacity" id="capacity" required min="1">
                    </div>
                </div>

                <div class="bm-field" style="margin-bottom:0;">
                    <label for="description">Description</label>
                    <textarea name="description" id="description" rows="3" placeholder="Optional notes about this hostel"></textarea>
                </div>
            </div>
            <div class="bm-modal__foot">
                <button type="button" class="bm-btn" onclick="bmCloseModal('addHostelModal')">Cancel</button>
                <button type="submit" class="bm-btn bm-btn--primary"><span class="material-icons">add</span>Add Hostel</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Hostel Modal -->
<div id="editHostelModal" class="bm-modal">
    <div class="bm-modal__box">
        <div class="bm-modal__head">
            <h3>Edit Hostel</h3>
            <button type="button" class="bm-close" onclick="bmCloseModal('editHostelModal')"><span class="material-icons">close</span></button>
        </div>
        <form method="POST">
            <div class="bm-modal__body">
                <input type="hidden" name="action" value="update_hostel">
                <input type="hidden" name="hostel_id" id="edit_hostel_id">

                <div class="bm-field">
                    <label for="edit_hostel_name">Hostel Name *</label>
                    <input type="text" name="hostel_name" id="edit_hostel_name" required>
                </div>

                <div class="bm-grid-2">
                    <div class="bm-field">
                        <label for="edit_hostel_type">Hostel Type *</label>
                        <select name="hostel_type" id="edit_hostel_type" required>
                            <option value="boys">Boys Hostel</option>
                            <option value="girls">Girls Hostel</option>
                        </select>
                    </div>
                    <div class="bm-field">
                        <label for="edit_capacity">Capacity *</label>
                        <input type="number" name="capacity" id="edit_capacity" required min="1">
                    </div>
                </div>

                <div class="bm-field">
                    <label for="edit_description">Description</label>
                    <textarea name="description" id="edit_description" rows="3"></textarea>
                </div>

                <div class="bm-field" style="margin-bottom:0;">
                    <label for="edit_status">Status *</label>
                    <select name="status" id="edit_status" required>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
            </div>
            <div class="bm-modal__foot">
                <button type="button" class="bm-btn" onclick="bmCloseModal('editHostelModal')">Cancel</button>
                <button type="submit" class="bm-btn bm-btn--primary"><span class="material-icons">save</span>Update Hostel</button>
            </div>
        </form>
    </div>
</div>

<!-- Assign Student Modal -->
<div id="assignStudentModal" class="bm-modal">
    <div class="bm-modal__box">
        <div class="bm-modal__head">
            <h3>Assign Student to Hostel</h3>
            <button type="button" class="bm-close" onclick="bmCloseModal('assignStudentModal')"><span class="material-icons">close</span></button>
        </div>
        <form method="POST">
            <div class="bm-modal__body">
                <input type="hidden" name="action" value="assign_student">

                <div class="bm-field">
                    <label for="grade_filter">Filter by Grade</label>
                    <select id="grade_filter" onchange="filterStudentsByGrade()">
                        <option value="">All Grades</option>
                        <?php foreach (array_keys($student_grades) as $gv): ?>
                        <option value="<?php echo htmlspecialchars($gv); ?>">
                            <?php echo htmlspecialchars($grade_labels[$gv] ?? ('Grade ' . $gv)); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="bm-hint">Narrows the student list below to one grade.</div>
                </div>

                <div class="bm-field">
                    <label for="student_id">Student * <span class="bm-muted">(boarding students only)</span></label>
                    <select name="student_id" id="student_id" required>
                        <option value="">Select Student</option>
                        <?php foreach ($students as $student): ?>
                        <option value="<?php echo (int)$student['id']; ?>" data-grade="<?php echo htmlspecialchars((string)($student['grade_level'] ?? '')); ?>">
                            <?php echo htmlspecialchars($student['admission_number'] . ' - ' . $student['first_name'] . ' ' . $student['last_name'] . ' (' . ($student['grade_level'] ?: 'No Grade') . ')'); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="bm-field">
                    <label for="hostel_id">Hostel *</label>
                    <select name="hostel_id" id="hostel_id" required>
                        <option value="">Select Hostel</option>
                        <?php foreach ($hostels as $hostel): ?>
                        <option value="<?php echo (int)$hostel['id']; ?>">
                            <?php echo htmlspecialchars($hostel['hostel_name'] . ' (' . ucfirst($hostel['hostel_type']) . ') - ' . $hostel['current_occupancy'] . '/' . $hostel['capacity']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="bm-grid-2">
                    <div class="bm-field">
                        <label for="room_number">Room Number *</label>
                        <input type="text" name="room_number" id="room_number" required placeholder="e.g., R101">
                    </div>
                    <div class="bm-field">
                        <label for="bed_number">Bed Number *</label>
                        <input type="text" name="bed_number" id="bed_number" required placeholder="e.g., B1">
                    </div>
                </div>

                <div class="bm-field" style="margin-bottom:0;">
                    <label for="start_date">Start Date *</label>
                    <input type="date" name="start_date" id="start_date" required value="<?php echo date('Y-m-d'); ?>">
                </div>
            </div>
            <div class="bm-modal__foot">
                <button type="button" class="bm-btn" onclick="bmCloseModal('assignStudentModal')">Cancel</button>
                <button type="submit" class="bm-btn bm-btn--primary"><span class="material-icons">person_add</span>Assign Student</button>
            </div>
        </form>
    </div>
</div>

<script>
var BM_HOSTELS = <?php echo json_encode(array_values($hostels)); ?>;

function bmSwitchTab(name, btn) {
    document.querySelectorAll('.bm-tab').forEach(function (b) { b.classList.remove('active'); });
    document.querySelectorAll('.bm-pane').forEach(function (p) { p.classList.remove('active'); });
    if (btn) btn.classList.add('active');
    var pane = document.getElementById('bm-pane-' + name);
    if (pane) pane.classList.add('active');
    try { history.replaceState(null, '', '#' + name); } catch (e) { /* ignore */ }
}

function bmOpenModal(id) {
    var m = document.getElementById(id);
    if (m) { m.classList.add('show'); document.body.style.overflow = 'hidden'; }
}

function bmCloseModal(id) {
    var m = document.getElementById(id);
    if (m) { m.classList.remove('show'); document.body.style.overflow = ''; }
}

/* Close modal when clicking the dark backdrop */
document.querySelectorAll('.bm-modal').forEach(function (modal) {
    modal.addEventListener('click', function (e) {
        if (e.target === modal) bmCloseModal(modal.id);
    });
});

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        document.querySelectorAll('.bm-modal.show').forEach(function (m) { bmCloseModal(m.id); });
    }
});

function bmFilterHostels() {
    var q = (document.getElementById('bmHostelSearch') ? document.getElementById('bmHostelSearch').value : '').toLowerCase().trim();
    var type = document.getElementById('bmHostelType') ? document.getElementById('bmHostelType').value : '';
    var cards = document.querySelectorAll('#bmHostelGrid .bm-hostel');
    var shown = 0;

    cards.forEach(function (card) {
        var name = card.getAttribute('data-name') || '';
        var ctype = card.getAttribute('data-type') || '';
        var ok = (q === '' || name.indexOf(q) !== -1) && (type === '' || ctype === type);
        card.style.display = ok ? '' : 'none';
        if (ok) shown++;
    });

    var noMatch = document.getElementById('bmHostelNoMatch');
    if (noMatch) noMatch.style.display = (shown === 0 && cards.length > 0) ? 'block' : 'none';

    var counter = document.getElementById('bmHostelCount');
    if (counter) counter.textContent = shown + ' of ' + cards.length + ' hostels';
}

function bmFilterAssignments() {
    var q = (document.getElementById('bmAssignSearch') ? document.getElementById('bmAssignSearch').value : '').toLowerCase().trim();
    var rows = document.querySelectorAll('#bmAssignBody tr');
    var shown = 0;

    rows.forEach(function (row) {
        var hay = row.getAttribute('data-search') || '';
        var ok = (q === '' || hay.indexOf(q) !== -1);
        row.style.display = ok ? '' : 'none';
        if (ok) shown++;
    });

    var noMatch = document.getElementById('bmAssignNoMatch');
    if (noMatch) noMatch.style.display = (shown === 0 && rows.length > 0) ? 'block' : 'none';

    var counter = document.getElementById('bmAssignCount');
    if (counter) counter.textContent = shown + ' of ' + rows.length + ' assignments';
}

function filterStudentsByGrade() {
    var gradeFilter = document.getElementById('grade_filter').value;
    var studentSelect = document.getElementById('student_id');
    var options = studentSelect.querySelectorAll('option');

    options.forEach(function (option) {
        if (option.value === '') { option.style.display = ''; return; }
        var studentGrade = option.getAttribute('data-grade');
        option.style.display = (gradeFilter === '' || studentGrade === gradeFilter) ? '' : 'none';
    });

    studentSelect.value = '';
}

function editHostel(hostelId) {
    var hostel = BM_HOSTELS.find(function (h) { return String(h.id) === String(hostelId); });
    if (!hostel) return;

    document.getElementById('edit_hostel_id').value = hostel.id;
    document.getElementById('edit_hostel_name').value = hostel.hostel_name;
    document.getElementById('edit_hostel_type').value = hostel.hostel_type;
    document.getElementById('edit_capacity').value = hostel.capacity;
    document.getElementById('edit_description').value = hostel.description || '';
    document.getElementById('edit_status').value = hostel.status;

    bmOpenModal('editHostelModal');
}

function deleteHostel(hostelId, hostelName) {
    if (confirm('Are you sure you want to delete "' + hostelName + '"?\n\nThis will also remove all student assignments to this hostel.')) {
        var form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = '<input type="hidden" name="action" value="delete_hostel">' +
                         '<input type="hidden" name="hostel_id" value="' + hostelId + '">';
        document.body.appendChild(form);
        form.submit();
    }
}

function endAssignment(assignmentId, studentName) {
    if (confirm('End the boarding assignment for ' + studentName + '?')) {
        var form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = '<input type="hidden" name="action" value="end_assignment">' +
                         '<input type="hidden" name="assignment_id" value="' + assignmentId + '">';
        document.body.appendChild(form);
        form.submit();
    }
}

/* Restore the last open tab */
(function () {
    var hash = (window.location.hash || '').replace('#', '');
    if (hash === 'assignments' || hash === 'hostels') {
        var btn = document.querySelector('.bm-tab[data-bm-tab="' + hash + '"]');
        bmSwitchTab(hash, btn);
    } else {
        bmFilterHostels();
        bmFilterAssignments();
    }
    bmFilterAssignments();
})();
</script>

<?php include 'includes/footer.php'; ?>
