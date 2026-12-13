<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';

// Get all grades
$grades = $db->query("SELECT * FROM cbc_grades ORDER BY grade_number")->fetchAll(PDO::FETCH_ASSOC);

// Get all streams
$streams = $db->query("SELECT DISTINCT stream_name FROM classes WHERE stream_name IS NOT NULL AND stream_name != '' ORDER BY stream_name")->fetchAll(PDO::FETCH_ASSOC);

// Get all terms
$terms = $db->query("
    SELECT t.*, ay.year_name 
    FROM terms t 
    JOIN academic_years ay ON t.academic_year_id = ay.id 
    ORDER BY ay.year_name DESC, t.term_number
")->fetchAll(PDO::FETCH_ASSOC);

// Get all exams
$exams = $db->query("
    SELECT e.*, et.type_name, g.grade_name, t.term_name, ay.year_name
    FROM exams_new e
    JOIN exam_types et ON e.exam_type_id = et.id
    JOIN cbc_grades g ON e.grade_id = g.id
    JOIN terms t ON e.term_id = t.id
    JOIN academic_years ay ON e.academic_year_id = ay.id
    ORDER BY e.exam_date DESC
")->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Reports & Printouts";
include 'includes/header.php';
?>

<style>
.reports-container { width: 100%; box-sizing: border-box; padding: 0 0 32px; font-family: 'Roboto', 'Segoe UI', Arial, sans-serif; }

.reports-head { margin-bottom: 16px; }
.reports-head h2 { margin: 0 0 3px; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.reports-head p { margin: 0; font-size: 12.5px; color: var(--mono-text-2); }

.report-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 10px;
}

.report-card {
    display: flex;
    align-items: center;
    gap: 11px;
    width: 100%;
    padding: 12px 13px;
    text-align: left;
    font-family: inherit;
    background: var(--mono-surface);
    border: 1px solid var(--mono-border);
    border-radius: 8px;
    cursor: pointer;
    transition: border-color .15s, background .15s;
}
.report-card:hover { border-color: var(--mono-border-strong); background: var(--mono-surface-2); }
.report-card:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--mono-ring); }

.report-icon {
    width: 34px;
    height: 34px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 1px solid var(--mono-border);
    border-radius: 7px;
    background: var(--mono-surface-2);
}
.report-icon .material-icons { font-size: 18px; color: var(--mono-text-2); }

.report-copy { flex: 1; min-width: 0; }
.report-title { display: block; margin: 0 0 1px; font-size: 13.5px; font-weight: 600; color: var(--mono-text); }
.report-description { display: block; margin: 0; font-size: 11.5px; color: var(--mono-text-2); }
.report-arrow { font-size: 17px; color: var(--mono-muted); flex-shrink: 0; }

/* Modals */
.modal {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, .45);
    z-index: 1000;
    align-items: center;
    justify-content: center;
    padding: 16px;
}
.modal.show { display: flex; }

.modal-content {
    width: 100%;
    max-width: 440px;
    max-height: 90vh;
    overflow-y: auto;
    padding: 18px;
    background: var(--mono-surface);
    border: 1px solid var(--mono-border);
    border-radius: 10px;
    box-shadow: var(--mono-shadow);
}

.pm-head { display: flex; align-items: center; gap: 10px; margin-bottom: 14px; }
.pm-head h3 { flex: 1; margin: 0; font-size: 15px; font-weight: 600; color: var(--mono-text); }
.pm-close {
    width: 26px; height: 26px;
    display: inline-flex; align-items: center; justify-content: center;
    border: 1px solid transparent; border-radius: 6px;
    background: transparent; color: var(--mono-text-2); cursor: pointer;
}
.pm-close:hover { background: var(--mono-hover); border-color: var(--mono-border); }
.pm-close .material-icons { font-size: 17px; }

.form-group { margin-bottom: 13px; }
.form-group label {
    display: block;
    margin-bottom: 5px;
    font-size: 10.5px;
    font-weight: 600;
    letter-spacing: .5px;
    text-transform: uppercase;
    color: var(--mono-muted);
}
.form-control {
    width: 100%;
    box-sizing: border-box;
    height: 32px;
    padding: 0 10px;
    font-size: 12.5px;
    font-family: inherit;
    color: var(--mono-text);
    background: var(--mono-bg);
    border: 1px solid var(--mono-border-strong);
    border-radius: 6px;
}
.form-control:focus {
    outline: none;
    border-color: var(--mono-text-2);
    box-shadow: 0 0 0 3px var(--mono-ring);
}

