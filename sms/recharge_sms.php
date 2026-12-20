<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'config/school_config.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';
$selected_package = null;
$stk_reference = '';

// Package catalogue (kept in sync with the owner-side API).
$recharge_packages = [
    'bronze' => ['amount' => 1000, 'credits' => 1000],
    'silver' => ['amount' => 2500, 'credits' => 2500],
    'gold'   => ['amount' => 5000, 'credits' => 5000],
];

// Paybill fallback details (the owner's collection account).
$paybill_number  = '247247';
$paybill_account = '1720186277099';

/**
 * Ask the OWNER's super admin folder to start the M-Pesa charge.
 * The school only sends its API key — payment credentials stay with the owner.
 */
function sms_recharge_call_api(array $payload) {
    $url = defined('SMS_RECHARGE_API_URL') ? SMS_RECHARGE_API_URL : '';
    if ($url === '') {
        return ['success' => false, 'message' => 'Recharge service is not configured. Please contact the administrator.'];
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT        => 30,
    ]);
    $raw  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($err !== '') {
        return ['success' => false, 'message' => 'Unable to reach the payment service. Please check your connection and try again.'];
    }

    $json = json_decode((string)$raw, true);
    if (!is_array($json)) {
        return ['success' => false, 'message' => 'Unexpected response from the payment service (HTTP ' . $code . ').'];
    }
    return $json;
}

// Handle package selection
if (isset($_GET['package'])) {
    $selected_package = $_GET['package'];
}

// Handle payment submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['payment_method'])) {
    $package        = strtolower(sanitize($_POST['package'] ?? ''));
    $payment_method = sanitize($_POST['payment_method'] ?? '');
    $phone_number   = sanitize($_POST['phone_number'] ?? '');

    $amount = $recharge_packages[$package]['amount'] ?? 0;

    if ($amount === 0) {
        $message = "Please choose a valid package.";
        $message_type = 'error';
    } elseif ($payment_method == 'mpesa_stk') {
        if ($phone_number === '') {
            $message = "Please enter your M-Pesa phone number";
            $message_type = 'error';
            $selected_package = $package;
        } else {
            $reference = 'SMS-' . time() . '-' . random_int(100, 999);

            $result = sms_recharge_call_api([
                'api_key'        => SCHOOL_API_KEY,
                'db_name'        => DB_NAME,
                'phone_number'   => $phone_number,
                'package'        => $package,
                'reference'      => $reference,
                'customer_name'  => $_SESSION['full_name'] ?? '',
            ]);

            if (!empty($result['success'])) {
                $message = $result['message'] ?? "STK push sent. Enter your M-Pesa PIN to complete the payment.";
                $message_type = 'success';
                $stk_reference = $result['reference'] ?? $reference;
            } else {
                $message = $result['message'] ?? "Payment could not be started. Please try again.";
                $message_type = 'error';
                $selected_package = $package;
            }
        }
    } else {
        $message = "Please pay KES " . number_format($amount) . " to Paybill " . $paybill_number . ", Account: " . $paybill_account . ". Your credits will be added by the administrator after confirmation.";
        $message_type = 'info';
        $selected_package = $package;
    }
}

$page_title = "Recharge SMS Credits";
include 'includes/header.php';
?>

