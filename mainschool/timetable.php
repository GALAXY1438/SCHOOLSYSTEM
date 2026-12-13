<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$page_title = "Timetable Management";
include 'includes/header.php';
?>

<div class="content-area">
<div style="
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 70vh;
    padding: 24px;
">
    <div style="
        background: white;
        border-radius: 12px;
        box-shadow: 0 4px 24px rgba(0,0,0,0.12);
        max-width: 520px;
        width: 100%;
        overflow: hidden;
        text-align: center;
    ">
        <div style="background: linear-gradient(135deg, #1976d2 0%, #0d47a1 100%); padding: 32px 24px;">
            <span class="material-icons" style="font-size: 64px; color: white; display: block; margin-bottom: 12px;">workspace_premium</span>
            <h2 style="color: white; margin: 0; font-size: 22px; font-weight: 600;">Paid Feature</h2>
        </div>
        <div style="padding: 32px 28px;">
            <p style="font-size: 16px; color: #444; margin-bottom: 8px; line-height: 1.6;">
                The <strong>Timetable Management</strong> module is a premium feature.
            </p>
            <p style="font-size: 15px; color: #5f6368; margin-bottom: 28px; line-height: 1.6;">
                Contact support to unlock this feature for your school.
            </p>
            <div style="background: #f0f4ff; border-radius: 8px; padding: 18px 20px; margin-bottom: 8px;">
                <p style="margin: 0 0 10px 0; font-size: 13px; color: #5f6368; text-transform: uppercase; letter-spacing: 0.5px; font-weight: 600;">Contact Support</p>
                <a href="tel:0790554926" style="display: inline-flex; align-items: center; gap: 8px; color: #1976d2; text-decoration: none; font-size: 17px; font-weight: 600; margin-bottom: 6px;">
                    <span class="material-icons" style="font-size: 20px;">phone</span>
                    0790 554 926
                </a>
                <br>
                <a href="tel:0706039116" style="display: inline-flex; align-items: center; gap: 8px; color: #1976d2; text-decoration: none; font-size: 17px; font-weight: 600; margin-top: 6px;">
                    <span class="material-icons" style="font-size: 20px;">phone</span>
                    0706 039 116
                </a>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
