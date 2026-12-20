<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
// Allow super_admin and custom role users
if ($_SESSION['role'] !== 'super_admin' && $_SESSION['role'] !== 'custom') {
    header('Location: index');
    exit;
}

// Include finance access control
require_once 'includes/finance_access_check.php';
// SMS gateway helper (resolves the configured provider: own vs system)
require_once 'includes/sms_wrapper.php';
// Fines are shared with the Library module (library fines live on the loan row).
require_once 'includes/library_core.php';
require_once 'includes/fines_core.php';

$db = (new Database())->connect();
library_ensure($db);
fines_ensure($db);

$message = '';
$message_type = '';
$active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'overview';
// Embed mode: renders the workspace without the app sidebar/header (used by the dashboards).
$finance_embed = !empty($_GET['embed']);

// Get current academic year and term from Settings
$current_year = getCurrentAcademicYear();
$current_term = getCurrentTerm();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'update_payment_settings':
            try {
                // M-Pesa settings
                $paybill = sanitize($_POST['payment_paybill']);
                $account_number = sanitize($_POST['payment_account_number']);
                $till_number = sanitize($_POST['payment_till_number']);
                $instructions = sanitize($_POST['payment_instructions']);
                
                // Bank settings
                $bank_name = sanitize($_POST['bank_name']);
                $bank_account_number = sanitize($_POST['bank_account_number']);
                $bank_account_name = sanitize($_POST['bank_account_name']);
                $bank_branch = sanitize($_POST['bank_branch']);
                $bank_swift_code = sanitize($_POST['bank_swift_code']);
                $bank_instructions = sanitize($_POST['bank_instructions']);
                
                $stmt = $db->prepare("
                    UPDATE school_settings 
                    SET payment_paybill = ?,
                        payment_account_number = ?,
                        payment_till_number = ?,
                        payment_instructions = ?,
                        bank_name = ?,
                        bank_account_number = ?,
                        bank_account_name = ?,
                        bank_branch = ?,
                        bank_swift_code = ?,
                        bank_instructions = ?,
                        updated_at = NOW()
                    WHERE id = 1
                ");
                
                $result = $stmt->execute([
                    $paybill,
                    $account_number,
                    $till_number,
                    $instructions,
                    $bank_name,
                    $bank_account_number,
                    $bank_account_name,
                    $bank_branch,
                    $bank_swift_code,
                    $bank_instructions
                ]);
                
                if ($result) {
                    $message = "Payment settings updated successfully!";
                    $message_type = 'success';
                    header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=settings&success=" . urlencode($message));
                    exit;
                } else {
                    $message = "Failed to update payment settings.";
                    $message_type = 'error';
                }
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'delete_mpesa_settings':
            try {
                $stmt = $db->prepare("
                    UPDATE school_settings 
                    SET payment_paybill = '',
                        payment_account_number = '',
                        payment_till_number = '',
                        payment_instructions = '',
                        updated_at = NOW()
                    WHERE id = 1
                ");
                
                if ($stmt->execute()) {
                    $message = "M-Pesa payment settings deleted successfully!";
                    $message_type = 'success';
                    header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=settings&success=" . urlencode($message));
                    exit;
                } else {
                    $message = "Failed to delete M-Pesa settings.";
                    $message_type = 'error';
                }
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'delete_bank_settings':
            try {
                $stmt = $db->prepare("
                    UPDATE school_settings 
                    SET bank_name = '',
                        bank_account_number = '',
                        bank_account_name = '',
                        bank_branch = '',
                        bank_swift_code = '',
                        bank_instructions = '',
                        updated_at = NOW()
                    WHERE id = 1
                ");
                
                if ($stmt->execute()) {
                    $message = "Bank payment settings deleted successfully!";
                    $message_type = 'success';
                    header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=settings&success=" . urlencode($message));
                    exit;
                } else {
                    $message = "Failed to delete bank settings.";
                    $message_type = 'error';
                }
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'save_payhero_credentials':
            // This will be handled in API settings page later
            $message = "API credentials will be configured in the API Settings section.";
            $message_type = 'info';
            $active_tab = 'api_config';
            break;
            
        case 'register_payment_channel':
            try {
                // Use hardcoded PayHero credentials
                $payhero_auth_token = 'Basic dlVMVGo1UEpuUG9BVUZsekZ6R286enZZN3IzWUg1TlVFdWVYUzU2ZzBkSzhVa2l6Y09XQ0pvUzNrS3BRNA==';
                $payhero_account_id = 7092;
                
                $channelType = sanitize($_POST['channel_type']);
                $shortCode = sanitize($_POST['short_code']);
                $accountNumber = sanitize($_POST['account_number'] ?? '');
                $description = sanitize($_POST['description']);
                
                // Prepare registration data
                $registrationData = [
                    'channel_type' => $channelType,
                    'account_id' => $payhero_account_id,
                    'short_code' => $shortCode,
                    'account_number' => $accountNumber,
                    'description' => $description
                ];
                
                // Call PayHero API
                $ch = curl_init('https://backend.payhero.co.ke/api/v2/payment_channels');
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => json_encode($registrationData),
                    CURLOPT_HTTPHEADER => [
                        'Content-Type: application/json',
                        'Authorization: ' . $payhero_auth_token
                    ]
                ]);
                
                $response = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                
                $result = json_decode($response, true);
                
                if (($httpCode === 200 || $httpCode === 201) && isset($result['id'])) {
                    $message = "Payment channel registered successfully! Channel ID: {$result['id']}";
                    $message_type = 'success';
                    header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=api_config&success=" . urlencode($message));
                    exit;
                } else {
                    $error_msg = $result['error_message'] ?? $response;
                    throw new Exception("Registration failed: {$error_msg}");
                }
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            $active_tab = 'api_config';
            break;
            
        case 'send_balance_sms':
            try {
                $sms_message = sanitize($_POST['sms_message']);
                $scope = $_POST['recipient_scope'] ?? 'all';
                $scope_grade = trim($_POST['scope_grade'] ?? '');
                $scope_student = (int)($_POST['scope_student'] ?? 0);
                
                // Get SMS API settings (honour the configured provider mode)
                $stmt = $db->query("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
                $sms_settings = $stmt->fetch(PDO::FETCH_ASSOC);

                $own_mode = $sms_settings ? (sms_delivery_mode($sms_settings) === 'own') : false;
                if ($own_mode) {
                    $own_key = $_SESSION['own_sms_api_key'] ?? ($sms_settings['own_api_key'] ?? '');
                    if ($own_key === '') {
                        throw new Exception("Your own SMS provider is not configured. Add your API key in SMS settings.");
                    }
                } elseif (!$sms_settings || empty($sms_settings['api_key'])) {
                    throw new Exception("SMS API not configured. Please configure SMS settings first.");
                }
                
                // Get school settings
                $stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
                $school_settings = $stmt->fetch(PDO::FETCH_ASSOC);
                
                // Get students with fee balance, filtered by the chosen scope
                $sql = "
                    SELECT DISTINCT
                        s.id, s.first_name, s.last_name, s.admission_number,
                        p.phone,
                        (COALESCE(fs.total_amount, 0) - COALESCE(SUM(fp.amount_paid), 0) - COALESCE(SUM(fd.discount_value), 0)) as balance
                    FROM students s
                    LEFT JOIN classes c ON s.class_id = c.id
                    LEFT JOIN fee_structures fs ON c.grade_level = (SELECT grade_name FROM cbc_grades WHERE id = fs.grade_id) 
                                                 AND s.student_type = fs.student_type
                                                 AND fs.academic_year = '$current_year'
                                                 AND fs.term = $current_term
                    LEFT JOIN fee_payments fp ON s.id = fp.student_id 
                                               AND fp.academic_year = '$current_year'
                                               AND fp.term = $current_term
                    LEFT JOIN fee_discounts fd ON s.id = fd.student_id 
                                                AND fd.academic_year = '$current_year'
                                                AND fd.term = $current_term
                                                AND fd.is_active = 1
                    JOIN student_parents sp ON s.id = sp.student_id
                    JOIN parents p ON sp.parent_id = p.id
                    WHERE s.status = 'active' 
                    AND p.phone IS NOT NULL 
                    AND p.phone != ''
                ";
                $params = [];
                if ($scope === 'grade' && $scope_grade !== '') {
                    $sql .= " AND c.grade_level = ?";
                    $params[] = $scope_grade;
                } elseif ($scope === 'student' && $scope_student > 0) {
                    $sql .= " AND s.id = ?";
                    $params[] = $scope_student;
                }
                $sql .= "
                    GROUP BY s.id, s.first_name, s.last_name, s.admission_number, p.phone, fs.total_amount
                    HAVING (COALESCE(fs.total_amount, 0) - COALESCE(SUM(fp.amount_paid), 0) - COALESCE(SUM(fd.discount_value), 0)) > 0
                ";
                $stmt = $db->prepare($sql);
                $stmt->execute($params);
                $parents = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                if (empty($parents)) {
                    throw new Exception("No parents with fee balance found for the selected recipients.");
                }
                
                // SMS gateway is built per-recipient via the configured provider
                
                $sent_count = 0;
                $failed_count = 0;
                
                foreach ($parents as $parent) {
                    // Replace placeholders
                    $message = str_replace('[STUDENT_NAME]', $parent['first_name'] . ' ' . $parent['last_name'], $sms_message);
                    $message = str_replace('[ADM_NO]', $parent['admission_number'], $message);
                    $message = str_replace('[BALANCE]', number_format($parent['balance'], 2), $message);
                    $message = str_replace('[SCHOOL_NAME]', $school_settings['school_name'] ?? 'School', $message);
                    $message = str_replace('[PHONE]', $parent['phone'], $message);
                    
                    // Format phone number
                    $phone = BlessedTextsSMS::formatPhoneNumber($parent['phone']);
                    
                    // Send SMS via the configured provider
                    $result = sendSingleSMSWithBalance($db, $_SESSION['user_id'] ?? null, $phone, $message);
                    
                    if ($result['success']) {
                        $sent_count++;
                        
                        // Log SMS
                        try {
                            $stmt = $db->prepare("
                                INSERT INTO sms_logs 
                                (recipient_type, recipient_id, phone_number, message, message_type, status, sent_at)
                                VALUES ('parent', ?, ?, ?, 'fee_balance', 'sent', NOW())
                            ");
                            $stmt->execute([$parent['id'], $phone, $message]);
                        } catch (Exception $e) {
                            // Ignore logging errors
                        }
                    } else {
                        $failed_count++;
                    }
                }
                
                if ($sent_count > 0) {
                    $message = "SMS sent successfully to $sent_count parent(s) with fee balance!";
                    if ($failed_count > 0) {
                        $message .= " ($failed_count failed)";
                    }
                    $message_type = 'success';
                } else {
                    $message = "Failed to send SMS. Please check your SMS API configuration.";
                    $message_type = 'error';
                }
                $active_tab = 'sms';
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
                $active_tab = 'sms';
            }
            break;
            
        case 'send_all_sms':
            try {
                $sms_message = sanitize($_POST['sms_message']);
                
                // Get SMS API settings (honour the configured provider mode)
                $stmt = $db->query("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
                $sms_settings = $stmt->fetch(PDO::FETCH_ASSOC);

                $own_mode = $sms_settings ? (sms_delivery_mode($sms_settings) === 'own') : false;
                if ($own_mode) {
                    $own_key = $_SESSION['own_sms_api_key'] ?? ($sms_settings['own_api_key'] ?? '');
                    if ($own_key === '') {
                        throw new Exception("Your own SMS provider is not configured. Add your API key in SMS settings.");
                    }
                } elseif (!$sms_settings || empty($sms_settings['api_key'])) {
                    throw new Exception("SMS API not configured. Please configure SMS settings first.");
                }
                
                // Get school settings
                $stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
                $school_settings = $stmt->fetch(PDO::FETCH_ASSOC);
                
                // Get all parents
                $stmt = $db->query("
                    SELECT DISTINCT
                        s.id, s.first_name, s.last_name, s.admission_number,
                        p.phone
                    FROM students s
                    JOIN student_parents sp ON s.id = sp.student_id
                    JOIN parents p ON sp.parent_id = p.id
                    WHERE s.status = 'active' 
                    AND p.phone IS NOT NULL 
                    AND p.phone != ''
                ");
                $parents = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                if (empty($parents)) {
                    throw new Exception("No parents found with valid phone numbers.");
                }
                
                // SMS gateway is built per-recipient via the configured provider
                
                $sent_count = 0;
                $failed_count = 0;
                
                foreach ($parents as $parent) {
                    // Replace placeholders
                    $message = str_replace('[STUDENT_NAME]', $parent['first_name'] . ' ' . $parent['last_name'], $sms_message);
                    $message = str_replace('[ADM_NO]', $parent['admission_number'], $message);
                    $message = str_replace('[SCHOOL_NAME]', $school_settings['school_name'] ?? 'School', $message);
                    $message = str_replace('[TERM]', $school_settings['current_term'] ?? '', $message);
                    $message = str_replace('[YEAR]', $school_settings['academic_year'] ?? '', $message);
                    $message = str_replace('[PHONE]', $parent['phone'], $message);
                    
                    // Format phone number
                    $phone = BlessedTextsSMS::formatPhoneNumber($parent['phone']);
                    
                    // Send SMS via the configured provider
                    $result = sendSingleSMSWithBalance($db, $_SESSION['user_id'] ?? null, $phone, $message);
                    
                    if ($result['success']) {
                        $sent_count++;
                        
                        // Log SMS
                        try {
                            $stmt = $db->prepare("
                                INSERT INTO sms_logs 
                                (recipient_type, recipient_id, phone_number, message, message_type, status, sent_at)
                                VALUES ('parent', ?, ?, ?, 'fee_reminder', 'sent', NOW())
                            ");
                            $stmt->execute([$parent['id'], $phone, $message]);
                        } catch (Exception $e) {
                            // Ignore logging errors
                        }
                    } else {
                        $failed_count++;
                    }
                }
                
                if ($sent_count > 0) {
                    $message = "SMS sent successfully to $sent_count parent(s)!";
                    if ($failed_count > 0) {
                        $message .= " ($failed_count failed)";
                    }
                    $message_type = 'success';
                } else {
                    $message = "Failed to send SMS. Please check your SMS API configuration.";
                    $message_type = 'error';
                }
                $active_tab = 'sms';
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
                $active_tab = 'sms';
            }
            break;
            
        case 'add_expense':
            try {
                $category = sanitize($_POST['category']);
                $amount = (float)$_POST['amount'];
                $expense_date = sanitize($_POST['expense_date']);
                $term = (int)$_POST['term'];
                $description = sanitize($_POST['description']);
                $reference = sanitize($_POST['reference'] ?? '');
                
                $stmt = $db->prepare("
                    INSERT INTO school_expenses 
                    (category, amount, expense_date, academic_year, term, description, reference, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $category, $amount, $expense_date, $current_year, $term, $description, $reference, $_SESSION['user_id']
                ]);
                
                $message = "Expense added successfully!";
                $message_type = 'success';
                header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=expenses&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
                $active_tab = 'expenses';
            }
            break;
            
        case 'add_income':
            try {
                $source = sanitize($_POST['source']);
                $amount = (float)$_POST['amount'];
                $income_date = sanitize($_POST['income_date']);
                $term = (int)$_POST['term'];
                $description = sanitize($_POST['description']);
                $reference = sanitize($_POST['reference'] ?? '');
                
                $stmt = $db->prepare("
                    INSERT INTO school_income 
                    (source, amount, income_date, academic_year, term, description, reference, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $source, $amount, $income_date, $current_year, $term, $description, $reference, $_SESSION['user_id']
                ]);
                
                $message = "Income added successfully!";
                $message_type = 'success';
                header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=income&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
                $active_tab = 'income';
            }
            break;
            
        case 'edit_expense':
            try {
                $expense_id = (int)$_POST['expense_id'];
                $category = $_POST['category'];
                $amount = (float)$_POST['amount'];
                $expense_date = $_POST['expense_date'];
                $term = (int)$_POST['term'];
                $description = $_POST['description'];
                $reference = $_POST['reference'] ?? null;
                
                $stmt = $db->prepare("
                    UPDATE school_expenses 
                    SET category = ?, amount = ?, expense_date = ?, term = ?, 
                        description = ?, reference = ?
                    WHERE id = ?
                ");
                $stmt->execute([$category, $amount, $expense_date, $term, $description, $reference, $expense_id]);
                
                $message = "Expense updated successfully!";
                $message_type = 'success';
                header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=expenses&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
                $active_tab = 'expenses';
            }
            break;
            
        case 'delete_expense':
            try {
                $expense_id = (int)$_POST['expense_id'];
                
                $stmt = $db->prepare("DELETE FROM school_expenses WHERE id = ?");
                $stmt->execute([$expense_id]);
                
                $message = "Expense deleted successfully!";
                $message_type = 'success';
                header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=expenses&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
                $active_tab = 'expenses';
            }
            break;
            
        case 'edit_income':
            try {
                $income_id = (int)$_POST['income_id'];
                $source = $_POST['source'];
                $amount = (float)$_POST['amount'];
                $income_date = $_POST['income_date'];
                $term = (int)$_POST['term'];
                $description = $_POST['description'];
                $reference = $_POST['reference'] ?? null;
                
                $stmt = $db->prepare("
                    UPDATE school_income 
                    SET source = ?, amount = ?, income_date = ?, term = ?, 
                        description = ?, reference = ?
                    WHERE id = ?
                ");
                $stmt->execute([$source, $amount, $income_date, $term, $description, $reference, $income_id]);
                
                $message = "Income updated successfully!";
                $message_type = 'success';
                header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=income&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
                $active_tab = 'income';
            }
            break;
            
        case 'delete_income':
            try {
                $income_id = (int)$_POST['income_id'];
                
                $stmt = $db->prepare("DELETE FROM school_income WHERE id = ?");
                $stmt->execute([$income_id]);
                
                $message = "Income deleted successfully!";
                $message_type = 'success';
                header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=income&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
                $active_tab = 'income';
            }
            break;

        case 'add_fine':
            try {
                $fine_type = sanitize($_POST['fine_type'] ?? 'Other');
                if (!in_array($fine_type, fines_types(), true)) {
                    $fine_type = 'Other';
                }
                $student_id = (int)($_POST['student_id'] ?? 0) ?: null;
                $person_name = sanitize($_POST['person_name'] ?? '');
                $person_ref = sanitize($_POST['person_ref'] ?? '') ?: null;

                // If a student was picked, take the name/reference from the record
                // (and make sure it is a still-active student).
                if ($student_id) {
                    $st = $db->prepare("SELECT first_name, last_name, admission_number FROM students WHERE id = ? AND status = 'active'");
                    $st->execute([$student_id]);
                    $stu = $st->fetch(PDO::FETCH_ASSOC);
                    if (!$stu) {
                        throw new Exception('Select an active student for this fine.');
                    }
                    $person_name = trim($stu['first_name'] . ' ' . $stu['last_name']);
                    $person_ref = (string)$stu['admission_number'];
                }
                if ($person_name === '') {
                    throw new Exception('Select the student this fine is for.');
                }
                $amount = (float)($_POST['amount'] ?? 0);
                if ($amount <= 0) {
                    throw new Exception('Enter a fine amount greater than zero.');
                }
                $fine_date = sanitize($_POST['fine_date'] ?? '') ?: date('Y-m-d');
                $due_date = sanitize($_POST['due_date'] ?? '') ?: null;
                $description = sanitize($_POST['description'] ?? '');

                $stmt = $db->prepare("INSERT INTO fines
                    (fine_type, student_id, person_name, person_ref, description, amount, fine_date, due_date, status, recorded_by, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'unpaid', ?, ?)");
                $stmt->execute([
                    $fine_type, $student_id, $person_name, $person_ref, $description,
                    $amount, $fine_date, $due_date, $_SESSION['user_id'], date('Y-m-d H:i:s'),
                ]);

                $message = "Fine recorded successfully!";
                $message_type = 'success';
                header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=fines&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
                $active_tab = 'fines';
            }
            break;

        case 'settle_fine':
            try {
                $fine_id = (int)($_POST['fine_id'] ?? 0);
                $row = fines_get($db, $fine_id);
                if (!$row) {
                    throw new Exception('Fine not found.');
                }
                if ($row['status'] === 'paid') {
                    throw new Exception('This fine is already settled.');
                }
                if ($row['status'] === 'waived') {
                    throw new Exception('This fine was waived — nothing to settle.');
                }
                $reference = fines_settle($db, $row, (int)$_SESSION['user_id']);
                $message = 'Fine of ' . formatCurrency((float)$row['amount']) . ' settled. Recorded as income (' . $reference . ').';
                header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=fines&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
                $active_tab = 'fines';
            }
            break;

        case 'waive_fine':
            try {
                $fine_id = (int)($_POST['fine_id'] ?? 0);
                if (!fines_get($db, $fine_id)) {
                    throw new Exception('Fine not found.');
                }
                fines_waive($db, $fine_id);
                $message = "Fine waived.";
                header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=fines&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
                $active_tab = 'fines';
            }
            break;

        case 'delete_fine':
            try {
                $fine_id = (int)($_POST['fine_id'] ?? 0);
                $db->prepare("DELETE FROM fines WHERE id = ?")->execute([$fine_id]);
                $message = "Fine removed.";
                header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=fines&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
                $active_tab = 'fines';
            }
            break;

        case 'settle_library_fine':
            try {
                $loan_id = (int)($_POST['loan_id'] ?? 0);
                $loan = library_loan_by_id($db, $loan_id);
                if (!$loan) {
                    throw new Exception('Loan not found.');
                }
                if (($loan['fine_status'] ?? '') === 'paid') {
                    throw new Exception('This fine is already settled.');
                }
                $rate = (float)library_get_settings($db)['fine_per_day'];
                $amount = library_overdue_fine($loan, $rate);
                if ($amount <= 0) {
                    throw new Exception('There is no outstanding fine on this loan.');
                }
                $reference = library_record_fine_payment($db, $loan, $amount, (int)$_SESSION['user_id']);
                $message = 'Fine of ' . formatCurrency($amount) . ' settled. Recorded as income (' . $reference . ').';
                header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=fines&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
                $active_tab = 'fines';
            }
            break;

        case 'waive_library_fine':
            try {
                $loan_id = (int)($_POST['loan_id'] ?? 0);
                $db->prepare("UPDATE library_loans SET fine_status = 'waived', updated_at = ? WHERE id = ?")
                   ->execute([date('Y-m-d H:i:s'), $loan_id]);
                $message = "Fine waived.";
                header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=fines&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
                $active_tab = 'fines';
            }
            break;
            
        case 'waive_student_fines':
            try {
                $student_id = (int)($_POST['student_id'] ?? 0);
                if ($student_id <= 0) {
                    throw new Exception('Student not found.');
                }
                $st = $db->prepare("SELECT admission_number, first_name, last_name FROM students WHERE id = ?");
                $st->execute([$student_id]);
                $stu = $st->fetch(PDO::FETCH_ASSOC);
                if (!$stu) {
                    throw new Exception('Student not found.');
                }
                $adm = trim((string)$stu['admission_number']);
                $now = date('Y-m-d H:i:s');

                // Library fines raised on the student's loans.
                $db->prepare("UPDATE library_loans SET fine_status = 'waived', updated_at = ?
                              WHERE fine_status = 'unpaid' AND borrower_ref = ?")
                   ->execute([$now, $adm]);

                // Central fines (disciplinary, property damage, other).
                $db->prepare("UPDATE fines SET status = 'waived', updated_at = ?
                              WHERE status = 'unpaid' AND (student_id = ? OR (student_id IS NULL AND person_ref = ?))")
                   ->execute([$now, $student_id, $adm]);

                $message = 'Outstanding fines waived for ' . trim($stu['first_name'] . ' ' . $stu['last_name']) . '.';
                header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=balances&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
                $active_tab = 'balances';
            }
            break;

        case 'create_fee_structure':
        case 'create_fee_group':
            try {
                $grade_id = (int)$_POST['grade_id'];
                $student_type = sanitize($_POST['student_type']);
                $academic_year = sanitize($_POST['academic_year']);
                $term = (int)$_POST['term'];
                
                $tuition_fee = (float)$_POST['tuition_fee'];
                $boarding_fee = (float)($_POST['boarding_fee'] ?? 0);
                $transport_fee = (float)($_POST['transport_fee'] ?? 0);
                $lunch_fee = (float)($_POST['lunch_fee'] ?? 0);
                $activity_fee = (float)($_POST['activity_fee'] ?? 0);
                $exam_fee = (float)($_POST['exam_fee'] ?? 0);
                $library_fee = (float)($_POST['library_fee'] ?? 0);
                $other_fees = (float)($_POST['other_fees'] ?? 0);
                
                $total_amount = $tuition_fee + $boarding_fee + $transport_fee + $lunch_fee + 
                               $activity_fee + $exam_fee + $library_fee + $other_fees;
                
                $stmt = $db->prepare("
                    INSERT INTO fee_structures 
                    (structure_name, grade_id, student_type, academic_year, term, tuition_fee, 
                     boarding_fee, transport_fee, lunch_fee, activity_fee, exam_fee, library_fee, 
                     other_fees, total_amount)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                    tuition_fee = VALUES(tuition_fee),
                    boarding_fee = VALUES(boarding_fee),
                    transport_fee = VALUES(transport_fee),
                    lunch_fee = VALUES(lunch_fee),
                    activity_fee = VALUES(activity_fee),
                    exam_fee = VALUES(exam_fee),
                    library_fee = VALUES(library_fee),
                    other_fees = VALUES(other_fees),
                    total_amount = VALUES(total_amount)
                ");
                
                $structure_name = "Fee Structure - Grade $grade_id - $student_type - $academic_year Term $term";
                $stmt->execute([
                    $structure_name, $grade_id, $student_type, $academic_year, $term,
                    $tuition_fee, $boarding_fee, $transport_fee, $lunch_fee,
                    $activity_fee, $exam_fee, $library_fee, $other_fees, $total_amount
                ]);
                
                $message = "Fee structure created successfully!";
                $message_type = 'success';
                header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=configuration&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'delete_fee_group':
            try {
                $fee_group_id = (int)$_POST['fee_group_id'];
                
                $stmt = $db->prepare("DELETE FROM fee_structures WHERE id = ?");
                $stmt->execute([$fee_group_id]);
                
                $message = "Fee group deleted successfully!";
                $message_type = 'success';
                header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=configuration&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'update_fee_group':
            try {
                $fee_group_id = (int)$_POST['fee_group_id'];
                $grade_id = (int)$_POST['grade_id'];
                $student_type = sanitize($_POST['student_type']);
                $academic_year = sanitize($_POST['academic_year']);
                $term = (int)$_POST['term'];
                
                $tuition_fee = (float)$_POST['tuition_fee'];
                $boarding_fee = (float)($_POST['boarding_fee'] ?? 0);
                $transport_fee = (float)($_POST['transport_fee'] ?? 0);
                $lunch_fee = (float)($_POST['lunch_fee'] ?? 0);
                $activity_fee = (float)($_POST['activity_fee'] ?? 0);
                $exam_fee = (float)($_POST['exam_fee'] ?? 0);
                $library_fee = (float)($_POST['library_fee'] ?? 0);
                $other_fees = (float)($_POST['other_fees'] ?? 0);
                
                $total_amount = $tuition_fee + $boarding_fee + $transport_fee + $lunch_fee + 
                               $activity_fee + $exam_fee + $library_fee + $other_fees;
                
                $stmt = $db->prepare("
                    UPDATE fee_structures SET
                    grade_id = ?, student_type = ?, academic_year = ?, term = ?,
                    tuition_fee = ?, boarding_fee = ?, transport_fee = ?, lunch_fee = ?,
                    activity_fee = ?, exam_fee = ?, library_fee = ?, other_fees = ?,
                    total_amount = ?
                    WHERE id = ?
                ");
                
                $stmt->execute([
                    $grade_id, $student_type, $academic_year, $term,
                    $tuition_fee, $boarding_fee, $transport_fee, $lunch_fee,
                    $activity_fee, $exam_fee, $library_fee, $other_fees, $total_amount,
                    $fee_group_id
                ]);
                
                $message = "Fee structure updated successfully!";
                $message_type = 'success';
                header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=configuration&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'record_payment':
            try {
                $student_id = (int)$_POST['student_id'];
                $amount_paid = (float)$_POST['amount_paid'];
                $payment_method = sanitize($_POST['payment_method']);
                $transaction_ref = sanitize($_POST['transaction_ref'] ?? '');
                $payment_date = sanitize($_POST['payment_date']);
                $notes = sanitize($_POST['notes'] ?? '');
                $send_sms = isset($_POST['send_sms']) && $_POST['send_sms'] == '1';
                
                $stmt = $db->prepare("
                    INSERT INTO fee_payments 
                    (student_id, academic_year, term, amount_paid, amount, payment_method, 
                     transaction_ref, payment_date, received_by, notes)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $student_id, $current_year, $current_term, $amount_paid, $amount_paid,
                    $payment_method, $transaction_ref, $payment_date, $_SESSION['user_id'], $notes
                ]);
                
                $payment_id = $db->lastInsertId();
                
                // Send SMS if requested
                if ($send_sms) {
                    try {
                        // Get student and parent details
                        $stmt = $db->prepare("
                            SELECT s.first_name, s.last_name, s.student_type, p.phone as parent_phone,
                                   c.grade_level,
                                   (SELECT g.id FROM cbc_grades g WHERE g.grade_name = c.grade_level LIMIT 1) as grade_id
                            FROM students s
                            LEFT JOIN classes c ON s.class_id = c.id
                            LEFT JOIN student_parents sp ON s.id = sp.student_id AND sp.is_primary = 1
                            LEFT JOIN parents p ON sp.parent_id = p.id
                            WHERE s.id = ?
                        ");
                        $stmt->execute([$student_id]);
                        $student = $stmt->fetch(PDO::FETCH_ASSOC);
                        
                        if ($student && !empty($student['parent_phone'])) {
                            // Get expected fee and total paid
                            $stmt = $db->prepare("
                                SELECT COALESCE(SUM(fs.total_amount), 0) as expected_fee
                                FROM fee_structures fs
                                WHERE fs.grade_id = ?
                                AND fs.student_type = ?
                                AND fs.academic_year = ?
                                AND fs.term = ?
                            ");
                            $stmt->execute([$student['grade_id'], $student['student_type'], $current_year, $current_term]);
                            $fee_data = $stmt->fetch(PDO::FETCH_ASSOC);
                            
                            $stmt = $db->prepare("
                                SELECT COALESCE(SUM(amount_paid), 0) as total_paid
                                FROM fee_payments
                                WHERE student_id = ?
                                AND academic_year = ?
                                AND term = ?
                            ");
                            $stmt->execute([$student_id, $current_year, $current_term]);
                            $payment_data = $stmt->fetch(PDO::FETCH_ASSOC);
                            
                            $expected_fee = $fee_data['expected_fee'];
                            $total_paid = $payment_data['total_paid'];
                            
                            // Get SMS settings (honour the configured provider mode)
                            $stmt = $db->query("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
                            $sms_settings = $stmt->fetch(PDO::FETCH_ASSOC);

                            $pay_own_mode = $sms_settings ? (sms_delivery_mode($sms_settings) === 'own') : false;
                            $pay_ready = $sms_settings && ($pay_own_mode
                                ? (($_SESSION['own_sms_api_key'] ?? ($sms_settings['own_api_key'] ?? '')) !== '')
                                : !empty($sms_settings['api_key']));

                            if ($pay_ready) {
                                // Calculate new balance
                                $new_balance = $expected_fee - $total_paid;
                                $receipt_no = str_pad($payment_id, 6, '0', STR_PAD_LEFT);
                                
                                // Format phone number
                                $phone = BlessedTextsSMS::formatPhoneNumber($student['parent_phone']);
                                
                                // Create SMS message
                                $student_name = $student['first_name'] . ' ' . $student['last_name'];
                                $message_text = "Payment received for $student_name. Amount: KES " . number_format($amount_paid, 2) . 
                                               ". Receipt No: $receipt_no. New Balance: KES " . number_format($new_balance, 2) . 
                                               ". Thank you!";
                                
                                // Send SMS via the configured provider
                                $result = sendSingleSMSWithBalance($db, $_SESSION['user_id'] ?? null, $phone, $message_text);
                                
                                // Log SMS (optional - you can create an sms_logs table)
                                if ($result['success']) {
                                    try {
                                        $stmt = $db->prepare("
                                            INSERT INTO sms_logs 
                                            (recipient_type, recipient_id, phone_number, message, message_type, status, sent_at)
                                            VALUES ('parent', ?, ?, ?, 'fee_payment', 'sent', NOW())
                                        ");
                                        $stmt->execute([$student_id, $phone, $message_text]);
                                    } catch (Exception $e) {
                                        // Ignore logging errors
                                    }
                                }
                            }
                        }
                    } catch (Exception $e) {
                        // Don't fail the payment if SMS fails
                        error_log("SMS sending failed: " . $e->getMessage());
                    }
                }
                
                $message = "Payment recorded successfully!";
                $message_type = 'success';
                header("Location: print_receipt?payment_id=$payment_id");
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'add_discount':
            try {
                $student_id = (int)$_POST['student_id'];
                $discount_type = sanitize($_POST['discount_type']);
                $discount_value = (float)$_POST['discount_value'];
                $reason = sanitize($_POST['reason']);
                $academic_year = sanitize($_POST['academic_year']);
                $term = (int)$_POST['term'];
                
                $stmt = $db->prepare("
                    INSERT INTO fee_discounts 
                    (student_id, discount_type, discount_value, reason, academic_year, term, approved_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $student_id, $discount_type, $discount_value, $reason,
                    $academic_year, $term, $_SESSION['user_id']
                ]);
                
                $message = "Discount added successfully!";
                $message_type = 'success';
                header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=discounts&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'remove_discount':
            try {
                $discount_id = (int)$_POST['discount_id'];
                
                $stmt = $db->prepare("UPDATE fee_discounts SET is_active = 0 WHERE id = ?");
                $stmt->execute([$discount_id]);
                
                $message = "Discount removed successfully!";
                $message_type = 'success';
                header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=discounts&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'update_payment':
            try {
                $payment_id = (int)$_POST['payment_id'];
                $student_id = (int)$_POST['student_id'];
                $amount_paid = (float)$_POST['amount_paid'];
                $payment_method = sanitize($_POST['payment_method']);
                $transaction_ref = sanitize($_POST['transaction_ref'] ?? '');
                $payment_date = sanitize($_POST['payment_date']);
                $notes = sanitize($_POST['notes'] ?? '');
                
                $stmt = $db->prepare("
                    UPDATE fee_payments 
                    SET student_id = ?, amount_paid = ?, payment_method = ?, 
                        transaction_ref = ?, payment_date = ?, notes = ?
                    WHERE id = ?
                ");
                $stmt->execute([
                    $student_id, $amount_paid, $payment_method,
                    $transaction_ref, $payment_date, $notes, $payment_id
                ]);
                
                $message = "Payment updated successfully!";
                $message_type = 'success';
                header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=payments&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'delete_payment':
            try {
                $payment_id = (int)$_POST['payment_id'];
                
                $stmt = $db->prepare("DELETE FROM fee_payments WHERE id = ?");
                $stmt->execute([$payment_id]);
                
                $message = "Payment deleted successfully!";
                $message_type = 'success';
                header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=payments&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'save_fee_structure':
            try {
                $grade_level = sanitize($_POST['grade_level']);
                $is_boarding = (int)$_POST['is_boarding'];
                $student_type = $is_boarding ? 'Boarding' : 'Day Scholar';
                $tuition_fee = (float)($_POST['tuition_fee'] ?? 0);
                $boarding_fee = (float)($_POST['boarding_fee'] ?? 0);
                $transport_fee = (float)($_POST['transport_fee'] ?? 0);
                $lunch_fee = (float)($_POST['lunch_fee'] ?? 0);
                $activity_fee = (float)($_POST['activity_fee'] ?? 0);
                $exam_fee = (float)($_POST['exam_fee'] ?? 0);
                $library_fee = (float)($_POST['library_fee'] ?? 0);
                $other_fees = (float)($_POST['other_fees'] ?? 0);
                $academic_year = sanitize($_POST['academic_year']);
                $term = (int)$_POST['term'];
                
                $total_amount = $tuition_fee + $boarding_fee + $transport_fee + $lunch_fee + 
                               $activity_fee + $exam_fee + $library_fee + $other_fees;
                
                // Get grade_id from grade_level
                $stmt = $db->prepare("SELECT id FROM cbc_grades WHERE grade_name = ?");
                $stmt->execute([$grade_level]);
                $grade = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$grade) {
                    throw new Exception("Invalid grade level selected");
                }
                
                $grade_id = $grade['id'];
                $structure_name = "Fee Structure - $grade_level - $student_type - $academic_year Term $term";
                
                // Check if structure already exists
                $stmt = $db->prepare("
                    SELECT id FROM fee_structures 
                    WHERE grade_id = ? AND student_type = ? AND academic_year = ? AND term = ?
                ");
                $stmt->execute([$grade_id, $student_type, $academic_year, $term]);
                $existing = $stmt->fetch();
                
                if ($existing) {
                    // Update existing
                    $stmt = $db->prepare("
                        UPDATE fee_structures SET
                            structure_name = ?,
                            tuition_fee = ?, boarding_fee = ?, transport_fee = ?, lunch_fee = ?,
                            activity_fee = ?, exam_fee = ?, library_fee = ?, other_fees = ?,
                            total_amount = ?, updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([
                        $structure_name,
                        $tuition_fee, $boarding_fee, $transport_fee, $lunch_fee,
                        $activity_fee, $exam_fee, $library_fee, $other_fees,
                        $total_amount, $existing['id']
                    ]);
                    $message = "Fee structure updated successfully!";
                } else {
                    // Insert new
                    $stmt = $db->prepare("
                        INSERT INTO fee_structures 
                        (structure_name, grade_id, student_type, academic_year, term,
                         tuition_fee, boarding_fee, transport_fee, lunch_fee,
                         activity_fee, exam_fee, library_fee, other_fees, total_amount)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $structure_name, $grade_id, $student_type, $academic_year, $term,
                        $tuition_fee, $boarding_fee, $transport_fee, $lunch_fee,
                        $activity_fee, $exam_fee, $library_fee, $other_fees, $total_amount
                    ]);
                    $message = "Fee structure created successfully!";
                }
                
                $message_type = 'success';
                header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=components&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'delete_fee_structure':
            try {
                $structure_id = (int)$_POST['structure_id'];
                
                $stmt = $db->prepare("DELETE FROM fee_structures WHERE id = ?");
                $stmt->execute([$structure_id]);
                
                $message = "Fee structure deleted successfully!";
                $message_type = 'success';
                header("Location: finance?" . (!empty($finance_embed) ? "embed=1&" : "") . "tab=components&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
    }
}

// Fetch data for display
$grades = $db->query("SELECT * FROM cbc_grades ORDER BY grade_number")->fetchAll(PDO::FETCH_ASSOC);
$fee_structures = $db->query("
    SELECT fs.*, g.grade_name 
    FROM fee_structures fs
    LEFT JOIN cbc_grades g ON fs.grade_id = g.id
    ORDER BY fs.grade_id, fs.student_type, fs.academic_year DESC, fs.term DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Get students with balances
$students_with_balances = $db->query("
    SELECT s.id, s.admission_number, s.first_name, s.last_name, s.student_type,
           c.class_name, c.grade_level, c.stream_name,
           fs.total_amount as expected_fee,
           COALESCE(SUM(fp.amount_paid), 0) as total_paid,
           COALESCE(SUM(fd.discount_value), 0) as total_discount,
           (COALESCE(fs.total_amount, 0) - COALESCE(SUM(fp.amount_paid), 0) - COALESCE(SUM(fd.discount_value), 0)) as balance,
           p.phone as parent_phone
    FROM students s
    LEFT JOIN classes c ON s.class_id = c.id
    LEFT JOIN fee_structures fs ON c.grade_level = (SELECT grade_name FROM cbc_grades WHERE id = fs.grade_id) 
                                 AND s.student_type = fs.student_type
                                 AND fs.academic_year = '$current_year'
                                 AND fs.term = $current_term
    LEFT JOIN fee_payments fp ON s.id = fp.student_id 
                               AND fp.academic_year = '$current_year'
                               AND fp.term = $current_term
    LEFT JOIN fee_discounts fd ON s.id = fd.student_id 
                                AND fd.academic_year = '$current_year'
                                AND fd.term = $current_term
                                AND fd.is_active = 1
    LEFT JOIN student_parents sp ON s.id = sp.student_id AND sp.is_primary = 1
    LEFT JOIN parents p ON sp.parent_id = p.id
    WHERE s.status = 'active'
    GROUP BY s.id, s.admission_number, s.first_name, s.last_name, s.student_type, 
             c.class_name, c.grade_level, c.stream_name, fs.total_amount, p.phone
    ORDER BY c.grade_level, s.first_name
")->fetchAll(PDO::FETCH_ASSOC);

// ── Outstanding fines (library loans + central fines) are folded into each
// student's fee balance so an unpaid fine shows up as money owed. ──────────
$fine_by_adm = [];
$fine_by_student = [];
try {
    $lib_fine_rate = (float)(library_get_settings($db)['fine_per_day'] ?? 0);
} catch (Throwable $e) {
    $lib_fine_rate = 0.0;
}

// Library loan fines that are still unpaid: accruing while the book is out,
// fixed once the book is returned or reported lost.
try {
    $lib_fine_rows = $db->query("SELECT borrower_ref, status, due_date, fine_amount, book_consumable
                                 FROM library_loans
                                 WHERE fine_status = 'unpaid'")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($lib_fine_rows as $lf) {
        if (!empty($lf['book_consumable'])) {
            continue;
        }
        $amt = in_array($lf['status'], ['returned', 'lost', 'consumed'], true)
            ? (float)$lf['fine_amount']
            : library_fine_for((string)$lf['due_date'], $lib_fine_rate);
        if ($amt <= 0) {
            continue;
        }
        $ref = strtolower(trim((string)$lf['borrower_ref']));
        if ($ref !== '') {
            $fine_by_adm[$ref] = ($fine_by_adm[$ref] ?? 0) + $amt;
        }
    }
} catch (Throwable $e) {
    // Library tables not ready.
}

// Central fines (disciplinary, property damage, other).
try {
    $central_fine_rows = $db->query("SELECT student_id, person_ref, amount FROM fines WHERE status = 'unpaid'")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($central_fine_rows as $cf) {
        $amt = (float)$cf['amount'];
        if ($amt <= 0) {
            continue;
        }
        $sid = (int)$cf['student_id'];
        if ($sid > 0) {
            $fine_by_student[$sid] = ($fine_by_student[$sid] ?? 0) + $amt;
        } else {
            $ref = strtolower(trim((string)$cf['person_ref']));
            if ($ref !== '') {
                $fine_by_adm[$ref] = ($fine_by_adm[$ref] ?? 0) + $amt;
            }
        }
    }
} catch (Throwable $e) {
    // Fines table not ready.
}

foreach ($students_with_balances as &$swb) {
    $fine_due = 0.0;
    $sid = (int)$swb['id'];
    $adm = strtolower(trim((string)($swb['admission_number'] ?? '')));
    if (isset($fine_by_student[$sid])) {
        $fine_due += $fine_by_student[$sid];
    }
    if ($adm !== '' && isset($fine_by_adm[$adm])) {
        $fine_due += $fine_by_adm[$adm];
    }
    $swb['fine_due'] = round($fine_due, 2);
    $swb['balance'] = round((float)$swb['balance'] + $fine_due, 2);
}
unset($swb);

// Filter option lists for the Student Fee Balances tab
$bal_grades = $db->query("SELECT DISTINCT grade_level FROM classes WHERE grade_level IS NOT NULL AND grade_level <> '' ORDER BY grade_level")->fetchAll(PDO::FETCH_COLUMN);
$bal_streams = $db->query("SELECT DISTINCT stream_name FROM classes WHERE stream_name IS NOT NULL AND stream_name <> '' ORDER BY stream_name")->fetchAll(PDO::FETCH_COLUMN);

// Calculate statistics
$total_expected = array_sum(array_column($students_with_balances, 'expected_fee'));
$total_collected = array_sum(array_column($students_with_balances, 'total_paid'));
$total_outstanding = array_sum(array_column($students_with_balances, 'balance'));
$collection_rate = $total_expected > 0 ? ($total_collected / $total_expected) * 100 : 0;

// SMS balance (admin-configured) and recipients with outstanding balances
$sms_balance = 0;
try {
    $sms_balance = (int)$db->query("SELECT school_sms_balance FROM school_settings WHERE id = 1")->fetchColumn();
} catch (Exception $e) {
}

$balance_recipients = [];
try {
    $balance_recipients = $db->query("
        SELECT s.id AS student_id, s.admission_number, s.first_name, s.last_name,
               c.grade_level, p.id AS parent_id, p.phone,
               (COALESCE(fs.total_amount, 0) - COALESCE(SUM(fp.amount_paid), 0) - COALESCE(SUM(fd.discount_value), 0)) AS balance
        FROM students s
        JOIN classes c ON c.id = s.class_id
        JOIN student_parents sp ON sp.student_id = s.id
        JOIN parents p ON p.id = sp.parent_id
        LEFT JOIN fee_structures fs ON c.grade_level = (SELECT grade_name FROM cbc_grades WHERE id = fs.grade_id)
                                     AND s.student_type = fs.student_type
                                     AND fs.academic_year = '$current_year'
                                     AND fs.term = $current_term
        LEFT JOIN fee_payments fp ON s.id = fp.student_id
                                   AND fp.academic_year = '$current_year'
                                   AND fp.term = $current_term
        LEFT JOIN fee_discounts fd ON s.id = fd.student_id
                                    AND fd.academic_year = '$current_year'
                                    AND fd.term = $current_term
                                    AND fd.is_active = 1
        WHERE s.status = 'active'
        AND p.phone IS NOT NULL
        AND p.phone != ''
        GROUP BY s.id, s.admission_number, s.first_name, s.last_name, c.grade_level, p.id, p.phone, fs.total_amount
        HAVING (COALESCE(fs.total_amount, 0) - COALESCE(SUM(fp.amount_paid), 0) - COALESCE(SUM(fd.discount_value), 0)) > 0
        ORDER BY c.grade_level, s.first_name, s.last_name
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
}

$balance_all_count = count(array_unique(array_column($balance_recipients, 'parent_id')));
$balance_grade_counts = [];
$balance_student_options = [];
foreach ($balance_recipients as $br) {
    $g = $br['grade_level'] ?: 'Unassigned';
    if (!isset($balance_grade_counts[$g])) {
        $balance_grade_counts[$g] = ['students' => [], 'parents' => []];
    }
    $balance_grade_counts[$g]['students'][$br['student_id']] = true;
    $balance_grade_counts[$g]['parents'][$br['parent_id']] = true;

    $sid = (int)$br['student_id'];
    if (!isset($balance_student_options[$sid])) {
        $balance_student_options[$sid] = [
            'name' => trim($br['first_name'] . ' ' . $br['last_name']),
            'adm' => $br['admission_number'],
            'grade' => $g,
            'balance' => (float)$br['balance'],
            'parents' => [],
        ];
    }
    $balance_student_options[$sid]['parents'][$br['parent_id']] = true;
}
ksort($balance_grade_counts);

// Get expenses data
$expenses = [];
try {
    $expenses = $db->query("
        SELECT * FROM school_expenses
        WHERE academic_year = '$current_year'
        ORDER BY expense_date DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
    
    // Calculate expenses by category
    $expense_categories = [
        'Salaries' => 0,
        'Utilities' => 0,
        'Supplies' => 0,
        'Maintenance' => 0,
        'Transport' => 0,
        'Food' => 0,
        'Equipment' => 0,
        'Other' => 0
    ];
    
    foreach ($expenses as $expense) {
        $category = $expense['category'];
        if (isset($expense_categories[$category])) {
            $expense_categories[$category] += $expense['amount'];
        } else {
            $expense_categories['Other'] += $expense['amount'];
        }
    }
} catch (Exception $e) {
    // Table doesn't exist yet
    $expense_categories = [
        'Salaries' => 0,
        'Utilities' => 0,
        'Supplies' => 0,
        'Maintenance' => 0,
        'Transport' => 0,
        'Food' => 0,
        'Equipment' => 0,
        'Other' => 0
    ];
}

// Get income data
$income_records = [];
$income_sources = [
    'School Fees' => 0,
    'Donations' => 0,
    'Grants' => 0,
    'Fundraising' => 0,
    'Rental' => 0,
    'Library Fines' => 0,
    'Fines' => 0,
    'Other' => 0
];

try {
    $income_records = $db->query("
        SELECT * FROM school_income
        WHERE academic_year = '$current_year'
        ORDER BY income_date DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
    
    // Calculate income by source
    foreach ($income_records as $income) {
        $source = $income['source'];
        if (isset($income_sources[$source])) {
            $income_sources[$source] += $income['amount'];
        } else {
            $income_sources['Other'] += $income['amount'];
        }
    }
} catch (Exception $e) {
    // Table doesn't exist yet
}

// Get fines data (central fines + library fines merged)
$fines_filter_type   = trim($_GET['fine_type'] ?? '');
$fines_filter_status = trim($_GET['fine_status'] ?? '');
$fines_q             = trim($_GET['fine_q'] ?? '');
$fines_list          = [];
$fines_unpaid_total  = 0.0;
$fines_paid_total    = 0.0;
$fines_waived_total  = 0.0;
try {
    $fines_list = fines_unified_list($db, $fines_filter_type, $fines_filter_status, $fines_q);
    foreach ($fines_list as $f) {
        if ($f['status'] === 'paid') {
            $fines_paid_total += (float)$f['amount'];
        } elseif ($f['status'] === 'waived') {
            $fines_waived_total += (float)$f['amount'];
        } else {
            $fines_unpaid_total += (float)$f['amount'];
        }
    }
} catch (Throwable $e) {
    // Fines not ready yet
}

// Active students (with their grade) for the fine picker.
$fine_students = [];
$fine_grades = [];
try {
    $fine_students = $db->query("
        SELECT s.id, s.admission_number, s.first_name, s.last_name,
               COALESCE(c.grade_level, 'Unassigned') AS grade_level,
               COALESCE(c.class_name, '') AS class_name
        FROM students s
        LEFT JOIN classes c ON c.id = s.class_id
        WHERE s.status = 'active'
        ORDER BY c.grade_level, s.first_name, s.last_name
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $fine_students = [];
}
foreach ($fine_students as $fs) {
    $fine_grades[$fs['grade_level']] = true;
}
$fine_grades = array_keys($fine_grades);

if ($finance_embed) {
    // Standalone document (no sidebar) so the workspace can be embedded in a dashboard frame.
    ?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finance Management - SMS</title>
    <script>(function(){try{var m=localStorage.getItem('sms_theme')||'system';var t=(m==='light'||m==='dark')?m:((window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches)?'dark':'light');document.documentElement.classList.add('theme-booting');document.documentElement.setAttribute('data-theme-mode',m);document.documentElement.setAttribute('data-theme',t);}catch(e){}})();</script>
    <link href="assets/css/icons.css?v=3" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/app.css?v=1">
    <link rel="stylesheet" href="assets/css/mono-theme.css?v=9">
    <script src="assets/js/theme.js?v=2" defer></script>
    <style>
        html,body.embed-finance{margin:0;padding:0;background:var(--mono-bg,#f4f4f4);}
        /* Embedded in a dashboard frame: the dashboard supplies the section tabs,
           so hide the in-page rail + page title to avoid duplicate navigation. */
        body.embed-finance .finance-container > .page-header{display:none;}
        body.embed-finance .tabs{display:none;}
    </style>
</head>
<body class="embed-finance">
<?php
} else {
    $page_title = "Finance Management";
    include 'includes/header.php';
}
?>

<?php
// When a sidebar already drives the finance navigation (super admin, finance
// portal, embed frame) the in-page section rail is not rendered, so there is
// exactly one menu.
$fin_role = $_SESSION['role'] ?? '';
$fin_is_rail_hidden = !$finance_embed && (
    $fin_role === 'super_admin'
    || ($fin_role === 'custom' && ($_SESSION['portal'] ?? '') === 'finance')
);
?>

<!-- Chart.js Library -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>


<style>
.finance-container {
    padding: 24px;
    width: 100%;
    max-width: 100%;
    margin: 0;
}

.page-header {
    display: flex;
    align-items: center;
    gap: 16px;
    margin-bottom: 24px;
}

.page-header .mi {
    font-size: 36px;
    color: #1976d2;
}

.page-header h1 {
    font-size: 28px;
    font-weight: 500;
    margin: 0;
    color: #202124;
}

.page-header p {
    color: #5f6368;
    font-size: 14px;
    margin: 4px 0 0 0;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 24px;
    margin-bottom: 32px;
}

.stat-card {
    background: white;
    padding: 24px;
    border-radius: 12px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12), 0 1px 2px rgba(0,0,0,0.24);
    transition: all 0.3s cubic-bezier(.25,.8,.25,1);
    border-left: 4px solid #1976d2;
}

.stat-card:hover {
    box-shadow: 0 4px 8px rgba(0,0,0,0.16), 0 3px 6px rgba(0,0,0,0.23);
    transform: translateY(-2px);
}

.stat-card.expected {
    border-left-color: #1976d2;
}

.stat-card.collected {
    border-left-color: #2e7d32;
}

.stat-card.outstanding {
    border-left-color: #d32f2f;
}

.stat-card.rate {
    border-left-color: #f57c00;
}

.stat-label {
    color: #5f6368;
    font-size: 13px;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 8px;
}

.stat-value {
    font-size: 36px;
    font-weight: 600;
    margin: 8px 0;
    color: #202124;
}

.stat-card.expected .stat-value {
    color: #1976d2;
}

.stat-card.collected .stat-value {
    color: #2e7d32;
}

.stat-card.outstanding .stat-value {
    color: #d32f2f;
}

.stat-card.rate .stat-value {
    color: #f57c00;
}

.tabs-wrapper {
    display: flex;
    gap: 20px;
    align-items: flex-start;
    flex-direction: row;
    width: 100%;
    max-width: 100%;
}

.main-content {
    min-width: 0;
}

.tabs {
    display: flex;
    flex-direction: column;
    gap: 2px;
    background: var(--mono-surface, #fff);
    border: 1px solid var(--mono-border, #e5e7eb);
    border-radius: 12px;
    box-shadow: none;
    width: 232px;
    flex-shrink: 0;
    height: fit-content;
    padding: 8px;
    position: sticky;
    top: 12px;
}

.tab-group-label {
    font-size: 10px;
    font-weight: 600;
    letter-spacing: 0.8px;
    text-transform: uppercase;
    color: var(--mono-muted, #9ca3af);
    padding: 14px 10px 4px;
}

.tab-group-label:first-child {
    padding-top: 6px;
}

.tabs-content-wrapper {
    flex: 1 !important;
    min-width: 0;
    max-width: 100%;
}

.tab {
    padding: 9px 10px;
    background: none;
    border: none;
    border-radius: 7px;
    cursor: pointer;
    font-size: 13.5px;
    font-weight: 500;
    font-family: inherit;
    color: var(--mono-text-2, #4b5563);
    white-space: nowrap;
    transition: background 0.15s, color 0.15s;
    display: flex;
    align-items: center;
    gap: 9px;
    text-align: left;
}

.tab:hover {
    background: var(--mono-hover, #f3f4f6);
    color: var(--mono-text, #111827);
}

.tab.active {
    background: var(--mono-solid, #111827);
    color: var(--mono-on-solid, #fff);
}

.tab .mi {
    font-size: 18px;
    opacity: 0.9;
}

.tabs-content-wrapper {
    flex: 1;
    min-width: 0;
}

.tab-content {
    display: none;
}

.tab-content table.data-table {
    width: 100%;
    max-width: 100%;
}

.tab-content.active {
    display: block;
    animation: fadeIn 0.25s;
}

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
}

.btn {
    padding: 12px 24px;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.btn:hover {
    box-shadow: 0 4px 8px rgba(0,0,0,0.15);
    transform: translateY(-1px);
}

.btn-primary {
    background: #1976d2;
    color: white;
}

.btn-primary:hover {
    background: #1565c0;
}

.btn-success {
    background: #2e7d32;
    color: white;
}

.btn-success:hover {
    background: #1b5e20;
}

.btn-danger {
    background: #d32f2f;
    color: white;
}

.btn-danger:hover {
    background: #c62828;
}

.data-table {
    width: 100%;
    background: white;
    border-radius: 8px;
    overflow: hidden;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12), 0 1px 2px rgba(0,0,0,0.24);
}

.data-table th,
.data-table td {
    padding: 12px;
    text-align: left;
    border-bottom: 1px solid #f0f0f0;
}

.data-table th {
    background: #f8f9fa;
    font-weight: 600;
}

.badge {
    display: inline-block;
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 600;
}

.badge-paid {
    background: #e8f5e9;
    color: #2e7d32;
}

.badge-partial {
    background: #fff3e0;
    color: #f57c00;
}

.badge-unpaid {
    background: #ffebee;
    color: #c62828;
}

.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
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
    max-width: 800px;
    width: 90%;
    max-height: 90vh;
    overflow-y: auto;
}

.form-group {
    margin-bottom: 16px;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    font-weight: 500;
}

.form-control {
    width: 100%;
    padding: 10px;
    border: 1px solid #dadce0;
    border-radius: 4px;
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
}

/* Responsive Design */
@media (min-width: 993px) {
    .tabs-wrapper {
        display: flex !important;
        flex-direction: row !important;
    }
    
    .tabs {
        display: flex !important;
        flex-direction: column !important;
    }
    
    .tabs-content-wrapper {
        display: block !important;
    }
}

@media (max-width: 1200px) {
    .tabs {
        width: 214px;
        margin-right: 0;
    }

    .tab {
        padding: 8px 9px;
        font-size: 13px;
    }
    
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 992px) {
    .tabs-wrapper {
        flex-direction: column;
    }

    .tabs {
        width: 100%;
        flex-direction: row;
        flex-wrap: wrap;
        overflow-x: auto;
        height: auto;
        padding: 6px;
        position: static;
        border-radius: 10px;
        -webkit-overflow-scrolling: touch;
        scrollbar-width: thin;
    }

    .tab-group-label {
        display: none;
    }

    .tabs::-webkit-scrollbar {
        height: 4px;
    }
    
    .tabs::-webkit-scrollbar-thumb {
        background: #dadce0;
        border-radius: 2px;
    }
    
    .tab {
        border-radius: 6px;
        padding: 8px 12px;
        white-space: nowrap;
        font-size: 12.5px;
    }

    .tab .mi {
        font-size: 16px;
    }
    
    .tabs-content-wrapper {
        width: 100%;
    }
    
    .form-row {
        grid-template-columns: 1fr;
    }

    #balances-tab > div:first-child {
        flex-direction: column !important;
        align-items: stretch !important;
        gap: 10px;
    }

    #balances-tab > div:first-child > div {
        flex-wrap: wrap;
    }

    #balances-tab > div:first-child select {
        flex: 1;
        min-width: 0;
    }
    
    .stats-grid {
        grid-template-columns: 1fr;
    }
    
    /* Sub-tabs responsive */
    .expense-tab-btn,
    .income-tab-btn,
    .sms-tab-btn,
    .mpesa-tab-btn,
    .discount-tab-btn,
    .payment-tab-btn {
        font-size: 13px !important;
        padding: 10px 16px !important;
    }
}

@media (max-width: 768px) {
    .finance-container {
        padding: 16px;
    }
    
    .page-header {
        flex-direction: column;
        align-items: flex-start;
    }
    
    .page-header > div:last-child {
        width: 100%;
        margin-left: 0;
        flex-direction: column;
    }
    
    .page-header > div:last-child .btn {
        width: 100%;
        justify-content: center;
    }
    
    .page-header h1 {
        font-size: 22px;
    }
    
    .tabs {
        gap: 0;
        padding: 0;
        border-radius: 0;
        margin-left: -16px;
        margin-right: -16px;
        width: calc(100% + 32px);
    }
    
    .tab {
        padding: 10px 12px;
        font-size: 12px;
        flex-direction: column;
        gap: 4px;
        min-width: 84px;
        white-space: normal;
        text-align: center;
        justify-content: flex-start;
        line-height: 1.25;
    }
    
    .tab .mi {
        font-size: 18px;
    }
    
    .stat-card {
        padding: 16px;
    }
    
    .stat-value {
        font-size: 20px;
    }
    
    .data-table {
        font-size: 12px;
        display: block;
        overflow-x: auto;
        white-space: nowrap;
    }
    
    .data-table th,
    .data-table td {
        padding: 8px;
    }
    
    .btn {
        padding: 8px 16px;
        font-size: 12px;
    }
    
    .modal-content {
        padding: 16px;
        width: 95%;
    }
    
    /* Stack form grids on mobile */
    div[style*="grid-template-columns: repeat(2, 1fr)"],
    div[style*="grid-template-columns: repeat(3, 1fr)"],
    div[style*="grid-template-columns: repeat(4, 1fr)"] {
        display: flex !important;
        flex-direction: column !important;
    }

    /* Keep wide tables inside their card instead of the whole page */
    .tab-content table.data-table {
        display: block;
        width: 100%;
        overflow-x: auto;
        white-space: nowrap;
    }

    .page-header {
        flex-wrap: wrap;
        gap: 12px;
    }
    
    /* Sub-tabs scroll on mobile */
    div[style*="display: flex; gap: 0;"] {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }
    
    /* Chart containers */
    canvas {
        max-height: 250px !important;
    }
    
    .charts-row {
        grid-template-columns: 1fr !important;
    }
    
    .analysis-cards {
        grid-template-columns: 1fr !important;
    }
}

@media (max-width: 576px) {
    .page-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 8px;
    }
    
    .page-header .mi {
        font-size: 28px;
    }
    
    .page-header h1 {
        font-size: 20px;
    }
    
    .page-header > div:last-child {
        width: 100%;
    }
    
    .tabs {
        border-radius: 10px;
        margin-left: 0;
        margin-right: 0;
        width: 100%;
    }

    .tab {
        padding: 8px 10px;
        font-size: 11.5px;
    }
    
    .stat-card {
        padding: 12px;
    }
    
    .stat-label {
        font-size: 11px;
    }
    
    .stat-value {
        font-size: 18px;
    }
    
    /* Simplify action buttons on mobile */
    .data-table td > div {
        flex-direction: column !important;
        gap: 4px !important;
    }
    
    .data-table td button {
        width: 100%;
        justify-content: center;
    }
    
    /* Hide some table columns on very small screens */
    .data-table th:nth-child(4),
    .data-table td:nth-child(4) {
        display: none;
    }
    
    /* Make sub-tab buttons smaller */
    .expense-tab-btn,
    .income-tab-btn,
    .sms-tab-btn,
    .mpesa-tab-btn,
    .discount-tab-btn,
    .payment-tab-btn {
        font-size: 11px !important;
        padding: 8px 12px !important;
    }
    
    .expense-tab-btn .mi,
    .income-tab-btn .mi,
    .sms-tab-btn .mi,
    .mpesa-tab-btn .mi,
    .discount-tab-btn .mi,
    .payment-tab-btn .mi {
        font-size: 16px !important;
    }
    
    /* Chart containers on mobile */
    .charts-row > div {
        padding: 16px !important;
    }
    
    .charts-row h5 {
        font-size: 14px !important;
    }
}

/* Print styles */
@media print {
    .tabs,
    .btn,
    .no-print {
        display: none !important;
    }
    
    .tab-content {
        display: block !important;
    }
    
    .finance-container {
        padding: 0;
    }
}

/* Compact monochrome layout */
.stats-grid { grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)) !important; gap: 10px !important; margin-bottom: 14px !important; }
.stat-card {
    padding: 12px 14px !important;
    border: 1px solid var(--mono-border) !important;
    border-left-width: 1px !important;
    border-radius: 10px !important;
    background: var(--mono-surface) !important;
    box-shadow: none !important;
}
.stat-card:hover { box-shadow: none !important; transform: none !important; }
.stat-label { font-size: 9.5px !important; color: var(--mono-muted) !important; margin-bottom: 6px !important; }
.stat-value,
.stat-card.expected .stat-value,
.stat-card.collected .stat-value,
.stat-card.outstanding .stat-value,
.stat-card.rate .stat-value { font-size: 20px !important; font-weight: 600 !important; color: var(--mono-text) !important; margin: 0 !important; }

/* Compact section header */
.fin-section-head {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 14px 16px;
    margin-bottom: 14px;
    background: var(--mono-surface, #fff);
    border: 1px solid var(--mono-border, #e5e7eb);
    border-radius: 12px;
    flex-wrap: wrap;
}
.fin-section-head .fin-ico {
    width: 38px;
    height: 38px;
    border-radius: 9px;
    background: var(--mono-solid, #111827);
    color: var(--mono-on-solid, #fff);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.fin-section-head .fin-ico .mi { font-size: 20px; }
.fin-section-head h2 {
    margin: 0;
    font-size: 16px;
    font-weight: 600;
    color: var(--mono-text, #111827);
}
.fin-section-head p {
    margin: 2px 0 0;
    font-size: 12.5px;
    color: var(--mono-muted, #6b7280);
}

/* Small professional KPI cards */
.fin-kpi-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    gap: 10px;
    margin-bottom: 18px;
}
.fin-kpi {
    background: var(--mono-surface, #fff);
    border: 1px solid var(--mono-border, #e5e7eb);
    border-radius: 10px;
    padding: 12px 14px;
}
.fin-kpi-label {
    font-size: 10px;
    font-weight: 600;
    letter-spacing: 0.6px;
    text-transform: uppercase;
    color: var(--mono-muted, #6b7280);
    margin-bottom: 6px;
}
.fin-kpi-value {
    font-size: 19px;
    font-weight: 600;
    color: var(--mono-text, #111827);
    letter-spacing: -0.3px;
    line-height: 1.3;
}
.fin-kpi-sub {
    font-size: 11px;
    color: var(--mono-muted, #9ca3af);
    margin-top: 4px;
}

/* SMS balance chip */
.fin-sms-chip {
    margin-left: auto;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border: 1px solid var(--mono-border-strong, #d1d5db);
    border-radius: 999px;
    font-size: 12px;
    font-weight: 600;
    color: var(--mono-text-2, #374151);
    background: var(--mono-surface-2, #fafafa);
    white-space: nowrap;
}
.fin-sms-chip .mi { font-size: 16px; }

.fin-scope-opt {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    border: 1px solid var(--mono-border, #e5e7eb);
    border-radius: 8px;
    padding: 7px 11px;
    font-size: 12.5px;
    cursor: pointer;
    color: var(--mono-text-2, #374151);
    background: var(--mono-surface, #fff);
}
.fin-scope-opt:has(input:checked) {
    background: var(--mono-solid, #111827);
    border-color: var(--mono-solid, #111827);
    color: var(--mono-on-solid, #fff);
}
</style>

        <style>
        .report-link {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px;
            border: 1px solid var(--border-color, #e0e0e0);
            border-radius: 6px;
            text-decoration: none;
            color: var(--text-primary, #202124);
            transition: all 0.2s;
            width: 100%;
        }

        .report-link:hover:not(:disabled) {
            background: var(--bg-hover, #f8f9fa);
            border-color: var(--color-primary, #1976d2);
            transform: translateX(4px);
        }

        .report-link:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .report-link .mi:first-child {
            color: var(--text-muted, #5f6368);
            font-size: 24px;
        }

        .report-link .mi:last-child {
            margin-left: auto;
            color: var(--text-muted, #5f6368);
            font-size: 20px;
        }

        .report-name {
            font-weight: 600;
            font-size: 14px;
            margin-bottom: 2px;
            color: var(--text-primary, #202124);
        }

        .report-desc {
            font-size: 12px;
            color: var(--text-secondary, #5f6368);
        }

        .student-search-item {
            padding: 10px;
            border-bottom: 1px solid var(--border-light, #f0f0f0);
            cursor: pointer;
            transition: background 0.2s;
        }

        .student-search-item:hover {
            background: var(--bg-hover, #f8f9fa);
        }

        .student-search-item:last-child {
            border-bottom: none;
        }
        </style>

<div class="finance-container">
    <?php if (isset($_GET['success'])): ?>
    <div class="alert alert-success" style="margin-bottom: 20px;">
        <?php echo htmlspecialchars($_GET['success']); ?>
    </div>
    <?php endif; ?>
    
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>" style="margin-bottom: 20px;">
        <?php echo htmlspecialchars($message); ?>
    </div>
    <?php endif; ?>
    
    
    <!-- Page Header -->
    <div class="page-header">
        <span class="mi mi-account_balance"></span>
        <div>
            <h1>Finance Management</h1>
            <p>Comprehensive fee management system</p>
        </div>
        <div style="margin-left: auto; display: flex; gap: 12px;">
            <a href="carry_forward_balances" class="btn" style="background: #f57c00; color: white; display: inline-flex; align-items: center; gap: 8px; padding: 12px 20px; text-decoration: none;">
                <span class="mi mi-forward"></span>
                <span>Carry Forward Balances</span>
            </a>
            <a href="print_fee_balances" class="btn btn-success" style="display: inline-flex; align-items: center; gap: 8px; padding: 12px 20px; text-decoration: none;">
                <span class="mi mi-print"></span>
                <span>Print Fee Balances</span>
            </a>
        </div>
    </div>
    
    <!-- Statistics Dashboard -->
    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px;">
        <span style="font-size: 12px; text-transform: uppercase; letter-spacing: 0.6px; color: #6b7280; font-weight: 600;">Key Figures</span>
        <button type="button" id="financeKpiToggle" onclick="toggleFinanceKpis()" style="display: inline-flex; align-items: center; gap: 6px; background: #fff; border: 1px solid #e0e0e0; border-radius: 8px; padding: 7px 14px; font-size: 13px; color: #374151; cursor: pointer; font-family: inherit;">
            <span class="mi mi-visibility_off" id="financeKpiIcon" style="font-size: 18px;"></span>
            <span id="financeKpiLabel">Hide</span>
        </button>
    </div>
    <div class="stats-grid" id="financeKpiGrid">
        <div class="stat-card expected">
            <div class="stat-label">Total Expected</div>
            <div class="stat-value">KES <?php echo number_format($total_expected, 2); ?></div>
        </div>
        <div class="stat-card collected">
            <div class="stat-label">Total Collected</div>
            <div class="stat-value">KES <?php echo number_format($total_collected, 2); ?></div>
        </div>
        <div class="stat-card outstanding">
            <div class="stat-label">Outstanding Balance</div>
            <div class="stat-value">KES <?php echo number_format($total_outstanding, 2); ?></div>
        </div>
        <div class="stat-card rate">
            <div class="stat-label">Collection Rate</div>
            <div class="stat-value"><?php echo number_format($collection_rate, 1); ?>%</div>
        </div>
    </div>
    
    <!-- Tabs Wrapper -->
    <div class="tabs-wrapper">
    <!-- Tabs: only rendered when there is no sidebar driving finance navigation -->
    <?php if (!$fin_is_rail_hidden): ?>
    <nav class="tabs" aria-label="Finance sections">
        <button class="tab <?php echo $active_tab == 'overview' ? 'active' : ''; ?>" onclick="switchTab('overview')">
            <span class="mi mi-dashboard"></span>
            Overview
        </button>

        <div class="tab-group-label">Fees</div>
        <button class="tab <?php echo $active_tab == 'components' ? 'active' : ''; ?>" onclick="switchTab('components')">
            <span class="mi mi-attach_money"></span>
            Fee Structures
        </button>
        <button class="tab <?php echo $active_tab == 'balances' ? 'active' : ''; ?>" onclick="switchTab('balances')">
            <span class="mi mi-account_balance_wallet"></span>
            Student Balances
        </button>
        <button class="tab <?php echo $active_tab == 'discounts' ? 'active' : ''; ?>" onclick="switchTab('discounts')">
            <span class="mi mi-local_offer"></span>
            Discounts
        </button>

        <div class="tab-group-label">Payments</div>
        <button class="tab <?php echo $active_tab == 'payments' ? 'active' : ''; ?>" onclick="switchTab('payments')">
            <span class="mi mi-payment"></span>
            Record Payment
        </button>
        <button class="tab <?php echo $active_tab == 'mpesa' ? 'active' : ''; ?>" onclick="switchTab('mpesa')">
            <span class="mi mi-phone_android"></span>
            M-Pesa
        </button>
        <button class="tab <?php echo $active_tab == 'settings' ? 'active' : ''; ?>" onclick="switchTab('settings')">
            <span class="mi mi-settings"></span>
            Payment Settings
        </button>
        <button class="tab <?php echo $active_tab == 'api_config' ? 'active' : ''; ?>" onclick="switchTab('api_config')">
            <span class="mi mi-api"></span>
            API Channels
        </button>

        <div class="tab-group-label">Accounts</div>
        <button class="tab <?php echo $active_tab == 'expenses' ? 'active' : ''; ?>" onclick="switchTab('expenses')">
            <span class="mi mi-money_off"></span>
            Expenses
        </button>
        <button class="tab <?php echo $active_tab == 'income' ? 'active' : ''; ?>" onclick="switchTab('income')">
            <span class="mi mi-trending_up"></span>
            Income
        </button>
        <button class="tab <?php echo $active_tab == 'fines' ? 'active' : ''; ?>" onclick="switchTab('fines')">
            <span class="mi mi-payments"></span>
            Fines
        </button>
        <button class="tab <?php echo $active_tab == 'reports' ? 'active' : ''; ?>" onclick="switchTab('reports')">
            <span class="mi mi-assessment"></span>
            Reports
        </button>
        <button class="tab <?php echo $active_tab == 'analysis' ? 'active' : ''; ?>" onclick="switchTab('analysis')">
            <span class="mi mi-analytics"></span>
            Analysis
        </button>

        <div class="tab-group-label">Communication</div>
        <button class="tab <?php echo $active_tab == 'sms' ? 'active' : ''; ?>" onclick="switchTab('sms')">
            <span class="mi mi-sms"></span>
            SMS Alerts
        </button>
    </nav>
    <?php endif; ?>

    <div class="tabs-content-wrapper">
    <!-- Overview Tab -->
    <div id="overview-tab" class="tab-content <?php echo $active_tab == 'overview' ? 'active' : ''; ?>">
        <h3>Fee Collection Overview</h3>
        <p>Summary of fee collection by grade and student type</p>

        <?php
        $has_current_structure = false;
        $current_grade_names = [];
        foreach ($fee_structures as $fs_row) {
            if ((string)$fs_row['academic_year'] === (string)$current_year
                && (int)$fs_row['term'] === (int)$current_term
                && (int)($fs_row['is_active'] ?? 1) === 1) {
                $has_current_structure = true;
                if (!empty($fs_row['grade_name'])) {
                    $current_grade_names[$fs_row['grade_name']] = true;
                }
            }
        }
        if ($total_expected <= 0):
        ?>
        <div style="display: flex; gap: 10px; align-items: flex-start; padding: 12px 14px; margin: 14px 0; background: #fff8e1; border: 1px solid #ffe082; border-radius: 8px; font-size: 13px; color: #6d4c00;">
            <span class="mi mi-info" style="font-size: 20px;"></span>
            <span>
                <?php if (!$has_current_structure): ?>
                    No active fee structure is set for <strong><?php echo htmlspecialchars($current_year); ?> &middot; Term <?php echo (int)$current_term; ?></strong>, so expected and collected amounts show 0. Create one under <strong>Fee Components</strong>, or set the correct year/term there to match the current period.
                <?php else: ?>
                    A fee structure exists for <strong><?php echo htmlspecialchars($current_year); ?> &middot; Term <?php echo (int)$current_term; ?></strong>
                    (<?php echo htmlspecialchars(implode(', ', array_keys($current_grade_names))); ?>), but no active students are enrolled in those grades with a matching student type, so the amounts above show 0.
                <?php endif; ?>
            </span>
        </div>
        <?php endif; ?>
        
        <table class="data-table">
            <thead>
                <tr>
                    <th>Grade</th>
                    <th>Student Type</th>
                    <th>Total Students</th>
                    <th>Expected Amount</th>
                    <th>Collected</th>
                    <th>Outstanding</th>
                    <th>Collection %</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $overview_query = $db->query("
                    SELECT 
                        c.grade_level,
                        s.student_type,
                        COUNT(DISTINCT s.id) as student_count,
                        SUM(COALESCE(fs.total_amount, 0)) as expected,
                        COALESCE(SUM(fp.amount_paid), 0) as collected,
                        (SUM(COALESCE(fs.total_amount, 0)) - COALESCE(SUM(fp.amount_paid), 0)) as outstanding
                    FROM students s
                    LEFT JOIN classes c ON s.class_id = c.id
                    LEFT JOIN fee_structures fs ON c.grade_level = (SELECT grade_name FROM cbc_grades WHERE id = fs.grade_id)
                                                 AND s.student_type = fs.student_type
                                                 AND fs.academic_year = '$current_year'
                                                 AND fs.term = $current_term
                    LEFT JOIN fee_payments fp ON s.id = fp.student_id
                                               AND fp.academic_year = '$current_year'
                                               AND fp.term = $current_term
                    WHERE s.status = 'active'
                    GROUP BY c.grade_level, s.student_type
                    ORDER BY c.grade_level, s.student_type
                ");
                
                foreach ($overview_query as $row):
                    $collection_pct = $row['expected'] > 0 ? ($row['collected'] / $row['expected']) * 100 : 0;
                ?>
                <tr>
                    <td><?php echo htmlspecialchars((string)($row['grade_level'] ?? '')); ?></td>
                    <td><?php echo htmlspecialchars((string)($row['student_type'] ?? '')); ?></td>
                    <td><?php echo $row['student_count']; ?></td>
                    <td>KES <?php echo number_format($row['expected'], 2); ?></td>
                    <td>KES <?php echo number_format($row['collected'], 2); ?></td>
                    <td>KES <?php echo number_format($row['outstanding'], 2); ?></td>
                    <td>
                        <span class="badge <?php echo $collection_pct >= 80 ? 'badge-paid' : ($collection_pct >= 50 ? 'badge-partial' : 'badge-unpaid'); ?>">
                            <?php echo number_format($collection_pct, 1); ?>%
                        </span>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    
    <!-- Fee Components Tab -->
    <div id="components-tab" class="tab-content <?php echo $active_tab == 'components' ? 'active' : ''; ?>">
        <div class="fin-section-head">
            <div class="fin-ico"><span class="mi mi-attach_money"></span></div>
            <div>
                <h2>Fee Structures</h2>
                <p>Amounts charged per grade, student type, year and term.</p>
            </div>
            <a href="manage_fee_components" class="btn" style="margin-left: auto; background: var(--mono-solid, #111827); color: var(--mono-on-solid, #fff); display: inline-flex; align-items: center; gap: 8px;">
                <span class="mi mi-settings"></span>
                Component Types
            </a>
        </div>

        <!-- Fee Components Form -->
        <div style="background: white; border-radius: 8px; padding: 24px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); margin-bottom: 24px;">
            <h4 style="margin: 0 0 20px 0; display: flex; align-items: center; gap: 8px;">
                <span class="mi mi-attach_money" style="color: #1976d2;"></span>
                Fee Components
            </h4>
            
            <form method="POST" action="">
                <input type="hidden" name="action" value="save_fee_structure">
                
                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px; margin-bottom: 20px;">
                    <div class="form-group">
                        <label>Grade Level *</label>
                        <select name="grade_level" class="form-control" required>
                            <option value="">Select Grade</option>
                            <?php
                            $grades_query = "SELECT grade_name FROM cbc_grades ORDER BY grade_number";
                            $grades_result = $db->query($grades_query);
                            while ($grade = $grades_result->fetch(PDO::FETCH_ASSOC)) {
                                echo '<option value="' . htmlspecialchars($grade['grade_name']) . '">' . htmlspecialchars($grade['grade_name']) . '</option>';
                            }
                            ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>Student Type *</label>
                        <select name="is_boarding" class="form-control" required>
                            <option value="0">Day Scholar</option>
                            <option value="1">Boarding</option>
                        </select>
                    </div>
                </div>

                <div style="background: #f8f9fa; padding: 20px; border-radius: 8px; margin-bottom: 20px;">
                    <h5 style="margin: 0 0 16px 0; color: #202124;">Fee Breakdown</h5>
                    
                    <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px;">
                        <?php
                        // Try to get dynamic fee components from database
                        try {
                            $components_query = "SELECT * FROM fee_component_types WHERE is_active = 1 ORDER BY display_order, component_name";
                            $components_result = $db->query($components_query);
                            $fee_components = $components_result->fetchAll(PDO::FETCH_ASSOC);
                            
                            if (!empty($fee_components)) {
                                // Dynamic components from database
                                foreach ($fee_components as $component) {
                                    $is_required = $component['is_required'] ? 'required' : '';
                                    $required_label = $component['is_required'] ? ' *' : '';
                                    echo '<div class="form-group">';
                                    echo '<label>' . htmlspecialchars($component['component_name']) . ' (KES)' . $required_label . '</label>';
                                    echo '<input type="number" name="' . htmlspecialchars($component['component_key']) . '" class="form-control" step="0.01" min="0" value="0" ' . $is_required . '>';
                                    echo '</div>';
                                }
                            } else {
                                // Fallback to default components if table is empty
                                throw new Exception("No components found");
                            }
                        } catch (Exception $e) {
                            // Fallback to hardcoded default components if table doesn't exist
                            ?>
                            <div class="form-group">
                                <label>Tuition Fee (KES) *</label>
                                <input type="number" name="tuition_fee" class="form-control" step="0.01" min="0" value="0" required>
                            </div>
                            
                            <div class="form-group">
                                <label>Boarding Fee (KES)</label>
                                <input type="number" name="boarding_fee" class="form-control" step="0.01" min="0" value="0">
                            </div>
                            
                            <div class="form-group">
                                <label>Transport Fee (KES)</label>
                                <input type="number" name="transport_fee" class="form-control" step="0.01" min="0" value="0">
                            </div>
                            
                            <div class="form-group">
                                <label>Lunch Fee (KES)</label>
                                <input type="number" name="lunch_fee" class="form-control" step="0.01" min="0" value="0">
                            </div>
                            
                            <div class="form-group">
                                <label>Activity Fee (KES)</label>
                                <input type="number" name="activity_fee" class="form-control" step="0.01" min="0" value="0">
                            </div>
                            
                            <div class="form-group">
                                <label>Exam Fee (KES)</label>
                                <input type="number" name="exam_fee" class="form-control" step="0.01" min="0" value="0">
                            </div>
                            
                            <div class="form-group">
                                <label>Library Fee (KES)</label>
                                <input type="number" name="library_fee" class="form-control" step="0.01" min="0" value="0">
                            </div>
                            
                            <div class="form-group">
                                <label>Other Fees (KES)</label>
                                <input type="number" name="other_fees" class="form-control" step="0.01" min="0" value="0">
                            </div>
                            <?php
                        }
                        ?>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px; margin-bottom: 20px;">
                    <div class="form-group">
                        <label>Academic Year *</label>
                        <select name="academic_year" class="form-control" required>
                            <?php
                            $years_query = "SELECT year_name FROM academic_years ORDER BY year_name DESC";
                            $years_result = $db->query($years_query);
                            while ($year = $years_result->fetch(PDO::FETCH_ASSOC)) {
                                $selected = ($year['year_name'] == $current_year) ? 'selected' : '';
                                echo '<option value="' . htmlspecialchars($year['year_name']) . '" ' . $selected . '>' . htmlspecialchars($year['year_name']) . '</option>';
                            }
                            ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>Term *</label>
                        <select name="term" class="form-control" required>
                            <option value="1" <?php echo $current_term == 1 ? 'selected' : ''; ?>>Term 1</option>
                            <option value="2" <?php echo $current_term == 2 ? 'selected' : ''; ?>>Term 2</option>
                            <option value="3" <?php echo $current_term == 3 ? 'selected' : ''; ?>>Term 3</option>
                        </select>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-primary">
                    <span class="mi mi-save"></span>
                    Save Fee Structure
                </button>
            </form>
        </div>

        <!-- Existing Fee Structures -->
        <div style="background: white; border-radius: 8px; padding: 24px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h4 style="margin: 0;">Existing Fee Structures</h4>
                <span style="color: #5f6368; font-size: 14px;">
                    <?php echo count($fee_structures); ?> structure(s) configured
                </span>
            </div>
            
            <?php if (empty($fee_structures)): ?>
                <div style="text-align: center; padding: 60px 20px; background: #f8f9fa; border-radius: 8px;">
                    <span class="mi mi-attach_money" style="font-size: 64px; color: #dadce0;"></span>
                    <p style="margin: 16px 0 0 0; color: #5f6368; font-size: 16px;">No fee structures created yet</p>
                    <p style="margin: 8px 0 0 0; color: #80868b; font-size: 14px;">Use the form above to create your first fee structure</p>
                </div>
            <?php else: ?>
                <div style="overflow-x: auto;">
                    <table class="data-table" style="min-width: 1200px;">
                        <thead>
                            <tr>
                                <th style="min-width: 100px;">Grade</th>
                                <th style="min-width: 120px;">Student Type</th>
                                <th style="min-width: 80px;">Year</th>
                                <th style="min-width: 60px;">Term</th>
                                <th style="min-width: 100px;">Tuition</th>
                                <th style="min-width: 100px;">Boarding</th>
                                <th style="min-width: 100px;">Transport</th>
                                <th style="min-width: 90px;">Lunch</th>
                                <th style="min-width: 90px;">Activity</th>
                                <th style="min-width: 80px;">Exam</th>
                                <th style="min-width: 90px;">Library</th>
                                <th style="min-width: 90px;">Other</th>
                                <th style="min-width: 120px; background: #e3f2fd;">Total Amount</th>
                                <th style="min-width: 150px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($fee_structures as $structure): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($structure['grade_name'] ?? 'N/A'); ?></strong></td>
                                <td>
                                    <span class="badge <?php echo $structure['student_type'] == 'Boarding' ? 'badge-paid' : 'badge-partial'; ?>">
                                        <?php echo htmlspecialchars($structure['student_type']); ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($structure['academic_year']); ?></td>
                                <td style="text-align: center;">Term <?php echo $structure['term']; ?></td>
                                <td style="text-align: right;"><?php echo number_format($structure['tuition_fee'], 0); ?></td>
                                <td style="text-align: right;"><?php echo number_format($structure['boarding_fee'], 0); ?></td>
                                <td style="text-align: right;"><?php echo number_format($structure['transport_fee'], 0); ?></td>
                                <td style="text-align: right;"><?php echo number_format($structure['lunch_fee'], 0); ?></td>
                                <td style="text-align: right;"><?php echo number_format($structure['activity_fee'], 0); ?></td>
                                <td style="text-align: right;"><?php echo number_format($structure['exam_fee'], 0); ?></td>
                                <td style="text-align: right;"><?php echo number_format($structure['library_fee'], 0); ?></td>
                                <td style="text-align: right;"><?php echo number_format($structure['other_fees'], 0); ?></td>
                                <td style="text-align: right; background: #e3f2fd;"><strong style="color: #1976d2;">KES <?php echo number_format($structure['total_amount'], 0); ?></strong></td>
                                <td>
                                    <div style="display: flex; gap: 8px; justify-content: center;">
                                        <button onclick="editFeeStructure(<?php echo $structure['id']; ?>)" 
                                                class="btn" 
                                                style="background: #f57c00; color: white; padding: 8px 12px; font-size: 12px; display: flex; align-items: center; gap: 4px;"
                                                title="Edit this fee structure">
                                            <span class="mi mi-edit" style="font-size: 16px;"></span>
                                            Edit
                                        </button>
                                        <button onclick="printFeeStructure(<?php echo $structure['id']; ?>)" 
                                                class="btn" 
                                                style="background: #2e7d32; color: white; padding: 8px 12px; font-size: 12px; display: flex; align-items: center; gap: 4px;"
                                                title="Print this fee structure">
                                            <span class="mi mi-print" style="font-size: 16px;"></span>
                                            Print
                                        </button>
                                        <button onclick="deleteFeeStructure(<?php echo $structure['id']; ?>)" 
                                                class="btn btn-danger" 
                                                style="padding: 8px 12px; font-size: 12px; display: flex; align-items: center; gap: 4px;"
                                                title="Delete this fee structure">
                                            <span class="mi mi-delete" style="font-size: 16px;"></span>
                                            Delete
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Student Balances Tab -->
    <div id="balances-tab" class="tab-content <?php echo $active_tab == 'balances' ? 'active' : ''; ?>">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="margin: 0;">Student Fee Balances</h3>
            <div style="display: flex; gap: 10px;">
                <select id="bulkGradeSelect" style="padding: 10px; border: 1px solid #dadce0; border-radius: 4px;">
                    <option value="">Select grade</option>
                    <?php
                    $grades_query = "SELECT DISTINCT grade_level FROM classes ORDER BY grade_level";
                    $grades_result = $db->query($grades_query);
                    while ($grade = $grades_result->fetch(PDO::FETCH_ASSOC)) {
                        echo '<option value="' . htmlspecialchars($grade['grade_level']) . '">' . htmlspecialchars($grade['grade_level']) . '</option>';
                    }
                    ?>
                </select>
                <button onclick="printBulkStatements()" class="btn" style="background: var(--mono-solid, #111827); color: var(--mono-on-solid, #fff);">
                    <span class="mi mi-print"></span>
                    Print Bulk Statements
                </button>
            </div>
        </div>
        
        <div style="margin-bottom: 20px; display: flex; flex-wrap: wrap; gap: 10px; align-items: center;">
            <input type="text" id="searchStudent" placeholder="Search by name or admission number..." 
                   style="padding: 10px; width: 300px; border: 1px solid #dadce0; border-radius: 4px;"
                   onkeyup="filterStudents()">
            <select id="filterGrade" onchange="filterStudents()" style="padding: 10px; border: 1px solid #dadce0; border-radius: 4px;">
                <option value="">All Grades</option>
                <?php foreach ($bal_grades as $g): ?>
                    <option value="<?php echo htmlspecialchars($g, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($g); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="filterStream" onchange="filterStudents()" style="padding: 10px; border: 1px solid #dadce0; border-radius: 4px;">
                <option value="">All Streams</option>
                <?php foreach ($bal_streams as $st): ?>
                    <option value="<?php echo htmlspecialchars($st, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($st); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="filterStatus" onchange="filterStudents()" style="padding: 10px; border: 1px solid #dadce0; border-radius: 4px;">
                <option value="">All Status</option>
                <option value="paid">Fully Paid</option>
                <option value="partial">Partial Payment</option>
                <option value="unpaid">Unpaid</option>
            </select>
            <button type="button" onclick="printBalancesList()" class="btn" style="background: var(--mono-solid, #111827); color: var(--mono-on-solid, #fff);">
                <span class="mi mi-print"></span>
                Print List with Balances
            </button>
        </div>
        
        <table class="data-table" id="balancesTable">
            <thead>
                <tr>
                    <th>Adm No</th>
                    <th>Student Name</th>
                    <th>Grade</th>
                    <th>Stream</th>
                    <th>Type</th>
                    <th>Expected Fee</th>
                    <th>Paid</th>
                    <th>Discount</th>
                    <th>Fines</th>
                    <th>Balance</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($students_with_balances as $student): 
                    $status = 'unpaid';
                    if ($student['balance'] <= 0) $status = 'paid';
                    elseif ($student['total_paid'] > 0) $status = 'partial';
                ?>
                <tr data-name="<?php echo htmlspecialchars(strtolower((string)($student['first_name'] ?? '') . ' ' . (string)($student['last_name'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>" 
                    data-adm="<?php echo htmlspecialchars(strtolower((string)($student['admission_number'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>"
                    data-grade="<?php echo htmlspecialchars((string)($student['grade_level'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                    data-stream="<?php echo htmlspecialchars((string)($student['stream_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                    data-status="<?php echo $status; ?>">
                    <td><?php echo htmlspecialchars((string)($student['admission_number'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars((string)($student['first_name'] ?? '') . ' ' . (string)($student['last_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars((string)($student['grade_level'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars((string)($student['stream_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars((string)($student['student_type'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td>KES <?php echo number_format((float)($student['expected_fee'] ?? 0), 2); ?></td>
                    <td>KES <?php echo number_format((float)($student['total_paid'] ?? 0), 2); ?></td>
                    <td>KES <?php echo number_format((float)($student['total_discount'] ?? 0), 2); ?></td>
                    <td>
                        <?php if ((float)($student['fine_due'] ?? 0) > 0): ?>
                            <strong style="color: #b45309;">KES <?php echo number_format((float)$student['fine_due'], 2); ?></strong>
                        <?php else: ?>
                            <span style="color: #9e9e9e;">&mdash;</span>
                        <?php endif; ?>
                    </td>
                    <td><strong>KES <?php echo number_format((float)($student['balance'] ?? 0), 2); ?></strong></td>
                    <td>
                        <span class="badge badge-<?php echo $status; ?>">
                            <?php echo ucfirst($status); ?>
                        </span>
                    </td>
                    <td>
                        <div style="display: flex; gap: 8px;">
                            <button onclick="printFeeStatement(<?php echo $student['id']; ?>)" 
                                    class="btn" style="background: #7b1fa2; color: white; padding: 6px 12px; font-size: 12px;"
                                    title="Print fee statement">
                                <span class="mi mi-print" style="font-size: 16px;"></span>
                            </button>
                            <button onclick="openPaymentModal(<?php echo $student['id']; ?>, '<?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?>', <?php echo $student['balance']; ?>)" 
                                    class="btn btn-success" style="padding: 6px 12px; font-size: 12px;">
                                <span class="mi mi-payment" style="font-size: 16px;"></span>
                                Pay
                            </button>
                            <?php if (!empty($student['parent_phone'])): ?>
                            <button onclick="openIndividualSMSModal(<?php echo $student['id']; ?>, '<?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?>', '<?php echo htmlspecialchars($student['admission_number']); ?>', '<?php echo htmlspecialchars($student['parent_phone']); ?>', <?php echo $student['balance']; ?>)" 
                                    class="btn" style="background: #1976d2; color: white; padding: 6px 12px; font-size: 12px;"
                                    title="Send SMS to parent">
                                <span class="mi mi-sms" style="font-size: 16px;"></span>
                            </button>
                            <?php endif; ?>
                            <?php if ((float)($student['fine_due'] ?? 0) > 0): ?>
                            <form method="POST" action="" style="display: inline;" onsubmit="return confirm('Waive all outstanding fines for this student? No money will be recorded.');">
                                <input type="hidden" name="action" value="waive_student_fines">
                                <input type="hidden" name="student_id" value="<?php echo (int)$student['id']; ?>">
                                <button type="submit" class="btn" style="background: #eceff1; color: #37474f; padding: 6px 12px; font-size: 12px;" title="Waive / forgive this student's fines">
                                    <span class="mi mi-block" style="font-size: 16px;"></span> Waive
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    
    <!-- Record Payment Tab -->
    <div id="payments-tab" class="tab-content <?php echo $active_tab == 'payments' ? 'active' : ''; ?>">
        <!-- Header Section -->
        <div class="fin-section-head">
            <div class="fin-ico"><span class="mi mi-payment"></span></div>
            <div>
                <h2>Record Payment</h2>
                <p>Record a fee payment and optionally notify the parent.</p>
            </div>
        </div>

        <!-- Payment Form Card -->
        <div style="background: white; padding: 32px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); margin-bottom: 24px; border: 1px solid #e0e0e0;">
            <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 24px; padding-bottom: 16px; border-bottom: 2px solid #f5f5f5;">
                <span class="mi mi-add_circle" style="color: #2e7d32; font-size: 28px;"></span>
                <h3 style="margin: 0; font-size: 20px; font-weight: 600; color: #202124;">New Payment Entry</h3>
            </div>
            
            <form method="POST" id="paymentForm">
                <input type="hidden" name="action" value="record_payment">
                <input type="hidden" name="send_sms" id="send_sms" value="0">
                
                <!-- Student Selection Row -->
                <div style="display: grid; grid-template-columns: 1.5fr 1fr; gap: 20px; margin-bottom: 20px;">
                    <div class="form-group">
                        <label style="font-weight: 600; color: #202124; margin-bottom: 8px; display: block;">
                            <span class="mi mi-person" style="font-size: 16px; vertical-align: middle; color: #1976d2;"></span>
                            Student *
                        </label>
                        <select name="student_id" id="student_select" class="form-control" required onchange="loadStudentBalance(this.value)" style="padding: 12px; font-size: 14px; border: 2px solid #e0e0e0; border-radius: 8px;">
                            <option value="">Select Student</option>
                            <?php foreach ($students_with_balances as $student): ?>
                            <option value="<?php echo $student['id']; ?>" 
                                    data-balance="<?php echo $student['balance']; ?>"
                                    data-phone="<?php echo htmlspecialchars($student['parent_phone'] ?? ''); ?>"
                                    data-name="<?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?>">
                                <?php echo htmlspecialchars($student['admission_number'] . ' - ' . $student['first_name'] . ' ' . $student['last_name'] . ' (Balance: KES ' . number_format($student['balance'], 2) . ')'); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div id="balanceInfo" style="display: none; background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%); padding: 20px; border-radius: 12px; border: 2px solid #1976d2;">
                        <div style="font-size: 13px; color: #1565c0; margin-bottom: 6px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px;">Current Balance</div>
                        <div id="currentBalance" style="font-size: 28px; font-weight: bold; color: #0d47a1;">KES 0.00</div>
                    </div>
                </div>
                
                <!-- Payment Details Row -->
                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; margin-bottom: 20px;">
                    <div class="form-group">
                        <label style="font-weight: 600; color: #202124; margin-bottom: 8px; display: block;">
                            <span class="mi mi-attach_money" style="font-size: 16px; vertical-align: middle; color: #2e7d32;"></span>
                            Amount Paid (KES) *
                        </label>
                        <input type="number" name="amount_paid" class="form-control" step="0.01" min="0" required style="padding: 12px; font-size: 16px; border: 2px solid #e0e0e0; border-radius: 8px; font-weight: 600;">
                    </div>
                    
                    <div class="form-group">
                        <label style="font-weight: 600; color: #202124; margin-bottom: 8px; display: block;">
                            <span class="mi mi-event" style="font-size: 16px; vertical-align: middle; color: #f57c00;"></span>
                            Payment Date *
                        </label>
                        <input type="date" name="payment_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required style="padding: 12px; font-size: 14px; border: 2px solid #e0e0e0; border-radius: 8px;">
                    </div>
                </div>
                
                <!-- Method & Reference Row -->
                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; margin-bottom: 20px;">
                    <div class="form-group">
                        <label style="font-weight: 600; color: #202124; margin-bottom: 8px; display: block;">
                            <span class="mi mi-credit_card" style="font-size: 16px; vertical-align: middle; color: #7b1fa2;"></span>
                            Payment Method *
                        </label>
                        <select name="payment_method" class="form-control" required style="padding: 12px; font-size: 14px; border: 2px solid #e0e0e0; border-radius: 8px;">
                            <option value="Cash">💵 Cash</option>
                            <option value="M-Pesa">📱 M-Pesa</option>
                            <option value="Bank Transfer">🏦 Bank Transfer</option>
                            <option value="Cheque">📝 Cheque</option>
                            <option value="Bursary">🎓 Bursary</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label style="font-weight: 600; color: #202124; margin-bottom: 8px; display: block;">
                            <span class="mi mi-receipt_long" style="font-size: 16px; vertical-align: middle; color: #00897b;"></span>
                            Transaction Reference
                        </label>
                        <input type="text" name="transaction_ref" class="form-control" placeholder="e.g., M-Pesa Code, Cheque No" style="padding: 12px; font-size: 14px; border: 2px solid #e0e0e0; border-radius: 8px;">
                    </div>
                </div>
                
                <!-- Notes Row -->
                <div class="form-group" style="margin-bottom: 24px;">
                    <label style="font-weight: 600; color: #202124; margin-bottom: 8px; display: block;">
                        <span class="mi mi-notes" style="font-size: 16px; vertical-align: middle; color: #5f6368;"></span>
                        Notes
                    </label>
                    <textarea name="notes" class="form-control" rows="3" placeholder="Optional payment notes or remarks" style="padding: 12px; font-size: 14px; border: 2px solid #e0e0e0; border-radius: 8px; resize: vertical;"></textarea>
                </div>
                
                <!-- Action Buttons -->
                <div style="display: flex; gap: 16px; align-items: center; padding-top: 16px; border-top: 2px solid #f5f5f5;">
                    <button type="submit" class="btn btn-success" style="padding: 14px 28px; font-size: 15px; font-weight: 600; box-shadow: 0 4px 8px rgba(46, 125, 50, 0.3);">
                        <span class="mi mi-receipt"></span>
                        Record Payment & Print Receipt
                    </button>
                    <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%); padding: 14px 20px; border-radius: 8px; border: 2px solid #4caf50; transition: all 0.3s;">
                        <input type="checkbox" id="sms_checkbox" onchange="document.getElementById('send_sms').value = this.checked ? '1' : '0'" style="width: 18px; height: 18px; cursor: pointer;">
                        <span class="mi mi-sms" style="color: #2e7d32; font-size: 22px;"></span>
                        <span style="font-weight: 600; color: #1b5e20;">Send SMS to Parent</span>
                    </label>
                </div>
            </form>
        </div>

        <!-- Recorded Payments List -->
        <div style="background: white; border-radius: 12px; padding: 32px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); border: 1px solid #e0e0e0;">
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; padding-bottom: 16px; border-bottom: 2px solid #f5f5f5;">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <span class="mi mi-history" style="color: #1976d2; font-size: 28px;"></span>
                    <h3 style="margin: 0; font-size: 20px; font-weight: 600; color: #202124;">Recent Payments</h3>
                </div>
                <div style="background: #e3f2fd; padding: 8px 16px; border-radius: 20px; font-size: 13px; font-weight: 600; color: #1976d2;">
                    Last 50 Transactions
                </div>
            </div>
            
            <?php
            // Fetch recent payments
            $recent_payments = $db->query("
                SELECT fp.*, 
                       s.admission_number, s.first_name, s.last_name,
                       c.class_name,
                       p.phone as parent_phone
                FROM fee_payments fp
                JOIN students s ON fp.student_id = s.id
                LEFT JOIN classes c ON s.class_id = c.id
                LEFT JOIN student_parents sp ON s.id = sp.student_id AND sp.is_primary = 1
                LEFT JOIN parents p ON sp.parent_id = p.id
                ORDER BY fp.payment_date DESC, fp.id DESC
                LIMIT 50
            ")->fetchAll(PDO::FETCH_ASSOC);
            ?>
            
            <?php if (empty($recent_payments)): ?>
                <div style="text-align: center; padding: 60px 20px; color: #5f6368;">
                    <span class="mi mi-receipt_long" style="font-size: 80px; color: #dadce0; margin-bottom: 16px;"></span>
                    <p style="margin: 0; font-size: 16px; font-weight: 500;">No payments recorded yet</p>
                    <p style="margin: 8px 0 0 0; font-size: 14px; color: #9e9e9e;">Start by recording your first payment above</p>
                </div>
            <?php else: ?>
                <div style="overflow-x: auto;">
                    <table class="data-table" style="border-collapse: separate; border-spacing: 0;">
                        <thead>
                            <tr style="background: linear-gradient(135deg, #f5f5f5 0%, #eeeeee 100%);">
                                <th style="padding: 16px 12px; font-weight: 600; color: #202124; border-bottom: 2px solid #1976d2;">Receipt No</th>
                                <th style="padding: 16px 12px; font-weight: 600; color: #202124; border-bottom: 2px solid #1976d2;">Date</th>
                                <th style="padding: 16px 12px; font-weight: 600; color: #202124; border-bottom: 2px solid #1976d2;">Student</th>
                                <th style="padding: 16px 12px; font-weight: 600; color: #202124; border-bottom: 2px solid #1976d2;">Class</th>
                                <th style="padding: 16px 12px; font-weight: 600; color: #202124; border-bottom: 2px solid #1976d2;">Amount</th>
                                <th style="padding: 16px 12px; font-weight: 600; color: #202124; border-bottom: 2px solid #1976d2;">Method</th>
                                <th style="padding: 16px 12px; font-weight: 600; color: #202124; border-bottom: 2px solid #1976d2;">Reference</th>
                                <th style="padding: 16px 12px; font-weight: 600; color: #202124; border-bottom: 2px solid #1976d2; text-align: center;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_payments as $payment): ?>
                            <tr style="transition: all 0.2s; border-bottom: 1px solid #f5f5f5;" onmouseover="this.style.background='#f8f9fa'" onmouseout="this.style.background='white'">
                                <td style="padding: 16px 12px;">
                                    <div style="display: flex; align-items: center; gap: 8px;">
                                        <span class="mi mi-receipt" style="font-size: 18px; color: #1976d2;"></span>
                                        <strong style="color: #1976d2; font-size: 14px;">#<?php echo str_pad($payment['id'], 6, '0', STR_PAD_LEFT); ?></strong>
                                    </div>
                                </td>
                                <td style="padding: 16px 12px;">
                                    <div style="font-size: 14px; color: #202124;"><?php echo date('d/m/Y', strtotime($payment['payment_date'])); ?></div>
                                    <div style="font-size: 11px; color: #5f6368;"><?php echo date('h:i A', strtotime($payment['payment_date'])); ?></div>
                                </td>
                                <td style="padding: 16px 12px;">
                                    <div style="font-weight: 600; color: #202124; font-size: 14px;"><?php echo htmlspecialchars($payment['first_name'] . ' ' . $payment['last_name']); ?></div>
                                    <div style="font-size: 12px; color: #5f6368; display: flex; align-items: center; gap: 4px; margin-top: 2px;">
                                        <span class="mi mi-badge" style="font-size: 12px;"></span>
                                        <?php echo htmlspecialchars($payment['admission_number']); ?>
                                    </div>
                                </td>
                                <td style="padding: 16px 12px;">
                                    <span style="background: #e3f2fd; color: #1976d2; padding: 4px 12px; border-radius: 12px; font-size: 12px; font-weight: 600;">
                                        <?php echo htmlspecialchars($payment['class_name']); ?>
                                    </span>
                                </td>
                                <td style="padding: 16px 12px;">
                                    <div style="font-size: 16px; font-weight: 700; color: #2e7d32;">KES <?php echo number_format($payment['amount_paid'], 2); ?></div>
                                </td>
                                <td style="padding: 16px 12px;">
                                    <span class="badge" style="background: #f3e5f5; color: #7b1fa2; padding: 6px 12px; border-radius: 12px; font-size: 12px; font-weight: 600;">
                                        <?php echo htmlspecialchars($payment['payment_method']); ?>
                                    </span>
                                </td>
                                <td style="padding: 16px 12px;">
                                    <span style="font-size: 13px; color: #5f6368; font-family: monospace;">
                                        <?php echo htmlspecialchars($payment['transaction_ref'] ?? '-'); ?>
                                    </span>
                                </td>
                                <td style="padding: 16px 12px;">
                                    <div style="display: flex; gap: 8px; justify-content: center;">
                                        <button onclick="printReceipt(<?php echo $payment['id']; ?>)" 
                                                class="btn" 
                                                style="background: #1976d2; color: white; padding: 8px 12px; font-size: 11px; border-radius: 6px; box-shadow: 0 2px 4px rgba(25, 118, 210, 0.3); transition: all 0.2s;"
                                                title="Print Receipt"
                                                onmouseover="this.style.transform='translateY(-2px)'; this.style.boxShadow='0 4px 8px rgba(25, 118, 210, 0.4)'"
                                                onmouseout="this.style.transform=''; this.style.boxShadow='0 2px 4px rgba(25, 118, 210, 0.3)'">
                                            <span class="mi mi-print" style="font-size: 16px;"></span>
                                        </button>
                                        <button class="btn sms-payment-btn" 
                                                data-payment-id="<?php echo $payment['id']; ?>"
                                                data-phone="<?php echo htmlspecialchars($payment['parent_phone'] ?? ''); ?>"
                                                data-student-name="<?php echo htmlspecialchars($payment['first_name'] . ' ' . $payment['last_name']); ?>"
                                                data-amount="<?php echo $payment['amount_paid']; ?>"
                                                style="background: #2e7d32; color: white; padding: 8px 12px; font-size: 11px; border-radius: 6px; box-shadow: 0 2px 4px rgba(46, 125, 50, 0.3); transition: all 0.2s; border: none; cursor: pointer;"
                                                title="Send SMS"
                                                onmouseover="if(!this.disabled) { this.style.transform='translateY(-2px)'; this.style.boxShadow='0 4px 8px rgba(46, 125, 50, 0.4)'; }"
                                                onmouseout="this.style.transform=''; this.style.boxShadow='0 2px 4px rgba(46, 125, 50, 0.3)'"
                                                <?php echo empty($payment['parent_phone']) ? 'disabled style="opacity: 0.4; cursor: not-allowed;"' : ''; ?>>
                                            <span class="mi mi-sms" style="font-size: 16px;"></span>
                                        </button>
                                        <button onclick="editPayment(<?php echo $payment['id']; ?>)" 
                                                class="btn" 
                                                style="background: #f57c00; color: white; padding: 8px 12px; font-size: 11px; border-radius: 6px; box-shadow: 0 2px 4px rgba(245, 124, 0, 0.3); transition: all 0.2s;"
                                                title="Edit Payment"
                                                onmouseover="this.style.transform='translateY(-2px)'; this.style.boxShadow='0 4px 8px rgba(245, 124, 0, 0.4)'"
                                                onmouseout="this.style.transform=''; this.style.boxShadow='0 2px 4px rgba(245, 124, 0, 0.3)'">
                                            <span class="mi mi-edit" style="font-size: 16px;"></span>
                                        </button>
                                        <button onclick="deletePayment(<?php echo $payment['id']; ?>)" 
                                                class="btn btn-danger" 
                                                style="padding: 8px 12px; font-size: 11px; border-radius: 6px; box-shadow: 0 2px 4px rgba(211, 47, 47, 0.3); transition: all 0.2s;"
                                                title="Delete Payment"
                                                onmouseover="this.style.transform='translateY(-2px)'; this.style.boxShadow='0 4px 8px rgba(211, 47, 47, 0.4)'"
                                                onmouseout="this.style.transform=''; this.style.boxShadow='0 2px 4px rgba(211, 47, 47, 0.3)'">
                                            <span class="mi mi-delete" style="font-size: 16px;"></span>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Discounts Tab -->
    <div id="discounts-tab" class="tab-content <?php echo $active_tab == 'discounts' ? 'active' : ''; ?>">
        <div style="margin-bottom: 30px;">
            <h3 style="margin: 0 0 8px 0; font-size: 20px; font-weight: 500;">Fee Discounts</h3>
            <p style="margin: 0; color: #5f6368; font-size: 14px;">Manage fee discounts and exemptions for students</p>
        </div>
        
        <?php
        $discounts = $db->query("
            SELECT fd.*, 
                   s.admission_number, s.first_name, s.last_name,
                   u.username as approved_by_name
            FROM fee_discounts fd
            JOIN students s ON fd.student_id = s.id
            LEFT JOIN users u ON fd.approved_by = u.id
            WHERE fd.is_active = 1
            ORDER BY fd.created_at DESC
        ")->fetchAll(PDO::FETCH_ASSOC);
        ?>
        
        <!-- Sub-tabs for Discounts -->
        <div style="background: white; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); overflow: hidden;">
            <div style="border-bottom: 2px solid #e0e0e0; padding: 0 24px; display: flex; gap: 0; justify-content: space-between; align-items: center;">
                <div style="display: flex; gap: 0;">
                    <button class="discount-tab-btn active" data-tab="list" style="background: none; border: none; padding: 16px 24px; cursor: pointer; font-size: 14px; font-weight: 500; color: #1976d2; border-bottom: 3px solid #1976d2; transition: all 0.3s; display: flex; align-items: center; gap: 8px;">
                        <span class="mi mi-list" style="font-size: 20px;"></span>
                        Active Discounts
                    </button>
                    <button class="discount-tab-btn" data-tab="add" style="background: none; border: none; padding: 16px 24px; cursor: pointer; font-size: 14px; font-weight: 500; color: #5f6368; border-bottom: 3px solid transparent; transition: all 0.3s; display: flex; align-items: center; gap: 8px;">
                        <span class="mi mi-add_circle" style="font-size: 20px;"></span>
                        Add Discount
                    </button>
                </div>
            </div>
            
            <!-- Active Discounts List Tab -->
            <div id="list-discount" class="discount-tab-content" style="display: block; padding: 32px 24px;">
                <div style="margin-bottom: 24px;">
                    <h4 style="margin: 0 0 8px 0; font-size: 16px; font-weight: 500; color: #1976d2; display: flex; align-items: center; gap: 8px;">
                        <span class="mi mi-list"></span>
                        Active Fee Discounts
                        <span style="background: #1976d2; color: white; padding: 2px 8px; border-radius: 12px; font-size: 12px; margin-left: auto;"><?php echo count($discounts); ?> discounts</span>
                    </h4>
                    <p style="margin: 0; color: #5f6368; font-size: 13px;">View and manage all active fee discounts</p>
                </div>
                
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Adm No</th>
                            <th>Discount Type</th>
                            <th>Value</th>
                            <th>Reason</th>
                            <th>Academic Year</th>
                            <th>Term</th>
                            <th>Approved By</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($discounts)): ?>
                        <tr>
                            <td colspan="9" style="text-align: center; padding: 40px; color: #9e9e9e;">
                                <span class="mi mi-discount" style="font-size: 48px; display: block; margin-bottom: 12px; color: #e0e0e0;"></span>
                                <p style="margin: 0; font-size: 15px; font-weight: 500;">No discounts found</p>
                                <p style="margin: 8px 0 0 0; font-size: 13px;">Click "Add Discount" tab to create one</p>
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($discounts as $discount): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($discount['first_name'] . ' ' . $discount['last_name']); ?></td>
                            <td><?php echo htmlspecialchars($discount['admission_number']); ?></td>
                            <td><?php echo htmlspecialchars($discount['discount_type']); ?></td>
                            <td>
                                <?php 
                                if ($discount['discount_type'] == 'Percentage') {
                                    echo number_format($discount['discount_value'], 1) . '%';
                                } else {
                                    echo 'KES ' . number_format($discount['discount_value'], 2);
                                }
                                ?>
                            </td>
                            <td><?php echo htmlspecialchars($discount['reason']); ?></td>
                            <td><?php echo htmlspecialchars($discount['academic_year']); ?></td>
                            <td>Term <?php echo $discount['term']; ?></td>
                            <td><?php echo htmlspecialchars($discount['approved_by_name']); ?></td>
                            <td>
                                <button onclick="removeDiscount(<?php echo $discount['id']; ?>)" 
                                        class="btn" style="background: #d32f2f; color: white; padding: 6px 12px; font-size: 12px;">
                                    Remove
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Add Discount Tab -->
            <div id="add-discount" class="discount-tab-content" style="display: none; padding: 32px 24px;">
                <div style="margin-bottom: 24px;">
                    <h4 style="margin: 0 0 8px 0; font-size: 16px; font-weight: 500; color: #2e7d32; display: flex; align-items: center; gap: 8px;">
                        <span class="mi mi-add_circle"></span>
                        Add New Fee Discount
                    </h4>
                    <p style="margin: 0; color: #5f6368; font-size: 13px;">Create a new fee discount or exemption for a student</p>
                </div>
                
                <form method="POST" action="">
                    <input type="hidden" name="action" value="add_discount">
                    
                    <div class="form-group">
                        <label style="display: flex; align-items: center; gap: 8px; font-weight: 500; margin-bottom: 8px;">
                            <span class="mi mi-person" style="font-size: 18px; color: #1976d2;"></span>
                            Student *
                        </label>
                        <select name="student_id" class="form-control" required>
                            <option value="">Select Student</option>
                            <?php foreach ($students_with_balances as $student): ?>
                            <option value="<?php echo $student['id']; ?>">
                                <?php echo htmlspecialchars($student['admission_number'] . ' - ' . $student['first_name'] . ' ' . $student['last_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                        <div class="form-group">
                            <label style="display: flex; align-items: center; gap: 8px; font-weight: 500; margin-bottom: 8px;">
                                <span class="mi mi-category" style="font-size: 18px; color: #1976d2;"></span>
                                Discount Type *
                            </label>
                            <select name="discount_type" class="form-control" required onchange="updateDiscountLabel(this.value)">
                                <option value="Fixed Amount">Fixed Amount</option>
                                <option value="Percentage">Percentage</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label id="discountValueLabel" style="display: flex; align-items: center; gap: 8px; font-weight: 500; margin-bottom: 8px;">
                                <span class="mi mi-payments" style="font-size: 18px; color: #1976d2;"></span>
                                Discount Amount (KES) *
                            </label>
                            <input type="number" name="discount_value" class="form-control" step="0.01" required>
                        </div>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                        <div class="form-group">
                            <label style="display: flex; align-items: center; gap: 8px; font-weight: 500; margin-bottom: 8px;">
                                <span class="mi mi-calendar_today" style="font-size: 18px; color: #1976d2;"></span>
                                Academic Year *
                            </label>
                            <input type="text" name="academic_year" class="form-control" value="<?php echo $current_year; ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label style="display: flex; align-items: center; gap: 8px; font-weight: 500; margin-bottom: 8px;">
                                <span class="mi mi-event" style="font-size: 18px; color: #1976d2;"></span>
                                Term *
                            </label>
                            <select name="term" class="form-control" required>
                                <option value="1" <?php echo $current_term == 1 ? 'selected' : ''; ?>>Term 1</option>
                                <option value="2" <?php echo $current_term == 2 ? 'selected' : ''; ?>>Term 2</option>
                                <option value="3" <?php echo $current_term == 3 ? 'selected' : ''; ?>>Term 3</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label style="display: flex; align-items: center; gap: 8px; font-weight: 500; margin-bottom: 8px;">
                            <span class="mi mi-description" style="font-size: 18px; color: #1976d2;"></span>
                            Reason *
                        </label>
                        <textarea name="reason" class="form-control" rows="3" required placeholder="Enter reason for discount..."></textarea>
                    </div>
                    
                    <div style="display: flex; gap: 12px; justify-content: flex-end;">
                        <button type="submit" class="btn btn-primary" style="display: flex; align-items: center; gap: 8px; background: #2e7d32;">
                            <span class="mi mi-save"></span>
                            Add Discount
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Reports Tab -->
    <div id="reports-tab" class="tab-content <?php echo $active_tab == 'reports' ? 'active' : ''; ?>">
        <div style="margin-bottom: 30px;">
            <h3 style="margin: 0 0 8px 0; font-size: 20px; font-weight: 500;">Financial Reports</h3>
            <p style="margin: 0; color: #5f6368; font-size: 14px;">Generate and download comprehensive financial reports</p>
        </div>

        <!-- Report Categories -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 20px;">
            
            <!-- School-Wide Reports -->
            <div style="background: white; border-radius: 8px; padding: 24px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); border-left: 4px solid #1976d2;">
                <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 16px;">
                    <span class="mi mi-school" style="font-size: 32px; color: #1976d2;"></span>
                    <div>
                        <h4 style="margin: 0; font-size: 16px; font-weight: 600;">School-Wide Reports</h4>
                        <p style="margin: 4px 0 0 0; font-size: 13px; color: var(--text-secondary, #5f6368);">All students across all grades</p>
                    </div>
                </div>
                
                <div style="display: flex; flex-direction: column; gap: 10px;">
                    <a href="print_fee_balances" target="_blank" class="report-link">
                        <span class="mi mi-receipt_long"></span>
                        <div>
                            <div class="report-name">All Students Fee Balances</div>
                            <div class="report-desc">Complete fee balance report for all active students</div>
                        </div>
                        <span class="mi mi-arrow_forward"></span>
                    </a>
                    
                    <a href="reports/school_fee_summary" target="_blank" class="report-link">
                        <span class="mi mi-summarize"></span>
                        <div>
                            <div class="report-name">Fee Collection Summary</div>
                            <div class="report-desc">Total collections, outstanding, and statistics</div>
                        </div>
                        <span class="mi mi-arrow_forward"></span>
                    </a>
                    
                    <a href="reports/payment_history" target="_blank" class="report-link">
                        <span class="mi mi-history"></span>
                        <div>
                            <div class="report-name">Payment History</div>
                            <div class="report-desc">All payments received with dates and methods</div>
                        </div>
                        <span class="mi mi-arrow_forward"></span>
                    </a>
                </div>
            </div>

            <!-- Grade-Specific Reports -->
            <div style="background: white; border-radius: 8px; padding: 24px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); border-left: 4px solid #2e7d32;">
                <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 16px;">
                    <span class="mi mi-class" style="font-size: 32px; color: #2e7d32;"></span>
                    <div>
                        <h4 style="margin: 0; font-size: 16px; font-weight: 600;">Grade-Specific Reports</h4>
                        <p style="margin: 4px 0 0 0; font-size: 13px; color: var(--text-secondary, #5f6368);">Filter by specific grade level</p>
                    </div>
                </div>
                
                <div style="margin-bottom: 16px;">
                    <label style="display: block; font-weight: 500; margin-bottom: 8px; font-size: 14px;">Select Grade:</label>
                    <select id="gradeReportSelect" class="form-control" style="width: 100%;">
                        <option value="">Choose a grade...</option>
                        <?php
                        $grades_query = "SELECT DISTINCT grade_level FROM classes ORDER BY grade_level";
                        $grades_result = $db->query($grades_query);
                        while ($grade = $grades_result->fetch(PDO::FETCH_ASSOC)) {
                            echo '<option value="' . htmlspecialchars($grade['grade_level']) . '">' . htmlspecialchars($grade['grade_level']) . '</option>';
                        }
                        ?>
                    </select>
                </div>
                
                <div style="display: flex; flex-direction: column; gap: 10px;">
                    <button onclick="openGradeReport('balances')" class="report-link" style="border: none; background: none; cursor: pointer; text-align: left;">
                        <span class="mi mi-account_balance_wallet"></span>
                        <div>
                            <div class="report-name">Grade Fee Balances</div>
                            <div class="report-desc">Fee balances for selected grade</div>
                        </div>
                        <span class="mi mi-arrow_forward"></span>
                    </button>
                    
                    <button onclick="openGradeReport('payments')" class="report-link" style="border: none; background: none; cursor: pointer; text-align: left;">
                        <span class="mi mi-payments"></span>
                        <div>
                            <div class="report-name">Grade Payment Report</div>
                            <div class="report-desc">All payments for selected grade</div>
                        </div>
                        <span class="mi mi-arrow_forward"></span>
                    </button>
                    
                    <button onclick="openGradeReport('defaulters')" class="report-link" style="border: none; background: none; cursor: pointer; text-align: left;">
                        <span class="mi mi-warning"></span>
                        <div>
                            <div class="report-name">Fee Defaulters</div>
                            <div class="report-desc">Students with outstanding balances</div>
                        </div>
                        <span class="mi mi-arrow_forward"></span>
                    </button>
                </div>
            </div>

            <!-- Student-Specific Reports -->
            <div style="background: white; border-radius: 8px; padding: 24px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); border-left: 4px solid #f57c00;">
                <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 16px;">
                    <span class="mi mi-person" style="font-size: 32px; color: #f57c00;"></span>
                    <div>
                        <h4 style="margin: 0; font-size: 16px; font-weight: 600;">Student-Specific Reports</h4>
                        <p style="margin: 4px 0 0 0; font-size: 13px; color: var(--text-secondary, #5f6368);">Individual student reports</p>
                    </div>
                </div>
                
                <div style="margin-bottom: 16px;">
                    <label style="display: block; font-weight: 500; margin-bottom: 8px; font-size: 14px;">Search Student:</label>
                    <input type="text" id="studentReportSearch" class="form-control" placeholder="Enter admission number or name..." style="width: 100%;">
                    <div id="studentSearchResults" style="max-height: 200px; overflow-y: auto; border: 1px solid #e0e0e0; border-radius: 4px; margin-top: 8px; display: none;"></div>
                </div>
                
                <div style="display: flex; flex-direction: column; gap: 10px;">
                    <button onclick="openStudentReport('statement')" class="report-link" style="border: none; background: none; cursor: pointer; text-align: left;" id="studentStatementBtn" disabled>
                        <span class="mi mi-description"></span>
                        <div>
                            <div class="report-name">Fee Statement</div>
                            <div class="report-desc">Complete fee statement for student</div>
                        </div>
                        <span class="mi mi-arrow_forward"></span>
                    </button>
                    
                    <button onclick="openStudentReport('payments')" class="report-link" style="border: none; background: none; cursor: pointer; text-align: left;" id="studentPaymentsBtn" disabled>
                        <span class="mi mi-receipt"></span>
                        <div>
                            <div class="report-name">Payment History</div>
                            <div class="report-desc">All payments made by student</div>
                        </div>
                        <span class="mi mi-arrow_forward"></span>
                    </button>
                    
                    <button onclick="openStudentReport('balance')" class="report-link" style="border: none; background: none; cursor: pointer; text-align: left;" id="studentBalanceBtn" disabled>
                        <span class="mi mi-account_balance"></span>
                        <div>
                            <div class="report-name">Current Balance</div>
                            <div class="report-desc">Current fee balance details</div>
                        </div>
                        <span class="mi mi-arrow_forward"></span>
                    </button>
                </div>
            </div>
        </div>


        <script>
        let selectedStudentId = null;

        // Grade report functions
        function openGradeReport(reportType) {
            const grade = document.getElementById('gradeReportSelect').value;
            if (!grade) {
                alert('Please select a grade first');
                return;
            }
            
            let url = '';
            switch(reportType) {
                case 'balances':
                    url = `print_fee_balances.php?grade=${encodeURIComponent(grade)}`;
                    break;
                case 'payments':
                    url = `reports/payment_history.php?grade=${encodeURIComponent(grade)}`;
                    break;
                case 'defaulters':
                    url = `reports/grade_defaulters.php?grade=${encodeURIComponent(grade)}`;
                    break;
            }
            
            if (url) {
                window.open(url, '_blank');
            }
        }

        // Student search
        document.getElementById('studentReportSearch')?.addEventListener('input', function(e) {
            const searchTerm = e.target.value.trim();
            
            if (searchTerm.length < 2) {
                document.getElementById('studentSearchResults').style.display = 'none';
                return;
            }
            
            // Fetch students matching search
            fetch(`ajax/search_students.php?q=${encodeURIComponent(searchTerm)}`)
                .then(response => response.json())
                .then(data => {
                    const resultsDiv = document.getElementById('studentSearchResults');
                    
                    if (data.students && data.students.length > 0) {
                        resultsDiv.innerHTML = data.students.map(student => `
                            <div class="student-search-item" onclick="selectStudent(${student.id}, '${student.name}', '${student.admission_number}')">
                                <div style="font-weight: 600; font-size: 14px;">${student.name}</div>
                                <div style="font-size: 12px; color: var(--text-secondary, #5f6368);">${student.admission_number} - ${student.class_name}</div>
                            </div>
                        `).join('');
                        resultsDiv.style.display = 'block';
                    } else {
                        resultsDiv.innerHTML = '<div style="padding: 10px; text-align: center; color: var(--text-secondary, #5f6368);">No students found</div>';
                        resultsDiv.style.display = 'block';
                    }
                })
                .catch(error => {
                    console.error('Error searching students:', error);
                });
        });

        function selectStudent(studentId, studentName, admissionNumber) {
            selectedStudentId = studentId;
            document.getElementById('studentReportSearch').value = `${studentName} (${admissionNumber})`;
            document.getElementById('studentSearchResults').style.display = 'none';
            
            // Enable buttons
            document.getElementById('studentStatementBtn').disabled = false;
            document.getElementById('studentPaymentsBtn').disabled = false;
            document.getElementById('studentBalanceBtn').disabled = false;
        }

        function openStudentReport(reportType) {
            if (!selectedStudentId) {
                alert('Please select a student first');
                return;
            }
            
            let url = '';
            switch(reportType) {
                case 'statement':
                    url = `print_individual_fee_balance.php?student_id=${selectedStudentId}`;
                    break;
                case 'payments':
                    url = `reports/payment_history.php?student_id=${selectedStudentId}`;
                    break;
                case 'balance':
                    url = `print_individual_fee_balance.php?student_id=${selectedStudentId}`;
                    break;
            }
            
            if (url) {
                window.open(url, '_blank');
            }
        }
        </script>
    </div>
    
    <!-- M-Pesa Tab -->
    <div id="mpesa-tab" class="tab-content <?php echo $active_tab == 'mpesa' ? 'active' : ''; ?>">
        <div style="margin-bottom: 30px;">
            <h3 style="margin: 0 0 8px 0; font-size: 20px; font-weight: 500;">M-Pesa Integration</h3>
            <p style="margin: 0; color: #5f6368; font-size: 14px;">Accept fee payments via M-Pesa STK Push</p>
        </div>
        
        <div style="background: #fff3e0; padding: 16px; border-radius: 8px; margin-bottom: 24px; border-left: 4px solid #f57c00;">
            <strong style="color: #f57c00;">⚠️ M-Pesa Configuration Required</strong>
            <p style="margin: 8px 0 0 0; font-size: 14px; color: #5f6368;">
                To enable M-Pesa payments, you need to configure your Safaricom M-Pesa API credentials.
                Contact your system administrator for setup assistance.
            </p>
        </div>
        
        <!-- Sub-tabs for M-Pesa -->
        <div style="background: white; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); overflow: hidden;">
            <div style="border-bottom: 2px solid #e0e0e0; padding: 0 24px; display: flex; gap: 0;">
                <button class="mpesa-tab-btn active" data-tab="payment" style="background: none; border: none; padding: 16px 24px; cursor: pointer; font-size: 14px; font-weight: 500; color: #2e7d32; border-bottom: 3px solid #2e7d32; transition: all 0.3s; display: flex; align-items: center; gap: 8px;">
                    <span class="mi mi-phone_android" style="font-size: 20px;"></span>
                    STK Push
                </button>
                <button class="mpesa-tab-btn" data-tab="transactions" style="background: none; border: none; padding: 16px 24px; cursor: pointer; font-size: 14px; font-weight: 500; color: #5f6368; border-bottom: 3px solid transparent; transition: all 0.3s; display: flex; align-items: center; gap: 8px;">
                    <span class="mi mi-receipt_long" style="font-size: 20px;"></span>
                    Recent Transactions
                </button>
            </div>
            
            <!-- STK Push Tab -->
            <div id="payment-mpesa" class="mpesa-tab-content" style="display: block; padding: 32px 24px;">
                <div style="margin-bottom: 24px;">
                    <h4 style="margin: 0 0 8px 0; font-size: 16px; font-weight: 500; color: #2e7d32; display: flex; align-items: center; gap: 8px;">
                        <span class="mi mi-phone_android"></span>
                        M-Pesa Payment Form
                    </h4>
                    <p style="margin: 0; color: #5f6368; font-size: 13px;">Send STK push to parent's phone for instant payment</p>
                </div>
                
                <form id="mpesaPaymentForm" onsubmit="return initiateMpesaPayment(event)">
                    <div class="form-group">
                        <label>Student *</label>
                        <select name="student_id" class="form-control" required>
                            <option value="">Select Student</option>
                            <?php foreach ($students_with_balances as $student): ?>
                            <option value="<?php echo $student['id']; ?>">
                                <?php echo htmlspecialchars($student['admission_number'] . ' - ' . $student['first_name'] . ' ' . $student['last_name'] . ' (Balance: KES ' . number_format($student['balance'], 2) . ')'); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Phone Number *</label>
                            <input type="tel" name="phone_number" class="form-control" 
                                   placeholder="254712345678" pattern="254[0-9]{9}" required>
                            <small style="color: #5f6368;">Format: 254XXXXXXXXX</small>
                        </div>
                        
                        <div class="form-group">
                            <label>Amount *</label>
                            <input type="number" name="amount" class="form-control" step="0.01" required>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-success" style="display: flex; align-items: center; gap: 8px; background: #2e7d32;">
                        <span class="mi mi-phone_android"></span>
                        Send STK Push
                    </button>
                </form>
                
                <div id="mpesaStatus" style="display: none; margin-top: 20px; padding: 16px; border-radius: 8px;"></div>
            </div>
            
            <!-- Recent Transactions Tab -->
            <div id="transactions-mpesa" class="mpesa-tab-content" style="display: none; padding: 32px 24px;">
                <div style="margin-bottom: 24px;">
                    <h4 style="margin: 0 0 8px 0; font-size: 16px; font-weight: 500; color: #2e7d32; display: flex; align-items: center; gap: 8px;">
                        <span class="mi mi-receipt_long"></span>
                        Recent M-Pesa Transactions
                    </h4>
                    <p style="margin: 0; color: #5f6368; font-size: 13px;">View recent M-Pesa payment transactions</p>
                </div>
                
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Student</th>
                            <th>Phone</th>
                            <th>Amount</th>
                            <th>Transaction Ref</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $mpesa_payments = $db->query("
                            SELECT fp.*, s.admission_number, s.first_name, s.last_name
                            FROM fee_payments fp
                            JOIN students s ON fp.student_id = s.id
                            WHERE fp.payment_method = 'M-Pesa'
                            ORDER BY fp.payment_date DESC
                            LIMIT 20
                        ")->fetchAll(PDO::FETCH_ASSOC);
                        
                        if (empty($mpesa_payments)):
                        ?>
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 20px; color: #5f6368;">
                                No M-Pesa transactions yet
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($mpesa_payments as $txn): ?>
                        <tr>
                            <td><?php echo date('d/m/Y', strtotime($txn['payment_date'])); ?></td>
                            <td><?php echo htmlspecialchars($txn['first_name'] . ' ' . $txn['last_name']); ?></td>
                            <td><?php echo htmlspecialchars($txn['admission_number']); ?></td>
                            <td>KES <?php echo number_format($txn['amount_paid'], 2); ?></td>
                            <td><?php echo htmlspecialchars($txn['transaction_ref'] ?? 'N/A'); ?></td>
                            <td>
                                <span class="badge badge-paid">Completed</span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <!-- Payment Settings Tab -->
    <div id="settings-tab" class="tab-content <?php echo $active_tab == 'settings' ? 'active' : ''; ?>">
        <?php
        // Get current payment settings
        $stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
        $settings = $stmt->fetch(PDO::FETCH_ASSOC);
        ?>
        
        <div style="margin-bottom: 30px;">
            <h3 style="margin: 0 0 8px 0; font-size: 20px; font-weight: 500;">Payment Settings</h3>
            <p style="margin: 0; color: #5f6368; font-size: 14px;">Configure M-Pesa and Bank payment options for school fees</p>
        </div>
        
        <!-- Payment Method Tabs -->
        <div style="margin-bottom: 24px;">
            <div style="display: flex; gap: 8px; border-bottom: 2px solid #e0e0e0;">
                <button type="button" class="payment-tab-btn active" data-tab="mpesa" 
                        style="padding: 12px 24px; background: none; border: none; border-bottom: 3px solid #2e7d32; color: #2e7d32; font-weight: 500; cursor: pointer; transition: all 0.3s;">
                    <span class="mi mi-phone_android" style="vertical-align: middle; margin-right: 8px; font-size: 20px;"></span>
                    M-Pesa
                </button>
                <button type="button" class="payment-tab-btn" data-tab="bank"
                        style="padding: 12px 24px; background: none; border: none; border-bottom: 3px solid transparent; color: #5f6368; font-weight: 500; cursor: pointer; transition: all 0.3s;">
                    <span class="mi mi-account_balance" style="vertical-align: middle; margin-right: 8px; font-size: 20px;"></span>
                    Bank
                </button>
                <button type="button" class="payment-tab-btn" data-tab="preview"
                        style="padding: 12px 24px; background: none; border: none; border-bottom: 3px solid transparent; color: #5f6368; font-weight: 500; cursor: pointer; transition: all 0.3s;">
                    <span class="mi mi-visibility" style="vertical-align: middle; margin-right: 8px; font-size: 20px;"></span>
                    Preview
                </button>
            </div>
        </div>
        
        <form method="POST" action="">
            <input type="hidden" name="action" value="update_payment_settings">
            
            <!-- M-Pesa Settings Card -->
            <div id="mpesa-settings" class="payment-settings-content">
            <div style="background: white; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); overflow: hidden; margin-bottom: 24px;">
                <div style="background: linear-gradient(135deg, #2e7d32 0%, #1b5e20 100%); color: white; padding: 20px 24px; display: flex; align-items: center; gap: 12px;">
                    <span class="mi mi-phone_android" style="font-size: 28px;"></span>
                    <div style="flex: 1;">
                        <h4 style="margin: 0; font-size: 20px; font-weight: 500;">M-Pesa Payment Configuration</h4>
                        <p style="margin: 4px 0 0 0; font-size: 13px; opacity: 0.9;">Configure M-Pesa paybill and till number</p>
                    </div>
                </div>
                <div style="padding: 32px 24px;">
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; margin-bottom: 20px;">
                        <div class="form-group">
                            <label style="display: flex; align-items: center; gap: 8px; font-weight: 500; margin-bottom: 8px;">
                                <span class="mi mi-account_balance" style="font-size: 18px; color: #2e7d32;"></span>
                                M-Pesa Paybill Number
                            </label>
                            <input type="text" 
                                   name="payment_paybill" 
                                   class="form-control"
                                   value="<?php echo htmlspecialchars($settings['payment_paybill'] ?? ''); ?>"
                                   placeholder="e.g., 123456"
                                   maxlength="50">
                            <small style="display: flex; align-items: center; gap: 4px; color: #5f6368; margin-top: 6px; font-size: 12px;">
                                <span class="mi mi-help_outline" style="font-size: 16px;"></span>
                                <span>Your school's M-Pesa business paybill number</span>
                            </small>
                        </div>
                        
                        <div class="form-group">
                            <label style="display: flex; align-items: center; gap: 8px; font-weight: 500; margin-bottom: 8px;">
                                <span class="mi mi-store" style="font-size: 18px; color: #2e7d32;"></span>
                                M-Pesa Till Number (Optional)
                            </label>
                            <input type="text" 
                                   name="payment_till_number" 
                                   class="form-control"
                                   value="<?php echo htmlspecialchars($settings['payment_till_number'] ?? ''); ?>"
                                   placeholder="e.g., 789012"
                                   maxlength="50">
                            <small style="display: flex; align-items: center; gap: 4px; color: #5f6368; margin-top: 6px; font-size: 12px;">
                                <span class="mi mi-help_outline" style="font-size: 16px;"></span>
                                <span>Alternative M-Pesa till number if applicable</span>
                            </small>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label style="display: flex; align-items: center; gap: 8px; font-weight: 500; margin-bottom: 8px;">
                            <span class="mi mi-badge" style="font-size: 18px; color: #2e7d32;"></span>
                            Account Number Format
                        </label>
                        <input type="text" 
                               name="payment_account_number" 
                               class="form-control"
                               value="<?php echo htmlspecialchars($settings['payment_account_number'] ?? ''); ?>"
                               placeholder="e.g., Student Admission Number"
                               maxlength="100">
                        <small style="display: flex; align-items: center; gap: 4px; color: #5f6368; margin-top: 6px; font-size: 12px;">
                            <span class="mi mi-help_outline" style="font-size: 16px;"></span>
                            <span>What parents should enter as account number (e.g., "Student Admission Number")</span>
                        </small>
                    </div>
                    
                    <div class="form-group">
                        <label style="display: flex; align-items: center; gap: 8px; font-weight: 500; margin-bottom: 8px;">
                            <span class="mi mi-description" style="font-size: 18px; color: #2e7d32;"></span>
                            M-Pesa Payment Instructions
                        </label>
                        <textarea name="payment_instructions" 
                                  class="form-control"
                                  rows="4"
                                  placeholder="Enter M-Pesa payment instructions for parents..."><?php echo htmlspecialchars($settings['payment_instructions'] ?? ''); ?></textarea>
                        <small style="display: flex; align-items: center; gap: 4px; color: #5f6368; margin-top: 6px; font-size: 12px;">
                            <span class="mi mi-help_outline" style="font-size: 16px;"></span>
                            <span>Step-by-step instructions for M-Pesa payments</span>
                        </small>
                    </div>
                </div>
            </div>
            </div>
            
            <!-- Bank Settings Card -->
            <div id="bank-settings" class="payment-settings-content" style="display: none;">
            <div style="background: white; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); overflow: hidden; margin-bottom: 24px;">
                <div style="background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%); color: white; padding: 20px 24px; display: flex; align-items: center; gap: 12px;">
                    <span class="mi mi-account_balance" style="font-size: 28px;"></span>
                    <div style="flex: 1;">
                        <h4 style="margin: 0; font-size: 20px; font-weight: 500;">Bank Payment Configuration</h4>
                        <p style="margin: 4px 0 0 0; font-size: 13px; opacity: 0.9;">Configure bank account details for direct deposits</p>
                    </div>
                </div>
                <div style="padding: 32px 24px;">
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; margin-bottom: 20px;">
                        <div class="form-group">
                            <label style="display: flex; align-items: center; gap: 8px; font-weight: 500; margin-bottom: 8px;">
                                <span class="mi mi-account_balance" style="font-size: 18px; color: #1976d2;"></span>
                                Bank Name
                            </label>
                            <input type="text" 
                                   name="bank_name" 
                                   class="form-control"
                                   value="<?php echo htmlspecialchars($settings['bank_name'] ?? ''); ?>"
                                   placeholder="e.g., Equity Bank"
                                   maxlength="255">
                            <small style="display: flex; align-items: center; gap: 4px; color: #5f6368; margin-top: 6px; font-size: 12px;">
                                <span class="mi mi-help_outline" style="font-size: 16px;"></span>
                                <span>Name of the bank where school account is held</span>
                            </small>
                        </div>
                        
                        <div class="form-group">
                            <label style="display: flex; align-items: center; gap: 8px; font-weight: 500; margin-bottom: 8px;">
                                <span class="mi mi-pin" style="font-size: 18px; color: #1976d2;"></span>
                                Bank Account Number
                            </label>
                            <input type="text" 
                                   name="bank_account_number" 
                                   class="form-control"
                                   value="<?php echo htmlspecialchars($settings['bank_account_number'] ?? ''); ?>"
                                   placeholder="e.g., 0123456789"
                                   maxlength="100">
                            <small style="display: flex; align-items: center; gap: 4px; color: #5f6368; margin-top: 6px; font-size: 12px;">
                                <span class="mi mi-help_outline" style="font-size: 16px;"></span>
                                <span>School's bank account number</span>
                            </small>
                        </div>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; margin-bottom: 20px;">
                        <div class="form-group">
                            <label style="display: flex; align-items: center; gap: 8px; font-weight: 500; margin-bottom: 8px;">
                                <span class="mi mi-business" style="font-size: 18px; color: #1976d2;"></span>
                                Account Name
                            </label>
                            <input type="text" 
                                   name="bank_account_name" 
                                   class="form-control"
                                   value="<?php echo htmlspecialchars($settings['bank_account_name'] ?? ''); ?>"
                                   placeholder="e.g., School Name Account"
                                   maxlength="255">
                            <small style="display: flex; align-items: center; gap: 4px; color: #5f6368; margin-top: 6px; font-size: 12px;">
                                <span class="mi mi-help_outline" style="font-size: 16px;"></span>
                                <span>Name registered on the bank account</span>
                            </small>
                        </div>
                        
                        <div class="form-group">
                            <label style="display: flex; align-items: center; gap: 8px; font-weight: 500; margin-bottom: 8px;">
                                <span class="mi mi-location_on" style="font-size: 18px; color: #1976d2;"></span>
                                Bank Branch
                            </label>
                            <input type="text" 
                                   name="bank_branch" 
                                   class="form-control"
                                   value="<?php echo htmlspecialchars($settings['bank_branch'] ?? ''); ?>"
                                   placeholder="e.g., Nairobi Branch"
                                   maxlength="255">
                            <small style="display: flex; align-items: center; gap: 4px; color: #5f6368; margin-top: 6px; font-size: 12px;">
                                <span class="mi mi-help_outline" style="font-size: 16px;"></span>
                                <span>Bank branch location</span>
                            </small>
                        </div>
                    </div>
                    
                    <div class="form-group" style="margin-bottom: 20px;">
                        <label style="display: flex; align-items: center; gap: 8px; font-weight: 500; margin-bottom: 8px;">
                            <span class="mi mi-code" style="font-size: 18px; color: #1976d2;"></span>
                            SWIFT Code (Optional)
                        </label>
                        <input type="text" 
                               name="bank_swift_code" 
                               class="form-control"
                               value="<?php echo htmlspecialchars($settings['bank_swift_code'] ?? ''); ?>"
                               placeholder="e.g., EQBLKENA"
                               maxlength="50">
                        <small style="display: flex; align-items: center; gap: 4px; color: #5f6368; margin-top: 6px; font-size: 12px;">
                            <span class="mi mi-help_outline" style="font-size: 16px;"></span>
                            <span>Bank SWIFT/BIC code for international transfers</span>
                        </small>
                    </div>
                    
                    <div class="form-group">
                        <label style="display: flex; align-items: center; gap: 8px; font-weight: 500; margin-bottom: 8px;">
                            <span class="mi mi-description" style="font-size: 18px; color: #1976d2;"></span>
                            Bank Payment Instructions
                        </label>
                        <textarea name="bank_instructions" 
                                  class="form-control"
                                  rows="4"
                                  placeholder="Enter bank payment instructions for parents..."><?php echo htmlspecialchars($settings['bank_instructions'] ?? ''); ?></textarea>
                        <small style="display: flex; align-items: center; gap: 4px; color: #5f6368; margin-top: 6px; font-size: 12px;">
                            <span class="mi mi-help_outline" style="font-size: 16px;"></span>
                            <span>Instructions for bank deposits or transfers</span>
                        </small>
                    </div>
                </div>
            </div>
            </div>
            
            <!-- Preview Tab Content -->
            <div id="preview-settings" class="payment-settings-content" style="display: none;">
            <div style="background: white; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); overflow: hidden;">
            <div style="background: linear-gradient(135deg, #f57c00 0%, #e65100 100%); color: white; padding: 20px 24px; display: flex; align-items: center; gap: 12px;">
                <span class="mi mi-visibility" style="font-size: 28px;"></span>
                <div style="flex: 1;">
                    <h4 style="margin: 0; font-size: 20px; font-weight: 500;">Payment Information Preview</h4>
                    <p style="margin: 4px 0 0 0; font-size: 13px; opacity: 0.9;">This is how parents will see the payment information</p>
                </div>
            </div>
            <div style="padding: 32px 24px;">
                
                <!-- M-Pesa Preview -->
                <?php if (!empty($settings['payment_paybill']) || !empty($settings['payment_till_number'])): ?>
                <div style="background: #e8f5e9; border-left: 4px solid #2e7d32; padding: 20px; border-radius: 8px; margin-bottom: 20px; position: relative;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                        <h5 style="margin: 0; font-size: 16px; font-weight: 600; color: #2e7d32; display: flex; align-items: center; gap: 8px;">
                            <span class="mi mi-phone_android" style="font-size: 22px;"></span>
                            M-Pesa Payment
                        </h5>
                        <div style="display: flex; gap: 8px;">
                            <button type="button" onclick="editMpesaSettings()" class="btn-icon" style="padding: 6px 12px; background: white; border: 1px solid #2e7d32; color: #2e7d32; border-radius: 6px; cursor: pointer; display: flex; align-items: center; gap: 4px; font-size: 13px;">
                                <span class="mi mi-edit" style="font-size: 16px;"></span>
                                Edit
                            </button>
                            <button type="button" onclick="deleteMpesaSettings()" class="btn-icon" style="padding: 6px 12px; background: white; border: 1px solid #d32f2f; color: #d32f2f; border-radius: 6px; cursor: pointer; display: flex; align-items: center; gap: 4px; font-size: 13px;">
                                <span class="mi mi-delete" style="font-size: 16px;"></span>
                                Delete
                            </button>
                        </div>
                    </div>
                    
                    <?php if (!empty($settings['payment_paybill'])): ?>
                    <p style="margin-bottom: 10px; font-size: 14px; color: #202124;">
                        <strong>Paybill Number:</strong> <span style="font-family: monospace; background: white; padding: 4px 8px; border-radius: 4px;"><?php echo htmlspecialchars($settings['payment_paybill']); ?></span>
                    </p>
                    <?php endif; ?>
                    
                    <?php if (!empty($settings['payment_account_number'])): ?>
                    <p style="margin-bottom: 10px; font-size: 14px; color: #202124;">
                        <strong>Account Number:</strong> <?php echo htmlspecialchars($settings['payment_account_number']); ?>
                    </p>
                    <?php endif; ?>
                    
                    <?php if (!empty($settings['payment_till_number'])): ?>
                    <p style="margin-bottom: 10px; font-size: 14px; color: #202124;">
                        <strong>Till Number:</strong> <span style="font-family: monospace; background: white; padding: 4px 8px; border-radius: 4px;"><?php echo htmlspecialchars($settings['payment_till_number']); ?></span>
                    </p>
                    <?php endif; ?>
                    
                    <?php if (!empty($settings['payment_instructions'])): ?>
                    <div style="margin-top: 16px; padding-top: 16px; border-top: 1px solid rgba(46, 125, 50, 0.2);">
                        <p style="font-size: 13px; color: #5f6368; line-height: 1.6; white-space: pre-line;">
                            <?php echo htmlspecialchars($settings['payment_instructions']); ?>
                        </p>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
                <!-- Bank Preview -->
                <?php if (!empty($settings['bank_name']) || !empty($settings['bank_account_number'])): ?>
                <div style="background: #e3f2fd; border-left: 4px solid #1976d2; padding: 20px; border-radius: 8px; position: relative;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                        <h5 style="margin: 0; font-size: 16px; font-weight: 600; color: #1976d2; display: flex; align-items: center; gap: 8px;">
                            <span class="mi mi-account_balance" style="font-size: 22px;"></span>
                            Bank Payment
                        </h5>
                        <div style="display: flex; gap: 8px;">
                            <button type="button" onclick="editBankSettings()" class="btn-icon" style="padding: 6px 12px; background: white; border: 1px solid #1976d2; color: #1976d2; border-radius: 6px; cursor: pointer; display: flex; align-items: center; gap: 4px; font-size: 13px;">
                                <span class="mi mi-edit" style="font-size: 16px;"></span>
                                Edit
                            </button>
                            <button type="button" onclick="deleteBankSettings()" class="btn-icon" style="padding: 6px 12px; background: white; border: 1px solid #d32f2f; color: #d32f2f; border-radius: 6px; cursor: pointer; display: flex; align-items: center; gap: 4px; font-size: 13px;">
                                <span class="mi mi-delete" style="font-size: 16px;"></span>
                                Delete
                            </button>
                        </div>
                    </div>
                    
                    <?php if (!empty($settings['bank_name'])): ?>
                    <p style="margin-bottom: 10px; font-size: 14px; color: #202124;">
                        <strong>Bank Name:</strong> <?php echo htmlspecialchars($settings['bank_name']); ?>
                    </p>
                    <?php endif; ?>
                    
                    <?php if (!empty($settings['bank_account_number'])): ?>
                    <p style="margin-bottom: 10px; font-size: 14px; color: #202124;">
                        <strong>Account Number:</strong> <span style="font-family: monospace; background: white; padding: 4px 8px; border-radius: 4px;"><?php echo htmlspecialchars($settings['bank_account_number']); ?></span>
                    </p>
                    <?php endif; ?>
                    
                    <?php if (!empty($settings['bank_account_name'])): ?>
                    <p style="margin-bottom: 10px; font-size: 14px; color: #202124;">
                        <strong>Account Name:</strong> <?php echo htmlspecialchars($settings['bank_account_name']); ?>
                    </p>
                    <?php endif; ?>
                    
                    <?php if (!empty($settings['bank_branch'])): ?>
                    <p style="margin-bottom: 10px; font-size: 14px; color: #202124;">
                        <strong>Branch:</strong> <?php echo htmlspecialchars($settings['bank_branch']); ?>
                    </p>
                    <?php endif; ?>
                    
                    <?php if (!empty($settings['bank_swift_code'])): ?>
                    <p style="margin-bottom: 10px; font-size: 14px; color: #202124;">
                        <strong>SWIFT Code:</strong> <span style="font-family: monospace; background: white; padding: 4px 8px; border-radius: 4px;"><?php echo htmlspecialchars($settings['bank_swift_code']); ?></span>
                    </p>
                    <?php endif; ?>
                    
                    <?php if (!empty($settings['bank_instructions'])): ?>
                    <div style="margin-top: 16px; padding-top: 16px; border-top: 1px solid rgba(25, 118, 210, 0.2);">
                        <p style="font-size: 13px; color: #5f6368; line-height: 1.6; white-space: pre-line;">
                            <?php echo htmlspecialchars($settings['bank_instructions']); ?>
                        </p>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
                <?php if (empty($settings['payment_paybill']) && empty($settings['payment_till_number']) && empty($settings['bank_name']) && empty($settings['bank_account_number'])): ?>
                <div style="text-align: center; color: #9e9e9e; font-size: 13px; padding: 40px 20px; background: #fafafa; border-radius: 8px;">
                    <span class="mi mi-payment" style="font-size: 64px; display: block; margin-bottom: 12px; color: #e0e0e0;"></span>
                    <p style="margin: 0; font-size: 15px; font-weight: 500;">No payment information configured yet</p>
                    <p style="margin: 8px 0 0 0; font-size: 13px;">Configure M-Pesa or Bank settings to see preview</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
            </div>
            
            <!-- Save Button (outside tabs, always visible) -->
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px;">
                <button type="submit" class="btn btn-primary" style="display: flex; align-items: center; gap: 8px; padding: 14px 28px; font-size: 15px;">
                    <span class="mi mi-save"></span>
                    Save All Payment Settings
                </button>
            </div>
        </form>
    </div>
    
    <!-- SMS/Communication Tab -->
    <div id="sms-tab" class="tab-content <?php echo $active_tab == 'sms' ? 'active' : ''; ?>">
        <div class="fin-section-head">
            <div class="fin-ico"><span class="mi mi-sms"></span></div>
            <div>
                <h2>SMS Alerts</h2>
                <p>Send fee reminders to parents.</p>
            </div>
            <span class="fin-sms-chip">
                <span class="mi mi-inventory"></span>
                SMS balance: <?php echo number_format($sms_balance); ?>
            </span>
        </div>
        
        <?php
        // Check if parents have phone numbers
        $stmt = $db->query("
            SELECT COUNT(DISTINCT p.id) as count
            FROM parents p
            WHERE p.phone IS NOT NULL AND p.phone != ''
        ");
        $parents_with_phones = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
        
        if ($parents_with_phones == 0):
        ?>
        <div style="background: #fff3e0; padding: 20px; border-radius: 8px; border-left: 4px solid #f57c00; margin-bottom: 24px;">
            <div style="display: flex; align-items: center; gap: 12px;">
                <span class="mi mi-warning" style="font-size: 32px; color: #f57c00;"></span>
                <div>
                    <p style="margin: 0 0 8px 0; font-weight: 500; color: #202124;">No Parent Phone Numbers Found</p>
                    <p style="margin: 0; color: #5f6368; font-size: 14px;">You need to add phone numbers for parents before sending SMS.</p>
                    <a href="update_parent_phones" style="display: inline-flex; align-items: center; gap: 6px; margin-top: 12px; padding: 8px 16px; background: #f57c00; color: white; text-decoration: none; border-radius: 6px; font-size: 14px;">
                        <span class="mi mi-phone" style="font-size: 18px;"></span>
                        Add Parent Phone Numbers
                    </a>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Sub-tabs for SMS -->
        <div style="background: var(--mono-surface, #fff); border: 1px solid var(--mono-border, #e5e7eb); border-radius: 12px; overflow: hidden;">
            <div style="border-bottom: 2px solid #e0e0e0; padding: 0 24px; display: flex; gap: 0;">
                <button class="sms-tab-btn active" data-tab="balance" style="background: none; border: none; padding: 16px 24px; cursor: pointer; font-size: 14px; font-weight: 500; color: #d32f2f; border-bottom: 3px solid #d32f2f; transition: all 0.3s; display: flex; align-items: center; gap: 8px;">
                    <span class="mi mi-warning" style="font-size: 20px;"></span>
                    Send to Balance
                </button>
                <button class="sms-tab-btn" data-tab="all" style="background: none; border: none; padding: 16px 24px; cursor: pointer; font-size: 14px; font-weight: 500; color: #5f6368; border-bottom: 3px solid transparent; transition: all 0.3s; display: flex; align-items: center; gap: 8px;">
                    <span class="mi mi-campaign" style="font-size: 20px;"></span>
                    Send to All
                </button>
                <button class="sms-tab-btn" data-tab="history" style="background: none; border: none; padding: 16px 24px; cursor: pointer; font-size: 14px; font-weight: 500; color: #5f6368; border-bottom: 3px solid transparent; transition: all 0.3s; display: flex; align-items: center; gap: 8px;">
                    <span class="mi mi-history" style="font-size: 20px;"></span>
                    SMS History
                </button>
            </div>
            
            <!-- Send to Parents with Balance Tab -->
            <div id="balance-sms" class="sms-tab-content" style="display: block; padding: 24px 20px;">
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 16px;">
                    <div>
                        <h4 style="margin: 0; font-size: 15px; font-weight: 600;">Parents with fee balance</h4>
                        <p style="margin: 2px 0 0; font-size: 12.5px; color: var(--mono-muted, #6b7280);">Choose who receives the reminder.</p>
                    </div>
                    <span id="recipientCount" class="fin-sms-chip" style="margin-left: 0;" data-all-count="<?php echo $balance_all_count; ?>"><?php echo $balance_all_count; ?> parents</span>
                </div>

                <?php if ($balance_all_count == 0): ?>
                <div style="background: #fff8e1; border: 1px solid #ffe082; border-radius: 8px; padding: 10px 12px; margin-bottom: 16px; font-size: 12.5px; color: #6d4c00;">
                    No students currently have a fee balance. Add fee structures for the current year and term so balances can be calculated.
                </div>
                <?php endif; ?>

                <form method="POST" action="" onsubmit="return confirmSendBalance();">
                    <input type="hidden" name="action" value="send_balance_sms">

                    <div style="border: 1px solid var(--mono-border, #e5e7eb); border-radius: 10px; padding: 12px; margin-bottom: 14px;">
                        <label style="display: block; font-size: 10.5px; font-weight: 600; letter-spacing: 0.6px; text-transform: uppercase; color: var(--mono-muted, #6b7280); margin-bottom: 8px;">Recipients</label>
                        <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                            <label class="fin-scope-opt"><input type="radio" name="recipient_scope" value="all" checked onchange="updateSmsScope()"> Entire school</label>
                            <label class="fin-scope-opt"><input type="radio" name="recipient_scope" value="grade" onchange="updateSmsScope()"> By grade</label>
                            <label class="fin-scope-opt"><input type="radio" name="recipient_scope" value="student" onchange="updateSmsScope()"> One student</label>
                        </div>

                        <div id="scopeGradeWrap" style="display: none; margin-top: 10px;">
                            <select name="scope_grade" id="scopeGrade" class="form-control" onchange="updateSmsScope()">
                                <option value="">Select grade</option>
                                <?php foreach ($balance_grade_counts as $bg_name => $bg): ?>
                                    <option value="<?php echo htmlspecialchars($bg_name); ?>" data-count="<?php echo count($bg['parents']); ?>">
                                        <?php echo htmlspecialchars($bg_name); ?> — <?php echo count($bg['students']); ?> student(s)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div id="scopeStudentWrap" style="display: none; margin-top: 10px;">
                            <select name="scope_student" id="scopeStudent" class="form-control" onchange="updateSmsScope()">
                                <option value="">Select student</option>
                                <?php foreach ($balance_student_options as $bs_id => $bs): ?>
                                    <option value="<?php echo (int)$bs_id; ?>" data-count="<?php echo count($bs['parents']); ?>">
                                        <?php echo htmlspecialchars($bs['name']); ?> · <?php echo htmlspecialchars($bs['grade']); ?> · KES <?php echo number_format($bs['balance'], 2); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label style="display: flex; align-items: center; gap: 8px; font-weight: 500; margin-bottom: 8px; font-size: 13px;">
                            <span class="mi mi-message" style="font-size: 18px;"></span>
                            Message
                        </label>
                        <textarea name="sms_message" 
                                  class="form-control"
                                  rows="4"
                                  required
                                  placeholder="Enter SMS message..."
                                  style="font-family: monospace;">Dear Parent, your child [STUDENT_NAME] (Adm: [ADM_NO]) has a fee balance of KES [BALANCE]. Please clear the balance. Thank you. - [SCHOOL_NAME]</textarea>
                        <small style="display: block; color: var(--mono-muted, #6b7280); margin-top: 6px; font-size: 11.5px;">
                            Placeholders: [STUDENT_NAME], [ADM_NO], [BALANCE], [SCHOOL_NAME]
                        </small>
                    </div>

                    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 14px;">
                        <button type="submit" class="btn btn-primary" style="display: flex; align-items: center; gap: 8px;" <?php echo $balance_all_count == 0 ? 'disabled' : ''; ?>>
                            <span class="mi mi-send"></span>
                            Send SMS
                        </button>
                        <span class="fin-sms-chip" style="margin-left: 0;">
                            <span class="mi mi-inventory"></span>
                            <?php echo number_format($sms_balance); ?> credits
                        </span>
                    </div>
                </form>
            </div>
            
            <!-- Send to All Parents Tab -->
            <div id="all-sms" class="sms-tab-content" style="display: none; padding: 32px 24px;">
                <?php
                // Count all recipients
                $stmt = $db->query("
                    SELECT COUNT(DISTINCT p.id) as count
                    FROM students s
                    JOIN student_parents sp ON s.id = sp.student_id
                    JOIN parents p ON sp.parent_id = p.id
                    WHERE s.status = 'active' 
                    AND p.phone IS NOT NULL 
                    AND p.phone != ''
                ");
                $all_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
                ?>
                
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 16px;">
                    <div>
                        <h4 style="margin: 0; font-size: 15px; font-weight: 600;">All parents</h4>
                        <p style="margin: 2px 0 0; font-size: 12.5px; color: var(--mono-muted, #6b7280);">General reminder, regardless of balance.</p>
                    </div>
                    <span class="fin-sms-chip" style="margin-left: 0;"><?php echo $all_count; ?> parents</span>
                </div>
                
                <form method="POST" action="" onsubmit="return confirm('Send SMS to <?php echo $all_count; ?> parent(s)?');">
                    <input type="hidden" name="action" value="send_all_sms">
                    
                    <div class="form-group">
                        <label style="display: flex; align-items: center; gap: 8px; font-weight: 500; margin-bottom: 8px; font-size: 13px;">
                            <span class="mi mi-message" style="font-size: 18px;"></span>
                            Message
                        </label>
                        <textarea name="sms_message" 
                                  class="form-control"
                                  rows="4"
                                  required
                                  placeholder="Enter SMS message..."
                                  style="font-family: monospace;">Dear Parent, this is a reminder to pay school fees for Term [TERM] [YEAR]. Visit the parent portal to view fee statements. Thank you. - [SCHOOL_NAME]</textarea>
                        <small style="display: block; color: var(--mono-muted, #6b7280); margin-top: 6px; font-size: 11.5px;">
                            Placeholders: [STUDENT_NAME], [ADM_NO], [SCHOOL_NAME], [TERM], [YEAR]
                        </small>
                    </div>

                    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 14px;">
                        <button type="submit" class="btn btn-primary" style="display: flex; align-items: center; gap: 8px;">
                            <span class="mi mi-send"></span>
                            Send SMS
                        </button>
                        <span class="fin-sms-chip" style="margin-left: 0;">
                            <span class="mi mi-inventory"></span>
                            <?php echo number_format($sms_balance); ?> credits
                        </span>
                    </div>
                </form>
            </div>
            
            <!-- SMS History Tab -->
            <div id="history-sms" class="sms-tab-content" style="display: none; padding: 32px 24px;">
                <div style="margin-bottom: 24px;">
                    <h4 style="margin: 0 0 8px 0; font-size: 16px; font-weight: 500; color: #5f6368; display: flex; align-items: center; gap: 8px;">
                        <span class="mi mi-history"></span>
                        Recent SMS History
                    </h4>
                    <p style="margin: 0; color: #5f6368; font-size: 13px;">View previously sent SMS messages</p>
                </div>
                
                <p style="text-align: center; color: #9e9e9e; padding: 40px;">
                    <span class="mi mi-inbox" style="font-size: 48px; display: block; margin-bottom: 12px; color: #e0e0e0;"></span>
                    SMS history will appear here once you start sending messages
                </p>
            </div>
        </div>
    </div>
    
    <!-- Payment API Config Tab -->
    <div id="api_config-tab" class="tab-content <?php echo $active_tab == 'api_config' ? 'active' : ''; ?>">
        <?php
        // Use hardcoded PayHero credentials
        $payhero_auth_token = 'Basic dlVMVGo1UEpuUG9BVUZsekZ6R286enZZN3IzWUg1TlVFdWVYUzU2ZzBkSzhVa2l6Y09XQ0pvUzNrS3BRNA==';
        $payhero_account_id = 7092;
        
        // Fetch registered channels from PayHero
        $registered_channels = [];
        $ch = curl_init('https://backend.payhero.co.ke/api/v2/payment_channels');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: ' . $payhero_auth_token
            ]
        ]);
        $response = curl_exec($ch);
        curl_close($ch);
        $result = json_decode($response, true);
        $registered_channels = $result['payment_channels'] ?? [];
        
        // Fetch available bank paybills
        $bank_paybills = [];
        $ch = curl_init('https://backend.payhero.co.ke/api/v2/bank_paybills');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: ' . $payhero_auth_token
            ]
        ]);
        $response = curl_exec($ch);
        curl_close($ch);
        $result = json_decode($response, true);
        $bank_paybills = $result['bank_paybills'] ?? [];
        ?>
        
        <div style="margin-bottom: 30px;">
            <h3 style="margin: 0 0 8px 0; font-size: 20px; font-weight: 500;">PayHero Payment Channels</h3>
            <p style="margin: 0; color: #5f6368; font-size: 14px;">Register and manage payment channels for receiving payments</p>
        </div>
        
        <!-- Register Payment Channel Section -->
        <div class="card" style="margin-bottom: 24px;">
            <div class="card-header" style="background: linear-gradient(135deg, #00897b 0%, #00695c 100%); color: white; padding: 16px 24px; display: flex; align-items: center; gap: 12px;">
                <span class="mi mi-add_business"></span>
                <div>
                    <h4 style="margin: 0; font-size: 16px; font-weight: 500;">Register Payment Channel</h4>
                    <p style="margin: 0; font-size: 13px; opacity: 0.9;">Add Till, Paybill, or Bank account to receive payments</p>
                </div>
            </div>
            <div class="card-body">
                <form method="POST" action="finance?tab=api_config" id="registerChannelForm">
                    <input type="hidden" name="action" value="register_payment_channel">
                    <input type="hidden" id="channel_type_input" name="channel_type" required>
                    
                    <div class="form-group">
                        <label>Select Channel Type</label>
                        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-top: 8px;">
                            <div class="channel-type-card" onclick="selectChannelType('till')" style="padding: 14px; border: 1px solid var(--mono-border); border-radius: 10px; text-align: center; cursor: pointer; transition: all 0.2s; background: var(--mono-surface);">
                                <span class="mi mi-store" style="font-size: 22px; color: var(--mono-muted); display: block; margin-bottom: 6px;"></span>
                                <span style="font-weight: 500;">Till Number</span>
                            </div>
                            <div class="channel-type-card" onclick="selectChannelType('paybill')" style="padding: 14px; border: 1px solid var(--mono-border); border-radius: 10px; text-align: center; cursor: pointer; transition: all 0.2s; background: var(--mono-surface);">
                                <span class="mi mi-receipt" style="font-size: 22px; color: var(--mono-muted); display: block; margin-bottom: 6px;"></span>
                                <span style="font-weight: 500;">Paybill</span>
                            </div>
                            <div class="channel-type-card" onclick="selectChannelType('bank')" style="padding: 14px; border: 1px solid var(--mono-border); border-radius: 10px; text-align: center; cursor: pointer; transition: all 0.2s; background: var(--mono-surface);">
                                <span class="mi mi-account_balance" style="font-size: 22px; color: var(--mono-muted); display: block; margin-bottom: 6px;"></span>
                                <span style="font-weight: 500;">Bank</span>
                            </div>
                        </div>
                    </div>
                    
                    <div id="bank-fields-section" style="display: none;">
                        <div class="form-group">
                            <label>Select Bank</label>
                            <select name="bank_paybill" id="bank_paybill_select" class="form-control" onchange="document.getElementById('short_code_input').value = this.value;">
                                <option value="">-- Select Bank --</option>
                                <?php foreach ($bank_paybills as $bank): ?>
                                    <option value="<?php echo htmlspecialchars($bank['paybill']); ?>">
                                        <?php echo htmlspecialchars($bank['name']); ?> (<?php echo $bank['paybill']; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Short Code (Till/Paybill Number)</label>
                            <input type="text" id="short_code_input" name="short_code" class="form-control" 
                                   placeholder="e.g., 123456" required>
                            <small style="color: #5f6368; font-size: 12px;">Your MPESA Till/Paybill or Bank Paybill number</small>
                        </div>
                        <div class="form-group" id="account-number-field">
                            <label>Account Number</label>
                            <input type="text" name="account_number" class="form-control" 
                                   placeholder="e.g., 1280006242">
                            <small style="color: #5f6368; font-size: 12px;">Bank account or paybill account number (if applicable)</small>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Description</label>
                        <input type="text" name="description" class="form-control" 
                               placeholder="e.g., School Fees Collection - KCB Bank" required>
                        <small style="color: #5f6368; font-size: 12px;">A friendly name to identify this channel</small>
                    </div>
                    
                    <button type="submit" class="btn btn-success" style="display: flex; align-items: center; gap: 8px;">
                        <span class="mi mi-add_circle"></span>
                        Register Payment Channel
                    </button>
                </form>
            </div>
        </div>
        
        <!-- Registered Channels Section -->
        <div class="card">
            <div class="card-header" style="background: linear-gradient(135deg, #f57c00 0%, #e65100 100%); color: white; padding: 16px 24px; display: flex; align-items: center; gap: 12px;">
                <span class="mi mi-list"></span>
                <div>
                    <h4 style="margin: 0; font-size: 16px; font-weight: 500;">Registered Payment Channels</h4>
                    <p style="margin: 0; font-size: 13px; opacity: 0.9;">Your active payment channels</p>
                </div>
            </div>
            <div class="card-body">
                <?php if (empty($registered_channels)): ?>
                    <p style="text-align: center; color: #9e9e9e; padding: 40px;">
                        <span class="mi mi-account_balance_wallet" style="font-size: 48px; display: block; margin-bottom: 12px; color: #e0e0e0;"></span>
                        No payment channels registered yet. Configure your API credentials and register a channel above.
                    </p>
                <?php else: ?>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Channel ID</th>
                                <th>Type</th>
                                <th>Short Code</th>
                                <th>Account Number</th>
                                <th>Description</th>
                                <th>Status</th>
                                <th>Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($registered_channels as $channel): ?>
                                <tr>
                                    <td><strong><?php echo $channel['id']; ?></strong></td>
                                    <td><span class="badge" style="background: #e3f2fd; color: #1976d2;"><?php echo strtoupper($channel['channel_type']); ?></span></td>
                                    <td><?php echo htmlspecialchars($channel['short_code']); ?></td>
                                    <td><?php echo htmlspecialchars($channel['account_number']); ?></td>
                                    <td><?php echo htmlspecialchars($channel['description']); ?></td>
                                    <td>
                                        <?php if ($channel['is_active']): ?>
                                            <span class="badge badge-paid">Active</span>
                                        <?php else: ?>
                                            <span class="badge badge-unpaid">Inactive</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (isset($channel['balance_plain']['balance'])): ?>
                                            KES <?php echo number_format($channel['balance_plain']['balance'], 2); ?>
                                        <?php else: ?>
                                            <span style="color: #9e9e9e;">N/A</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script>
    // Payment Settings Tab Switching
    document.addEventListener('DOMContentLoaded', function() {
        const tabButtons = document.querySelectorAll('.payment-tab-btn');
        const tabContents = document.querySelectorAll('.payment-settings-content');
        
        tabButtons.forEach(button => {
            button.addEventListener('click', function() {
                const targetTab = this.getAttribute('data-tab');
                
                // Remove active class from all buttons
                tabButtons.forEach(btn => {
                    btn.classList.remove('active');
                    btn.style.borderBottomColor = 'transparent';
                    btn.style.color = '#5f6368';
                });
                
                // Add active class to clicked button
                this.classList.add('active');
                if (targetTab === 'mpesa') {
                    this.style.borderBottomColor = '#2e7d32';
                    this.style.color = '#2e7d32';
                } else if (targetTab === 'bank') {
                    this.style.borderBottomColor = '#1976d2';
                    this.style.color = '#1976d2';
                } else if (targetTab === 'preview') {
                    this.style.borderBottomColor = '#f57c00';
                    this.style.color = '#f57c00';
                }
                
                // Hide all tab contents
                tabContents.forEach(content => {
                    content.style.display = 'none';
                });
                
                // Show target tab content
                document.getElementById(targetTab + '-settings').style.display = 'block';
            });
        });
    });
    
    // Edit M-Pesa Settings
    function editMpesaSettings() {
        // Switch to M-Pesa tab
        const mpesaTab = document.querySelector('.payment-tab-btn[data-tab="mpesa"]');
        if (mpesaTab) {
            mpesaTab.click();
        }
        
        // Scroll to the form
        document.getElementById('mpesa-settings').scrollIntoView({ behavior: 'smooth', block: 'start' });
        
        // Focus on first input
        setTimeout(() => {
            const firstInput = document.querySelector('#mpesa-settings input');
            if (firstInput) firstInput.focus();
        }, 500);
    }
    
    // Edit Bank Settings
    function editBankSettings() {
        // Switch to Bank tab
        const bankTab = document.querySelector('.payment-tab-btn[data-tab="bank"]');
        if (bankTab) {
            bankTab.click();
        }
        
        // Scroll to the form
        document.getElementById('bank-settings').scrollIntoView({ behavior: 'smooth', block: 'start' });
        
        // Focus on first input
        setTimeout(() => {
            const firstInput = document.querySelector('#bank-settings input');
            if (firstInput) firstInput.focus();
        }, 500);
    }
    
    // Delete M-Pesa Settings
    function deleteMpesaSettings() {
        if (confirm('Are you sure you want to delete M-Pesa payment settings? This will remove all M-Pesa payment information.')) {
            // Create a form to submit the delete request
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = '';
            
            const actionInput = document.createElement('input');
            actionInput.type = 'hidden';
            actionInput.name = 'action';
            actionInput.value = 'delete_mpesa_settings';
            form.appendChild(actionInput);
            
            document.body.appendChild(form);
            form.submit();
        }
    }
    
    // Delete Bank Settings
    function deleteBankSettings() {
        if (confirm('Are you sure you want to delete Bank payment settings? This will remove all bank payment information.')) {
            // Create a form to submit the delete request
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = '';
            
            const actionInput = document.createElement('input');
            actionInput.type = 'hidden';
            actionInput.name = 'action';
            actionInput.value = 'delete_bank_settings';
            form.appendChild(actionInput);
            
            document.body.appendChild(form);
            form.submit();
        }
    }
    
    // M-Pesa Sub-tab Switching
    document.addEventListener('DOMContentLoaded', function() {
        const mpesaTabButtons = document.querySelectorAll('.mpesa-tab-btn');
        const mpesaTabContents = document.querySelectorAll('.mpesa-tab-content');
        
        mpesaTabButtons.forEach(button => {
            button.addEventListener('click', function() {
                const targetTab = this.getAttribute('data-tab');
                
                // Remove active class from all buttons
                mpesaTabButtons.forEach(btn => {
                    btn.classList.remove('active');
                    btn.style.borderBottomColor = 'transparent';
                    btn.style.color = '#5f6368';
                });
                
                // Add active class to clicked button
                this.classList.add('active');
                this.style.borderBottomColor = '#2e7d32';
                this.style.color = '#2e7d32';
                
                // Hide all tab contents
                mpesaTabContents.forEach(content => {
                    content.style.display = 'none';
                });
                
                // Show target tab content
                document.getElementById(targetTab + '-mpesa').style.display = 'block';
            });
        });
        
        // Discount Sub-tab Switching
        const discountTabButtons = document.querySelectorAll('.discount-tab-btn');
        const discountTabContents = document.querySelectorAll('.discount-tab-content');
        
        discountTabButtons.forEach(button => {
            button.addEventListener('click', function() {
                const targetTab = this.getAttribute('data-tab');
                
                // Remove active class from all buttons
                discountTabButtons.forEach(btn => {
                    btn.classList.remove('active');
                    btn.style.borderBottomColor = 'transparent';
                    btn.style.color = '#5f6368';
                });
                
                // Add active class to clicked button
                this.classList.add('active');
                this.style.borderBottomColor = '#1976d2';
                this.style.color = '#1976d2';
                
                // Hide all tab contents
                discountTabContents.forEach(content => {
                    content.style.display = 'none';
                });
                
                // Show target tab content
                document.getElementById(targetTab + '-discount').style.display = 'block';
            });
        });
    });
    
    // Update discount label based on type
    function updateDiscountLabel(type) {
        const label = document.getElementById('discountValueLabel');
        if (type === 'Percentage') {
            label.innerHTML = '<span class="mi mi-percent" style="font-size: 18px; color: #1976d2;"></span> Discount Percentage (%) *';
        } else {
            label.innerHTML = '<span class="mi mi-payments" style="font-size: 18px; color: #1976d2;"></span> Discount Amount (KES) *';
        }
    }
    
    // SMS recipient scope
    function smsScopeCount() {
        var checked = document.querySelector('input[name="recipient_scope"]:checked');
        var scope = checked ? checked.value : 'all';
        if (scope === 'grade') {
            var g = document.getElementById('scopeGrade');
            var go = g ? g.options[g.selectedIndex] : null;
            return { scope: scope, count: go && go.dataset.count ? parseInt(go.dataset.count, 10) : 0 };
        }
        if (scope === 'student') {
            var s = document.getElementById('scopeStudent');
            var so = s ? s.options[s.selectedIndex] : null;
            return { scope: scope, count: so && so.dataset.count ? parseInt(so.dataset.count, 10) : 0 };
        }
        var allEl = document.getElementById('recipientCount');
        return { scope: 'all', count: allEl && allEl.dataset.allCount ? parseInt(allEl.dataset.allCount, 10) : 0 };
    }
    function updateSmsScope() {
        var checked = document.querySelector('input[name="recipient_scope"]:checked');
        var scope = checked ? checked.value : 'all';
        var gw = document.getElementById('scopeGradeWrap');
        var sw = document.getElementById('scopeStudentWrap');
        if (gw) gw.style.display = scope === 'grade' ? 'block' : 'none';
        if (sw) sw.style.display = scope === 'student' ? 'block' : 'none';
        var r = smsScopeCount();
        var el = document.getElementById('recipientCount');
        if (el) {
            el.textContent = r.count + ' parent' + (r.count === 1 ? '' : 's');
        }
    }
    function confirmSendBalance() {
        var r = smsScopeCount();
        if (r.count === 0) {
            alert('No recipients selected. Choose a grade or student with a balance.');
            return false;
        }
        return confirm('Send this SMS to ' + r.count + ' parent(s)?');
    }

    // SMS Sub-tab Switching
    document.addEventListener('DOMContentLoaded', function() {
        const smsTabButtons = document.querySelectorAll('.sms-tab-btn');
        const smsTabContents = document.querySelectorAll('.sms-tab-content');
        
        smsTabButtons.forEach(button => {
            button.addEventListener('click', function() {
                const targetTab = this.getAttribute('data-tab');
                
                // Remove active class from all buttons
                smsTabButtons.forEach(btn => {
                    btn.classList.remove('active');
                    btn.style.borderBottomColor = 'transparent';
                    btn.style.color = '#5f6368';
                });
                
                // Add active class to clicked button
                this.classList.add('active');
                if (targetTab === 'balance') {
                    this.style.borderBottomColor = '#d32f2f';
                    this.style.color = '#d32f2f';
                } else if (targetTab === 'all') {
                    this.style.borderBottomColor = '#1976d2';
                    this.style.color = '#1976d2';
                } else {
                    this.style.borderBottomColor = '#5f6368';
                    this.style.color = '#5f6368';
                }
                
                // Hide all tab contents
                smsTabContents.forEach(content => {
                    content.style.display = 'none';
                });
                
                // Show target tab content
                document.getElementById(targetTab + '-sms').style.display = 'block';
            });
        });
        
        // Expense Sub-tab Switching
        const expenseTabButtons = document.querySelectorAll('.expense-tab-btn');
        const expenseTabContents = document.querySelectorAll('.expense-tab-content');
        
        expenseTabButtons.forEach(button => {
            button.addEventListener('click', function() {
                const targetTab = this.getAttribute('data-tab');
                
                // Remove active class from all buttons
                expenseTabButtons.forEach(btn => {
                    btn.classList.remove('active');
                    btn.style.borderBottomColor = 'transparent';
                    btn.style.color = '#5f6368';
                });
                
                // Add active class to clicked button
                this.classList.add('active');
                this.style.borderBottomColor = '#d32f2f';
                this.style.color = '#d32f2f';
                
                // Hide all tab contents
                expenseTabContents.forEach(content => {
                    content.style.display = 'none';
                });
                
                // Show target tab content
                document.getElementById(targetTab + '-expense').style.display = 'block';
            });
        });
        
        // Income Sub-tab Switching
        const incomeTabButtons = document.querySelectorAll('.income-tab-btn');
        const incomeTabContents = document.querySelectorAll('.income-tab-content');
        
        incomeTabButtons.forEach(button => {
            button.addEventListener('click', function() {
                const targetTab = this.getAttribute('data-tab');
                
                // Remove active class from all buttons
                incomeTabButtons.forEach(btn => {
                    btn.classList.remove('active');
                    btn.style.borderBottomColor = 'transparent';
                    btn.style.color = '#5f6368';
                });
                
                // Add active class to clicked button
                this.classList.add('active');
                this.style.borderBottomColor = '#2e7d32';
                this.style.color = '#2e7d32';
                
                // Hide all tab contents
                incomeTabContents.forEach(content => {
                    content.style.display = 'none';
                });
                
                // Show target tab content
                document.getElementById(targetTab + '-income').style.display = 'block';
            });
        });
    });
    </script>

    
    
    <!-- Expenses Tab -->
    <div id="expenses-tab" class="tab-content <?php echo $active_tab == 'expenses' ? 'active' : ''; ?>">
        <!-- Header Section -->
        <div class="fin-section-head">
            <div class="fin-ico"><span class="mi mi-money_off"></span></div>
            <div>
                <h2>School Expenses</h2>
                <p>Track school expenditure.</p>
            </div>
        </div>
        
        <!-- Expenses Sub-tabs -->
        <div style="border-bottom: 2px solid #e0e0e0; margin-bottom: 24px;">
            <div style="display: flex; gap: 0;">
                <button class="expense-tab-btn active" data-tab="add" 
                        style="padding: 12px 24px; border: none; background: none; cursor: pointer; font-size: 14px; font-weight: 500; color: #d32f2f; border-bottom: 3px solid #d32f2f; transition: all 0.3s;">
                    <span class="mi mi-add_circle" style="font-size: 18px; vertical-align: middle;"></span>
                    Add Expense
                </button>
                <button class="expense-tab-btn" data-tab="report" 
                        style="padding: 12px 24px; border: none; background: none; cursor: pointer; font-size: 14px; font-weight: 500; color: #5f6368; border-bottom: 3px solid transparent; transition: all 0.3s;">
                    <span class="mi mi-receipt_long" style="font-size: 18px; vertical-align: middle;"></span>
                    Expense Report
                </button>
            </div>
        </div>
        
        <!-- Add Expense Tab -->
        <div id="add-expense" class="expense-tab-content" style="padding: 24px; background: white; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
            <form method="POST" action="">
                <input type="hidden" name="action" value="add_expense">
                
                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; margin-bottom: 20px;">
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">
                            <span class="mi mi-category" style="font-size: 16px; vertical-align: middle; color: #d32f2f;"></span>
                            Expense Category *
                        </label>
                        <select name="category" class="form-control" required>
                            <option value="">Select Category</option>
                            <option value="Salaries">Salaries & Wages</option>
                            <option value="Utilities">Utilities (Water, Electricity)</option>
                            <option value="Supplies">School Supplies</option>
                            <option value="Maintenance">Maintenance & Repairs</option>
                            <option value="Transport">Transport</option>
                            <option value="Food">Food & Catering</option>
                            <option value="Equipment">Equipment Purchase</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">
                            <span class="mi mi-payments" style="font-size: 16px; vertical-align: middle; color: #d32f2f;"></span>
                            Amount (KES) *
                        </label>
                        <input type="number" name="amount" class="form-control" step="0.01" min="0" required>
                    </div>
                </div>
                
                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; margin-bottom: 20px;">
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">
                            <span class="mi mi-event" style="font-size: 16px; vertical-align: middle; color: #d32f2f;"></span>
                            Expense Date *
                        </label>
                        <input type="date" name="expense_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">
                            <span class="mi mi-calendar_today" style="font-size: 16px; vertical-align: middle; color: #d32f2f;"></span>
                            Term *
                        </label>
                        <select name="term" class="form-control" required>
                            <option value="1" <?php echo $current_term == 1 ? 'selected' : ''; ?>>Term 1</option>
                            <option value="2" <?php echo $current_term == 2 ? 'selected' : ''; ?>>Term 2</option>
                            <option value="3" <?php echo $current_term == 3 ? 'selected' : ''; ?>>Term 3</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-group" style="margin-bottom: 20px;">
                    <label style="font-weight: 500; margin-bottom: 8px; display: block;">
                        <span class="mi mi-description" style="font-size: 16px; vertical-align: middle; color: #d32f2f;"></span>
                        Description *
                    </label>
                    <textarea name="description" class="form-control" rows="3" required placeholder="Enter expense details..."></textarea>
                </div>
                
                <div class="form-group">
                    <label style="font-weight: 500; margin-bottom: 8px; display: block;">
                        <span class="mi mi-receipt" style="font-size: 16px; vertical-align: middle; color: #d32f2f;"></span>
                        Receipt/Reference Number
                    </label>
                    <input type="text" name="reference" class="form-control" placeholder="Optional">
                </div>
                
                <button type="submit" class="btn" style="background: #d32f2f; color: white; margin-top: 20px;">
                    <span class="mi mi-add"></span>
                    Add Expense
                </button>
            </form>
        </div>
        
        <!-- Expense Report Tab -->
        <div id="report-expense" class="expense-tab-content" style="display: none; padding: 24px; background: white; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 12px;">
                <h4 style="margin: 0;">Expense Report</h4>
                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <select id="expenseTermFilter" class="form-control" style="width: 150px;" onchange="filterExpenses()">
                        <option value="">All Terms</option>
                        <option value="1">Term 1</option>
                        <option value="2">Term 2</option>
                        <option value="3">Term 3</option>
                    </select>
                    <select id="expenseYearFilter" class="form-control" style="width: 150px;" onchange="filterExpenses()">
                        <?php 
                        // Show current year and previous 5 years
                        for ($year = $current_year; $year >= ($current_year - 5); $year--): 
                        ?>
                            <option value="<?php echo $year; ?>" <?php echo $year == $current_year ? 'selected' : ''; ?>>
                                <?php echo $year; ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                    <button onclick="printExpenseReport()" class="btn" style="background: #1976d2; color: white; display: flex; align-items: center; gap: 6px;">
                        <span class="mi mi-print" style="font-size: 18px;"></span>
                        Print Report
                    </button>
                </div>
            </div>
            
            <!-- Total Expenses Card -->
            <div class="fin-kpi" style="margin-bottom: 16px;">
                <p id="expenseTermLabel" class="fin-kpi-label" style="margin: 0 0 6px 0;">Total Expenses - All Terms (<?php echo count($expenses); ?> records)</p>
                <h2 id="totalExpensesAmount" class="fin-kpi-value" style="margin: 0;">
                    KES <?php 
                        $total_expenses = array_sum(array_column($expenses, 'amount'));
                        echo number_format($total_expenses, 2); 
                    ?>
                </h2>
            </div>
            
            <!-- Expense Chart -->
            <div style="background: #fafafa; padding: 20px; border-radius: 8px; margin-bottom: 24px;">
                <h5 style="margin: 0 0 16px 0; font-size: 14px; color: #5f6368; font-weight: 600;">Expenses by Category</h5>
                <div style="position: relative; height: 350px; width: 100%;">
                    <canvas id="expenseChart"></canvas>
                </div>
            </div>
            
            <!-- Expense Table -->
            <div style="overflow-x: auto; -webkit-overflow-scrolling: touch;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Category</th>
                            <th>Description</th>
                            <th>Reference</th>
                            <th>Term</th>
                            <th>Amount</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="expenseTableBody">
                        <?php if (empty($expenses)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 40px; color: #9e9e9e;">
                                <span class="mi mi-receipt_long" style="font-size: 48px; display: block; margin-bottom: 12px; color: #e0e0e0;"></span>
                                No expenses recorded yet
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($expenses as $expense): ?>
                            <tr data-term="<?php echo $expense['term']; ?>" data-year="<?php echo $expense['academic_year']; ?>" data-expense='<?php echo json_encode($expense); ?>'>
                                <td><?php echo date('d/m/Y', strtotime($expense['expense_date'])); ?></td>
                                <td><?php echo htmlspecialchars($expense['category']); ?></td>
                                <td><?php echo htmlspecialchars($expense['description']); ?></td>
                                <td><?php echo htmlspecialchars($expense['reference'] ?? '-'); ?></td>
                                <td>Term <?php echo $expense['term']; ?></td>
                                <td style="font-weight: 600; color: #d32f2f;">KES <?php echo number_format($expense['amount'], 2); ?></td>
                                <td>
                                    <div style="display: flex; gap: 4px;">
                                        <button onclick="editExpense(<?php echo $expense['id']; ?>)" class="btn" style="background: #f57c00; color: white; padding: 4px 8px; font-size: 11px;" title="Edit">
                                            <span class="mi mi-edit" style="font-size: 14px;"></span>
                                        </button>
                                        <button onclick="deleteExpense(<?php echo $expense['id']; ?>)" class="btn" style="background: #f44336; color: white; padding: 4px 8px; font-size: 11px;" title="Delete">
                                            <span class="mi mi-delete" style="font-size: 14px;"></span>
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
    
    <!-- Income Tab -->
    <div id="income-tab" class="tab-content <?php echo $active_tab == 'income' ? 'active' : ''; ?>">
        <!-- Header Section -->
        <div class="fin-section-head">
            <div class="fin-ico"><span class="mi mi-trending_up"></span></div>
            <div>
                <h2>School Income</h2>
                <p>Income by source and term.</p>
            </div>
        </div>
        
        <!-- Income Sub-tabs -->
        <div style="border-bottom: 2px solid #e0e0e0; margin-bottom: 24px;">
            <div style="display: flex; gap: 0;">
                <button class="income-tab-btn active" data-tab="add" 
                        style="padding: 12px 24px; border: none; background: none; cursor: pointer; font-size: 14px; font-weight: 500; color: #2e7d32; border-bottom: 3px solid #2e7d32; transition: all 0.3s;">
                    <span class="mi mi-add_circle" style="font-size: 18px; vertical-align: middle;"></span>
                    Add Income
                </button>
                <button class="income-tab-btn" data-tab="report" 
                        style="padding: 12px 24px; border: none; background: none; cursor: pointer; font-size: 14px; font-weight: 500; color: #5f6368; border-bottom: 3px solid transparent; transition: all 0.3s;">
                    <span class="mi mi-receipt_long" style="font-size: 18px; vertical-align: middle;"></span>
                    Income Report
                </button>
            </div>
        </div>
        
        <!-- Add Income Tab -->
        <div id="add-income" class="income-tab-content" style="padding: 24px; background: white; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
            <form method="POST" action="">
                <input type="hidden" name="action" value="add_income">
                
                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; margin-bottom: 20px;">
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">
                            <span class="mi mi-category" style="font-size: 16px; vertical-align: middle; color: #2e7d32;"></span>
                            Income Source *
                        </label>
                        <select name="source" class="form-control" required>
                            <option value="">Select Source</option>
                            <option value="School Fees">School Fees</option>
                            <option value="Donations">Donations</option>
                            <option value="Grants">Government Grants</option>
                            <option value="Fundraising">Fundraising</option>
                            <option value="Rental">Rental Income</option>
                            <option value="Library Fines">Library Fines</option>
                            <option value="Fines">Fines</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">
                            <span class="mi mi-payments" style="font-size: 16px; vertical-align: middle; color: #2e7d32;"></span>
                            Amount (KES) *
                        </label>
                        <input type="number" name="amount" class="form-control" step="0.01" min="0" required>
                    </div>
                </div>
                
                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; margin-bottom: 20px;">
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">
                            <span class="mi mi-event" style="font-size: 16px; vertical-align: middle; color: #2e7d32;"></span>
                            Income Date *
                        </label>
                        <input type="date" name="income_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">
                            <span class="mi mi-calendar_today" style="font-size: 16px; vertical-align: middle; color: #2e7d32;"></span>
                            Term *
                        </label>
                        <select name="term" class="form-control" required>
                            <option value="1" <?php echo $current_term == 1 ? 'selected' : ''; ?>>Term 1</option>
                            <option value="2" <?php echo $current_term == 2 ? 'selected' : ''; ?>>Term 2</option>
                            <option value="3" <?php echo $current_term == 3 ? 'selected' : ''; ?>>Term 3</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-group" style="margin-bottom: 20px;">
                    <label style="font-weight: 500; margin-bottom: 8px; display: block;">
                        <span class="mi mi-description" style="font-size: 16px; vertical-align: middle; color: #2e7d32;"></span>
                        Description *
                    </label>
                    <textarea name="description" class="form-control" rows="3" required placeholder="Enter income details..."></textarea>
                </div>
                
                <div class="form-group">
                    <label style="font-weight: 500; margin-bottom: 8px; display: block;">
                        <span class="mi mi-receipt" style="font-size: 16px; vertical-align: middle; color: #2e7d32;"></span>
                        Receipt/Reference Number
                    </label>
                    <input type="text" name="reference" class="form-control" placeholder="Optional">
                </div>
                
                <button type="submit" class="btn" style="background: #2e7d32; color: white; margin-top: 20px;">
                    <span class="mi mi-add"></span>
                    Add Income
                </button>
            </form>
        </div>
        
        <!-- Income Report Tab -->
        <div id="report-income" class="income-tab-content" style="display: none; padding: 24px; background: white; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 12px;">
                <h4 style="margin: 0;">Income Report</h4>
                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <select id="incomeTermFilter" class="form-control" style="width: 150px;" onchange="filterIncome()">
                        <option value="">All Terms</option>
                        <option value="1">Term 1</option>
                        <option value="2">Term 2</option>
                        <option value="3">Term 3</option>
                    </select>
                    <select id="incomeYearFilter" class="form-control" style="width: 150px;" onchange="filterIncome()">
                        <?php 
                        // Show current year and previous 5 years
                        for ($year = $current_year; $year >= ($current_year - 5); $year--): 
                        ?>
                            <option value="<?php echo $year; ?>" <?php echo $year == $current_year ? 'selected' : ''; ?>>
                                <?php echo $year; ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                    <button onclick="printIncomeReport()" class="btn" style="background: #1976d2; color: white; display: flex; align-items: center; gap: 6px;">
                        <span class="mi mi-print" style="font-size: 18px;"></span>
                        Print Report
                    </button>
                </div>
            </div>
            
            <!-- Total Income Card -->
            <div class="fin-kpi" style="margin-bottom: 16px;">
                <p id="incomeTermLabel" class="fin-kpi-label" style="margin: 0 0 6px 0;">Total Income - All Terms (<?php echo count($income_records); ?> records)</p>
                <h2 id="totalIncomeAmount" class="fin-kpi-value" style="margin: 0;">
                    KES <?php 
                        $total_income = array_sum(array_column($income_records, 'amount'));
                        echo number_format($total_income, 2); 
                    ?>
                </h2>
                <p class="fin-kpi-sub">+ School fees: KES <?php echo number_format($total_collected, 2); ?></p>
            </div>
            
            <!-- Income Chart -->
            <div style="background: #fafafa; padding: 20px; border-radius: 8px; margin-bottom: 24px;">
                <h5 style="margin: 0 0 16px 0; font-size: 14px; color: #5f6368; font-weight: 600;">Income by Source</h5>
                <div style="position: relative; height: 350px; width: 100%;">
                    <canvas id="incomeChart"></canvas>
                </div>
            </div>
            
            <!-- Income Table -->
            <div style="overflow-x: auto; -webkit-overflow-scrolling: touch;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Source</th>
                            <th>Description</th>
                            <th>Reference</th>
                            <th>Term</th>
                            <th>Amount</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="incomeTableBody">
                        <?php if (empty($income_records)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 40px; color: #9e9e9e;">
                                <span class="mi mi-account_balance" style="font-size: 48px; display: block; margin-bottom: 12px; color: #e0e0e0;"></span>
                                No income records yet. School fees income is automatically tracked.
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($income_records as $income): ?>
                            <tr data-term="<?php echo $income['term']; ?>" data-year="<?php echo $income['academic_year']; ?>" data-income='<?php echo json_encode($income); ?>'>
                                <td><?php echo date('d/m/Y', strtotime($income['income_date'])); ?></td>
                                <td><?php echo htmlspecialchars($income['source']); ?></td>
                                <td><?php echo htmlspecialchars($income['description']); ?></td>
                                <td><?php echo htmlspecialchars($income['reference'] ?? '-'); ?></td>
                                <td>Term <?php echo $income['term']; ?></td>
                                <td style="font-weight: 600; color: #2e7d32;">KES <?php echo number_format($income['amount'], 2); ?></td>
                                <td>
                                    <div style="display: flex; gap: 4px;">
                                        <button onclick="editIncome(<?php echo $income['id']; ?>)" class="btn" style="background: #f57c00; color: white; padding: 4px 8px; font-size: 11px;" title="Edit">
                                            <span class="mi mi-edit" style="font-size: 14px;"></span>
                                        </button>
                                        <button onclick="deleteIncome(<?php echo $income['id']; ?>)" class="btn" style="background: #f44336; color: white; padding: 4px 8px; font-size: 11px;" title="Delete">
                                            <span class="mi mi-delete" style="font-size: 14px;"></span>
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
    
    <!-- Fines Tab -->
    <div id="fines-tab" class="tab-content <?php echo $active_tab == 'fines' ? 'active' : ''; ?>">
        <!-- Header Section -->
        <div class="fin-section-head">
            <div class="fin-ico"><span class="mi mi-payments"></span></div>
            <div>
                <h2>Fines</h2>
                <p>Every fine — library, disciplinary, property damage and others — with its payment status. Settling a fine records it as income.</p>
            </div>
        </div>

        <!-- Summary cards -->
        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; margin-bottom: 20px;">
            <div class="fin-kpi">
                <p class="fin-kpi-label" style="margin: 0 0 6px 0;">Outstanding (Unpaid)</p>
                <h2 class="fin-kpi-value" style="margin: 0;">KES <?php echo number_format($fines_unpaid_total, 2); ?></h2>
                <p class="fin-kpi-sub">New borrowing is blocked until paid</p>
            </div>
            <div class="fin-kpi">
                <p class="fin-kpi-label" style="margin: 0 0 6px 0;">Collected (Paid)</p>
                <h2 class="fin-kpi-value" style="margin: 0;">KES <?php echo number_format($fines_paid_total, 2); ?></h2>
                <p class="fin-kpi-sub">Recorded as income</p>
            </div>
            <div class="fin-kpi">
                <p class="fin-kpi-label" style="margin: 0 0 6px 0;">Waived</p>
                <h2 class="fin-kpi-value" style="margin: 0;">KES <?php echo number_format($fines_waived_total, 2); ?></h2>
                <p class="fin-kpi-sub">Not collected</p>
            </div>
        </div>

        <!-- Record a fine -->
        <div style="padding: 24px; background: var(--mono-surface, #fff); border: 1px solid var(--mono-border, #e5e7eb); border-radius: 10px; margin-bottom: 20px;">
            <h4 style="margin: 0 0 16px 0;">Record a fine</h4>
            <form method="POST" action="">
                <input type="hidden" name="action" value="add_fine">
                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; margin-bottom: 20px;">
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">
                            <span class="mi mi-category" style="font-size: 16px; vertical-align: middle;"></span>
                            Fine Type *
                        </label>
                        <select name="fine_type" class="form-control" required>
                            <?php foreach (fines_types() as $ft): ?>
                                <option value="<?php echo htmlspecialchars($ft, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($ft, ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">
                            <span class="mi mi-payments" style="font-size: 16px; vertical-align: middle;"></span>
                            Amount (KES) *
                        </label>
                        <input type="number" name="amount" class="form-control" step="0.01" min="0.01" required>
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; margin-bottom: 20px;">
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">
                            <span class="mi mi-category" style="font-size: 16px; vertical-align: middle;"></span>
                            Grade
                        </label>
                        <select id="fineGrade" class="form-control" onchange="filterFineStudents()">
                            <option value="">All grades</option>
                            <?php foreach ($fine_grades as $g): ?>
                                <option value="<?php echo htmlspecialchars($g, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($g, ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">
                            <span class="mi mi-search" style="font-size: 16px; vertical-align: middle;"></span>
                            Search student
                        </label>
                        <input type="text" id="fineSearch" class="form-control" placeholder="Type a name or admission no" oninput="filterFineStudents()">
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; margin-bottom: 20px;">
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">
                            <span class="mi mi-person" style="font-size: 16px; vertical-align: middle;"></span>
                            Student (active only) *
                        </label>
                        <select id="fineStudent" class="form-control" required onchange="syncFineStudent()">
                            <option value="">Select a student</option>
                            <?php foreach ($fine_students as $fs): ?>
                                <?php
                                    $sname = trim($fs['first_name'] . ' ' . $fs['last_name']);
                                    $slabel = $sname . ' — ' . $fs['grade_level']
                                        . ($fs['class_name'] ? ' (' . $fs['class_name'] . ')' : '')
                                        . ' · ' . $fs['admission_number'];
                                ?>
                                <option value="<?php echo (int)$fs['id']; ?>"
                                        data-name="<?php echo htmlspecialchars($sname, ENT_QUOTES, 'UTF-8'); ?>"
                                        data-ref="<?php echo htmlspecialchars((string)$fs['admission_number'], ENT_QUOTES, 'UTF-8'); ?>"
                                        data-grade="<?php echo htmlspecialchars($fs['grade_level'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo htmlspecialchars($slabel, ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <input type="hidden" name="person_name" id="finePersonName">
                        <input type="hidden" name="person_ref" id="finePersonRef">
                        <input type="hidden" name="student_id" id="fineStudentId">
                    </div>
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">
                            <span class="mi mi-badge" style="font-size: 16px; vertical-align: middle;"></span>
                            Selected student
                        </label>
                        <div class="form-control" id="fineSelected" style="background: var(--mono-surface-2, #f5f5f5); color: var(--mono-muted, #666);">No student selected</div>
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; margin-bottom: 20px;">
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">
                            <span class="mi mi-event" style="font-size: 16px; vertical-align: middle;"></span>
                            Fine Date *
                        </label>
                        <input type="date" name="fine_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">
                            <span class="mi mi-calendar_today" style="font-size: 16px; vertical-align: middle;"></span>
                            Pay Before (optional)
                        </label>
                        <input type="date" name="due_date" class="form-control">
                    </div>
                </div>
                <div class="form-group" style="margin-bottom: 20px;">
                    <label style="font-weight: 500; margin-bottom: 8px; display: block;">
                        <span class="mi mi-description" style="font-size: 16px; vertical-align: middle;"></span>
                        Reason / Description
                    </label>
                    <textarea name="description" class="form-control" rows="2" placeholder="e.g. Damage to laboratory equipment"></textarea>
                </div>
                <button type="submit" class="btn" style="background: var(--app-accent, #2e7d32); color: white;">
                    <span class="mi mi-add"></span>
                    Record Fine
                </button>
            </form>
        </div>

        <!-- Filters + list -->
        <div style="padding: 24px; background: var(--mono-surface, #fff); border: 1px solid var(--mono-border, #e5e7eb); border-radius: 10px;">
            <form method="GET" action="" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end; margin-bottom: 16px;">
                <input type="hidden" name="tab" value="fines">
                <?php if ($finance_embed): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
                <div class="form-group" style="margin: 0;">
                    <label style="font-size: 12px; font-weight: 500;">Type</label>
                    <select name="fine_type" class="form-control" style="width: 170px;">
                        <option value="">All types</option>
                        <?php foreach (fines_types() as $ft): ?>
                            <option value="<?php echo htmlspecialchars($ft, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $fines_filter_type === $ft ? 'selected' : ''; ?>><?php echo htmlspecialchars($ft, ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label style="font-size: 12px; font-weight: 500;">Status</label>
                    <select name="fine_status" class="form-control" style="width: 150px;">
                        <option value="">All statuses</option>
                        <?php foreach (fines_statuses() as $sv => $sl): ?>
                            <option value="<?php echo $sv; ?>" <?php echo $fines_filter_status === $sv ? 'selected' : ''; ?>><?php echo $sl; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label style="font-size: 12px; font-weight: 500;">Search</label>
                    <input type="text" name="fine_q" class="form-control" style="width: 220px;" value="<?php echo htmlspecialchars($fines_q, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Name, reference or reason">
                </div>
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="finance?<?php echo $finance_embed ? 'embed=1&' : ''; ?>tab=fines" class="btn" style="background: var(--mono-surface-2, #eee); color: var(--mono-text, #111);">Reset</a>
            </form>

            <div style="overflow-x: auto; -webkit-overflow-scrolling: touch;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Type</th>
                            <th>Person</th>
                            <th>Description</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($fines_list)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 40px; color: #9e9e9e;">
                                <span class="mi mi-payments" style="font-size: 48px; display: block; margin-bottom: 12px; color: #e0e0e0;"></span>
                                No fines recorded yet.
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($fines_list as $f):
                                $is_lib = ($f['kind'] === 'library');
                                $st = $f['status'];
                                if ($st === 'paid') {
                                    $badge_bg = '#e8f5e9'; $badge_fg = '#2e7d32'; $badge_txt = 'Paid';
                                } elseif ($st === 'waived') {
                                    $badge_bg = '#eceff1'; $badge_fg = '#546e7a'; $badge_txt = 'Waived';
                                } else {
                                    $badge_bg = '#fff3e0'; $badge_fg = '#e65100'; $badge_txt = 'Unpaid';
                                }
                            ?>
                            <tr>
                                <td><?php echo $f['fine_date'] ? date('d/m/Y', strtotime($f['fine_date'])) : '-'; ?></td>
                                <td><?php echo htmlspecialchars($f['fine_type'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($f['person_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                    <?php if ($f['person_ref'] !== ''): ?><br><span style="color: #9e9e9e; font-size: 12px;"><?php echo htmlspecialchars($f['person_ref'], ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($f['description'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td style="font-weight: 600;">KES <?php echo number_format($f['amount'], 2); ?></td>
                                <td>
                                    <span style="display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: 12px; font-weight: 600; background: <?php echo $badge_bg; ?>; color: <?php echo $badge_fg; ?>;"><?php echo $badge_txt; ?></span>
                                    <?php if ($st === 'paid' && $f['income_ref'] !== ''): ?>
                                        <br><span style="color: #2e7d32; font-size: 12px;"><?php echo htmlspecialchars($f['income_ref'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="display: flex; gap: 4px; flex-wrap: wrap;">
                                    <a href="fines_receipt.php?kind=<?php echo $is_lib ? 'library' : 'central'; ?>&amp;id=<?php echo (int)$f['id']; ?>" target="_blank" rel="noopener" class="btn" style="background: #111827; color: #fff; padding: 4px 10px; font-size: 11px; text-decoration: none;" title="Print 80mm thermal receipt — choose the paper size on the print screen"><span class="mi mi-print" style="font-size: 14px;"></span> Receipt</a>
                                    <?php if ($st === 'unpaid'): ?>
                                        <form method="POST" action="" style="display: inline;">
                                            <input type="hidden" name="action" value="<?php echo $is_lib ? 'settle_library_fine' : 'settle_fine'; ?>">
                                            <?php if ($is_lib): ?>
                                                <input type="hidden" name="loan_id" value="<?php echo (int)$f['id']; ?>">
                                            <?php else: ?>
                                                <input type="hidden" name="fine_id" value="<?php echo (int)$f['id']; ?>">
                                            <?php endif; ?>
                                            <button type="submit" class="btn" style="background: #2e7d32; color: white; padding: 4px 10px; font-size: 11px;" title="Settle — records the money as income">Settle</button>
                                        </form>
                                        <form method="POST" action="" style="display: inline;" onsubmit="return confirm('Waive this fine? No money will be recorded.');">
                                            <input type="hidden" name="action" value="<?php echo $is_lib ? 'waive_library_fine' : 'waive_fine'; ?>">
                                            <?php if ($is_lib): ?>
                                                <input type="hidden" name="loan_id" value="<?php echo (int)$f['id']; ?>">
                                            <?php else: ?>
                                                <input type="hidden" name="fine_id" value="<?php echo (int)$f['id']; ?>">
                                            <?php endif; ?>
                                            <button type="submit" class="btn" style="background: #eceff1; color: #37474f; padding: 4px 10px; font-size: 11px;" title="Waive">Waive</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if (!$is_lib): ?>
                                        <form method="POST" action="" style="display: inline;" onsubmit="return confirm('Remove this fine record?');">
                                            <input type="hidden" name="action" value="delete_fine">
                                            <input type="hidden" name="fine_id" value="<?php echo (int)$f['id']; ?>">
                                            <button type="submit" class="btn" style="background: #f44336; color: white; padding: 4px 10px; font-size: 11px;" title="Remove"><span class="mi mi-delete" style="font-size: 14px;"></span></button>
                                        </form>
                                    <?php endif; ?>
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

    <script>
    (function () {
        var studentSel = document.getElementById('fineStudent');
        if (!studentSel) { return; }
        var allOptions = Array.prototype.slice.call(studentSel.querySelectorAll('option[data-grade]'));

        function current() { return studentSel.value; }

        window.syncFineStudent = function () {
            var opt = studentSel.options[studentSel.selectedIndex];
            var nameEl = document.getElementById('finePersonName');
            var refEl = document.getElementById('finePersonRef');
            var idEl = document.getElementById('fineStudentId');
            var box = document.getElementById('fineSelected');
            if (!opt || !opt.value) {
                if (nameEl) { nameEl.value = ''; }
                if (refEl) { refEl.value = ''; }
                if (idEl) { idEl.value = ''; }
                if (box) { box.textContent = 'No student selected'; }
                return;
            }
            if (nameEl) { nameEl.value = opt.getAttribute('data-name') || ''; }
            if (refEl) { refEl.value = opt.getAttribute('data-ref') || ''; }
            if (idEl) { idEl.value = opt.value; }
            if (box) {
                box.textContent = (opt.getAttribute('data-name') || '') + ' · '
                    + (opt.getAttribute('data-grade') || '') + ' · '
                    + (opt.getAttribute('data-ref') || '');
            }
        };

        window.filterFineStudents = function () {
            var grade = (document.getElementById('fineGrade') || {}).value || '';
            var term = ((document.getElementById('fineSearch') || {}).value || '').toLowerCase().trim();
            allOptions.forEach(function (opt) {
                var txt = (opt.textContent || '').toLowerCase();
                var ref = (opt.getAttribute('data-ref') || '').toLowerCase();
                var ok = (!grade || opt.getAttribute('data-grade') === grade)
                    && (!term || txt.indexOf(term) !== -1 || ref.indexOf(term) !== -1);
                opt.hidden = !ok;
                opt.disabled = !ok;
            });
            var sel = studentSel.options[studentSel.selectedIndex];
            if (sel && sel.hidden) { studentSel.value = ''; }
            window.syncFineStudent();
        };

        var form = studentSel.closest('form');
        if (form) {
            form.addEventListener('submit', function (e) {
                window.syncFineStudent();
                if (!current()) {
                    e.preventDefault();
                    alert('Select the student this fine is for.');
                }
            });
        }
        window.filterFineStudents();
    })();
    </script>

    <!-- Analysis Tab -->
    <div id="analysis-tab" class="tab-content <?php echo $active_tab == 'analysis' ? 'active' : ''; ?>">
        <!-- Header Section -->
        <div class="fin-section-head">
            <div class="fin-ico"><span class="mi mi-analytics"></span></div>
            <div>
                <h2>Financial Analysis</h2>
                <p>Income, expenses and collection trends.</p>
            </div>
        </div>

        <!-- Term Selector -->
        <div style="background: var(--mono-surface, #fff); padding: 12px 14px; border: 1px solid var(--mono-border, #e5e7eb); border-radius: 10px; margin-bottom: 16px;">
            <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                <label style="font-weight: 500; font-size: 13px;">Period</label>
                <select id="analysisTermFilter" class="form-control" style="width: 130px;">
                    <option value="1">Term 1</option>
                    <option value="2">Term 2</option>
                    <option value="3">Term 3</option>
                    <option value="all">All Terms</option>
                </select>
                <select id="analysisYearFilter" class="form-control" style="width: 110px;">
                    <option value="<?php echo $current_year; ?>"><?php echo $current_year; ?></option>
                    <option value="<?php echo $current_year - 1; ?>"><?php echo $current_year - 1; ?></option>
                </select>
                <button onclick="loadAnalysisData()" class="btn btn-primary" style="display: inline-flex; align-items: center; gap: 6px;">
                    <span class="mi mi-refresh" style="font-size: 18px;"></span>
                    Load
                </button>
            </div>
        </div>

        <!-- Financial Summary Cards -->
        <div class="fin-kpi-grid">
            <div class="fin-kpi">
                <div class="fin-kpi-label">Total Income</div>
                <div class="fin-kpi-value">KES <?php echo number_format($total_collected, 2); ?></div>
                <div class="fin-kpi-sub">Current term</div>
            </div>
            <div class="fin-kpi">
                <div class="fin-kpi-label">Total Expenses</div>
                <div class="fin-kpi-value">KES 0.00</div>
                <div class="fin-kpi-sub">Current term</div>
            </div>
            <div class="fin-kpi">
                <div class="fin-kpi-label">Net Profit</div>
                <div class="fin-kpi-value">KES <?php echo number_format($total_collected, 2); ?></div>
                <div class="fin-kpi-sub">Income minus expenses</div>
            </div>
            <div class="fin-kpi">
                <div class="fin-kpi-label">Outstanding</div>
                <div class="fin-kpi-value">KES <?php echo number_format($total_outstanding, 2); ?></div>
                <div class="fin-kpi-sub">Pending collection</div>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="charts-row" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; margin-bottom: 16px;">
            <!-- Income vs Expenses Chart -->
            <div style="background: white; padding: 24px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                <h5 style="margin: 0 0 16px 0; font-size: 16px; font-weight: 500; color: #202124;">Income vs Expenses</h5>
                <div style="position: relative; height: 300px;">
                    <canvas id="incomeExpenseChart"></canvas>
                </div>
            </div>
            
            <!-- Monthly Trend Chart -->
            <div style="background: white; padding: 24px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                <h5 style="margin: 0 0 16px 0; font-size: 16px; font-weight: 500; color: #202124;">Monthly Trend</h5>
                <div style="position: relative; height: 300px;">
                    <canvas id="monthlyTrendChart"></canvas>
                </div>
            </div>
        </div>
        
        <!-- Detailed Analysis Table -->
        <div style="background: white; padding: 24px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); overflow-x: auto;">
            <h5 style="margin: 0 0 16px 0; font-size: 16px; font-weight: 500; color: #202124;">Term-wise Financial Summary</h5>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Term</th>
                        <th>Total Income</th>
                        <th>Total Expenses</th>
                        <th>Net Profit/Loss</th>
                        <th>Fee Collection Rate</th>
                    </tr>
                </thead>
                <tbody>
                    <?php for ($term = 1; $term <= 3; $term++): 
                        // Calculate income for this term (school fees)
                        $term_income = 0;
                        $stmt = $db->prepare("
                            SELECT COALESCE(SUM(amount_paid), 0) as total
                            FROM fee_payments
                            WHERE academic_year = ? AND term = ?
                        ");
                        $stmt->execute([$current_year, $term]);
                        $term_income = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
                        
                        // Calculate expected for this term
                        $stmt = $db->prepare("
                            SELECT COALESCE(SUM(fs.total_amount), 0) as total
                            FROM students s
                            LEFT JOIN classes c ON s.class_id = c.id
                            LEFT JOIN fee_structures fs ON c.grade_level = (SELECT grade_name FROM cbc_grades WHERE id = fs.grade_id)
                                                         AND s.student_type = fs.student_type
                                                         AND fs.academic_year = ?
                                                         AND fs.term = ?
                            WHERE s.status = 'active'
                        ");
                        $stmt->execute([$current_year, $term]);
                        $term_expected = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
                        
                        $term_expenses = 0; // Will be calculated from expenses table
                        $term_profit = $term_income - $term_expenses;
                        $term_collection_rate = $term_expected > 0 ? ($term_income / $term_expected) * 100 : 0;
                    ?>
                    <tr>
                        <td><strong>Term <?php echo $term; ?></strong></td>
                        <td style="color: #2e7d32; font-weight: 500;">KES <?php echo number_format($term_income, 2); ?></td>
                        <td style="color: #d32f2f; font-weight: 500;">KES <?php echo number_format($term_expenses, 2); ?></td>
                        <td style="color: <?php echo $term_profit >= 0 ? '#2e7d32' : '#d32f2f'; ?>; font-weight: 600;">
                            KES <?php echo number_format($term_profit, 2); ?>
                        </td>
                        <td>
                            <span class="badge <?php echo $term_collection_rate >= 80 ? 'badge-paid' : ($term_collection_rate >= 50 ? 'badge-partial' : 'badge-unpaid'); ?>">
                                <?php echo number_format($term_collection_rate, 1); ?>%
                            </span>
                        </td>
                    </tr>
                    <?php endfor; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    </div><!-- End tabs-content-wrapper -->
    </div><!-- End tabs-wrapper -->

</div><!-- End finance-container -->

<!-- Individual SMS Modal -->
<div id="individualSmsModal" class="modal">
    <div class="modal-content" style="max-width: 600px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; padding-bottom: 16px; border-bottom: 2px solid #e0e0e0;">
            <h3 style="margin: 0; display: flex; align-items: center; gap: 10px; color: #1976d2;">
                <span class="mi mi-sms" style="font-size: 28px;"></span>
                Send SMS to Parent
            </h3>
            <button type="button" onclick="closeIndividualSMSModal()" style="background: none; border: none; cursor: pointer; color: #5f6368; padding: 4px;">
                <span class="mi mi-close"></span>
            </button>
        </div>
        
        <input type="hidden" id="smsStudentId">
        
        <div style="background: #e3f2fd; padding: 16px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #1976d2;">
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; font-size: 13px;">
                <div>
                    <div style="color: #5f6368; margin-bottom: 4px;">Student Name</div>
                    <div style="font-weight: 600; color: #202124;" id="smsStudentName">-</div>
                </div>
                <div>
                    <div style="color: #5f6368; margin-bottom: 4px;">Admission No</div>
                    <div style="font-weight: 600; color: #202124;" id="smsAdmNo">-</div>
                </div>
                <div>
                    <div style="color: #5f6368; margin-bottom: 4px;">Parent Phone</div>
                    <div style="font-weight: 600; color: #202124;" id="smsPhone">-</div>
                </div>
                <div>
                    <div style="color: #5f6368; margin-bottom: 4px;">Fee Balance</div>
                    <div style="font-weight: 600; color: #f44336;">KES <span id="smsBalance">0.00</span></div>
                </div>
            </div>
        </div>
        
        <div class="form-group" style="margin-bottom: 20px;">
            <label style="font-weight: 600; color: #202124; margin-bottom: 8px; display: block;">
                <span class="mi mi-message" style="font-size: 16px; vertical-align: middle; color: #1976d2;"></span>
                SMS Message *
            </label>
            <textarea id="individualSmsMessage" rows="6" class="form-control" required 
                      style="padding: 12px; font-size: 14px; border: 2px solid #e0e0e0; border-radius: 8px; resize: vertical; font-family: inherit;"
                      placeholder="Enter your message here..."></textarea>
            <div style="font-size: 12px; color: #5f6368; margin-top: 8px;">
                <span class="mi mi-info" style="font-size: 14px; vertical-align: middle;"></span>
                Maximum 160 characters recommended for single SMS
            </div>
        </div>
        
        <div style="display: flex; gap: 12px; justify-content: flex-end;">
            <button type="button" onclick="closeIndividualSMSModal()" class="btn" style="background: #f5f5f5; color: #5f6368;">
                <span class="mi mi-close" style="font-size: 16px;"></span>
                Cancel
            </button>
            <button type="button" onclick="sendIndividualSMS()" class="btn" style="background: #1976d2; color: white;">
                <span class="mi mi-send" style="font-size: 16px;"></span>
                Send SMS
            </button>
        </div>
    </div>
</div>

<!-- Add Discount Modal -->
<div id="addDiscountModal" class="modal">
    <div class="modal-content">
        <h3>Add Fee Discount</h3>
        <form method="POST">
            <input type="hidden" name="action" value="add_discount">
            
            <div class="form-group">
                <label>Student *</label>
                <select name="student_id" class="form-control" required>
                    <option value="">Select Student</option>
                    <?php foreach ($students_with_balances as $student): ?>
                    <option value="<?php echo $student['id']; ?>">
                        <?php echo htmlspecialchars($student['admission_number'] . ' - ' . $student['first_name'] . ' ' . $student['last_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Discount Type *</label>
                    <select name="discount_type" class="form-control" required onchange="updateDiscountLabel(this.value)">
                        <option value="Fixed Amount">Fixed Amount</option>
                        <option value="Percentage">Percentage</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label id="discountValueLabel">Discount Amount (KES) *</label>
                    <input type="number" name="discount_value" class="form-control" step="0.01" required>
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Academic Year *</label>
                    <input type="text" name="academic_year" class="form-control" value="<?php echo $current_year; ?>" required>
                </div>
                
                <div class="form-group">
                    <label>Term *</label>
                    <select name="term" class="form-control" required>
                        <option value="1">Term 1</option>
                        <option value="2">Term 2</option>
                        <option value="3">Term 3</option>
                    </select>
                </div>
            </div>
            
            <div class="form-group">
                <label>Reason *</label>
                <textarea name="reason" class="form-control" rows="3" required 
                          placeholder="e.g., Scholarship, Financial hardship, Staff child"></textarea>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 20px;">
                <button type="button" onclick="closeModal('addDiscountModal')" class="btn" style="background: #5f6368; color: white;">Cancel</button>
                <button type="submit" class="btn btn-primary">Add Discount</button>
            </div>
        </form>
    </div>
</div>

<!-- Create Fee Structure Modal -->
<div id="createStructureModal" class="modal">
    <div class="modal-content">
        <h3>Create Fee Structure</h3>
        <form method="POST">
            <input type="hidden" name="action" value="create_fee_structure">
            
            <div class="form-row">
                <div class="form-group">
                    <label>Grade *</label>
                    <select name="grade_id" class="form-control" required>
                        <option value="">Select Grade</option>
                        <?php foreach ($grades as $grade): ?>
                        <option value="<?php echo $grade['id']; ?>"><?php echo htmlspecialchars($grade['grade_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Student Type *</label>
                    <select name="student_type" class="form-control" required onchange="toggleBoardingFee(this.value)">
                        <option value="Day Scholar">Day Scholar</option>
                        <option value="Boarding">Boarding</option>
                    </select>
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Academic Year *</label>
                    <input type="text" name="academic_year" class="form-control" value="<?php echo $current_year; ?>" required>
                </div>
                
                <div class="form-group">
                    <label>Term *</label>
                    <select name="term" class="form-control" required>
                        <option value="1">Term 1</option>
                        <option value="2">Term 2</option>
                        <option value="3">Term 3</option>
                    </select>
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Tuition Fee *</label>
                    <input type="number" name="tuition_fee" class="form-control" step="0.01" required>
                </div>
                
                <div class="form-group" id="boardingFeeGroup">
                    <label>Boarding Fee</label>
                    <input type="number" name="boarding_fee" class="form-control" step="0.01" value="0">
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Transport Fee</label>
                    <input type="number" name="transport_fee" class="form-control" step="0.01" value="0">
                </div>
                
                <div class="form-group">
                    <label>Lunch Fee</label>
                    <input type="number" name="lunch_fee" class="form-control" step="0.01" value="0">
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Activity Fee</label>
                    <input type="number" name="activity_fee" class="form-control" step="0.01" value="0">
                </div>
                
                <div class="form-group">
                    <label>Exam Fee</label>
                    <input type="number" name="exam_fee" class="form-control" step="0.01" value="0">
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Library Fee</label>
                    <input type="number" name="library_fee" class="form-control" step="0.01" value="0">
                </div>
                
                <div class="form-group">
                    <label>Other Fees</label>
                    <input type="number" name="other_fees" class="form-control" step="0.01" value="0">
                </div>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 20px;">
                <button type="button" onclick="closeModal('createStructureModal')" class="btn" style="background: #5f6368; color: white;">Cancel</button>
                <button type="submit" class="btn btn-primary">Create Structure</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Fee Group Modal -->
<div id="editFeeGroupModal" class="modal">
    <div class="modal-content">
        <h3>Edit Fee Structure</h3>
        <form method="POST" id="editFeeGroupForm">
            <input type="hidden" name="action" value="update_fee_group">
            <input type="hidden" name="fee_group_id" id="edit_fee_group_id">
            
            <div class="form-row">
                <div class="form-group">
                    <label>Grade *</label>
                    <select name="grade_id" id="edit_grade_id" class="form-control" required>
                        <option value="">Select Grade</option>
                        <?php foreach ($grades as $grade): ?>
                        <option value="<?php echo $grade['id']; ?>"><?php echo htmlspecialchars($grade['grade_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Student Type *</label>
                    <select name="student_type" id="edit_student_type" class="form-control" required>
                        <option value="Day Scholar">Day Scholar</option>
                        <option value="Boarding">Boarding</option>
                    </select>
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Academic Year *</label>
                    <input type="text" name="academic_year" id="edit_academic_year" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label>Term *</label>
                    <select name="term" id="edit_term" class="form-control" required>
                        <option value="1">Term 1</option>
                        <option value="2">Term 2</option>
                        <option value="3">Term 3</option>
                    </select>
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Tuition Fee *</label>
                    <input type="number" name="tuition_fee" id="edit_tuition_fee" class="form-control" step="0.01" required>
                </div>
                
                <div class="form-group">
                    <label>Boarding Fee</label>
                    <input type="number" name="boarding_fee" id="edit_boarding_fee" class="form-control" step="0.01" value="0">
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Transport Fee</label>
                    <input type="number" name="transport_fee" id="edit_transport_fee" class="form-control" step="0.01" value="0">
                </div>
                
                <div class="form-group">
                    <label>Lunch Fee</label>
                    <input type="number" name="lunch_fee" id="edit_lunch_fee" class="form-control" step="0.01" value="0">
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Activity Fee</label>
                    <input type="number" name="activity_fee" id="edit_activity_fee" class="form-control" step="0.01" value="0">
                </div>
                
                <div class="form-group">
                    <label>Exam Fee</label>
                    <input type="number" name="exam_fee" id="edit_exam_fee" class="form-control" step="0.01" value="0">
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Library Fee</label>
                    <input type="number" name="library_fee" id="edit_library_fee" class="form-control" step="0.01" value="0">
                </div>
                
                <div class="form-group">
                    <label>Other Fees</label>
                    <input type="number" name="other_fees" id="edit_other_fees" class="form-control" step="0.01" value="0">
                </div>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 20px;">
                <button type="button" onclick="closeModal('editFeeGroupModal')" class="btn" style="background: #5f6368; color: white;">Cancel</button>
                <button type="submit" class="btn btn-primary">Update Structure</button>
            </div>
        </form>
    </div>
</div>

<script>
function toggleFinanceKpis(force) {
    var grid = document.getElementById('financeKpiGrid');
    if (!grid) return;
    var hidden = force !== undefined ? !force : !grid.hidden;
    grid.hidden = hidden;
    grid.style.display = hidden ? 'none' : '';
    var icon = document.getElementById('financeKpiIcon');
    var label = document.getElementById('financeKpiLabel');
    if (icon) icon.textContent = hidden ? 'visibility' : 'visibility_off';
    if (label) label.textContent = hidden ? 'Show' : 'Hide';
    try { localStorage.setItem('finance_kpis_hidden', hidden ? '1' : '0'); } catch (e) {}
}
document.addEventListener('DOMContentLoaded', function () {
    var saved = null;
    try { saved = localStorage.getItem('finance_kpis_hidden'); } catch (e) {}
    if (saved === '1') toggleFinanceKpis(false);
});

function switchTab(tabName) {
    console.log('Switching to tab:', tabName);
    
    // Remove active class from all tabs and tab contents
    document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(t => t.classList.remove('active'));
    
    // Add active class to clicked tab button
    const clickedTab = event.target.closest('.tab');
    if (clickedTab) {
        clickedTab.classList.add('active');
        console.log('Activated tab button');
    }
    
    // Show the corresponding tab content
    const tabContent = document.getElementById(tabName + '-tab');
    console.log('Tab content element:', tabContent);
    if (tabContent) {
        tabContent.classList.add('active');
        console.log('Activated tab content');
    } else {
        console.error('Tab content not found for:', tabName + '-tab');
    }
    
    // Update URL
    history.pushState(null, '', '?tab=' + tabName);
}

function openModal(modalId) {
    document.getElementById(modalId).classList.add('show');
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('show');
}

function toggleBoardingFee(studentType) {
    const boardingFeeGroup = document.getElementById('boardingFeeGroup');
    if (studentType === 'Boarding') {
        boardingFeeGroup.style.display = 'block';
    } else {
        boardingFeeGroup.style.display = 'none';
        boardingFeeGroup.querySelector('input').value = 0;
    }
}

function loadStudentBalance(studentId) {
    const select = event.target;
    const option = select.options[select.selectedIndex];
    const balance = option.getAttribute('data-balance');
    
    if (balance) {
        document.getElementById('balanceInfo').style.display = 'block';
        document.getElementById('currentBalance').textContent = 'KES ' + parseFloat(balance).toFixed(2);
    }
}

function filterStudents() {
    const searchTerm = document.getElementById('searchStudent').value.toLowerCase();
    const statusFilter = document.getElementById('filterStatus').value;
    const gradeFilter = document.getElementById('filterGrade') ? document.getElementById('filterGrade').value : '';
    const streamFilter = document.getElementById('filterStream') ? document.getElementById('filterStream').value : '';
    const rows = document.querySelectorAll('#balancesTable tbody tr');
    
    rows.forEach(row => {
        const name = row.getAttribute('data-name') || '';
        const adm = row.getAttribute('data-adm') || '';
        const status = row.getAttribute('data-status');
        const grade = row.getAttribute('data-grade') || '';
        const stream = row.getAttribute('data-stream') || '';
        
        const matchesSearch = name.includes(searchTerm) || adm.includes(searchTerm);
        const matchesStatus = !statusFilter || status === statusFilter;
        const matchesGrade = !gradeFilter || grade === gradeFilter;
        const matchesStream = !streamFilter || stream === streamFilter;
        
        row.style.display = (matchesSearch && matchesStatus && matchesGrade && matchesStream) ? '' : 'none';
    });
}

function printBalancesList() {
    const params = new URLSearchParams({
        grade: document.getElementById('filterGrade') ? (document.getElementById('filterGrade').value || 'all') : 'all',
        stream: document.getElementById('filterStream') ? (document.getElementById('filterStream').value || 'all') : 'all',
        status: document.getElementById('filterStatus').value || 'all'
    });
    const printWindow = window.open('print_fee_balances.php?' + params.toString(), '_blank', 'width=1000,height=700');
    if (!printWindow) {
        alert('Please allow popups to print the balances list');
    }
}

function openPaymentModal(studentId, studentName, balance) {
    // You can implement a quick payment modal here
    if (confirm(`Record payment for ${studentName}?\nCurrent Balance: KES ${balance.toFixed(2)}`)) {
        window.location.href = 'finance?tab=payments';
    }
}

// Close modal when clicking outside
document.addEventListener('click', function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
    }
});

function updateDiscountLabel(discountType) {
    const label = document.getElementById('discountValueLabel');
    if (discountType === 'Percentage') {
        label.textContent = 'Discount Percentage (%) *';
    } else {
        label.textContent = 'Discount Amount (KES) *';
    }
}

function removeDiscount(discountId) {
    if (confirm('Are you sure you want to remove this discount?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="remove_discount">
            <input type="hidden" name="discount_id" value="${discountId}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

function initiateMpesaPayment(event) {
    event.preventDefault();
    
    const statusDiv = document.getElementById('mpesaStatus');
    statusDiv.style.display = 'block';
    statusDiv.style.background = '#e3f2fd';
    statusDiv.style.color = '#1976d2';
    statusDiv.innerHTML = '⏳ Initiating M-Pesa payment... Please check your phone for the STK push prompt.';
    
    // In a real implementation, this would make an AJAX call to your M-Pesa API endpoint
    setTimeout(() => {
        statusDiv.style.background = '#fff3e0';
        statusDiv.style.color = '#f57c00';
        statusDiv.innerHTML = '⚠️ M-Pesa integration is not yet configured. Please contact your system administrator to set up Safaricom M-Pesa API credentials.';
    }, 2000);
    
    return false;
}

function updateFeePreview() {
    const form = document.querySelector('form[action=""][method="POST"]');
    if (!form) return;
    
    const tuition = parseFloat(form.tuition_fee?.value || 0);
    const boarding = parseFloat(form.boarding_fee?.value || 0);
    const transport = parseFloat(form.transport_fee?.value || 0);
    const lunch = parseFloat(form.lunch_fee?.value || 0);
    const activity = parseFloat(form.activity_fee?.value || 0);
    const exam = parseFloat(form.exam_fee?.value || 0);
    const library = parseFloat(form.library_fee?.value || 0);
    const other = parseFloat(form.other_fees?.value || 0);
    
    document.getElementById('preview_tuition').textContent = tuition.toFixed(0);
    document.getElementById('preview_boarding').textContent = boarding.toFixed(0);
    document.getElementById('preview_transport').textContent = transport.toFixed(0);
    document.getElementById('preview_lunch').textContent = lunch.toFixed(0);
    document.getElementById('preview_activity').textContent = activity.toFixed(0);
    document.getElementById('preview_exam').textContent = exam.toFixed(0);
    document.getElementById('preview_library').textContent = library.toFixed(0);
    document.getElementById('preview_other').textContent = other.toFixed(0);
}

function resetFeeForm() {
    const form = document.querySelector('form[action=""][method="POST"]');
    if (form) {
        form.reset();
        updateFeePreview();
    }
}

function viewFeeGroup(feeGroupId) {
    window.open('view_fee_structure.php?id=' + feeGroupId, '_blank');
}

function printFeeGroup(feeGroupId) {
    window.open('print_fee_structure.php?id=' + feeGroupId, '_blank');
}

function deleteFeeGroup(feeGroupId) {
    if (confirm('Are you sure you want to delete this fee group? This action cannot be undone.')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete_fee_group">
            <input type="hidden" name="fee_group_id" value="${feeGroupId}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

function deleteFeeStructure(structureId) {
    if (confirm('Are you sure you want to delete this fee structure? This will affect student fee calculations.')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete_fee_structure">
            <input type="hidden" name="structure_id" value="${structureId}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

function editFeeStructure(structureId) {
    // Fetch fee structure data
    fetch('ajax/get_fee_structure.php?id=' + structureId)
        .then(response => response.json())
        .then(data => {
            if (data.error) {
                alert(data.error);
                return;
            }
            
            // Populate form with existing data
            document.querySelector('select[name="grade_level"]').value = data.grade_name;
            document.querySelector('select[name="is_boarding"]').value = data.student_type === 'Boarding' ? '1' : '0';
            
            // Populate all fee component fields dynamically
            const feeFields = ['tuition_fee', 'boarding_fee', 'transport_fee', 'lunch_fee', 
                              'activity_fee', 'exam_fee', 'library_fee', 'other_fees'];
            
            feeFields.forEach(field => {
                const input = document.querySelector(`input[name="${field}"]`);
                if (input && data[field] !== undefined) {
                    input.value = data[field];
                }
            });
            
            document.querySelector('select[name="academic_year"]').value = data.academic_year;
            document.querySelector('select[name="term"]').value = data.term;
            
            // Switch to components tab if not already there
            switchTab('components');
            
            // Scroll to form
            setTimeout(() => {
                document.querySelector('#components-tab form').scrollIntoView({ behavior: 'smooth', block: 'start' });
                
                // Highlight form briefly
                const form = document.querySelector('#components-tab form').parentElement;
                form.style.border = '2px solid #f57c00';
                setTimeout(() => {
                    form.style.border = '';
                }, 2000);
            }, 300);
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Could not load this fee structure. Check that the app server is running, reload this page, then try again.');
        });
}

function printFeeStructure(structureId) {
    // Open print page in new window
    const printWindow = window.open('print_fee_structure.php?id=' + structureId, '_blank', 'width=800,height=600');
    if (!printWindow) {
        alert('Please allow popups to print the fee structure');
    }
}

function printFeeStatement(studentId) {
    // Open individual fee balance statement in new window
    const printWindow = window.open('print_individual_fee_balance.php?student_id=' + studentId, '_blank', 'width=900,height=700');
    if (!printWindow) {
        alert('Please allow popups to print the fee statement');
    }
}

function printBulkStatements() {
    const gradeSelect = document.getElementById('bulkGradeSelect');
    const grade = gradeSelect.value;
    
    if (!grade) {
        alert('Please select a grade level first');
        return;
    }
    
    // Open bulk print page in new window
    const printWindow = window.open('print_bulk_fee_statements.php?grade=' + encodeURIComponent(grade), '_blank', 'width=900,height=700');
    if (!printWindow) {
        alert('Please allow popups to print the statements');
    }
}

function editFeeGroup(feeGroupId) {
    // Fetch fee group data
    fetch('get_fee_structure.php?id=' + feeGroupId)
        .then(response => response.json())
        .then(data => {
            if (data.error) {
                alert(data.error);
                return;
            }
            
            // Populate edit form
            document.getElementById('edit_fee_group_id').value = data.id;
            document.getElementById('edit_grade_id').value = data.grade_id;
            document.getElementById('edit_student_type').value = data.student_type;
            document.getElementById('edit_academic_year').value = data.academic_year;
            document.getElementById('edit_term').value = data.term;
            document.getElementById('edit_tuition_fee').value = data.tuition_fee;
            document.getElementById('edit_boarding_fee').value = data.boarding_fee;
            document.getElementById('edit_transport_fee').value = data.transport_fee;
            document.getElementById('edit_lunch_fee').value = data.lunch_fee;
            document.getElementById('edit_activity_fee').value = data.activity_fee;
            document.getElementById('edit_exam_fee').value = data.exam_fee;
            document.getElementById('edit_library_fee').value = data.library_fee;
            document.getElementById('edit_other_fees').value = data.other_fees;
            
            // Open modal
            openModal('editFeeGroupModal');
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Failed to load fee group data');
        });
}

// Payment Management Functions
// Default receipt layout (configured in Settings > Payments > Fees & Finance).
var RECEIPT_DEFAULT_FORMAT = '<?php echo htmlspecialchars(sys_setting_get("receipt_default_format", "80mm"), ENT_QUOTES); ?>';
function printReceipt(paymentId) {
    // Open receipt in new window using the configured default format
    var url = 'print_receipt.php?payment_id=' + encodeURIComponent(paymentId) + '&format=' + encodeURIComponent(RECEIPT_DEFAULT_FORMAT);
    const printWindow = window.open(url, '_blank', 'width=800,height=600');
    if (!printWindow) {
        alert('Please allow popups to print the receipt');
    }
}

function sendPaymentSMS(paymentId, phone, studentName, amount) {
    console.log('sendPaymentSMS called:', {paymentId, phone, studentName, amount});
    
    if (!phone) {
        alert('No parent phone number available for this student');
        return;
    }
    
    if (!confirm('Send payment confirmation SMS to ' + phone + '?')) {
        return;
    }
    
    // Get the button that was clicked
    let btn = null;
    if (event && event.target) {
        btn = event.target.closest('button');
    }
    
    let originalHTML = '';
    if (btn) {
        originalHTML = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="mi mi-hourglass_empty" style="font-size: 14px;"></span>';
    }
    
    // Send SMS via AJAX
    const formData = new FormData();
    formData.append('payment_id', paymentId);
    formData.append('phone', phone);
    
    console.log('Sending AJAX request to ajax/send_payment_sms.php');
    
    fetch('ajax/send_payment_sms.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        console.log('Response received:', response);
        return response.json();
    })
    .then(data => {
        console.log('SMS Response data:', data);
        
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = originalHTML;
        }
        
        if (data.success) {
            alert('SMS sent successfully!');
        } else {
            alert('Failed to send SMS: ' + (data.error || 'Unknown error'));
        }
    })
    .catch(error => {
        console.error('Error:', error);
        
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = originalHTML;
        }
        
        alert('Failed to send SMS. Please try again. Error: ' + error.message);
    });
}

function editPayment(paymentId) {
    // Fetch payment data
    fetch('ajax/get_payment.php?id=' + paymentId)
        .then(response => response.json())
        .then(data => {
            if (data.error) {
                alert(data.error);
                return;
            }
            
            // Change form action to update
            const form = document.getElementById('paymentForm');
            const actionInput = form.querySelector('input[name="action"]');
            actionInput.value = 'update_payment';
            
            // Add payment ID hidden field if not exists
            let paymentIdInput = form.querySelector('input[name="payment_id"]');
            if (!paymentIdInput) {
                paymentIdInput = document.createElement('input');
                paymentIdInput.type = 'hidden';
                paymentIdInput.name = 'payment_id';
                form.appendChild(paymentIdInput);
            }
            paymentIdInput.value = data.id;
            
            // Populate form with existing data
            form.querySelector('select[name="student_id"]').value = data.student_id;
            form.querySelector('input[name="amount_paid"]').value = data.amount_paid;
            form.querySelector('input[name="payment_date"]').value = data.payment_date;
            form.querySelector('select[name="payment_method"]').value = data.payment_method;
            form.querySelector('input[name="transaction_ref"]').value = data.transaction_ref || '';
            form.querySelector('textarea[name="notes"]').value = data.notes || '';
            
            // Update submit button text
            const submitBtn = form.querySelector('button[type="submit"]');
            submitBtn.innerHTML = '<span class="mi mi-save"></span> Update Payment';
            submitBtn.style.background = '#f57c00';
            
            // Highlight form
            form.style.border = '2px solid #f57c00';
            form.style.background = '#fff3e0';
            
            // Scroll to form
            form.scrollIntoView({ behavior: 'smooth', block: 'start' });
            
            // Add cancel button if not exists
            let cancelBtn = form.querySelector('.cancel-edit-btn');
            if (!cancelBtn) {
                cancelBtn = document.createElement('button');
                cancelBtn.type = 'button';
                cancelBtn.className = 'btn cancel-edit-btn';
                cancelBtn.style.background = '#757575';
                cancelBtn.style.color = 'white';
                cancelBtn.innerHTML = '<span class="mi mi-close"></span> Cancel';
                cancelBtn.onclick = cancelEditPayment;
                submitBtn.parentElement.appendChild(cancelBtn);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Failed to load payment data');
        });
}

function cancelEditPayment() {
    const form = document.getElementById('paymentForm');
    
    // Reset form
    form.reset();
    
    // Change action back to create
    form.querySelector('input[name="action"]').value = 'record_payment';
    
    // Remove payment ID field
    const paymentIdInput = form.querySelector('input[name="payment_id"]');
    if (paymentIdInput) {
        paymentIdInput.remove();
    }
    
    // Reset submit button
    const submitBtn = form.querySelector('button[type="submit"]');
    submitBtn.innerHTML = '<span class="mi mi-receipt"></span> Record Payment';
    submitBtn.style.background = '#2e7d32';
    
    // Remove cancel button
    const cancelBtn = form.querySelector('.cancel-edit-btn');
    if (cancelBtn) {
        cancelBtn.remove();
    }
    
    // Remove highlight
    form.style.border = '';
    form.style.background = '';
}

function deletePayment(paymentId) {
    if (!confirm('Are you sure you want to delete this payment? This action cannot be undone.')) {
        return;
    }
    
    const form = document.createElement('form');
    form.method = 'POST';
    form.innerHTML = `
        <input type="hidden" name="action" value="delete_payment">
        <input type="hidden" name="payment_id" value="${paymentId}">
    `;
    document.body.appendChild(form);
    form.submit();
}

// Individual SMS Modal Functions
function openIndividualSMSModal(studentId, studentName, admNo, phone, balance) {
    document.getElementById('smsStudentId').value = studentId;
    document.getElementById('smsStudentName').textContent = studentName;
    document.getElementById('smsAdmNo').textContent = admNo;
    document.getElementById('smsPhone').textContent = phone;
    document.getElementById('smsBalance').textContent = balance.toFixed(2);
    
    // Set default message template
    const schoolName = '<?php echo htmlspecialchars($school_settings['school_name'] ?? 'School'); ?>';
    const defaultMessage = `Dear Parent,\n\nThis is a fee reminder for ${studentName} (${admNo}).\n\nCurrent Balance: KES ${balance.toFixed(2)}\n\nPlease make payment at your earliest convenience.\n\nThank you,\n${schoolName}`;
    
    document.getElementById('individualSmsMessage').value = defaultMessage;
    document.getElementById('individualSmsModal').classList.add('show');
}

function closeIndividualSMSModal() {
    document.getElementById('individualSmsModal').classList.remove('show');
}

function sendIndividualSMS() {
    const studentId = document.getElementById('smsStudentId').value;
    const message = document.getElementById('individualSmsMessage').value.trim();
    
    if (!message) {
        alert('Please enter a message');
        return;
    }
    
    if (!confirm('Send SMS to this parent?')) {
        return;
    }
    
    const btn = event.target;
    const originalText = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="mi mi-hourglass_empty" style="font-size: 16px;"></span> Sending...';
    
    fetch('send_individual_sms.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `student_id=${studentId}&message=${encodeURIComponent(message)}`
    })
    .then(response => response.json())
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = originalText;
        
        if (data.success) {
            alert('SMS sent successfully!');
            closeIndividualSMSModal();
        } else {
            alert('Failed to send SMS: ' + (data.error || 'Unknown error'));
        }
    })
    .catch(error => {
        btn.disabled = false;
        btn.innerHTML = originalText;
        alert('Error sending SMS: ' + error.message);
    });
}

// Initialize SMS button event listeners
function initSMSButtons() {
    console.log('Initializing SMS buttons...');
    const buttons = document.querySelectorAll('.sms-payment-btn');
    console.log('Found ' + buttons.length + ' SMS buttons');
    
    buttons.forEach(function(btn) {
        // Remove any existing listeners
        btn.replaceWith(btn.cloneNode(true));
    });
    
    // Re-select after cloning
    document.querySelectorAll('.sms-payment-btn').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            console.log('SMS button clicked!');
            
            const paymentId = this.getAttribute('data-payment-id');
            const phone = this.getAttribute('data-phone');
            const studentName = this.getAttribute('data-student-name');
            const amount = this.getAttribute('data-amount');
            
            console.log('Payment data:', {paymentId, phone, studentName, amount});
            
            sendPaymentSMS(paymentId, phone, studentName, amount);
        });
    });
}

// Initialize when DOM is ready
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initSMSButtons);
} else {
    // DOM already loaded
    initSMSButtons();
}

// Initialize Charts
let expenseChart, incomeChart, incomeExpenseChart, monthlyTrendChart;

function initializeCharts() {
    // Expense Chart (Pie)
    const expenseCtx = document.getElementById('expenseChart');
    if (expenseCtx) {
        expenseChart = new Chart(expenseCtx, {
            type: 'pie',
            data: {
                labels: ['Salaries', 'Utilities', 'Supplies', 'Maintenance', 'Transport', 'Food', 'Equipment', 'Other'],
                datasets: [{
                    data: [
                        <?php echo $expense_categories['Salaries']; ?>,
                        <?php echo $expense_categories['Utilities']; ?>,
                        <?php echo $expense_categories['Supplies']; ?>,
                        <?php echo $expense_categories['Maintenance']; ?>,
                        <?php echo $expense_categories['Transport']; ?>,
                        <?php echo $expense_categories['Food']; ?>,
                        <?php echo $expense_categories['Equipment']; ?>,
                        <?php echo $expense_categories['Other']; ?>
                    ],
                    backgroundColor: ['#f44336', '#e91e63', '#9c27b0', '#673ab7', '#3f51b5', '#2196f3', '#00bcd4', '#009688']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { 
                        position: 'bottom',
                        labels: {
                            boxWidth: 12,
                            padding: 10,
                            font: { size: 11 }
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                let label = context.label || '';
                                if (label) {
                                    label += ': ';
                                }
                                label += 'KES ' + context.parsed.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                                return label;
                            }
                        }
                    }
                }
            }
        });
    }
    
    // Income Chart (Doughnut)
    const incomeCtx = document.getElementById('incomeChart');
    if (incomeCtx) {
        incomeChart = new Chart(incomeCtx, {
            type: 'doughnut',
            data: {
                labels: ['School Fees', 'Donations', 'Grants', 'Fundraising', 'Rental', 'Library Fines', 'Other'],
                datasets: [{
                    data: [
                        <?php echo $total_collected + $income_sources['School Fees']; ?>,
                        <?php echo $income_sources['Donations']; ?>,
                        <?php echo $income_sources['Grants']; ?>,
                        <?php echo $income_sources['Fundraising']; ?>,
                        <?php echo $income_sources['Rental']; ?>,
                        <?php echo $income_sources['Library Fines']; ?>,
                        <?php echo $income_sources['Other']; ?>
                    ],
                    backgroundColor: ['#4caf50', '#2196f3', '#ff9800', '#9c27b0', '#00bcd4', '#795548', '#607d8b']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { 
                        position: 'bottom',
                        labels: {
                            boxWidth: 12,
                            padding: 10,
                            font: { size: 11 }
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                let label = context.label || '';
                                if (label) {
                                    label += ': ';
                                }
                                label += 'KES ' + context.parsed.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                                return label;
                            }
                        }
                    }
                }
            }
        });
    }
    
    // Income vs Expenses Chart (Bar)
    const incomeExpenseCtx = document.getElementById('incomeExpenseChart');
    if (incomeExpenseCtx) {
        incomeExpenseChart = new Chart(incomeExpenseCtx, {
            type: 'bar',
            data: {
                labels: ['Term 1', 'Term 2', 'Term 3'],
                datasets: [
                    {
                        label: 'Income',
                        data: [0, 0, 0],
                        backgroundColor: '#4caf50'
                    },
                    {
                        label: 'Expenses',
                        data: [0, 0, 0],
                        backgroundColor: '#f44336'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { 
                        position: 'top',
                        labels: {
                            boxWidth: 12,
                            padding: 10,
                            font: { size: 12 }
                        }
                    }
                },
                scales: {
                    y: { 
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return 'KES ' + value.toLocaleString();
                            }
                        }
                    }
                }
            }
        });
    }
    
    // Monthly Trend Chart (Line)
    const monthlyTrendCtx = document.getElementById('monthlyTrendChart');
    if (monthlyTrendCtx) {
        monthlyTrendChart = new Chart(monthlyTrendCtx, {
            type: 'line',
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
                datasets: [{
                    label: 'Net Profit',
                    data: [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
                    borderColor: '#1976d2',
                    backgroundColor: 'rgba(25, 118, 210, 0.1)',
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: { 
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return 'KES ' + value.toLocaleString();
                            }
                        }
                    }
                }
            }
        });
    }
}

// Load analysis data
function loadAnalysisData() {
    const term = document.getElementById('analysisTermFilter').value;
    const year = document.getElementById('analysisYearFilter').value;
    
    // In a real implementation, this would fetch data via AJAX
    alert('Loading analysis data for Term ' + term + ', Year ' + year);
}

// Filter expenses by term and year
function filterExpenses() {
    const termFilter = document.getElementById('expenseTermFilter').value;
    const yearFilter = document.getElementById('expenseYearFilter').value;
    const rows = document.querySelectorAll('#expenseTableBody tr[data-term]');
    
    let visibleCount = 0;
    let totalAmount = 0;
    const categoryTotals = {
        'Salaries': 0,
        'Utilities': 0,
        'Supplies': 0,
        'Maintenance': 0,
        'Transport': 0,
        'Food': 0,
        'Equipment': 0,
        'Other': 0
    };
    
    rows.forEach(row => {
        const rowTerm = row.getAttribute('data-term');
        const rowYear = row.getAttribute('data-year');
        const expenseData = JSON.parse(row.getAttribute('data-expense'));
        
        const termMatch = !termFilter || rowTerm === termFilter;
        const yearMatch = rowYear === yearFilter;
        
        if (termMatch && yearMatch) {
            row.style.display = '';
            visibleCount++;
            totalAmount += parseFloat(expenseData.amount);
            
            const category = expenseData.category;
            if (categoryTotals.hasOwnProperty(category)) {
                categoryTotals[category] += parseFloat(expenseData.amount);
            } else {
                categoryTotals['Other'] += parseFloat(expenseData.amount);
            }
        } else {
            row.style.display = 'none';
        }
    });
    
    // Update total label
    const termLabel = termFilter ? `Term ${termFilter}` : 'All Terms';
    document.getElementById('expenseTermLabel').textContent = `Total Expenses - ${termLabel} (${visibleCount} records)`;
    document.getElementById('totalExpensesAmount').textContent = `KES ${totalAmount.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
    
    // Update chart
    if (expenseChart) {
        expenseChart.data.datasets[0].data = [
            categoryTotals['Salaries'],
            categoryTotals['Utilities'],
            categoryTotals['Supplies'],
            categoryTotals['Maintenance'],
            categoryTotals['Transport'],
            categoryTotals['Food'],
            categoryTotals['Equipment'],
            categoryTotals['Other']
        ];
        expenseChart.update();
    }
}

// Edit expense
function editExpense(expenseId) {
    const row = document.querySelector(`tr[data-expense*='"id":${expenseId}']`);
    if (!row) return;
    
    const expenseData = JSON.parse(row.getAttribute('data-expense'));
    
    // Create edit modal
    const modal = document.createElement('div');
    modal.className = 'modal';
    modal.style.display = 'block';
    modal.innerHTML = `
        <div class="modal-content" style="max-width: 600px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3 style="margin: 0; display: flex; align-items: center; gap: 8px;">
                    <span class="mi mi-edit" style="color: #f57c00;"></span>
                    Edit Expense
                </h3>
                <span class="close" onclick="this.closest('.modal').remove()" style="cursor: pointer; font-size: 28px; color: #5f6368;">&times;</span>
            </div>
            
            <form method="POST" action="">
                <input type="hidden" name="action" value="edit_expense">
                <input type="hidden" name="expense_id" value="${expenseData.id}">
                
                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px; margin-bottom: 16px;">
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">Category *</label>
                        <select name="category" class="form-control" required>
                            <option value="Salaries" ${expenseData.category === 'Salaries' ? 'selected' : ''}>Salaries & Wages</option>
                            <option value="Utilities" ${expenseData.category === 'Utilities' ? 'selected' : ''}>Utilities (Water, Electricity)</option>
                            <option value="Supplies" ${expenseData.category === 'Supplies' ? 'selected' : ''}>School Supplies</option>
                            <option value="Maintenance" ${expenseData.category === 'Maintenance' ? 'selected' : ''}>Maintenance & Repairs</option>
                            <option value="Transport" ${expenseData.category === 'Transport' ? 'selected' : ''}>Transport</option>
                            <option value="Food" ${expenseData.category === 'Food' ? 'selected' : ''}>Food & Catering</option>
                            <option value="Equipment" ${expenseData.category === 'Equipment' ? 'selected' : ''}>Equipment Purchase</option>
                            <option value="Other" ${expenseData.category === 'Other' ? 'selected' : ''}>Other</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">Amount (KES) *</label>
                        <input type="number" name="amount" class="form-control" step="0.01" min="0" value="${expenseData.amount}" required>
                    </div>
                </div>
                
                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px; margin-bottom: 16px;">
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">Expense Date *</label>
                        <input type="date" name="expense_date" class="form-control" value="${expenseData.expense_date}" max="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">Term *</label>
                        <select name="term" class="form-control" required>
                            <option value="1" ${expenseData.term == 1 ? 'selected' : ''}>Term 1</option>
                            <option value="2" ${expenseData.term == 2 ? 'selected' : ''}>Term 2</option>
                            <option value="3" ${expenseData.term == 3 ? 'selected' : ''}>Term 3</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-group" style="margin-bottom: 16px;">
                    <label style="font-weight: 500; margin-bottom: 8px; display: block;">Description *</label>
                    <textarea name="description" class="form-control" rows="3" required>${expenseData.description}</textarea>
                </div>
                
                <div class="form-group" style="margin-bottom: 20px;">
                    <label style="font-weight: 500; margin-bottom: 8px; display: block;">Receipt/Reference Number</label>
                    <input type="text" name="reference" class="form-control" value="${expenseData.reference || ''}">
                </div>
                
                <div style="display: flex; gap: 10px; justify-content: flex-end;">
                    <button type="button" onclick="this.closest('.modal').remove()" class="btn" style="background: #9e9e9e; color: white;">
                        Cancel
                    </button>
                    <button type="submit" class="btn" style="background: #f57c00; color: white;">
                        <span class="mi mi-save" style="font-size: 16px; vertical-align: middle;"></span>
                        Update Expense
                    </button>
                </div>
            </form>
        </div>
    `;
    
    document.body.appendChild(modal);
}

// Print expense report
function printExpenseReport() {
    const termFilter = document.getElementById('expenseTermFilter').value;
    const yearFilter = document.getElementById('expenseYearFilter').value;
    
    let url = 'reports/print_expense_report.php?year=' + yearFilter;
    if (termFilter) {
        url += '&term=' + termFilter;
    }
    
    window.open(url, '_blank');
}

// Delete expense
function deleteExpense(expenseId) {
    if (confirm('Are you sure you want to delete this expense?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete_expense">
            <input type="hidden" name="expense_id" value="${expenseId}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

// Filter income by term and year
function filterIncome() {
    const termFilter = document.getElementById('incomeTermFilter').value;
    const yearFilter = document.getElementById('incomeYearFilter').value;
    const rows = document.querySelectorAll('#incomeTableBody tr[data-term]');
    
    let visibleCount = 0;
    let totalAmount = 0;
    const sourceTotals = {
        'School Fees': <?php echo $total_collected; ?>,
        'Donations': 0,
        'Grants': 0,
        'Fundraising': 0,
        'Rental': 0,
        'Library Fines': 0,
        'Other': 0
    };
    
    rows.forEach(row => {
        const rowTerm = row.getAttribute('data-term');
        const rowYear = row.getAttribute('data-year');
        const incomeData = JSON.parse(row.getAttribute('data-income'));
        
        const termMatch = !termFilter || rowTerm === termFilter;
        const yearMatch = rowYear === yearFilter;
        
        if (termMatch && yearMatch) {
            row.style.display = '';
            visibleCount++;
            totalAmount += parseFloat(incomeData.amount);
            
            const source = incomeData.source;
            if (sourceTotals.hasOwnProperty(source)) {
                sourceTotals[source] += parseFloat(incomeData.amount);
            } else {
                sourceTotals['Other'] += parseFloat(incomeData.amount);
            }
        } else {
            row.style.display = 'none';
        }
    });
    
    // Update total label
    const termLabel = termFilter ? `Term ${termFilter}` : 'All Terms';
    document.getElementById('incomeTermLabel').textContent = `Total Income - ${termLabel} (${visibleCount} records)`;
    document.getElementById('totalIncomeAmount').textContent = `KES ${totalAmount.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;
    
    // Update chart
    if (incomeChart) {
        incomeChart.data.datasets[0].data = [
            sourceTotals['School Fees'],
            sourceTotals['Donations'],
            sourceTotals['Grants'],
            sourceTotals['Fundraising'],
            sourceTotals['Rental'],
            sourceTotals['Library Fines'],
            sourceTotals['Other']
        ];
        incomeChart.update();
    }
}

// Edit income
function editIncome(incomeId) {
    const row = document.querySelector(`tr[data-income*='"id":${incomeId}']`);
    if (!row) return;
    
    const incomeData = JSON.parse(row.getAttribute('data-income'));
    
    // Create edit modal
    const modal = document.createElement('div');
    modal.className = 'modal';
    modal.style.display = 'block';
    modal.innerHTML = `
        <div class="modal-content" style="max-width: 600px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3 style="margin: 0; display: flex; align-items: center; gap: 8px;">
                    <span class="mi mi-edit" style="color: #2e7d32;"></span>
                    Edit Income
                </h3>
                <span class="close" onclick="this.closest('.modal').remove()" style="cursor: pointer; font-size: 28px; color: #5f6368;">&times;</span>
            </div>
            
            <form method="POST" action="">
                <input type="hidden" name="action" value="edit_income">
                <input type="hidden" name="income_id" value="${incomeData.id}">
                
                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px; margin-bottom: 16px;">
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">Income Source *</label>
                        <select name="source" class="form-control" required>
                            <option value="School Fees" ${incomeData.source === 'School Fees' ? 'selected' : ''}>School Fees</option>
                            <option value="Donations" ${incomeData.source === 'Donations' ? 'selected' : ''}>Donations</option>
                            <option value="Grants" ${incomeData.source === 'Grants' ? 'selected' : ''}>Government Grants</option>
                            <option value="Fundraising" ${incomeData.source === 'Fundraising' ? 'selected' : ''}>Fundraising</option>
                            <option value="Rental" ${incomeData.source === 'Rental' ? 'selected' : ''}>Rental Income</option>
                            <option value="Library Fines" ${incomeData.source === 'Library Fines' ? 'selected' : ''}>Library Fines</option>
                            <option value="Other" ${incomeData.source === 'Other' ? 'selected' : ''}>Other</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">Amount (KES) *</label>
                        <input type="number" name="amount" class="form-control" step="0.01" min="0" value="${incomeData.amount}" required>
                    </div>
                </div>
                
                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px; margin-bottom: 16px;">
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">Income Date *</label>
                        <input type="date" name="income_date" class="form-control" value="${incomeData.income_date}" max="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label style="font-weight: 500; margin-bottom: 8px; display: block;">Term *</label>
                        <select name="term" class="form-control" required>
                            <option value="1" ${incomeData.term == 1 ? 'selected' : ''}>Term 1</option>
                            <option value="2" ${incomeData.term == 2 ? 'selected' : ''}>Term 2</option>
                            <option value="3" ${incomeData.term == 3 ? 'selected' : ''}>Term 3</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-group" style="margin-bottom: 16px;">
                    <label style="font-weight: 500; margin-bottom: 8px; display: block;">Description *</label>
                    <textarea name="description" class="form-control" rows="3" required>${incomeData.description}</textarea>
                </div>
                
                <div class="form-group" style="margin-bottom: 20px;">
                    <label style="font-weight: 500; margin-bottom: 8px; display: block;">Receipt/Reference Number</label>
                    <input type="text" name="reference" class="form-control" value="${incomeData.reference || ''}">
                </div>
                
                <div style="display: flex; gap: 10px; justify-content: flex-end;">
                    <button type="button" onclick="this.closest('.modal').remove()" class="btn" style="background: #9e9e9e; color: white;">
                        Cancel
                    </button>
                    <button type="submit" class="btn" style="background: #2e7d32; color: white;">
                        <span class="mi mi-save" style="font-size: 16px; vertical-align: middle;"></span>
                        Update Income
                    </button>
                </div>
            </form>
        </div>
    `;
    
    document.body.appendChild(modal);
}

// Print income report
function printIncomeReport() {
    const termFilter = document.getElementById('incomeTermFilter').value;
    const yearFilter = document.getElementById('incomeYearFilter').value;
    
    let url = 'reports/print_income_report.php?year=' + yearFilter;
    if (termFilter) {
        url += '&term=' + termFilter;
    }
    
    window.open(url, '_blank');
}

// Delete income
function deleteIncome(incomeId) {
    if (confirm('Are you sure you want to delete this income record?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete_income">
            <input type="hidden" name="income_id" value="${incomeId}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

// Initialize charts when Analysis tab is opened
document.addEventListener('DOMContentLoaded', function() {
    // Initialize charts after a short delay to ensure DOM is ready
    setTimeout(initializeCharts, 500);
});

// Payment API Config - Channel Type Selection
function selectChannelType(type) {
    document.getElementById('channel_type_input').value = type;
    
    // Update UI
    document.querySelectorAll('.channel-type-card').forEach(card => {
        card.style.borderColor = 'var(--mono-border)';
        card.style.background = 'var(--mono-surface)';
    });
    event.currentTarget.style.borderColor = 'var(--mono-border-strong)';
    event.currentTarget.style.background = 'var(--mono-surface-2)';
    
    // Show/hide fields based on type
    const bankFields = document.getElementById('bank-fields-section');
    const accountField = document.getElementById('account-number-field');
    const accountInput = accountField.querySelector('input');
    
    if (type === 'bank') {
        bankFields.style.display = 'block';
        accountInput.required = true;
    } else {
        bankFields.style.display = 'none';
        accountInput.required = false;
    }
    
    if (type === 'paybill') {
        accountField.style.display = 'block';
    } else if (type === 'till') {
        accountField.style.display = 'none';
    } else {
        accountField.style.display = 'block';
    }
}

</script>

<?php if ($finance_embed): ?>
<script>
// Report our height to the parent dashboard so the embedding frame can size itself.
(function () {
    if (window.parent === window) { return; }
    function post() {
        try {
            var doc = document.documentElement;
            var h = Math.max(doc.scrollHeight, document.body ? document.body.scrollHeight : 0);
            window.parent.postMessage({ type: 'sms-finance-height', height: h }, '*');
        } catch (e) {}
    }
    window.addEventListener('load', post);
    if (window.ResizeObserver) {
        try { new ResizeObserver(post).observe(document.documentElement); } catch (e) {}
    }
    setTimeout(post, 250);
    setTimeout(post, 1000);
})();
</script>
<?php echo '</body></html>'; endif; if (!$finance_embed) { include 'includes/footer.php'; } ?>