<style>
.recharge-page {
    background: var(--mono-bg, #f4f4f4);
    min-height: 100vh;
    padding: 20px;
}

/* ---- Headings --------------------------------------------------------- */
.page-header {
    background: var(--mono-surface, #fff);
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 10px;
    padding: 18px 20px;
    margin-bottom: 16px;
}
.page-title {
    font-size: 20px;
    font-weight: 600;
    color: var(--mono-text, #0f0f0f);
    margin: 0 0 2px 0;
}
.page-subtitle {
    font-size: 13px;
    color: var(--mono-muted, #7c7c7c);
    margin: 0;
}

/* ---- Alerts ----------------------------------------------------------- */
.alert {
    padding: 12px 16px;
    border-radius: 8px;
    margin-bottom: 16px;
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 13px;
    background: var(--mono-surface, #fff);
    border: 1px solid var(--mono-border, #dedede);
    color: var(--mono-text, #0f0f0f);
    max-width: 1200px;
    margin-left: auto;
    margin-right: auto;
}
.alert .mi { font-size: 18px; flex: 0 0 auto; }
.alert-success { border-left: 3px solid var(--mono-border-strong, #111); }
.alert-error   { border-left: 3px solid var(--mono-border-strong, #111); }
.alert-info    { border-left: 3px solid var(--mono-border-strong, #111); }

/* ---- Package grid ----------------------------------------------------- */
.packages-container {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
    gap: 14px;
    max-width: 1200px;
    margin: 0 auto;
}

.package-card {
    background: var(--mono-surface, #fff);
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 10px;
    padding: 18px;
    position: relative;
    transition: border-color 0.15s ease;
}
.package-card:hover { border-color: var(--mono-border-strong, #111); }
.package-card.gold { border-color: var(--mono-border-strong, #111); }

.package-badge {
    position: absolute;
    top: 14px;
    right: 14px;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 10px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    background: var(--mono-surface-2, #f0f0f0);
    color: var(--mono-muted, #7c7c7c);
    border: 1px solid var(--mono-border, #dedede);
}

.package-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: var(--mono-surface-2, #f0f0f0);
    color: var(--mono-text, #0f0f0f);
    font-size: 22px;
    margin: 0 0 12px 0;
}
.package-card.gold .package-icon {
    background: var(--mono-solid, #111);
    color: var(--mono-on-solid, #fff);
}

.package-name {
    font-size: 15px;
    font-weight: 600;
    color: var(--mono-text, #0f0f0f);
    margin: 0 0 4px 0;
}
.package-price { margin-bottom: 14px; }
.price-amount {
    font-size: 26px;
    font-weight: 700;
    color: var(--mono-text, #0f0f0f);
    line-height: 1;
}
.price-currency {
    font-size: 13px;
    color: var(--mono-muted, #7c7c7c);
    vertical-align: super;
    margin-right: 2px;
}
.price-label {
    font-size: 12px;
    color: var(--mono-muted, #7c7c7c);
    margin-top: 6px;
}

.package-credits {
    padding: 12px;
    background: var(--mono-surface-2, #f0f0f0);
    border-radius: 8px;
    margin-bottom: 16px;
}
.credits-amount {
    font-size: 22px;
    font-weight: 600;
    color: var(--mono-text, #0f0f0f);
}
.credits-label {
    font-size: 12px;
    color: var(--mono-muted, #7c7c7c);
    margin-top: 2px;
}

.package-features {
    list-style: none;
    padding: 0;
    margin: 0 0 18px 0;
}
.package-features li {
    padding: 9px 0;
    border-bottom: 1px solid var(--mono-border, #dedede);
    display: flex;
    align-items: center;
    gap: 9px;
    font-size: 13px;
    color: var(--mono-text-2, #4a4a4a);
}
.package-features li:last-child { border-bottom: none; }
.package-features .mi {
    color: var(--mono-muted, #7c7c7c);
    font-size: 17px;
}

.select-btn {
    width: 100%;
    height: 36px;
    padding: 0 16px;
    border: 1px solid var(--mono-border-strong, #111);
    border-radius: 6px;
    background: var(--mono-surface, #fff);
    color: var(--mono-text, #0f0f0f);
    font-size: 12.5px;
    font-weight: 600;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    transition: background 0.15s ease;
}
.select-btn:hover { background: var(--mono-hover, #ededed); }
.package-card.gold .select-btn {
    background: var(--mono-solid, #111);
    color: var(--mono-on-solid, #fff);
}
.package-card.gold .select-btn:hover { opacity: 0.9; background: var(--mono-solid, #111); }

/* ---- Modal ------------------------------------------------------------ */
.payment-modal {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.45);
    z-index: 1000;
    align-items: center;
    justify-content: center;
    padding: 20px;
}
.payment-modal.active { display: flex; }

.payment-modal-content {
    background: var(--mono-surface, #fff);
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 10px;
    max-width: 460px;
    width: 100%;
    max-height: 90vh;
    overflow-y: auto;
}
.payment-modal-header {
    padding: 14px 16px;
    border-bottom: 1px solid var(--mono-border, #dedede);
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.payment-modal-title {
    font-size: 15px;
    font-weight: 600;
    color: var(--mono-text, #0f0f0f);
    margin: 0;
}
.close-modal {
    background: none;
    border: none;
    cursor: pointer;
    width: 30px;
    height: 30px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 6px;
    color: var(--mono-text, #0f0f0f);
}
.close-modal:hover { background: var(--mono-hover, #ededed); }
.payment-modal-body { padding: 16px; }

.package-summary {
    background: var(--mono-surface-2, #f0f0f0);
    padding: 12px 14px;
    border-radius: 8px;
    margin-bottom: 16px;
}
.summary-row {
    display: flex;
    justify-content: space-between;
    margin-bottom: 7px;
    font-size: 12.5px;
    color: var(--mono-text-2, #4a4a4a);
}
.summary-row:last-child {
    margin-bottom: 0;
    padding-top: 7px;
    border-top: 1px solid var(--mono-border, #dedede);
    font-weight: 600;
    font-size: 13px;
    color: var(--mono-text, #0f0f0f);
}

.payment-methods { margin-bottom: 16px; }
.payment-methods h4 {
    margin: 0 0 12px 0;
    font-size: 13px;
    font-weight: 600;
    color: var(--mono-text, #0f0f0f);
}

.payment-method-option {
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 8px;
    padding: 12px 14px;
    margin-bottom: 10px;
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 12px;
    transition: border-color 0.15s ease, background 0.15s ease;
}
.payment-method-option:hover { border-color: var(--mono-border-strong, #111); }
.payment-method-option.selected {
    border-color: var(--mono-border-strong, #111);
    background: var(--mono-surface-2, #f0f0f0);
}
.payment-method-radio { width: 18px; height: 18px; cursor: pointer; accent-color: var(--mono-solid, #111); }
.payment-method-info { flex: 1; }
.payment-method-name {
    font-weight: 600;
    color: var(--mono-text, #0f0f0f);
    margin-bottom: 3px;
    font-size: 13.5px;
}
.payment-method-desc { font-size: 12px; color: var(--mono-muted, #7c7c7c); }
.payment-method-option .mi { color: var(--mono-muted, #7c7c7c); font-size: 20px; }

.phone-input-group { display: none; margin-top: 12px; }
.phone-input-group.active { display: block; }

.form-group { margin-bottom: 14px; }
.form-group label {
    display: block;
    font-weight: 500;
    color: var(--mono-text, #0f0f0f);
    margin-bottom: 6px;
    font-size: 12.5px;
}
.form-control {
    width: 100%;
    padding: 9px 12px;
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 6px;
    font-size: 13px;
    background: var(--mono-surface, #fff);
    color: var(--mono-text, #0f0f0f);
}
.form-control:focus {
    outline: none;
    border-color: var(--mono-border-strong, #111);
    box-shadow: 0 0 0 2px var(--mono-ring, rgba(0,0,0,0.16));
}
.field-hint { color: var(--mono-muted, #7c7c7c); font-size: 11.5px; margin-top: 5px; }

.paybill-info {
    display: none;
    background: var(--mono-surface-2, #f0f0f0);
    padding: 14px;
    border-radius: 8px;
    margin-top: 12px;
}
.paybill-info.active { display: block; }
.paybill-info h5 {
    margin: 0 0 10px 0;
    font-size: 13px;
    color: var(--mono-text, #0f0f0f);
    font-weight: 600;
}
.paybill-detail {
    display: flex;
    justify-content: space-between;
    margin-bottom: 7px;
    font-size: 12.5px;
}
.paybill-detail:last-child { margin-bottom: 0; }
.paybill-label { color: var(--mono-muted, #7c7c7c); }
.paybill-value { font-weight: 600; color: var(--mono-text, #0f0f0f); }

.payment-actions { display: flex; gap: 10px; margin-top: 18px; }
.btn-cancel {
    flex: 1;
    padding: 10px 18px;
    border: 1px solid var(--mono-border, #dedede);
    background: var(--mono-surface, #fff);
    color: var(--mono-text-2, #4a4a4a);
    border-radius: 6px;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
}
.btn-cancel:hover { background: var(--mono-hover, #ededed); }
.btn-pay {
    flex: 2;
    padding: 10px 18px;
    border: none;
    background: var(--mono-solid, #111);
    color: var(--mono-on-solid, #fff);
    border-radius: 6px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}
.btn-pay:hover { opacity: 0.9; }
.btn-pay:disabled { opacity: 0.5; cursor: not-allowed; }

@media (max-width: 768px) {
    .recharge-page { padding: 14px; }
    .packages-container { grid-template-columns: 1fr; }
}
</style>

<div class="recharge-page">
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <span class="mi <?php echo $message_type == 'success' ? 'mi-check_circle' : ($message_type == 'error' ? 'mi-error' : 'mi-info'); ?>"></span>
        <span>
            <?php echo htmlspecialchars($message); ?>
            <?php if ($stk_reference): ?>
                <br><small>Reference: <strong><?php echo htmlspecialchars($stk_reference); ?></strong></small>
            <?php endif; ?>
        </span>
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
                <span class="mi mi-workspace_premium"></span>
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
                <li><span class="mi mi-check_circle"></span><span>1,000 SMS messages</span></li>
                <li><span class="mi mi-check_circle"></span><span>Bulk messaging support</span></li>
                <li><span class="mi mi-check_circle"></span><span>Basic delivery reports</span></li>
                <li><span class="mi mi-check_circle"></span><span>Email support</span></li>
                <li><span class="mi mi-check_circle"></span><span>Valid for 6 months</span></li>
            </ul>

            <button type="button" onclick="openPaymentModal('bronze', 1000, 1000)" class="select-btn">
                <span class="mi mi-shopping_cart"></span>
                Select Bronze
            </button>
        </div>

        <!-- Silver Package -->
        <div class="package-card silver">
            <span class="package-badge">Popular</span>

            <div class="package-icon">
                <span class="mi mi-stars"></span>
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
                <li><span class="mi mi-check_circle"></span><span>2,500 SMS messages</span></li>
                <li><span class="mi mi-check_circle"></span><span>Bulk messaging support</span></li>
                <li><span class="mi mi-check_circle"></span><span>Advanced delivery reports</span></li>
                <li><span class="mi mi-check_circle"></span><span>Priority email support</span></li>
                <li><span class="mi mi-check_circle"></span><span>Scheduled messaging</span></li>
                <li><span class="mi mi-check_circle"></span><span>Valid for 12 months</span></li>
            </ul>

            <button type="button" onclick="openPaymentModal('silver', 2500, 2500)" class="select-btn">
                <span class="mi mi-shopping_cart"></span>
                Select Silver
            </button>
        </div>

        <!-- Gold Package -->
        <div class="package-card gold">
            <span class="package-badge">Best Value</span>

            <div class="package-icon">
                <span class="mi mi-emoji_events"></span>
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
                <li><span class="mi mi-check_circle"></span><span>5,000 SMS messages</span></li>
                <li><span class="mi mi-check_circle"></span><span>Unlimited bulk messaging</span></li>
                <li><span class="mi mi-check_circle"></span><span>Premium delivery reports</span></li>
                <li><span class="mi mi-check_circle"></span><span>24/7 priority support</span></li>
                <li><span class="mi mi-check_circle"></span><span>Advanced scheduling</span></li>
                <li><span class="mi mi-check_circle"></span><span>API access</span></li>
                <li><span class="mi mi-check_circle"></span><span>Valid for 12 months</span></li>
                <li><span class="mi mi-check_circle"></span><span>Dedicated account manager</span></li>
            </ul>

            <button type="button" onclick="openPaymentModal('gold', 5000, 5000)" class="select-btn">
                <span class="mi mi-shopping_cart"></span>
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
            <button type="button" onclick="closePaymentModal()" class="close-modal" aria-label="Close">
                <span class="mi mi-close"></span>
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
                    <h4>Select Payment Method</h4>

                    <!-- M-Pesa STK Push -->
                    <label class="payment-method-option" onclick="selectPaymentMethod('mpesa_stk')">
                        <input type="radio" name="payment_method" value="mpesa_stk" class="payment-method-radio" required>
                        <div class="payment-method-info">
                            <div class="payment-method-name">M-Pesa STK Push</div>
                            <div class="payment-method-desc">Pay instantly via M-Pesa on your phone</div>
                        </div>
                        <span class="mi mi-phone_android"></span>
                    </label>

                    <div id="phoneInputGroup" class="phone-input-group">
                        <div class="form-group">
                            <label for="phone_number">M-Pesa Phone Number *</label>
                            <input type="tel" name="phone_number" id="phone_number" class="form-control" placeholder="e.g., 0712345678">
                            <div class="field-hint">Enter your M-Pesa registered number</div>
                        </div>
                    </div>

                    <!-- Paybill -->
                    <label class="payment-method-option" onclick="selectPaymentMethod('paybill')">
                        <input type="radio" name="payment_method" value="paybill" class="payment-method-radio" required>
                        <div class="payment-method-info">
                            <div class="payment-method-name">M-Pesa Paybill</div>
                            <div class="payment-method-desc">Pay manually via M-Pesa Paybill</div>
                        </div>
                        <span class="mi mi-account_balance"></span>
                    </label>

                    <div id="paybillInfo" class="paybill-info">
                        <h5>Payment Instructions</h5>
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
                            <span class="paybill-value"><?php echo htmlspecialchars($paybill_number); ?></span>
                        </div>
                        <div class="paybill-detail">
                            <span class="paybill-label">Account Number:</span>
                            <span class="paybill-value"><?php echo htmlspecialchars($paybill_account); ?></span>
                        </div>
                        <div class="paybill-detail">
                            <span class="paybill-label">Amount:</span>
                            <span class="paybill-value" id="paybillAmount">KES 0</span>
                        </div>
                        <p class="field-hint" style="margin-top: 10px;">
                            After payment, the administrator will verify and add your credits.
                        </p>
                    </div>
                </div>

                <!-- Actions -->
                <div class="payment-actions">
                    <button type="button" onclick="closePaymentModal()" class="btn-cancel">Cancel</button>
                    <button type="submit" class="btn-pay" id="payButton">
                        <span class="mi mi-payment"></span>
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
    selectedPackageData = { name: packageName, amount: amount, credits: credits };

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
    document.getElementById('payButtonText').textContent = 'Proceed to Pay';

    document.querySelectorAll('.payment-method-option').forEach(function (option) {
        option.classList.remove('selected');
    });
}

function selectPaymentMethod(method) {
    document.querySelectorAll('.payment-method-option').forEach(function (option) {
        option.classList.remove('selected');
    });

    if (window.event && window.event.currentTarget) {
        window.event.currentTarget.classList.add('selected');
    }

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

document.getElementById('paymentModal').addEventListener('click', function (e) {
    if (e.target === this) {
        closePaymentModal();
    }
});
</script>

<?php include 'includes/footer.php'; ?>
