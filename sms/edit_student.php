<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

// Make sure the optional Ministry identity column exists (student UPI / ULI).
try {
    ensure_general_info_columns($db);
} catch (Throwable $e) {
    // Ignore — the form simply falls back to the existing columns.
}

$student_id = $_GET['id'] ?? '';

if (empty($student_id)) {
    header('Location: students');
    exit;
}

// Get student details with class and parent info
$stmt = $db->prepare("
    SELECT s.*, c.class_name, c.grade_level, c.stream_name,
           u.full_name as parent_name, u.email as parent_email,
           par.id as parent_id, par.national_id as parent_national_id, 
           par.occupation as parent_occupation, par.phone as parent_phone,
           par.address as parent_address, par.emergency_contact,
           sp.relationship
    FROM students s
    LEFT JOIN classes c ON s.class_id = c.id
    LEFT JOIN student_parents sp ON s.id = sp.student_id
    LEFT JOIN parents par ON sp.parent_id = par.id
    LEFT JOIN users u ON par.user_id = u.id
    WHERE s.id = ?
    LIMIT 1
");
$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    header('Location: students');
    exit;
}

// Get all classes for dropdown
$classes_query = "SELECT id, class_name, grade_level, stream_name FROM classes ORDER BY grade_level, stream_name";
$classes = $db->query($classes_query)->fetchAll(PDO::FETCH_ASSOC);

// Get student documents
$stmt = $db->prepare("SELECT * FROM student_documents WHERE student_id = ? ORDER BY id DESC");
$stmt->execute([$student_id]);
$documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Edit Student - " . $student['first_name'] . ' ' . $student['last_name'];
include 'includes/header.php';
?>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    background: #f5f5f5;
    font-family: 'Roboto', sans-serif;
}

.edit-container {
    width: 100%;
    padding: 0;
}

.back-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 20px;
    background: white;
    border: none;
    border-radius: 4px;
    text-decoration: none;
    color: #5f6368;
    font-size: 14px;
    font-weight: 500;
    margin: 16px 24px;
    transition: all 0.2s;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
}

.back-btn:hover {
    background: #f8f9fa;
    color: #1976d2;
    box-shadow: 0 2px 8px rgba(0,0,0,0.15);
}

.page-header {
    background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
    padding: 48px 24px;
    color: white;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.page-title {
    font-size: 28px;
    font-weight: 500;
    margin: 0 0 8px 0;
}

.page-subtitle {
    font-size: 16px;
    opacity: 0.9;
    margin: 0;
}

.form-card {
    background: white;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    padding: 32px 24px;
}

.form-section {
    margin-bottom: 32px;
    padding-bottom: 32px;
    border-bottom: 1px solid #e0e0e0;
}

.form-section:last-of-type {
    border-bottom: none;
}

.form-section-title {
    font-size: 18px;
    font-weight: 500;
    color: #1976d2;
    margin: 0 0 20px 0;
    display: flex;
    align-items: center;
    gap: 8px;
}

.form-row {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 20px;
    margin-bottom: 20px;
}

.form-row-3 {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
    margin-bottom: 20px;
}

.form-row-4 {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 20px;
    margin-bottom: 20px;
}

.form-group {
    display: flex;
    flex-direction: column;
}

.form-group label {
    font-size: 14px;
    font-weight: 500;
    color: #5f6368;
    margin-bottom: 8px;
}

.form-control {
    padding: 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    font-family: 'Roboto', sans-serif;
    transition: border-color 0.2s;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.2);
}

textarea.form-control {
    resize: vertical;
    min-height: 80px;
}

.photo-upload-section {
    display: flex;
    gap: 24px;
    align-items: center;
    padding: 20px;
    background: #f8f9fa;
    border-radius: 8px;
}

