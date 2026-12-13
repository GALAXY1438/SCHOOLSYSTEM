<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';
$selected_package = null;

// Handle package selection
if (isset($_GET['package'])) {
    $selected_package = $_GET['package'];
}

// Handle payment submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['payment_method'])) {
    $package = $_POST['package'];
    $payment_method = $_POST['payment_method'];
    $phone_number = isset($_POST['phone_number']) ? sanitize($_POST['phone_number']) : '';
    
    $amount = 0;
    $credits = 0;
    
    switch ($package) {
        case 'bronze':
            $amount = 1000;
            $credits = 1000;
            break;
        case 'silver':
            $amount = 2500;
            $credits = 2500;
            break;
        case 'gold':
            $amount = 5000;
            $credits = 5000;
            break;
    }
    
    if ($payment_method == 'mpesa_stk' && empty($phone_number)) {
        $message = "Please enter your M-Pesa phone number";
        $message_type = 'error';
        $selected_package = $package;
    } else {
        // Here you would integrate with payment gateway
        if ($payment_method == 'mpesa_stk') {
            $message = "STK Push will be sent to " . htmlspecialchars($phone_number) . " for KES " . number_format($amount) . ". Payment integration coming soon!";
        } else {
            $message = "Please pay KES " . number_format($amount) . " to Paybill 247247, Account: 1720186277099. Payment verification coming soon!";
        }
        $message_type = 'info';
    }
}

$page_title = "Recharge SMS Credits";
include 'includes/header.php';
?>

<style>
.recharge-page {
    background: #f5f5f5;
    min-height: 100vh;
    padding: 24px;
}

