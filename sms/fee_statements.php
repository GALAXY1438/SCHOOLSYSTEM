<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/fines_core.php';

requireLogin();
requireRole('parent');

$db = (new Database())->connect();

// Get parent information
$stmt = $db->prepare("SELECT id FROM parents WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$parent = $stmt->fetch();

if (!$parent) {
    die("Parent record not found");
}

// Get all children with fee information
$stmt = $db->prepare("
    SELECT s.*, c.class_name, c.grade_level
    FROM students s
    LEFT JOIN classes c ON s.class_id = c.id
    JOIN student_parents sp ON s.id = sp.student_id
    WHERE sp.parent_id = ? AND s.status = 'active'
");
$stmt->execute([$parent['id']]);
$children = $stmt->fetchAll(PDO::FETCH_ASSOC);

$current_year = getCurrentAcademicYear();
$current_term = getCurrentTerm();

$page_title = "Fee Statements";
$page_subtitle = "View fee balances and payment history";
include 'includes/parent_material_header.php';
?>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Roboto', sans-serif;
    background: #f5f5f5;
    padding-bottom: 70px;
}

.fees-container {
    padding: 24px;
    max-width: 1200px;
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

.student-fee-card {
    background: white;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
    margin-bottom: 24px;
    overflow: hidden;
}

.fee-header {
    background: linear-gradient(135deg, #ff6f00 0%, #ff9800 100%);
    color: white;
    padding: 20px 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
}

.action-btn:hover {
    background: rgba(255,255,255,0.3) !important;
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.2);
}

@media (max-width: 768px) {
    .fee-header {
        flex-direction: column;
        align-items: flex-start;
    }
    
    .fee-header > div:last-child {
        width: 100%;
        justify-content: flex-start;
    }
    
    .action-btn {
        font-size: 12px !important;
        padding: 6px 12px !important;
    }
    
    .action-btn .mi {
        font-size: 16px !important;
    }
}

.student-info h3 {
    font-size: 18px;
    font-weight: 500;
    margin-bottom: 4px;
}

.student-info p {
    font-size: 13px;
    opacity: 0.9;
}

.fee-summary {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 0;
    padding: 20px 24px;
    background: #fafafa;
    border-bottom: 1px solid #e0e0e0;
}

.summary-item {
    text-align: center;
    padding: 0 16px;
    border-right: 1px solid #e0e0e0;
}

.summary-item:last-child {
    border-right: none;
}

.summary-label {
    font-size: 11px;
    color: #5f6368;
    margin-bottom: 8px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.summary-value {
    font-size: 24px;
    font-weight: 500;
}

.summary-value.expected { color: #2196f3; }
.summary-value.paid { color: #4caf50; }
.summary-value.balance { color: #f44336; }

.payment-history {
    padding: 24px;
}

.payment-history h4 {
    font-size: 14px;
    font-weight: 500;
    color: #5f6368;
    margin-bottom: 16px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.payment-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px 0;
    border-bottom: 1px solid #f0f0f0;
}

.payment-item:last-child {
    border-bottom: none;
}

.payment-details {
    flex: 1;
}

.payment-date {
    font-size: 14px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 4px;
}

.payment-method {
    font-size: 13px;
    color: #5f6368;
}

.payment-amount {
    font-size: 16px;
    font-weight: 500;
    color: #4caf50;
}

.no-payments {
    text-align: center;
    padding: 40px 24px;
    color: #5f6368;
}

.no-records {
    text-align: center;
    padding: 60px 24px;
    color: #5f6368;
}

.no-records .mi {
    font-size: 64px;
    color: #dadce0;
    margin-bottom: 16px;
}

/* Mobile Bottom Navigation */
.mobile-bottom-nav {
    display: none;
    position: fixed;
    bottom: 0;
    left: 0;
    right: 0;
    background: white;
    box-shadow: 0 -2px 8px rgba(0,0,0,0.1);
    z-index: 1000;
}

.mobile-nav-items {
    display: flex;
    justify-content: space-around;
    padding: 8px 0;
}

.mobile-nav-item {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
    padding: 8px;
    text-decoration: none;
    color: #5f6368;
    font-size: 12px;
}

.mobile-nav-item.active {
    color: #ff9800;
}

.mobile-nav-item .mi {
    font-size: 24px;
}

@media (max-width: 768px) {
    .fees-container {
        padding: 16px;
    }
    
    .fee-summary {
        grid-template-columns: 1fr;
        gap: 16px;
    }
    
    .summary-item {
        border-right: none;
        border-bottom: 1px solid #e0e0e0;
        padding-bottom: 16px;
    }
    
    .summary-item:last-child {
        border-bottom: none;
        padding-bottom: 0;
    }
    
    .fee-header {
        flex-direction: column;
        gap: 12px;
        text-align: center;
    }
    
    .mobile-bottom-nav {
        display: block;
    }
}
</style>

<div class="fees-container">
    <a href="parent_dashboard" class="back-btn">
        <span class="mi mi-arrow_back"></span>
        Back to Dashboard
    </a>
    
    <?php if (empty($children)): ?>
        <div class="student-fee-card">
            <div class="no-records">
                <span class="mi mi-family_restroom"></span>
                <h3>No Children Found</h3>
                <p>Please contact the school to link your children to your account.</p>
            </div>
        </div>
    <?php else: ?>
        <?php foreach ($children as $child): ?>
            <?php
            // Get fee structure for this student (dynamic calculation with discounts)
            $stmt = $db->prepare("
                SELECT total_amount 
                FROM fee_structures 
                WHERE grade_id = (SELECT id FROM cbc_grades WHERE grade_name = ?)
                AND student_type = ?
                AND academic_year = ? AND term = ?
                LIMIT 1
            ");
            $stmt->execute([$child['grade_level'], $child['student_type'], $current_year, $current_term]);
            $fee_structure = $stmt->fetch(PDO::FETCH_ASSOC);
            $expected_amount = $fee_structure['total_amount'] ?? 0;
            
            // Get total payments
            $stmt = $db->prepare("
                SELECT COALESCE(SUM(amount_paid), 0) as total_paid
                FROM fee_payments
                WHERE student_id = ? AND academic_year = ? AND term = ?
            ");
            $stmt->execute([$child['id'], $current_year, $current_term]);
            $payment_data = $stmt->fetch(PDO::FETCH_ASSOC);
            $total_paid = $payment_data['total_paid'] ?? 0;
            
            // Get total discounts
            $stmt = $db->prepare("
                SELECT COALESCE(SUM(discount_value), 0) as total_discount
                FROM fee_discounts
                WHERE student_id = ? AND academic_year = ? AND term = ? AND is_active = 1
            ");
            $stmt->execute([$child['id'], $current_year, $current_term]);
            $discount_data = $stmt->fetch(PDO::FETCH_ASSOC);
            $total_discount = $discount_data['total_discount'] ?? 0;

            // Unpaid fines (disciplinary, property damage, library, ...) that
            // belong to this student. They are folded into the balance due.
            $fine_info  = fines_unpaid_for_student($db, (int)$child['id'], (string)$child['admission_number']);
            $fine_total = (float)$fine_info['total'];
            $child_fines = $fine_info['items'];

            // Previous balance carried forward into this term (if any)
            $stmt = $db->prepare("
                SELECT COALESCE(previous_balance, 0) AS previous_balance
                FROM student_fee_balances
                WHERE student_id = ? AND academic_year = ? AND term = ?
                LIMIT 1
            ");
            $stmt->execute([$child['id'], $current_year, $current_term]);
            $prev_row = $stmt->fetch(PDO::FETCH_ASSOC);
            $previous_balance = $prev_row ? (float)$prev_row['previous_balance'] : 0;

            // Calculate balance (expected - paid - discount + unpaid fines + carried forward)
            $balance = $expected_amount - $total_paid - $total_discount + $fine_total + $previous_balance;
            
            // Get active discounts for display
            $stmt = $db->prepare("
                SELECT discount_type, discount_value, reason
                FROM fee_discounts
                WHERE student_id = ? AND academic_year = ? AND term = ? AND is_active = 1
            ");
            $stmt->execute([$child['id'], $current_year, $current_term]);
            $active_discounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
            // Get payment history
            $stmt = $db->prepare("
                SELECT * FROM fee_payments
                WHERE student_id = ?
                ORDER BY payment_date DESC
                LIMIT 10
            ");
            $stmt->execute([$child['id']]);
            $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
            ?>
            
            <div class="student-fee-card">
                <div class="fee-header">
                    <div class="student-info">
                        <h3><?php echo htmlspecialchars($child['first_name'] . ' ' . $child['last_name']); ?></h3>
                        <p><?php echo htmlspecialchars($child['admission_number'] . ' - ' . $child['class_name']); ?></p>
                    </div>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <a href="download_fee_structure?student_id=<?php echo $child['id']; ?>&year=<?php echo $current_year; ?>&term=<?php echo $current_term; ?>" 
                           class="action-btn" 
                           style="display: flex; align-items: center; gap: 6px; padding: 8px 16px; background: rgba(255,255,255,0.2); border: 1px solid rgba(255,255,255,0.5); color: white; text-decoration: none; border-radius: 6px; font-size: 13px; font-weight: 500; transition: all 0.3s;">
                            <span class="mi mi-download" style="font-size: 18px;"></span>
                            Fee Structure
                        </a>
                        <a href="download_receipt?student_id=<?php echo $child['id']; ?>&year=<?php echo $current_year; ?>&term=<?php echo $current_term; ?>" 
                           class="action-btn" 
                           style="display: flex; align-items: center; gap: 6px; padding: 8px 16px; background: rgba(255,255,255,0.2); border: 1px solid rgba(255,255,255,0.5); color: white; text-decoration: none; border-radius: 6px; font-size: 13px; font-weight: 500; transition: all 0.3s;">
                            <span class="mi mi-receipt" style="font-size: 18px;"></span>
                            Receipt
                        </a>
                        <a href="pay_fees?student_id=<?php echo $child['id']; ?>" 
                           class="action-btn" 
                           style="display: flex; align-items: center; gap: 6px; padding: 8px 16px; background: #4caf50; border: 1px solid #4caf50; color: white; text-decoration: none; border-radius: 6px; font-size: 13px; font-weight: 500; transition: all 0.3s;">
                            <span class="mi mi-payment" style="font-size: 18px;"></span>
                            Pay Fees
                        </a>
                    </div>
                </div>
                
                <div class="fee-summary">
                    <?php if ($previous_balance > 0): ?>
                    <div class="summary-item" style="background: #fff3e0; border-left: 4px solid #f57c00;">
                        <div class="summary-label">Previous Balance (Carried Forward)</div>
                        <div class="summary-value" style="color: #f57c00;">KES <?php echo number_format($previous_balance, 2); ?></div>
                    </div>
                    <?php endif; ?>
                    <div class="summary-item">
                        <div class="summary-label">Current Term Fees</div>
                        <div class="summary-value expected">KES <?php echo number_format($expected_amount, 2); ?></div>
                    </div>
                    <div class="summary-item">
                        <div class="summary-label">Amount Paid</div>
                        <div class="summary-value paid">KES <?php echo number_format($total_paid, 2); ?></div>
                    </div>
                    <?php if ($total_discount > 0): ?>
                    <div class="summary-item" style="background: #e8f5e9; border-left: 4px solid #4caf50;">
                        <div class="summary-label">Discount Applied</div>
                        <div class="summary-value" style="color: #4caf50;">KES <?php echo number_format($total_discount, 2); ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if ($fine_total > 0): ?>
                    <div class="summary-item" style="background: #ffebee; border-left: 4px solid #f44336;">
                        <div class="summary-label">Unpaid Fines</div>
                        <div class="summary-value" style="color: #c62828;">KES <?php echo number_format($fine_total, 2); ?></div>
                    </div>
                    <?php endif; ?>
                    <div class="summary-item">
                        <div class="summary-label">Total Balance</div>
                        <div class="summary-value balance">KES <?php echo number_format($balance, 2); ?></div>
                        <?php if ($fine_total > 0): ?>
                        <div style="font-size: 11px; color: #5f6368; margin-top: 4px;">includes KES <?php echo number_format($fine_total, 2); ?> in fines</div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <?php if (!empty($active_discounts)): ?>
                <div style="padding: 20px 24px; background: #f1f8e9; border-bottom: 1px solid #e0e0e0;">
                    <h4 style="font-size: 14px; font-weight: 500; color: #558b2f; margin-bottom: 12px; display: flex; align-items: center; gap: 8px;">
                        <span class="mi mi-local_offer" style="font-size: 18px;"></span>
                        Active Discounts
                    </h4>
                    <?php foreach ($active_discounts as $discount): ?>
                    <div style="background: white; padding: 12px; border-radius: 6px; margin-bottom: 8px; border-left: 3px solid #4caf50;">
                        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                            <div>
                                <div style="font-size: 13px; color: #202124; font-weight: 500;">
                                    <?php echo $discount['discount_type'] === 'percentage' ? $discount['discount_value'] . '%' : 'KES ' . number_format($discount['discount_value'], 2); ?> Discount
                                </div>
                                <?php if (!empty($discount['reason'])): ?>
                                <div style="font-size: 12px; color: #5f6368; margin-top: 4px;">
                                    <?php echo htmlspecialchars($discount['reason']); ?>
                                </div>
                                <?php endif; ?>
                            </div>
                            <div style="font-size: 14px; font-weight: 500; color: #4caf50;">
                                -KES <?php echo number_format($discount['discount_value'], 2); ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <?php if (!empty($child_fines)): ?>
                <div style="padding: 20px 24px; background: #fff5f5; border-bottom: 1px solid #e0e0e0;">
                    <h4 style="font-size: 14px; font-weight: 500; color: #c62828; margin-bottom: 12px; display: flex; align-items: center; gap: 8px;">
                        <span class="mi mi-money_off" style="font-size: 18px;"></span>
                        Outstanding Fines
                    </h4>
                    <?php foreach ($child_fines as $fine): ?>
                    <div style="background: white; padding: 12px; border-radius: 6px; margin-bottom: 8px; border-left: 3px solid #f44336;">
                        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                            <div>
                                <div style="font-size: 13px; color: #202124; font-weight: 500;">
                                    <?php echo htmlspecialchars($fine['type']); ?> fine
                                </div>
                                <?php if (!empty($fine['description'])): ?>
                                <div style="font-size: 12px; color: #5f6368; margin-top: 4px;">
                                    <?php echo htmlspecialchars($fine['description']); ?>
                                </div>
                                <?php endif; ?>
                                <?php if (!empty($fine['date'])): ?>
                                <div style="font-size: 12px; color: #5f6368; margin-top: 2px;">
                                    Date: <?php echo date('M j, Y', strtotime($fine['date'])); ?>
                                </div>
                                <?php endif; ?>
                            </div>
                            <div style="font-size: 14px; font-weight: 500; color: #c62828;">
                                KES <?php echo number_format($fine['amount'], 2); ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <p style="font-size: 12px; color: #5f6368; margin-top: 8px; line-height: 1.5;">
                        Fines are settled at the school finance office and are already included in the Total Balance above.
                    </p>
                </div>
                <?php endif; ?>
                
                <?php
                // Get payment methods from school settings
                $stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
                $school_settings = $stmt->fetch(PDO::FETCH_ASSOC);
                
                $has_mpesa = !empty($school_settings['payment_paybill']) || !empty($school_settings['payment_till_number']);
                $has_bank = !empty($school_settings['bank_name']) || !empty($school_settings['bank_account_number']);
                ?>
                
                <?php if ($has_mpesa || $has_bank): ?>
                <div style="margin: 24px 0;">
                    <h4 style="font-size: 16px; font-weight: 500; margin-bottom: 16px; color: #202124;">Payment Methods</h4>
                    
                    <?php if ($has_mpesa): ?>
                    <div style="background: #e8f5e9; border-left: 4px solid #2e7d32; padding: 16px; border-radius: 8px; margin-bottom: 16px;">
                        <h5 style="margin: 0 0 12px 0; font-size: 15px; font-weight: 600; color: #2e7d32; display: flex; align-items: center; gap: 8px;">
                            <span class="mi mi-phone_android" style="font-size: 20px;"></span>
                            M-Pesa Payment
                        </h5>
                        
                        <?php if (!empty($school_settings['payment_paybill'])): ?>
                        <p style="margin-bottom: 8px; font-size: 13px; color: #202124;">
                            <strong>Paybill Number:</strong> <span style="font-family: monospace; background: white; padding: 3px 8px; border-radius: 4px; font-size: 14px;"><?php echo htmlspecialchars($school_settings['payment_paybill']); ?></span>
                        </p>
                        <?php endif; ?>
                        
                        <?php if (!empty($school_settings['payment_account_number'])): ?>
                        <p style="margin-bottom: 8px; font-size: 13px; color: #202124;">
                            <strong>Account Number:</strong> <?php echo htmlspecialchars($school_settings['payment_account_number']); ?>
                        </p>
                        <?php endif; ?>
                        
                        <?php if (!empty($school_settings['payment_till_number'])): ?>
                        <p style="margin-bottom: 8px; font-size: 13px; color: #202124;">
                            <strong>Till Number:</strong> <span style="font-family: monospace; background: white; padding: 3px 8px; border-radius: 4px; font-size: 14px;"><?php echo htmlspecialchars($school_settings['payment_till_number']); ?></span>
                        </p>
                        <?php endif; ?>
                        
                        <?php if (!empty($school_settings['payment_instructions'])): ?>
                        <div style="margin-top: 12px; padding-top: 12px; border-top: 1px solid rgba(46, 125, 50, 0.2);">
                            <p style="font-size: 12px; color: #5f6368; line-height: 1.5; white-space: pre-line;">
                                <?php echo htmlspecialchars($school_settings['payment_instructions']); ?>
                            </p>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    
                    <?php if ($has_bank): ?>
                    <div style="background: #e3f2fd; border-left: 4px solid #1976d2; padding: 16px; border-radius: 8px;">
                        <h5 style="margin: 0 0 12px 0; font-size: 15px; font-weight: 600; color: #1976d2; display: flex; align-items: center; gap: 8px;">
                            <span class="mi mi-account_balance" style="font-size: 20px;"></span>
                            Bank Payment
                        </h5>
                        
                        <?php if (!empty($school_settings['bank_name'])): ?>
                        <p style="margin-bottom: 8px; font-size: 13px; color: #202124;">
                            <strong>Bank Name:</strong> <?php echo htmlspecialchars($school_settings['bank_name']); ?>
                        </p>
                        <?php endif; ?>
                        
                        <?php if (!empty($school_settings['bank_account_number'])): ?>
                        <p style="margin-bottom: 8px; font-size: 13px; color: #202124;">
                            <strong>Account Number:</strong> <span style="font-family: monospace; background: white; padding: 3px 8px; border-radius: 4px; font-size: 14px;"><?php echo htmlspecialchars($school_settings['bank_account_number']); ?></span>
                        </p>
                        <?php endif; ?>
                        
                        <?php if (!empty($school_settings['bank_account_name'])): ?>
                        <p style="margin-bottom: 8px; font-size: 13px; color: #202124;">
                            <strong>Account Name:</strong> <?php echo htmlspecialchars($school_settings['bank_account_name']); ?>
                        </p>
                        <?php endif; ?>
                        
                        <?php if (!empty($school_settings['bank_branch'])): ?>
                        <p style="margin-bottom: 8px; font-size: 13px; color: #202124;">
                            <strong>Branch:</strong> <?php echo htmlspecialchars($school_settings['bank_branch']); ?>
                        </p>
                        <?php endif; ?>
                        
                        <?php if (!empty($school_settings['bank_swift_code'])): ?>
                        <p style="margin-bottom: 8px; font-size: 13px; color: #202124;">
                            <strong>SWIFT Code:</strong> <span style="font-family: monospace; background: white; padding: 3px 8px; border-radius: 4px; font-size: 14px;"><?php echo htmlspecialchars($school_settings['bank_swift_code']); ?></span>
                        </p>
                        <?php endif; ?>
                        
                        <?php if (!empty($school_settings['bank_instructions'])): ?>
                        <div style="margin-top: 12px; padding-top: 12px; border-top: 1px solid rgba(25, 118, 210, 0.2);">
                            <p style="font-size: 12px; color: #5f6368; line-height: 1.5; white-space: pre-line;">
                                <?php echo htmlspecialchars($school_settings['bank_instructions']); ?>
                            </p>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
                <div class="payment-history">
                    <h4>Payment History</h4>
                    <?php if (empty($payments)): ?>
                        <div class="no-payments">
                            <span class="mi mi-receipt_long" style="font-size: 48px; color: #dadce0;"></span>
                            <p>No payment records found</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($payments as $payment): ?>
                            <div class="payment-item">
                                <div class="payment-details">
                                    <div class="payment-date">
                                        <?php echo date('F j, Y', strtotime($payment['payment_date'])); ?>
                                    </div>
                                    <div class="payment-method">
                                        <?php echo htmlspecialchars($payment['payment_method']); ?>
                                        <?php if (!empty($payment['transaction_ref'])): ?>
                                            - Ref: <?php echo htmlspecialchars($payment['transaction_ref']); ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="payment-amount">
                                    KES <?php echo number_format($payment['amount_paid'], 2); ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Mobile Bottom Navigation -->
<div class="mobile-bottom-nav">
    <div class="mobile-nav-items">
        <a href="parent_dashboard" class="mobile-nav-item">
            <span class="mi mi-home"></span>
            <span>Home</span>
        </a>
        <a href="parent_view_results?student_id=<?php echo $children[0]['id'] ?? 0; ?>" class="mobile-nav-item">
            <span class="mi mi-assessment"></span>
            <span>Results</span>
        </a>
        <a href="all_attendance" class="mobile-nav-item">
            <span class="mi mi-how_to_reg"></span>
            <span>Attendance</span>
        </a>
        <a href="fee_statements" class="mobile-nav-item active">
            <span class="mi mi-receipt"></span>
            <span>Fees</span>
        </a>
        <a href="profile" class="mobile-nav-item">
            <span class="mi mi-person"></span>
            <span>Profile</span>
        </a>
    </div>
</div>

<?php include 'includes/parent_bottom_nav.php'; ?>

</body>
</html>