.photo-preview-large {
    width: 150px;
    height: 150px;
    border-radius: 50%;
    object-fit: cover;
    border: 4px solid white;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.photo-placeholder-large {
    width: 150px;
    height: 150px;
    border-radius: 50%;
    background: #e0e0e0;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #9e9e9e;
    font-size: 64px;
    border: 4px solid white;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.upload-info {
    flex: 1;
}

.upload-info h4 {
    font-size: 16px;
    font-weight: 500;
    margin: 0 0 8px 0;
    color: #202124;
}

.upload-info p {
    font-size: 13px;
    color: #5f6368;
    margin: 0 0 16px 0;
}

.file-input {
    display: none;
}

.upload-btn {
    padding: 10px 20px;
    background: #1976d2;
    color: white;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
}

.upload-btn:hover {
    background: #1565c0;
    box-shadow: 0 2px 8px rgba(25, 118, 210, 0.3);
}

.documents-section {
    background: #f8f9fa;
    border-radius: 8px;
    padding: 20px;
}

.documents-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 16px;
    margin-bottom: 20px;
}

.document-card {
    background: white;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    padding: 16px;
    transition: all 0.3s;
}

.document-card:hover {
    border-color: #1976d2;
    box-shadow: 0 4px 12px rgba(25, 118, 210, 0.15);
}

.document-header {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    margin-bottom: 12px;
}

.document-icon {
    width: 48px;
    height: 48px;
    border-radius: 8px;
    background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    flex-shrink: 0;
}

.document-info {
    flex: 1;
    min-width: 0;
}

.document-title {
    font-weight: 500;
    color: #202124;
    margin-bottom: 4px;
    font-size: 14px;
    word-wrap: break-word;
}

.document-meta {
    font-size: 12px;
    color: #5f6368;
}

.document-actions {
    display: flex;
    gap: 8px;
    margin-top: 12px;
}

.doc-btn {
    flex: 1;
    padding: 8px 12px;
    border: none;
    border-radius: 4px;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    text-decoration: none;
    transition: all 0.2s;
}

.doc-btn-view {
    background: white;
    color: #1976d2;
    border: 1px solid #1976d2;
}

.doc-btn-view:hover {
    background: #e3f2fd;
}

.doc-btn-delete {
    background: #d32f2f;
    color: white;
}

.doc-btn-delete:hover {
    background: #c62828;
}

.new-document-item {
    background: white;
    border: 2px dashed #dadce0;
    border-radius: 8px;
    padding: 16px;
    margin-bottom: 12px;
    transition: all 0.2s;
}

.new-document-item:hover {
    border-color: #1976d2;
}

.document-item-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 12px;
}

.document-item-title {
    font-weight: 500;
    color: #202124;
    font-size: 14px;
}

.remove-doc-btn {
    background: none;
    border: none;
    color: #d32f2f;
    cursor: pointer;
    padding: 4px;
    border-radius: 50%;
    transition: all 0.2s;
}

.remove-doc-btn:hover {
    background: #ffebee;
}

.material-btn {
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
}

.material-btn.outlined {
    background: white;
    color: #5f6368;
    border: 1px solid #dadce0;
}

.material-btn.outlined:hover {
    background: #f8f9fa;
}

.form-actions {
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    margin-top: 32px;
    padding-top: 24px;
    border-top: 1px solid #e0e0e0;
}

@media (max-width: 768px) {
    .form-row, .form-row-3, .form-row-4 {
        grid-template-columns: 1fr;
    }
    
    .photo-upload-section {
        flex-direction: column;
        text-align: center;
    }
    
    .documents-grid {
        grid-template-columns: 1fr;
    }
    
    .page-header {
        padding: 32px 16px;
    }
    
    .form-card {
        padding: 24px 16px;
    }
    
    .back-btn {
        margin: 16px;
    }
}

