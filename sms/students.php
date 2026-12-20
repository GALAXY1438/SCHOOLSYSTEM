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

// Make sure the optional Ministry identity columns exist (student UPI / ULI).
try {
    ensure_general_info_columns($db);
} catch (Throwable $e) {
    // Ignore — the form simply falls back to the existing columns.
}

// Handle GET requests for AJAX
if (isset($_GET['get_incident'])) {
    $incident_id = (int)$_GET['get_incident'];
    try {
        $stmt = $db->prepare("SELECT dr.*, 
                                     CONCAT(s.first_name, ' ', s.last_name) as student_name,
                                     c.class_name
                              FROM disciplinary_records dr
                              INNER JOIN students s ON dr.student_id = s.id
                              LEFT JOIN classes c ON s.class_id = c.id
                              WHERE dr.id = ?");
        $stmt->execute([$incident_id]);
        $incident = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($incident) {
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'incident' => $incident]);
        } else {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Incident not found']);
        }
        exit;
    } catch (Exception $e) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// Handle file upload
function handlePhotoUpload($file, $student_id) {
    if (!isset($file) || $file['error'] !== UPLOAD_ERR_OK) {
        return null;
    }
    
    $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
    $max_size = 2 * 1024 * 1024; // 2MB
    
    if (!in_array($file['type'], $allowed_types)) {
        throw new Exception("Only JPEG, PNG, and GIF images are allowed.");
    }
    
    if ($file['size'] > $max_size) {
        throw new Exception("File size must be less than 2MB.");
    }
    
    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = 'student_' . $student_id . '_' . time() . '.' . $extension;
    $upload_path = 'uploads/students/photos/' . $filename;
    
    if (move_uploaded_file($file['tmp_name'], $upload_path)) {
        return $upload_path;
    } else {
        throw new Exception("Failed to upload photo.");
    }
}

