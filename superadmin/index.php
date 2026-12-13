<?php
require_once 'config/database.php';
require_once 'config/session.php';

requireSuperAdminLogin();

$db = (new SuperAdminDatabase())->connect();

$page_title = "Super Admin Dashboard";
include 'includes/header.php';
?>

<style>
.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 20px;
    margin-bottom: 32px;
}

.stat-card {
    background: white;
    border-radius: 8px;
    padding: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    transition: all 0.3s ease;
    border-left: 4px solid #1976d2;
}

.stat-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.stat-icon {
    width: 56px;
    height: 56px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 16px;
}

.stat-icon .material-icons {
    font-size: 32px;
    color: white;
}

.stat-value {
    font-size: 36px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 4px;
}

.stat-label {
    font-size: 14px;
    color: #5f6368;
    font-weight: 400;
}

.icon-blue { background: #1976d2; }
.icon-green { background: #2e7d32; }
.icon-orange { background: #f57c00; }
.icon-red { background: #d32f2f; }
.icon-purple { background: #7b1fa2; }

.content-card {
    background: white;
    border-radius: 8px;
    padding: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin-bottom: 24px;
}

.card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e0e0e0;
}

.card-title {
    font-size: 20px;
    font-weight: 500;
    color: #202124;
}

.schools-table {
    width: 100%;
    border-collapse: collapse;
}

.schools-table th {
    background: #fafafa;
    padding: 12px 16px;
    text-align: left;
    font-weight: 500;
    color: #5f6368;
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    border-bottom: 1px solid #e0e0e0;
}

.schools-table td {
    padding: 16px;
    border-bottom: 1px solid #f0f0f0;
    font-size: 14px;
}

.schools-table tbody tr:hover {
    background: #fafafa;
}

.status-badge {
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    display: inline-block;
}

.status-active { background: #e8f5e9; color: #2e7d32; }
.status-trial { background: #e3f2fd; color: #1976d2; }
.status-suspended { background: #fff3e0; color: #f57c00; }
.status-expired { background: #ffebee; color: #d32f2f; }

.btn {
    padding: 8px 16px;
    border: none;
    border-radius: 4px;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    text-decoration: none;
    transition: all 0.2s ease;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.btn-primary { background: #1976d2; color: white; }
.btn-success { background: #2e7d32; color: white; }
.btn-danger { background: #d32f2f; color: white; }
.btn-warning { background: #f57c00; color: white; }

.btn:hover {
    opacity: 0.9;
    transform: translateY(-1px);
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}

.btn .material-icons {
    font-size: 16px;
}
</style>

<div style="padding: 24px;">
    <div style="margin-bottom: 32px;">
        <h1 style="font-size: 28px; font-weight: 600; color: #202124; margin-bottom: 8px;">
            Welcome back, <?php echo htmlspecialchars(getSuperAdminName()); ?>! 👋
        </h1>
        <p style="color: #5f6368; font-size: 15px;">Manage your API integrations and system settings</p>
    </div>

    <!-- Quick Actions -->
    <div class="stats-grid">
        <a href="payment_api.php" class="stat-card" style="text-decoration: none; cursor: pointer;">
            <div class="stat-icon icon-blue">
                <span class="material-icons">payment</span>
            </div>
            <div class="stat-label" style="font-size: 16px; font-weight: 500; color: #202124;">Payment API</div>
            <p style="color: #5f6368; font-size: 13px; margin-top: 8px;">Configure payment integrations</p>
        </a>

        <a href="sms_api.php" class="stat-card" style="text-decoration: none; cursor: pointer;">
            <div class="stat-icon icon-green">
                <span class="material-icons">sms</span>
            </div>
            <div class="stat-label" style="font-size: 16px; font-weight: 500; color: #202124;">SMS API</div>
            <p style="color: #5f6368; font-size: 13px; margin-top: 8px;">Manage SMS service providers</p>
        </a>

        <a href="sms_management.php" class="stat-card" style="text-decoration: none; cursor: pointer;">
            <div class="stat-icon icon-orange">
                <span class="material-icons">account_balance_wallet</span>
            </div>
            <div class="stat-label" style="font-size: 16px; font-weight: 500; color: #202124;">SMS Management</div>
            <p style="color: #5f6368; font-size: 13px; margin-top: 8px;">Recharge school SMS credits</p>
        </a>

        <a href="schools_api.php" class="stat-card" style="text-decoration: none; cursor: pointer;">
            <div class="stat-icon icon-red">
                <span class="material-icons">api</span>
            </div>
            <div class="stat-label" style="font-size: 16px; font-weight: 500; color: #202124;">Schools API</div>
            <p style="color: #5f6368; font-size: 13px; margin-top: 8px;">School management endpoints</p>
        </a>

        <a href="settings.php" class="stat-card" style="text-decoration: none; cursor: pointer;">
            <div class="stat-icon icon-purple">
                <span class="material-icons">settings</span>
            </div>
            <div class="stat-label" style="font-size: 16px; font-weight: 500; color: #202124;">System Settings</div>
            <p style="color: #5f6368; font-size: 13px; margin-top: 8px;">Configure system preferences</p>
        </a>
    </div>

    <!-- Getting Started -->
    <div class="content-card">
        <div class="card-header">
            <h2 class="card-title">Getting Started</h2>
        </div>
        <div style="padding: 20px 0;">
            <p style="color: #5f6368; margin-bottom: 24px;">Configure your API integrations to enable payment processing, SMS notifications, and school management features.</p>
            
            <div style="display: grid; gap: 16px;">
                <div style="padding: 16px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #1976d2;">
                    <h4 style="margin: 0 0 8px 0; color: #202124; font-size: 15px; font-weight: 500;">1. Configure Payment API</h4>
                    <p style="margin: 0; color: #5f6368; font-size: 14px;">Set up PayHero or other payment gateways to process school fees and subscriptions.</p>
                </div>
                
                <div style="padding: 16px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #2e7d32;">
                    <h4 style="margin: 0 0 8px 0; color: #202124; font-size: 15px; font-weight: 500;">2. Configure SMS API</h4>
                    <p style="margin: 0; color: #5f6368; font-size: 14px;">Connect SMS providers to send notifications to parents, teachers, and students.</p>
                </div>
                
                <div style="padding: 16px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid #f57c00;">
                    <h4 style="margin: 0 0 8px 0; color: #202124; font-size: 15px; font-weight: 500;">3. Manage Schools</h4>
                    <p style="margin: 0; color: #5f6368; font-size: 14px;">Use the Schools API to manage school registrations and access.</p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