/* Compact monochrome layout */
.back-btn {
    height: 30px !important;
    padding: 0 12px !important;
    margin: 0 0 12px !important;
    background: transparent !important;
    border: 1px solid var(--mono-border-strong) !important;
    border-radius: 6px !important;
    color: var(--mono-text) !important;
    font-size: 12px !important;
    font-weight: 500 !important;
    box-shadow: none !important;
}
.back-btn:hover { background: var(--mono-hover) !important; color: var(--mono-text) !important; box-shadow: none !important; }
.back-btn .mi { font-size: 16px !important; }
.page-header {
    background: var(--mono-surface) !important;
    background-image: none !important;
    color: var(--mono-text) !important;
    padding: 16px 18px !important;
    border: 1px solid var(--mono-border) !important;
    border-radius: 10px !important;
    box-shadow: none !important;
    margin-bottom: 14px !important;
}
.page-title { font-size: 20px !important; font-weight: 600 !important; color: var(--mono-text) !important; margin: 0 0 2px !important; }
.page-subtitle { font-size: 12.5px !important; color: var(--mono-muted) !important; opacity: 1 !important; }
.form-card {
    background: var(--mono-surface) !important;
    border: 1px solid var(--mono-border) !important;
    border-radius: 10px !important;
    box-shadow: none !important;
    padding: 16px !important;
}
.form-section { margin-bottom: 16px !important; padding-bottom: 16px !important; border-color: var(--mono-border) !important; }
.photo-upload-section { padding: 14px !important; gap: 16px !important; background: var(--mono-surface-2) !important; border-radius: 8px !important; }
.photo-preview-large, .photo-placeholder-large {
    width: 96px !important;
    height: 96px !important;
    border-radius: 10px !important;
    border: 1px solid var(--mono-border) !important;
    box-shadow: none !important;
}
.photo-placeholder-large { background: var(--mono-surface) !important; color: var(--mono-muted) !important; font-size: 40px !important; }
.photo-placeholder-large .mi { font-size: 40px !important; }
.upload-info h4 { font-size: 13px !important; font-weight: 600 !important; color: var(--mono-text) !important; margin-bottom: 4px !important; }
.upload-info p { font-size: 12px !important; color: var(--mono-muted) !important; margin-bottom: 10px !important; }
.upload-btn {
    height: 30px !important;
    padding: 0 12px !important;
    background: var(--mono-solid) !important;
    color: var(--mono-on-solid) !important;
    border: 1px solid var(--mono-border-strong) !important;
    border-radius: 6px !important;
    font-size: 12px !important;
    font-weight: 500 !important;
    gap: 6px !important;
}
.upload-btn:hover { opacity: .85 !important; box-shadow: none !important; }
.upload-btn .mi { font-size: 16px !important; }
.documents-section { background: var(--mono-surface-2) !important; border-radius: 8px !important; padding: 14px !important; }
.documents-grid { gap: 10px !important; }
</style>

