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

<style>
    .tt-page {
        width: 100%;
        box-sizing: border-box;
        padding: 4px 0 40px;
        font-family: 'Roboto', 'Segoe UI', Arial, sans-serif;
    }
    .tt-card {
        background: var(--mono-surface, #fff);
        border: 1px solid var(--mono-border, #e5e7eb);
        border-radius: 14px;
        box-shadow: var(--mono-shadow, 0 1px 3px rgba(0,0,0,0.05));
        overflow: hidden;
    }
    .tt-head {
        display: flex;
        align-items: center;
        gap: 16px;
        padding: 22px 26px;
        border-bottom: 1px solid var(--mono-border, #e5e7eb);
    }
    .tt-head-icon {
        width: 44px;
        height: 44px;
        border-radius: 11px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: var(--mono-solid, #111827);
        color: var(--mono-on-solid, #fff);
        flex-shrink: 0;
    }
    .tt-head-icon .material-icons { font-size: 24px; }
    .tt-head h1 {
        margin: 0;
        font-size: 18px;
        font-weight: 600;
        color: var(--mono-text, #111827);
        letter-spacing: -0.2px;
    }
    .tt-head p {
        margin: 2px 0 0;
        font-size: 13px;
        color: var(--mono-muted, #6b7280);
    }
    .tt-badge {
        margin-left: auto;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 12px;
        border-radius: 999px;
        border: 1px solid var(--mono-border-strong, #d1d5db);
        font-size: 11px;
        font-weight: 600;
        letter-spacing: 0.6px;
        text-transform: uppercase;
        color: var(--mono-text-2, #374151);
        white-space: nowrap;
    }
    .tt-badge .material-icons { font-size: 15px; }

    .tt-body {
        display: grid;
        grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);
        gap: 0;
    }
    @media (max-width: 860px) {
        .tt-body { grid-template-columns: 1fr; }
    }
    .tt-main { padding: 30px 26px; }
    .tt-main h2 {
        margin: 0 0 8px;
        font-size: 22px;
        font-weight: 600;
        color: var(--mono-text, #111827);
        letter-spacing: -0.3px;
    }
    .tt-main > p {
        margin: 0 0 24px;
        font-size: 14px;
        line-height: 1.65;
        color: var(--mono-text-2, #4b5563);
        max-width: 52ch;
    }
    .tt-features {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
        gap: 10px;
        margin-bottom: 26px;
    }
    .tt-features li {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 11px 13px;
        border: 1px solid var(--mono-border, #e5e7eb);
        border-radius: 9px;
        font-size: 13px;
        color: var(--mono-text-2, #374151);
        background: var(--mono-surface-2, #fafafa);
    }
    .tt-features .material-icons {
        font-size: 18px;
        color: var(--mono-muted, #6b7280);
    }
    .tt-cta {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 11px 18px;
        border-radius: 9px;
        background: var(--mono-solid, #111827);
        color: var(--mono-on-solid, #fff);
        text-decoration: none;
        font-size: 14px;
        font-weight: 500;
    }
    .tt-cta:hover { opacity: 0.88; }
    .tt-cta .material-icons { font-size: 18px; }

    .tt-side {
        border-left: 1px solid var(--mono-border, #e5e7eb);
        background: var(--mono-surface-2, #fafafa);
        padding: 30px 26px;
    }
    @media (max-width: 860px) {
        .tt-side { border-left: none; border-top: 1px solid var(--mono-border, #e5e7eb); }
    }
    .tt-side h3 {
        margin: 0 0 4px;
        font-size: 12px;
        font-weight: 600;
        letter-spacing: 0.7px;
        text-transform: uppercase;
        color: var(--mono-muted, #6b7280);
    }
    .tt-side > p {
        margin: 0 0 16px;
        font-size: 13px;
        color: var(--mono-text-2, #4b5563);
    }
    .tt-contact {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px 14px;
        border: 1px solid var(--mono-border, #e5e7eb);
        border-radius: 9px;
        background: var(--mono-surface, #fff);
        text-decoration: none;
        color: var(--mono-text, #111827);
        margin-bottom: 10px;
    }
    .tt-contact:hover { border-color: var(--mono-border-strong, #d1d5db); }
    .tt-contact .material-icons {
        font-size: 19px;
        color: var(--mono-muted, #6b7280);
    }
    .tt-contact strong {
        display: block;
        font-size: 14px;
        font-weight: 600;
    }
    .tt-contact small {
        display: block;
        font-size: 11.5px;
        color: var(--mono-muted, #6b7280);
        margin-top: 1px;
    }
    .tt-note {
        margin-top: 16px;
        padding-top: 14px;
        border-top: 1px dashed var(--mono-border-strong, #d1d5db);
        font-size: 12px;
        line-height: 1.6;
        color: var(--mono-muted, #6b7280);
    }
</style>

<div class="content-area">
    <div class="tt-page">
        <div class="tt-card">
            <div class="tt-head">
                <div class="tt-head-icon">
                    <span class="material-icons">calendar_month</span>
                </div>
                <div>
                    <h1>Timetable Management</h1>
                    <p>Plan lessons, allocate teachers and rooms, publish class timetables.</p>
                </div>
                <span class="tt-badge">
                    <span class="material-icons">lock</span>
                    Premium
                </span>
            </div>

            <div class="tt-body">
                <div class="tt-main">
                    <h2>A premium module for your school</h2>
                    <p>
                        Timetable Management is not included in your current plan. Once unlocked,
                        your administrators can build weekly timetables for every class and stream,
                        and publish them to teachers and parents.
                    </p>

                    <ul class="tt-features">
                        <li><span class="material-icons">view_week</span> Weekly class timetables</li>
                        <li><span class="material-icons">groups</span> Teacher &amp; room allocation</li>
                        <li><span class="material-icons">content_copy</span> Stream &amp; grade templates</li>
                        <li><span class="material-icons">print</span> Printable timetable sheets</li>
                    </ul>

                    <a href="tel:0790554926" class="tt-cta">
                        <span class="material-icons">support_agent</span>
                        Request activation
                    </a>
                </div>

                <div class="tt-side">
                    <h3>Contact support</h3>
                    <p>Call either number to unlock this feature for your school.</p>

                    <a href="tel:0790554926" class="tt-contact">
                        <span class="material-icons">phone</span>
                        <span>
                            <strong>0790 554 926</strong>
                            <small>Support line</small>
                        </span>
                    </a>
                    <a href="tel:0706039116" class="tt-contact">
                        <span class="material-icons">phone</span>
                        <span>
                            <strong>0706 039 116</strong>
                            <small>Alternative line</small>
                        </span>
                    </a>

                    <div class="tt-note">
                        Activation is applied to your school account and takes effect on your
                        next sign-in. No data is changed until the module is enabled.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
