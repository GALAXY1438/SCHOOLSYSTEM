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

<div class="content-area">

<style>
.reports-container {
    max-width: 100%;
    padding: 24px;
}

.report-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 24px;
    margin-top: 24px;
}

.report-card {
    background: white;
    border-radius: 8px;
    padding: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    transition: all 0.2s;
    cursor: pointer;
    border-left: 4px solid #2e7d32;
}

.report-card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    transform: translateY(-2px);
}

.report-icon {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    background: #e8f5e9;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 16px;
}

.report-icon .material-icons {
    font-size: 32px;
    color: #2e7d32;
}

.report-title {
    font-size: 18px;
    font-weight: 500;
    color: #202124;
    margin: 0 0 8px 0;
}

.report-description {
    font-size: 14px;
    color: #5f6368;
    margin: 0 0 16px 0;
}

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

.btn {
    padding: 12px 24px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
    text-decoration: none;
}

.btn-primary {
    background: #2e7d32;
    color: white;
}

.btn-primary:hover {
    background: #1b5e20;
}

.btn-secondary {
    background: #f5f5f5;
    color: #202124;
}

.btn-secondary:hover {
    background: #e0e0e0;
}
</style>

<div class="reports-container">
    <h2 style="margin: 0 0 8px 0;">Reports & Printouts</h2>
    <p style="margin: 0 0 24px 0; color: #5f6368;">Generate and print various academic documents and reports</p>

    <div class="report-grid">
        <!-- Class Register -->
        <div class="report-card" onclick="openModal('classRegisterModal')">
            <div class="report-icon">
                <span class="material-icons">list_alt</span>
            </div>
            <h3 class="report-title">Class Register</h3>
            <p class="report-description">Print class register for specific grade and stream</p>
        </div>

        <!-- Student Transcript -->
        <div class="report-card" onclick="openModal('transcriptModal')">
            <div class="report-icon">
                <span class="material-icons">description</span>
            </div>
            <h3 class="report-title">Student Transcript</h3>
            <p class="report-description">Generate academic transcript for individual student</p>
        </div>

        <!-- Exam Report Card -->
        <div class="report-card" onclick="openModal('reportCardModal')">
            <h3 class="report-title">Exam Report Card</h3>
            <p class="report-description">Print report card for specific exam and student</p>
        </div>

        <!-- Grade Report -->
        <div class="report-card" onclick="openModal('gradeReportModal')">
            <div class="report-icon">
                <span class="material-icons">school</span>
            </div>
            <h3 class="report-title">Grade Report</h3>
            <p class="report-description">Print exam results for entire grade</p>
        </div>

        <!-- Subject Analysis -->
        <div class="report-card" onclick="openModal('subjectAnalysisModal')">
            <div class="report-icon">
                <span class="material-icons">analytics</span>
            </div>
            <h3 class="report-title">Subject Analysis</h3>
            <p class="report-description">Analyze performance by subject across grades</p>
        </div>

        <!-- Merit List -->
        <div class="report-card" onclick="openModal('meritListModal')">
            <div class="report-icon">
                <span class="material-icons">emoji_events</span>
            </div>
            <h3 class="report-title">Merit List</h3>
            <p class="report-description">Print top performers for specific exam</p>
        </div>

        <!-- Attendance Report -->
        <div class="report-card" onclick="openModal('attendanceModal')">
            <div class="report-icon">
                <span class="material-icons">how_to_reg</span>
            </div>
            <h3 class="report-title">Attendance Report</h3>
            <p class="report-description">Print attendance summary for grade/class</p>
        </div>

        <!-- Progress Report -->
        <div class="report-card" onclick="openModal('progressModal')">
            <div class="report-icon">
                <span class="material-icons">trending_up</span>
            </div>
            <h3 class="report-title">Progress Report</h3>
            <p class="report-description">Track student progress across terms</p>
        </div>
    </div>
</div>

<!-- Class Register Modal -->
<div id="classRegisterModal" class="modal">
    <div class="modal-content">
        <h3 style="margin: 0 0 20px 0;">Generate Class Register</h3>
        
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
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px;">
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
        <h3 style="margin: 0 0 20px 0;">Generate Student Transcript</h3>
        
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
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px;">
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
        <h3 style="margin: 0 0 20px 0;">Generate Report Card</h3>
        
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
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px;">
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
        <h3 style="margin: 0 0 20px 0;">Generate Grade Report</h3>
        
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
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px;">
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
        <h3 style="margin: 0 0 20px 0;">Generate Subject Analysis</h3>
        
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
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px;">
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
        <h3 style="margin: 0 0 20px 0;">Generate Merit List</h3>
        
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
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px;">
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
        <h3 style="margin: 0 0 20px 0;">Generate Attendance Report</h3>
        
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
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px;">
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
        <h3 style="margin: 0 0 20px 0;">Generate Progress Report</h3>
        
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
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px;">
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

</div><!-- End content-area -->

<?php include 'includes/footer.php'; ?>