<div class="edit-container">
    <a href="students" class="back-btn">
        <span class="mi mi-arrow_back"></span>
        Back to Students
    </a>
    
    <div class="page-header">
        <h1 class="page-title">Edit Student Information</h1>
        <p class="page-subtitle"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?> - <?php echo htmlspecialchars($student['admission_number']); ?></p>
    </div>
    
    <div class="form-card">
        <form id="editStudentForm" method="POST" action="students" enctype="multipart/form-data">
            <input type="hidden" name="action" value="edit_student">
            <input type="hidden" name="student_id" value="<?php echo $student_id; ?>">
            <input type="hidden" name="parent_id" value="<?php echo $student['parent_id'] ?? ''; ?>">
            
            <!-- Student Photo Section -->
            <div class="form-section">
                <h4 class="form-section-title">
                    <span class="mi mi-photo_camera"></span>
                    Student Photo
                </h4>
                <div class="photo-upload-section">
                    <div>
                        <?php if (!empty($student['photo']) && file_exists($student['photo'])): ?>
                            <img src="<?php echo htmlspecialchars($student['photo']); ?>" alt="Student Photo" class="photo-preview-large" id="photoPreview">
                        <?php else: ?>
                            <div class="photo-placeholder-large" id="photoPreview">
                                <span class="mi mi-person" style="font-size: 64px;"></span>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="upload-info">
                        <h4>Update Student Photo</h4>
                        <p>Choose a clear photo for the student's profile and ID card. Max size: 2MB. Formats: JPG, PNG, GIF</p>
                        <input type="file" name="photo" id="photoInput" class="file-input" accept="image/*" onchange="previewPhoto(this)">
                        <button type="button" onclick="document.getElementById('photoInput').click()" class="upload-btn">
                            <span class="mi mi-upload"></span>
                            Change Photo
                        </button>
                    </div>
                </div>
            </div>

            <!-- Student Information Section -->
            <div class="form-section">
                <h4 class="form-section-title">
                    <span class="mi mi-person"></span>
                    Student Information
                </h4>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="admission_number">Admission Number *</label>
                        <input type="text" name="admission_number" id="admission_number" class="form-control" value="<?php echo htmlspecialchars($student['admission_number']); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="class_id">Class *</label>
                        <select name="class_id" id="class_id" class="form-control" required>
                            <option value="">Select Class</option>
                            <?php foreach ($classes as $class): ?>
                            <option value="<?php echo $class['id']; ?>" <?php echo ($student['class_id'] == $class['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($class['class_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="first_name">First Name *</label>
                        <input type="text" name="first_name" id="first_name" class="form-control" value="<?php echo htmlspecialchars($student['first_name']); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="last_name">Last Name *</label>
                        <input type="text" name="last_name" id="last_name" class="form-control" value="<?php echo htmlspecialchars($student['last_name']); ?>" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="date_of_birth">Date of Birth</label>
                        <input type="date" name="date_of_birth" id="date_of_birth" class="form-control" value="<?php echo htmlspecialchars($student['date_of_birth'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label for="gender">Gender</label>
                        <select name="gender" id="gender" class="form-control">
                            <option value="">Select Gender</option>
                            <option value="Male" <?php echo ($student['gender'] == 'Male') ? 'selected' : ''; ?>>Male</option>
                            <option value="Female" <?php echo ($student['gender'] == 'Female') ? 'selected' : ''; ?>>Female</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="student_type">Student Type</label>
                        <select name="student_type" id="student_type" class="form-control" onchange="toggleBoardingFields()">
                            <option value="Day Scholar" <?php echo ($student['student_type'] == 'Day Scholar') ? 'selected' : ''; ?>>Day Scholar</option>
                            <option value="Boarding" <?php echo ($student['student_type'] == 'Boarding') ? 'selected' : ''; ?>>Boarding</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="admission_date">Admission Date</label>
                        <input type="date" name="admission_date" id="admission_date" class="form-control" value="<?php echo htmlspecialchars($student['admission_date'] ?? ''); ?>">
                    </div>
                </div>
                
                <div class="form-row-4">
                    <div class="form-group">
                        <label for="blood_group">Blood Group</label>
                        <select name="blood_group" id="blood_group" class="form-control">
                            <option value="">Select Blood Group</option>
                            <option value="A+" <?php echo ($student['blood_group'] == 'A+') ? 'selected' : ''; ?>>A+</option>
                            <option value="A-" <?php echo ($student['blood_group'] == 'A-') ? 'selected' : ''; ?>>A-</option>
                            <option value="B+" <?php echo ($student['blood_group'] == 'B+') ? 'selected' : ''; ?>>B+</option>
                            <option value="B-" <?php echo ($student['blood_group'] == 'B-') ? 'selected' : ''; ?>>B-</option>
                            <option value="AB+" <?php echo ($student['blood_group'] == 'AB+') ? 'selected' : ''; ?>>AB+</option>
                            <option value="AB-" <?php echo ($student['blood_group'] == 'AB-') ? 'selected' : ''; ?>>AB-</option>
                            <option value="O+" <?php echo ($student['blood_group'] == 'O+') ? 'selected' : ''; ?>>O+</option>
                            <option value="O-" <?php echo ($student['blood_group'] == 'O-') ? 'selected' : ''; ?>>O-</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="religion">Religion</label>
                        <input type="text" name="religion" id="religion" class="form-control" value="<?php echo htmlspecialchars($student['religion'] ?? ''); ?>" placeholder="e.g., Christian, Muslim, Hindu">
                    </div>
                    <div class="form-group">
                        <label for="nationality">Nationality</label>
                        <input type="text" name="nationality" id="nationality" class="form-control" value="<?php echo htmlspecialchars($student['nationality'] ?? 'Kenyan'); ?>">
                    </div>
                    <div class="form-group">
                        <label for="upi_number">UPI / ULI Number <span style="font-weight:400;color:#9aa0a6;">(optional)</span></label>
                        <input type="text" name="upi_number" id="upi_number" class="form-control" value="<?php echo htmlspecialchars($student['upi_number'] ?? ''); ?>" placeholder="e.g., 12345678901">
                    </div>
                    <div class="form-group">
                        <label for="transport_mode">Transport Mode</label>
                        <select name="transport_mode" id="transport_mode" class="form-control">
                            <option value="">Select Transport</option>
                            <option value="School Bus" <?php echo ($student['transport_mode'] == 'School Bus') ? 'selected' : ''; ?>>School Bus</option>
                            <option value="Private" <?php echo ($student['transport_mode'] == 'Private') ? 'selected' : ''; ?>>Private</option>
                            <option value="Walking" <?php echo ($student['transport_mode'] == 'Walking') ? 'selected' : ''; ?>>Walking</option>
                            <option value="Other" <?php echo ($student['transport_mode'] == 'Other') ? 'selected' : ''; ?>>Other</option>
                        </select>
                    </div>
                </div>

                <!-- Boarding-specific fields -->
                <div id="boardingFields" style="display: <?php echo ($student['student_type'] == 'Boarding') ? 'block' : 'none'; ?>;">
                    <div class="form-row-3">
                        <div class="form-group">
                            <label for="house">House</label>
                            <input type="text" name="house" id="house" class="form-control" value="<?php echo htmlspecialchars($student['house'] ?? ''); ?>" placeholder="e.g., Red House, Blue House">
                        </div>
                        <div class="form-group">
                            <label for="dormitory">Dormitory</label>
                            <input type="text" name="dormitory" id="dormitory" class="form-control" value="<?php echo htmlspecialchars($student['dormitory'] ?? ''); ?>" placeholder="Dormitory name">
                        </div>
                        <div class="form-group">
                            <label for="bed_number">Bed Number</label>
                            <input type="text" name="bed_number" id="bed_number" class="form-control" value="<?php echo htmlspecialchars($student['bed_number'] ?? ''); ?>" placeholder="e.g., B12, A05">
                        </div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="address">Address</label>
                    <textarea name="address" id="address" class="form-control" rows="2" placeholder="Student's home address"><?php echo htmlspecialchars($student['address'] ?? ''); ?></textarea>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="previous_school">Previous School</label>
                        <input type="text" name="previous_school" id="previous_school" class="form-control" value="<?php echo htmlspecialchars($student['previous_school'] ?? ''); ?>" placeholder="Name of previous school">
                    </div>
                    <div class="form-group">
                        <label for="medical_info">Medical Information</label>
                        <textarea name="medical_info" id="medical_info" class="form-control" rows="2" placeholder="Any medical conditions or allergies"><?php echo htmlspecialchars($student['medical_info'] ?? ''); ?></textarea>
                    </div>
                </div>
            </div>

            <!-- Parent Information Section -->
            <div class="form-section">
                <h4 class="form-section-title">
                    <span class="mi mi-family_restroom"></span>
                    Parent/Guardian Information
                </h4>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="parent_full_name">Full Name *</label>
                        <input type="text" name="parent_full_name" id="parent_full_name" class="form-control" value="<?php echo htmlspecialchars($student['parent_name'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="relationship">Relationship *</label>
                        <select name="relationship" id="relationship" class="form-control" required>
                            <option value="Father" <?php echo ($student['relationship'] == 'Father') ? 'selected' : ''; ?>>Father</option>
                            <option value="Mother" <?php echo ($student['relationship'] == 'Mother') ? 'selected' : ''; ?>>Mother</option>
                            <option value="Guardian" <?php echo ($student['relationship'] == 'Guardian') ? 'selected' : ''; ?>>Guardian</option>
                            <option value="Uncle" <?php echo ($student['relationship'] == 'Uncle') ? 'selected' : ''; ?>>Uncle</option>
                            <option value="Aunt" <?php echo ($student['relationship'] == 'Aunt') ? 'selected' : ''; ?>>Aunt</option>
                            <option value="Grandparent" <?php echo ($student['relationship'] == 'Grandparent') ? 'selected' : ''; ?>>Grandparent</option>
                            <option value="Other" <?php echo ($student['relationship'] == 'Other') ? 'selected' : ''; ?>>Other</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="parent_email">Email Address *</label>
                        <input type="email" name="parent_email" id="parent_email" class="form-control" value="<?php echo htmlspecialchars($student['parent_email'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="parent_phone">Phone Number</label>
                        <input type="tel" name="parent_phone" id="parent_phone" class="form-control" value="<?php echo htmlspecialchars($student['parent_phone'] ?? ''); ?>" placeholder="e.g., +254712345678">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="parent_national_id">National ID/Passport</label>
                        <input type="text" name="parent_national_id" id="parent_national_id" class="form-control" value="<?php echo htmlspecialchars($student['parent_national_id'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label for="parent_occupation">Occupation</label>
                        <input type="text" name="parent_occupation" id="parent_occupation" class="form-control" value="<?php echo htmlspecialchars($student['parent_occupation'] ?? ''); ?>">
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="emergency_contact">Emergency Contact</label>
                    <input type="tel" name="emergency_contact" id="emergency_contact" class="form-control" value="<?php echo htmlspecialchars($student['emergency_contact'] ?? ''); ?>" placeholder="Alternative contact number">
                </div>
            </div>

            <!-- Documents Section -->
            <div class="form-section">
                <h4 class="form-section-title">
                    <span class="mi mi-folder"></span>
                    Documents Management
                </h4>
                
                <div class="documents-section">
                    <?php if (!empty($documents)): ?>
                    <h5 style="font-size: 14px; font-weight: 500; color: #5f6368; margin: 0 0 16px 0;">Existing Documents</h5>
                    <div class="documents-grid">
                        <?php foreach ($documents as $doc): ?>
                        <div class="document-card" id="doc-<?php echo $doc['id']; ?>">
                            <div class="document-header">
                                <div class="document-icon">
                                    <span class="mi mi-description"></span>
                                </div>
                                <div class="document-info">
                                    <div class="document-title"><?php echo htmlspecialchars($doc['document_title']); ?></div>
                                    <div class="document-meta">
                                        <?php if (isset($doc['created_at'])): ?>
                                        <?php echo date('M d, Y', strtotime($doc['created_at'])); ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="document-actions">
                                <a href="<?php echo htmlspecialchars($doc['file_path']); ?>" target="_blank" class="doc-btn doc-btn-view">
                                    <span class="mi mi-visibility" style="font-size: 16px;"></span>
                                    View
                                </a>
                                <button type="button" onclick="deleteDocument(<?php echo $doc['id']; ?>)" class="doc-btn doc-btn-delete">
                                    <span class="mi mi-delete" style="font-size: 16px;"></span>
                                    Delete
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <p style="color: #5f6368; font-size: 14px; margin: 0 0 16px 0;">No documents uploaded yet.</p>
                    <?php endif; ?>
                    
                    <h5 style="font-size: 14px; font-weight: 500; color: #5f6368; margin: 20px 0 16px 0;">Add New Documents</h5>
                    <div id="newDocumentsContainer">
                        <!-- New document items will be added here -->
                    </div>
                    
                    <button type="button" onclick="addNewDocumentField()" class="material-btn outlined" style="width: 100%; margin-top: 12px;">
                        <span class="mi mi-add"></span>
                        <span>Add Document</span>
                    </button>
                    
                    <small style="color: #5f6368; font-size: 12px; display: block; margin-top: 8px;">
                        Upload important documents like birth certificate, medical records, etc. (PDF, JPG, PNG, DOC, DOCX - Max 5MB each)
                    </small>
                </div>
            </div>

            <!-- Form Actions -->
            <div class="form-actions">
                <a href="students" class="material-btn outlined">
                    <span class="mi mi-close"></span>
                    <span>Cancel</span>
                </a>
                <button type="submit" class="material-btn" style="background: #1976d2; color: white;">
                    <span class="mi mi-save"></span>
                    <span>Update Student</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Toggle boarding fields based on student type
function toggleBoardingFields() {
    const studentType = document.getElementById('student_type').value;
    const boardingFields = document.getElementById('boardingFields');
    boardingFields.style.display = (studentType === 'Boarding') ? 'block' : 'none';
}

// Preview photo before upload
function previewPhoto(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            const preview = document.getElementById('photoPreview');
            if (preview.tagName === 'IMG') {
                preview.src = e.target.result;
            } else {
                preview.innerHTML = '<img src="' + e.target.result + '" alt="Preview" class="photo-preview-large">';
            }
        };
        reader.readAsDataURL(input.files[0]);
    }
}

