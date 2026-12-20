<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

// Make sure the optional Ministry identity column exists (student UPI / ULI).
try {
    ensure_general_info_columns($db);
} catch (Throwable $e) {
    // Ignore — the view simply falls back to the existing columns.
}

$student_id = $_GET['id'] ?? '';

if (empty($student_id)) {
    header('Location: students');
    exit;
}

// Get student details with class and parent info
$stmt = $db->prepare("
    SELECT s.*, c.class_name, c.grade_level, c.stream_name,
           p.full_name as parent_name, p.email as parent_email,
           par.phone as parent_phone,
           par.national_id as parent_national_id, par.occupation as parent_occupation,
           par.address as parent_address, par.emergency_contact
    FROM students s
    LEFT JOIN classes c ON s.class_id = c.id
    LEFT JOIN student_parents sp ON s.id = sp.student_id
    LEFT JOIN parents par ON sp.parent_id = par.id
    LEFT JOIN users p ON par.user_id = p.id
    WHERE s.id = ?
    LIMIT 1
");
$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    header('Location: students');
    exit;
}

// Get student documents
$stmt = $db->prepare("
    SELECT * FROM student_documents 
    WHERE student_id = ? 
    ORDER BY id DESC
");
$stmt->execute([$student_id]);
$documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Student Details - " . $student['first_name'] . ' ' . $student['last_name'];
include 'includes/header.php';
?>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    background: #f5f5f5;
    font-family: 'Roboto', sans-serif;
}

.details-container {
    width: 100%;
    padding: 0;
}

.back-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 20px;
    background: white;
    border: none;
    border-radius: 4px;
    text-decoration: none;
    color: #5f6368;
    font-size: 14px;
    font-weight: 500;
    margin: 16px 24px;
    transition: all 0.2s;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
}

.back-btn:hover {
    background: #f8f9fa;
    color: #1976d2;
    box-shadow: 0 2px 8px rgba(0,0,0,0.15);
}

.student-header {
    background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
    padding: 48px 24px;
    color: white;
    display: flex;
    gap: 32px;
    align-items: center;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.student-photo-large {
    width: 150px;
    height: 150px;
    border-radius: 50%;
    object-fit: cover;
    border: 4px solid white;
    box-shadow: 0 4px 12px rgba(0,0,0,0.2);
}

.photo-placeholder-large {
    width: 150px;
    height: 150px;
    border-radius: 50%;
    background: rgba(255,255,255,0.2);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 64px;
    border: 4px solid white;
    box-shadow: 0 4px 12px rgba(0,0,0,0.2);
}

.student-header-info {
    flex: 1;
}

.student-name {
    font-size: 32px;
    font-weight: 500;
    margin: 0 0 8px 0;
    color: white;
}

.student-admission {
    font-size: 18px;
    opacity: 0.9;
    margin: 0 0 20px 0;
}

.status-badges {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
}

.status-badge {
    padding: 8px 16px;
    border-radius: 20px;
    font-size: 14px;
    font-weight: 500;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: white;
    color: #1976d2;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.status-active {
    background: white;
    color: #2e7d32;
}

.status-inactive {
    background: white;
    color: #c62828;
}

.info-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
    gap: 24px;
    padding: 24px;
    max-width: 100%;
}

.info-card {
    background: white;
    border-radius: 8px;
    padding: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    transition: all 0.3s;
}

.info-card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    transform: translateY(-2px);
}

.info-card-title {
    font-size: 18px;
    font-weight: 500;
    color: #1976d2;
    margin: 0 0 20px 0;
    display: flex;
    align-items: center;
    gap: 8px;
    padding-bottom: 12px;
    border-bottom: 2px solid #e3f2fd;
}

.info-card-title .mi {
    color: #1976d2;
}

.info-row {
    display: flex;
    padding: 12px 0;
    border-bottom: 1px solid #f5f5f5;
}

.info-row:last-child {
    border-bottom: none;
}