.form-actions { display: flex; gap: 8px; justify-content: flex-end; margin-top: 16px; }

.btn {
    height: 30px;
    padding: 0 12px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    font-size: 12px;
    font-weight: 500;
    font-family: inherit;
    border-radius: 6px;
    border: 1px solid var(--mono-border-strong);
    background: transparent;
    color: var(--mono-text);
    cursor: pointer;
    text-decoration: none;
}
.btn:hover { background: var(--mono-hover); }
.btn-primary { background: var(--mono-solid); border-color: var(--mono-solid); color: var(--mono-on-solid); }
.btn-primary:hover { opacity: .88; background: var(--mono-solid); }
.btn-secondary { background: transparent; color: var(--mono-text); }
.btn .material-icons { font-size: 15px; }
</style>

<div class="reports-container">
    <header class="reports-head">
        <h2>Reports &amp; Printouts</h2>
        <p>Generate and print academic documents.</p>
    </header>

    <div class="report-grid">
        <button type="button" class="report-card" onclick="openModal('classRegisterModal')">
            <span class="report-icon"><span class="material-icons">list_alt</span></span>
            <span class="report-copy">
                <span class="report-title">Class Register</span>
                <span class="report-description">Grade and stream register</span>
            </span>
            <span class="material-icons report-arrow">chevron_right</span>
        </button>

        <button type="button" class="report-card" onclick="openModal('transcriptModal')">
            <span class="report-icon"><span class="material-icons">description</span></span>
            <span class="report-copy">
                <span class="report-title">Student Transcript</span>
                <span class="report-description">One student's results history</span>
            </span>
            <span class="material-icons report-arrow">chevron_right</span>
        </button>

        <button type="button" class="report-card" onclick="openModal('reportCardModal')">
            <span class="report-icon"><span class="material-icons">assignment</span></span>
            <span class="report-copy">
                <span class="report-title">Exam Report Card</span>
                <span class="report-description">Report card for an exam</span>
            </span>
            <span class="material-icons report-arrow">chevron_right</span>
        </button>

        <button type="button" class="report-card" onclick="openModal('gradeReportModal')">
            <span class="report-icon"><span class="material-icons">school</span></span>
            <span class="report-copy">
                <span class="report-title">Grade Report</span>
                <span class="report-description">Results for a whole grade</span>
            </span>
            <span class="material-icons report-arrow">chevron_right</span>
        </button>

        <button type="button" class="report-card" onclick="openModal('subjectAnalysisModal')">
            <span class="report-icon"><span class="material-icons">analytics</span></span>
            <span class="report-copy">
                <span class="report-title">Subject Analysis</span>
                <span class="report-description">Performance by subject</span>
            </span>
            <span class="material-icons report-arrow">chevron_right</span>
        </button>

        <button type="button" class="report-card" onclick="openModal('meritListModal')">
            <span class="report-icon"><span class="material-icons">emoji_events</span></span>
            <span class="report-copy">
                <span class="report-title">Merit List</span>
                <span class="report-description">Top performers for an exam</span>
            </span>
            <span class="material-icons report-arrow">chevron_right</span>
        </button>

        <button type="button" class="report-card" onclick="openModal('attendanceModal')">
            <span class="report-icon"><span class="material-icons">how_to_reg</span></span>
            <span class="report-copy">
                <span class="report-title">Attendance Report</span>
                <span class="report-description">Attendance summary for a class</span>
            </span>
            <span class="material-icons report-arrow">chevron_right</span>
        </button>

        <button type="button" class="report-card" onclick="openModal('progressModal')">
            <span class="report-icon"><span class="material-icons">trending_up</span></span>
            <span class="report-copy">
                <span class="report-title">Progress Report</span>
                <span class="report-description">Term-by-term student progress</span>
            </span>
            <span class="material-icons report-arrow">chevron_right</span>
        </button>
    </div>
</div>