// Counter for new document fields
let newDocCounter = 0;

// Add new document field
function addNewDocumentField() {
    newDocCounter++;
    const container = document.getElementById('newDocumentsContainer');
    const docItem = document.createElement('div');
    docItem.className = 'new-document-item';
    docItem.id = 'new-doc-' + newDocCounter;
    docItem.innerHTML = `
        <div class="document-item-header">
            <span class="document-item-title">Document ${newDocCounter}</span>
            <button type="button" class="remove-doc-btn" onclick="removeNewDocumentField(${newDocCounter})">
                <span class="mi mi-close"></span>
            </button>
        </div>
        <div class="form-group" style="margin-bottom: 12px;">
            <label>Document Title *</label>
            <input type="text" name="new_document_titles[]" class="form-control" placeholder="e.g., Birth Certificate" required>
        </div>
        <div class="form-group">
            <label>Choose File *</label>
            <input type="file" name="new_document_files[]" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" required>
        </div>
    `;
    container.appendChild(docItem);
}

// Remove new document field
function removeNewDocumentField(id) {
    const docItem = document.getElementById('new-doc-' + id);
    if (docItem) {
        docItem.remove();
    }
}

// Delete existing document
function deleteDocument(docId) {
    if (!confirm('Are you sure you want to delete this document? This action cannot be undone.')) {
        return;
    }
    
    // Send AJAX request to delete document
    fetch('students.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'action=delete_document&document_id=' + docId
    })
    .then(response => response.text())
    .then(data => {
        // Remove document card from UI
        const docCard = document.getElementById('doc-' + docId);
        if (docCard) {
            docCard.style.transition = 'all 0.3s';
            docCard.style.opacity = '0';
            docCard.style.transform = 'scale(0.9)';
            setTimeout(() => {
                docCard.remove();
            }, 300);
        }
        
        // Show success message
        alert('Document deleted successfully!');
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Error deleting document. Please try again.');
    });
}

// Form validation
document.getElementById('editStudentForm').addEventListener('submit', function(e) {
    const admissionNumber = document.getElementById('admission_number').value.trim();
    const firstName = document.getElementById('first_name').value.trim();
    const lastName = document.getElementById('last_name').value.trim();
    const classId = document.getElementById('class_id').value;
    const parentName = document.getElementById('parent_full_name').value.trim();
    const parentEmail = document.getElementById('parent_email').value.trim();
    
    if (!admissionNumber || !firstName || !lastName || !classId) {
        e.preventDefault();
        alert('Please fill in all required student fields (Admission Number, Names, and Class).');
        return false;
    }
    
    if (!parentName || !parentEmail) {
        e.preventDefault();
        alert('Please fill in required parent fields (Name and Email).');
        return false;
    }
    
    return true;
});
</script>

<?php include 'includes/footer.php'; ?>