.info-label {
    font-weight: 500;
    color: #5f6368;
    min-width: 150px;
    font-size: 14px;
}

.info-value {
    color: #202124;
    flex: 1;
    font-size: 14px;
}

.documents-section {
    background: white;
    border-radius: 8px;
    padding: 24px;
    margin: 0 24px 24px 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.documents-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.document-card {
    background: #f8f9fa;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    padding: 20px;
    transition: all 0.3s;
}

.document-card:hover {
    border-color: #1976d2;
    box-shadow: 0 4px 12px rgba(25, 118, 210, 0.15);
    transform: translateY(-2px);
}

.document-icon {
    width: 56px;
    height: 56px;
    border-radius: 8px;
    background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    margin-bottom: 16px;
}

.document-title {
    font-weight: 500;
    color: #202124;
    margin-bottom: 8px;
    font-size: 15px;
}

.document-meta {
    font-size: 13px;
    color: #5f6368;
    margin-bottom: 16px;
}

.document-actions {
    display: flex;
    gap: 8px;
}

.doc-btn {
    flex: 1;
    padding: 10px 16px;
    border: none;
    border-radius: 4px;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    text-decoration: none;
    transition: all 0.2s;
}

.doc-btn-primary {
    background: #1976d2;
    color: white;
}

.doc-btn-primary:hover {
    background: #1565c0;
    box-shadow: 0 2px 8px rgba(25, 118, 210, 0.3);
}

.doc-btn-secondary {
    background: white;
    color: #1976d2;
    border: 1px solid #1976d2;
}

.doc-btn-secondary:hover {
    background: #e3f2fd;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #5f6368;
}

.empty-state .mi {
    font-size: 80px;
    color: #dadce0;
    margin-bottom: 16px;
}

@media (max-width: 768px) {
    .student-header {
        flex-direction: column;
        text-align: center;
        padding: 32px 16px;
    }
    
    .info-grid {
        grid-template-columns: 1fr;
        padding: 16px;
    }
    
    .documents-section {
        margin: 0 16px 16px 16px;
    }
    
    .documents-grid {
        grid-template-columns: 1fr;
    }
}

@media print {
    .back-btn, .document-actions {
        display: none;
    }
    
    body {
        background: white;
    }
}

/* Compact monochrome layout */
.details-container { padding: 0; }
.back-btn {
    height: 30px;
    padding: 0 12px;
    margin: 0 0 12px;
    gap: 6px;
    background: var(--mono-surface);
    border: 1px solid var(--mono-border-strong);
    border-radius: 6px;
    color: var(--mono-text);
    font-size: 12px;
    font-weight: 500;
    box-shadow: none;
}
.back-btn:hover {
    background: var(--mono-hover);
    color: var(--mono-text);
    box-shadow: none;
}
.back-btn .mi { font-size: 16px; }

.student-header {
    background: var(--mono-surface);
    border: 1px solid var(--mono-border);
    border-radius: 10px;
    padding: 16px 18px;
    gap: 16px;
    color: var(--mono-text);
    box-shadow: none;
}
.student-photo-large,
.photo-placeholder-large {
    width: 64px;
    height: 64px;
    border: 1px solid var(--mono-border);
    background: var(--mono-surface-2);
    color: var(--mono-text);
    font-size: 30px;
    box-shadow: none;
}
.photo-placeholder-large .mi { font-size: 30px !important; }
.student-name {
    font-size: 20px;
    font-weight: 600;
    line-height: 1.3;
    color: var(--mono-text);
    margin: 0 0 2px;
}
.student-admission {
    font-size: 12.5px;
    color: var(--mono-muted);
    margin: 0 0 10px;
    opacity: 1;
}
.status-badges { gap: 6px; }
.status-badge {
    padding: 3px 9px;
    border: 1px solid var(--mono-border);
    border-radius: 999px;
    background: var(--mono-surface-2);
    color: var(--mono-text);
    font-size: 10px;
    font-weight: 600;
    letter-spacing: .4px;
    text-transform: uppercase;
    box-shadow: none;
}
.status-badge .mi { font-size: 13px !important; }
.status-badge.status-active {
    background: var(--mono-solid);
    border-color: var(--mono-border-strong);
    color: var(--mono-on-solid);
}
.status-badge.status-inactive {
    background: transparent;
    border-style: dashed;
    border-color: var(--mono-border-strong);
    color: var(--mono-text);
}

.info-grid {
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 12px;
    padding: 12px 0 0;
}
.info-card {
    padding: 14px 16px;
    border-radius: 10px;
    box-shadow: none !important;
    border: 1px solid var(--mono-border);
    background: var(--mono-surface);
}
.info-card:hover { box-shadow: none; transform: none; }
.info-card-title {
    font-size: 13.5px;
    font-weight: 600;
    color: var(--mono-text);
    margin: 0 0 4px;
    gap: 6px;
    padding-bottom: 8px;
    border-bottom: 1px solid var(--mono-border);
}
.info-card-title .mi { font-size: 16px; color: var(--mono-muted); }
.info-row { padding: 7px 0; border-bottom: 1px solid var(--mono-border); }
.info-label {
    min-width: 130px;
    font-size: 11.5px;
    font-weight: 500;
    color: var(--mono-muted);
}
.info-value { font-size: 12.5px; color: var(--mono-text); }

.documents-section {
    padding: 14px 16px;
    margin: 12px 0 0;
    border-radius: 10px;
    border: 1px solid var(--mono-border);
    background: var(--mono-surface);
    box-shadow: none;
}
.documents-grid { gap: 10px; margin-top: 10px; }
.document-card {
    padding: 12px;
    border-radius: 10px;
    background: var(--mono-surface-2);
    border: 1px solid var(--mono-border);
}
.document-card:hover {
    border-color: var(--mono-border-strong);
    box-shadow: none;
    transform: none;
}
.document-icon {
    width: 34px;
    height: 34px;
    border-radius: 8px;
    margin-bottom: 8px;
    background: var(--mono-solid);
    color: var(--mono-on-solid);
}
.document-icon .mi { font-size: 18px; }
.document-title { font-size: 12.5px; font-weight: 600; color: var(--mono-text); margin-bottom: 2px; }
.document-meta { font-size: 11px; color: var(--mono-muted); margin-bottom: 8px; }
.doc-btn {
    height: 28px;
    padding: 0 10px;
    border-radius: 6px;
    font-size: 11.5px;
}
.doc-btn-primary {
    background: var(--mono-solid);
    color: var(--mono-on-solid);
    border: 1px solid var(--mono-border-strong);
}
.doc-btn-primary:hover { background: var(--mono-text-2); box-shadow: none; }
.doc-btn-secondary {
    background: transparent;
    color: var(--mono-text);
    border: 1px solid var(--mono-border-strong);
}
.doc-btn-secondary:hover { background: var(--mono-hover); }
.empty-state { padding: 36px 20px; }
.empty-state .mi { font-size: 44px; color: var(--mono-muted); margin-bottom: 8px; }
</style>

<div class="details-container">
    <a href="students" class="back-btn">
        <span class="mi mi-arrow_back"></span>
        Back to Students
    </a>
    
    <!-- Student Header -->
    <div class="student-header">
        <div>
            <?php if (!empty($student['photo']) && file_exists($student['photo'])): ?>
                <img src="<?php echo htmlspecialchars($student['photo']); ?>" alt="Student Photo" class="student-photo-large">
            <?php else: ?>
                <div class="photo-placeholder-large">
                    <span class="mi mi-person" style="font-size: 64px;"></span>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="student-header-info">
            <h1 class="student-name"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></h1>
            <p class="student-admission">Admission No: <?php echo htmlspecialchars($student['admission_number']); ?></p>
            
            <div class="status-badges">
                <span class="status-badge <?php echo $student['status'] === 'active' ? 'status-active' : 'status-inactive'; ?>">
                    <span class="mi <?php echo 'mi-' . ($student['status'] === 'active' ? 'check_circle' : 'cancel'); ?>" style="font-size: 16px;"></span>
                    <?php echo ucfirst($student['status']); ?>
                </span>
                
                <span class="status-badge" style="background: #e3f2fd; color: #1976d2;">
                    <span class="mi mi-school" style="font-size: 16px;"></span>
                    <?php echo htmlspecialchars($student['class_name'] ?? 'No Class'); ?>
                </span>
                
                <span class="status-badge" style="background: #fff3e0; color: #f57c00;">
                    <span class="mi <?php echo 'mi-' . ($student['student_type'] === 'Boarding' ? 'hotel' : 'home'); ?>" style="font-size: 16px;"></span>
                    <?php echo htmlspecialchars($student['student_type'] ?? 'Not specified'); ?>
                </span>
            </div>
        </div>
    </div>
    
    <!-- Information Grid -->
    <div class="info-grid">
        <!-- Personal Information -->
        <div class="info-card">
            <h3 class="info-card-title">
                <span class="mi mi-person"></span>
                Personal Information
            </h3>
            
            <div class="info-row">
                <span class="info-label">Full Name:</span>
                <span class="info-value"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></span>
            </div>
            
            <div class="info-row">
                <span class="info-label">Date of Birth:</span>
                <span class="info-value"><?php echo $student['date_of_birth'] ? date('M d, Y', strtotime($student['date_of_birth'])) : 'Not set'; ?></span>
            </div>
            
            <div class="info-row">
                <span class="info-label">Gender:</span>
                <span class="info-value"><?php echo htmlspecialchars($student['gender'] ?? 'Not specified'); ?></span>
            </div>
            
            <div class="info-row">
                <span class="info-label">Blood Group:</span>
                <span class="info-value"><?php echo htmlspecialchars($student['blood_group'] ?? 'Not specified'); ?></span>
            </div>
            
            <div class="info-row">
                <span class="info-label">Religion:</span>
                <span class="info-value"><?php echo htmlspecialchars($student['religion'] ?? 'Not specified'); ?></span>
            </div>
            
            <div class="info-row">
                <span class="info-label">Nationality:</span>
                <span class="info-value"><?php echo htmlspecialchars($student['nationality'] ?? 'Not specified'); ?></span>
            </div>
            
            <div class="info-row">
                <span class="info-label">UPI / ULI Number:</span>
                <span class="info-value"><?php echo htmlspecialchars($student['upi_number'] ?? 'Not specified'); ?></span>
            </div>
        </div>
        
        <!-- Academic Information -->
        <div class="info-card">
            <h3 class="info-card-title">
                <span class="mi mi-school"></span>
                Academic Information
            </h3>
            
            <div class="info-row">
                <span class="info-label">Class:</span>
                <span class="info-value"><?php echo htmlspecialchars($student['class_name'] ?? 'Not assigned'); ?></span>
            </div>
            
            <div class="info-row">
                <span class="info-label">Grade Level:</span>
                <span class="info-value"><?php echo htmlspecialchars($student['grade_level'] ?? 'N/A'); ?></span>
            </div>
            
            <div class="info-row">
                <span class="info-label">Stream:</span>
                <span class="info-value"><?php echo htmlspecialchars($student['stream_name'] ?? 'N/A'); ?></span>
            </div>
            
            <div class="info-row">
                <span class="info-label">Admission Date:</span>
                <span class="info-value"><?php echo date('M d, Y', strtotime($student['admission_date'])); ?></span>
            </div>
            
            <div class="info-row">
                <span class="info-label">Student Type:</span>
                <span class="info-value"><?php echo htmlspecialchars($student['student_type'] ?? 'Not specified'); ?></span>
            </div>
            
            <div class="info-row">
                <span class="info-label">Transport Mode:</span>
                <span class="info-value"><?php echo htmlspecialchars($student['transport_mode'] ?? 'Not specified'); ?></span>
            </div>
        </div>
        
        <!-- Parent/Guardian Information -->
        <div class="info-card">
            <h3 class="info-card-title">
                <span class="mi mi-family_restroom"></span>
                Parent/Guardian Information
            </h3>
            
            <div class="info-row">
                <span class="info-label">Name:</span>
                <span class="info-value"><?php echo htmlspecialchars($student['parent_name'] ?? 'Not set'); ?></span>
            </div>
            
            <div class="info-row">
                <span class="info-label">Email:</span>
                <span class="info-value"><?php echo htmlspecialchars($student['parent_email'] ?? 'Not set'); ?></span>
            </div>
            
            <div class="info-row">
                <span class="info-label">Phone:</span>
                <span class="info-value"><?php echo htmlspecialchars($student['parent_phone'] ?? 'Not set'); ?></span>
            </div>
            
            <div class="info-row">
                <span class="info-label">National ID:</span>
                <span class="info-value"><?php echo htmlspecialchars($student['parent_national_id'] ?? 'Not set'); ?></span>
            </div>
            
            <div class="info-row">
                <span class="info-label">Occupation:</span>
                <span class="info-value"><?php echo htmlspecialchars($student['parent_occupation'] ?? 'Not specified'); ?></span>
            </div>
            
            <div class="info-row">
                <span class="info-label">Emergency Contact:</span>
                <span class="info-value"><?php echo htmlspecialchars($student['emergency_contact'] ?? 'Not set'); ?></span>
            </div>
        </div>
        
        <!-- Contact & Address -->
        <div class="info-card">
            <h3 class="info-card-title">
                <span class="mi mi-location_on"></span>
                Contact & Address
            </h3>
            
            <div class="info-row">
                <span class="info-label">Address:</span>
                <span class="info-value"><?php echo htmlspecialchars($student['address'] ?? 'Not provided'); ?></span>
            </div>
            
            <?php if ($student['student_type'] === 'Boarding'): ?>
            <div class="info-row">
                <span class="info-label">House:</span>
                <span class="info-value"><?php echo htmlspecialchars($student['house'] ?? 'Not assigned'); ?></span>
            </div>
            
            <div class="info-row">
                <span class="info-label">Dormitory:</span>
                <span class="info-value"><?php echo htmlspecialchars($student['dormitory'] ?? 'Not assigned'); ?></span>
            </div>
            
            <div class="info-row">
                <span class="info-label">Bed Number:</span>
                <span class="info-value"><?php echo htmlspecialchars($student['bed_number'] ?? 'Not assigned'); ?></span>
            </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Documents Section -->
    <div class="documents-section">
        <h3 class="info-card-title">
            <span class="mi mi-folder"></span>
            Documents (<?php echo count($documents); ?>)
        </h3>
        
        <?php if (empty($documents)): ?>
        <div class="empty-state">
            <span class="mi mi-folder_open"></span>
            <p>No documents uploaded yet</p>
        </div>
        <?php else: ?>
        <div class="documents-grid">
            <?php foreach ($documents as $doc): ?>
            <div class="document-card">
                <div class="document-icon">
                    <span class="mi mi-description"></span>
                </div>
                
                <div class="document-title"><?php echo htmlspecialchars($doc['document_title']); ?></div>
                <div class="document-meta">
                    <?php if (isset($doc['created_at'])): ?>
                    Uploaded: <?php echo date('M d, Y', strtotime($doc['created_at'])); ?>
                    <?php else: ?>
                    Document file
                    <?php endif; ?>
                </div>
                
                <div class="document-actions">
                    <a href="<?php echo htmlspecialchars($doc['file_path']); ?>" target="_blank" class="doc-btn doc-btn-secondary">
                        <span class="mi mi-visibility" style="font-size: 16px;"></span>
                        View
                    </a>
                    <a href="<?php echo htmlspecialchars($doc['file_path']); ?>" download class="doc-btn doc-btn-primary">
                        <span class="mi mi-download" style="font-size: 16px;"></span>
                        Download
                    </a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
