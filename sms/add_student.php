<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';

// Photo upload function
function handlePhotoUpload($file, $student_id) {
    $upload_dir = 'uploads/students/photos/';
    
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }
    
    $file_ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed_types = ['jpg', 'jpeg', 'png', 'gif'];
    
    if (!in_array($file_ext, $allowed_types)) {
        throw new Exception("Invalid file type. Only JPG, PNG, and GIF are allowed.");
    }
    
    if ($file['size'] > 2097152) { // 2MB
        throw new Exception("File size too large. Maximum 2MB allowed.");
    }
    
    $new_filename = 'student_' . $student_id . '_' . time() . '.' . $file_ext;
    $file_path = $upload_dir . $new_filename;
    
    if (move_uploaded_file($file['tmp_name'], $file_path)) {
        return $file_path;
    }
    
    throw new Exception("Failed to upload photo.");
}

// Handle form submission
// ── QUICK ADD handler ────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'quick_add_student') {

    $admission_number = sanitize($_POST['admission_number'] ?? '');
    $first_name       = sanitize($_POST['first_name']       ?? '');
    $last_name        = sanitize($_POST['last_name']        ?? '');
    $parent_phone     = sanitize($_POST['parent_phone']     ?? '');
    $class_id         = (int)($_POST['class_id']            ?? 0);

    // Auto-generate parent name: "parent_<admission_number>"
    $parent_full_name = 'parent_' . $admission_number;
    // Auto-generate a unique parent email to satisfy the unique constraint
    $parent_email     = 'parent_' . $admission_number . '@school.local';

    if (empty($admission_number) || empty($first_name) || empty($last_name) || empty($parent_phone)) {
        $message      = "Admission number, first name, last name, and parent phone are required.";
        $message_type = 'error';
    } else {
        try {
            // Check duplicate admission number
            $stmt = $db->prepare("SELECT COUNT(*) FROM students WHERE admission_number = ? AND status = 'active'");
            $stmt->execute([$admission_number]);
            if ($stmt->fetchColumn() > 0) {
                $message      = "Admission number already exists for an active student!";
                $message_type = 'error';
            } else {
                $db->beginTransaction();

                // Insert student — class_id optional (0 = no class yet)
                $stmt = $db->prepare("
                    INSERT INTO students
                        (admission_number, first_name, last_name, class_id, admission_date, nationality, status)
                    VALUES (?, ?, ?, ?, CURDATE(), 'Kenyan', 'active')
                ");
                $stmt->execute([$admission_number, $first_name, $last_name, $class_id ?: null]);
                $student_id = $db->lastInsertId();

                // Create parent user — username = admission_number, password = phone
                $parent_password = password_hash($parent_phone, PASSWORD_DEFAULT);
                $stmt = $db->prepare("
                    INSERT INTO users (username, email, password, full_name, role, status)
                    VALUES (?, ?, ?, ?, 'parent', 'active')
                ");
                $stmt->execute([$admission_number, $parent_email, $parent_password, $parent_full_name]);
                $parent_user_id = $db->lastInsertId();

                // Insert parent details
                $stmt = $db->prepare("
                    INSERT INTO parents (user_id, phone)
                    VALUES (?, ?)
                ");
                $stmt->execute([$parent_user_id, $parent_phone]);
                $parent_id = $db->lastInsertId();

                // Link student ↔ parent
                $stmt = $db->prepare("
                    INSERT INTO student_parents (student_id, parent_id, relationship, is_primary)
                    VALUES (?, ?, 'Guardian', TRUE)
                ");
                $stmt->execute([$student_id, $parent_id]);

                $db->commit();

                $message = "✅ Student <strong>{$first_name} {$last_name}</strong> added quickly!"
                         . "<br><strong>Parent Login:</strong> Username: <code>{$admission_number}</code>"
                         . " &nbsp;|&nbsp; Password: <code>{$parent_phone}</code>"
                         . "<br><small>Parent name set to <em>{$parent_full_name}</em> — update full details anytime in Students.</small>";
                $message_type = 'success';

                header("refresh:4;url=students.php");
            }
        } catch (PDOException $e) {
            if ($db->inTransaction()) $db->rollBack();
            $message      = "Error: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_student') {
    // Student data
    $admission_number = isset($_POST['admission_number']) ? sanitize($_POST['admission_number']) : '';
    $first_name = isset($_POST['first_name']) ? sanitize($_POST['first_name']) : '';
    $last_name = isset($_POST['last_name']) ? sanitize($_POST['last_name']) : '';
    $date_of_birth = isset($_POST['date_of_birth']) ? sanitize($_POST['date_of_birth']) : '';
    $date_of_birth = $date_of_birth !== '' ? $date_of_birth : null;
    $gender = isset($_POST['gender']) ? sanitize($_POST['gender']) : '';
    $class_id = isset($_POST['class_id']) ? (int)$_POST['class_id'] : 0;
    $student_type = isset($_POST['student_type']) ? sanitize($_POST['student_type']) : 'Day Scholar';
    $admission_date = isset($_POST['admission_date']) ? sanitize($_POST['admission_date']) : date('Y-m-d');
    $admission_date = $admission_date !== '' ? $admission_date : null;
    $address = isset($_POST['address']) ? sanitize($_POST['address']) : '';
    $medical_info = isset($_POST['medical_info']) ? sanitize($_POST['medical_info']) : '';
    $blood_group = isset($_POST['blood_group']) ? sanitize($_POST['blood_group']) : '';
    $religion = isset($_POST['religion']) ? sanitize($_POST['religion']) : '';
    $nationality = isset($_POST['nationality']) ? sanitize($_POST['nationality']) : 'Kenyan';
    $previous_school = isset($_POST['previous_school']) ? sanitize($_POST['previous_school']) : '';
    $transport_mode = isset($_POST['transport_mode']) ? sanitize($_POST['transport_mode']) : '';
    $house = isset($_POST['house']) ? sanitize($_POST['house']) : '';
    $dormitory = isset($_POST['dormitory']) ? sanitize($_POST['dormitory']) : '';
    $bed_number = isset($_POST['bed_number']) ? sanitize($_POST['bed_number']) : '';
    
    // Parent data
    $parent_full_name = isset($_POST['parent_full_name']) ? sanitize($_POST['parent_full_name']) : '';
    $parent_email = isset($_POST['parent_email']) ? sanitize($_POST['parent_email']) : '';
    $parent_phone = isset($_POST['parent_phone']) ? sanitize($_POST['parent_phone']) : '';
    $parent_national_id = isset($_POST['parent_national_id']) ? sanitize($_POST['parent_national_id']) : '';
    $parent_occupation = isset($_POST['parent_occupation']) ? sanitize($_POST['parent_occupation']) : '';
    $relationship = isset($_POST['relationship']) ? sanitize($_POST['relationship']) : 'Father';
    $emergency_contact = isset($_POST['emergency_contact']) ? sanitize($_POST['emergency_contact']) : '';
    
    // Validation
    if (empty($admission_number) || empty($first_name) || empty($last_name) || $class_id <= 0) {
        $message = "Please provide admission number, student names, and select a class.";
        $message_type = 'error';
    } elseif (empty($parent_full_name) || empty($parent_email)) {
        $message = "Please provide parent name and email.";
        $message_type = 'error';
    } else {
        try {
            // Check if admission number already exists (only among active students)
            $stmt = $db->prepare("SELECT COUNT(*) FROM students WHERE admission_number = ? AND status = 'active'");
            $stmt->execute([$admission_number]);
            if ($stmt->fetchColumn() > 0) {
                $message = "Admission number already exists for an active student!";
                $message_type = 'error';
            } else {
                // Check if parent email already exists
                $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
                $stmt->execute([$parent_email]);
                if ($stmt->fetchColumn() > 0) {
                    $message = "Parent email already exists!";
                    $message_type = 'error';
                } else {
                    // Start transaction
                    $db->beginTransaction();
                    
                    // Insert student
                    $stmt = $db->prepare("INSERT INTO students (admission_number, first_name, last_name, date_of_birth, gender, class_id, student_type, admission_date, address, medical_info, blood_group, religion, nationality, previous_school, transport_mode, house, dormitory, bed_number, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')");
                    $stmt->execute([$admission_number, $first_name, $last_name, $date_of_birth, $gender, $class_id, $student_type, $admission_date, $address, $medical_info, $blood_group, $religion, $nationality, $previous_school, $transport_mode, $house, $dormitory, $bed_number]);
                    $student_id = $db->lastInsertId();
                    
                    // Handle photo upload
                    if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
                        try {
                            $photo_path = handlePhotoUpload($_FILES['photo'], $student_id);
                            if ($photo_path) {
                                $stmt = $db->prepare("UPDATE students SET photo = ? WHERE id = ?");
                                $stmt->execute([$photo_path, $student_id]);
                            }
                        } catch (Exception $e) {
                            // Photo upload failed, but continue
                        }
                    }
                    
                    // Handle document uploads
                    if (isset($_POST['document_titles']) && is_array($_POST['document_titles'])) {
                        $document_titles = $_POST['document_titles'];
                        $upload_dir = 'uploads/students/documents/';
                        
                        if (!is_dir($upload_dir)) {
                            mkdir($upload_dir, 0777, true);
                        }
                        
                        foreach ($document_titles as $index => $title) {
                            if (!empty($title) && isset($_FILES['document_files']['name'][$index]) && $_FILES['document_files']['error'][$index] === UPLOAD_ERR_OK) {
                                $file_name = $_FILES['document_files']['name'][$index];
                                $file_tmp = $_FILES['document_files']['tmp_name'][$index];
                                $file_size = $_FILES['document_files']['size'][$index];
                                $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                                
                                // Validate file type
                                $allowed_types = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'];
                                if (in_array($file_ext, $allowed_types) && $file_size <= 5242880) { // 5MB max
                                    $new_file_name = $student_id . '_' . uniqid() . '.' . $file_ext;
                                    $file_path = $upload_dir . $new_file_name;
                                    
                                    if (move_uploaded_file($file_tmp, $file_path)) {
                                        // Save to database
                                        $stmt = $db->prepare("INSERT INTO student_documents (student_id, document_title, file_path, file_size) VALUES (?, ?, ?, ?)");
                                        $stmt->execute([$student_id, $title, $file_path, $file_size]);
                                    }
                                }
                            }
                        }
                    }
                    
                    // Use admission_number as parent username and parent_phone as password
                    $parent_username = $admission_number;
                    $plain_parent_password = $parent_phone;
                    $parent_password = password_hash($plain_parent_password, PASSWORD_DEFAULT);
                    
                    // Insert parent user
                    $stmt = $db->prepare("INSERT INTO users (username, email, password, full_name, role, status) VALUES (?, ?, ?, ?, 'parent', 'active')");
                    $stmt->execute([$parent_username, $parent_email, $parent_password, $parent_full_name]);
                    $parent_user_id = $db->lastInsertId();
                    
                    // Insert parent details
                    $stmt = $db->prepare("INSERT INTO parents (user_id, national_id, occupation, address, emergency_contact, phone) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$parent_user_id, $parent_national_id, $parent_occupation, $address, $emergency_contact, $parent_phone]);
                    $parent_id = $db->lastInsertId();
                    
                    // Link student to parent
                    $stmt = $db->prepare("INSERT INTO student_parents (student_id, parent_id, relationship, is_primary) VALUES (?, ?, ?, TRUE)");
                    $stmt->execute([$student_id, $parent_id, $relationship]);
                    
                    // Get class info for fee assignment
                    $stmt = $db->prepare("SELECT id FROM classes WHERE id = ?");
                    $stmt->execute([$class_id]);
                    $class_info = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($class_info) {
                        // Get current academic year and term
                        $stmt = $db->query("SELECT id, year_name FROM academic_years WHERE is_current = 1 LIMIT 1");
                        $current_year_data = $stmt->fetch(PDO::FETCH_ASSOC);
                        
                        $stmt = $db->query("SELECT term_number FROM terms WHERE is_current = 1 LIMIT 1");
                        $current_term_data = $stmt->fetch(PDO::FETCH_ASSOC);
                        
                        if ($current_year_data && $current_term_data) {
                            $academic_year = $current_year_data['year_name'];
                            $term = $current_term_data['term_number'];
                            
                            // Calculate total fees for this class
                            $stmt = $db->prepare("
                                SELECT SUM(amount) as total_fees
                                FROM fee_structure 
                                WHERE class_id = ? 
                                AND academic_year = ?
                                AND term = ?
                            ");
                            $stmt->execute([$class_id, $academic_year, $term]);
                            $fee_result = $stmt->fetch(PDO::FETCH_ASSOC);
                            
                            $total_fees = $fee_result['total_fees'] ?? 0;
                            
                            if ($total_fees > 0) {
                                // Insert initial fee balance
                                $stmt = $db->prepare("
                                    INSERT INTO student_fee_balances 
                                    (student_id, academic_year, term, total_fees, amount_paid, balance, last_updated)
                                    VALUES (?, ?, ?, ?, 0, ?, NOW())
                                ");
                                $stmt->execute([$student_id, $academic_year, $term, $total_fees, $total_fees]);
                            }
                        }
                    }
                    
                    $db->commit();
                    
                    $message = "Student '$first_name $last_name' and parent '$parent_full_name' added successfully!<br><strong>Parent Login Credentials:</strong><br>Username: $admission_number<br>Password: $plain_parent_password";
                    $message_type = 'success';
                    
                    // Redirect after 3 seconds
                    header("refresh:3;url=students.php");
                }
            }
        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $message = "Error adding student: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Get all classes for dropdown
$classes = $db->query("SELECT id, class_name, grade_level FROM classes ORDER BY grade_level, class_name")->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Add New Student";
include 'includes/header.php';
?>

<!-- Breadcrumb Navigation -->
<nav style="margin-bottom: 20px; padding: 12px 0;">
    <ol style="list-style: none; display: flex; align-items: center; gap: 8px; margin: 0; padding: 0; font-size: 14px; color: #5f6368;">
        <li style="display: flex; align-items: center;">
            <a href="super_admin_dashboard.php" style="color: #1976d2; text-decoration: none; display: flex; align-items: center; gap: 4px;">
                <span class="material-icons" style="font-size: 18px;">home</span>
                <span>Dashboard</span>
            </a>
        </li>
        <li style="display: flex; align-items: center;">
            <span class="material-icons" style="font-size: 18px;">chevron_right</span>
        </li>
        <li style="display: flex; align-items: center;">
            <a href="students.php" style="color: #1976d2; text-decoration: none; display: flex; align-items: center; gap: 4px;">
                <span class="material-icons" style="font-size: 18px;">school</span>
                <span>Students</span>
            </a>
        </li>
        <li style="display: flex; align-items: center;">
            <span class="material-icons" style="font-size: 18px;">chevron_right</span>
        </li>
        <li style="display: flex; align-items: center; color: #202124; font-weight: 500;">
            <span class="material-icons" style="font-size: 18px; margin-right: 4px;">person_add</span>
            <span>Add New Student</span>
        </li>
    </ol>
</nav>

<style>
.add-student-container {
    max-width: 100%;
    padding: 24px;
    background: #f5f5f5;
    min-height: calc(100vh - 64px);
}

.page-header {
    background: white;
    padding: 24px;
    border-radius: 8px;
    margin-bottom: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.page-header h1 {
    margin: 0;
    font-size: 28px;
    font-weight: 400;
    color: #212121;
}

.form-card {
    background: white;
    border-radius: 8px;
    padding: 32px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin-bottom: 24px;
}

.section-title {
    font-size: 20px;
    font-weight: 500;
    color: #1976d2;
    margin: 0 0 24px 0;
    padding-bottom: 12px;
    border-bottom: 2px solid #e0e0e0;
    display: flex;
    align-items: center;
    gap: 12px;
}

.form-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 20px;
    margin-bottom: 20px;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    font-weight: 500;
    color: #212121;
    font-size: 14px;
}

.form-group label .required {
    color: #f44336;
}

.form-control {
    width: 100%;
    padding: 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    transition: border-color 0.3s;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.2);
}

.photo-upload {
    display: flex;
    align-items: center;
    gap: 24px;
    padding: 20px;
    background: #f5f5f5;
    border-radius: 8px;
    margin-bottom: 24px;
}

.photo-preview {
    width: 120px;
    height: 120px;
    border-radius: 50%;
    background: #e0e0e0;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
}

.photo-preview img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.photo-preview .material-icons {
    font-size: 48px;
    color: #9e9e9e;
}

.btn {
    padding: 12px 24px;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.btn-primary {
    background: #1976d2;
    color: white;
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}

.btn-primary:hover {
    background: #1565c0;
    box-shadow: 0 4px 8px rgba(0,0,0,0.3);
}

.btn-secondary {
    background: #757575;
    color: white;
}

.btn-secondary:hover {
    background: #616161;
}

.alert {
    padding: 16px;
    border-radius: 4px;
    margin-bottom: 20px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.alert-success {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 4px solid #4caf50;
}

.alert-error {
    background: #ffebee;
    color: #c62828;
    border-left: 4px solid #f44336;
}

.form-actions {
    display: flex;
    gap: 12px;
    justify-content: flex-end;
    margin-top: 32px;
    padding-top: 24px;
    border-top: 2px solid #e0e0e0;
}

/* Compact monochrome layout */
.add-student-container { padding: 0 !important; background: var(--mono-bg) !important; min-height: 0 !important; }
.page-header {
    background: var(--mono-surface) !important;
    padding: 16px 18px !important;
    border: 1px solid var(--mono-border) !important;
    border-radius: 10px !important;
    box-shadow: none !important;
    margin-bottom: 12px !important;
}
.page-header h1 { font-size: 20px !important; font-weight: 600 !important; color: var(--mono-text) !important; display: flex; align-items: center; gap: 8px; }
.page-header h1 .material-icons { font-size: 22px !important; margin-right: 0 !important; color: var(--mono-muted) !important; }
.mode-tabs {
    display: flex;
    gap: 2px;
    margin-bottom: 12px;
    background: var(--mono-surface);
    border: 1px solid var(--mono-border);
    border-radius: 10px;
    padding: 4px;
}
.mode-tab {
    flex: 1;
    height: 30px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 0 12px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--mono-text-2);
    font-family: inherit;
    font-size: 12px;
    font-weight: 500;
    cursor: pointer;
    transition: background-color .15s ease, color .15s ease;
}
.mode-tab .material-icons { font-size: 16px; }
.mode-tab:hover { background: var(--mono-hover); color: var(--mono-text); }
.mode-tab.active { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; }
.form-card {
    background: var(--mono-surface) !important;
    border: 1px solid var(--mono-border) !important;
    border-radius: 10px !important;
    padding: 14px 16px !important;
    box-shadow: none !important;
    margin-bottom: 12px !important;
}
.section-title {
    font-size: 14px !important;
    font-weight: 600 !important;
    color: var(--mono-text) !important;
    margin: 0 0 10px !important;
    padding-bottom: 8px !important;
    border-bottom: 1px solid var(--mono-border) !important;
    gap: 8px !important;
}
.section-title .material-icons { font-size: 16px !important; color: var(--mono-muted) !important; }
.form-row { gap: 12px !important; margin-bottom: 12px !important; }
.form-group { margin-bottom: 12px !important; }
.form-group label { font-size: 10.5px !important; font-weight: 600 !important; color: var(--mono-muted) !important; text-transform: uppercase; letter-spacing: .3px; margin-bottom: 6px !important; }
.form-group label .required { color: var(--mono-text) !important; }
.form-control {
    height: 34px !important;
    padding: 0 10px !important;
    border: 1px solid var(--mono-border) !important;
    border-radius: 6px !important;
    background: var(--mono-surface) !important;
    color: var(--mono-text) !important;
    font-size: 12.5px !important;
}
.form-control:focus { border-color: var(--mono-border-strong) !important; box-shadow: 0 0 0 3px var(--mono-ring) !important; }
.form-group small { color: var(--mono-muted) !important; font-size: 11px !important; }
.photo-upload { padding: 12px !important; gap: 16px !important; background: var(--mono-surface-2) !important; border-radius: 8px !important; margin-bottom: 12px !important; }
.photo-preview { width: 96px !important; height: 96px !important; border-radius: 10px !important; background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; }
.photo-preview .material-icons { font-size: 36px !important; color: var(--mono-muted) !important; }
.btn { height: 30px !important; padding: 0 12px !important; border-radius: 6px !important; font-size: 12px !important; font-weight: 500 !important; text-transform: none !important; letter-spacing: 0 !important; gap: 6px !important; box-shadow: none !important; }
.btn .material-icons { font-size: 16px !important; }
.btn-primary { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; border: 1px solid var(--mono-border-strong) !important; }
.btn-primary:hover { opacity: .85; box-shadow: none !important; }
.btn-secondary, .form-actions .btn-secondary { background: transparent !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border-strong) !important; }
.form-actions .btn-secondary:hover { background: var(--mono-hover) !important; }
.alert { padding: 10px 12px !important; border-radius: 6px !important; font-size: 12.5px !important; margin-bottom: 12px !important; box-shadow: none !important; border-left-width: 3px !important; }
.alert-success, .alert-error { background: var(--mono-surface-2) !important; color: var(--mono-text) !important; border-left-color: var(--mono-border-strong) !important; }
.form-actions { margin-top: 14px !important; padding-top: 12px !important; border-top: 1px solid var(--mono-border) !important; }
</style>

<div class="add-student-container">
    <div class="page-header">
        <h1>
            <span class="material-icons" style="vertical-align: middle; margin-right: 8px; font-size: 32px;">person_add</span>
            Add New Student & Parent
        </h1>
        <button onclick="window.location.href='students.php'" class="material-btn" style="background: #5f6368; color: white; display: flex; align-items: center; gap: 8px;">
            <span class="material-icons">arrow_back</span>
            <span>BACK TO STUDENTS</span>
        </button>
    </div>

    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <?php echo $message; ?>
    </div>
    <?php endif; ?>

    <!-- ── Mode Tabs ── -->
    <div class="mode-tabs">
        <button type="button" id="tab-quick" class="mode-tab active" onclick="switchMode('quick')">
            <span class="material-icons">flash_on</span> Quick Add
        </button>
        <button type="button" id="tab-full" class="mode-tab" onclick="switchMode('full')">
            <span class="material-icons">person_add</span> Full Form
        </button>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════
         QUICK ADD PANEL
         ════════════════════════════════════════════════════════════════ -->
    <div id="panel-quick">
        <div class="form-card">
            <h2 class="section-title">
                <span class="material-icons">person_add</span>
                Student Details
            </h2>

            <form method="POST">
                <input type="hidden" name="action" value="quick_add_student">

                <div class="form-row">
                    <div class="form-group">
                        <label>Admission Number <span class="required">*</span></label>
                        <input type="text" name="admission_number" class="form-control" placeholder="e.g. ADM/2026/001"
                               value="<?php echo htmlspecialchars($_POST['admission_number'] ?? ''); ?>"
                               required autofocus>
                    </div>
                    <div class="form-group">
                        <label>Class (Optional)</label>
                        <select name="class_id" class="form-control">
                            <option value="">— Assign later —</option>
                            <?php foreach ($classes as $class): ?>
                            <option value="<?php echo $class['id']; ?>">
                                <?php echo htmlspecialchars($class['class_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>First Name <span class="required">*</span></label>
                        <input type="text" name="first_name" class="form-control" placeholder="First name"
                               value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>"
                               required>
                    </div>
                    <div class="form-group">
                        <label>Last Name <span class="required">*</span></label>
                        <input type="text" name="last_name" class="form-control" placeholder="Last name"
                               value="<?php echo htmlspecialchars($_POST['last_name'] ?? ''); ?>"
                               required>
                    </div>
                </div>

                <div class="form-group">
                    <label>Parent Phone Number <span class="required">*</span></label>
                    <input type="tel" name="parent_phone" class="form-control"
                           placeholder="e.g. 0712345678"
                           value="<?php echo htmlspecialchars($_POST['parent_phone'] ?? ''); ?>"
                           required>
                </div>

                <div class="form-actions">
                    <button type="button" onclick="window.location.href='students.php'" class="btn btn-secondary">
                        <span class="material-icons">cancel</span> Cancel
                    </button>
                    <button type="submit" class="btn btn-primary">
                        <span class="material-icons">save</span> Add Student
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════
         FULL FORM PANEL
         ════════════════════════════════════════════════════════════════ -->
    <div id="panel-full" style="display:none;">

    <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="action" value="add_student">
        
        <!-- Student Photo -->
        <div class="form-card">
            <h2 class="section-title">
                <span class="material-icons">photo_camera</span>
                Student Photo
            </h2>
            <div class="photo-upload">
                <div class="photo-preview" id="photoPreview">
                    <span class="material-icons">person</span>
                </div>
                <div>
                    <label for="photo" class="btn btn-primary">
                        <span class="material-icons">upload</span>
                        Choose Photo
                    </label>
                    <input type="file" name="photo" id="photo" accept="image/*" style="display: none;" onchange="previewPhoto(this)">
                    <p style="margin: 8px 0 0 0; color: #757575; font-size: 13px;">Max size: 2MB. Formats: JPG, PNG, GIF</p>
                </div>
            </div>
        </div>

        <!-- Student Information -->
        <div class="form-card">
            <h2 class="section-title">
                <span class="material-icons">school</span>
                Student Information
            </h2>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Admission Number <span class="required">*</span></label>
                    <input type="text" name="admission_number" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Class <span class="required">*</span></label>
                    <select name="class_id" class="form-control" required>
                        <option value="">Select Class</option>
                        <?php foreach ($classes as $class): ?>
                        <option value="<?php echo $class['id']; ?>"><?php echo htmlspecialchars($class['class_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>First Name <span class="required">*</span></label>
                    <input type="text" name="first_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Last Name <span class="required">*</span></label>
                    <input type="text" name="last_name" class="form-control" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Date of Birth</label>
                    <input type="date" name="date_of_birth" class="form-control">
                </div>
                <div class="form-group">
                    <label>Gender</label>
                    <select name="gender" class="form-control">
                        <option value="">Select Gender</option>
                        <option value="Male">Male</option>
                        <option value="Female">Female</option>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Student Type</label>
                    <select name="student_type" class="form-control">
                        <option value="Day Scholar">Day Scholar</option>
                        <option value="Boarding">Boarding</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Admission Date</label>
                    <input type="date" name="admission_date" class="form-control" value="<?php echo date('Y-m-d'); ?>">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Blood Group</label>
                    <select name="blood_group" class="form-control">
                        <option value="">Select Blood Group</option>
                        <option value="A+">A+</option>
                        <option value="A-">A-</option>
                        <option value="B+">B+</option>
                        <option value="B-">B-</option>
                        <option value="AB+">AB+</option>
                        <option value="AB-">AB-</option>
                        <option value="O+">O+</option>
                        <option value="O-">O-</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Religion</label>
                    <input type="text" name="religion" class="form-control" placeholder="e.g., Christian, Muslim, Hindu">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Nationality</label>
                    <input type="text" name="nationality" class="form-control" value="Kenyan">
                </div>
                <div class="form-group">
                    <label>Transport Mode</label>
                    <select name="transport_mode" class="form-control">
                        <option value="">Select Transport</option>
                        <option value="School Bus">School Bus</option>
                        <option value="Private">Private</option>
                        <option value="Walking">Walking</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label>Address</label>
                <textarea name="address" class="form-control" rows="3" placeholder="Student's home address"></textarea>
            </div>

            <div class="form-group">
                <label>Medical Information</label>
                <textarea name="medical_info" class="form-control" rows="3" placeholder="Any medical conditions, allergies, or special needs"></textarea>
            </div>

            <div class="form-group">
                <label>Previous School</label>
                <input type="text" name="previous_school" class="form-control" placeholder="Name of previous school (if any)">
            </div>
        </div>

        <!-- Parent Information -->
        <div class="form-card">
            <h2 class="section-title">
                <span class="material-icons">family_restroom</span>
                Parent/Guardian Information
            </h2>

            <div class="form-row">
                <div class="form-group">
                    <label>Full Name <span class="required">*</span></label>
                    <input type="text" name="parent_full_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Relationship</label>
                    <select name="relationship" class="form-control">
                        <option value="Father">Father</option>
                        <option value="Mother">Mother</option>
                        <option value="Guardian">Guardian</option>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Email <span class="required">*</span></label>
                    <input type="email" name="parent_email" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Phone Number <span class="required">*</span></label>
                    <input type="tel" name="parent_phone" class="form-control" required placeholder="e.g., 0712345678">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>National ID</label>
                    <input type="text" name="parent_national_id" class="form-control">
                </div>
                <div class="form-group">
                    <label>Occupation</label>
                    <input type="text" name="parent_occupation" class="form-control">
                </div>
            </div>

            <div class="form-group">
                <label>Emergency Contact</label>
                <input type="tel" name="emergency_contact" class="form-control" placeholder="Alternative phone number">
            </div>

            <div style="background: #e3f2fd; padding: 16px; border-radius: 4px; border-left: 4px solid #1976d2; margin-top: 20px;">
                <strong style="color: #1976d2;">📝 Parent Login Credentials:</strong>
                <p style="margin: 8px 0 0 0; color: #5f6368; font-size: 14px;">
                    Username will be the <strong>Admission Number</strong><br>
                    Password will be the <strong>Parent Phone Number</strong>
                </p>
            </div>
        </div>

        <!-- Student Documents -->
        <div class="form-card">
            <h2 class="section-title">
                <span class="material-icons">attach_file</span>
                Student Documents (Optional)
            </h2>
            
            <div id="documentsContainer">
                <div class="document-row" style="display: grid; grid-template-columns: 1fr 1fr auto; gap: 12px; margin-bottom: 12px; align-items: end;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label>Document Title</label>
                        <input type="text" name="document_titles[]" class="form-control" placeholder="e.g., Birth Certificate">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label>Choose File</label>
                        <input type="file" name="document_files[]" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
                    </div>
                    <button type="button" onclick="removeDocumentRow(this)" class="btn" style="background: #f44336; color: white; padding: 12px;">
                        <span class="material-icons">delete</span>
                    </button>
                </div>
            </div>
            
            <button type="button" onclick="addDocumentRow()" class="btn" style="background: #4caf50; color: white; margin-top: 12px;">
                <span class="material-icons">add</span>
                Add Another Document
            </button>
            
            <p style="margin: 12px 0 0 0; color: #757575; font-size: 13px;">
                Accepted formats: PDF, JPG, PNG, DOC, DOCX. Max size: 5MB per file.
            </p>
        </div>

        <div class="form-actions">
            <a href="students.php" class="btn btn-secondary">
                <span class="material-icons">cancel</span>
                Cancel
            </a>
            <button type="submit" class="btn btn-primary">
                <span class="material-icons">save</span>
                Add Student
            </button>
        </div>
    </form>
    </div><!-- /panel-full -->
</div><!-- /add-student-container -->

<script>
/* ── Tab switcher ── */
function switchMode(mode) {
    const quickPanel = document.getElementById('panel-quick');
    const fullPanel  = document.getElementById('panel-full');
    const tabQuick   = document.getElementById('tab-quick');
    const tabFull    = document.getElementById('tab-full');

    var isQuick = (mode === 'quick');
    quickPanel.style.display = isQuick ? '' : 'none';
    fullPanel.style.display  = isQuick ? 'none' : '';
    tabQuick.classList.toggle('active', isQuick);
    tabFull.classList.toggle('active', !isQuick);
}

document.addEventListener('DOMContentLoaded', function() {
    <?php if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'quick_add_student'): ?>
    // Stay on Quick Add tab after a quick-add attempt
    switchMode('quick');
    <?php endif; ?>
});

/* ── Full form scripts ── */
function previewPhoto(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('photoPreview').innerHTML = '<img src="' + e.target.result + '" alt="Student Photo">';
        }
        reader.readAsDataURL(input.files[0]);
    }
}

function addDocumentRow() {
    const container = document.getElementById('documentsContainer');
    const newRow = document.createElement('div');
    newRow.className = 'document-row';
    newRow.style.cssText = 'display: grid; grid-template-columns: 1fr 1fr auto; gap: 12px; margin-bottom: 12px; align-items: end;';
    newRow.innerHTML = `
        <div class="form-group" style="margin-bottom: 0;">
            <label>Document Title</label>
            <input type="text" name="document_titles[]" class="form-control" placeholder="e.g., Birth Certificate">
        </div>
        <div class="form-group" style="margin-bottom: 0;">
            <label>Choose File</label>
            <input type="file" name="document_files[]" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
        </div>
        <button type="button" onclick="removeDocumentRow(this)" class="btn" style="background: #f44336; color: white; padding: 12px;">
            <span class="material-icons">delete</span>
        </button>
    `;
    container.appendChild(newRow);
}

function removeDocumentRow(button) {
    const row = button.closest('.document-row');
    if (document.querySelectorAll('.document-row').length > 1) {
        row.remove();
    } else {
        alert('At least one document row must remain.');
    }
}
</script>

<?php include 'includes/footer.php'; ?>
