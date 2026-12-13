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

$message = '';
$message_type = '';
$imported_count = 0;
$skipped_count = 0;
$error_count = 0;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['import_file'])) {
    $skip_duplicates = isset($_POST['skip_duplicates']);
    
    try {
        // Validate file upload
        if ($_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception("File upload error. Please try again.");
        }
        
        $file_tmp = $_FILES['import_file']['tmp_name'];
        $file_type = $_FILES['import_file']['type'];
        
        // Validate file type
        if (!in_array($file_type, ['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])) {
            throw new Exception("Invalid file type. Please upload a CSV file.");
        }
        
        // Read CSV file
        $handle = fopen($file_tmp, 'r');
        if ($handle === false) {
            throw new Exception("Could not open CSV file.");
        }
        
        // Get header row
        $header = fgetcsv($handle);
        if ($header === false) {
            throw new Exception("CSV file is empty or invalid.");
        }
        
        // Expected columns
        $expected_columns = ['admission_number', 'first_name', 'last_name', 'gender', 'date_of_birth', 'class_id', 'parent_name', 'parent_phone'];
        
        // Validate header
        $missing_columns = array_diff($expected_columns, $header);
        if (!empty($missing_columns)) {
            throw new Exception("Missing required columns: " . implode(', ', $missing_columns));
        }
        
        $db->beginTransaction();
        
        $row_number = 1;
        while (($data = fgetcsv($handle)) !== false) {
            $row_number++;
            
            try {
                // Map data to columns
                $row_data = array_combine($header, $data);
                
                // Validate required fields
                if (empty($row_data['admission_number']) || empty($row_data['first_name']) || empty($row_data['last_name'])) {
                    $errors[] = "Row $row_number: Missing required fields";
                    $error_count++;
                    continue;
                }
                
                // Check for duplicate admission number
                $stmt = $db->prepare("SELECT COUNT(*) FROM students WHERE admission_number = ?");
                $stmt->execute([$row_data['admission_number']]);
                
                if ($stmt->fetchColumn() > 0) {
                    if ($skip_duplicates) {
                        $skipped_count++;
                        continue;
                    } else {
                        $errors[] = "Row $row_number: Duplicate admission number - " . $row_data['admission_number'];
                        $error_count++;
                        continue;
                    }
                }

                
                // Insert student
                $stmt = $db->prepare("INSERT INTO students (admission_number, first_name, last_name, gender, date_of_birth, class_id, email, phone, address, status, admission_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                
                $stmt->execute([
                    $row_data['admission_number'],
                    $row_data['first_name'],
                    $row_data['last_name'],
                    $row_data['gender'] ?? 'Male',
                    $row_data['date_of_birth'] ?? null,
                    !empty($row_data['class_id']) ? (int)$row_data['class_id'] : null,
                    $row_data['parent_email'] ?? null,
                    $row_data['parent_phone'] ?? null,
                    $row_data['address'] ?? null,
                    $row_data['status'] ?? 'active'
                ]);
                
                $student_id = $db->lastInsertId();
                
                // Create parent if parent info provided
                if (!empty($row_data['parent_name']) && !empty($row_data['parent_phone'])) {
                    // Check if parent user exists
                    $parent_phone = $row_data['parent_phone'];
                    $stmt = $db->prepare("SELECT id FROM users WHERE phone = ? AND role = 'parent'");
                    $stmt->execute([$parent_phone]);
                    $user = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if (!$user) {
                        // Create parent user
                        $parent_email = $row_data['parent_email'] ?? strtolower(str_replace(' ', '.', $row_data['parent_name'])) . '@parent.com';
                        $default_password = password_hash('parent123', PASSWORD_DEFAULT);
                        
                        $stmt = $db->prepare("INSERT INTO users (full_name, email, phone, password, role, status) VALUES (?, ?, ?, ?, 'parent', 'active')");
                        $stmt->execute([
                            $row_data['parent_name'],
                            $parent_email,
                            $parent_phone,
                            $default_password
                        ]);
                        
                        $user_id = $db->lastInsertId();
                        
                        // Create parent record
                        $stmt = $db->prepare("INSERT INTO parents (user_id, id_number, address) VALUES (?, ?, ?)");
                        $stmt->execute([
                            $user_id,
                            'ID-' . rand(10000000, 99999999),
                            $row_data['address'] ?? ''
                        ]);
                        
                        $parent_id = $db->lastInsertId();
                    } else {
                        // Get existing parent
                        $stmt = $db->prepare("SELECT id FROM parents WHERE user_id = ?");
                        $stmt->execute([$user['id']]);
                        $parent = $stmt->fetch(PDO::FETCH_ASSOC);
                        $parent_id = $parent['id'];
                    }
                    
                    // Link student to parent
                    $stmt = $db->prepare("INSERT INTO student_parents (student_id, parent_id, relationship) VALUES (?, ?, 'Parent')");
                    $stmt->execute([$student_id, $parent_id]);
                }
                
                $imported_count++;
                
            } catch (Exception $e) {
                $errors[] = "Row $row_number: " . $e->getMessage();
                $error_count++;
            }
        }
        
        fclose($handle);
        $db->commit();
        
        $message = "Import completed! Imported: $imported_count, Skipped: $skipped_count, Errors: $error_count";
        $message_type = $error_count > 0 ? 'warning' : 'success';
        
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $message = "Import failed: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Store message in session and redirect
$_SESSION['temp_message'] = $message;
$_SESSION['temp_message_type'] = $message_type;
if (!empty($errors)) {
    $_SESSION['import_errors'] = $errors;
}

header("Location: students.php");
exit;
?>
