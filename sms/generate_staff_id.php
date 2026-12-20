<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/barcode_generator.php';
require_once 'includes/staff_core.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();
staff_bootstrap($db);

$user_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($user_id <= 0) {
    die("Invalid staff ID");
}

// ---- Employee account ------------------------------------------------------
$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$user) {
    die("Staff member not found");
}

// ---- Employee record (staff first, then teachers) --------------------------
$employee_id = '';
$department  = '';
$position    = '';
try {
    $stmt = $db->prepare("SELECT staff_id, department, \"position\" FROM staff WHERE user_id = ? LIMIT 1");
    $stmt->execute([$user_id]);
    $s = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($s) {
        $employee_id = $s['staff_id'];
        $department  = $s['department'];
        $position    = $s['position'];
    } else {
        $stmt = $db->prepare("SELECT teacher_id, subject_specialization, qualification FROM teachers WHERE user_id = ? LIMIT 1");
        $stmt->execute([$user_id]);
        $t = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($t) {
            $employee_id = $t['teacher_id'];
            $department  = $t['subject_specialization'];
            $position    = $t['qualification'];
        }
    }
} catch (Throwable $e) {
    // ignore — fall through with blanks
}

$profile = staff_profile_get($db, $user_id);

$full_name       = $user['full_name'] ?: $user['username'];
$photo           = $user['profile_image'] ?? '';
$joining_date    = $profile['joining_date'] ?: '';
$employment_type = $profile['employment_type'] ?: 'Permanent';
$national_id     = $profile['national_id'] ?: '';