<!-- Class Register Modal -->
<div id="classRegisterModal" class="modal">
    <div class="modal-content">
        <div class="pm-head">
            <h3>Generate Class Register</h3>
            <button type="button" class="pm-close" onclick="closeModal('classRegisterModal')" aria-label="Close">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <form action="print_class_register.php" method="GET" target="_blank">
            <div class="form-group">
                <label>Select Grade *</label>
                <select name="grade_id" class="form-control" required>
                    <option value="">Select Grade</option>
                    <?php foreach ($grades as $grade): ?>
                    <option value="<?php echo $grade['id']; ?>"><?php echo htmlspecialchars($grade['grade_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>Stream (Optional)</label>
                <select name="stream" class="form-control">
                    <option value="">All Streams</option>
                    <?php foreach ($streams as $stream): ?>
                    <option value="<?php echo htmlspecialchars($stream['stream_name']); ?>">
                        <?php echo htmlspecialchars($stream['stream_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeModal('classRegisterModal')" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-icons">print</span>
                    Generate
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Student Transcript Modal -->
<div id="transcriptModal" class="modal">
    <div class="modal-content">
        <div class="pm-head">
            <h3>Generate Student Transcript</h3>
            <button type="button" class="pm-close" onclick="closeModal('transcriptModal')" aria-label="Close">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <form action="print_transcript.php" method="GET" target="_blank">
            <div class="form-group">
                <label>Student Admission Number *</label>
                <input type="text" name="admission_number" class="form-control" placeholder="Enter admission number" required>
            </div>
            
            <div class="form-group">
                <label>Filter By *</label>
                <select name="filter_type" id="transcript_filter_type" class="form-control" onchange="toggleTranscriptFilters()" required>
                    <option value="">Select Filter</option>
                    <option value="exam">Specific Exam</option>
                    <option value="term">Specific Term</option>
                    <option value="current_year">Current Academic Year</option>
                    <option value="all">All Exams</option>
                </select>
            </div>
            
            <div class="form-group" id="transcript_exam_group" style="display: none;">
                <label>Select Exam *</label>
                <select name="exam_id" id="transcript_exam_select" class="form-control">
                    <option value="">Select Exam</option>
                    <?php foreach ($exams as $exam): ?>
                    <option value="<?php echo $exam['id']; ?>">
                        <?php echo htmlspecialchars($exam['exam_name']); ?> - <?php echo htmlspecialchars($exam['term_name']); ?> (<?php echo htmlspecialchars($exam['year_name']); ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group" id="transcript_term_group" style="display: none;">
                <label>Select Term *</label>
                <select name="term_id" id="transcript_term_select" class="form-control">
                    <option value="">Select Term</option>
                    <?php foreach ($terms as $term): ?>
                    <option value="<?php echo $term['id']; ?>">
                        <?php echo htmlspecialchars($term['term_name']); ?> - <?php echo htmlspecialchars($term['year_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeModal('transcriptModal')" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-icons">print</span>
                    Generate
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Report Card Modal -->
<div id="reportCardModal" class="modal">
    <div class="modal-content">
        <div class="pm-head">
            <h3>Generate Report Card</h3>
            <button type="button" class="pm-close" onclick="closeModal('reportCardModal')" aria-label="Close">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <form id="reportCardForm" target="_blank">
            <div class="form-group">
                <label>Select Exam *</label>
                <select name="exam_id" id="exam_select" class="form-control" required onchange="loadStudentsByExam(this.value)">
                    <option value="">Select Exam</option>
                    <?php foreach ($exams as $exam): ?>
                    <option value="<?php echo $exam['id']; ?>" data-grade="<?php echo $exam['grade_id']; ?>">
                        <?php echo htmlspecialchars($exam['exam_name']); ?> - <?php echo htmlspecialchars($exam['grade_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>Print For *</label>
                <select name="print_type" id="print_type" class="form-control" required onchange="togglePrintOptions()">
                    <option value="">Select Option</option>
                    <option value="single">Single Student</option>
                    <option value="grade">Entire Grade</option>
                    <option value="stream">Specific Stream</option>
                </select>
            </div>
            
            <div class="form-group" id="student_select_group" style="display: none;">
                <label>Select Student *</label>
                <select name="student_id" id="student_select" class="form-control">
                    <option value="">Select Student</option>
                </select>
            </div>
            
            <div class="form-group" id="stream_input_group" style="display: none;">
                <label>Stream Name *</label>
                <input type="text" name="stream" id="stream_input" class="form-control" placeholder="e.g., A, B, C">
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeModal('reportCardModal')" class="btn btn-secondary">Cancel</button>
                <button type="button" onclick="generateReportCards()" class="btn btn-primary">
                    <span class="material-icons">print</span>
                    Generate
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Grade Report Modal -->
<div id="gradeReportModal" class="modal">
    <div class="modal-content">
        <div class="pm-head">
            <h3>Generate Grade Report</h3>
            <button type="button" class="pm-close" onclick="closeModal('gradeReportModal')" aria-label="Close">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <form action="print_grade_report.php" method="GET" target="_blank">
            <div class="form-group">
                <label>Select Exam *</label>
                <select name="exam_id" class="form-control" required>
                    <option value="">Select Exam</option>
                    <?php foreach ($exams as $exam): ?>
                    <option value="<?php echo $exam['id']; ?>">
                        <?php echo htmlspecialchars($exam['exam_name']); ?> - <?php echo htmlspecialchars($exam['grade_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>Stream (Optional)</label>
                <select name="stream" class="form-control">
                    <option value="">All Streams</option>
                    <?php foreach ($streams as $stream): ?>
                    <option value="<?php echo htmlspecialchars($stream['stream_name']); ?>">
                        <?php echo htmlspecialchars($stream['stream_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeModal('gradeReportModal')" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-icons">print</span>
                    Generate
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Subject Analysis Modal -->
<div id="subjectAnalysisModal" class="modal">
    <div class="modal-content">
        <div class="pm-head">
            <h3>Generate Subject Analysis</h3>
            <button type="button" class="pm-close" onclick="closeModal('subjectAnalysisModal')" aria-label="Close">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <form action="print_subject_analysis.php" method="GET" target="_blank">
            <div class="form-group">
                <label>Select Exam *</label>
                <select name="exam_id" class="form-control" required>
                    <option value="">Select Exam</option>
                    <?php foreach ($exams as $exam): ?>
                    <option value="<?php echo $exam['id']; ?>">
                        <?php echo htmlspecialchars($exam['exam_name']); ?> - <?php echo htmlspecialchars($exam['grade_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeModal('subjectAnalysisModal')" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-icons">print</span>
                    Generate
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Merit List Modal -->
<div id="meritListModal" class="modal">
    <div class="modal-content">
        <div class="pm-head">
            <h3>Generate Merit List</h3>
            <button type="button" class="pm-close" onclick="closeModal('meritListModal')" aria-label="Close">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <form action="print_merit_list.php" method="GET" target="_blank">
            <div class="form-group">
                <label>Select Exam *</label>
                <select name="exam_id" class="form-control" required>
                    <option value="">Select Exam</option>
                    <?php foreach ($exams as $exam): ?>
                    <option value="<?php echo $exam['id']; ?>">
                        <?php echo htmlspecialchars($exam['exam_name']); ?> - <?php echo htmlspecialchars($exam['grade_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>Top Students</label>
                <input type="number" name="top_count" class="form-control" value="10" min="1" max="100">
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeModal('meritListModal')" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-icons">print</span>
                    Generate
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Attendance Modal -->
<div id="attendanceModal" class="modal">
    <div class="modal-content">
        <div class="pm-head">
            <h3>Generate Attendance Report</h3>
            <button type="button" class="pm-close" onclick="closeModal('attendanceModal')" aria-label="Close">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <form action="print_attendance.php" method="GET" target="_blank">
            <div class="form-group">
                <label>Select Grade *</label>
                <select name="grade_id" class="form-control" required>
                    <option value="">Select Grade</option>
                    <?php foreach ($grades as $grade): ?>
                    <option value="<?php echo $grade['id']; ?>"><?php echo htmlspecialchars($grade['grade_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>Date Range</label>
                <input type="date" name="start_date" class="form-control" style="margin-bottom: 8px;" required>
                <input type="date" name="end_date" class="form-control" required>
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeModal('attendanceModal')" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-icons">print</span>
                    Generate
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Progress Report Modal -->
<div id="progressModal" class="modal">
    <div class="modal-content">
        <div class="pm-head">
            <h3>Generate Progress Report</h3>
            <button type="button" class="pm-close" onclick="closeModal('progressModal')" aria-label="Close">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <form action="print_progress_report.php" method="GET" target="_blank">
            <div class="form-group">
                <label>Student Admission Number *</label>
                <input type="text" name="admission_number" class="form-control" placeholder="Enter admission number" required>
            </div>
            
            <div class="form-group">
                <label>Academic Year *</label>
                <select name="academic_year" class="form-control" required>
                    <option value="">Select Academic Year</option>
                    <?php
                    $years = $db->query("SELECT DISTINCT year_name FROM academic_years ORDER BY year_name DESC")->fetchAll(PDO::FETCH_COLUMN);
                    foreach ($years as $year):
                    ?>
                    <option value="<?php echo htmlspecialchars($year); ?>"><?php echo htmlspecialchars($year); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeModal('progressModal')" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-icons">print</span>
                    Generate
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openModal(modalId) {
    document.getElementById(modalId).classList.add('show');
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('show');
}

// Close modal on outside click
window.onclick = function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
    }
}

// Close modal with Escape
document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
        document.querySelectorAll('.modal.show').forEach(function (modal) {
            modal.classList.remove('show');
        });
    }
});

// Toggle print options based on print type
function togglePrintOptions() {
    const printType = document.getElementById('print_type').value;
    const studentGroup = document.getElementById('student_select_group');
    const streamGroup = document.getElementById('stream_input_group');
    
    studentGroup.style.display = 'none';
    streamGroup.style.display = 'none';
    
    if (printType === 'single') {
        studentGroup.style.display = 'block';
    } else if (printType === 'stream') {
        streamGroup.style.display = 'block';
    }
}

// Toggle transcript filter options
function toggleTranscriptFilters() {
    const filterType = document.getElementById('transcript_filter_type').value;
    const examGroup = document.getElementById('transcript_exam_group');
    const termGroup = document.getElementById('transcript_term_group');
    const examSelect = document.getElementById('transcript_exam_select');
    const termSelect = document.getElementById('transcript_term_select');
    
    // Hide all groups
    examGroup.style.display = 'none';
    termGroup.style.display = 'none';
    
    // Clear selections
    examSelect.value = '';
    termSelect.value = '';
    
    // Remove required attributes
    examSelect.removeAttribute('required');
    termSelect.removeAttribute('required');
    
    // Show relevant group
    if (filterType === 'exam') {
        examGroup.style.display = 'block';
        examSelect.setAttribute('required', 'required');
    } else if (filterType === 'term') {
        termGroup.style.display = 'block';
        termSelect.setAttribute('required', 'required');
    }
}

// Load students for selected exam
function loadStudentsByExam(examId) {
    const select = document.getElementById('student_select');
    
    if (!examId) {
        select.innerHTML = '<option value="">Select Student</option>';
        return;
    }
    
    const examOption = document.querySelector('#exam_select option:checked');
    const gradeId = examOption ? examOption.getAttribute('data-grade') : null;
    
    if (!gradeId) {
        console.error('No grade ID found for exam');
        select.innerHTML = '<option value="">Select Student</option><option value="" disabled>No grade information available</option>';
        return;
    }
    
    // Show loading state
    select.innerHTML = '<option value="">Loading students...</option>';
    select.disabled = true;
    
    fetch(`get_students_by_grade.php?grade_id=${gradeId}`)
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            select.disabled = false;
            
            // Check if error response
            if (data.error) {
                console.error('Server error:', data.message);
                select.innerHTML = '<option value="">Select Student</option><option value="" disabled>Error: ' + data.message + '</option>';
                alert('Failed to load students: ' + data.message);
                return;
            }
            
            // Populate students
            select.innerHTML = '<option value="">Select Student</option>';
            
            if (!data || data.length === 0) {
                select.innerHTML += '<option value="" disabled>No students found for this grade</option>';
                return;
            }
            
            data.forEach(student => {
                const option = document.createElement('option');
                option.value = student.id;
                option.textContent = `${student.admission_number} - ${student.first_name} ${student.last_name}${student.class_name ? ' (' + student.class_name + ')' : ''}`;
                select.appendChild(option);
            });
        })
        .catch(error => {
            select.disabled = false;
            console.error('Error loading students:', error);
            select.innerHTML = '<option value="">Select Student</option><option value="" disabled>Error loading students</option>';
            alert('Failed to load students. Please check the console for details or contact administrator.');
        });
}

// Generate report cards
function generateReportCards() {
    const form = document.getElementById('reportCardForm');
    const examId = form.exam_id.value;
    const printType = form.print_type.value;
    
    if (!examId || !printType) {
        alert('Please select exam and print type');
        return;
    }
    
    let url = 'print_bulk_transcripts.php?exam_id=' + examId + '&print_type=' + printType;
    
    if (printType === 'single') {
        const studentId = form.student_id.value;
        if (!studentId) {
            alert('Please select a student');
            return;
        }
        url += '&student_id=' + studentId;
    } else if (printType === 'stream') {
        const stream = form.stream.value.trim();
        if (!stream) {
            alert('Please enter stream name');
            return;
        }
        url += '&stream=' + encodeURIComponent(stream);
    }
    
    window.open(url, '_blank');
    closeModal('reportCardModal');
}
</script>

<?php include 'includes/footer.php'; ?>
