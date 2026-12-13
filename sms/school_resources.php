<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';
$activeTab = $_GET['tab'] ?? 'videos';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    
    try {
        // Add Video
        if ($action == 'add_video') {
            $title = sanitize($_POST['title']);
            $description = sanitize($_POST['description']);
            $video_url = sanitize($_POST['video_url']);
            $thumbnail_url = sanitize($_POST['thumbnail_url']);
            $category = sanitize($_POST['category']);
            
            $stmt = $db->prepare("INSERT INTO school_videos (title, description, video_url, thumbnail_url, category, status) VALUES (?, ?, ?, ?, ?, 'active')");
            $stmt->execute([$title, $description, $video_url, $thumbnail_url, $category]);
            
            $message = "Video added successfully!";
            $message_type = 'success';
            $activeTab = 'videos';
        }
        
        // Edit Video
        if ($action == 'edit_video') {
            $id = (int)$_POST['id'];
            $title = sanitize($_POST['title']);
            $description = sanitize($_POST['description']);
            $video_url = sanitize($_POST['video_url']);
            $thumbnail_url = sanitize($_POST['thumbnail_url']);
            $category = sanitize($_POST['category']);
            
            $stmt = $db->prepare("UPDATE school_videos SET title = ?, description = ?, video_url = ?, thumbnail_url = ?, category = ? WHERE id = ?");
            $stmt->execute([$title, $description, $video_url, $thumbnail_url, $category, $id]);
            
            $message = "Video updated successfully!";
            $message_type = 'success';
            $activeTab = 'videos';
        }
        
        // Delete Video
        if ($action == 'delete_video') {
            $id = (int)$_POST['id'];
            $stmt = $db->prepare("UPDATE school_videos SET status = 'inactive' WHERE id = ?");
            $stmt->execute([$id]);
            
            $message = "Video deleted successfully!";
            $message_type = 'success';
            $activeTab = 'videos';
        }
        
        // Add Book
        if ($action == 'add_book') {
            $title = sanitize($_POST['title']);
            $description = sanitize($_POST['description']);
            $file_url = sanitize($_POST['file_url']);
            $file_type = sanitize($_POST['file_type']);
            $file_size = sanitize($_POST['file_size']);
            $category = sanitize($_POST['category']);
            $grade_level = sanitize($_POST['grade_level']);
            $subject = sanitize($_POST['subject']);
            
            $stmt = $db->prepare("INSERT INTO school_books (title, description, file_url, file_type, file_size, category, grade_level, subject, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active')");
            $stmt->execute([$title, $description, $file_url, $file_type, $file_size, $category, $grade_level, $subject]);
            
            $message = "Book added successfully!";
            $message_type = 'success';
            $activeTab = 'books';
        }
        
        // Edit Book
        if ($action == 'edit_book') {
            $id = (int)$_POST['id'];
            $title = sanitize($_POST['title']);
            $description = sanitize($_POST['description']);
            $file_url = sanitize($_POST['file_url']);
            $file_type = sanitize($_POST['file_type']);
            $file_size = sanitize($_POST['file_size']);
            $category = sanitize($_POST['category']);
            $grade_level = sanitize($_POST['grade_level']);
            $subject = sanitize($_POST['subject']);
            
            $stmt = $db->prepare("UPDATE school_books SET title = ?, description = ?, file_url = ?, file_type = ?, file_size = ?, category = ?, grade_level = ?, subject = ? WHERE id = ?");
            $stmt->execute([$title, $description, $file_url, $file_type, $file_size, $category, $grade_level, $subject, $id]);
            
            $message = "Book updated successfully!";
            $message_type = 'success';
            $activeTab = 'books';
        }
        
        // Delete Book
        if ($action == 'delete_book') {
            $id = (int)$_POST['id'];
            $stmt = $db->prepare("UPDATE school_books SET status = 'inactive' WHERE id = ?");
            $stmt->execute([$id]);
            
            $message = "Book deleted successfully!";
            $message_type = 'success';
            $activeTab = 'books';
        }
        
        // Add Gallery Photo
        if ($action == 'add_gallery') {
            $title = sanitize($_POST['title']);
            $description = sanitize($_POST['description']);
            $image_url = sanitize($_POST['image_url']);
            $category = sanitize($_POST['category']);
            $event_date = sanitize($_POST['event_date']);
            
            $stmt = $db->prepare("INSERT INTO school_gallery (title, description, image_url, category, event_date, status) VALUES (?, ?, ?, ?, ?, 'active')");
            $stmt->execute([$title, $description, $image_url, $category, $event_date]);
            
            $message = "Gallery photo added successfully!";
            $message_type = 'success';
            $activeTab = 'gallery';
        }
        
        // Edit Gallery Photo
        if ($action == 'edit_gallery') {
            $id = (int)$_POST['id'];
            $title = sanitize($_POST['title']);
            $description = sanitize($_POST['description']);
            $image_url = sanitize($_POST['image_url']);
            $category = sanitize($_POST['category']);
            $event_date = sanitize($_POST['event_date']);
            
            $stmt = $db->prepare("UPDATE school_gallery SET title = ?, description = ?, image_url = ?, category = ?, event_date = ? WHERE id = ?");
            $stmt->execute([$title, $description, $image_url, $category, $event_date, $id]);
            
            $message = "Gallery photo updated successfully!";
            $message_type = 'success';
            $activeTab = 'gallery';
        }
        
        // Delete Gallery Photo
        if ($action == 'delete_gallery') {
            $id = (int)$_POST['id'];
            $stmt = $db->prepare("UPDATE school_gallery SET status = 'inactive' WHERE id = ?");
            $stmt->execute([$id]);
            
            $message = "Gallery photo deleted successfully!";
            $message_type = 'success';
            $activeTab = 'gallery';
        }
        
        // Add History Entry
        if ($action == 'add_history') {
            $year = sanitize($_POST['year']);
            $title = sanitize($_POST['title']);
            $description = sanitize($_POST['description']);
            $image_url = sanitize($_POST['image_url']);
            $display_order = (int)$_POST['display_order'];
            
            $stmt = $db->prepare("INSERT INTO school_history (year, title, description, image_url, display_order, status) VALUES (?, ?, ?, ?, ?, 'active')");
            $stmt->execute([$year, $title, $description, $image_url, $display_order]);
            
            $message = "History entry added successfully!";
            $message_type = 'success';
            $activeTab = 'history';
        }
        
        // Edit History Entry
        if ($action == 'edit_history') {
            $id = (int)$_POST['id'];
            $year = sanitize($_POST['year']);
            $title = sanitize($_POST['title']);
            $description = sanitize($_POST['description']);
            $image_url = sanitize($_POST['image_url']);
            $display_order = (int)$_POST['display_order'];
            
            $stmt = $db->prepare("UPDATE school_history SET year = ?, title = ?, description = ?, image_url = ?, display_order = ? WHERE id = ?");
            $stmt->execute([$year, $title, $description, $image_url, $display_order, $id]);
            
            $message = "History entry updated successfully!";
            $message_type = 'success';
            $activeTab = 'history';
        }
        
        // Delete History Entry
        if ($action == 'delete_history') {
            $id = (int)$_POST['id'];
            $stmt = $db->prepare("UPDATE school_history SET status = 'inactive' WHERE id = ?");
            $stmt->execute([$id]);
            
            $message = "History entry deleted successfully!";
            $message_type = 'success';
            $activeTab = 'history';
        }
        
        // Add Top Performer
        if ($action == 'add_performer') {
            $student_id = (int)$_POST['student_id'];
            $academic_year = sanitize($_POST['academic_year']);
            $exam_type = sanitize($_POST['exam_type']);
            $position = (int)$_POST['position'];
            $total_marks = (float)$_POST['total_marks'];
            $average_marks = (float)$_POST['average_marks'];
            $grade = sanitize($_POST['grade']);
            $photo_url = sanitize($_POST['photo_url']);
            $achievements = sanitize($_POST['achievements']);
            
            $stmt = $db->prepare("INSERT INTO school_top_performers (student_id, academic_year, exam_type, position, total_marks, average_marks, grade, photo_url, achievements, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')");
            $stmt->execute([$student_id, $academic_year, $exam_type, $position, $total_marks, $average_marks, $grade, $photo_url, $achievements]);
            
            $message = "Top performer added successfully!";
            $message_type = 'success';
            $activeTab = 'performers';
        }
        
        // Edit Top Performer
        if ($action == 'edit_performer') {
            $id = (int)$_POST['id'];
            $student_id = (int)$_POST['student_id'];
            $academic_year = sanitize($_POST['academic_year']);
            $exam_type = sanitize($_POST['exam_type']);
            $position = (int)$_POST['position'];
            $total_marks = (float)$_POST['total_marks'];
            $average_marks = (float)$_POST['average_marks'];
            $grade = sanitize($_POST['grade']);
            $photo_url = sanitize($_POST['photo_url']);
            $achievements = sanitize($_POST['achievements']);
            
            $stmt = $db->prepare("UPDATE school_top_performers SET student_id = ?, academic_year = ?, exam_type = ?, position = ?, total_marks = ?, average_marks = ?, grade = ?, photo_url = ?, achievements = ? WHERE id = ?");
            $stmt->execute([$student_id, $academic_year, $exam_type, $position, $total_marks, $average_marks, $grade, $photo_url, $achievements, $id]);
            
            $message = "Top performer updated successfully!";
            $message_type = 'success';
            $activeTab = 'performers';
        }
        
        // Delete Top Performer
        if ($action == 'delete_performer') {
            $id = (int)$_POST['id'];
            $stmt = $db->prepare("UPDATE school_top_performers SET status = 'inactive' WHERE id = ?");
            $stmt->execute([$id]);
            
            $message = "Top performer deleted successfully!";
            $message_type = 'success';
            $activeTab = 'performers';
        }
        
        // Add Award
        if ($action == 'add_award') {
            $award_name = sanitize($_POST['award_name']);
            $description = sanitize($_POST['description']);
            $category = sanitize($_POST['category']);
            $year_won = sanitize($_POST['year_won']);
            $competition_name = sanitize($_POST['competition_name']);
            $image_url = sanitize($_POST['image_url']);
            $certificate_url = sanitize($_POST['certificate_url']);
            $display_order = (int)$_POST['display_order'];
            
            $stmt = $db->prepare("INSERT INTO school_awards (award_name, description, category, year_won, competition_name, image_url, certificate_url, display_order, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active')");
            $stmt->execute([$award_name, $description, $category, $year_won, $competition_name, $image_url, $certificate_url, $display_order]);
            
            $message = "Award added successfully!";
            $message_type = 'success';
            $activeTab = 'awards';
        }
        
        // Edit Award
        if ($action == 'edit_award') {
            $id = (int)$_POST['id'];
            $award_name = sanitize($_POST['award_name']);
            $description = sanitize($_POST['description']);
            $category = sanitize($_POST['category']);
            $year_won = sanitize($_POST['year_won']);
            $competition_name = sanitize($_POST['competition_name']);
            $image_url = sanitize($_POST['image_url']);
            $certificate_url = sanitize($_POST['certificate_url']);
            $display_order = (int)$_POST['display_order'];
            
            $stmt = $db->prepare("UPDATE school_awards SET award_name = ?, description = ?, category = ?, year_won = ?, competition_name = ?, image_url = ?, certificate_url = ?, display_order = ? WHERE id = ?");
            $stmt->execute([$award_name, $description, $category, $year_won, $competition_name, $image_url, $certificate_url, $display_order, $id]);
            
            $message = "Award updated successfully!";
            $message_type = 'success';
            $activeTab = 'awards';
        }
        
        // Delete Award
        if ($action == 'delete_award') {
            $id = (int)$_POST['id'];
            $stmt = $db->prepare("UPDATE school_awards SET status = 'inactive' WHERE id = ?");
            $stmt->execute([$id]);
            
            $message = "Award deleted successfully!";
            $message_type = 'success';
            $activeTab = 'awards';
        }
        
    } catch (Exception $e) {
        $message = "Error: " . $e->getMessage();
        $message_type = 'error';
    }
}