// Handle form submissions
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_student':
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
                $upi_number = isset($_POST['upi_number']) ? sanitize($_POST['upi_number']) : '';
                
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
                    break;
                }
                
                if (empty($parent_full_name) || empty($parent_email)) {
                    $message = "Please provide parent name and email.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    // Check if admission number already exists (only among active students)
                    $stmt = $db->prepare("SELECT COUNT(*) FROM students WHERE admission_number = ? AND status = 'active'");
                    $stmt->execute([$admission_number]);
                    if ($stmt->fetchColumn() > 0) {
                        $message = "Admission number already exists for an active student!";
                        $message_type = 'error';
                        break;
                    }
                    
                    // Check if parent email already exists
                    $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
                    $stmt->execute([$parent_email]);
                    if ($stmt->fetchColumn() > 0) {
                        $message = "Parent email already exists!";
                        $message_type = 'error';
                        break;
                    }
                    
                    // Start transaction
                    $db->beginTransaction();
                    
                    // Insert student
                    $stmt = $db->prepare("INSERT INTO students (admission_number, first_name, last_name, date_of_birth, gender, class_id, student_type, admission_date, address, medical_info, blood_group, religion, nationality, previous_school, transport_mode, house, dormitory, bed_number, upi_number, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')");
                    $stmt->execute([$admission_number, $first_name, $last_name, $date_of_birth, $gender, $class_id, $student_type, $admission_date, $address, $medical_info, $blood_group, $religion, $nationality, $previous_school, $transport_mode, $house, $dormitory, $bed_number, $upi_number]);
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
                            // Photo upload failed, but continue with student creation
                            $message .= " (Photo upload failed: " . $e->getMessage() . ")";
                        }
                    }
                    
                    // Handle document uploads
                    if (isset($_POST['document_titles']) && is_array($_POST['document_titles'])) {
                        $document_titles = $_POST['document_titles'];
                        $upload_dir = 'uploads/student_documents/';
                        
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
                    $plain_parent_password = $parent_phone; // Password is parent phone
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
                    
                    // Automatically assign fee balance based on grade and boarding status
                    // Get class grade level
                    $stmt = $db->prepare("SELECT grade_level FROM classes WHERE id = ?");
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
                                SELECT fs.total_amount
                                FROM classes c
                                JOIN fee_structures fs
                                  ON fs.grade_id = (SELECT id FROM cbc_grades WHERE grade_name = c.grade_level)
                                 AND fs.student_type = ?
                                 AND fs.academic_year = ?
                                 AND fs.term = ?
                                WHERE c.id = ?
                                LIMIT 1
                            ");
                            $stmt->execute([$student_type, $academic_year, $term, $class_id]);
                            $fee_result = $stmt->fetch(PDO::FETCH_ASSOC);
                            
                            $total_fees = $fee_result['total_amount'] ?? 0;
                            
                            if ($total_fees > 0) {
                                // Insert initial fee balance
                                $stmt = $db->prepare("
                                    INSERT INTO student_fee_balances 
                                    (student_id, academic_year, term, total_fees, amount_paid, balance)
                                    VALUES (?, ?, ?, ?, 0, ?)
                                ");
                                $stmt->execute([$student_id, $academic_year, $term, $total_fees, $total_fees]);
                            }
                        }
                    }
                    
                    $db->commit();
                    
                    $message = "Student '$first_name $last_name' and parent '$parent_full_name' added successfully!<br><strong>Parent Login Credentials:</strong><br>Username: $admission_number<br>Password: $plain_parent_password";
                    $message_type = 'success';
                } catch (PDOException $e) {
                    $db->rollBack();
                    $message = "Error adding student: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'edit_student':
                $student_id = isset($_POST['student_id']) ? (int)$_POST['student_id'] : 0;
                $parent_id = isset($_POST['parent_id']) ? (int)$_POST['parent_id'] : 0;
                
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
                $upi_number = isset($_POST['upi_number']) ? sanitize($_POST['upi_number']) : '';
                
                // Parent data
                $parent_full_name = isset($_POST['parent_full_name']) ? sanitize($_POST['parent_full_name']) : '';
                $parent_email = isset($_POST['parent_email']) ? sanitize($_POST['parent_email']) : '';
                $parent_phone = isset($_POST['parent_phone']) ? sanitize($_POST['parent_phone']) : '';
                $parent_national_id = isset($_POST['parent_national_id']) ? sanitize($_POST['parent_national_id']) : '';
                $parent_occupation = isset($_POST['parent_occupation']) ? sanitize($_POST['parent_occupation']) : '';
                $relationship = isset($_POST['relationship']) ? sanitize($_POST['relationship']) : 'Father';
                $emergency_contact = isset($_POST['emergency_contact']) ? sanitize($_POST['emergency_contact']) : '';
                
                // Validation
                if ($student_id <= 0) {
                    $message = "Invalid student ID.";
                    $message_type = 'error';
                    break;
                }
                
                if (empty($admission_number) || empty($first_name) || empty($last_name) || $class_id <= 0) {
                    $message = "Please provide admission number, student names, and select a class.";
                    $message_type = 'error';
                    break;
                }
                
                if (empty($parent_full_name) || empty($parent_email)) {
                    $message = "Please provide parent name and email.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    $db->beginTransaction();
                    
                    // Update student
                    $stmt = $db->prepare("UPDATE students SET 
                        admission_number = ?, first_name = ?, last_name = ?, date_of_birth = ?, 
                        gender = ?, class_id = ?, student_type = ?, admission_date = ?, 
                        address = ?, medical_info = ?, blood_group = ?, religion = ?, 
                        nationality = ?, previous_school = ?, transport_mode = ?, 
                        house = ?, dormitory = ?, bed_number = ?, upi_number = ?
                        WHERE id = ?");
                    $stmt->execute([
                        $admission_number, $first_name, $last_name, $date_of_birth,
                        $gender, $class_id, $student_type, $admission_date,
                        $address, $medical_info, $blood_group, $religion,
                        $nationality, $previous_school, $transport_mode,
                        $house, $dormitory, $bed_number, $upi_number, $student_id
                    ]);
                    
                    // Handle photo upload
                    if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
                        try {
                            $photo_path = handlePhotoUpload($_FILES['photo'], $student_id);
                            if ($photo_path) {
                                $stmt = $db->prepare("UPDATE students SET photo = ? WHERE id = ?");
                                $stmt->execute([$photo_path, $student_id]);
                            }
                        } catch (Exception $e) {
                            $message .= " (Photo upload failed: " . $e->getMessage() . ")";
                        }
                    }
                    
                    // Handle new document uploads
                    if (isset($_POST['new_document_titles']) && is_array($_POST['new_document_titles'])) {
                        $document_titles = $_POST['new_document_titles'];
                        $upload_dir = 'uploads/student_documents/';
                        
                        if (!is_dir($upload_dir)) {
                            mkdir($upload_dir, 0777, true);
                        }
                        
                        foreach ($document_titles as $index => $title) {
                            if (!empty($title) && isset($_FILES['new_document_files']['name'][$index]) && $_FILES['new_document_files']['error'][$index] === UPLOAD_ERR_OK) {
                                $file_name = $_FILES['new_document_files']['name'][$index];
                                $file_tmp = $_FILES['new_document_files']['tmp_name'][$index];
                                $file_size = $_FILES['new_document_files']['size'][$index];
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
                    
                    // Update parent information if parent_id exists
                    if ($parent_id > 0) {
                        // Get user_id from parent
                        $stmt = $db->prepare("SELECT user_id FROM parents WHERE id = ?");
                        $stmt->execute([$parent_id]);
                        $user_id = $stmt->fetchColumn();
                        
                        if ($user_id) {
                            // Update user
                            $stmt = $db->prepare("UPDATE users SET full_name = ?, email = ? WHERE id = ?");
                            $stmt->execute([$parent_full_name, $parent_email, $user_id]);
                            
                            // Update parent details
                            $stmt = $db->prepare("UPDATE parents SET national_id = ?, occupation = ?, address = ?, emergency_contact = ?, phone = ? WHERE id = ?");
                            $stmt->execute([$parent_national_id, $parent_occupation, $address, $emergency_contact, $parent_phone, $parent_id]);
                            
                            // Update relationship
                            $stmt = $db->prepare("UPDATE student_parents SET relationship = ? WHERE student_id = ? AND parent_id = ?");
                            $stmt->execute([$relationship, $student_id, $parent_id]);
                        }
                    }
                    
                    $db->commit();
                    
                    $message = "Student '$first_name $last_name' updated successfully!";
                    $message_type = 'success';
                    
                    // Redirect to students page
                    header("Location: students?message=" . urlencode($message) . "&type=success");
                    exit;
                    
                } catch (PDOException $e) {
                    $db->rollBack();
                    $message = "Error updating student: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'delete_student':
                $student_id = isset($_POST['student_id']) ? (int)$_POST['student_id'] : 0;
                
                if ($student_id <= 0) {
                    $message = "Invalid student ID.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    $db->beginTransaction();
                    
                    // Get student name for confirmation message
                    $stmt = $db->prepare("SELECT CONCAT(first_name, ' ', last_name) as full_name FROM students WHERE id = ?");
                    $stmt->execute([$student_id]);
                    $student_name = $stmt->fetchColumn();
                    
                    if (!$student_name) {
                        throw new Exception("Student not found!");
                    }
                    
                    // Delete related records in order (foreign key constraints)
                    
                    // Delete exam results
                    $stmt = $db->prepare("DELETE FROM student_exam_results WHERE student_id = ?");
                    $stmt->execute([$student_id]);
                    
                    // Delete exam positions
                    $stmt = $db->prepare("DELETE FROM exam_positions WHERE student_id = ?");
                    $stmt->execute([$student_id]);
                    
                    // Delete student-parent relationships
                    $stmt = $db->prepare("DELETE FROM student_parents WHERE student_id = ?");
                    $stmt->execute([$student_id]);
                    
                    // Delete SMS logs related to this student
                    $stmt = $db->prepare("DELETE FROM sms_logs WHERE recipient_type = 'student' AND recipient_id = ?");
                    $stmt->execute([$student_id]);
                    
                    // Finally delete the student
                    $stmt = $db->prepare("DELETE FROM students WHERE id = ?");
                    $stmt->execute([$student_id]);
                    
                    $db->commit();
                    
                    $message = "Student '$student_name' has been permanently deleted along with all related records.";
                    $message_type = 'success';
                    
                } catch (Exception $e) {
                    $db->rollBack();
                    $message = "Error deleting student: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;

            case 'delete_students_bulk': {
                // Bulk-delete the students the user selected (the "Clear all"
                // action sends the ids of every row currently visible).
                $ids = array_values(array_filter(
                    array_map('intval', (array)($_POST['student_ids'] ?? [])),
                    static function ($v) { return $v > 0; }
                ));
                if (empty($ids)) {
                    $message = "Select at least one student to delete.";
                    $message_type = 'error';
                    break;
                }

                try {
                    $db->beginTransaction();
                    $ph = implode(',', array_fill(0, count($ids), '?'));
                    $db->prepare("DELETE FROM student_exam_results WHERE student_id IN ($ph)")->execute($ids);
                    $db->prepare("DELETE FROM exam_positions WHERE student_id IN ($ph)")->execute($ids);
                    $db->prepare("DELETE FROM student_parents WHERE student_id IN ($ph)")->execute($ids);
                    $db->prepare("DELETE FROM sms_logs WHERE recipient_type = 'student' AND recipient_id IN ($ph)")->execute($ids);
                    $del = $db->prepare("DELETE FROM students WHERE id IN ($ph)");
                    $del->execute($ids);
                    $deleted = $del->rowCount();
                    $db->commit();

                    $message = $deleted . " student record" . ($deleted === 1 ? '' : 's') . " permanently deleted.";
                    $message_type = 'success';
                } catch (Exception $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    $message = "Error deleting students: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
            }
                
            case 'add_disciplinary':
                $student_id = (int)$_POST['student_id'];
                $incident_date = sanitize($_POST['incident_date']);
                $incident_type = sanitize($_POST['incident_type']);
                $severity = sanitize($_POST['severity']);
                $description = sanitize($_POST['description']);
                $action_taken = sanitize($_POST['action_taken']);
                $reported_by = sanitize($_POST['reported_by']);
                $status = sanitize($_POST['status']);
                
                try {
                    $stmt = $db->prepare("INSERT INTO disciplinary_records (student_id, incident_date, incident_type, severity, description, action_taken, reported_by, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$student_id, $incident_date, $incident_type, $severity, $description, $action_taken, $reported_by, $status]);
                    
                    $message = "Disciplinary record added successfully!";
                    $message_type = 'success';
                } catch (Exception $e) {
                    $message = "Error adding disciplinary record: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'update_disciplinary':
                $record_id = (int)$_POST['incident_id'];
                $incident_date = sanitize($_POST['incident_date']);
                $incident_type = sanitize($_POST['incident_type']);
                $severity = sanitize($_POST['severity']);
                $description = sanitize($_POST['description']);
                $action_taken = sanitize($_POST['action_taken']);
                $reported_by = sanitize($_POST['reported_by']);
                $status = sanitize($_POST['status']);
                
                try {
                    $stmt = $db->prepare("UPDATE disciplinary_records SET incident_date = ?, incident_type = ?, severity = ?, description = ?, action_taken = ?, reported_by = ?, status = ? WHERE id = ?");
                    $stmt->execute([$incident_date, $incident_type, $severity, $description, $action_taken, $reported_by, $status, $record_id]);
                    
                    $message = "Disciplinary record updated successfully!";
                    $message_type = 'success';
                } catch (Exception $e) {
                    $message = "Error updating disciplinary record: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'delete_disciplinary':
                $record_id = (int)$_POST['incident_id'];
                
                try {
                    $stmt = $db->prepare("DELETE FROM disciplinary_records WHERE id = ?");
                    $stmt->execute([$record_id]);
                    
                    $message = "Disciplinary record deleted successfully!";
                    $message_type = 'success';
                } catch (Exception $e) {
                    $message = "Error deleting disciplinary record: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'upload_document':
                $student_id = (int)$_POST['student_id'];
                $document_type = sanitize($_POST['document_type']);
                $description = sanitize($_POST['description']);
                
                try {
                    if (!isset($_FILES['document_file']) || $_FILES['document_file']['error'] !== UPLOAD_ERR_OK) {
                        throw new Exception("Please select a file to upload.");
                    }
                    
                    $file = $_FILES['document_file'];
                    $max_size = 5 * 1024 * 1024; // 5MB
                    
                    if ($file['size'] > $max_size) {
                        throw new Exception("File size must be less than 5MB.");
                    }
                    
                    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
                    $filename = 'doc_' . $student_id . '_' . time() . '.' . $extension;
                    $upload_dir = 'uploads/student_documents/';
                    
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0755, true);
                    }
                    
                    $file_path = $upload_dir . $filename;
                    
                    if (move_uploaded_file($file['tmp_name'], $file_path)) {
                        $stmt = $db->prepare("INSERT INTO student_documents (student_id, document_title, file_path, file_size) VALUES (?, ?, ?, ?)");
                        $stmt->execute([$student_id, $document_type !== '' ? $document_type : $file['name'], $file_path, $file['size']]);
                        
                        $message = "Document uploaded successfully!";
                        $message_type = 'success';
                    } else {
                        throw new Exception("Failed to upload document.");
                    }
                } catch (Exception $e) {
                    $message = "Error uploading document: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'delete_document':
                $document_id = (int)$_POST['document_id'];
                
                try {
                    // Get file path before deleting
                    $stmt = $db->prepare("SELECT file_path FROM student_documents WHERE id = ?");
                    $stmt->execute([$document_id]);
                    $file_path = $stmt->fetchColumn();
                    
                    // Delete from database
                    $stmt = $db->prepare("DELETE FROM student_documents WHERE id = ?");
                    $stmt->execute([$document_id]);
                    
                    // Delete physical file
                    if ($file_path && file_exists($file_path)) {
                        unlink($file_path);
                    }
                    
                    $message = "Document deleted successfully!";
                    $message_type = 'success';
                } catch (Exception $e) {
                    $message = "Error deleting document: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;

            // ── Transfer student out ──────────────────────────────────────────
            case 'transfer_student':
                $student_id       = (int)$_POST['student_id'];
                $destination      = sanitize($_POST['destination_school'] ?? '');
                $transfer_reason  = sanitize($_POST['transfer_reason'] ?? '');
                $transfer_date    = sanitize($_POST['transfer_date'] ?? date('Y-m-d'));

                if (!$student_id) {
                    $message = "Invalid student.";
                    $message_type = 'error';
                    break;
                }
                try {
                    // Auto-add transfer columns if they don't exist yet
                    try {
                        $db->exec("ALTER TABLE students ADD COLUMN IF NOT EXISTS transfer_date DATE DEFAULT NULL");
                        $db->exec("ALTER TABLE students ADD COLUMN IF NOT EXISTS transfer_destination VARCHAR(200) DEFAULT NULL");
                        $db->exec("ALTER TABLE students ADD COLUMN IF NOT EXISTS transfer_reason TEXT DEFAULT NULL");
                    } catch (PDOException $ignored) {}

                    $stmt = $db->prepare("
                        UPDATE students
                        SET status = 'transferred',
                            transfer_date = ?,
                            transfer_destination = ?,
                            transfer_reason = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$transfer_date, $destination, $transfer_reason, $student_id]);

                    // Get student name for message
                    $s = $db->prepare("SELECT CONCAT(first_name,' ',last_name) as name FROM students WHERE id = ?");
                    $s->execute([$student_id]);
                    $sname = $s->fetchColumn() ?: 'Student';

                    $message = "✅ {$sname} has been marked as transferred" . ($destination ? " to {$destination}" : "") . ".";
                    $message_type = 'success';
                } catch (Exception $e) {
                    $message = "Error: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;

            // ── Update student status (activate / suspend / graduate) ─────────
            case 'update_student_status':
                $student_id  = (int)$_POST['student_id'];
                $new_status  = sanitize($_POST['new_status'] ?? '');
                $allowed     = ['active', 'suspended', 'graduated', 'transferred'];

                if (!$student_id || !in_array($new_status, $allowed)) {
                    $message = "Invalid request.";
                    $message_type = 'error';
                    break;
                }
                try {
                    if ($new_status === 'graduated') {
                        // Record the academic year the student left (used by the
                        // Alumni year filter / grouping).
                        $grad_year = (int)preg_replace('/\D.*/', '', (string)getCurrentAcademicYear());
                        if ($grad_year <= 0) {
                            $grad_year = (int)date('Y');
                        }
                        $db->prepare("UPDATE students SET status = ?, graduation_year = ? WHERE id = ?")
                           ->execute([$new_status, $grad_year, $student_id]);
                    } else {
                        $db->prepare("UPDATE students SET status = ?, graduation_year = NULL WHERE id = ?")
                           ->execute([$new_status, $student_id]);
                    }

                    $s = $db->prepare("SELECT CONCAT(first_name,' ',last_name) as name FROM students WHERE id = ?");
                    $s->execute([$student_id]);
                    $sname = $s->fetchColumn() ?: 'Student';

                    $labels = [
                        'active'      => 'set back to Active',
                        'suspended'   => 'Suspended',
                        'graduated'   => 'marked as Alumni/Graduated',
                        'transferred' => 'marked as Transferred',
                    ];
                    $message = "✅ {$sname} has been {$labels[$new_status]}.";
                    $message_type = 'success';

                    // Redirect to the new status tab
                    header("Location: students?status={$new_status}&success=" . urlencode($message));
                    exit;
                } catch (Exception $e) {
                    $message = "Error: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
        }
    }
}

// Get status filter from URL
$status_filter = isset($_GET['status']) ? sanitize($_GET['status']) : 'active';
// Alumni year filter (only meaningful when viewing graduated students).
$year_filter = isset($_GET['year']) ? trim((string)$_GET['year']) : '';
$year_filter = ($year_filter !== '' && ctype_digit($year_filter)) ? (int)$year_filter : '';

// Get all students with enhanced information
try {
    $students_query = "SELECT s.*, 
                              c.class_name, c.grade_level, c.stream_name,
                              GROUP_CONCAT(CONCAT(u.full_name, ' (', sp.relationship, ')') SEPARATOR ', ') as parents,
                              COUNT(sp.parent_id) as parent_count,
                              MAX(p.phone) as parent_phone
                       FROM students s 
                       LEFT JOIN classes c ON s.class_id = c.id
                       LEFT JOIN student_parents sp ON s.id = sp.student_id
                       LEFT JOIN parents p ON sp.parent_id = p.id
                       LEFT JOIN users u ON p.user_id = u.id
                       WHERE s.status = ?";
    $student_params = [$status_filter];
    if ($status_filter === 'graduated' && $year_filter !== '') {
        $students_query .= " AND s.graduation_year = ?";
        $student_params[] = $year_filter;
    }
    $students_query .= "
                       GROUP BY s.id, c.id
                       ORDER BY " . ($status_filter === 'graduated' ? "s.graduation_year DESC, " : "") . "s.admission_number";
    $stmt = $db->prepare($students_query);
    $stmt->execute($student_params);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $students = [];
    if (empty($message)) {
        $message = "Error fetching students: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Distinct graduation years, for the Alumni "Year" filter/grouping.
$grad_years = [];
if ($status_filter === 'graduated') {
    try {
        $grad_years = $db->query("SELECT DISTINCT graduation_year FROM students
                                  WHERE status = 'graduated' AND graduation_year IS NOT NULL
                                  ORDER BY graduation_year DESC")->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $e) {
        $grad_years = [];
    }
}

// Get student counts by status
try {
    $stmt = $db->query("SELECT 
                            SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count,
                            SUM(CASE WHEN status = 'graduated' THEN 1 ELSE 0 END) as graduated_count,
                            SUM(CASE WHEN status = 'transferred' THEN 1 ELSE 0 END) as transferred_count,
                            SUM(CASE WHEN status = 'suspended' THEN 1 ELSE 0 END) as suspended_count
                        FROM students");
    $counts = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $counts = ['active_count' => 0, 'graduated_count' => 0, 'transferred_count' => 0, 'suspended_count' => 0];
}

// Get all classes for dropdown
try {
    $classes_query = "SELECT id, class_name, grade_level, stream_name FROM classes ORDER BY grade_level, stream_name";
    $classes = $db->query($classes_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $classes = [];
}

// Get school name for print header
try {
    $stmt_school = $db->query("SELECT school_name FROM school_settings WHERE id = 1 LIMIT 1");
    $school_settings_row = $stmt_school->fetch(PDO::FETCH_ASSOC);
    $print_school_name = $school_settings_row['school_name'] ?? 'School Management System';
} catch (Exception $e) {
    $print_school_name = 'School Management System';
}

// Get all disciplinary records
try {
    $disciplinary_query = "SELECT dr.*, 
                                  s.first_name, s.last_name, s.admission_number,
                                  c.class_name
                           FROM disciplinary_records dr
                           INNER JOIN students s ON dr.student_id = s.id
                           LEFT JOIN classes c ON s.class_id = c.id
                           ORDER BY dr.incident_date DESC, dr.created_at DESC";
    $disciplinary_records = $db->query($disciplinary_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $disciplinary_records = [];
}

// Get all student documents
try {
    $documents_query = "SELECT sd.*, 
                               s.first_name, s.last_name, s.admission_number
                        FROM student_documents sd
                        INNER JOIN students s ON sd.student_id = s.id
                        ORDER BY sd.created_at DESC, sd.id DESC";
    $documents = $db->query($documents_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $documents = [];
}

$page_title = "Students Management";

// Check for URL parameters (from redirects)
if (isset($_GET['message']) && isset($_GET['type'])) {
    $message = $_GET['message'];
    $message_type = $_GET['type'];
}

include 'includes/header.php';
?>

<script>
// PHP → JS globals for Print List
const PHP_SCHOOL_NAME = <?php echo json_encode($print_school_name); ?>;
const PHP_CLASSES     = <?php echo json_encode(array_values($classes)); ?>;
</script>

<style>
.status-filter-btn {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px 20px;
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    background: white;
    color: #5f6368;
    text-decoration: none;
    transition: all 0.2s;
    flex: 1;
    min-width: 180px;
}

.status-filter-btn:hover {
    border-color: #1976d2;
    background: #f8f9fa;
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
}

.status-filter-btn.active {
    border-color: #1976d2;
    background: #e3f2fd;
    color: #1976d2;
}

.status-filter-btn .mi {
    font-size: 32px;
}
</style>

<style>
/* Enhanced Students page styles */
.tabs-container {
    background: #ffffff;
    border-radius: 4px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06);
    margin-bottom: 24px;
}

.tabs-header {
    display: flex;
    border-bottom: 1px solid #e0e0e0;
    overflow-x: auto;
}

.tab-button {
    padding: 16px 24px;
    background: none;
    border: none;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
    color: #5f6368;
    border-bottom: 2px solid transparent;
    transition: all 0.2s;
    white-space: nowrap;
    display: flex;
    align-items: center;
    gap: 8px;
}

.tab-button.active {
    color: #1976d2;
    border-bottom-color: #1976d2;
}

.tab-button:hover {
    background: #f8f9fa;
}

.tab-content {
    display: none;
    padding: 24px;
}

.tab-content.active {
    display: block;
}

/* Material UI Table Styles */
.table-container {
    background: #ffffff;
    border-radius: 4px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06);
    overflow: hidden;
}

.table-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    padding: 16px 24px;
    border-bottom: 1px solid #e0e0e0;
    background: #fafafa;
    flex-wrap: wrap;
    gap: 16px;
}

.table-title h3 {
    margin: 0;
    font-size: 16px;
    font-weight: 500;
    color: #202124;
}

.table-title p {
    margin: 4px 0 0 0;
    font-size: 14px;
    color: #5f6368;
}

.table-controls {
    display: flex;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
}

.search-container {
    min-width: 250px;
}

.search-input-container {
    position: relative;
    display: flex;
    align-items: center;
}

.search-icon {
    position: absolute;
    left: 12px;
    color: #5f6368;
    font-size: 20px;
    z-index: 1;
}

.search-input {
    width: 100%;
    padding: 10px 12px 10px 44px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    font-family: 'Roboto', sans-serif;
    transition: border-color 0.2s;
    background: white;
}

.search-input:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.2);
}

.clear-search {
    position: absolute;
    right: 8px;
    background: none;
    border: none;
    cursor: pointer;
    padding: 4px;
    border-radius: 50%;
    color: #5f6368;
    transition: background 0.2s;
}

.clear-search:hover {
    background: #f5f5f5;
}

.clear-search .mi {
    font-size: 18px;
}

.filter-container {
    display: flex;
    gap: 8px;
    align-items: center;
}

.filter-select {
    padding: 8px 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    font-family: 'Roboto', sans-serif;
    background: white;
    cursor: pointer;
    transition: border-color 0.2s;
    min-width: 120px;
}

.filter-select:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.2);
}

.table-actions {
    display: flex;
    gap: 8px;
}

.material-table {
    overflow-x: auto;
}

.material-table table {
    width: 100%;
    border-collapse: collapse;
    font-size: 14px;
}

.material-table th {
    background: #f8f9fa;
    color: #5f6368;
    font-weight: 500;
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    padding: 16px 12px;
    text-align: left;
    border-bottom: 1px solid #e0e0e0;
    white-space: nowrap;
}

.material-table td {
    padding: 12px;
    border-bottom: 1px solid #f0f0f0;
    vertical-align: middle;
}

.material-table tr:hover {
    background: #f8f9fa;
}

.photo-col {
    width: 60px;
    text-align: center;
}

.actions-col {
    width: 120px;
    text-align: center;
}

.photo-cell {
    text-align: center;
    padding: 8px;
}

.table-student-photo {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    object-fit: cover;
    border: 2px solid #e0e0e0;
}

.table-photo-placeholder {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: #e0e0e0;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #9aa0a6;
    font-size: 20px;
    margin: 0 auto;
}

.student-details {
    min-width: 180px;
}

.student-name {
    font-weight: 500;
    color: #202124;
    margin-bottom: 2px;
}

.student-admission {
    font-size: 12px;
    color: #5f6368;
    margin-bottom: 2px;
}

.student-house {
    font-size: 11px;
    color: #1976d2;
    background: #e3f2fd;
    padding: 2px 6px;
    border-radius: 8px;
    display: inline-block;
}

.class-info {
    font-weight: 500;
    color: #202124;
}

.type-chip {
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.type-chip.day-scholar {
    background: #e8f5e9;
    color: #2e7d32;
}

.type-chip.boarding {
    background: #fff3e0;
    color: #f57c00;
}

.gender-text, .age-text {
    color: #5f6368;
    font-size: 13px;
}

.parents-count {
    font-weight: 500;
    color: #202124;
    font-size: 13px;
}

.parents-names {
    font-size: 11px;
    color: #5f6368;
    margin-top: 2px;
    max-width: 120px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.actions-cell {
    text-align: center;
}

.table-actions-menu {
    display: flex;
    justify-content: center;
    gap: 4px;
}

.action-btn {
    width: 32px;
    height: 32px;
    border: none;
    border-radius: 50%;
    background: transparent;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s;
    color: #5f6368;
}

.action-btn:hover {
    background: #f0f0f0;
}

.action-btn .mi {
    font-size: 18px;
}

.view-btn:hover {
    background: #e8f5e9;
    color: #2e7d32;
}

.edit-btn:hover {
    background: #e3f2fd;
    color: #1976d2;
}

.delete-btn:hover {
    background: #ffebee;
    color: #d32f2f;
}

.id-btn:hover {
    background: #fff3e0;
    color: #f57c00;
}

.more-btn:hover {
    background: #f0f0f0;
    color: #202124;
}

.table-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px 24px;
    border-top: 1px solid #e0e0e0;
    background: #fafafa;
}

.table-info {
    font-size: 14px;
    color: #5f6368;
}

.table-pagination {
    display: flex;
    gap: 8px;
}

/* Responsive Table */
@media (max-width: 768px) {
    .table-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
    }
    
    .table-actions {
        width: 100%;
        justify-content: flex-end;
    }
    
    .material-table {
        font-size: 12px;
    }
    
    .material-table th,
    .material-table td {
        padding: 8px 6px;
    }
    
    .student-details {
        min-width: 140px;
    }
    
    .parents-names {
        max-width: 80px;
    }
    
    .table-actions-menu {
        flex-direction: column;
        gap: 2px;
    }
    
    .action-btn {
        width: 28px;
        height: 28px;
    }
    
    .action-btn .mi {
        font-size: 16px;
    }
}

/* Hide some columns on very small screens (offsets include the checkbox col) */
@media (max-width: 480px) {
    #profile-tab .material-table th:nth-child(6),
    #profile-tab .material-table td:nth-child(6),
    #profile-tab .material-table th:nth-child(7),
    #profile-tab .material-table td:nth-child(7) {
        display: none;
    }
}

/* Material UI Action List Styles */
.actions-list {
    padding: 8px 0;
}

.action-list-item {
    width: 100%;
    display: flex;
    align-items: center;
    padding: 12px 16px;
    border: none;
    background: transparent;
    cursor: pointer;
    transition: background-color 0.2s;
    text-align: left;
    gap: 16px;
}

.action-list-item:hover {
    background: #f5f5f5;
}

.action-list-item.warning:hover {
    background: #fff8e1;
}

.action-list-item.danger:hover {
    background: #ffebee;
}

.action-list-item .mi:first-child {
    color: #5f6368;
    font-size: 20px;
}

.action-list-item.warning .mi:first-child {
    color: #f57c00;
}

.action-list-item.danger .mi:first-child {
    color: #d32f2f;
}

.action-content {
    flex: 1;
}

.action-title {
    font-size: 14px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 2px;
}

.action-list-item.warning .action-title {
    color: #f57c00;
}

.action-list-item.danger .action-title {
    color: #d32f2f;
}

.action-subtitle {
    font-size: 12px;
    color: #5f6368;
}

.action-list-item .mi:last-child {
    color: #9aa0a6;
    font-size: 18px;
}

.actions-divider {
    height: 1px;
    background: #e0e0e0;
    margin: 8px 0;
}

/* Material UI Snackbar Styles */
.snackbar {
    position: fixed;
    bottom: 24px;
    left: 50%;
    transform: translateX(-50%) translateY(100px);
    background: #323232;
    color: white;
    border-radius: 4px;
    box-shadow: 0 3px 5px -1px rgba(0,0,0,0.2), 0 6px 10px 0 rgba(0,0,0,0.14), 0 1px 18px 0 rgba(0,0,0,0.12);
    display: flex;
    align-items: center;
    min-width: 344px;
    max-width: 672px;
    padding: 6px 16px;
    z-index: 10001;
    transition: transform 0.3s ease;
    opacity: 0;
    visibility: hidden;
}

.snackbar.show {
    transform: translateX(-50%) translateY(0);
    opacity: 1;
    visibility: visible;
}

.snackbar.success {
    background: #2e7d32;
}

.snackbar.error {
    background: #d32f2f;
}

.snackbar.warning {
    background: #f57c00;
}

.snackbar-content {
    display: flex;
    align-items: center;
    gap: 12px;
    flex: 1;
    padding: 8px 0;
}

.snackbar-icon {
    font-size: 20px;
}

.snackbar-message {
    font-size: 14px;
    font-weight: 400;
}

.snackbar-close {
    background: none;
    border: none;
    color: white;
    cursor: pointer;
    padding: 4px;
    margin-left: 12px;
    border-radius: 50%;
    transition: background-color 0.2s;
}

.snackbar-close:hover {
    background: rgba(255, 255, 255, 0.1);
}

.snackbar-close .mi {
    font-size: 18px;
}

/* Mobile responsive for snackbar */
@media (max-width: 480px) {
    .snackbar {
        left: 16px;
        right: 16px;
        transform: translateY(100px);
        min-width: auto;
        max-width: none;
    }
    
    .snackbar.show {
        transform: translateY(0);
    }
}

.btn-sm {
    padding: 6px 12px;
    font-size: 12px;
    border-radius: 4px;
    border: none;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    text-decoration: none;
    transition: all 0.2s;
}

.btn-primary { background: #1976d2; color: white; }
.btn-primary:hover { background: #1565c0; }

.btn-success { background: #388e3c; color: white; }
.btn-success:hover { background: #2e7d32; }

.btn-warning { background: #f57c00; color: white; }
.btn-warning:hover { background: #ef6c00; }

.btn-danger { background: #d32f2f; color: white; }
.btn-danger:hover { background: #c62828; }

.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    z-index: 10000;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.modal.show {
    display: flex !important;
}

.modal-content {
    background: white;
    border-radius: 12px;
    padding: 0;
    max-width: 900px;
    width: 95%;
    max-height: 90vh;
    overflow: hidden;
    box-shadow: 0 11px 15px -7px rgba(0,0,0,0.2), 0 24px 38px 3px rgba(0,0,0,0.14), 0 9px 46px 8px rgba(0,0,0,0.12);
    animation: modalSlideIn 0.3s ease-out;
}

@keyframes modalSlideIn {
    from {
        opacity: 0;
        transform: translateY(-50px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 20px 24px;
    border-bottom: 1px solid #e0e0e0;
    background: #fafafa;
}

.modal-title {
    font-size: 20px;
    font-weight: 500;
    color: #202124;
    margin: 0;
}

.modal-content form {
    padding: 24px;
    overflow-y: auto;
    max-height: calc(90vh - 140px);
}

.modal-footer {
    padding: 16px 24px;
    border-top: 1px solid #e0e0e0;
    background: #fafafa;
    display: flex;
    justify-content: flex-end;
    gap: 12px;
}

.close-btn {
    background: none;
    border: none;
    cursor: pointer;
    padding: 4px;
    color: #5f6368;
    border-radius: 50%;
    transition: background 0.2s;
}

.close-btn:hover {
    background: #f5f5f5;
}

.form-section {
    margin-bottom: 24px;
    padding: 20px;
    background: #f8f9fa;
    border-radius: 4px;
    border-left: 4px solid #1976d2;
}

.form-section-title {
    font-size: 16px;
    font-weight: 500;
    color: #202124;
    margin: 0 0 16px 0;
    display: flex;
    align-items: center;
    gap: 8px;
}

.form-group {
    margin-bottom: 16px;
}

.form-group label {
    display: block;
    font-size: 14px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 8px;
}

.form-control {
    width: 100%;
    padding: 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    font-family: 'Roboto', sans-serif;
    transition: border-color 0.2s;
    box-sizing: border-box;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.2);
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
}

.form-row-3 {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr;
    gap: 16px;
}

/* Document items */
.document-item {
    background: #f8f9fa;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    padding: 16px;
    margin-bottom: 12px;
    transition: all 0.2s;
}

.document-item:hover {
    border-color: #1976d2;
    box-shadow: 0 2px 8px rgba(25, 118, 210, 0.1);
}

.document-item-content {
    width: 100%;
}

.document-item .form-row {
    margin-bottom: 0;
}

.document-item .form-group {
    margin-bottom: 0;
}

.material-btn.danger {
    background: #dc3545;
    color: white;
}

.material-btn.danger:hover {
    background: #c82333;
}

.form-row-4 {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr 1fr;
    gap: 16px;
}

.photo-upload-section {
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 16px;
    background: #f8f9fa;
    border-radius: 4px;
    border: 2px dashed #dadce0;
}

.photo-preview {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    object-fit: cover;
    border: 3px solid #e0e0e0;
}

.photo-placeholder {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    background: #e0e0e0;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #9aa0a6;
    font-size: 32px;
}

.upload-info {
    flex: 1;
}

.upload-info h4 {
    margin: 0 0 8px 0;
    font-size: 14px;
    font-weight: 500;
    color: #202124;
}

.upload-info p {
    margin: 0;
    font-size: 12px;
    color: #5f6368;
}

.file-input {
    display: none;
}

.upload-btn {
    padding: 8px 16px;
    background: #1976d2;
    color: white;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    font-size: 14px;
    transition: background 0.2s;
}

.upload-btn:hover {
    background: #1565c0;
}

.form-actions {
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    margin-top: 24px;
}

.material-alert {
    display: flex;
    align-items: center;
    padding: 12px 16px;
    border-radius: 4px;
    margin-bottom: 20px;
    font-size: 14px;
}

.material-alert.success {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 4px solid #4caf50;
}

.material-alert.error {
    background: #ffebee;
    color: #c62828;
    border-left: 4px solid #f44336;
}

.material-alert .mi {
    margin-right: 12px;
    font-size: 20px;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #5f6368;
}

.empty-state .mi {
    font-size: 64px;
    color: #e0e0e0;
    margin-bottom: 16px;
}

.material-btn {
    padding: 8px 16px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    text-decoration: none;
    font-family: 'Roboto', sans-serif;
}

.material-btn:hover {
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}

.material-btn.outlined {
    background: transparent;
    color: #1976d2;
    border: 1px solid #dadce0;
}

.material-btn.outlined:hover {
    background: #f8f9fa;
    border-color: #1976d2;
}

.parents-info {
    background: #e8f5e9;
    padding: 12px;
    border-radius: 4px;
    margin-top: 8px;
}

.parents-info strong {
    color: #2e7d32;
}

/* Mobile Responsive */
@media (max-width: 768px) {
    .tabs-header {
        flex-wrap: wrap;
    }
    
    .table-header {
        flex-direction: column;
        align-items: stretch;
        gap: 12px;
    }
    
    .table-controls {
        flex-direction: column;
        align-items: stretch;
        gap: 12px;
    }
    
    .search-container {
        min-width: auto;
        width: 100%;
    }
    
    .filter-container {
        flex-wrap: wrap;
        gap: 8px;
    }
    
    .filter-select {
        flex: 1;
        min-width: 100px;
    }
    
    .table-actions {
        width: 100%;
        justify-content: stretch;
    }
    
    .table-actions .material-btn {
        flex: 1;
        justify-content: center;
    }
    
    .modal-content {
        margin: 16px;
        width: calc(100% - 32px);
    }
    
    .form-row, .form-row-3, .form-row-4 {
        grid-template-columns: 1fr;
    }
    
    .photo-upload-section {
        flex-direction: column;
        text-align: center;
    }
}
</style>

<style>
/* ===== Students page polish ===== */
.students-page { font-family: 'Roboto', 'Segoe UI', Arial, sans-serif; }
.students-page nav ol { font-size: 12px !important; color: var(--mono-muted) !important; }
.students-page nav ol .mi { font-size: 16px !important; }

.students-page .students-head h2 { font-size: 20px !important; font-weight: 600 !important; margin: 0 0 4px 0 !important; }
.students-page .students-head p { font-size: 12.5px !important; }
.students-page .students-head .material-btn { font-size: 12px; padding: 7px 12px; gap: 6px; }
.students-page .students-head .material-btn .mi { font-size: 16px; }

/* Buttons: outline secondaries, solid primaries */
.students-page .material-btn { font-size: 12px; padding: 7px 12px; gap: 6px; }
.students-page .material-btn .mi { font-size: 16px; }
.students-page .material-btn.outlined {
    background: transparent !important;
    color: var(--mono-text) !important;
    border: 1px solid var(--mono-border-strong) !important;
}
.students-page .material-btn.outlined:hover {
    background: var(--mono-hover) !important;
    color: var(--mono-text) !important;
}

/* Status filter cards */
.students-page .status-filter-btn {
    padding: 10px 14px; gap: 10px; border-width: 1px;
    min-width: 150px; border-radius: 8px;
}
.students-page .status-filter-btn:hover {
    transform: none; box-shadow: none;
    border-color: var(--mono-border-strong); background: var(--mono-hover);
}
.students-page .status-filter-btn.active {
    border-color: var(--mono-border-strong);
    background: var(--mono-surface-2);
    color: var(--mono-text);
}
.students-page .status-filter-btn .mi { font-size: 22px; }
.students-page .status-filter-btn > div > div:first-child {
    font-size: 10.5px !important; font-weight: 500;
    letter-spacing: .5px; text-transform: uppercase;
}
.students-page .status-filter-btn > div > div:last-child { font-size: 18px !important; line-height: 1.2; }

/* Tabs */
.students-page .tabs-header .tab-button { font-size: 12.5px; padding: 10px 14px; gap: 6px; }
.students-page .tabs-header .tab-button .mi { font-size: 17px; margin-right: 0; }

/* Table toolbar */
.students-page .table-header { padding: 12px 16px; background: var(--mono-surface); }
.students-page .table-title h3 { font-size: 14px !important; font-weight: 600 !important; }
.students-page .table-title p { font-size: 12px !important; }
.students-page .table-controls { gap: 10px; }
.students-page .search-input { font-size: 12.5px; }
.students-page .filter-select { font-size: 12.5px; padding: 6px 10px; min-width: 110px; }
.students-page .table-actions { gap: 6px; }

/* Table */
.students-page .table-container { border: 1px solid var(--mono-border); border-radius: 8px; }
.students-page .material-table table { font-size: 12.5px; }
.students-page .material-table th {
    font-size: 10.5px; letter-spacing: .6px; padding: 10px 12px;
}
.students-page .material-table td { padding: 8px 12px; font-size: 12.5px; }
.students-page .table-student-photo,
.students-page .table-photo-placeholder { width: 34px; height: 34px; font-size: 17px; }
.students-page .student-name { font-size: 12.5px; font-weight: 600; }
.students-page .student-admission { font-size: 11px; }
.students-page .student-house { font-size: 10px; padding: 1px 6px; }
.students-page .class-info { font-size: 12px; }
.students-page .type-chip { font-size: 10px; padding: 2px 8px; }
.students-page .gender-text, .students-page .age-text { font-size: 12px; }
.students-page .parents-count { font-size: 12px; }
.students-page .parents-names { font-size: 11px; }
.students-page .actions-col { width: 100px; }

/* Attendance & disciplinary panels */
#attendance-tab .card,
#disciplinary-tab .card {
    background: var(--mono-surface) !important;
    border: 1px solid var(--mono-border) !important;
    border-radius: 10px !important;
    box-shadow: none !important;
    padding: 16px !important;
}
#attendance_table,
#disciplinary_table {
    width: 100% !important;
    border-collapse: collapse;
    table-layout: fixed;
}
#attendance_table th,
#disciplinary_table th {
    padding: 10px 12px !important;
    background: var(--mono-surface-2) !important;
    color: var(--mono-muted) !important;
    font-size: 10.5px !important;
    font-weight: 600 !important;
    letter-spacing: .5px;
    text-transform: uppercase;
    text-align: left;
    border-bottom: 1px solid var(--mono-border) !important;
    white-space: nowrap;
}
#attendance_table td,
#disciplinary_table td {
    padding: 8px 12px !important;
    border-bottom: 1px solid var(--mono-border) !important;
    vertical-align: middle;
    font-size: 12.5px !important;
    color: var(--mono-text);
}
#attendance_table tbody tr:hover,
#disciplinary_table tbody tr:hover { background: var(--mono-hover) !important; }
#attendance_table tbody tr:last-child td,
#disciplinary_table tbody tr:last-child td { border-bottom: 0 !important; }

#attendance_table th:nth-child(1) { width: 44px; }
#attendance_table th:nth-child(2) { width: 130px; }
#attendance_table th:nth-child(4) { width: 150px; }
#attendance_table th:nth-child(5) { width: 132px; }
#attendance_table th:nth-child(6) { width: 30%; }
#attendance_table th:first-child,
#attendance_table td:first-child { text-align: center; }
#attendance_table input[type="checkbox"] { width: 14px; height: 14px; accent-color: #111; cursor: pointer; }
#attendance_table .attendance-status,
#attendance_table .attendance-remarks {
    width: 100%;
    height: 32px;
    padding: 0 10px;
    border: 1px solid var(--mono-border);
    border-radius: 6px;
    background: var(--mono-surface);
    color: var(--mono-text);
    font-family: inherit;
    font-size: 12.5px;
}
#attendance_table .attendance-status:focus,
#attendance_table .attendance-remarks:focus {
    outline: none;
    border-color: var(--mono-border-strong);
    box-shadow: 0 0 0 3px var(--mono-ring);
}

#attendance-tab .attendance-summary {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
    padding: 10px 14px;
    margin-bottom: 12px;
    background: var(--mono-surface-2);
    border: 1px solid var(--mono-border);
    border-radius: 8px;
}
#attendance-tab .attendance-summary .stat { font-size: 12px; color: var(--mono-muted); }
#attendance-tab .attendance-summary .stat strong { font-size: 14px; margin-left: 4px; color: var(--mono-text); }
#attendance-tab .attendance-summary .stat.present strong { color: #2e7d32; }
#attendance-tab .attendance-summary .stat.absent strong { color: #c62828; }
#attendance-tab .attendance-summary .stat.late strong { color: #ef6c00; }

#disciplinary_table th:nth-child(1) { width: 110px; }
#disciplinary_table th:nth-child(3) { width: 140px; }
#disciplinary_table th:nth-child(4) { width: 170px; }
#disciplinary_table th:nth-child(5) { width: 110px; }
#disciplinary_table th:nth-child(6) { width: 120px; }
#disciplinary_table th:nth-child(7) { width: 120px; }
#disciplinary_table .empty-row td { padding: 56px 20px !important; text-align: center; color: var(--mono-muted); }
#disciplinary_table .empty-row .mi { font-size: 40px; display: block; margin: 0 auto 8px; opacity: .35; }

/* Row actions dropdown */
.students-page .row-actions { position: relative; display: inline-block; }
.students-page .row-actions-btn {
    display: inline-flex; align-items: center; gap: 4px;
    height: 28px; padding: 0 10px;
    font-size: 12px; font-weight: 500; font-family: inherit;
    background: transparent; color: var(--mono-text);
    border: 1px solid var(--mono-border); border-radius: 6px;
    cursor: pointer;
}
.students-page .row-actions-btn:hover { background: var(--mono-hover); border-color: var(--mono-border-strong); }
.students-page .row-actions-btn .mi { font-size: 16px; }
.students-page .row-actions.open .row-actions-btn {
    background: var(--mono-solid); color: var(--mono-on-solid); border-color: var(--mono-solid);
}
.students-page .row-actions-menu {
    position: fixed; top: 0; left: 0; z-index: 3000;
    display: none; min-width: 220px; padding: 6px;
    background: var(--mono-surface); border: 1px solid var(--mono-border);
    border-radius: 8px; box-shadow: var(--mono-shadow);
}
.students-page .row-actions.open .row-actions-menu { display: block; }
.students-page .row-action-item {
    display: flex; align-items: center; gap: 8px; width: 100%;
    padding: 7px 10px; border: none; border-radius: 6px;
    background: transparent; color: var(--mono-text);
    font-size: 12.5px; font-family: inherit; text-align: left;
    cursor: pointer;
}
.students-page .row-action-item .mi { font-size: 16px; color: var(--mono-text-2); }
.students-page .row-action-item:hover { background: var(--mono-hover); }
.students-page .row-action-item.is-danger .mi { color: var(--mono-text); }
.students-page .row-action-divider { height: 1px; margin: 4px 2px; background: var(--mono-border); }

/* Bulk selection + alumni year grouping */
.students-bulk-toolbar {
    display: flex; align-items: center; gap: 12px; flex-wrap: wrap;
    padding: 8px 16px; border-bottom: 1px solid var(--mono-border);
    background: var(--mono-surface-2);
}
.students-bulk-toolbar .bulk-count { font-size: 12px; color: var(--mono-muted); }
.students-bulk-toolbar .bulk-actions { display: flex; gap: 8px; margin-left: auto; }
.students-bulk-toolbar .material-btn { height: 30px; }
.students-bulk-toolbar .material-btn:disabled { opacity: .5; cursor: not-allowed; }
.material-table .check-col,
.material-table .check-cell { width: 38px; text-align: center; }
.material-table .check-col input[type=checkbox],
.material-table .check-cell input[type=checkbox] {
    width: 15px; height: 15px; margin: 0; cursor: pointer; accent-color: var(--mono-solid);
}
.material-table tr.year-row td {
    background: var(--mono-surface-2) !important;
    padding: 5px 12px !important;
    border-bottom: 1px solid var(--mono-border) !important;
}
.year-tag {
    display: inline-block; font-size: 11px; font-weight: 600;
    letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted);
}
</style>

<div class="students-page">
<!-- Breadcrumb Navigation -->
<nav style="margin-bottom: 20px; padding: 12px 0;">
    <ol style="list-style: none; display: flex; align-items: center; gap: 8px; margin: 0; padding: 0; font-size: 14px; color: #5f6368;">
        <li style="display: flex; align-items: center;">
            <a href="super_admin_dashboard" style="color: #1976d2; text-decoration: none; display: flex; align-items: center; gap: 4px;">
                <span class="mi mi-home" style="font-size: 18px;"></span>
                <span>Dashboard</span>
            </a>
        </li>
        <li style="display: flex; align-items: center;">
            <span class="mi mi-chevron_right" style="font-size: 18px;"></span>
        </li>
        <li style="display: flex; align-items: center; color: #202124; font-weight: 500;">
            <span class="mi mi-school" style="font-size: 18px; margin-right: 4px;"></span>
            <span>Students Management</span>
        </li>
    </ol>
</nav>

<!-- Success/Error Messages -->
<?php if ($message): ?>
<div class="material-alert <?php echo $message_type; ?>">
    <span class="mi <?php echo 'mi-' . ($message_type == 'success' ? 'check_circle' : 'error'); ?>"></span>
    <span><?php echo htmlspecialchars($message); ?></span>
</div>
<?php endif; ?>

<!-- Page Header -->
<div class="students-head" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <div>
        <h2 style="font-size: 24px; font-weight: 500; color: #202124; margin: 0 0 8px 0;">Students Management</h2>
        <p style="color: #5f6368; font-size: 14px; margin: 0;">Comprehensive student management with photos, boarding info, and detailed records</p>
    </div>
    <div style="display: flex; gap: 12px;">
        <button onclick="openImportStudentsModal()" class="material-btn outlined" style="border: 1px solid #dadce0; color: #5f6368;">
            <span class="mi mi-upload"></span>
            <span>Import</span>
        </button>
        <button onclick="exportStudents()" class="material-btn outlined" style="border: 1px solid #dadce0; color: #5f6368;">
            <span class="mi mi-download"></span>
            <span>Export</span>
        </button>
        <button onclick="window.location.href='add_student'" class="material-btn" style="background: #1976d2; color: white;">
            <span class="mi mi-person_add"></span>
            <span>Add Student</span>
        </button>
    </div>
</div>

<!-- Status Filter Tabs -->
<div style="background: white; border-radius: 8px; padding: 16px; margin-bottom: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
    <div style="display: flex; gap: 12px; flex-wrap: wrap;">
        <a href="?status=active" class="status-filter-btn <?php echo $status_filter == 'active' ? 'active' : ''; ?>">
            <span class="mi mi-school"></span>
            <div>
                <div style="font-size: 12px; color: inherit; opacity: 0.8;">Active Students</div>
                <div style="font-size: 20px; font-weight: 600;"><?php echo number_format($counts['active_count']); ?></div>
            </div>
        </a>
        
        <a href="?status=graduated" class="status-filter-btn <?php echo $status_filter == 'graduated' ? 'active' : ''; ?>">
            <span class="mi mi-workspace_premium"></span>
            <div>
                <div style="font-size: 12px; color: inherit; opacity: 0.8;">Alumni (Graduated)</div>
                <div style="font-size: 20px; font-weight: 600;"><?php echo number_format($counts['graduated_count']); ?></div>
            </div>
        </a>
        
        <a href="?status=transferred" class="status-filter-btn <?php echo $status_filter == 'transferred' ? 'active' : ''; ?>">
            <span class="mi mi-swap_horiz"></span>
            <div>
                <div style="font-size: 12px; color: inherit; opacity: 0.8;">Transferred</div>
                <div style="font-size: 20px; font-weight: 600;"><?php echo number_format($counts['transferred_count']); ?></div>
            </div>
        </a>
        
        <a href="?status=suspended" class="status-filter-btn <?php echo $status_filter == 'suspended' ? 'active' : ''; ?>">
            <span class="mi mi-block"></span>
            <div>
                <div style="font-size: 12px; color: inherit; opacity: 0.8;">Suspended</div>
                <div style="font-size: 20px; font-weight: 600;"><?php echo number_format($counts['suspended_count']); ?></div>
            </div>
        </a>
    </div>
</div>


<!-- Tabs Container -->
<div class="tabs-container">
    <div class="tabs-header">
        <button class="tab-button active" onclick="switchTab('profile')">
            <span class="mi mi-person"></span>
            Student Profiles
        </button>
        <button class="tab-button" onclick="switchTab('attendance')">
            <span class="mi mi-how_to_reg"></span>
            Attendance
        </button>
        <button class="tab-button" onclick="switchTab('disciplinary')">
            <span class="mi mi-gavel"></span>
            Disciplinary
        </button>
    </div>
    </div>
    
    <!-- Student Profiles Tab -->
    <div id="profile-tab" class="tab-content active">
        <?php if (empty($students)): ?>
        <div class="empty-state">
            <span class="mi mi-groups"></span>
            <h3 style="margin: 0 0 8px 0; font-size: 18px; font-weight: 500;">No <?php echo ucfirst($status_filter); ?> Students Found</h3>
            <p style="margin: 0 0 20px 0;">
                <?php if ($status_filter == 'active'): ?>
                    Start by adding your first student with parent information.
                <?php elseif ($status_filter == 'graduated'): ?>
                    No students have graduated yet. Students who complete the final grade will appear here as alumni.
                <?php else: ?>
                    No <?php echo $status_filter; ?> students found.
                <?php endif; ?>
            </p>
            <?php if ($status_filter == 'active'): ?>
            <button onclick="window.location.href='add_student'" class="material-btn" style="background: #1976d2; color: white;">
                <span class="mi mi-person_add"></span>
                <span>Add First Student</span>
            </button>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <!-- Students Table -->
        <div class="table-container">
            <div class="table-header">
                <div class="table-title">
                    <h3 style="margin: 0; font-size: 16px; font-weight: 500; color: #202124;">
                        <?php 
                        if ($status_filter == 'graduated') echo 'Alumni (Graduated Students)';
                        elseif ($status_filter == 'active') echo 'Active Students';
                        else echo ucfirst($status_filter) . ' Students';
                        ?>
                    </h3>
                    <p style="margin: 4px 0 0 0; font-size: 14px; color: #5f6368;"><span id="studentCount"><?php echo count($students); ?></span> students</p>
                </div>
                <div class="table-controls">
                    <div class="search-container">
                        <div class="search-input-container">
                            <span class="mi search-icon mi-search"></span>
                            <input type="text" id="studentSearch" class="search-input" placeholder="Search students...">
                            <button class="clear-search" id="clearSearch" onclick="clearSearch()" style="display: none;">
                                <span class="mi mi-clear"></span>
                            </button>
                        </div>
                    </div>
                    <div class="filter-container">
                        <select id="classFilter" class="filter-select" onchange="applyFilters()">
                            <option value="">All Classes</option>
                            <?php foreach ($classes as $class): ?>
                            <option value="<?php echo htmlspecialchars($class['class_name']); ?>">
                                <?php echo htmlspecialchars($class['class_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <select id="typeFilter" class="filter-select" onchange="applyFilters()">
                            <option value="">All Types</option>
                            <option value="Day Scholar">Day Scholar</option>
                            <option value="Boarding">Boarding</option>
                        </select>
                        <select id="genderFilter" class="filter-select" onchange="applyFilters()">
                            <option value="">All Genders</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                        </select>
                        <?php if ($status_filter === 'graduated' && !empty($grad_years)): ?>
                        <select id="alumniYearFilter" class="filter-select" onchange="filterAlumniYear(this.value)" title="Filter &amp; group alumni by graduation year">
                            <option value="">All Years</option>
                            <?php foreach ($grad_years as $gy): ?>
                            <option value="<?php echo (int)$gy; ?>" <?php echo $year_filter === (int)$gy ? 'selected' : ''; ?>>Year <?php echo (int)$gy; ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php endif; ?>
                    </div>
                    <div class="table-actions">
                        <button class="material-btn outlined" onclick="printRegister()">
                            <span class="mi mi-print"></span>
                            <span>Print Register</span>
                        </button>
                        <button class="material-btn outlined" onclick="exportToExcel()">
                            <span class="mi mi-download"></span>
                            <span>Export Excel</span>
                        </button>
                        <button class="material-btn" style="background:#388e3c;color:white;" onclick="openPrintListModal()">
                            <span class="mi mi-checklist"></span>
                            <span>Print List</span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="students-bulk-toolbar" id="studentsBulkToolbar">
                <span class="bulk-count" id="studentsSelCount">0 selected</span>
                <div class="bulk-actions">
                    <button type="button" class="material-btn" id="studentsDeleteSelBtn" disabled onclick="studentsBulkDelete('selected')">
                        <span class="mi mi-delete"></span>
                        <span>Delete selected</span>
                    </button>
                    <button type="button" class="material-btn" id="studentsClearAllBtn" onclick="studentsBulkDelete('view')">
                        <span class="mi mi-clear"></span>
                        <span>Clear all (this view)</span>
                    </button>
                </div>
            </div>
            <div class="material-table" id="studentProfilesTable">
                <table>
                    <thead>
                        <tr>
                            <?php if (!empty($students)): ?>
                            <th class="check-col"><input type="checkbox" id="studentsSelectAll" title="Select all"></th>
                            <?php endif; ?>
                            <th class="photo-col">Photo</th>
                            <th>Student Details</th>
                            <th>Class</th>
                            <th>Type</th>
                            <th>Gender</th>
                            <th>Age</th>
                            <th>Parents</th>
                            <th class="actions-col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $alumni_year_seen = null; ?>
                        <?php foreach ($students as $student):
                            if ($status_filter === 'graduated') {
                                $row_gy = !empty($student['graduation_year']) ? (string)(int)$student['graduation_year'] : '—';
                                if ($row_gy !== $alumni_year_seen):
                                    $alumni_year_seen = $row_gy;
                        ?>
                        <tr class="year-row"><td colspan="9"><span class="year-tag">Year <?php echo htmlspecialchars($row_gy === '—' ? 'Not set' : $row_gy); ?></span></td></tr>
                        <?php   endif;
                            }
                        ?>
                        <tr data-house="<?php echo htmlspecialchars($student['house'] ?? ''); ?>"
                            data-dormitory="<?php echo htmlspecialchars($student['dormitory'] ?? ''); ?>"
                            data-bed-number="<?php echo htmlspecialchars($student['bed_number'] ?? ''); ?>"
                            data-blood-group="<?php echo htmlspecialchars($student['blood_group'] ?? ''); ?>"
                            data-religion="<?php echo htmlspecialchars($student['religion'] ?? ''); ?>"
                            data-nationality="<?php echo htmlspecialchars($student['nationality'] ?? ''); ?>"
                            data-transport-mode="<?php echo htmlspecialchars($student['transport_mode'] ?? ''); ?>"
                            data-admission-date="<?php echo htmlspecialchars($student['admission_date'] ?? ''); ?>"
                            data-parent-phone="<?php echo htmlspecialchars($student['parent_phone'] ?? ''); ?>">
                            <td class="check-cell"><input type="checkbox" class="student-check" name="student_ids[]" value="<?php echo (int)$student['id']; ?>"></td>
                            <td class="photo-cell">
                                <?php if ($student['photo']): ?>
                                    <img src="<?php echo htmlspecialchars($student['photo']); ?>" alt="Student Photo" class="table-student-photo">
                                <?php else: ?>
                                    <div class="table-photo-placeholder">
                                        <span class="mi mi-person"></span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="student-details">
                                <div class="student-name"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></div>
                                <div class="student-admission"><?php echo htmlspecialchars($student['admission_number']); ?></div>
                                <?php if ($student['student_type'] == 'Boarding' && $student['house']): ?>
                                <div class="student-house"><?php echo htmlspecialchars($student['house']); ?> House</div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="class-info">
                                    <?php echo htmlspecialchars($student['class_name'] ?? 'Not assigned'); ?>
                                </div>
                            </td>
                            <td>
                                <span class="type-chip <?php echo strtolower(str_replace(' ', '-', $student['student_type'] ?? 'Day Scholar')); ?>">
                                    <?php echo htmlspecialchars($student['student_type'] ?? ''); ?>
                                </span>
                            </td>
                            <td>
                                <span class="gender-text"><?php echo htmlspecialchars($student['gender'] ?? ''); ?></span>
                            </td>
                            <td>
                                <span class="age-text">
                                    <?php echo $student['date_of_birth'] ? date_diff(date_create($student['date_of_birth']), date_create('today'))->y . ' yrs' : 'N/A'; ?>
                                </span>
                            </td>
                            <td>
                                <div class="parents-count"><?php echo $student['parent_count']; ?> registered</div>
                                <?php if ($student['parents']): ?>
                                <div class="parents-names" title="<?php echo htmlspecialchars($student['parents']); ?>">
                                    <?php 
                                    $parentsList = explode(', ', $student['parents']);
                                    echo htmlspecialchars($parentsList[0]);
                                    if (count($parentsList) > 1) echo ' +' . (count($parentsList) - 1);
                                    ?>
                                </div>
                                <?php endif; ?>
                            </td>
                            <td class="actions-cell">
                                <?php $row_name = $student['first_name'] . ' ' . $student['last_name']; ?>
                                <div class="row-actions">
                                    <button type="button" class="row-actions-btn" onclick="toggleStudentActions(this, event)" aria-haspopup="true" aria-expanded="false" title="Student actions">
                                        <span>Actions</span>
                                        <span class="mi mi-expand_more"></span>
                                    </button>
                                    <div class="row-actions-menu" role="menu">
                                        <button type="button" class="row-action-item" role="menuitem" onclick="studentRowAction('view', <?php echo $student['id']; ?>, '<?php echo htmlspecialchars($row_name, ENT_QUOTES); ?>')">
                                            <span class="mi mi-visibility"></span>
                                            <span>View Details</span>
                                        </button>
                                        <button type="button" class="row-action-item" role="menuitem" onclick="studentRowAction('edit', <?php echo $student['id']; ?>, '<?php echo htmlspecialchars($row_name, ENT_QUOTES); ?>')">
                                            <span class="mi mi-edit"></span>
                                            <span>Edit Student</span>
                                        </button>
                                        <?php if ($status_filter === 'active'): ?>
                                        <button type="button" class="row-action-item" role="menuitem" onclick="studentRowAction('transfer', <?php echo $student['id']; ?>, '<?php echo htmlspecialchars($row_name, ENT_QUOTES); ?>')">
                                            <span class="mi mi-swap_horiz"></span>
                                            <span>Transfer Student</span>
                                        </button>
                                        <?php else: ?>
                                        <button type="button" class="row-action-item" role="menuitem" onclick="studentRowAction('activate', <?php echo $student['id']; ?>, '<?php echo htmlspecialchars($row_name, ENT_QUOTES); ?>')">
                                            <span class="mi mi-check_circle"></span>
                                            <span>Set Active</span>
                                        </button>
                                        <?php endif; ?>
                                        <div class="row-action-divider"></div>
                                        <button type="button" class="row-action-item" role="menuitem" onclick="studentRowAction('academic_records', <?php echo $student['id']; ?>, '<?php echo htmlspecialchars($row_name, ENT_QUOTES); ?>')">
                                            <span class="mi mi-school"></span>
                                            <span>Academic Records</span>
                                        </button>
                                        <button type="button" class="row-action-item" role="menuitem" onclick="studentRowAction('attendance', <?php echo $student['id']; ?>, '<?php echo htmlspecialchars($row_name, ENT_QUOTES); ?>')">
                                            <span class="mi mi-how_to_reg"></span>
                                            <span>Attendance</span>
                                        </button>
                                        <button type="button" class="row-action-item" role="menuitem" onclick="studentRowAction('send_message', <?php echo $student['id']; ?>, '<?php echo htmlspecialchars($row_name, ENT_QUOTES); ?>')">
                                            <span class="mi mi-message"></span>
                                            <span>Send Message to Parents</span>
                                        </button>
                                        <div class="row-action-divider"></div>
                                        <button type="button" class="row-action-item is-danger" role="menuitem" onclick="studentRowAction('delete', <?php echo $student['id']; ?>, '<?php echo htmlspecialchars($row_name, ENT_QUOTES); ?>')">
                                            <span class="mi mi-delete"></span>
                                            <span>Delete Student</span>
                                        </button>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Table Footer with Pagination (placeholder) -->
            <div class="table-footer">
                <div class="table-info">
                    Showing <?php echo count($students); ?> of <?php echo count($students); ?> students
                </div>
                <div class="table-pagination">
                    <!-- Pagination controls can be added here -->
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- Attendance Tab -->
    <div id="attendance-tab" class="tab-content">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="margin: 0; font-size: 18px; font-weight: 500;">Attendance Management</h3>
            <div style="display: flex; gap: 12px;">
                <select id="attendance_class_filter" onchange="filterAttendanceByClass()" style="padding: 8px 12px; border: 1px solid #dadce0; border-radius: 4px; min-width: 180px;">
                    <option value="">All Classes</option>
                    <?php
                    // Get unique classes from students
                    $classes_for_attendance = [];
                    foreach ($students as $student) {
                        if (!empty($student['class_name']) && !in_array($student['class_name'], $classes_for_attendance)) {
                            $classes_for_attendance[] = $student['class_name'];
                        }
                    }
                    sort($classes_for_attendance);
                    foreach ($classes_for_attendance as $class_name):
                    ?>
                    <option value="<?php echo htmlspecialchars($class_name); ?>"><?php echo htmlspecialchars($class_name); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="date" id="attendance_date" value="<?php echo date('Y-m-d'); ?>" style="padding: 8px 12px; border: 1px solid #dadce0; border-radius: 4px;">
                <button onclick="markAllPresent()" class="material-btn outlined">
                    <span class="mi mi-done_all"></span>
                    <span>Mark All Present</span>
                </button>
                <button onclick="saveAllAttendance()" class="material-btn" style="background: #2e7d32; color: white;">
                    <span class="mi mi-save"></span>
                    <span>Save All</span>
                </button>
            </div>
        </div>
        
        <div class="card" style="background: white; border-radius: 8px; padding: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
            <div class="attendance-summary">
                <div style="display: flex; gap: 24px; flex-wrap: wrap; align-items: center;">
                    <span class="stat">Total Students: <strong id="total_students">0</strong></span>
                    <span class="stat present">Present: <strong id="present_count">0</strong></span>
                    <span class="stat absent">Absent: <strong id="absent_count">0</strong></span>
                    <span class="stat late">Late: <strong id="late_count">0</strong></span>
                </div>
                <button onclick="exportAttendance()" class="material-btn outlined" style="font-size: 13px;">
                    <span class="mi mi-download" style="font-size: 18px;"></span>
                    <span>Export</span>
                </button>
            </div>
            
            <table class="material-table" id="attendance_table">
                <thead>
                    <tr>
                        <th>
                            <input type="checkbox" id="select_all_attendance" onchange="toggleAllAttendance()" style="cursor: pointer;">
                        </th>
                        <th>Admission No.</th>
                        <th>Student Name</th>
                        <th>Class</th>
                        <th>Status</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody id="attendance_tbody">
                    <?php foreach ($students as $student): ?>
                    <tr class="attendance-row" data-class="<?php echo htmlspecialchars($student['class_name'] ?? ''); ?>">
                        <td>
                            <input type="checkbox" class="student-checkbox" data-student-id="<?php echo $student['id']; ?>" style="cursor: pointer;">
                        </td>
                        <td><?php echo htmlspecialchars($student['admission_number']); ?></td>
                        <td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td>
                        <td><?php echo htmlspecialchars($student['class_name'] ?? 'Not assigned'); ?></td>
                        <td>
                            <select class="attendance-status" data-student-id="<?php echo $student['id']; ?>" onchange="updateAttendanceCount()">
                                <option value="present" selected>Present</option>
                                <option value="absent">Absent</option>
                                <option value="late">Late</option>
                                <option value="excused">Excused</option>
                            </select>
                        </td>
                        <td>
                            <input type="text" class="attendance-remarks" data-student-id="<?php echo $student['id']; ?>" placeholder="Optional remarks">
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <!-- Disciplinary Tab -->
    <div id="disciplinary-tab" class="tab-content">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="margin: 0; font-size: 18px; font-weight: 500;">Disciplinary Records</h3>
            <button onclick="openAddIncidentModal()" class="material-btn" style="background: #d32f2f; color: white;">
                <span class="mi mi-add"></span>
                <span>Record Incident</span>
            </button>
        </div>
        
        <div class="card" style="background: white; border-radius: 8px; padding: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
            <table class="material-table" id="disciplinary_table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Student Name</th>
                        <th>Class</th>
                        <th>Incident Type</th>
                        <th>Severity</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($disciplinary_records)): ?>
                    <tr class="empty-row">
                        <td colspan="7">
                            <span class="mi mi-gavel"></span>
                            No disciplinary records found
                        </td>
                    </tr>
                    <?php else: ?>
                        <?php foreach ($disciplinary_records as $record): ?>
                        <tr>
                            <td><?php echo date('M d, Y', strtotime($record['incident_date'])); ?></td>
                            <td>
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <span class="mi mi-person" style="color: #5f6368; font-size: 20px;"></span>
                                    <div>
                                        <div style="font-weight: 500;"><?php echo htmlspecialchars($record['first_name'] . ' ' . $record['last_name']); ?></div>
                                        <div style="font-size: 12px; color: #5f6368;"><?php echo htmlspecialchars($record['admission_number']); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($record['class_name'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($record['incident_type']); ?></td>
                            <td>
                                <?php
                                $severity_colors = [
                                    'minor' => '#4caf50',
                                    'moderate' => '#ff9800',
                                    'serious' => '#ff5722',
                                    'severe' => '#d32f2f'
                                ];
                                $color = $severity_colors[$record['severity']] ?? '#757575';
                                ?>
                                <span style="padding: 4px 12px; border-radius: 12px; font-size: 12px; font-weight: 500; background: <?php echo $color; ?>20; color: <?php echo $color; ?>;">
                                    <?php echo ucfirst($record['severity']); ?>
                                </span>
                            </td>
                            <td>
                                <?php
                                $status_colors = [
                                    'open' => '#f57c00',
                                    'resolved' => '#2e7d32',
                                    'under_review' => '#1976d2'
                                ];
                                $status_color = $status_colors[$record['status']] ?? '#757575';
                                ?>
                                <span style="padding: 4px 12px; border-radius: 12px; font-size: 12px; font-weight: 500; background: <?php echo $status_color; ?>20; color: <?php echo $status_color; ?>;">
                                    <?php echo ucfirst(str_replace('_', ' ', $record['status'])); ?>
                                </span>
                            </td>
                            <td>
                                <div style="display: flex; gap: 8px;">
                                    <button onclick="viewIncidentDetails(<?php echo $record['id']; ?>)" class="action-btn view-btn" title="View Details">
                                        <span class="mi mi-visibility"></span>
                                    </button>
                                    <button onclick="editIncident(<?php echo $record['id']; ?>)" class="action-btn edit-btn" title="Edit">
                                        <span class="mi mi-edit"></span>
                                    </button>
                                    <button onclick="deleteIncident(<?php echo $record['id']; ?>)" class="action-btn delete-btn" title="Delete">
                                        <span class="mi mi-delete"></span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <!-- Documents Tab -->
    <div id="documents-tab" class="tab-content">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="margin: 0; font-size: 18px; font-weight: 500;">Document Management</h3>
            <button onclick="openUploadDocumentModal()" class="material-btn" style="background: #1976d2; color: white;">
                <span class="mi mi-upload_file"></span>
                <span>Upload Document</span>
            </button>
        </div>
        
        <div class="card" style="background: white; border-radius: 8px; padding: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
            <table class="material-table">
                <thead>
                    <tr>
                        <th>Student Name</th>
                        <th>Document Type</th>
                        <th>File Name</th>
                        <th>Upload Date</th>
                        <th>Size</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($documents)): ?>
                    <tr>
                        <td colspan="6" style="text-align: center; padding: 40px; color: #9aa0a6;">
                            <span class="mi mi-folder_open" style="font-size: 48px; display: block; margin-bottom: 8px; opacity: 0.3;"></span>
                            No documents uploaded yet
                        </td>
                    </tr>
                    <?php else: ?>
                        <?php foreach ($documents as $doc): ?>
                        <tr>
                            <td>
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <span class="mi mi-person" style="color: #5f6368; font-size: 20px;"></span>
                                    <div>
                                        <div style="font-weight: 500;"><?php echo htmlspecialchars($doc['first_name'] . ' ' . $doc['last_name']); ?></div>
                                        <div style="font-size: 12px; color: #5f6368;"><?php echo htmlspecialchars($doc['admission_number']); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span style="padding: 4px 12px; border-radius: 12px; font-size: 12px; font-weight: 500; background: #e3f2fd; color: #1976d2;">
                                    <?php echo htmlspecialchars(strtoupper(pathinfo($doc['file_path'], PATHINFO_EXTENSION) ?: 'DOC')); ?>
                                </span>
                            </td>
                            <td>
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <span class="mi mi-description" style="color: #5f6368; font-size: 20px;"></span>
                                    <?php echo htmlspecialchars($doc['document_title']); ?>
                                </div>
                            </td>
                            <td><?php echo date('M d, Y', strtotime($doc['created_at'])); ?></td>
                            <td><?php echo number_format($doc['file_size'] / 1024, 2); ?> KB</td>
                            <td>
                                <div style="display: flex; gap: 8px;">
                                    <a href="<?php echo htmlspecialchars($doc['file_path']); ?>" target="_blank" class="action-btn view-btn" title="View Document">
                                        <span class="mi mi-visibility"></span>
                                    </a>
                                    <a href="<?php echo htmlspecialchars($doc['file_path']); ?>" download class="action-btn" title="Download" style="background: #1976d2; color: white;">
                                        <span class="mi mi-download"></span>
                                    </a>
                                    <button onclick="deleteDocument(<?php echo $doc['id']; ?>)" class="action-btn delete-btn" title="Delete">
                                        <span class="mi mi-delete"></span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</div><!-- /students-page -->

<!-- Add Student Modal -->
<div id="addStudentModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Add New Student & Parent</h3>
            <button onclick="closeAddStudentModal()" class="close-btn">
                <span class="mi mi-close"></span>
            </button>
        </div>
        
        <form id="addStudentForm" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="add_student">
            
            <!-- Student Photo Section -->
            <div class="form-section">
                <h4 class="form-section-title">
                    <span class="mi mi-photo_camera"></span>
                    Student Photo
                </h4>
                <div class="photo-upload-section">
                    <div id="photoPreview" class="photo-placeholder">
                        <span class="mi mi-person"></span>
                    </div>
                    <div class="upload-info">
                        <h4>Upload Student Photo</h4>
                        <p>Choose a clear photo for the student's profile and ID card. Max size: 2MB. Formats: JPG, PNG, GIF</p>
                        <input type="file" name="photo" id="photoInput" class="file-input" accept="image/*" onchange="previewPhoto(this)">
                        <button type="button" onclick="document.getElementById('photoInput').click()" class="upload-btn">
                            <span class="mi mi-upload"></span>
                            Choose Photo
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
                        <input type="text" name="admission_number" id="admission_number" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="class_id">Class *</label>
                        <select name="class_id" id="class_id" class="form-control" required>
                            <option value="">Select Class</option>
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
                        <label for="first_name">First Name *</label>
                        <input type="text" name="first_name" id="first_name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="last_name">Last Name *</label>
                        <input type="text" name="last_name" id="last_name" class="form-control" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="date_of_birth">Date of Birth</label>
                        <input type="date" name="date_of_birth" id="date_of_birth" class="form-control">
                    </div>
                    <div class="form-group">
                        <label for="gender">Gender</label>
                        <select name="gender" id="gender" class="form-control">
                            <option value="">Select Gender</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="student_type">Student Type</label>
                        <select name="student_type" id="student_type" class="form-control" onchange="toggleBoardingFields()">
                            <option value="Day Scholar">Day Scholar</option>
                            <option value="Boarding">Boarding</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="admission_date">Admission Date</label>
                        <input type="date" name="admission_date" id="admission_date" class="form-control" value="<?php echo date('Y-m-d'); ?>">
                    </div>
                </div>
                
                <div class="form-row-4">
                    <div class="form-group">
                        <label for="blood_group">Blood Group</label>
                        <select name="blood_group" id="blood_group" class="form-control">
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
                        <label for="religion">Religion</label>
                        <input type="text" name="religion" id="religion" class="form-control" placeholder="e.g., Christian, Muslim, Hindu">
                    </div>
                    <div class="form-group">
                        <label for="nationality">Nationality</label>
                        <input type="text" name="nationality" id="nationality" class="form-control" value="Kenyan">
                    </div>
                    <div class="form-group">
                        <label for="upi_number">UPI / ULI Number <span style="font-weight:400;color:#9aa0a6;">(optional)</span></label>
                        <input type="text" name="upi_number" id="upi_number" class="form-control" placeholder="e.g., 12345678901">
                    </div>
                    <div class="form-group">
                        <label for="transport_mode">Transport Mode</label>
                        <select name="transport_mode" id="transport_mode" class="form-control">
                            <option value="">Select Transport</option>
                            <option value="School Bus">School Bus</option>
                            <option value="Private">Private</option>
                            <option value="Walking">Walking</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                </div>
                
                <!-- Boarding-specific fields -->
                <div id="boardingFields" style="display: none;">
                    <div class="form-row-3">
                        <div class="form-group">
                            <label for="house">House</label>
                            <input type="text" name="house" id="house" class="form-control" placeholder="e.g., Red House, Blue House">
                        </div>
                        <div class="form-group">
                            <label for="dormitory">Dormitory</label>
                            <input type="text" name="dormitory" id="dormitory" class="form-control" placeholder="Dormitory name">
                        </div>
                        <div class="form-group">
                            <label for="bed_number">Bed Number</label>
                            <input type="text" name="bed_number" id="bed_number" class="form-control" placeholder="e.g., B12, A05">
                        </div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="address">Address</label>
                    <textarea name="address" id="address" class="form-control" rows="2" placeholder="Student's home address"></textarea>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="previous_school">Previous School</label>
                        <input type="text" name="previous_school" id="previous_school" class="form-control" placeholder="Name of previous school">
                    </div>
                    <div class="form-group">
                        <label for="medical_info">Medical Information</label>
                        <textarea name="medical_info" id="medical_info" class="form-control" rows="2" placeholder="Any medical conditions or allergies"></textarea>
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
                        <input type="text" name="parent_full_name" id="parent_full_name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="relationship">Relationship *</label>
                        <select name="relationship" id="relationship" class="form-control" required>
                            <option value="Father">Father</option>
                            <option value="Mother">Mother</option>
                            <option value="Guardian">Guardian</option>
                            <option value="Uncle">Uncle</option>
                            <option value="Aunt">Aunt</option>
                            <option value="Grandparent">Grandparent</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="parent_email">Email Address *</label>
                        <input type="email" name="parent_email" id="parent_email" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="parent_phone">Phone Number</label>
                        <input type="tel" name="parent_phone" id="parent_phone" class="form-control" placeholder="e.g., +254712345678">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="parent_national_id">National ID/Passport</label>
                        <input type="text" name="parent_national_id" id="parent_national_id" class="form-control">
                    </div>
                    <div class="form-group">
                        <label for="parent_occupation">Occupation</label>
                        <input type="text" name="parent_occupation" id="parent_occupation" class="form-control">
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="emergency_contact">Emergency Contact</label>
                    <input type="tel" name="emergency_contact" id="emergency_contact" class="form-control" placeholder="Alternative contact number">
                </div>
            </div>
            
            <!-- Documents Section -->
            <div class="form-section">
                <h4 class="form-section-title">
                    <span class="mi mi-folder"></span>
                    Documents
                </h4>
                
                <div id="documentsContainer">
                    <!-- Document items will be added here -->
                </div>
                
                <button type="button" onclick="addDocumentField()" class="material-btn outlined" style="width: 100%; margin-top: 12px;">
                    <span class="mi mi-add"></span>
                    <span>Add Document</span>
                </button>
                
                <small style="color: #5f6368; font-size: 12px; display: block; margin-top: 8px;">
                    Upload important documents like birth certificate, medical records, etc. (PDF, JPG, PNG - Max 5MB each)
                </small>
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeAddStudentModal()" class="material-btn outlined">
                    Cancel
                </button>
                <button type="submit" class="material-btn" style="background: #1976d2; color: white;">
                    <span class="mi mi-save"></span>
                    <span>Add Student & Parent</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- More Actions Modal -->
<div id="moreActionsModal" class="modal">
    <div class="modal-content" style="max-width: 400px;">
        <div class="modal-header">
            <h3 class="modal-title">Student Actions</h3>
            <button onclick="closeMoreActionsModal()" class="close-btn">
                <span class="mi mi-close"></span>
            </button>
        </div>
        
        <input type="hidden" id="moreActionsStudentId">
        
        <div class="actions-list">
            <button class="action-list-item" onclick="performAction('academic_records')">
                <span class="mi mi-school"></span>
                <div class="action-content">
                    <div class="action-title">View Academic Records</div>
                    <div class="action-subtitle">Exam results and performance</div>
                </div>
                <span class="mi mi-chevron_right"></span>
            </button>
            
            <button class="action-list-item" onclick="performAction('attendance')">
                <span class="mi mi-how_to_reg"></span>
                <div class="action-content">
                    <div class="action-title">View Attendance</div>
                    <div class="action-subtitle">Daily attendance records</div>
                </div>
                <span class="mi mi-chevron_right"></span>
            </button>
            
            <button class="action-list-item" onclick="performAction('fee_status')">
                <span class="mi mi-account_balance_wallet"></span>
                <div class="action-content">
                    <div class="action-title">View Fee Status</div>
                    <div class="action-subtitle">Payment history and dues</div>
                </div>
                <span class="mi mi-chevron_right"></span>
            </button>
            
            <button class="action-list-item" onclick="performAction('send_message')">
                <span class="mi mi-message"></span>
                <div class="action-content">
                    <div class="action-title">Send Message to Parents</div>
                    <div class="action-subtitle">SMS or email notification</div>
                </div>
                <span class="mi mi-chevron_right"></span>
            </button>
            
            <div class="actions-divider"></div>
            
            <button class="action-list-item warning" onclick="performAction('transfer')">
                <span class="mi mi-swap_horiz"></span>
                <div class="action-content">
                    <div class="action-title">Transfer Student</div>
                    <div class="action-subtitle">Move to different class/school</div>
                </div>
                <span class="mi mi-chevron_right"></span>
            </button>
            
            <button class="action-list-item danger" onclick="performAction('archive')">
                <span class="mi mi-archive"></span>
                <div class="action-content">
                    <div class="action-title">Archive Student</div>
                    <div class="action-subtitle">Remove from active list</div>
                </div>
                <span class="mi mi-chevron_right"></span>
            </button>
        </div>
        
        <div class="form-actions">
            <button type="button" onclick="closeMoreActionsModal()" class="material-btn outlined">
                Cancel
            </button>
        </div>
    </div>
</div>

<!-- ── Transfer Student Modal ── -->
<div id="transferModal" class="modal">
    <div class="modal-content" style="max-width: 480px;">
        <div class="modal-header" style="background: #fff3e0; border-bottom: 1px solid #ffe0b2;">
            <h3 class="modal-title" style="color: #e65100; display:flex; align-items:center; gap:8px;">
                <span class="mi mi-swap_horiz"></span>
                Transfer Student
            </h3>
            <button onclick="closeTransferModal()" class="close-btn">
                <span class="mi mi-close"></span>
            </button>
        </div>

        <form method="POST" id="transferForm">
            <input type="hidden" name="action" value="transfer_student">
            <input type="hidden" name="student_id" id="transferStudentId">

            <div style="padding: 20px;">
                <div style="background: #fff3e0; border-left: 4px solid #f57c00; padding: 12px 16px; border-radius: 4px; margin-bottom: 20px; font-size: 13px; color: #bf360c;">
                    <strong id="transferStudentName"></strong> will be marked as <strong>Transferred</strong> and removed from the active student list.
                </div>

                <div style="margin-bottom: 16px;">
                    <label style="display:block; font-size: 13px; font-weight: 600; color: #424242; margin-bottom: 6px;">
                        Destination School / Institution
                    </label>
                    <input type="text" name="destination_school" id="destinationSchool"
                           placeholder="e.g. Kutus High School"
                           style="width:100%; padding: 11px 14px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; box-sizing:border-box;">
                    <small style="color: #9e9e9e; font-size: 12px;">Leave blank if unknown</small>
                </div>

                <div style="margin-bottom: 16px;">
                    <label style="display:block; font-size: 13px; font-weight: 600; color: #424242; margin-bottom: 6px;">
                        Transfer Date <span style="color:#f44336;">*</span>
                    </label>
                    <input type="date" name="transfer_date" id="transferDate" required
                           style="width:100%; padding: 11px 14px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; box-sizing:border-box;">
                </div>

                <div style="margin-bottom: 20px;">
                    <label style="display:block; font-size: 13px; font-weight: 600; color: #424242; margin-bottom: 6px;">
                        Reason for Transfer
                    </label>
                    <textarea name="transfer_reason" rows="3"
                              placeholder="e.g. Family relocation, school change..."
                              style="width:100%; padding: 11px 14px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; resize: vertical; box-sizing:border-box;"></textarea>
                </div>

                <div style="display:flex; gap:10px; justify-content:flex-end;">
                    <button type="button" onclick="closeTransferModal()"
                            style="padding: 10px 20px; background: #f5f5f5; border: 1px solid #ddd; border-radius: 4px; cursor: pointer; font-size: 14px;">
                        Cancel
                    </button>
                    <button type="submit"
                            style="padding: 10px 20px; background: #f57c00; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; font-weight: 500; display:flex; align-items:center; gap:6px;">
                        <span class="mi mi-swap_horiz" style="font-size:18px;"></span>
                        Confirm Transfer
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- ── Change Status Modal (Activate / Suspend / Graduate) ── -->
<div id="statusChangeModal" class="modal">
    <div class="modal-content" style="max-width: 420px;">
        <div class="modal-header">
            <h3 class="modal-title" id="statusChangeTitle">Change Student Status</h3>
            <button onclick="document.getElementById('statusChangeModal').classList.remove('show')" class="close-btn">
                <span class="mi mi-close"></span>
            </button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="update_student_status">
            <input type="hidden" name="student_id" id="statusChangeStudentId">
            <input type="hidden" name="new_status" id="statusChangeNewStatus">

            <div style="padding: 20px;">
                <p id="statusChangeMsg" style="color: #424242; font-size: 14px; margin-bottom: 20px; line-height: 1.5;"></p>
                <div style="display:flex; gap:10px; justify-content:flex-end;">
                    <button type="button" onclick="document.getElementById('statusChangeModal').classList.remove('show')"
                            style="padding: 10px 20px; background: #f5f5f5; border: 1px solid #ddd; border-radius: 4px; cursor: pointer; font-size: 14px;">
                        Cancel
                    </button>
                    <button type="submit" id="statusChangeBtn"
                            style="padding: 10px 20px; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; font-weight: 500; display:flex; align-items:center; gap:6px;">
                        <span class="mi mi-check_circle" id="statusChangeBtnIcon" style="font-size:18px;"></span>
                        <span id="statusChangeBtnLabel">Confirm</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Notification Snackbar -->
<div id="notificationSnackbar" class="snackbar">
    <div class="snackbar-content">
        <span class="snackbar-icon mi mi-info"></span>
        <span class="snackbar-message">Action completed successfully</span>
    </div>
    <button class="snackbar-close" onclick="closeNotification()">
        <span class="mi mi-close"></span>
    </button>
</div>



<!-- Add/Edit Disciplinary Record Modal -->
<div id="incidentModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title" id="incidentModalTitle">Record Disciplinary Incident</h3>
            <button onclick="closeIncidentModal()" class="close-btn">
                <span class="mi mi-close"></span>
            </button>
        </div>
        
        <form id="incidentForm" method="POST">
            <input type="hidden" name="action" id="incident_action" value="add_disciplinary">
            <input type="hidden" name="incident_id" id="incident_id">
            
            <div class="form-group">
                <label for="incident_student_id">Student *</label>
                <select name="student_id" id="incident_student_id" required>
                    <option value="">Select Student</option>
                    <?php foreach ($students as $student): ?>
                    <option value="<?php echo $student['id']; ?>">
                        <?php echo htmlspecialchars($student['admission_number'] . ' - ' . $student['first_name'] . ' ' . $student['last_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label for="incident_date">Incident Date *</label>
                    <input type="date" name="incident_date" id="incident_date" required value="<?php echo date('Y-m-d'); ?>">
                </div>
                
                <div class="form-group">
                    <label for="incident_type">Incident Type *</label>
                    <select name="incident_type" id="incident_type" required>
                        <option value="">Select Type</option>
                        <option value="Tardiness">Tardiness</option>
                        <option value="Absence">Absence</option>
                        <option value="Disruptive Behavior">Disruptive Behavior</option>
                        <option value="Fighting">Fighting</option>
                        <option value="Bullying">Bullying</option>
                        <option value="Disrespect">Disrespect</option>
                        <option value="Cheating">Cheating</option>
                        <option value="Vandalism">Vandalism</option>
                        <option value="Uniform Violation">Uniform Violation</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label for="severity">Severity *</label>
                    <select name="severity" id="severity" required>
                        <option value="minor">Minor</option>
                        <option value="moderate">Moderate</option>
                        <option value="serious">Serious</option>
                        <option value="severe">Severe</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="incident_status">Status *</label>
                    <select name="status" id="incident_status" required>
                        <option value="open">Open</option>
                        <option value="under_review">Under Review</option>
                        <option value="resolved">Resolved</option>
                    </select>
                </div>
            </div>
            
            <div class="form-group">
                <label for="reported_by">Reported By</label>
                <input type="text" name="reported_by" id="reported_by" placeholder="Teacher/Staff name">
            </div>
            
            <div class="form-group">
                <label for="description">Description *</label>
                <textarea name="description" id="description" rows="4" required placeholder="Detailed description of the incident"></textarea>
            </div>
            
            <div class="form-group">
                <label for="action_taken">Action Taken</label>
                <textarea name="action_taken" id="action_taken" rows="3" placeholder="Disciplinary action taken or planned"></textarea>
            </div>
            
            <div class="modal-footer">
                <button type="button" onclick="closeIncidentModal()" class="material-btn outlined">Cancel</button>
                <button type="submit" class="material-btn" style="background: #d32f2f; color: white;">
                    <span class="mi mi-save"></span>
                    <span>Save Record</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- View Incident Details Modal -->
<div id="viewIncidentModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Incident Details</h3>
            <button onclick="closeViewIncidentModal()" class="close-btn">
                <span class="mi mi-close"></span>
            </button>
        </div>
        
        <div id="incidentDetailsContent" style="padding: 20px;">
            <!-- Content will be loaded dynamically -->
        </div>
        
        <div class="modal-footer">
            <button type="button" onclick="closeViewIncidentModal()" class="material-btn outlined">Close</button>
        </div>
    </div>
</div>

<!-- Upload Document Modal -->
<div id="uploadDocumentModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Upload Student Document</h3>
            <button onclick="closeUploadDocumentModal()" class="close-btn">
                <span class="mi mi-close"></span>
            </button>
        </div>
        
        <form id="uploadDocumentForm" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="upload_document">
            
            <div class="form-group">
                <label for="doc_student_id">Student *</label>
                <select name="student_id" id="doc_student_id" required>
                    <option value="">Select Student</option>
                    <?php foreach ($students as $student): ?>
                    <option value="<?php echo $student['id']; ?>">
                        <?php echo htmlspecialchars($student['admission_number'] . ' - ' . $student['first_name'] . ' ' . $student['last_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label for="document_type">Document Type *</label>
                <select name="document_type" id="document_type" required>
                    <option value="">Select Type</option>
                    <option value="Birth Certificate">Birth Certificate</option>
                    <option value="Medical Records">Medical Records</option>
                    <option value="Transfer Certificate">Transfer Certificate</option>
                    <option value="Report Card">Report Card</option>
                    <option value="ID Copy">ID Copy</option>
                    <option value="Passport Photo">Passport Photo</option>
                    <option value="Parent ID">Parent ID</option>
                    <option value="Other">Other</option>
                </select>
            </div>
            
            <div class="form-group">
                <label for="document_file">Select File *</label>
                <input type="file" name="document_file" id="document_file" required accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.gif">
                <small style="color: #5f6368; font-size: 12px; display: block; margin-top: 4px;">
                    Accepted formats: PDF, DOC, DOCX, JPG, PNG, GIF. Max size: 5MB
                </small>
            </div>
            
            <div class="form-group">
                <label for="doc_description">Description</label>
                <textarea name="description" id="doc_description" rows="3" placeholder="Optional description or notes about this document"></textarea>
            </div>
            
            <div class="modal-footer">
                <button type="button" onclick="closeUploadDocumentModal()" class="material-btn outlined">Cancel</button>
                <button type="submit" class="material-btn" style="background: #1976d2; color: white;">
                    <span class="mi mi-upload"></span>
                    <span>Upload Document</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Import Students Modal -->
<div id="importStudentsModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Import Students</h3>
            <button onclick="closeImportStudentsModal()" class="close-btn">
                <span class="mi mi-close"></span>
            </button>
        </div>
        
        <form id="importStudentsForm" method="POST" enctype="multipart/form-data" action="import_students">
            <div style="background: #e3f2fd; padding: 16px; border-radius: 8px; margin-bottom: 24px; border-left: 4px solid #1976d2;">
                <div style="display: flex; align-items: start; gap: 12px;">
                    <span class="mi mi-info" style="color: #1976d2; font-size: 24px;"></span>
                    <div style="font-size: 14px; color: #1565c0;">
                        <strong style="display: block; margin-bottom: 8px; font-size: 15px;">Import Instructions:</strong>
                        <ul style="margin: 0; padding-left: 20px; line-height: 1.8;">
                            <li>Download the sample CSV template first</li>
                            <li>Fill in student data following the template format</li>
                            <li>Upload the completed CSV file</li>
                            <li>Required fields: First Name, Last Name, Gender, Date of Birth, Class</li>
                        </ul>
                    </div>
                </div>
            </div>
            
            <div class="form-group" style="margin-bottom: 24px;">
                <label style="display: block; font-size: 14px; font-weight: 500; color: #202124; margin-bottom: 12px;">
                    <span class="mi mi-download" style="vertical-align: middle; font-size: 20px; margin-right: 4px;"></span>
                    Step 1: Download Template
                </label>
                <a href="sample_students_import.csv" download class="material-btn outlined" style="display: inline-flex; text-decoration: none; width: 100%; justify-content: center; padding: 12px;">
                    <span class="mi mi-file_download"></span>
                    <span>Download Sample CSV Template</span>
                </a>
            </div>
            
            <div class="form-group" style="margin-bottom: 24px;">
                <label for="import_file" style="display: block; font-size: 14px; font-weight: 500; color: #202124; margin-bottom: 12px;">
                    <span class="mi mi-upload_file" style="vertical-align: middle; font-size: 20px; margin-right: 4px;"></span>
                    Step 2: Upload Completed CSV File *
                </label>
                <input type="file" name="import_file" id="import_file" required accept=".csv" style="width: 100%; padding: 12px; border: 2px dashed #dadce0; border-radius: 8px; background: #f8f9fa; cursor: pointer; font-size: 14px;">
                <small style="color: #5f6368; font-size: 12px; display: block; margin-top: 8px;">
                    <span class="mi mi-info" style="font-size: 14px; vertical-align: middle;"></span>
                    Only CSV files are accepted. Max size: 2MB
                </small>
            </div>
            
            <div class="form-group" style="margin-bottom: 24px;">
                <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; padding: 12px; background: #f8f9fa; border-radius: 8px;">
                    <input type="checkbox" name="skip_duplicates" value="1" checked style="width: 18px; height: 18px; cursor: pointer;">
                    <span style="font-size: 14px; color: #202124;">Skip duplicate admission numbers</span>
                </label>
            </div>
            
            <div class="modal-footer">
                <button type="button" onclick="closeImportStudentsModal()" class="material-btn outlined">
                    <span class="mi mi-close"></span>
                    <span>Cancel</span>
                </button>
                <button type="submit" class="material-btn" style="background: #2e7d32; color: white;">
                    <span class="mi mi-upload"></span>
                    <span>Import Students</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Tab switching functionality
function switchTab(tabName) {
    console.log('Switching to tab:', tabName);
    
    // Hide all tab contents
    document.querySelectorAll('.tab-content').forEach(tab => {
        tab.classList.remove('active');
    });
    
    // Remove active class from all tab buttons
    document.querySelectorAll('.tab-button').forEach(btn => {
        btn.classList.remove('active');
    });
    
    // Show selected tab content
    const targetTab = document.getElementById(tabName + '-tab');
    if (targetTab) {
        targetTab.classList.add('active');
        console.log('Activated tab:', tabName + '-tab');
    } else {
        console.error('Tab not found:', tabName + '-tab');
    }
    
    // Add active class to clicked tab button
    const targetButton = document.querySelector(`[onclick="switchTab('${tabName}')"]`);
    if (targetButton) {
        targetButton.classList.add('active');
        console.log('Activated button for:', tabName);
    } else {
        console.error('Button not found for:', tabName);
    }
    
    // Update URL to remember current tab
    const url = new URL(window.location);
    url.searchParams.set('tab', tabName);
    window.history.replaceState({}, '', url);
}

// Restore tab from URL on page load
document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    const activeTab = urlParams.get('tab');
    
    if (activeTab && ['profile', 'exams', 'attendance', 'fees', 'disciplinary', 'documents', 'school_id'].includes(activeTab)) {
        switchTab(activeTab);
    }
});

// Student modal functions
function openAddStudentModal() {
    console.log('Opening add student modal');
    const modal = document.getElementById('addStudentModal');
    if (modal) {
        document.getElementById('addStudentForm').reset();
        document.getElementById('admission_date').value = '<?php echo date('Y-m-d'); ?>';
        document.getElementById('nationality').value = 'Kenyan';
        
        // Reset photo preview
        const photoPreview = document.getElementById('photoPreview');
        photoPreview.innerHTML = '<span class="mi mi-person"></span>';
        photoPreview.className = 'photo-placeholder';
        
        // Hide boarding fields initially
        document.getElementById('boardingFields').style.display = 'none';
        
        modal.classList.add('show');
        console.log('Student modal opened');
    } else {
        console.error('Student modal not found');
    }
}

function closeAddStudentModal() {
    document.getElementById('addStudentModal').classList.remove('show');
}

// Photo preview functionality
function previewPhoto(input) {
    const preview = document.getElementById('photoPreview');
    
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        
        reader.onload = function(e) {
            preview.innerHTML = `<img src="${e.target.result}" alt="Preview" class="photo-preview">`;
            preview.className = '';
        };
        
        reader.readAsDataURL(input.files[0]);
    } else {
        preview.innerHTML = '<span class="mi mi-person"></span>';
        preview.className = 'photo-placeholder';
    }
}

// Toggle boarding fields based on student type
function toggleBoardingFields() {
    const studentType = document.getElementById('student_type').value;
    const boardingFields = document.getElementById('boardingFields');
    
    if (studentType === 'Boarding') {
        boardingFields.style.display = 'block';
    } else {
        boardingFields.style.display = 'none';
        // Clear boarding fields when switching to day scholar
        document.getElementById('house').value = '';
        document.getElementById('dormitory').value = '';
        document.getElementById('bed_number').value = '';
    }
}

// Document handling functions
let documentCounter = 0;

function addDocumentField() {
    documentCounter++;
    const container = document.getElementById('documentsContainer');
    
    const documentItem = document.createElement('div');
    documentItem.className = 'document-item';
    documentItem.id = `document_${documentCounter}`;
    documentItem.innerHTML = `
        <div class="document-item-content">
            <div class="form-row">
                <div class="form-group" style="flex: 2;">
                    <label>Document Title *</label>
                    <input type="text" name="document_titles[]" class="form-control" placeholder="e.g., Birth Certificate" required>
                </div>
                <div class="form-group" style="flex: 2;">
                    <label>Upload File *</label>
                    <input type="file" name="document_files[]" class="form-control" accept=".pdf,.jpg,.jpeg,.png" required onchange="updateFileName(this)">
                    <small class="file-name" style="color: #5f6368; font-size: 11px; display: block; margin-top: 4px;"></small>
                </div>
                <div class="form-group" style="flex: 0 0 auto; display: flex; align-items: flex-end;">
                    <button type="button" onclick="removeDocumentField(${documentCounter})" class="material-btn danger" style="padding: 10px; min-width: auto;">
                        <span class="mi mi-delete"></span>
                    </button>
                </div>
            </div>
        </div>
    `;
    
    container.appendChild(documentItem);
}

function removeDocumentField(id) {
    const element = document.getElementById(`document_${id}`);
    if (element) {
        element.remove();
    }
}

function updateFileName(input) {
    const fileNameDisplay = input.parentElement.querySelector('.file-name');
    if (input.files && input.files[0]) {
        fileNameDisplay.textContent = input.files[0].name;
    } else {
        fileNameDisplay.textContent = '';
    }
}

// Student management functions
function viewStudent(studentId) {
    // Redirect to student details page (to be implemented)
    window.location.href = 'student_details?id=' + studentId;
}

function editStudent(studentId) {
    // Redirect to edit student page (to be implemented)
    window.location.href = 'edit_student?id=' + studentId;
}

function deleteStudent(studentId, studentName) {
    if (confirm(`Are you sure you want to delete student "${studentName}"?\n\nThis will permanently remove:\n• Student record and personal information\n• All exam results and academic records\n• Parent associations\n• All related data\n\nThis action cannot be undone. Continue?`)) {
        // Create form to submit delete request
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '';
        
        // Add action input
        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'delete_student';
        form.appendChild(actionInput);
        
        // Add student ID input
        const idInput = document.createElement('input');
        idInput.type = 'hidden';
        idInput.name = 'student_id';
        idInput.value = studentId;
        form.appendChild(idInput);
        
        // Submit form
        document.body.appendChild(form);
        form.submit();
    }
}

function generateSchoolId(studentId) {
    // Redirect to school ID generation page (to be implemented)
    window.location.href = 'generate_school_id?id=' + studentId;
}

function exportStudents() {
    exportToExcel();
}

function exportToExcel() {
    // Get filtered students data
    const visibleRows = document.querySelectorAll('.material-table tbody tr:not(.year-row):not([style*="display: none"])');
    
    if (visibleRows.length === 0) {
        showNotification('No students to export', 'warning');
        return;
    }
    
    // Create CSV content
    let csvContent = "data:text/csv;charset=utf-8,";
    
    // Add headers
    const headers = [
        "Admission Number",
        "Full Name", 
        "Class",
        "Student Type",
        "Gender",
        "Age",
        "Date of Birth",
        "Phone",
        "Email",
        "Parents",
        "Address",
        "Medical Info",
        "Blood Group",
        "Religion",
        "Nationality",
        "Previous School",
        "Transport Mode",
        "House",
        "Dormitory",
        "Bed Number"
    ];
    csvContent += headers.join(",") + "\n";
    
    // Add student data
    visibleRows.forEach(row => {
        const cells = row.querySelectorAll('td');
        const studentData = [];
        
        // Extract data from each visible row (cells[0] is the checkbox column)
        const studentName = cells[2].querySelector('.student-name')?.textContent || '';
        const admissionNumber = cells[2].querySelector('.student-admission')?.textContent || '';
        const className = cells[3].textContent.trim();
        const studentType = cells[4].textContent.trim();
        const gender = cells[5].textContent.trim();
        const age = cells[6].textContent.trim();
        const parents = cells[7].querySelector('.parents-names')?.title || '';
        
        studentData.push(
            `"${admissionNumber}"`,
            `"${studentName}"`,
            `"${className}"`,
            `"${studentType}"`,
            `"${gender}"`,
            `"${age}"`,
            '""', // Date of birth - would need to be added to display
            '""', // Phone - would need to be added to display
            '""', // Email - would need to be added to display
            `"${parents}"`,
            '""', // Address
            '""', // Medical Info
            '""', // Blood Group
            '""', // Religion
            '""', // Nationality
            '""', // Previous School
            '""', // Transport Mode
            '""', // House
            '""', // Dormitory
            '""'  // Bed Number
        );
        
        csvContent += studentData.join(",") + "\n";
    });
    
    // Create and download file
    const encodedUri = encodeURI(csvContent);
    const link = document.createElement("a");
    link.setAttribute("href", encodedUri);
    link.setAttribute("download", `students_export_${new Date().toISOString().split('T')[0]}.csv`);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    
    showNotification(`Exported ${visibleRows.length} students to Excel`, 'success');
}

function printRegister() {
    // Open register selection modal
    openRegisterModal();
}

function openRegisterModal() {
    // Create register modal if it doesn't exist
    let modal = document.getElementById('registerModal');
    if (!modal) {
        modal = createRegisterModal();
        document.body.appendChild(modal);
    }
    modal.classList.add('show');
}

function createRegisterModal() {
    const modal = document.createElement('div');
    modal.id = 'registerModal';
    modal.className = 'modal';
    
    modal.innerHTML = `
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Print Class Register</h3>
                <button onclick="closeRegisterModal()" class="close-btn">
                    <span class="mi mi-close"></span>
                </button>
            </div>
            
            <div class="form-group">
                <label for="registerClass">Select Class</label>
                <select id="registerClass" class="form-control" required>
                    <option value="">Choose a class</option>
                    ${document.getElementById('classFilter').innerHTML}
                </select>
            </div>
            
            <div class="form-group">
                <label for="registerType">Register Type</label>
                <select id="registerType" class="form-control" required>
                    <option value="attendance">Attendance Register</option>
                    <option value="marks">Marks Register</option>
                    <option value="student_list">Student List</option>
                </select>
            </div>
            
            <div class="form-group">
                <label>
                    <input type="checkbox" id="includePhotos" checked>
                    Include student photos
                </label>
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeRegisterModal()" class="material-btn outlined">
                    Cancel
                </button>
                <button type="button" onclick="generateRegister()" class="material-btn" style="background: #1976d2; color: white;">
                    <span class="mi mi-print"></span>
                    <span>Generate Register</span>
                </button>
            </div>
        </div>
    `;
    
    return modal;
}

function closeRegisterModal() {
    document.getElementById('registerModal').classList.remove('show');
}

function generateRegister() {
    const selectedClass = document.getElementById('registerClass').value;
    const registerType = document.getElementById('registerType').value;
    const includePhotos = document.getElementById('includePhotos').checked;
    
    if (!selectedClass) {
        showNotification('Please select a class', 'error');
        return;
    }
    
    closeRegisterModal();
    
    // Filter students by selected class
    const allRows = document.querySelectorAll('.material-table tbody tr:not(.year-row)');
    const classStudents = [];
    
    allRows.forEach(row => {
        const className = row.querySelector('.class-info')?.textContent.trim() || '';
        if (className === selectedClass) {
            const studentName = row.querySelector('.student-name').textContent;
            const admissionNumber = row.querySelector('.student-admission').textContent;
            const gender = row.querySelector('.gender-text')?.textContent.trim() || '';
            const photoSrc = row.querySelector('.table-student-photo')?.src || '';
            
            classStudents.push({
                name: studentName,
                admission: admissionNumber,
                gender: gender,
                photo: photoSrc
            });
        }
    });
    
    if (classStudents.length === 0) {
        showNotification('No students found for selected class', 'warning');
        return;
    }
    
    // Generate and print register
    printClassRegister(selectedClass, registerType, classStudents, includePhotos);
}

function printClassRegister(className, registerType, students, includePhotos) {
    const printWindow = window.open('', '_blank');
    const currentDate = new Date().toLocaleDateString();
    
    let registerTitle = '';
    let registerHeaders = '';
    
    switch (registerType) {
        case 'attendance':
            registerTitle = 'Attendance Register';
            registerHeaders = `
                <th style="width: 40px;">No.</th>
                <th>Admission No.</th>
                <th>Student Name</th>
                <th>Gender</th>
                ${includePhotos ? '<th style="width: 60px;">Photo</th>' : ''}
                <th style="width: 50px;">Present</th>
                <th style="width: 50px;">Absent</th>
                <th style="width: 100px;">Remarks</th>
            `;
            break;
        case 'marks':
            registerTitle = 'Marks Register';
            registerHeaders = `
                <th style="width: 40px;">No.</th>
                <th>Admission No.</th>
                <th>Student Name</th>
                <th>Gender</th>
                ${includePhotos ? '<th style="width: 60px;">Photo</th>' : ''}
                <th style="width: 60px;">Marks</th>
                <th style="width: 60px;">Grade</th>
                <th style="width: 100px;">Remarks</th>
            `;
            break;
        default:
            registerTitle = 'Student List';
            registerHeaders = `
                <th style="width: 40px;">No.</th>
                <th>Admission No.</th>
                <th>Student Name</th>
                <th>Gender</th>
                ${includePhotos ? '<th style="width: 60px;">Photo</th>' : ''}
                <th style="width: 150px;">Parent/Guardian</th>
                <th style="width: 100px;">Signature</th>
            `;
    }
    
    let studentsRows = '';
    students.forEach((student, index) => {
        studentsRows += `
            <tr>
                <td style="text-align: center; padding: 8px; border: 1px solid #ddd;">${index + 1}</td>
                <td style="padding: 8px; border: 1px solid #ddd;">${student.admission}</td>
                <td style="padding: 8px; border: 1px solid #ddd;">${student.name}</td>
                <td style="text-align: center; padding: 8px; border: 1px solid #ddd;">${student.gender}</td>
                ${includePhotos ? `<td style="text-align: center; padding: 4px; border: 1px solid #ddd;">
                    ${student.photo ? `<img src="${student.photo}" style="width: 40px; height: 40px; border-radius: 50%; object-fit: cover;">` : ''}
                </td>` : ''}
                ${registerType === 'attendance' ? '<td style="border: 1px solid #ddd;"></td><td style="border: 1px solid #ddd;"></td>' : ''}
                ${registerType === 'marks' ? '<td style="border: 1px solid #ddd;"></td><td style="border: 1px solid #ddd;"></td>' : ''}
                ${registerType === 'student_list' ? '<td style="border: 1px solid #ddd;"></td><td style="border: 1px solid #ddd;"></td>' : ''}
                <td style="border: 1px solid #ddd;"></td>
            </tr>
        `;
    });
    
    const printContent = `
        <!DOCTYPE html>
        <html>
        <head>
            <title>${registerTitle} - ${className}</title>
            <style>
                body { font-family: Arial, sans-serif; margin: 20px; }
                .header { text-align: center; margin-bottom: 30px; }
                .school-name { font-size: 24px; font-weight: bold; margin-bottom: 10px; }
                .register-title { font-size: 18px; margin-bottom: 5px; }
                .class-info { font-size: 16px; margin-bottom: 20px; }
                table { width: 100%; border-collapse: collapse; margin-bottom: 30px; }
                th { background: #f5f5f5; padding: 10px; border: 1px solid #ddd; font-weight: bold; text-align: left; }
                td { padding: 8px; border: 1px solid #ddd; }
                .footer { margin-top: 30px; }
                .signature-section { display: flex; justify-content: space-between; margin-top: 40px; }
                .signature-box { text-align: center; }
                @media print {
                    body { margin: 0; }
                    .no-print { display: none; }
                }
            </style>
        </head>
        <body>
            <div class="header">
                <div class="school-name">SCHOOL MANAGEMENT SYSTEM</div>
                <div class="register-title">${registerTitle}</div>
                <div class="class-info">Class: ${className} | Date: ${currentDate} | Total Students: ${students.length}</div>
            </div>
            
            <table>
                <thead>
                    <tr>${registerHeaders}</tr>
                </thead>
                <tbody>
                    ${studentsRows}
                </tbody>
            </table>
            
            <div class="footer">
                <div class="signature-section">
                    <div class="signature-box">
                        <div style="border-top: 1px solid #000; width: 200px; margin-top: 50px;">Teacher's Signature</div>
                    </div>
                    <div class="signature-box">
                        <div style="border-top: 1px solid #000; width: 200px; margin-top: 50px;">Date</div>
                    </div>
                </div>
            </div>
            
            <div class="no-print" style="text-align: center; margin-top: 20px;">
                <button onclick="window.print()" style="padding: 10px 20px; background: #1976d2; color: white; border: none; border-radius: 4px; cursor: pointer;">Print Register</button>
                <button onclick="window.close()" style="padding: 10px 20px; background: #666; color: white; border: none; border-radius: 4px; cursor: pointer; margin-left: 10px;">Close</button>
            </div>
        </body>
        </html>
    `;
    
    printWindow.document.write(printContent);
    printWindow.document.close();
    
    showNotification(`${registerTitle} generated for ${className}`, 'success');
}

// Search and filter functionality
let allStudents = [];

document.addEventListener('DOMContentLoaded', function() {
    // Store all student rows for filtering (skip the alumni year group rows)
    const studentRows = document.querySelectorAll('.material-table tbody tr:not(.year-row)');
    allStudents = Array.from(studentRows).map(row => ({
        element: row,
        name: row.querySelector('.student-name')?.textContent.toLowerCase() || '',
        admission: row.querySelector('.student-admission')?.textContent.toLowerCase() || '',
        class: row.querySelector('.class-info')?.textContent.trim() || '',
        type: row.querySelector('.type-chip')?.textContent.trim() || '',
        gender: row.querySelector('.gender-text')?.textContent.trim() || '',
        house: row.querySelector('.student-house')?.textContent.toLowerCase() || ''
    }));
    
    // Setup search functionality
    const searchInput = document.getElementById('studentSearch');
    const clearButton = document.getElementById('clearSearch');
    
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            
            if (searchTerm.length > 0) {
                clearButton.style.display = 'block';
            } else {
                clearButton.style.display = 'none';
            }
            
            applyFilters();
        });
    }
});

// ── Alumni year filter & bulk selection ──────────────────────────────────────
function filterAlumniYear(year) {
    window.location.href = '?status=graduated' + (year ? '&year=' + encodeURIComponent(year) : '');
}

document.addEventListener('DOMContentLoaded', function () {
    const bar = document.getElementById('studentsBulkToolbar');
    if (!bar) { return; }
    const master = document.getElementById('studentsSelectAll');
    const boxes  = Array.from(document.querySelectorAll('#studentProfilesTable .student-check'));
    const count  = document.getElementById('studentsSelCount');
    const delSel = document.getElementById('studentsDeleteSelBtn');

    function refresh() {
        const n = boxes.filter(b => b.checked).length;
        if (count)  { count.textContent = n + ' selected'; }
        if (delSel) { delSel.disabled = n === 0; }
        if (master) { master.checked = n > 0 && n === boxes.length; master.indeterminate = n > 0 && n < boxes.length; }
    }

    if (master) {
        master.addEventListener('change', function () {
            // "Select all" only ticks rows currently visible (respects filters).
            boxes.forEach(b => { if (b.closest('tr').style.display !== 'none') { b.checked = master.checked; } });
            refresh();
        });
    }
    boxes.forEach(b => b.addEventListener('change', refresh));
    refresh();
});

// Bulk-delete students. The table rows already contain their own inline
// forms (row actions), so submission is built in JS instead of a wrapper form.
function studentsBulkDelete(mode) {
    let ids;
    if (mode === 'view') {
        // Every student row currently visible (server + client filters applied).
        const rows = Array.from(document.querySelectorAll('#studentProfilesTable tbody tr:not(.year-row)'))
            .filter(r => r.style.display !== 'none');
        ids = rows.map(r => { const cb = r.querySelector('.student-check'); return cb ? cb.value : null; }).filter(Boolean);
        if (!ids.length) { return; }
        if (!confirm('Delete ALL ' + ids.length + ' student(s) shown in this view and their related data? This cannot be undone.')) { return; }
    } else {
        ids = Array.from(document.querySelectorAll('.student-check:checked')).map(b => b.value);
        if (!ids.length) { return; }
        if (!confirm('Delete ' + ids.length + ' selected student record(s) and ALL their related data? This cannot be undone.')) { return; }
    }

    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '';
    const add = (name, value) => {
        const i = document.createElement('input');
        i.type = 'hidden'; i.name = name; i.value = value;
        form.appendChild(i);
    };
    add('action', 'delete_students_bulk');
    ids.forEach(id => add('student_ids[]', id));
    document.body.appendChild(form);
    form.submit();
}

function applyFilters() {
    const searchTerm = document.getElementById('studentSearch').value.toLowerCase();
    const classFilter = document.getElementById('classFilter').value;
    const typeFilter = document.getElementById('typeFilter').value;
    const genderFilter = document.getElementById('genderFilter').value;
    let visibleCount = 0;
    
    allStudents.forEach(student => {
        let visible = true;
        
        // Search filter
        if (searchTerm && !student.name.includes(searchTerm) && 
            !student.admission.includes(searchTerm) && 
            !student.house.includes(searchTerm)) {
            visible = false;
        }
        
        // Class filter
        if (classFilter && student.class !== classFilter) {
            visible = false;
        }
        
        // Type filter
        if (typeFilter && student.type !== typeFilter) {
            visible = false;
        }
        
        // Gender filter
        if (genderFilter && student.gender !== genderFilter) {
            visible = false;
        }
        
        // Show/hide row
        if (visible) {
            student.element.style.display = '';
            visibleCount++;
        } else {
            student.element.style.display = 'none';
        }
    });
    
    // Update count
    document.getElementById('studentCount').textContent = visibleCount;
}

function clearSearch() {
    document.getElementById('studentSearch').value = '';
    document.getElementById('clearSearch').style.display = 'none';
    applyFilters();
}

// ── Student row actions dropdown ─────────────────────────────────────────────
function studentRowAction(action, studentId, studentName) {
    closeStudentActionMenus();
    
    const holder = document.getElementById('moreActionsStudentId');
    if (holder) {
        holder.value = studentId;
        holder.dataset.studentName = studentName || 'this student';
    }
    
    switch (action) {
        case 'view':     viewStudent(studentId); break;
        case 'edit':     editStudent(studentId); break;
        case 'delete':   deleteStudent(studentId, studentName); break;
        case 'transfer': openTransferModal(studentId); break;
        case 'activate': openStatusChange(studentId, studentName, 'active'); break;
        default:         performAction(action);
    }
}

function toggleStudentActions(btn, event) {
    if (event) event.stopPropagation();
    const wrap = btn.closest('.row-actions');
    if (!wrap) return;
    
    const wasOpen = wrap.classList.contains('open');
    closeStudentActionMenus();
    if (wasOpen) return;
    
    wrap.classList.add('open');
    btn.setAttribute('aria-expanded', 'true');
    positionStudentActionsMenu(wrap);
}

function positionStudentActionsMenu(wrap) {
    const btn = wrap.querySelector('.row-actions-btn');
    const menu = wrap.querySelector('.row-actions-menu');
    if (!btn || !menu) return;
    
    const rect = btn.getBoundingClientRect();
    const menuWidth = menu.offsetWidth;
    const menuHeight = menu.offsetHeight;
    
    let left = rect.right - menuWidth;
    left = Math.max(8, Math.min(left, window.innerWidth - menuWidth - 8));
    
    let top = rect.bottom + 6;
    if (top + menuHeight > window.innerHeight - 8) {
        top = Math.max(8, rect.top - menuHeight - 6);
    }
    
    menu.style.left = left + 'px';
    menu.style.top = top + 'px';
}

function closeStudentActionMenus() {
    document.querySelectorAll('.row-actions.open').forEach(function (wrap) {
        wrap.classList.remove('open');
        const btn = wrap.querySelector('.row-actions-btn');
        if (btn) btn.setAttribute('aria-expanded', 'false');
    });
}

document.addEventListener('click', function (e) {
    if (!e.target.closest('.row-actions')) closeStudentActionMenus();
});
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeStudentActionMenus();
});
window.addEventListener('scroll', closeStudentActionMenus, true);
window.addEventListener('resize', closeStudentActionMenus);

function showMoreActions(studentId, studentName) {
    const modal = document.getElementById('moreActionsModal');
    const studentIdInput = document.getElementById('moreActionsStudentId');
    
    if (modal && studentIdInput) {
        studentIdInput.value = studentId;
        studentIdInput.dataset.studentName = studentName || 'this student';
        modal.classList.add('show');
    }
}

function closeMoreActionsModal() {
    document.getElementById('moreActionsModal').classList.remove('show');
}

// ── Transfer Modal ────────────────────────────────────────────────────────────
function openTransferModal(studentId) {
    const name = document.getElementById('moreActionsStudentId').dataset.studentName || 'This student';
    document.getElementById('transferStudentId').value   = studentId;
    document.getElementById('transferStudentName').textContent = name;
    document.getElementById('transferDate').value        = new Date().toISOString().split('T')[0];
    document.getElementById('destinationSchool').value   = '';
    document.getElementById('transferModal').classList.add('show');
}

function closeTransferModal() {
    document.getElementById('transferModal').classList.remove('show');
}

// ── Status Change Modal ───────────────────────────────────────────────────────
function openStatusChange(studentId, studentName, newStatus) {
    const labels = {
        active:      { title: 'Activate Student',   msg: `Set <strong>${studentName}</strong> back to <strong>Active</strong>? They will appear in the active student list again.`,      icon: 'check_circle', color: '#2e7d32' },
        suspended:   { title: 'Suspend Student',     msg: `Suspend <strong>${studentName}</strong>? They will be removed from the active list but their records are kept.`,              icon: 'block',        color: '#f57c00' },
        graduated:   { title: 'Graduate Student',    msg: `Mark <strong>${studentName}</strong> as <strong>Alumni / Graduated</strong>? This moves them to the Alumni tab.`,             icon: 'workspace_premium', color: '#1976d2' },
    };
    const cfg = labels[newStatus] || { title: 'Change Status', msg: 'Confirm status change?', icon: 'edit', color: '#1976d2' };

    document.getElementById('statusChangeStudentId').value = studentId;
    document.getElementById('statusChangeNewStatus').value  = newStatus;
    document.getElementById('statusChangeTitle').textContent = cfg.title;
    document.getElementById('statusChangeMsg').innerHTML    = cfg.msg;
    document.getElementById('statusChangeBtnIcon').textContent = cfg.icon;
    document.getElementById('statusChangeBtnLabel').textContent = cfg.title;
    document.getElementById('statusChangeBtn').style.background = cfg.color;
    document.getElementById('statusChangeModal').classList.add('show');
}

function performAction(actionType) {
    const studentId = document.getElementById('moreActionsStudentId').value;
    
    // Close the modal first
    closeMoreActionsModal();
    
    // Handle different actions
    switch(actionType) {
        case 'academic_records':
            showNotification('Redirecting to academic records...', 'info');
            setTimeout(() => {
                window.location.href = `student_academic_records.php?id=${studentId}`;
            }, 1000);
            break;
            
        case 'attendance':
            showNotification('Loading attendance records...', 'info');
            setTimeout(() => {
                window.location.href = `student_attendance.php?id=${studentId}`;
            }, 1000);
            break;
            
        case 'fee_status':
            showNotification('Opening fee status...', 'info');
            setTimeout(() => {
                window.location.href = `student_fees.php?id=${studentId}`;
            }, 1000);
            break;
            
        case 'send_message':
            showNotification('Opening message composer...', 'info');
            setTimeout(() => {
                window.location.href = `send_message.php?student_id=${studentId}`;
            }, 1000);
            break;
            
        case 'transfer':
            openTransferModal(studentId);
            break;
            
        case 'archive':
            if (confirm('Are you sure you want to archive this student? This action can be undone later.')) {
                showNotification('Student archived successfully', 'success');
                // Add archive logic here
            }
            break;
            
        default:
            showNotification('Action not implemented yet', 'info');
    }
}

// Material UI Snackbar Notification System
function showNotification(message, type = 'info') {
    const snackbar = document.getElementById('notificationSnackbar');
    const messageElement = snackbar.querySelector('.snackbar-message');
    const iconElement = snackbar.querySelector('.snackbar-icon');
    
    // Set message
    messageElement.textContent = message;
    
    // Set icon based on type
    const icons = {
        'success': 'check_circle',
        'error': 'error',
        'warning': 'warning',
        'info': 'info'
    };
    
    iconElement.textContent = icons[type] || 'info';
    
    // Remove existing type classes
    snackbar.classList.remove('success', 'error', 'warning');
    
    // Add type class
    if (type !== 'info') {
        snackbar.classList.add(type);
    }
    
    // Show snackbar
    snackbar.classList.add('show');
    
    // Auto hide after 4 seconds
    setTimeout(() => {
        closeNotification();
    }, 4000);
}

function closeNotification() {
    document.getElementById('notificationSnackbar').classList.remove('show');
}

// Close modals when clicking outside
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('modal')) {
        e.target.classList.remove('show');
    }
});

// Close more actions modal specifically
document.addEventListener('DOMContentLoaded', function() {
    const moreActionsModal = document.getElementById('moreActionsModal');
    if (moreActionsModal) {
        moreActionsModal.addEventListener('click', function(e) {
            if (e.target === this) {
                closeMoreActionsModal();
            }
        });
    }
});

// Form validation
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('addStudentForm');
    if (form) {
        form.addEventListener('submit', function(e) {
            const admissionNumber = document.getElementById('admission_number').value.trim();
            const firstName = document.getElementById('first_name').value.trim();
            const lastName = document.getElementById('last_name').value.trim();
            const classId = document.getElementById('class_id').value;
            const parentName = document.getElementById('parent_full_name').value.trim();
            const parentEmail = document.getElementById('parent_email').value.trim();
            
            if (!admissionNumber || !firstName || !lastName || !classId || !parentName || !parentEmail) {
                e.preventDefault();
                showNotification('Please fill in all required fields marked with *', 'error');
                return false;
            }
            
            // Validate email format
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailRegex.test(parentEmail)) {
                e.preventDefault();
                showNotification('Please enter a valid email address for the parent', 'error');
                return false;
            }
            
            // Show loading notification
            showNotification('Adding student and parent...', 'info');
            return true;
        });
    }
});

console.log('Enhanced Students JavaScript loaded successfully');

// Attendance functions
function filterAttendanceByClass() {
    const selectedClass = document.getElementById('attendance_class_filter').value;
    const rows = document.querySelectorAll('.attendance-row');
    
    rows.forEach(row => {
        const rowClass = row.getAttribute('data-class');
        if (selectedClass === '' || rowClass === selectedClass) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
    
    updateAttendanceCount();
}

function updateAttendanceCount() {
    const visibleRows = Array.from(document.querySelectorAll('.attendance-row')).filter(row => row.style.display !== 'none');
    const statuses = visibleRows.map(row => {
        const select = row.querySelector('.attendance-status');
        return select ? select.value : 'present';
    });
    
    document.getElementById('total_students').textContent = visibleRows.length;
    document.getElementById('present_count').textContent = statuses.filter(s => s === 'present').length;
    document.getElementById('absent_count').textContent = statuses.filter(s => s === 'absent').length;
    document.getElementById('late_count').textContent = statuses.filter(s => s === 'late').length;
}

function markAllPresent() {
    const visibleRows = Array.from(document.querySelectorAll('.attendance-row')).filter(row => row.style.display !== 'none');
    visibleRows.forEach(row => {
        const select = row.querySelector('.attendance-status');
        if (select) select.value = 'present';
    });
    updateAttendanceCount();
}

function toggleAllAttendance() {
    const selectAll = document.getElementById('select_all_attendance');
    const checkboxes = document.querySelectorAll('.student-checkbox');
    checkboxes.forEach(cb => cb.checked = selectAll.checked);
}

function saveAllAttendance() {
    const date = document.getElementById('attendance_date').value;
    const attendanceData = [];
    
    document.querySelectorAll('.attendance-row').forEach(row => {
        if (row.style.display !== 'none') {
            const studentId = row.querySelector('.attendance-status').getAttribute('data-student-id');
            const status = row.querySelector('.attendance-status').value;
            const remarks = row.querySelector('.attendance-remarks').value;
            
            attendanceData.push({
                student_id: studentId,
                date: date,
                status: status,
                remarks: remarks
            });
        }
    });
    
    console.log('Saving attendance:', attendanceData);
    alert(`Saving attendance for ${attendanceData.length} students on ${date}`);
    // TODO: Implement AJAX call to save all attendance
}

function exportAttendance() {
    const date = document.getElementById('attendance_date').value;
    const selectedClass = document.getElementById('attendance_class_filter').value;
    const className = selectedClass || 'All_Classes';
    
    // Get statistics
    const totalStudents = document.getElementById('total_students').textContent;
    const presentCount = document.getElementById('present_count').textContent;
    const absentCount = document.getElementById('absent_count').textContent;
    const lateCount = document.getElementById('late_count').textContent;
    
    // Create CSV with header information
    let csv = `Attendance Report\n`;
    csv += `Date: ${date}\n`;
    csv += `Class: ${className}\n`;
    csv += `Total Students: ${totalStudents}\n`;
    csv += `Present: ${presentCount}, Absent: ${absentCount}, Late: ${lateCount}\n`;
    csv += `\n`;
    csv += `Admission No,Student Name,Class,Status,Remarks\n`;
    
    let exportCount = 0;
    document.querySelectorAll('.attendance-row').forEach(row => {
        if (row.style.display !== 'none') {
            const cells = row.querySelectorAll('td');
            const admissionNo = cells[1].textContent.trim();
            const studentName = cells[2].textContent.trim();
            const studentClass = cells[3].textContent.trim();
            const status = row.querySelector('.attendance-status').value;
            const remarks = row.querySelector('.attendance-remarks').value.replace(/"/g, '""');
            
            csv += `"${admissionNo}","${studentName}","${studentClass}","${status}","${remarks}"\n`;
            exportCount++;
        }
    });
    
    if (exportCount === 0) {
        alert('No students to export. Please select a class or check your filters.');
        return;
    }
    
    // Create and download file
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    const url = URL.createObjectURL(blob);
    
    const filename = `attendance_${className.replace(/\s+/g, '_')}_${date}.csv`;
    link.setAttribute('href', url);
    link.setAttribute('download', filename);
    link.style.visibility = 'hidden';
    
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    
    // Show success message
    alert(`Attendance exported successfully!\n\nFile: ${filename}\nStudents: ${exportCount}\nDate: ${date}`);
}

function saveAttendance(studentId) {
    const status = document.querySelector(`select[data-student-id="${studentId}"]`).value;
    const date = document.getElementById('attendance_date').value;
    alert(`Saving attendance for student ${studentId}: ${status} on ${date}`);
    // TODO: Implement AJAX call to save attendance
}

// Initialize attendance count on page load
document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('attendance_date')) {
        updateAttendanceCount();
    }
    
    // Close modals when clicking outside
    window.onclick = function(event) {
        if (event.target.classList.contains('modal')) {
            event.target.style.display = 'none';
        }
    }
});

// Fees functions
function openAddFeeModal() {
    alert('Record payment modal - Coming soon!');
}

function viewFeeDetails(studentId) {
    alert(`Viewing fee details for student ${studentId}`);
}

// Disciplinary functions
function openAddIncidentModal() {
    document.getElementById('incidentModalTitle').textContent = 'Record Disciplinary Incident';
    document.getElementById('incident_action').value = 'add_disciplinary';
    document.getElementById('incidentForm').reset();
    document.getElementById('incident_id').value = '';
    document.getElementById('incident_date').value = new Date().toISOString().split('T')[0];
    document.getElementById('incidentModal').style.display = 'block';
}

function closeIncidentModal() {
    document.getElementById('incidentModal').style.display = 'none';
}

function editIncident(incidentId) {
    // Fetch incident data and populate form
    fetch(`students.php?get_incident=${incidentId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                document.getElementById('incidentModalTitle').textContent = 'Edit Disciplinary Record';
                document.getElementById('incident_action').value = 'update_disciplinary';
                document.getElementById('incident_id').value = data.incident.id;
                document.getElementById('incident_student_id').value = data.incident.student_id;
                document.getElementById('incident_date').value = data.incident.incident_date;
                document.getElementById('incident_type').value = data.incident.incident_type;
                document.getElementById('severity').value = data.incident.severity;
                document.getElementById('incident_status').value = data.incident.status;
                document.getElementById('reported_by').value = data.incident.reported_by || '';
                document.getElementById('description').value = data.incident.description;
                document.getElementById('action_taken').value = data.incident.action_taken || '';
                document.getElementById('incidentModal').style.display = 'block';
            } else {
                alert('Error loading incident data');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error loading incident data');
        });
}

function viewIncidentDetails(incidentId) {
    // Fetch and display incident details
    fetch(`students.php?get_incident=${incidentId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const incident = data.incident;
                const severityColors = {
                    'minor': '#4caf50',
                    'moderate': '#ff9800',
                    'serious': '#ff5722',
                    'severe': '#d32f2f'
                };
                const statusColors = {
                    'open': '#f57c00',
                    'resolved': '#2e7d32',
                    'under_review': '#1976d2'
                };
                
                const content = `
                    <div style="display: grid; gap: 16px;">
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                            <div>
                                <label style="font-size: 12px; color: #5f6368; display: block; margin-bottom: 4px;">Student</label>
                                <div style="font-weight: 500;">${incident.student_name}</div>
                            </div>
                            <div>
                                <label style="font-size: 12px; color: #5f6368; display: block; margin-bottom: 4px;">Class</label>
                                <div style="font-weight: 500;">${incident.class_name || 'N/A'}</div>
                            </div>
                        </div>
                        
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                            <div>
                                <label style="font-size: 12px; color: #5f6368; display: block; margin-bottom: 4px;">Incident Date</label>
                                <div style="font-weight: 500;">${new Date(incident.incident_date).toLocaleDateString()}</div>
                            </div>
                            <div>
                                <label style="font-size: 12px; color: #5f6368; display: block; margin-bottom: 4px;">Incident Type</label>
                                <div style="font-weight: 500;">${incident.incident_type}</div>
                            </div>
                        </div>
                        
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                            <div>
                                <label style="font-size: 12px; color: #5f6368; display: block; margin-bottom: 4px;">Severity</label>
                                <span style="padding: 4px 12px; border-radius: 12px; font-size: 12px; font-weight: 500; background: ${severityColors[incident.severity]}20; color: ${severityColors[incident.severity]};">
                                    ${incident.severity.charAt(0).toUpperCase() + incident.severity.slice(1)}
                                </span>
                            </div>
                            <div>
                                <label style="font-size: 12px; color: #5f6368; display: block; margin-bottom: 4px;">Status</label>
                                <span style="padding: 4px 12px; border-radius: 12px; font-size: 12px; font-weight: 500; background: ${statusColors[incident.status]}20; color: ${statusColors[incident.status]};">
                                    ${incident.status.replace('_', ' ').charAt(0).toUpperCase() + incident.status.replace('_', ' ').slice(1)}
                                </span>
                            </div>
                        </div>
                        
                        ${incident.reported_by ? `
                        <div>
                            <label style="font-size: 12px; color: #5f6368; display: block; margin-bottom: 4px;">Reported By</label>
                            <div style="font-weight: 500;">${incident.reported_by}</div>
                        </div>
                        ` : ''}
                        
                        <div>
                            <label style="font-size: 12px; color: #5f6368; display: block; margin-bottom: 4px;">Description</label>
                            <div style="padding: 12px; background: #f8f9fa; border-radius: 4px; white-space: pre-wrap;">${incident.description}</div>
                        </div>
                        
                        ${incident.action_taken ? `
                        <div>
                            <label style="font-size: 12px; color: #5f6368; display: block; margin-bottom: 4px;">Action Taken</label>
                            <div style="padding: 12px; background: #f8f9fa; border-radius: 4px; white-space: pre-wrap;">${incident.action_taken}</div>
                        </div>
                        ` : ''}
                        
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; padding-top: 12px; border-top: 1px solid #dadce0;">
                            <div>
                                <label style="font-size: 12px; color: #5f6368; display: block; margin-bottom: 4px;">Created</label>
                                <div style="font-size: 13px;">${new Date(incident.created_at).toLocaleString()}</div>
                            </div>
                            <div>
                                <label style="font-size: 12px; color: #5f6368; display: block; margin-bottom: 4px;">Last Updated</label>
                                <div style="font-size: 13px;">${new Date(incident.updated_at).toLocaleString()}</div>
                            </div>
                        </div>
                    </div>
                `;
                
                document.getElementById('incidentDetailsContent').innerHTML = content;
                document.getElementById('viewIncidentModal').style.display = 'block';
            } else {
                alert('Error loading incident details');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error loading incident details');
        });
}

function closeViewIncidentModal() {
    document.getElementById('viewIncidentModal').style.display = 'none';
}

function deleteIncident(incidentId) {
    if (confirm('Are you sure you want to delete this disciplinary record? This action cannot be undone.')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete_disciplinary">
            <input type="hidden" name="incident_id" value="${incidentId}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

// Documents functions
function openUploadDocumentModal() {
    document.getElementById('uploadDocumentForm').reset();
    document.getElementById('uploadDocumentModal').style.display = 'block';
}

function closeUploadDocumentModal() {
    document.getElementById('uploadDocumentModal').style.display = 'none';
}

function deleteDocument(documentId) {
    if (confirm('Are you sure you want to delete this document? This action cannot be undone.')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete_document">
            <input type="hidden" name="document_id" value="${documentId}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

// Import/Export functions
function openImportStudentsModal() {
    document.getElementById('importStudentsModal').classList.add('show');
    document.getElementById('importStudentsModal').style.display = 'flex';
}

function closeImportStudentsModal() {
    document.getElementById('importStudentsModal').classList.remove('show');
    document.getElementById('importStudentsModal').style.display = 'none';
}

function exportStudents() {
    // Get all students data
    const students = <?php echo json_encode($students); ?>;
    
    if (students.length === 0) {
        alert('No students to export!');
        return;
    }
    
    // Create CSV header
    let csv = 'Admission Number,First Name,Last Name,Gender,Date of Birth,Class,Parents,Email,Phone,Address,Status\n';
    
    // Add student data
    students.forEach(student => {
        const row = [
            student.admission_number || '',
            student.first_name || '',
            student.last_name || '',
            student.gender || '',
            student.date_of_birth || '',
            student.class_name || '',
            student.parents || '',
            student.email || '',
            student.phone || '',
            student.address || '',
            student.status || ''
        ];
        
        // Escape commas and quotes in data
        const escapedRow = row.map(field => {
            const str = String(field);
            if (str.includes(',') || str.includes('"') || str.includes('\n')) {
                return '"' + str.replace(/"/g, '""') + '"';
            }
            return str;
        });
        
        csv += escapedRow.join(',') + '\n';
    });
    
    // Create download link
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    const url = URL.createObjectURL(blob);
    
    const filename = `students_export_${new Date().toISOString().split('T')[0]}.csv`;
    link.setAttribute('href', url);
    link.setAttribute('download', filename);
    link.style.visibility = 'hidden';
    
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    
    alert(`Students exported successfully!\n\nFile: ${filename}\nTotal Students: ${students.length}`);
}

// School ID functions
function generateID(studentId) {
    alert(`Generating ID card for student ${studentId}`);
}

function printID(studentId) {
    alert(`Printing ID card for student ${studentId}`);
}

function generateAllIDs() {
    if (confirm('Generate ID cards for all students?')) {
        alert('Generating all ID cards - Coming soon!');
    }
}


// ══════════════════════════════════════════════════════════════════
// PRINT LIST — column-picker modal (v2 – fixed)
// ══════════════════════════════════════════════════════════════════

const PRINT_LIST_COLUMNS = [
    { key: 'admission_number', label: 'Admission Number',    checked: true  },
    { key: 'full_name',        label: 'Full Name',           checked: true  },
    { key: 'class_name',       label: 'Class',               checked: true  },
    { key: 'student_type',     label: 'Type (Day/Boarding)', checked: true  },
    { key: 'gender',           label: 'Gender',              checked: true  },
    { key: 'age',              label: 'Age',                 checked: false },
    { key: 'parents',          label: 'Parent / Guardian',   checked: true  },
    { key: 'parent_phone',     label: 'Parent Phone',        checked: false },
    { key: 'house',            label: 'House',               checked: false },
    { key: 'dormitory',        label: 'Dormitory',           checked: false },
    { key: 'bed_number',       label: 'Bed Number',          checked: false },
    { key: 'blood_group',      label: 'Blood Group',         checked: false },
    { key: 'religion',         label: 'Religion',            checked: false },
    { key: 'nationality',      label: 'Nationality',         checked: false },
    { key: 'transport_mode',   label: 'Transport Mode',      checked: false },
    { key: 'admission_date',   label: 'Admission Date',      checked: false },
];

function openPrintListModal() {
    const old = document.getElementById('printListModal');
    if (old) old.remove();
    const modal = buildPrintListModal();
    document.body.appendChild(modal);
    modal.classList.add('show');
}

function closePrintListModal() {
    const modal = document.getElementById('printListModal');
    if (modal) modal.classList.remove('show');
}

function buildPrintListModal() {
    const modal = document.createElement('div');
    modal.id = 'printListModal';
    modal.className = 'modal';
    modal.style.zIndex = '99999';

    // Build grade/stream options from PHP_CLASSES
    const gradeSet = new Set();
    (PHP_CLASSES || []).forEach(function(c) { if (c.class_name) gradeSet.add(c.class_name); });
    let gradeOptions = '<option value="">All Classes / Streams</option>';
    gradeSet.forEach(function(g) {
        gradeOptions += '<option value="' + plEscHtml(g) + '">' + plEscHtml(g) + '</option>';
    });

    // Build column checkboxes
    let checkboxRows = '';
    PRINT_LIST_COLUMNS.forEach(function(col) {
        checkboxRows += '<label style="display:flex;align-items:center;gap:10px;padding:8px 10px;cursor:pointer;background:white;"' +
            ' onmouseover="this.style.background=\'#f5f5f5\'" onmouseout="this.style.background=\'white\'">' +
            '<input type="checkbox" id="plcol_' + col.key + '" value="' + col.key + '"' +
            (col.checked ? ' checked' : '') +
            ' style="width:16px;height:16px;accent-color:#388e3c;cursor:pointer;flex-shrink:0;">' +
            '<span style="font-size:13px;color:#333;">' + col.label + '</span></label>';
    });

    modal.innerHTML =
        '<div class="modal-content" style="max-width:580px;max-height:92vh;overflow-y:auto;border-radius:8px;">' +
        '<div class="modal-header" style="background:#388e3c;border-radius:8px 8px 0 0;">' +
        '<h3 class="modal-title" style="color:white;display:flex;align-items:center;gap:8px;font-size:16px;">' +
        '<span class="mi mi-checklist"></span> Print Student List</h3>' +
        '<button onclick="closePrintListModal()" class="close-btn" style="color:white;background:none;border:none;cursor:pointer;">' +
        '<span class="mi mi-close"></span></button></div>' +
        '<div style="padding:20px 24px 0;">' +
        '<div style="margin-bottom:16px;">' +
        '<label style="display:block;font-size:13px;font-weight:600;color:#333;margin-bottom:6px;">' +
        '<span class="mi mi-filter_list" style="font-size:15px;vertical-align:middle;margin-right:4px;"></span>' +
        'Filter by Grade / Stream</label>' +
        '<select id="plGradeFilter" style="width:100%;padding:10px 12px;border:1px solid #dadce0;border-radius:4px;font-size:13px;color:#333;">' +
        gradeOptions + '</select>' +
        '<p style="margin:4px 0 0;font-size:11px;color:#888;">Leave as "All Classes / Streams" to print all visible students.</p></div>' +
        '<hr style="border:none;border-top:1px solid #e0e0e0;margin:0 0 16px;">' +
        '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">' +
        '<span style="font-size:13px;font-weight:600;color:#333;">Select Columns to Include</span>' +
        '<div style="display:flex;gap:8px;">' +
        '<button onclick="plSelectAll(true)" style="font-size:11px;padding:4px 10px;background:#e8f5e9;color:#2e7d32;border:1px solid #a5d6a7;border-radius:4px;cursor:pointer;">✓ All</button>' +
        '<button onclick="plSelectAll(false)" style="font-size:11px;padding:4px 10px;background:#fafafa;color:#666;border:1px solid #ccc;border-radius:4px;cursor:pointer;">✗ None</button>' +
        '</div></div>' +
        '<div style="display:grid;grid-template-columns:1fr 1fr;border:1px solid #e0e0e0;border-radius:6px;overflow:hidden;gap:1px;background:#e0e0e0;">' +
        checkboxRows + '</div></div>' +
        '<div style="padding:16px 24px 20px;display:flex;gap:10px;flex-wrap:wrap;justify-content:flex-end;border-top:1px solid #e0e0e0;margin-top:16px;">' +
        '<button onclick="closePrintListModal()" style="padding:10px 16px;background:white;color:#555;border:1px solid #ccc;border-radius:4px;cursor:pointer;font-size:13px;margin-right:auto;">Cancel</button>' +
        '<button onclick="executePrintList(\'excel\')" style="padding:10px 18px;background:white;color:#1976d2;border:1px solid #1976d2;border-radius:4px;cursor:pointer;font-size:13px;font-weight:500;display:flex;align-items:center;gap:6px;">' +
        '<span class="mi mi-download" style="font-size:18px;"></span> Export Excel</button>' +
        '<button onclick="executePrintList(\'print\')" style="padding:10px 18px;background:#388e3c;color:white;border:none;border-radius:4px;cursor:pointer;font-size:13px;font-weight:600;display:flex;align-items:center;gap:6px;">' +
        '<span class="mi mi-print" style="font-size:18px;"></span> Print</button>' +
        '</div></div>';

    modal.addEventListener('click', function(e) { if (e.target === modal) closePrintListModal(); });
    return modal;
}

function plSelectAll(state) {
    PRINT_LIST_COLUMNS.forEach(function(col) {
        var el = document.getElementById('plcol_' + col.key);
        if (el) el.checked = state;
    });
}

// Gather ONLY student-profiles rows (avoids other tables on the page)
function gatherPrintListData(gradeFilter) {
    var profileTable = document.getElementById('studentProfilesTable');
    if (!profileTable) { return []; }

    var allRows = Array.from(profileTable.querySelectorAll('tbody tr'));

    return allRows
        .filter(function(row) {
            if (row.style.display === 'none') return false;
            var nameEl = row.querySelector('.student-name');
            if (!nameEl || !nameEl.textContent.trim()) return false;
            return true;
        })
        .filter(function(row) {
            if (!gradeFilter) return true;
            var cEl = row.querySelector('.class-info');
            var className = cEl ? cEl.textContent.trim() : '';
            return className === gradeFilter;
        })
        .map(function(row) {
            var parentsTitle = '';
            var pnEl = row.querySelector('.parents-names');
            if (pnEl) parentsTitle = (pnEl.getAttribute('title') || '').trim();
            if (!parentsTitle) {
                var pcEl = row.querySelector('.parents-count');
                if (pcEl) parentsTitle = pcEl.textContent.trim();
            }
            var admEl   = row.querySelector('.student-admission');
            var nameEl2 = row.querySelector('.student-name');
            var clsEl   = row.querySelector('.class-info');
            var typEl   = row.querySelector('.type-chip');
            var genEl   = row.querySelector('.gender-text');
            var ageEl   = row.querySelector('.age-text');
            return {
                admission_number: admEl ? admEl.textContent.trim() : '',
                full_name:        nameEl2 ? nameEl2.textContent.trim() : '',
                class_name:       clsEl ? clsEl.textContent.trim() : '',
                student_type:     typEl ? typEl.textContent.trim() : '',
                gender:           genEl ? genEl.textContent.trim() : '',
                age:              ageEl ? ageEl.textContent.trim() : '',
                parents:          parentsTitle,
                parent_phone:     row.dataset.parentPhone   || '',
                house:            row.dataset.house         || '',
                dormitory:        row.dataset.dormitory     || '',
                bed_number:       row.dataset.bedNumber     || '',
                blood_group:      row.dataset.bloodGroup    || '',
                religion:         row.dataset.religion      || '',
                nationality:      row.dataset.nationality   || '',
                transport_mode:   row.dataset.transportMode || '',
                admission_date:   row.dataset.admissionDate || '',
            };
        });
}

function getSelectedCols() {
    return PRINT_LIST_COLUMNS.filter(function(col) {
        var el = document.getElementById('plcol_' + col.key);
        return el && el.checked;
    });
}

function executePrintList(mode) {
    var selectedCols = getSelectedCols();
    if (selectedCols.length === 0) { alert('Please select at least one column.'); return; }
    var gradeFilter = document.getElementById('plGradeFilter') ? document.getElementById('plGradeFilter').value : '';
    var students = gatherPrintListData(gradeFilter);
    if (students.length === 0) { alert('No students found for the selected filters.'); return; }
    closePrintListModal();
    if (mode === 'excel') printListExportExcel(students, selectedCols, gradeFilter);
    else printListOpenPrintWindow(students, selectedCols, gradeFilter);
}

// Export to CSV/Excel
function printListExportExcel(students, cols, gradeFilter) {
    function esc(v) { return '"' + String(v === null || v === undefined ? '' : v).replace(/"/g, '""') + '"'; }
    var csv = 'data:text/csv;charset=utf-8,';
    csv += esc('#') + ',' + cols.map(function(c){ return esc(c.label); }).join(',') + '\n';
    students.forEach(function(s, i) {
        csv += esc(i + 1) + ',' + cols.map(function(c){ return esc(s[c.key] || ''); }).join(',') + '\n';
    });
    var suffix = gradeFilter ? gradeFilter.replace(/\s+/g, '_') : 'All';
    var fname  = 'student_list_' + suffix + '_' + new Date().toISOString().split('T')[0] + '.csv';
    var link   = document.createElement('a');
    link.setAttribute('href', encodeURI(csv));
    link.setAttribute('download', fname);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    if (typeof showNotification === 'function') showNotification('Exported ' + students.length + ' students to Excel', 'success');
}

// Print window
function printListOpenPrintWindow(students, cols, gradeFilter) {
    var schoolName = (typeof PHP_SCHOOL_NAME !== 'undefined' && PHP_SCHOOL_NAME)
        ? PHP_SCHOOL_NAME
        : (document.querySelector('.sidebar-header h2') ? document.querySelector('.sidebar-header h2').textContent.trim() : 'School Management System');

    var headerCells = '<th style="width:36px;text-align:center;">#</th>' +
        cols.map(function(c){ return '<th>' + plEscHtml(c.label) + '</th>'; }).join('');

    var bodyRows = students.map(function(s, i) {
        return '<tr><td style="text-align:center;font-weight:600;">' + (i+1) + '</td>' +
            cols.map(function(c){ return '<td>' + (s[c.key] ? plEscHtml(s[c.key]) : '—') + '</td>'; }).join('') +
            '</tr>';
    }).join('');

    var classLabel = gradeFilter || 'All Classes';
    var genderVal  = document.getElementById('genderFilter') ? document.getElementById('genderFilter').value : '';
    var typeVal    = document.getElementById('typeFilter')   ? document.getElementById('typeFilter').value   : '';
    var printDate  = new Date().toLocaleDateString('en-GB', { year:'numeric', month:'long', day:'numeric' });
    var listTitle  = gradeFilter ? 'Student List \u2014 ' + gradeFilter : 'Student List \u2014 All Classes';

    var filterParts = ['Class/Stream: <strong>' + plEscHtml(classLabel) + '</strong>'];
    if (genderVal) filterParts.push('Gender: <strong>' + plEscHtml(genderVal) + '</strong>');
    if (typeVal)   filterParts.push('Type: <strong>'   + plEscHtml(typeVal)   + '</strong>');
    filterParts.push('Total: <strong>' + students.length + ' student(s)</strong>');
    var filterBar = filterParts.join(' &nbsp;|&nbsp; ');

    var html = '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">' +
        '<title>' + plEscHtml(listTitle) + '</title><style>' +
        '* { box-sizing:border-box; margin:0; padding:0; }' +
        'body { font-family:Arial,sans-serif; font-size:11.5px; color:#111; padding:14px; }' +
        '.rpt-header { text-align:center; margin-bottom:14px; padding-bottom:10px; border-bottom:3px solid #388e3c; }' +
        '.rpt-school { font-size:19px; font-weight:700; color:#1b5e20; letter-spacing:.5px; text-transform:uppercase; margin-bottom:2px; }' +
        '.rpt-title  { font-size:14px; font-weight:600; color:#388e3c; margin-bottom:2px; }' +
        '.rpt-date   { font-size:11px; color:#666; }' +
        '.rpt-filters { font-size:11px; color:#444; margin-bottom:10px; text-align:center; background:#f1f8e9; padding:6px 12px; border-radius:4px; }' +
        'table { width:100%; border-collapse:collapse; margin-bottom:16px; }' +
        'thead th { background:#388e3c; color:#fff; padding:7px 6px; text-align:left; font-size:10.5px; font-weight:700; border:1px solid #2e7d32; }' +
        'tbody tr:nth-child(even) { background:#f1f8e9; }' +
        'tbody td { padding:5px 6px; border:1px solid #ddd; font-size:10.5px; vertical-align:top; }' +
        '.rpt-footer { font-size:10px; color:#888; text-align:center; border-top:1px solid #ccc; padding-top:6px; margin-top:4px; }' +
        '@media print { @page { size:A4 landscape; margin:8mm; } .no-print { display:none !important; } body { padding:0; } }' +
        '</style></head><body>' +
        '<div class="rpt-header">' +
        '<div class="rpt-school">' + plEscHtml(schoolName) + '</div>' +
        '<div class="rpt-title">'  + plEscHtml(listTitle)  + '</div>' +
        '<div class="rpt-date">Printed: ' + printDate + '</div>' +
        '</div>' +
        '<div class="rpt-filters">' + filterBar + '</div>' +
        '<table><thead><tr>' + headerCells + '</tr></thead><tbody>' + bodyRows + '</tbody></table>' +
        '<div class="rpt-footer">' + plEscHtml(schoolName) + ' &mdash; ' + plEscHtml(listTitle) + ' &mdash; ' + printDate + ' &mdash; ' + students.length + ' student(s)</div>' +
        '<div class="no-print" style="text-align:center;margin-top:18px;display:flex;justify-content:center;gap:12px;">' +
        '<button onclick="window.print()" style="padding:10px 28px;background:#388e3c;color:white;border:none;border-radius:4px;cursor:pointer;font-size:14px;font-weight:600;">\uD83D\uDDB8\uFE0F Print</button>' +
        '<button onclick="window.close()" style="padding:10px 28px;background:#757575;color:white;border:none;border-radius:4px;cursor:pointer;font-size:14px;">Close</button>' +
        '</div></body></html>';

    var win = window.open('', '_blank', 'width=1150,height=780');
    if (!win) { alert('Please allow pop-ups for this site to use Print.'); return; }
    win.document.write(html);
    win.document.close();
    win.focus();
}

function plEscHtml(text) {
    return String(text === null || text === undefined ? '' : text)
        .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

</script>

<?php include 'includes/footer.php'; ?>
