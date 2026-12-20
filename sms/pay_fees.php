<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/fines_core.php';

requireLogin();
requireRole('parent');

$db = (new Database())->connect();

$student_id = (int)$_GET['student_id'];

// Verify parent has access to this student
$stmt = $db->prepare("
    SELECT s.*, c.class_name, c.grade_level, p.id as parent_id
    FROM students s
    LEFT JOIN classes c ON s.class_id = c.id
    JOIN student_parents sp ON s.id = sp.student_id
    JOIN parents p ON sp.parent_id = p.id
    WHERE s.id = ? AND p.user_id = ?
");
$stmt->execute([$student_id, $_SESSION['user_id']]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    die("Access denied");
}

$current_year = getCurrentAcademicYear();
$current_term = getCurrentTerm();

// Get fee balance
$stmt = $db->prepare("
    SELECT * FROM student_fee_balances
    WHERE student_id = ? AND academic_year = ? AND term = ?
");
$stmt->execute([$student_id, $current_year, $current_term]);
$balance = $stmt->fetch(PDO::FETCH_ASSOC);

// Unpaid fines (disciplinary, property damage, library, ...) are part of what
// the parent owes, so fold them into the balance due.
$fine_info   = fines_unpaid_for_student($db, (int)$student_id, (string)$student['admission_number']);
$fine_total  = (float)$fine_info['total'];
$balance_due = (float)($balance['balance'] ?? 0) + $fine_total;

// Get school payment settings
$stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
$school = $stmt->fetch(PDO::FETCH_ASSOC);

$page_title = "Pay School Fees";
$page_subtitle = "Make a payment for " . $student['first_name'] . ' ' . $student['last_name'];
include 'includes/parent_material_header.php';
?>

<style>
body {
    font-family: 'Roboto', sans-serif;
    background: #f5f5f5;
    padding-bottom: 70px;
}

.payment-container {
    padding: 24px;
    max-width: 800px;
    margin: 0 auto;
}

.back-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 16px;
    background: white;
    border: none;
    border-radius: 4px;
    text-decoration: none;
    color: #5f6368;
    font-size: 14px;
    font-weight: 500;
    margin-bottom: 24px;
    box-shadow: 0 1px 2px rgba(0,0,0,0.1);
}

.payment-card {
    background: white;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
    margin-bottom: 24px;
    overflow: hidden;
}

.card-header {
    background: linear-gradient(135deg, #4caf50 0%, #388e3c 100%);
    color: white;
    padding: 20px 24px;
}

.card-header h2 {
    font-size: 20px;
    font-weight: 500;
    margin: 0 0 8px 0;
}

.card-header p {
    font-size: 14px;
    opacity: 0.9;
    margin: 0;
}

.card-body {
    padding: 24px;
}

.balance-summary {
    background: #fff3e0;
    border-left: 4px solid #ff9800;
    padding: 16px;
    border-radius: 8px;
    margin-bottom: 24px;
}

.balance-row {
    display: flex;
    justify-content: space-between;
    margin-bottom: 8px;
    font-size: 15px;
}

.balance-row.total {
    font-weight: bold;
    font-size: 18px;
    padding-top: 8px;
    border-top: 2px solid #ff9800;
    margin-top: 8px;
}

.payment-methods {
    margin: 24px 0;
}

.payment-method-card {
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 16px;
    cursor: pointer;
    transition: all 0.3s;
}

.payment-method-card:hover {
    border-color: #4caf50;
    background: #f1f8f4;
}

.payment-method-card.selected {
    border-color: #4caf50;
    background: #e8f5e9;
}

.payment-method-header {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 12px;
}

.payment-method-header h3 {
    font-size: 16px;
    font-weight: 500;
    margin: 0;
}

.payment-details {
    font-size: 13px;
    color: #5f6368;
    line-height: 1.6;
}

.payment-details strong {
    color: #202124;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    font-weight: 500;
    margin-bottom: 8px;
    color: #202124;
}

.form-control {
    width: 100%;
    padding: 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
}

.form-control:focus {
    outline: none;
    border-color: #4caf50;
}

.btn-primary {
    background: #4caf50;
    color: white;
    border: none;
    padding: 14px 28px;
    border-radius: 6px;
    font-size: 15px;
    font-weight: 500;
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 8px;
    justify-content: center;
    width: 100%;
    transition: all 0.3s;
}

.btn-primary:hover {
    background: #388e3c;
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.2);
}

.alert {
    padding: 12px 16px;
    border-radius: 6px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.alert-info {
    background: #e3f2fd;
    color: #1976d2;
    border-left: 4px solid #1976d2;
}
</style>

<div class="payment-container">
    <a href="fee_statements" class="back-btn">
        <span class="mi mi-arrow_back"></span>
        Back to Fee Statements
    </a>
    
    <div class="payment-card">
        <div class="card-header">
            <h2>Pay School Fees</h2>
            <p><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?> - <?php echo htmlspecialchars($student['admission_number']); ?></p>
        </div>
        
        <div class="card-body">
            <div class="balance-summary">
                <h3 style="margin: 0 0 12px 0; font-size: 16px;">Fee Balance</h3>
                <div class="balance-row">
                    <span>Total Fees:</span>
                    <span>KES <?php echo number_format($balance['total_fees'] ?? 0, 2); ?></span>
                </div>
                <div class="balance-row">
                    <span>Amount Paid:</span>
                    <span>KES <?php echo number_format($balance['amount_paid'] ?? 0, 2); ?></span>
                </div>
                <?php if ($fine_total > 0): ?>
                <div class="balance-row" style="color: #c62828;">
                    <span>Unpaid Fines:</span>
                    <span>KES <?php echo number_format($fine_total, 2); ?></span>
                </div>
                <?php endif; ?>
                <div class="balance-row total">
                    <span>Balance Due:</span>
                    <span>KES <?php echo number_format($balance_due, 2); ?></span>
                </div>
            </div>
            
            <div class="alert alert-info">
                <span class="mi mi-info"></span>
                <span>Select a payment method below to proceed with payment</span>
            </div>
            
            <div class="payment-methods">
                <h3 style="margin: 0 0 16px 0; font-size: 16px;">Select Payment Method</h3>
                
                <?php if (!empty($school['payment_paybill']) || !empty($school['payment_till_number'])): ?>
                <div class="payment-method-card" onclick="selectPaymentMethod('mpesa')">
                    <div class="payment-method-header">
                        <span class="mi mi-phone_android" style="font-size: 28px; color: #2e7d32;"></span>
                        <h3>M-Pesa Payment</h3>
                    </div>
                    <div class="payment-details">
                        <?php if (!empty($school['payment_paybill'])): ?>
                        <p><strong>Paybill:</strong> <?php echo htmlspecialchars($school['payment_paybill']); ?></p>
                        <?php endif; ?>
                        <?php if (!empty($school['payment_account_number'])): ?>
                        <p><strong>Account Number:</strong> <?php echo htmlspecialchars($school['payment_account_number']); ?></p>
                        <?php endif; ?>
                        <?php if (!empty($school['payment_till_number'])): ?>
                        <p><strong>Till Number:</strong> <?php echo htmlspecialchars($school['payment_till_number']); ?></p>
                        <?php endif; ?>
                        <?php if (!empty($school['payment_instructions'])): ?>
                        <p style="margin-top: 8px; white-space: pre-line;"><?php echo htmlspecialchars($school['payment_instructions']); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php if (!empty($school['bank_name']) || !empty($school['bank_account_number'])): ?>
                <div class="payment-method-card" onclick="selectPaymentMethod('bank')">
                    <div class="payment-method-header">
                        <span class="mi mi-account_balance" style="font-size: 28px; color: #1976d2;"></span>
                        <h3>Bank Transfer</h3>
                    </div>
                    <div class="payment-details">
                        <?php if (!empty($school['bank_name'])): ?>
                        <p><strong>Bank:</strong> <?php echo htmlspecialchars($school['bank_name']); ?></p>
                        <?php endif; ?>
                        <?php if (!empty($school['bank_account_number'])): ?>
                        <p><strong>Account Number:</strong> <?php echo htmlspecialchars($school['bank_account_number']); ?></p>
                        <?php endif; ?>
                        <?php if (!empty($school['bank_account_name'])): ?>
                        <p><strong>Account Name:</strong> <?php echo htmlspecialchars($school['bank_account_name']); ?></p>
                        <?php endif; ?>
                        <?php if (!empty($school['bank_branch'])): ?>
                        <p><strong>Branch:</strong> <?php echo htmlspecialchars($school['bank_branch']); ?></p>
                        <?php endif; ?>
                        <?php if (!empty($school['bank_instructions'])): ?>
                        <p style="margin-top: 8px; white-space: pre-line;"><?php echo htmlspecialchars($school['bank_instructions']); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            
            <form method="POST" action="process_payment" style="margin-top: 24px;">
                <input type="hidden" name="student_id" value="<?php echo $student_id; ?>">
                <input type="hidden" name="academic_year" value="<?php echo $current_year; ?>">
                <input type="hidden" name="term" value="<?php echo $current_term; ?>">
                <input type="hidden" name="payment_method" id="payment_method" value="">
                
                <div class="form-group">
                    <label>Amount to Pay (KES)</label>
                    <input type="number" name="amount" class="form-control" step="0.01" min="1" 
                           placeholder="Enter amount" required>
                </div>
                
                <div class="form-group">
                    <label>Transaction Reference (Optional)</label>
                    <input type="text" name="transaction_ref" class="form-control" 
                           placeholder="e.g., M-Pesa code or bank reference">
                </div>
                
                <button type="submit" class="btn-primary">
                    <span class="mi mi-payment"></span>
                    Submit Payment
                </button>
            </form>
        </div>
    </div>
</div>

<script>
function selectPaymentMethod(method) {
    // Remove selected class from all cards
    document.querySelectorAll('.payment-method-card').forEach(card => {
        card.classList.remove('selected');
    });
    
    // Add selected class to clicked card
    event.currentTarget.classList.add('selected');
    
    // Set payment method value
    document.getElementById('payment_method').value = method;
}
</script>

<!-- Mobile Bottom Navigation -->
<div class="mobile-nav">
    <a href="parent_dashboard" class="mobile-nav-item">
        <span class="mi mi-dashboard"></span>
        <span>Dashboard</span>
    </a>
    <a href="parent_attendance" class="mobile-nav-item">
        <span class="mi mi-event_available"></span>
        <span>Attendance</span>
    </a>
    <a href="fee_statements" class="mobile-nav-item active">
        <span class="mi mi-receipt"></span>
        <span>Fees</span>
    </a>
    <a href="parent_chat" class="mobile-nav-item">
        <span class="mi mi-chat"></span>
        <span>Chat</span>
    </a>
</div>

<style>
.mobile-nav {
    position: fixed;
    bottom: 0;
    left: 0;
    right: 0;
    background: white;
    display: flex;
    justify-content: space-around;
    padding: 8px 0;
    box-shadow: 0 -2px 10px rgba(0,0,0,0.1);
    z-index: 9999;
}

.mobile-nav-item {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-decoration: none;
    color: #5f6368;
    font-size: 12px;
    padding: 4px 12px;
    transition: color 0.3s;
}

.mobile-nav-item.active {
    color: #ff9800;
}

.mobile-nav-item .mi {
    font-size: 24px;
    margin-bottom: 4px;
}

@media (min-width: 769px) {
    .mobile-nav {
        display: none;
    }
}
</style>

</body>
</html>