$page_title = "School Resources Management";
include 'includes/header.php';
?>

<style>
.resources-container {
    max-width: 100%;
    margin: 0 auto;
}

.resources-tabs {
    display: flex;
    gap: 8px;
    border-bottom: 2px solid #e0e0e0;
    margin-bottom: 24px;
    overflow-x: auto;
    background: white;
    padding: 0 20px;
    border-radius: 8px 8px 0 0;
}

.tab-button {
    padding: 16px 24px;
    background: none;
    border: none;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
    color: #5f6368;
    border-bottom: 3px solid transparent;
    transition: all 0.2s;
    white-space: nowrap;
    display: flex;
    align-items: center;
    gap: 8px;
}

.tab-button.active {
    color: #1976d2;
    border-bottom-color: #1976d2;
}

.tab-button:hover {
    background: #f8f9fa;
    color: #1976d2;
}

.tab-content {
    display: none;
    animation: fadeIn 0.3s;
}

.tab-content.active {
    display: block;
}

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
}

.resource-card {
    background: white;
    border-radius: 8px;
    padding: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin-bottom: 20px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 20px;
    margin-bottom: 24px;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    font-weight: 500;
    margin-bottom: 8px;
    color: #202124;
    font-size: 14px;
}

.form-control {
    width: 100%;
    padding: 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    box-sizing: border-box;
    transition: border-color 0.2s;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.2);
}