// ---- School settings -------------------------------------------------------
try {
    $school = $db->query("SELECT * FROM school_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $school = [];
}

$school_name   = $school['school_name'] ?? 'School Name';
$barcode_data  = $full_name . ' # ' . $employee_id;
$valid_through = date('M Y', strtotime('+3 years'));

$has_photo = !empty($photo) && file_exists($photo);

$signature_path = '';
if (!empty($school['principal_signature']) && file_exists($school['principal_signature'])) {
    $signature_path = $school['principal_signature'];
} elseif (!empty($school['school_signature']) && file_exists($school['school_signature'])) {
    $signature_path = $school['school_signature'];
}
$signer_name = $school['principal_name'] ?? 'Principal';

/** Render an "id-cell" only when it has a value. */
function sid_cell(string $label, $value, bool $always = false): void
{
    $value = trim((string)$value);
    if ($value === '' && !$always) {
        return;
    }
    echo '<div class="id-cell"><span class="id-label">' . htmlspecialchars($label) . '</span>'
       . '<span class="id-value">' . htmlspecialchars($value !== '' ? $value : '—') . '</span></div>';
}

/** Render a back-of-card field row. */
function sid_row(string $label, $value): void
{
    $value = trim((string)$value);
    if ($value === '') {
        return;
    }
    echo '<div class="bk-field"><span class="bk-label">' . htmlspecialchars($label) . '</span>'
       . '<span class="bk-value">' . htmlspecialchars($value) . '</span></div>';
}

$barcode_src = 'https://barcode.tec-it.com/barcode.ashx?data=' . urlencode($barcode_data)
    . '&code=Code128&translate-esc=on&unit=Fit&dpi=96&imagetype=Gif&rotation=0&color=%23000000&bgcolor=%23ffffff&qunit=Mm&quiet=0';
$barcode_fallback = generateBarcodeDataURL($barcode_data, 200, 50);
$barcode_fallback_small = generateBarcodeDataURL($barcode_data, 190, 46);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employment ID Card - <?php echo htmlspecialchars($full_name); ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Roboto', 'Segoe UI', Arial, sans-serif;
            background: #eef1f6;
            padding: 40px 20px 80px;
            color: #0f172a;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .toolbar {
            max-width: 1100px; margin: 0 auto 26px;
            display: flex; justify-content: space-between; align-items: center;
            gap: 12px; flex-wrap: wrap;
        }
        .toolbar h1 { font-size: 18px; font-weight: 700; }
        .toolbar p { font-size: 12.5px; color: #64748b; margin-top: 3px; }
        .toolbar-actions { display: flex; gap: 8px; }
        .btn {
            display: inline-flex; align-items: center; gap: 6px;
            height: 38px; padding: 0 18px; border-radius: 8px;
            font-size: 13px; font-weight: 600; text-decoration: none; cursor: pointer;
            border: 1px solid #cbd5e1; background: #fff; color: #0f172a;
        }
        .btn.primary { background: #1e3a8a; border-color: #1e3a8a; color: #fff; }
        .btn:hover { opacity: .92; }

        .section-title {
            max-width: 1100px; margin: 0 auto 14px; font-size: 12px; font-weight: 700;
            letter-spacing: 1px; text-transform: uppercase; color: #64748b;
        }

        .id-card-container {
            display: flex; gap: 40px; flex-wrap: wrap; justify-content: center;
            margin: 0 auto 48px;
        }

        /* ---------- ID card ---------- */
        .id-card {
            width: 350px; min-height: 550px;
            background: #fff; border-radius: 15px;
            box-shadow: 0 8px 24px rgba(15,23,42,0.15);
            overflow: hidden;
            display: flex; flex-direction: column;
        }
        .id-card-front, .id-card-back { flex: 1; display: flex; flex-direction: column; }

        .id-header {
            background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 100%);
            padding: 18px 20px 46px; text-align: center; color: #fff;
        }
        .school-logo-id {
            width: 52px; height: 52px; object-fit: contain; margin-bottom: 8px;
            background: #fff; border-radius: 50%; padding: 6px;
        }
        .school-name-id { font-size: 15px; font-weight: 700; margin-bottom: 3px; }
        .id-title { font-size: 10px; font-weight: 600; letter-spacing: 1px; opacity: .92; }

        .employee-photo-id {
            width: 120px; height: 138px; object-fit: cover;
            border: 4px solid #1e3a8a; border-radius: 10px;
            margin: -34px auto 12px; display: block; background: #fff;
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }
        .photo-placeholder {
            display: flex; flex-direction: column; align-items: center; justify-content: center;
            gap: 6px; color: #94a3b8; background: #f1f5f9;
        }
        .photo-placeholder svg { width: 42px; height: 42px; }
        .photo-placeholder span { font-size: 9px; font-weight: 700; letter-spacing: .5px; }

        .id-content { padding: 0 20px 16px; }
        .employee-name-id {
            text-align: center; font-size: 18px; font-weight: 700;
            color: #1e3a8a; margin-bottom: 3px;
        }
        .employee-role-id { text-align: center; font-size: 12px; color: #64748b; margin-bottom: 14px; }

        .id-grid {
            display: grid; grid-template-columns: 1fr 1fr; gap: 10px 16px;
            border-top: 1px solid #e2e8f0; padding-top: 12px;
        }
        .id-cell { display: flex; flex-direction: column; gap: 1px; min-width: 0; }
        .id-label { font-size: 8.5px; text-transform: uppercase; letter-spacing: .4px; color: #94a3b8; font-weight: 700; }
        .id-value { font-size: 12px; color: #0f172a; font-weight: 600; word-break: break-word; }

        .id-footer {
            margin-top: auto; background: #f8fafc; padding: 14px;
            text-align: center; border-top: 1px solid #e2e8f0;
        }
        .barcode { width: 200px; height: 54px; margin: 0 auto 6px; display: flex; align-items: center; justify-content: center; }
        .barcode img { max-width: 100%; max-height: 100%; object-fit: contain; }
        .employee-number-large { font-size: 15px; font-weight: 700; color: #1e3a8a; letter-spacing: 2px; }

        /* ---------- Back ---------- */
        .id-card-back { background: linear-gradient(to bottom, #f8fafc 0%, #ffffff 60%); padding: 18px; }
        .back-header {
            text-align: center; margin-bottom: 14px; padding: 12px;
            background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 100%);
            border-radius: 8px; color: #fff;
        }
        .back-title { font-size: 14px; font-weight: 700; margin-bottom: 3px; }
        .back-sub { font-size: 9.5px; opacity: .92; }

        .bk-section {
            background: #fff; padding: 12px; border-radius: 8px; margin-bottom: 10px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.06); border-left: 4px solid #1e3a8a;
        }
        .bk-section.warn { border-left-color: #f59e0b; }
        .bk-section-title { font-size: 11px; font-weight: 700; color: #1e3a8a; margin-bottom: 8px; }
        .bk-section.warn .bk-section-title { color: #b45309; }
        .bk-field { display: flex; justify-content: space-between; gap: 10px; margin-bottom: 6px; }
        .bk-field:last-child { margin-bottom: 0; }
        .bk-label { font-size: 8.5px; text-transform: uppercase; letter-spacing: .4px; color: #94a3b8; font-weight: 700; padding-top: 1px; }
        .bk-value { font-size: 11px; color: #0f172a; font-weight: 500; text-align: right; word-break: break-word; }

        .instructions { font-size: 9.5px; color: #9a3412; line-height: 1.5; }
        .instructions ul { margin: 0 0 0 14px; padding: 0; }
        .instructions li { margin-bottom: 3px; }

        .signature-section { margin-top: auto; padding-top: 14px; border-top: 2px dashed #e2e8f0; text-align: center; }
        .signature-title { font-size: 9.5px; font-weight: 700; color: #1e3a8a; margin-bottom: 6px; text-transform: uppercase; letter-spacing: .5px; }
        .signature-image { max-width: 120px; max-height: 44px; object-fit: contain; display: block; margin: 0 auto; }
        .signature-label { font-size: 9px; color: #94a3b8; padding-top: 4px; display: block; font-style: italic; }

        /* ---------- Badge ---------- */
        .badge-wrap { display: flex; justify-content: center; }
        .badge {
            width: 320px; background: #fff; border-radius: 16px; overflow: hidden;
            box-shadow: 0 10px 26px rgba(15,23,42,0.18); border: 1px solid #e2e8f0;
        }
        .badge-slot { height: 16px; display: flex; align-items: center; justify-content: center; background: #0f172a; }
        .badge-slot span { width: 54px; height: 6px; border-radius: 4px; background: #334155; }
        .badge-header {
            background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 100%);
            color: #fff; text-align: center; padding: 16px 16px 40px;
        }
        .badge-school { font-size: 14px; font-weight: 700; }
        .badge-sub { font-size: 9.5px; letter-spacing: 1.5px; text-transform: uppercase; opacity: .9; margin-top: 3px; }
        .badge-photo {
            width: 128px; height: 148px; border-radius: 10px; object-fit: cover;
            border: 4px solid #fff; margin: -32px auto 12px; display: block;
            background: #f1f5f9; box-shadow: 0 4px 10px rgba(0,0,0,.18);
        }
        .badge-body { padding: 0 22px 16px; text-align: center; }
        .badge-name { font-size: 19px; font-weight: 700; color: #1e3a8a; }
        .badge-role {
            display: inline-block; margin: 8px 0 14px; font-size: 10px; font-weight: 700; letter-spacing: .6px;
            text-transform: uppercase; color: #1e3a8a; background: #dbeafe; border: 1px solid #bfdbfe;
            padding: 4px 12px; border-radius: 999px;
        }
        .badge-rows { text-align: left; border-top: 1px solid #e2e8f0; }
        .badge-row { display: flex; justify-content: space-between; gap: 10px; padding: 8px 0; border-bottom: 1px solid #eef2f7; font-size: 11.5px; }
        .badge-row span:first-child { color: #64748b; font-weight: 600; }
        .badge-row span:last-child { color: #0f172a; font-weight: 600; text-align: right; }
        .badge-barcode { text-align: center; padding: 12px; background: #f8fafc; border-top: 1px solid #e2e8f0; }
        .badge-barcode img { max-width: 190px; height: 46px; }

        @media print {
            body { background: #fff; padding: 0; }
            .no-print { display: none !important; }
            .id-card-container { gap: 0; page-break-after: always; }
            .id-card, .badge { box-shadow: none; page-break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <div>
            <h1>Employment ID Card &amp; Badge</h1>
            <p><?php echo htmlspecialchars($full_name); ?> &middot; <?php echo htmlspecialchars($employee_id ?: 'No ID'); ?> &middot; <?php echo htmlspecialchars($position ?: 'Employee'); ?></p>
        </div>
        <div class="toolbar-actions">
            <a href="staff.php" class="btn">&#8592; Back to Staff</a>
            <button class="btn primary" onclick="window.print()">&#128424; Print</button>
        </div>
    </div>

    <!-- ============================ ID CARD ============================ -->
    <div class="section-title no-print">Employment ID Card</div>
    <div class="id-card-container">
        <!-- Front -->
        <div class="id-card">
            <div class="id-card-front">
                <div class="id-header">
                    <?php if (!empty($school['school_logo']) && file_exists($school['school_logo'])): ?>
                        <img src="<?php echo htmlspecialchars($school['school_logo']); ?>" alt="Logo" class="school-logo-id">
                    <?php endif; ?>
                    <div class="school-name-id"><?php echo htmlspecialchars($school_name); ?></div>
                    <div class="id-title">EMPLOYMENT IDENTIFICATION CARD</div>
                </div>

                <?php if ($has_photo): ?>
                    <img src="<?php echo htmlspecialchars($photo); ?>" alt="Employee Photo" class="employee-photo-id">
                <?php else: ?>
                    <div class="employee-photo-id photo-placeholder">
                        <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>
                        <span>NO PHOTO</span>
                    </div>
                <?php endif; ?>

                <div class="id-content">
                    <div class="employee-name-id"><?php echo htmlspecialchars($full_name); ?></div>
                    <div class="employee-role-id"><?php echo htmlspecialchars($position ?: 'Staff'); ?></div>

                    <div class="id-grid">
                        <?php
                        sid_cell('Employment ID', $employee_id, true);
                        sid_cell('Department', $department);
                        sid_cell('Employment Type', $employment_type);
                        sid_cell('National ID', $national_id);
                        sid_cell('Date of Birth', $profile['date_of_birth'] ? date('d M Y', strtotime($profile['date_of_birth'])) : '');
                        sid_cell('Date Joined', $joining_date ? date('d M Y', strtotime($joining_date)) : '');
                        sid_cell('Work Station', $profile['work_location']);
                        sid_cell('Valid Through', $valid_through, true);
                        ?>
                    </div>
                </div>

                <div class="id-footer">
                    <div class="barcode">
                        <img src="<?php echo $barcode_src; ?>" alt="Barcode"
                             onerror="this.onerror=null;this.src='<?php echo $barcode_fallback; ?>';">
                    </div>
                    <div class="employee-number-large"><?php echo htmlspecialchars($employee_id ?: '-'); ?></div>
                </div>
            </div>
        </div>

        <!-- Back -->
        <div class="id-card">
            <div class="id-card-back">
                <div class="back-header">
                    <div class="back-title">IMPORTANT INFORMATION</div>
                    <div class="back-sub">Property of <?php echo htmlspecialchars($school_name); ?></div>
                </div>

                <div class="bk-section">
                    <div class="bk-section-title">&#128657; Emergency Contact</div>
                    <?php
                    sid_row('Next of Kin', $profile['kin_name'] ?: '');
                    sid_row('Relationship', $profile['kin_relationship']);
                    sid_row('Kin Phone', $profile['kin_phone']);
                    sid_row('Employee Phone', $user['phone']);
                    ?>
                </div>

                <div class="bk-section">
                    <div class="bk-section-title">&#127968; School Contacts</div>
                    <?php
                    sid_row('Phone', $school['school_phone'] ?? '');
                    sid_row('Email', $school['school_email'] ?? '');
                    sid_row('Address', $school['school_address'] ?? '');
                    ?>
                </div>

                <div class="bk-section warn">
                    <div class="bk-section-title">&#128203; Conditions of Use</div>
                    <div class="instructions">
                        <ul>
                            <li>Remains the property of the school and must be surrendered on exit.</li>
                            <li>Must be carried at all times while on school premises.</li>
                            <li>Report loss or damage immediately; a replacement fee applies.</li>
                            <li>Not transferable. Misuse may lead to disciplinary action.</li>
                        </ul>
                    </div>
                </div>

                <div class="signature-section">
                    <div class="signature-title">Authorised Signature</div>
                    <?php if ($signature_path): ?>
                        <img src="<?php echo htmlspecialchars($signature_path); ?>" alt="Signature" class="signature-image">
                        <span class="signature-label"><?php echo htmlspecialchars($signer_name); ?></span>
                    <?php else: ?>
                        <div style="height:44px;display:flex;align-items:center;justify-content:center;color:#cbd5e1;font-size:10px;font-style:italic;">[No signature uploaded]</div>
                        <span class="signature-label"><?php echo htmlspecialchars($signer_name); ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================ BADGE ============================ -->
    <div class="section-title no-print">Employee Badge</div>
    <div class="badge-wrap">
        <div class="badge">
            <div class="badge-slot"><span></span></div>
            <div class="badge-header">
                <?php if (!empty($school['school_logo']) && file_exists($school['school_logo'])): ?>
                    <img src="<?php echo htmlspecialchars($school['school_logo']); ?>" alt="Logo" style="width:44px;height:44px;object-fit:contain;margin-bottom:6px;">
                <?php endif; ?>
                <div class="badge-school"><?php echo htmlspecialchars($school_name); ?></div>
                <div class="badge-sub">Staff Badge</div>
            </div>

            <?php if ($has_photo): ?>
                <img src="<?php echo htmlspecialchars($photo); ?>" alt="Employee Photo" class="badge-photo">
            <?php else: ?>
                <div class="badge-photo photo-placeholder">
                    <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>
                    <span>NO PHOTO</span>
                </div>
            <?php endif; ?>

            <div class="badge-body">
                <div class="badge-name"><?php echo htmlspecialchars($full_name); ?></div>
                <div class="badge-role"><?php echo htmlspecialchars($position ?: 'Staff'); ?></div>

                <div class="badge-rows">
                    <div class="badge-row"><span>ID No.</span><span><?php echo htmlspecialchars($employee_id ?: '-'); ?></span></div>
                    <?php if ($department): ?>
                    <div class="badge-row"><span>Department</span><span><?php echo htmlspecialchars($department); ?></span></div>
                    <?php endif; ?>
                    <?php if ($profile['work_location']): ?>
                    <div class="badge-row"><span>Station</span><span><?php echo htmlspecialchars($profile['work_location']); ?></span></div>
                    <?php endif; ?>
                    <div class="badge-row"><span>Type</span><span><?php echo htmlspecialchars($employment_type); ?></span></div>
                </div>
            </div>

            <div class="badge-barcode">
                <img src="<?php echo $barcode_src; ?>" alt="Barcode"
                     onerror="this.onerror=null;this.src='<?php echo $barcode_fallback_small; ?>';">
            </div>
        </div>
    </div>
</body>
</html>
