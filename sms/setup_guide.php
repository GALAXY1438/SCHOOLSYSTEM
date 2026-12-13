<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

// Check if tables exist
$tables_status = [];

try {
    $db->query("SELECT 1 FROM student_fee_balances LIMIT 1");
    $tables_status['student_fee_balances'] = true;
} catch (PDOException $e) {
    $tables_status['student_fee_balances'] = false;
}

try {
    $db->query("SELECT 1 FROM fee_balance_history LIMIT 1");
    $tables_status['fee_balance_history'] = true;
} catch (PDOException $e) {
    $tables_status['fee_balance_history'] = false;
}

try {
    $stmt = $db->query("SHOW COLUMNS FROM student_fee_balances LIKE 'previous_balance'");
    $tables_status['previous_balance_column'] = $stmt->rowCount() > 0;
} catch (PDOException $e) {
    $tables_status['previous_balance_column'] = false;
}

$page_title = "Setup Guide - Fee Balance System";
include 'includes/header.php';
?>

<style>
.setup-container {
    max-width: 900px;
    margin: 40px auto;
    padding: 24px;
}

.setup-card {
    background: white;
    border-radius: 8px;
    padding: 24px;
    margin-bottom: 20px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.step {
    display: flex;
    align-items: flex-start;
    gap: 16px;
    margin-bottom: 24px;
    padding: 20px;
    border-radius: 8px;
    border: 2px solid #e0e0e0;
}

.step.completed {
    background: #e8f5e9;
    border-color: #4caf50;
}

.step.pending {
    background: #fff3e0;
    border-color: #ff9800;
}

.step-number {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: #1976d2;
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    flex-shrink: 0;
}

.step.completed .step-number {
    background: #4caf50;
}

.step-content {
    flex: 1;
}

.step-title {
    font-size: 18px;
    font-weight: 600;
    margin: 0 0 8px 0;
    color: #202124;
}

.step-description {
    color: #5f6368;
    margin: 0 0 12px 0;
}

.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border-radius: 16px;
    font-size: 13px;
    font-weight: 500;
}

.status-completed {
    background: #4caf50;
    color: white;
}

.status-pending {
    background: #ff9800;
    color: white;
}

.btn-setup {
    background: #1976d2;
    color: white;
    padding: 10px 20px;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;
    font-weight: 500;
}

.btn-setup:hover {
    background: #1565c0;
}

.btn-setup:disabled {
    background: #ccc;
    cursor: not-allowed;
}
</style>