.btn-primary {
    background: #1976d2;
    color: white;
    padding: 12px 24px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: background 0.2s;
}

.btn-primary:hover {
    background: #1565c0;
}

.btn-danger {
    background: #d32f2f;
    color: white;
    padding: 8px 16px;
    border: none;
    border-radius: 4px;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.btn-danger:hover {
    background: #c62828;
}

.btn-edit {
    background: #f57c00;
    color: white;
    padding: 8px 16px;
    border: none;
    border-radius: 4px;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-right: 8px;
}

.btn-edit:hover {
    background: #e65100;
}

.alert {
    padding: 12px 16px;
    border-radius: 4px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 12px;
    animation: slideIn 0.3s;
}

@keyframes slideIn {
    from { opacity: 0; transform: translateX(-20px); }
    to { opacity: 1; transform: translateX(0); }
}

.alert-success {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 4px solid #4caf50;
}

.alert-error {
    background: #ffebee;
    color: #c62828;
    border-left: 4px solid #f44336;
}

.data-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 20px;
}

.data-table th {
    background: #f8f9fa;
    padding: 12px;
    text-align: left;
    font-weight: 500;
    color: #202124;
    border-bottom: 2px solid #e0e0e0;
}

.data-table td {
    padding: 12px;
    border-bottom: 1px solid #e0e0e0;
}

.data-table tr:hover {
    background: #f8f9fa;
}

