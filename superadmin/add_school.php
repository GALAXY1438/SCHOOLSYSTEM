<?php
require_once 'config/database.php';
require_once 'config/session.php';

requireSuperAdminLogin();

$db = (new SuperAdminDatabase())->connect();

$message = '';
$message_type = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $school_name = trim($_POST['school_name']);
    $contact_person = trim($_POST['contact_person']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);
    $subscription_plan = $_POST['subscription_plan'];
    $subscription_months = (int)$_POST['subscription_months'];
    
    // Generate unique school code and activation key
    $school_code = strtoupper(substr(preg_replace('/[^A-Z0-9]/', '', strtoupper($school_name)), 0, 6)) . rand(100, 999);
    $activation_key = strtoupper(bin2hex(random_bytes(8))); // 16 character key
    
    // Generate database name
    $database_name = 'sms_' . strtolower(preg_replace('/[^a-z0-9]/', '_', $school_name)) . '_' . rand(100, 999);
    
    // Get plan limits
    $stmt = $db->prepare("SELECT * FROM subscription_plans WHERE plan_code = ?");
    $stmt->execute([strtoupper($subscription_plan)]);
    $plan = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$plan) {
        $message = "Invalid subscription plan selected";
        $message_type = 'error';
    } else {
        try {
            $db->beginTransaction();
            
            // Calculate subscription dates
            $subscription_start = date('Y-m-d');
            $subscription_end = date('Y-m-d', strtotime("+$subscription_months months"));
            
            // Insert school
            $stmt = $db->prepare("
                INSERT INTO registered_schools (
                    school_name, school_code, activation_key, database_name,
                    contact_person, email, phone, address,
                    subscription_status, subscription_plan,
                    subscription_start, subscription_end,
                    max_students, max_teachers, max_classes,
                    is_active, activation_date, created_by
                ) VALUES (
                    ?, ?, ?, ?,
                    ?, ?, ?, ?,
                    'trial', ?,
                    ?, ?,
                    ?, ?, ?,
                    1, NOW(), ?
                )
            ");
            
            $stmt->execute([
                $school_name,
                $school_code,
                $activation_key,
                $database_name,
                $contact_person,
                $email,
                $phone,
                $address,
                $subscription_plan,
                $subscription_start,
                $subscription_end,
                $plan['max_students'],
                $plan['max_teachers'],
                $plan['max_classes'],
                getSuperAdminId()
            ]);
            
            $school_id = $db->lastInsertId();
            
            // Log activity
            logSuperAdminActivity($db, 'add_school', "Added new school: $school_name", $school_id);
            
            $db->commit();
            
            // Store details in session for display
            $_SESSION['new_school_details'] = [
                'school_name' => $school_name,
                'school_code' => $school_code,
                'activation_key' => $activation_key,
                'database_name' => $database_name,
                'plan' => $subscription_plan,
                'expires' => $subscription_end
            ];
            
            header('Location: school_added_success.php');
            exit;
            
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $message = "Error: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Get subscription plans
$plans = $db->query("SELECT * FROM subscription_plans WHERE is_active = 1 ORDER BY display_order")->fetchAll();

$page_title = "Add New School";
include 'includes/header.php';
?>

<style>
.form-container {
    max-width: 800px;
    margin: 0 auto;
}

.form-card {
    background: white;
    border-radius: 8px;
    padding: 32px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.form-header {
    margin-bottom: 32px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e0e0e0;
}

.form-header h1 {
    font-size: 24px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 8px;
}

.form-header p {
    color: #5f6368;
    font-size: 14px;
}

.form-section {
    margin-bottom: 32px;
}

.section-title {
    font-size: 16px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 16px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.section-title .mi {
    color: #1976d2;
}

.form-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-bottom: 20px;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    font-size: 12px;
    font-weight: 500;
    color: #5f6368;
    margin-bottom: 8px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.form-group label .required {
    color: #d32f2f;
}

.form-control {
    width: 100%;
    padding: 12px 16px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
    transition: all 0.2s ease;
    background: #fafafa;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    background: white;
    box-shadow: 0 1px 3px rgba(25, 118, 210, 0.2);
}

textarea.form-control {
    resize: vertical;
    min-height: 100px;
}

.plan-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
    margin-bottom: 20px;
}

.plan-card {
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    padding: 20px;
    cursor: pointer;
    transition: all 0.2s ease;
    position: relative;
}

.plan-card:hover {
    border-color: #1976d2;
    box-shadow: 0 2px 8px rgba(25, 118, 210, 0.2);
}

.plan-card input[type="radio"] {
    position: absolute;
    opacity: 0;
}

.plan-card input[type="radio"]:checked + .plan-content {
    color: #1976d2;
}

.plan-card input[type="radio"]:checked ~ .plan-check {
    display: block;
}

.plan-card.selected {
    border-color: #1976d2;
    background: #e3f2fd;
}

.plan-name {
    font-size: 18px;
    font-weight: 500;
    margin-bottom: 8px;
}

.plan-price {
    font-size: 24px;
    font-weight: 500;
    color: #1976d2;
    margin-bottom: 12px;
}

.plan-features {
    font-size: 12px;
    color: #5f6368;
    line-height: 1.6;
}

.plan-check {
    position: absolute;
    top: 12px;
    right: 12px;
    color: #1976d2;
    display: none;
}

.form-actions {
    display: flex;
    gap: 12px;
    justify-content: flex-end;
    padding-top: 24px;
    border-top: 1px solid #e0e0e0;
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
    text-decoration: none;
    transition: all 0.2s ease;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.btn-primary {
    background: #1976d2;
    color: white;
}

.btn-primary:hover {
    background: #1565c0;
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}

.btn-secondary {
    background: #f5f5f5;
    color: #5f6368;
}

.btn-secondary:hover {
    background: #e0e0e0;
}

.message {
    padding: 16px;
    border-radius: 4px;
    margin-bottom: 24px;
    display: flex;
    align-items: center;
    gap: 12px;
}

.message.success {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 4px solid #2e7d32;
}

.message.error {
    background: #ffebee;
    color: #c62828;
    border-left: 4px solid #c62828;
}
</style>

<div class="form-container">
    <?php if ($message): ?>
        <div class="message <?php echo $message_type; ?>">
            <span class="mi <?php echo $message_type == 'success' ? 'mi-check_circle' : 'mi-error'; ?>"></span>
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <div class="form-card">
        <div class="form-header">
            <h1>Add New School</h1>
            <p>Register a new school and generate activation key</p>
        </div>

        <form method="POST" action="">
            <!-- School Information -->
            <div class="form-section">
                <div class="section-title">
                    <span class="mi mi-school"></span>
                    School Information
                </div>
                
                <div class="form-group">
                    <label>School Name <span class="required">*</span></label>
                    <input type="text" name="school_name" class="form-control" 
                           placeholder="Enter school name" required>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Contact Person <span class="required">*</span></label>
                        <input type="text" name="contact_person" class="form-control" 
                               placeholder="Full name" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Phone Number <span class="required">*</span></label>
                        <input type="tel" name="phone" class="form-control" 
                               placeholder="+254..." required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Email Address <span class="required">*</span></label>
                    <input type="email" name="email" class="form-control" 
                           placeholder="school@example.com" required>
                </div>
                
                <div class="form-group">
                    <label>Physical Address</label>
                    <textarea name="address" class="form-control" 
                              placeholder="Enter school address"></textarea>
                </div>
            </div>

            <!-- Subscription Plan -->
            <div class="form-section">
                <div class="section-title">
                    <span class="mi mi-card_membership"></span>
                    Subscription Plan
                </div>
                
                <div class="plan-cards">
                    <?php foreach ($plans as $plan): ?>
                        <label class="plan-card">
                            <input type="radio" name="subscription_plan" 
                                   value="<?php echo strtolower($plan['plan_code']); ?>" 
                                   <?php echo $plan['plan_code'] == 'BASIC' ? 'checked' : ''; ?>
                                   onchange="this.closest('.plan-card').classList.add('selected'); 
                                            document.querySelectorAll('.plan-card').forEach(c => {
                                                if(c !== this.closest('.plan-card')) c.classList.remove('selected')
                                            })">
                            <div class="plan-content">
                                <div class="plan-name"><?php echo htmlspecialchars($plan['plan_name']); ?></div>
                                <div class="plan-price">KES <?php echo number_format($plan['monthly_price']); ?>/mo</div>
                                <div class="plan-features">
                                    <?php echo $plan['max_students']; ?> Students<br>
                                    <?php echo $plan['max_teachers']; ?> Teachers<br>
                                    <?php echo $plan['max_classes']; ?> Classes
                                </div>
                            </div>
                            <span class="mi mi-check_circle plan-check"></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                
                <div class="form-group">
                    <label>Subscription Duration <span class="required">*</span></label>
                    <select name="subscription_months" class="form-control" required>
                        <option value="1">1 Month</option>
                        <option value="3">3 Months</option>
                        <option value="6">6 Months</option>
                        <option value="12" selected>12 Months (1 Year)</option>
                        <option value="24">24 Months (2 Years)</option>
                    </select>
                </div>
            </div>

            <!-- Form Actions -->
            <div class="form-actions">
                <a href="schools.php" class="btn btn-secondary">
                    <span class="mi mi-close"></span>
                    Cancel
                </a>
                <button type="submit" class="btn btn-primary">
                    <span class="mi mi-add"></span>
                    Add School
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Auto-select plan card on load
document.addEventListener('DOMContentLoaded', function() {
    const checkedRadio = document.querySelector('input[name="subscription_plan"]:checked');
    if (checkedRadio) {
        checkedRadio.closest('.plan-card').classList.add('selected');
    }
});
</script>

<?php include 'includes/footer.php'; ?>