<div class="setup-container">
    <div class="setup-card">
        <h2 style="margin: 0 0 8px 0; color: #1976d2;">Fee Balance System Setup</h2>
        <p style="margin: 0 0 24px 0; color: #5f6368;">Follow these steps to set up the balance carry forward system</p>
        
        <!-- Step 1 -->
        <div class="step <?php echo $tables_status['student_fee_balances'] && $tables_status['fee_balance_history'] ? 'completed' : 'pending'; ?>">
            <div class="step-number">1</div>
            <div class="step-content">
                <h3 class="step-title">Create Fee Balance Tables</h3>
                <p class="step-description">
                    This creates the necessary database tables to track student fee balances and history.
                </p>
                <div style="margin-bottom: 12px;">
                    <?php if ($tables_status['student_fee_balances'] && $tables_status['fee_balance_history']): ?>
                        <span class="status-badge status-completed">
                            <span class="material-icons" style="font-size: 16px;">check_circle</span>
                            Completed
                        </span>
                    <?php else: ?>
                        <span class="status-badge status-pending">
                            <span class="material-icons" style="font-size: 16px;">pending</span>
                            Pending
                        </span>
                    <?php endif; ?>
                </div>
                <?php if (!$tables_status['student_fee_balances'] || !$tables_status['fee_balance_history']): ?>
                    <a href="setup_fee_balances_table.php" class="btn-setup">
                        <span class="material-icons" style="font-size: 18px;">play_arrow</span>
                        Run Setup
                    </a>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Step 2 -->
        <div class="step <?php echo $tables_status['previous_balance_column'] ? 'completed' : 'pending'; ?>">
            <div class="step-number">2</div>
            <div class="step-content">
                <h3 class="step-title">Add Previous Balance Column</h3>
                <p class="step-description">
                    This adds the column needed to track balances carried forward from previous terms.
                </p>
                <div style="margin-bottom: 12px;">
                    <?php if ($tables_status['previous_balance_column']): ?>
                        <span class="status-badge status-completed">
                            <span class="material-icons" style="font-size: 16px;">check_circle</span>
                            Completed
                        </span>
                    <?php else: ?>
                        <span class="status-badge status-pending">
                            <span class="material-icons" style="font-size: 16px;">pending</span>
                            Pending
                        </span>
                    <?php endif; ?>
                </div>
                <?php if ($tables_status['student_fee_balances'] && !$tables_status['previous_balance_column']): ?>
                    <a href="setup_balance_carryforward.php" class="btn-setup">
                        <span class="material-icons" style="font-size: 18px;">play_arrow</span>
                        Run Setup
                    </a>
                <?php elseif (!$tables_status['student_fee_balances']): ?>
                    <button class="btn-setup" disabled>
                        <span class="material-icons" style="font-size: 18px;">lock</span>
                        Complete Step 1 First
                    </button>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Step 3 -->
        <div class="step <?php echo $tables_status['student_fee_balances'] && $tables_status['previous_balance_column'] ? 'completed' : 'pending'; ?>">
            <div class="step-number">3</div>
            <div class="step-content">
                <h3 class="step-title">Start Using the System</h3>
                <p class="step-description">
                    Once setup is complete, you can manage fee structures and carry forward balances.
                </p>
                <?php if ($tables_status['student_fee_balances'] && $tables_status['previous_balance_column']): ?>
                    <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                        <a href="finance.php?tab=components" class="btn-setup">
                            <span class="material-icons" style="font-size: 18px;">attach_money</span>
                            Manage Fee Components
                        </a>
                        <a href="carry_forward_balances.php" class="btn-setup" style="background: #2e7d32;">
                            <span class="material-icons" style="font-size: 18px;">forward</span>
                            Carry Forward Balances
                        </a>
                        <a href="finance.php" class="btn-setup" style="background: #f57c00;">
                            <span class="material-icons" style="font-size: 18px;">dashboard</span>
                            Finance Dashboard
                        </a>
                    </div>
                <?php else: ?>
                    <span class="status-badge status-pending">
                        <span class="material-icons" style="font-size: 16px;">pending</span>
                        Complete Steps 1 & 2 First
                    </span>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- Features Card -->
    <div class="setup-card">
        <h3 style="margin: 0 0 16px 0; color: #202124;">System Features</h3>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 16px;">
            <div style="padding: 16px; background: #f8f9fa; border-radius: 8px;">
                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
                    <span class="material-icons" style="color: #1976d2;">attach_money</span>
                    <strong>Fee Components</strong>
                </div>
                <p style="margin: 0; font-size: 13px; color: #5f6368;">
                    Add, edit, and delete fee structures with detailed breakdowns
                </p>
            </div>
            
            <div style="padding: 16px; background: #f8f9fa; border-radius: 8px;">
                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
                    <span class="material-icons" style="color: #2e7d32;">forward</span>
                    <strong>Balance Carry Forward</strong>
                </div>
                <p style="margin: 0; font-size: 13px; color: #5f6368;">
                    Automatically carry unpaid balances to the next term
                </p>
            </div>
            
            <div style="padding: 16px; background: #f8f9fa; border-radius: 8px;">
                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
                    <span class="material-icons" style="color: #f57c00;">history</span>
                    <strong>Audit Trail</strong>
                </div>
                <p style="margin: 0; font-size: 13px; color: #5f6368;">
                    Complete history of all balance carry forward operations
                </p>
            </div>
            
            <div style="padding: 16px; background: #f8f9fa; border-radius: 8px;">
                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
                    <span class="material-icons" style="color: #7b1fa2;">print</span>
                    <strong>Reports</strong>
                </div>
                <p style="margin: 0; font-size: 13px; color: #5f6368;">
                    Generate fee balance reports by grade or student
                </p>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