.upload-progress {
    display: inline-block;
    width: 16px;
    height: 16px;
    border: 2px solid #f3f3f3;
    border-top: 2px solid #1976d2;
    border-radius: 50%;
    animation: spin 1s linear infinite;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

@media (max-width: 768px) {
    .form-grid {
        grid-template-columns: 1fr;
    }
    
    .resources-tabs {
        padding: 0 12px;
    }
    
    .tab-button {
        padding: 12px 16px;
        font-size: 13px;
    }
}

/* Compact monochrome layout */
.resource-card {
    padding: 14px 16px !important;
    border: 1px solid var(--mono-border) !important;
    border-radius: 10px !important;
    background: var(--mono-surface) !important;
    box-shadow: none !important;
    margin-bottom: 14px !important;
}
.form-grid { gap: 12px !important; margin-bottom: 14px !important; }
.resources-tabs {
    background: var(--mono-surface) !important;
    border: 1px solid var(--mono-border) !important;
    border-radius: 10px !important;
    padding: 4px !important;
    gap: 2px !important;
}
.tab-button {
    border-radius: 6px !important;
    font-size: 12px !important;
    font-weight: 500 !important;
    color: var(--mono-text-2) !important;
    border-bottom: none !important;
}
.tab-button.active {
    background: var(--mono-solid) !important;
    color: var(--mono-on-solid) !important;
}
</style>

<div class="resources-container">
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <span class="material-icons"><?php echo $message_type == 'success' ? 'check_circle' : 'error'; ?></span>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>

    <div style="margin-bottom: 24px;">
        <h2 style="margin: 0 0 8px 0; display: flex; align-items: center; gap: 12px;">
            <span class="material-icons" style="font-size: 32px; color: #1976d2;">library_books</span>
            School Resources Management
        </h2>
        <p style="margin: 0; color: #5f6368;">Manage videos, books, gallery, history, top performers, and awards</p>
    </div>

    <div class="resources-tabs">
        <button class="tab-button <?php echo $activeTab == 'videos' ? 'active' : ''; ?>" onclick="switchTab('videos')">
            <span class="material-icons">play_circle</span>
            <span>Videos</span>
        </button>
        <button class="tab-button <?php echo $activeTab == 'books' ? 'active' : ''; ?>" onclick="switchTab('books')">
            <span class="material-icons">menu_book</span>
            <span>Books</span>
        </button>
        <button class="tab-button <?php echo $activeTab == 'gallery' ? 'active' : ''; ?>" onclick="switchTab('gallery')">
            <span class="material-icons">photo_library</span>
            <span>Gallery</span>
        </button>
        <button class="tab-button <?php echo $activeTab == 'history' ? 'active' : ''; ?>" onclick="switchTab('history')">
            <span class="material-icons">history_edu</span>
            <span>History</span>
        </button>
        <button class="tab-button <?php echo $activeTab == 'performers' ? 'active' : ''; ?>" onclick="switchTab('performers')">
            <span class="material-icons">emoji_events</span>
            <span>Top Performers</span>
        </button>
        <button class="tab-button <?php echo $activeTab == 'awards' ? 'active' : ''; ?>" onclick="switchTab('awards')">
            <span class="material-icons">military_tech</span>
            <span>Awards</span>
        </button>
    </div>

    <!-- Videos Tab -->
    <div id="videos-tab" class="tab-content <?php echo $activeTab == 'videos' ? 'active' : ''; ?>">
        
        <!-- Add Video Form -->
        <div class="resource-card">
            <h3 style="margin: 0 0 20px 0; display: flex; align-items: center; gap: 8px;">
                <span class="material-icons" style="color: #1976d2;">add_circle</span>
                Add New Video
            </h3>
            
            <form method="POST">
                <input type="hidden" name="action" value="add_video">
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Video Title *</label>
                        <input type="text" name="title" class="form-control" required placeholder="e.g., School Annual Day 2026">
                    </div>
                    
                    <div class="form-group">
                        <label>Category</label>
                        <input type="text" name="category" class="form-control" placeholder="e.g., Events, Sports, Academic">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Description *</label>
                    <textarea name="description" class="form-control" rows="3" required placeholder="Brief description of the video"></textarea>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Video URL *</label>
                        <input type="url" name="video_url" id="video_url" class="form-control" required placeholder="https://youtube.com/watch?v=...">
                        <small style="color: #5f6368; font-size: 12px;">YouTube, Vimeo, or direct video link (required)</small>
                    </div>
                    
                    <div class="form-group">
                        <label>Thumbnail (Upload or URL)</label>
                        <div style="display: flex; gap: 8px; margin-bottom: 8px;">
                            <input type="file" id="thumbnail_file" accept="image/*" class="form-control" style="flex: 1;" onchange="uploadFile(this, 'thumbnail_url', 'video_thumbnail')">
                            <button type="button" class="btn-edit" onclick="document.getElementById('thumbnail_file').value=''; document.getElementById('thumbnail_url').value=''; document.getElementById('thumbnail_preview').style.display='none';">
                                <span class="material-icons" style="font-size: 16px;">clear</span>
                            </button>
                        </div>
                        <input type="url" name="thumbnail_url" id="thumbnail_url" class="form-control" placeholder="Or paste URL: https://example.com/thumbnail.jpg">
                        <div id="thumbnail_preview" style="display: none; margin-top: 8px;">
                            <img src="" style="max-width: 200px; max-height: 150px; border-radius: 4px; border: 1px solid #e0e0e0;">
                        </div>
                        <small style="color: #5f6368; font-size: 12px;">Upload image or paste URL (optional)</small>
                    </div>
                </div>
                
                <button type="submit" class="btn-primary">
                    <span class="material-icons">save</span>
                    Add Video
                </button>
            </form>
        </div>
        
        <!-- Videos List -->
        <div class="resource-card">
            <h3 style="margin: 0 0 20px 0;">Existing Videos</h3>
            
            <?php
            $stmt = $db->query("SELECT * FROM school_videos WHERE status = 'active' ORDER BY created_at DESC");
            $videos = $stmt->fetchAll(PDO::FETCH_ASSOC);
            ?>
            
            <?php if (empty($videos)): ?>
                <p style="text-align: center; color: #5f6368; padding: 40px;">No videos added yet</p>
            <?php else: ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Category</th>
                            <th>Views</th>
                            <th>Added</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($videos as $video): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($video['title']); ?></td>
                            <td><?php echo htmlspecialchars($video['category'] ?? 'N/A'); ?></td>
                            <td><?php echo number_format($video['views']); ?></td>
                            <td><?php echo date('M j, Y', strtotime($video['created_at'])); ?></td>
                            <td>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Delete this video?');">
                                    <input type="hidden" name="action" value="delete_video">
                                    <input type="hidden" name="id" value="<?php echo $video['id']; ?>">
                                    <button type="submit" class="btn-danger">
                                        <span class="material-icons" style="font-size: 16px;">delete</span>
                                        Delete
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <!-- Books Tab -->
    <div id="books-tab" class="tab-content <?php echo $activeTab == 'books' ? 'active' : ''; ?>">
        
        <!-- Add Book Form -->
        <div class="resource-card">
            <h3 style="margin: 0 0 20px 0; display: flex; align-items: center; gap: 8px;">
                <span class="material-icons" style="color: #1976d2;">add_circle</span>
                Add New Book/Document
            </h3>
            
            <form method="POST">
                <input type="hidden" name="action" value="add_book">
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Book Title *</label>
                        <input type="text" name="title" class="form-control" required placeholder="e.g., Mathematics Grade 8">
                    </div>
                    
                    <div class="form-group">
                        <label>Category</label>
                        <input type="text" name="category" class="form-control" placeholder="e.g., Textbook, Workbook, Guide">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Description *</label>
                    <textarea name="description" class="form-control" rows="3" required placeholder="Brief description of the book"></textarea>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Book File (Upload or URL) *</label>
                        <div style="display: flex; gap: 8px; margin-bottom: 8px;">
                            <input type="file" id="book_file" accept=".pdf,.doc,.docx,.epub,.txt" class="form-control" style="flex: 1;" onchange="uploadFile(this, 'file_url', 'book')">
                            <button type="button" class="btn-edit" onclick="document.getElementById('book_file').value=''; document.getElementById('file_url').value=''; document.getElementById('file_size').value='';">
                                <span class="material-icons" style="font-size: 16px;">clear</span>
                            </button>
                        </div>
                        <input type="url" name="file_url" id="file_url" class="form-control" placeholder="Or paste URL: https://example.com/book.pdf">
                        <small style="color: #5f6368; font-size: 12px;">Upload file (PDF, DOC, DOCX, EPUB) or paste URL</small>
                    </div>
                    
                    <div class="form-group">
                        <label>File Type</label>
                        <select name="file_type" class="form-control">
                            <option value="PDF">PDF</option>
                            <option value="DOC">DOC</option>
                            <option value="DOCX">DOCX</option>
                            <option value="EPUB">EPUB</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>File Size</label>
                        <input type="text" name="file_size" id="file_size" class="form-control" placeholder="e.g., 5.2 MB" readonly>
                        <small style="color: #5f6368; font-size: 12px;">Auto-filled when uploading</small>
                    </div>
                    
                    <div class="form-group">
                        <label>Grade Level</label>
                        <input type="text" name="grade_level" class="form-control" placeholder="e.g., Grade 8, Form 1">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Subject</label>
                    <input type="text" name="subject" class="form-control" placeholder="e.g., Mathematics, English, Science">
                </div>
                
                <button type="submit" class="btn-primary">
                    <span class="material-icons">save</span>
                    Add Book
                </button>
            </form>
        </div>
        
        <!-- Books List -->
        <div class="resource-card">
            <h3 style="margin: 0 0 20px 0;">Existing Books</h3>
            
            <?php
            $stmt = $db->query("SELECT * FROM school_books WHERE status = 'active' ORDER BY created_at DESC");
            $books = $stmt->fetchAll(PDO::FETCH_ASSOC);
            ?>
            
            <?php if (empty($books)): ?>
                <p style="text-align: center; color: #5f6368; padding: 40px;">No books added yet</p>
            <?php else: ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Subject</th>
                            <th>Grade</th>
                            <th>Downloads</th>
                            <th>Added</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($books as $book): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($book['title']); ?></td>
                            <td><?php echo htmlspecialchars($book['subject'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($book['grade_level'] ?? 'N/A'); ?></td>
                            <td><?php echo number_format($book['downloads']); ?></td>
                            <td><?php echo date('M j, Y', strtotime($book['created_at'])); ?></td>
                            <td>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Delete this book?');">
                                    <input type="hidden" name="action" value="delete_book">
                                    <input type="hidden" name="id" value="<?php echo $book['id']; ?>">
                                    <button type="submit" class="btn-danger">
                                        <span class="material-icons" style="font-size: 16px;">delete</span>
                                        Delete
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <!-- Gallery Tab -->
    <div id="gallery-tab" class="tab-content <?php echo $activeTab == 'gallery' ? 'active' : ''; ?>">
        
        <!-- Add Gallery Photo Form -->
        <div class="resource-card">
            <h3 style="margin: 0 0 20px 0; display: flex; align-items: center; gap: 8px;">
                <span class="material-icons" style="color: #1976d2;">add_circle</span>
                Add New Gallery Photo
            </h3>
            
            <form method="POST">
                <input type="hidden" name="action" value="add_gallery">
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Photo Title *</label>
                        <input type="text" name="title" class="form-control" required placeholder="e.g., Sports Day 2026">
                    </div>
                    
                    <div class="form-group">
                        <label>Category</label>
                        <input type="text" name="category" class="form-control" placeholder="e.g., Events, Sports, Graduation">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Description *</label>
                    <textarea name="description" class="form-control" rows="3" required placeholder="Brief description of the photo"></textarea>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Photo (Upload or URL) *</label>
                        <div style="display: flex; gap: 8px; margin-bottom: 8px;">
                            <input type="file" id="gallery_file" accept="image/*" class="form-control" style="flex: 1;" onchange="uploadFile(this, 'image_url', 'image')">
                            <button type="button" class="btn-edit" onclick="document.getElementById('gallery_file').value=''; document.getElementById('image_url').value=''; document.getElementById('gallery_preview').style.display='none';">
                                <span class="material-icons" style="font-size: 16px;">clear</span>
                            </button>
                        </div>
                        <input type="url" name="image_url" id="image_url" class="form-control" placeholder="Or paste URL: https://example.com/photo.jpg">
                        <div id="gallery_preview" style="display: none; margin-top: 8px;">
                            <img src="" style="max-width: 200px; max-height: 150px; border-radius: 4px; border: 1px solid #e0e0e0;">
                        </div>
                        <small style="color: #5f6368; font-size: 12px;">Upload image or paste URL</small>
                    </div>
                    
                    <div class="form-group">
                        <label>Event Date</label>
                        <input type="date" name="event_date" class="form-control">
                    </div>
                </div>
                
                <button type="submit" class="btn-primary">
                    <span class="material-icons">save</span>
                    Add Photo
                </button>
            </form>
        </div>
        
        <!-- Gallery List -->
        <div class="resource-card">
            <h3 style="margin: 0 0 20px 0;">Existing Gallery Photos</h3>
            
            <?php
            $stmt = $db->query("SELECT * FROM school_gallery WHERE status = 'active' ORDER BY event_date DESC, created_at DESC");
            $photos = $stmt->fetchAll(PDO::FETCH_ASSOC);
            ?>
            
            <?php if (empty($photos)): ?>
                <p style="text-align: center; color: #5f6368; padding: 40px;">No photos added yet</p>
            <?php else: ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Category</th>
                            <th>Event Date</th>
                            <th>Views</th>
                            <th>Added</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($photos as $photo): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($photo['title']); ?></td>
                            <td><?php echo htmlspecialchars($photo['category'] ?? 'N/A'); ?></td>
                            <td><?php echo $photo['event_date'] ? date('M j, Y', strtotime($photo['event_date'])) : 'N/A'; ?></td>
                            <td><?php echo number_format($photo['views']); ?></td>
                            <td><?php echo date('M j, Y', strtotime($photo['created_at'])); ?></td>
                            <td>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Delete this photo?');">
                                    <input type="hidden" name="action" value="delete_gallery">
                                    <input type="hidden" name="id" value="<?php echo $photo['id']; ?>">
                                    <button type="submit" class="btn-danger">
                                        <span class="material-icons" style="font-size: 16px;">delete</span>
                                        Delete
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <!-- History Tab -->
    <div id="history-tab" class="tab-content <?php echo $activeTab == 'history' ? 'active' : ''; ?>">
        
        <!-- Add History Entry Form -->
        <div class="resource-card">
            <h3 style="margin: 0 0 20px 0; display: flex; align-items: center; gap: 8px;">
                <span class="material-icons" style="color: #1976d2;">add_circle</span>
                Add New History Entry
            </h3>
            
            <form method="POST">
                <input type="hidden" name="action" value="add_history">
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Year *</label>
                        <input type="text" name="year" class="form-control" required placeholder="e.g., 1985">
                    </div>
                    
                    <div class="form-group">
                        <label>Display Order</label>
                        <input type="number" name="display_order" class="form-control" value="0" placeholder="0">
                        <small style="color: #5f6368; font-size: 12px;">Lower numbers appear first</small>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Title *</label>
                    <input type="text" name="title" class="form-control" required placeholder="e.g., School Founded">
                </div>
                
                <div class="form-group">
                    <label>Description *</label>
                    <textarea name="description" class="form-control" rows="4" required placeholder="Detailed description of this historical event"></textarea>
                </div>
                
                <div class="form-group">
                    <label>Image (Upload or URL)</label>
                    <div style="display: flex; gap: 8px; margin-bottom: 8px;">
                        <input type="file" id="history_file" accept="image/*" class="form-control" style="flex: 1;" onchange="uploadFile(this, 'history_image_url', 'image')">
                        <button type="button" class="btn-edit" onclick="document.getElementById('history_file').value=''; document.getElementById('history_image_url').value=''; document.getElementById('history_preview').style.display='none';">
                            <span class="material-icons" style="font-size: 16px;">clear</span>
                        </button>
                    </div>
                    <input type="url" name="image_url" id="history_image_url" class="form-control" placeholder="Or paste URL: https://example.com/history-photo.jpg">
                    <div id="history_preview" style="display: none; margin-top: 8px;">
                        <img src="" style="max-width: 200px; max-height: 150px; border-radius: 4px; border: 1px solid #e0e0e0;">
                    </div>
                    <small style="color: #5f6368; font-size: 12px;">Upload image or paste URL (optional)</small>
                </div>
                
                <button type="submit" class="btn-primary">
                    <span class="material-icons">save</span>
                    Add History Entry
                </button>
            </form>
        </div>
        
        <!-- History List -->
        <div class="resource-card">
            <h3 style="margin: 0 0 20px 0;">Existing History Entries</h3>
            
            <?php
            $stmt = $db->query("SELECT * FROM school_history WHERE status = 'active' ORDER BY year DESC, display_order ASC");
            $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
            ?>
            
            <?php if (empty($history)): ?>
                <p style="text-align: center; color: #5f6368; padding: 40px;">No history entries added yet</p>
            <?php else: ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Year</th>
                            <th>Title</th>
                            <th>Description</th>
                            <th>Order</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $item): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($item['year']); ?></td>
                            <td><?php echo htmlspecialchars($item['title']); ?></td>
                            <td><?php echo htmlspecialchars(substr($item['description'], 0, 100)) . '...'; ?></td>
                            <td><?php echo $item['display_order']; ?></td>
                            <td>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Delete this history entry?');">
                                    <input type="hidden" name="action" value="delete_history">
                                    <input type="hidden" name="id" value="<?php echo $item['id']; ?>">
                                    <button type="submit" class="btn-danger">
                                        <span class="material-icons" style="font-size: 16px;">delete</span>
                                        Delete
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <!-- Top Performers Tab -->
    <div id="performers-tab" class="tab-content <?php echo $activeTab == 'performers' ? 'active' : ''; ?>">
        
        <!-- Add Top Performer Form -->
        <div class="resource-card">
            <h3 style="margin: 0 0 20px 0; display: flex; align-items: center; gap: 8px;">
                <span class="material-icons" style="color: #1976d2;">add_circle</span>
                Add New Top Performer
            </h3>
            
            <form method="POST">
                <input type="hidden" name="action" value="add_performer">
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Student *</label>
                        <select name="student_id" class="form-control" required>
                            <option value="">Select Student</option>
                            <?php
                            $students = $db->query("SELECT id, first_name, last_name, admission_number FROM students WHERE status = 'active' ORDER BY first_name")->fetchAll(PDO::FETCH_ASSOC);
                            foreach ($students as $student) {
                                echo '<option value="' . $student['id'] . '">' . htmlspecialchars($student['first_name'] . ' ' . $student['last_name'] . ' (' . $student['admission_number'] . ')') . '</option>';
                            }
                            ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>Academic Year *</label>
                        <input type="text" name="academic_year" class="form-control" required placeholder="e.g., 2026">
                    </div>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Exam Type *</label>
                        <input type="text" name="exam_type" class="form-control" required placeholder="e.g., End of Year, KCPE">
                    </div>
                    
                    <div class="form-group">
                        <label>Position *</label>
                        <input type="number" name="position" class="form-control" required placeholder="1">
                    </div>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Total Marks *</label>
                        <input type="number" step="0.01" name="total_marks" class="form-control" required placeholder="500">
                    </div>
                    
                    <div class="form-group">
                        <label>Average Marks *</label>
                        <input type="number" step="0.01" name="average_marks" class="form-control" required placeholder="85.5">
                    </div>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Grade *</label>
                        <input type="text" name="grade" class="form-control" required placeholder="e.g., A">
                    </div>
                    
                    <div class="form-group">
                        <label>Photo (Upload or URL)</label>
                        <div style="display: flex; gap: 8px; margin-bottom: 8px;">
                            <input type="file" id="performer_file" accept="image/*" class="form-control" style="flex: 1;" onchange="uploadFile(this, 'photo_url', 'image')">
                            <button type="button" class="btn-edit" onclick="document.getElementById('performer_file').value=''; document.getElementById('photo_url').value=''; document.getElementById('performer_preview').style.display='none';">
                                <span class="material-icons" style="font-size: 16px;">clear</span>
                            </button>
                        </div>
                        <input type="url" name="photo_url" id="photo_url" class="form-control" placeholder="Or paste URL: https://example.com/student-photo.jpg">
                        <div id="performer_preview" style="display: none; margin-top: 8px;">
                            <img src="" style="max-width: 200px; max-height: 150px; border-radius: 4px; border: 1px solid #e0e0e0;">
                        </div>
                        <small style="color: #5f6368; font-size: 12px;">Upload image or paste URL (optional)</small>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Achievements</label>
                    <textarea name="achievements" class="form-control" rows="3" placeholder="Additional achievements and awards"></textarea>
                </div>
                
                <button type="submit" class="btn-primary">
                    <span class="material-icons">save</span>
                    Add Top Performer
                </button>
            </form>
        </div>
        
        <!-- Top Performers List -->
        <div class="resource-card">
            <h3 style="margin: 0 0 20px 0;">Existing Top Performers</h3>
            
            <?php
            $stmt = $db->query("
                SELECT tp.*, s.first_name, s.last_name, s.admission_number
                FROM school_top_performers tp
                JOIN students s ON tp.student_id = s.id
                WHERE tp.status = 'active'
                ORDER BY tp.academic_year DESC, tp.position ASC
            ");
            $performers = $stmt->fetchAll(PDO::FETCH_ASSOC);
            ?>
            
            <?php if (empty($performers)): ?>
                <p style="text-align: center; color: #5f6368; padding: 40px;">No top performers added yet</p>
            <?php else: ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Year</th>
                            <th>Exam</th>
                            <th>Position</th>
                            <th>Average</th>
                            <th>Grade</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($performers as $performer): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($performer['first_name'] . ' ' . $performer['last_name']); ?></td>
                            <td><?php echo htmlspecialchars($performer['academic_year']); ?></td>
                            <td><?php echo htmlspecialchars($performer['exam_type']); ?></td>
                            <td><?php echo $performer['position']; ?></td>
                            <td><?php echo number_format($performer['average_marks'], 2); ?>%</td>
                            <td><?php echo htmlspecialchars($performer['grade']); ?></td>
                            <td>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Delete this top performer?');">
                                    <input type="hidden" name="action" value="delete_performer">
                                    <input type="hidden" name="id" value="<?php echo $performer['id']; ?>">
                                    <button type="submit" class="btn-danger">
                                        <span class="material-icons" style="font-size: 16px;">delete</span>
                                        Delete
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <!-- Awards Tab -->
    <div id="awards-tab" class="tab-content <?php echo $activeTab == 'awards' ? 'active' : ''; ?>">
        
        <!-- Add Award Form -->
        <div class="resource-card">
            <h3 style="margin: 0 0 20px 0; display: flex; align-items: center; gap: 8px;">
                <span class="material-icons" style="color: #1976d2;">add_circle</span>
                Add New Award
            </h3>
            
            <form method="POST">
                <input type="hidden" name="action" value="add_award">
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Award Name *</label>
                        <input type="text" name="award_name" class="form-control" required placeholder="e.g., Best School in Science">
                    </div>
                    
                    <div class="form-group">
                        <label>Year Won *</label>
                        <input type="text" name="year_won" class="form-control" required placeholder="e.g., 2026">
                    </div>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Category</label>
                        <input type="text" name="category" class="form-control" placeholder="e.g., Academic, Sports, Arts">
                    </div>
                    
                    <div class="form-group">
                        <label>Competition Name</label>
                        <input type="text" name="competition_name" class="form-control" placeholder="e.g., National Science Fair">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Description *</label>
                    <textarea name="description" class="form-control" rows="3" required placeholder="Description of the award and achievement"></textarea>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Award Image (Upload or URL)</label>
                        <div style="display: flex; gap: 8px; margin-bottom: 8px;">
                            <input type="file" id="award_image_file" accept="image/*" class="form-control" style="flex: 1;" onchange="uploadFile(this, 'award_image_url', 'image')">
                            <button type="button" class="btn-edit" onclick="document.getElementById('award_image_file').value=''; document.getElementById('award_image_url').value=''; document.getElementById('award_image_preview').style.display='none';">
                                <span class="material-icons" style="font-size: 16px;">clear</span>
                            </button>
                        </div>
                        <input type="url" name="image_url" id="award_image_url" class="form-control" placeholder="Or paste URL: https://example.com/trophy.jpg">
                        <div id="award_image_preview" style="display: none; margin-top: 8px;">
                            <img src="" style="max-width: 200px; max-height: 150px; border-radius: 4px; border: 1px solid #e0e0e0;">
                        </div>
                        <small style="color: #5f6368; font-size: 12px;">Upload image or paste URL (optional)</small>
                    </div>
                    
                    <div class="form-group">
                        <label>Certificate (Upload or URL)</label>
                        <div style="display: flex; gap: 8px; margin-bottom: 8px;">
                            <input type="file" id="certificate_file" accept=".pdf,image/*" class="form-control" style="flex: 1;" onchange="uploadFile(this, 'certificate_url', 'certificate')">
                            <button type="button" class="btn-edit" onclick="document.getElementById('certificate_file').value=''; document.getElementById('certificate_url').value='';">
                                <span class="material-icons" style="font-size: 16px;">clear</span>
                            </button>
                        </div>
                        <input type="url" name="certificate_url" id="certificate_url" class="form-control" placeholder="Or paste URL: https://example.com/certificate.pdf">
                        <small style="color: #5f6368; font-size: 12px;">Upload PDF/image or paste URL (optional)</small>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Display Order</label>
                    <input type="number" name="display_order" class="form-control" value="0" placeholder="0">
                    <small style="color: #5f6368; font-size: 12px;">Lower numbers appear first</small>
                </div>
                
                <button type="submit" class="btn-primary">
                    <span class="material-icons">save</span>
                    Add Award
                </button>
            </form>
        </div>
        
        <!-- Awards List -->
        <div class="resource-card">
            <h3 style="margin: 0 0 20px 0;">Existing Awards</h3>
            
            <?php
            $stmt = $db->query("SELECT * FROM school_awards WHERE status = 'active' ORDER BY year_won DESC, display_order ASC");
            $awards = $stmt->fetchAll(PDO::FETCH_ASSOC);
            ?>
            
            <?php if (empty($awards)): ?>
                <p style="text-align: center; color: #5f6368; padding: 40px;">No awards added yet</p>
            <?php else: ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Award Name</th>
                            <th>Year</th>
                            <th>Category</th>
                            <th>Competition</th>
                            <th>Order</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($awards as $award): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($award['award_name']); ?></td>
                            <td><?php echo htmlspecialchars($award['year_won']); ?></td>
                            <td><?php echo htmlspecialchars($award['category'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($award['competition_name'] ?? 'N/A'); ?></td>
                            <td><?php echo $award['display_order']; ?></td>
                            <td>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Delete this award?');">
                                    <input type="hidden" name="action" value="delete_award">
                                    <input type="hidden" name="id" value="<?php echo $award['id']; ?>">
                                    <button type="submit" class="btn-danger">
                                        <span class="material-icons" style="font-size: 16px;">delete</span>
                                        Delete
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

</div>

<script>
function switchTab(tabName) {
    // Remove active class from all tabs
    document.querySelectorAll('.tab-button').forEach(btn => btn.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
    
    // Add active class to clicked tab
    event.target.closest('.tab-button').classList.add('active');
    document.getElementById(tabName + '-tab').classList.add('active');
    
    // Update URL without reload
    const url = new URL(window.location);
    url.searchParams.set('tab', tabName);
    window.history.pushState({}, '', url);
}

function uploadFile(fileInput, targetInputId, fileType) {
    const file = fileInput.files[0];
    if (!file) return;
    
    // Show loading indicator
    const originalText = fileInput.parentElement.querySelector('.btn-edit') ? 
        fileInput.parentElement.querySelector('.btn-edit').innerHTML : '';
    
    // Create form data
    const formData = new FormData();
    formData.append('file', file);
    formData.append('file_type', fileType);
    
    // Show uploading message
    const targetInput = document.getElementById(targetInputId);
    const originalPlaceholder = targetInput.placeholder;
    targetInput.placeholder = 'Uploading...';
    targetInput.disabled = true;
    
    // Upload file
    fetch('upload_resource_file.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Set the URL in the target input
            targetInput.value = data.url;
            targetInput.placeholder = originalPlaceholder;
            targetInput.disabled = false;
            
            // If it's a book file, also set the file size
            if (fileType === 'book' && data.size) {
                const fileSizeInput = document.getElementById('file_size');
                if (fileSizeInput) {
                    fileSizeInput.value = data.size;
                }
            }
            
            // Show preview for images
            if (fileType === 'image' || fileType === 'video_thumbnail') {
                const previewId = targetInputId.replace('_url', '_preview');
                const preview = document.getElementById(previewId);
                if (preview) {
                    const img = preview.querySelector('img');
                    if (img) {
                        img.src = data.url;
                        preview.style.display = 'block';
                    }
                }
            }
            
            // Show success message
            showMessage('File uploaded successfully!', 'success');
        } else {
            targetInput.placeholder = originalPlaceholder;
            targetInput.disabled = false;
            showMessage('Upload failed: ' + data.message, 'error');
            fileInput.value = '';
        }
    })
    .catch(error => {
        targetInput.placeholder = originalPlaceholder;
        targetInput.disabled = false;
        showMessage('Upload error: ' + error.message, 'error');
        fileInput.value = '';
    });
}

function showMessage(message, type) {
    // Create alert element
    const alert = document.createElement('div');
    alert.className = 'alert alert-' + type;
    alert.innerHTML = `
        <span class="material-icons">${type === 'success' ? 'check_circle' : 'error'}</span>
        <span>${message}</span>
    `;
    
    // Insert at top of container
    const container = document.querySelector('.resources-container');
    container.insertBefore(alert, container.firstChild);
    
    // Auto-remove after 5 seconds
    setTimeout(() => {
        alert.remove();
    }, 5000);
}
</script>

<?php include 'includes/footer.php'; ?>