.page-header {
    background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
    padding: 32px 24px;
    color: white;
    border-radius: 8px;
    margin-bottom: 32px;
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

.packages-container {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
    gap: 24px;
    max-width: 1200px;
    margin: 0 auto;
}

.package-card {
    background: white;
    border-radius: 12px;
    padding: 32px 24px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    transition: all 0.3s;
    position: relative;
    overflow: hidden;
}

.package-card:hover {
    transform: translateY(-8px);
    box-shadow: 0 8px 24px rgba(0,0,0,0.15);
}

.package-card.bronze {
    border-top: 4px solid #cd7f32;
}

.package-card.silver {
    border-top: 4px solid #c0c0c0;
}

.package-card.gold {
    border-top: 4px solid #ffd700;
}

.package-badge {
    position: absolute;
    top: 16px;
    right: 16px;
    padding: 6px 16px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.package-card.bronze .package-badge {
    background: #cd7f3220;
    color: #cd7f32;
}

.package-card.silver .package-badge {
    background: #c0c0c020;
    color: #808080;
}

.package-card.gold .package-badge {
    background: #ffd70020;
    color: #daa520;
}

.package-icon {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 20px auto;
    font-size: 40px;
}

.package-card.bronze .package-icon {
    background: linear-gradient(135deg, #cd7f32 0%, #b8732d 100%);
    color: white;
}

.package-card.silver .package-icon {
    background: linear-gradient(135deg, #c0c0c0 0%, #a8a8a8 100%);
    color: white;
}

.package-card.gold .package-icon {
    background: linear-gradient(135deg, #ffd700 0%, #daa520 100%);
    color: white;
}

.package-name {
    font-size: 24px;
    font-weight: 600;
    text-align: center;
    margin: 0 0 8px 0;
    color: #202124;
}

.package-price {
    text-align: center;
    margin-bottom: 24px;
}

.price-amount {
    font-size: 48px;
    font-weight: 700;
    color: #1976d2;
    line-height: 1;
}

.price-currency {
    font-size: 20px;
    color: #5f6368;
    vertical-align: super;
}

.price-label {
    font-size: 14px;
    color: #5f6368;
    margin-top: 8px;
}

.package-credits {
    text-align: center;
    padding: 16px;
    background: #e3f2fd;
    border-radius: 8px;
    margin-bottom: 24px;
}

.credits-amount {
    font-size: 32px;
    font-weight: 600;
    color: #1976d2;
}

.credits-label {
    font-size: 14px;
    color: #5f6368;
    margin-top: 4px;
}

.package-features {
    list-style: none;
    padding: 0;
    margin: 0 0 24px 0;
}

.package-features li {
    padding: 12px 0;
    border-bottom: 1px solid #f0f0f0;
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 14px;
    color: #5f6368;
}

.package-features li:last-child {
    border-bottom: none;
}

.package-features .material-icons {
    color: #4caf50;
    font-size: 20px;
}

.select-btn {
    width: 100%;
    padding: 14px 24px;
    border: none;
    border-radius: 8px;
    font-size: 16px;
    font-weight: 600;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    transition: all 0.3s;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.package-card.bronze .select-btn {
    background: linear-gradient(135deg, #cd7f32 0%, #b8732d 100%);
    color: white;
}

.package-card.silver .select-btn {
    background: linear-gradient(135deg, #c0c0c0 0%, #a8a8a8 100%);
    color: white;
}

.package-card.gold .select-btn {
    background: linear-gradient(135deg, #ffd700 0%, #daa520 100%);
    color: #333;
}

.select-btn:hover {
    transform: scale(1.02);
    box-shadow: 0 4px 12px rgba(0,0,0,0.2);
}

.alert {
    padding: 16px 24px;
    border-radius: 8px;
    margin-bottom: 24px;
    display: flex;
    align-items: center;
    gap: 12px;
    max-width: 1200px;
    margin-left: auto;
    margin-right: auto;
}

.alert-info {
    background: #e3f2fd;
    color: #1976d2;
    border-left: 4px solid #1976d2;
}

.alert-success {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 4px solid #4caf50;
}

.payment-modal {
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
    padding: 20px;
}

.payment-modal.active {
    display: flex;
}

.payment-modal-content {
    background: white;
    border-radius: 12px;
    max-width: 500px;
    width: 100%;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: 0 8px 32px rgba(0,0,0,0.2);
}

.payment-modal-header {
    padding: 24px;
    border-bottom: 1px solid #e0e0e0;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.payment-modal-title {
    font-size: 20px;
    font-weight: 600;
    color: #202124;
    margin: 0;
}

.close-modal {
    background: none;
    border: none;
    cursor: pointer;
    padding: 8px;
    border-radius: 50%;
    transition: all 0.2s;
}

.close-modal:hover {
    background: #f5f5f5;
}

.payment-modal-body {
    padding: 24px;
}

.package-summary {
    background: #e3f2fd;
    padding: 16px;
    border-radius: 8px;
    margin-bottom: 24px;
}

.summary-row {
    display: flex;
    justify-content: space-between;
    margin-bottom: 8px;
    font-size: 14px;
}

.summary-row:last-child {
    margin-bottom: 0;
    padding-top: 8px;
    border-top: 1px solid #1976d2;
    font-weight: 600;
    font-size: 16px;
}

.payment-methods {
    margin-bottom: 24px;
}

.payment-method-option {
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    padding: 16px;
    margin-bottom: 12px;
    cursor: pointer;
    transition: all 0.2s;
    display: flex;
    align-items: center;
    gap: 12px;
}

.payment-method-option:hover {
    border-color: #1976d2;
    background: #f8f9fa;
}

.payment-method-option.selected {
    border-color: #1976d2;
    background: #e3f2fd;
}

.payment-method-radio {
    width: 20px;
    height: 20px;
    cursor: pointer;
}

.payment-method-info {
    flex: 1;
}

.payment-method-name {
    font-weight: 600;
    color: #202124;
    margin-bottom: 4px;
}

.payment-method-desc {
    font-size: 13px;
    color: #5f6368;
}

.phone-input-group {
    display: none;
    margin-top: 16px;
}

.phone-input-group.active {
    display: block;
}

.form-group {
    margin-bottom: 16px;
}

.form-group label {
    display: block;
    font-weight: 500;
    color: #202124;
    margin-bottom: 8px;
    font-size: 14px;
}

.form-control {
    width: 100%;
    padding: 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    transition: all 0.2s;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.2);
}

.paybill-info {
    display: none;
    background: #fff3e0;
    padding: 16px;
    border-radius: 8px;
    border-left: 4px solid #f57c00;
    margin-top: 16px;
}

.paybill-info.active {
    display: block;
}

.paybill-detail {
    display: flex;
    justify-content: space-between;
    margin-bottom: 8px;
    font-size: 14px;
}

.paybill-detail:last-child {
    margin-bottom: 0;
}

.paybill-label {
    color: #5f6368;
}

.paybill-value {
    font-weight: 600;
    color: #202124;
}

.payment-actions {
    display: flex;
    gap: 12px;
    margin-top: 24px;
}

.btn-cancel {
    flex: 1;
    padding: 12px 24px;
    border: 1px solid #dadce0;
    background: white;
    color: #5f6368;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
}

.btn-cancel:hover {
    background: #f8f9fa;
}

.btn-pay {
    flex: 2;
    padding: 12px 24px;
    border: none;
    background: #1976d2;
    color: white;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}

.btn-pay:hover {
    background: #1565c0;
    box-shadow: 0 4px 12px rgba(25, 118, 210, 0.3);
}

.btn-pay:disabled {
    background: #e0e0e0;
    color: #9e9e9e;
    cursor: not-allowed;
}

@media (max-width: 768px) {
    .recharge-page {
        padding: 16px;
    }
    
    .packages-container {
        grid-template-columns: 1fr;
    }
    
    .payment-modal-content {
        margin: 20px;
    }
}

/* Compact monochrome layout */
.recharge-page { background: var(--mono-bg) !important; padding: 0 !important; }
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
.packages-container { grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)) !important; gap: 10px !important; }
.package-card {
    background: var(--mono-surface) !important;
    border: 1px solid var(--mono-border) !important;
    border-top-width: 1px !important;
    border-radius: 10px !important;
    padding: 16px !important;
    box-shadow: none !important;
}
.package-card:hover { transform: none !important; box-shadow: none !important; border-color: var(--mono-border-strong) !important; }
.package-card.gold { border-color: var(--mono-border-strong) !important; }
.package-card.bronze { border-style: dashed !important; }
.package-icon,
.package-card.bronze .package-icon,
.package-card.silver .package-icon,
.package-card.gold .package-icon {
    width: 40px !important;
    height: 40px !important;
    border-radius: 10px !important;
    background: var(--mono-surface-2) !important;
    background-image: none !important;
    color: var(--mono-text) !important;
    font-size: 22px !important;
    margin: 0 0 10px !important;
}
.package-card.gold .package-icon { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; }
.package-badge,
.package-card.bronze .package-badge,
.package-card.silver .package-badge,
.package-card.gold .package-badge {
    top: 12px !important;
    right: 12px !important;
    padding: 2px 8px !important;
    border-radius: 999px !important;
    font-size: 9.5px !important;
    background: var(--mono-surface-2) !important;
    color: var(--mono-muted) !important;
    border: 1px solid var(--mono-border) !important;
}
.package-name { font-size: 14px !important; font-weight: 600 !important; text-align: left !important; color: var(--mono-text) !important; margin: 0 0 4px !important; }
.package-price { text-align: left !important; margin-bottom: 12px !important; }
.price-amount { font-size: 26px !important; font-weight: 600 !important; color: var(--mono-text) !important; }
.price-currency { font-size: 13px !important; color: var(--mono-muted) !important; }
.select-btn,
.package-card.bronze .select-btn,
.package-card.silver .select-btn,
.package-card.gold .select-btn {
    height: 30px !important;
    background: var(--mono-surface) !important;
    background-image: none !important;
    color: var(--mono-text) !important;
    border: 1px solid var(--mono-border-strong) !important;
    border-radius: 6px !important;
    font-size: 12px !important;
    font-weight: 500 !important;
    letter-spacing: 0 !important;
}
.select-btn:hover { transform: none !important; box-shadow: none !important; background: var(--mono-hover) !important; }
.package-card.gold .select-btn { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; }
.alert { padding: 10px 12px !important; border-radius: 6px !important; font-size: 12.5px !important; margin-bottom: 14px !important; }
.select-btn { padding: 0 14px !important; }
.payment-modal { background: rgba(0,0,0,.45) !important; }
.payment-modal-content {
    background: var(--mono-surface) !important;
    border-radius: 10px !important;
    box-shadow: none !important;
    border: 1px solid var(--mono-border) !important;
}
.payment-modal-header { padding: 12px 14px !important; border-bottom: 1px solid var(--mono-border) !important; }
.payment-modal-title { font-size: 14px !important; font-weight: 600 !important; color: var(--mono-text) !important; }
.close-modal { width: 28px !important; height: 28px !important; padding: 0 !important; border-radius: 6px !important; color: var(--mono-text) !important; }
.close-modal:hover { background: var(--mono-hover) !important; }
.payment-modal-body { padding: 14px !important; }
.package-summary { background: var(--mono-surface-2) !important; padding: 12px !important; border-radius: 8px !important; margin-bottom: 14px !important; }
.summary-row { font-size: 12.5px !important; margin-bottom: 6px !important; }
.summary-row:last-child { border-top-color: var(--mono-border) !important; font-size: 13px !important; }
</style>

<div class="recharge-page">
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <span class="material-icons"><?php echo $message_type == 'success' ? 'check_circle' : 'info'; ?></span>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>

    <div class="page-header">
        <h1 class="page-title">Recharge SMS Credits</h1>
        <p class="page-subtitle">Choose a package that fits your communication needs</p>
    </div>

    <div class="packages-container">
        <!-- Bronze Package -->
        <div class="package-card bronze">
            <span class="package-badge">Starter</span>
            
            <div class="package-icon">
                <span class="material-icons" style="font-size: 40px;">workspace_premium</span>
            </div>
            
            <h2 class="package-name">Bronze</h2>
            
            <div class="package-price">
                <div>
                    <span class="price-currency">KES</span>
                    <span class="price-amount">1,000</span>
                </div>
                <div class="price-label">One-time payment</div>
            </div>
            
            <div class="package-credits">
                <div class="credits-amount">1,000</div>
                <div class="credits-label">SMS Credits</div>
            </div>
            
            <ul class="package-features">
                <li>
                    <span class="material-icons">check_circle</span>
                    <span>1,000 SMS messages</span>
                </li>
                <li>
                    <span class="material-icons">check_circle</span>
                    <span>Bulk messaging support</span>
                </li>
                <li>
                    <span class="material-icons">check_circle</span>
                    <span>Basic delivery reports</span>
                </li>
                <li>
                    <span class="material-icons">check_circle</span>
                    <span>Email support</span>
                </li>
                <li>
                    <span class="material-icons">check_circle</span>
                    <span>Valid for 6 months</span>
                </li>
            </ul>
            
            <button type="button" onclick="openPaymentModal('bronze', 1000, 1000)" class="select-btn">
                <span class="material-icons">shopping_cart</span>
                Select Bronze
            </button>
        </div>

        <!-- Silver Package -->
        <div class="package-card silver">
            <span class="package-badge">Popular</span>
            
            <div class="package-icon">
                <span class="material-icons" style="font-size: 40px;">stars</span>
            </div>
            
            <h2 class="package-name">Silver</h2>
            
            <div class="package-price">
                <div>
                    <span class="price-currency">KES</span>
                    <span class="price-amount">2,500</span>
                </div>
                <div class="price-label">One-time payment</div>
            </div>
            
            <div class="package-credits">
                <div class="credits-amount">2,500</div>
                <div class="credits-label">SMS Credits</div>
            </div>
            
            <ul class="package-features">
                <li>
                    <span class="material-icons">check_circle</span>
                    <span>2,500 SMS messages</span>
                </li>
                <li>
                    <span class="material-icons">check_circle</span>
                    <span>Bulk messaging support</span>
                </li>
                <li>
                    <span class="material-icons">check_circle</span>
                    <span>Advanced delivery reports</span>
                </li>
                <li>
                    <span class="material-icons">check_circle</span>
                    <span>Priority email support</span>
                </li>
                <li>
                    <span class="material-icons">check_circle</span>
                    <span>Scheduled messaging</span>
                </li>
                <li>
                    <span class="material-icons">check_circle</span>
                    <span>Valid for 12 months</span>
                </li>
            </ul>
            
            <button type="button" onclick="openPaymentModal('silver', 2500, 2500)" class="select-btn">
                <span class="material-icons">shopping_cart</span>
                Select Silver
            </button>
        </div>

        <!-- Gold Package -->
        <div class="package-card gold">
            <span class="package-badge">Best Value</span>
            
            <div class="package-icon">
                <span class="material-icons" style="font-size: 40px;">emoji_events</span>
            </div>
            
            <h2 class="package-name">Gold</h2>
            
            <div class="package-price">
                <div>
                    <span class="price-currency">KES</span>
                    <span class="price-amount">5,000</span>
                </div>
                <div class="price-label">One-time payment</div>
            </div>
            
            <div class="package-credits">
                <div class="credits-amount">5,000</div>
                <div class="credits-label">SMS Credits</div>
            </div>
            
            <ul class="package-features">
                <li>
                    <span class="material-icons">check_circle</span>
                    <span>5,000 SMS messages</span>
                </li>
                <li>
                    <span class="material-icons">check_circle</span>
                    <span>Unlimited bulk messaging</span>
                </li>
                <li>
                    <span class="material-icons">check_circle</span>
                    <span>Premium delivery reports</span>
                </li>
                <li>
                    <span class="material-icons">check_circle</span>
                    <span>24/7 priority support</span>
                </li>
                <li>
                    <span class="material-icons">check_circle</span>
                    <span>Advanced scheduling</span>
                </li>
                <li>
                    <span class="material-icons">check_circle</span>
                    <span>API access</span>
                </li>
                <li>
                    <span class="material-icons">check_circle</span>
                    <span>Valid for 12 months</span>
                </li>
                <li>
                    <span class="material-icons">check_circle</span>
                    <span>Dedicated account manager</span>
                </li>
            </ul>
            
            <button type="button" onclick="openPaymentModal('gold', 5000, 5000)" class="select-btn">
                <span class="material-icons">shopping_cart</span>
                Select Gold
            </button>
        </div>
    </div>
</div>

<!-- Payment Modal -->
<div id="paymentModal" class="payment-modal">
    <div class="payment-modal-content">
        <div class="payment-modal-header">
            <h3 class="payment-modal-title">Complete Payment</h3>
            <button onclick="closePaymentModal()" class="close-modal">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <div class="payment-modal-body">
            <form method="POST" id="paymentForm">
                <input type="hidden" name="package" id="selectedPackage">
                
                <!-- Package Summary -->
                <div class="package-summary">
                    <div class="summary-row">
                        <span>Package:</span>
                        <span id="summaryPackage">-</span>
                    </div>
                    <div class="summary-row">
                        <span>SMS Credits:</span>
                        <span id="summaryCredits">-</span>
                    </div>
                    <div class="summary-row">
                        <span>Amount:</span>
                        <span id="summaryAmount">KES 0</span>
                    </div>
                </div>
                
                <!-- Payment Methods -->
                <div class="payment-methods">
                    <h4 style="margin: 0 0 16px 0; font-size: 16px; color: #202124;">Select Payment Method</h4>
                    
                    <!-- M-Pesa STK Push -->
                    <label class="payment-method-option" onclick="selectPaymentMethod('mpesa_stk')">
                        <input type="radio" name="payment_method" value="mpesa_stk" class="payment-method-radio" required>
                        <div class="payment-method-info">
                            <div class="payment-method-name">M-Pesa STK Push</div>
                            <div class="payment-method-desc">Pay instantly via M-Pesa on your phone</div>
                        </div>
                        <span class="material-icons" style="color: #4caf50;">phone_android</span>
                    </label>
                    
                    <div id="phoneInputGroup" class="phone-input-group">
                        <div class="form-group">
                            <label for="phone_number">M-Pesa Phone Number *</label>
                            <input type="tel" name="phone_number" id="phone_number" class="form-control" placeholder="e.g., 0712345678" pattern="[0-9]{10}">
                            <small style="color: #5f6368; font-size: 12px;">Enter your M-Pesa registered number</small>
                        </div>
                    </div>
                    
                    <!-- Paybill -->
                    <label class="payment-method-option" onclick="selectPaymentMethod('paybill')">
                        <input type="radio" name="payment_method" value="paybill" class="payment-method-radio" required>
                        <div class="payment-method-info">
                            <div class="payment-method-name">M-Pesa Paybill</div>
                            <div class="payment-method-desc">Pay manually via M-Pesa Paybill</div>
                        </div>
                        <span class="material-icons" style="color: #2196f3;">account_balance</span>
                    </label>
                    
                    <div id="paybillInfo" class="paybill-info">
                        <h5 style="margin: 0 0 12px 0; font-size: 14px; color: #e65100; font-weight: 600;">Payment Instructions:</h5>
                        <div class="paybill-detail">
                            <span class="paybill-label">1. Go to M-Pesa Menu</span>
                        </div>
                        <div class="paybill-detail">
                            <span class="paybill-label">2. Select Lipa na M-Pesa</span>
                        </div>
                        <div class="paybill-detail">
                            <span class="paybill-label">3. Select Paybill</span>
                        </div>
                        <div class="paybill-detail">
                            <span class="paybill-label">Business Number:</span>
                            <span class="paybill-value">247247</span>
                        </div>
                        <div class="paybill-detail">
                            <span class="paybill-label">Account Number:</span>
                            <span class="paybill-value">1720186277099</span>
                        </div>
                        <div class="paybill-detail">
                            <span class="paybill-label">Amount:</span>
                            <span class="paybill-value" id="paybillAmount">KES 0</span>
                        </div>
                        <p style="margin: 12px 0 0 0; font-size: 12px; color: #e65100;">
                            <strong>Note:</strong> After payment, click "I Have Paid" below. Your credits will be added after verification.
                        </p>
                    </div>
                </div>
                
                <!-- Actions -->
                <div class="payment-actions">
                    <button type="button" onclick="closePaymentModal()" class="btn-cancel">Cancel</button>
                    <button type="submit" class="btn-pay" id="payButton">
                        <span class="material-icons">payment</span>
                        <span id="payButtonText">Proceed to Pay</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let selectedPackageData = {};

function openPaymentModal(packageName, amount, credits) {
    selectedPackageData = {
        name: packageName,
        amount: amount,
        credits: credits
    };
    
    document.getElementById('selectedPackage').value = packageName;
    document.getElementById('summaryPackage').textContent = packageName.charAt(0).toUpperCase() + packageName.slice(1);
    document.getElementById('summaryCredits').textContent = credits.toLocaleString() + ' SMS';
    document.getElementById('summaryAmount').textContent = 'KES ' + amount.toLocaleString();
    document.getElementById('paybillAmount').textContent = 'KES ' + amount.toLocaleString();
    
    document.getElementById('paymentModal').classList.add('active');
}

function closePaymentModal() {
    document.getElementById('paymentModal').classList.remove('active');
    document.getElementById('paymentForm').reset();
    document.getElementById('phoneInputGroup').classList.remove('active');
    document.getElementById('paybillInfo').classList.remove('active');
    
    // Remove selected class from all options
    document.querySelectorAll('.payment-method-option').forEach(option => {
        option.classList.remove('selected');
    });
}

function selectPaymentMethod(method) {
    // Remove selected class from all options
    document.querySelectorAll('.payment-method-option').forEach(option => {
        option.classList.remove('selected');
    });
    
    // Add selected class to clicked option
    event.currentTarget.classList.add('selected');
    
    // Show/hide relevant sections
    if (method === 'mpesa_stk') {
        document.getElementById('phoneInputGroup').classList.add('active');
        document.getElementById('paybillInfo').classList.remove('active');
        document.getElementById('phone_number').required = true;
        document.getElementById('payButtonText').textContent = 'Send STK Push';
    } else if (method === 'paybill') {
        document.getElementById('phoneInputGroup').classList.remove('active');
        document.getElementById('paybillInfo').classList.add('active');
        document.getElementById('phone_number').required = false;
        document.getElementById('payButtonText').textContent = 'I Have Paid';
    }
}

// Close modal when clicking outside
document.getElementById('paymentModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closePaymentModal();
    }
});
</script>

<?php include 'includes/footer.php'; ?>
