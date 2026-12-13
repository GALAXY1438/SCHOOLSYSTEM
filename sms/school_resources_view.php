<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();

$db = (new Database())->connect();

$page_title = "School Resources";
$page_subtitle = "Videos, Books, Gallery, History & Awards";

// Determine which header to include based on user role
if ($_SESSION['role'] === 'parent') {
    include 'includes/parent_material_header.php';
} elseif ($_SESSION['role'] === 'student') {
    include 'includes/student_header.php';
} else {
    include 'includes/header.php';
}

// Get active tab
$active_tab = $_GET['tab'] ?? 'videos';
?>

<style>
body {
    font-family: 'Roboto', sans-serif;
    background: #f5f5f5;
    padding-bottom: 70px;
}

.resources-container {
    padding: 24px;
    max-width: 1200px;
    margin: 0 auto;
}

.back-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 16px;
    background: white;
    border: none;
    border-radius: 4px;
    text-decoration: none;
    color: #5f6368;
    font-size: 14px;
    font-weight: 500;
    margin-bottom: 24px;
    box-shadow: 0 1px 2px rgba(0,0,0,0.1);
}

.tabs-container {
    background: white;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
    margin-bottom: 24px;
    overflow-x: auto;
}

.tabs {
    display: flex;
    gap: 0;
    padding: 0;
    border-bottom: 2px solid #e0e0e0;
}

.tab {
    padding: 16px 24px;
    background: none;
    border: none;
    border-bottom: 3px solid transparent;
    color: #5f6368;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.3s;
    display: flex;
    align-items: center;
    gap: 8px;
    white-space: nowrap;
}

.tab:hover {
    background: #f5f5f5;
}

.tab.active {
    color: #1976d2;
    border-bottom-color: #1976d2;
}

.content-card {
    background: white;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
    padding: 24px;
    margin-bottom: 24px;
}

.grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 20px;
}

.resource-card {
    background: white;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    overflow: hidden;
    transition: transform 0.3s, box-shadow 0.3s;
    cursor: pointer;
}

.resource-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.resource-image {
    width: 100%;
    height: 180px;
    object-fit: cover;
    background: #e0e0e0;
}

.resource-content {
    padding: 16px;
}

.resource-title {
    font-size: 16px;
    font-weight: 500;
    margin: 0 0 8px 0;
    color: #202124;
}

.resource-description {
    font-size: 13px;
    color: #5f6368;
    margin: 0 0 12px 0;
    line-height: 1.5;
}

.resource-meta {
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 12px;
    color: #5f6368;
}

.resource-meta span {
    display: flex;
    align-items: center;
    gap: 4px;
}

.btn-download {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 16px;
    background: #1976d2;
    color: white;
    border: none;
    border-radius: 6px;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    text-decoration: none;
    transition: background 0.3s;
}

.btn-download:hover {
    background: #1565c0;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #9e9e9e;
}

.empty-state .material-icons {
    font-size: 64px;
    color: #e0e0e0;
    margin-bottom: 16px;
}

.timeline {
    position: relative;
    padding-left: 40px;
}

.timeline::before {
    content: '';
    position: absolute;
    left: 15px;
    top: 0;
    bottom: 0;
    width: 2px;
    background: #e0e0e0;
}

.timeline-item {
    position: relative;
    padding-bottom: 30px;
}

.timeline-item::before {
    content: '';
    position: absolute;
    left: -29px;
    top: 0;
    width: 12px;
    height: 12px;
    border-radius: 50%;
    background: #1976d2;
    border: 3px solid white;
    box-shadow: 0 0 0 2px #1976d2;
}

.timeline-year {
    font-size: 18px;
    font-weight: 600;
    color: #1976d2;
    margin-bottom: 8px;
}

.timeline-content {
    background: #f5f5f5;
    padding: 16px;
    border-radius: 8px;
}

.award-card {
    display: flex;
    gap: 16px;
    padding: 20px;
    background: white;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin-bottom: 16px;
}

.award-image {
    width: 100px;
    height: 100px;
    object-fit: cover;
    border-radius: 8px;
    background: #e0e0e0;
}

.award-content {
    flex: 1;
}

.award-name {
    font-size: 18px;
    font-weight: 600;
    margin: 0 0 8px 0;
    color: #202124;
}

.award-year {
    display: inline-block;
    padding: 4px 12px;
    background: #fff3e0;
    color: #f57c00;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 500;
    margin-bottom: 8px;
}

@media (max-width: 768px) {
    .grid {
        grid-template-columns: 1fr;
    }
    
    .tabs {
        overflow-x: auto;
    }
    
    .tab {
        padding: 12px 16px;
        font-size: 13px;
    }
}

/* Compact monochrome layout */
.content-card {
    padding: 14px 16px !important;
    border: 1px solid var(--mono-border) !important;
    border-radius: 10px !important;
    background: var(--mono-surface) !important;
    box-shadow: none !important;
    margin-bottom: 14px !important;
}
.tabs {
    background: var(--mono-surface) !important;
    border: 1px solid var(--mono-border) !important;
    border-radius: 10px !important;
    padding: 4px !important;
    gap: 2px !important;
}
.tab {
    border-radius: 6px !important;
    font-size: 12px !important;
    font-weight: 500 !important;
    color: var(--mono-text-2) !important;
    border-bottom: none !important;
}
.tab.active {
    background: var(--mono-solid) !important;
    color: var(--mono-on-solid) !important;
}
</style>

    <style>
    @media (min-width: 769px) {
        .mobile-nav {
            display: none !important;
        }
    }
    </style>

<div class="resources-container">
    <a href="<?php echo $_SESSION['role'] === 'parent' ? 'parent_dashboard.php' : 'student_dashboard.php'; ?>" class="back-btn">
        <span class="material-icons">arrow_back</span>
        Back to Dashboard
    </a>
    
    <div class="tabs-container">
        <div class="tabs">
            <a href="?tab=videos" class="tab <?php echo $active_tab === 'videos' ? 'active' : ''; ?>">
                <span class="material-icons">play_circle</span>
                Videos
            </a>
            <a href="?tab=books" class="tab <?php echo $active_tab === 'books' ? 'active' : ''; ?>">
                <span class="material-icons">menu_book</span>
                Books
            </a>
            <a href="?tab=gallery" class="tab <?php echo $active_tab === 'gallery' ? 'active' : ''; ?>">
                <span class="material-icons">photo_library</span>
                Gallery
            </a>
            <a href="?tab=history" class="tab <?php echo $active_tab === 'history' ? 'active' : ''; ?>">
                <span class="material-icons">history_edu</span>
                History
            </a>
            <a href="?tab=performers" class="tab <?php echo $active_tab === 'performers' ? 'active' : ''; ?>">
                <span class="material-icons">emoji_events</span>
                Top Performers
            </a>
            <a href="?tab=awards" class="tab <?php echo $active_tab === 'awards' ? 'active' : ''; ?>">
                <span class="material-icons">military_tech</span>
                Awards
            </a>
        </div>
    </div>
    
    <?php if ($active_tab === 'videos'): ?>
        <?php
        $stmt = $db->query("SELECT * FROM school_videos WHERE status = 'active' ORDER BY created_at DESC");
        $videos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        ?>
        
        <div class="content-card">
            <h2 style="margin: 0 0 20px 0;">School Videos</h2>
            
            <?php if (empty($videos)): ?>
                <div class="empty-state">
                    <span class="material-icons">videocam_off</span>
                    <p>No videos available yet</p>
                </div>
            <?php else: ?>
                <div class="grid">
                    <?php foreach ($videos as $video): ?>
                        <div class="resource-card" onclick="window.open('<?php echo htmlspecialchars($video['video_url']); ?>', '_blank')">
                            <?php if ($video['thumbnail_url']): ?>
                                <img src="<?php echo htmlspecialchars($video['thumbnail_url']); ?>" class="resource-image" alt="<?php echo htmlspecialchars($video['title']); ?>">
                            <?php else: ?>
                                <div class="resource-image" style="display: flex; align-items: center; justify-content: center;">
                                    <span class="material-icons" style="font-size: 64px; color: #9e9e9e;">play_circle</span>
                                </div>
                            <?php endif; ?>
                            <div class="resource-content">
                                <h3 class="resource-title"><?php echo htmlspecialchars($video['title']); ?></h3>
                                <p class="resource-description"><?php echo htmlspecialchars($video['description']); ?></p>
                                <div class="resource-meta">
                                    <span><span class="material-icons" style="font-size: 16px;">visibility</span> <?php echo number_format($video['views']); ?> views</span>
                                    <?php if ($video['category']): ?>
                                        <span><span class="material-icons" style="font-size: 16px;">label</span> <?php echo htmlspecialchars($video['category']); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        
    <?php elseif ($active_tab === 'books'): ?>
        <?php
        $stmt = $db->query("SELECT * FROM school_books WHERE status = 'active' ORDER BY created_at DESC");
        $books = $stmt->fetchAll(PDO::FETCH_ASSOC);
        ?>
        
        <div class="content-card">
            <h2 style="margin: 0 0 20px 0;">School Books & Documents</h2>
            
            <?php if (empty($books)): ?>
                <div class="empty-state">
                    <span class="material-icons">book</span>
                    <p>No books available yet</p>
                </div>
            <?php else: ?>
                <div class="grid">
                    <?php foreach ($books as $book): ?>
                        <div class="resource-card">
                            <div class="resource-image" style="display: flex; align-items: center; justify-content: center; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
                                <span class="material-icons" style="font-size: 64px; color: white;">menu_book</span>
                            </div>
                            <div class="resource-content">
                                <h3 class="resource-title"><?php echo htmlspecialchars($book['title']); ?></h3>
                                <p class="resource-description"><?php echo htmlspecialchars($book['description']); ?></p>
                                <div class="resource-meta" style="margin-bottom: 12px;">
                                    <span><span class="material-icons" style="font-size: 16px;">download</span> <?php echo number_format($book['downloads']); ?> downloads</span>
                                    <?php if ($book['file_size']): ?>
                                        <span><span class="material-icons" style="font-size: 16px;">insert_drive_file</span> <?php echo htmlspecialchars($book['file_size']); ?></span>
                                    <?php endif; ?>
                                </div>
                                <a href="<?php echo htmlspecialchars($book['file_url']); ?>" class="btn-download" download>
                                    <span class="material-icons" style="font-size: 18px;">download</span>
                                    Download
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        
    <?php elseif ($active_tab === 'gallery'): ?>
        <?php
        $stmt = $db->query("SELECT * FROM school_gallery WHERE status = 'active' ORDER BY event_date DESC, created_at DESC");
        $photos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        ?>
        
        <div class="content-card">
            <h2 style="margin: 0 0 20px 0;">School Gallery</h2>
            
            <?php if (empty($photos)): ?>
                <div class="empty-state">
                    <span class="material-icons">photo</span>
                    <p>No photos available yet</p>
                </div>
            <?php else: ?>
                <div class="grid">
                    <?php foreach ($photos as $photo): ?>
                        <div class="resource-card" onclick="window.open('<?php echo htmlspecialchars($photo['image_url']); ?>', '_blank')">
                            <img src="<?php echo htmlspecialchars($photo['image_url']); ?>" class="resource-image" alt="<?php echo htmlspecialchars($photo['title']); ?>">
                            <div class="resource-content">
                                <h3 class="resource-title"><?php echo htmlspecialchars($photo['title']); ?></h3>
                                <p class="resource-description"><?php echo htmlspecialchars($photo['description']); ?></p>
                                <div class="resource-meta">
                                    <?php if ($photo['event_date']): ?>
                                        <span><span class="material-icons" style="font-size: 16px;">event</span> <?php echo date('M j, Y', strtotime($photo['event_date'])); ?></span>
                                    <?php endif; ?>
                                    <?php if ($photo['category']): ?>
                                        <span><span class="material-icons" style="font-size: 16px;">label</span> <?php echo htmlspecialchars($photo['category']); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        
    <?php elseif ($active_tab === 'history'): ?>
        <?php
        $stmt = $db->query("SELECT * FROM school_history WHERE status = 'active' ORDER BY year DESC, display_order ASC");
        $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
        ?>
        
        <div class="content-card">
            <h2 style="margin: 0 0 20px 0;">School History</h2>
            
            <?php if (empty($history)): ?>
                <div class="empty-state">
                    <span class="material-icons">history</span>
                    <p>No history records available yet</p>
                </div>
            <?php else: ?>
                <div class="timeline">
                    <?php foreach ($history as $item): ?>
                        <div class="timeline-item">
                            <div class="timeline-year"><?php echo htmlspecialchars($item['year']); ?></div>
                            <div class="timeline-content">
                                <h3 style="margin: 0 0 8px 0; font-size: 16px;"><?php echo htmlspecialchars($item['title']); ?></h3>
                                <p style="margin: 0; font-size: 14px; color: #5f6368; line-height: 1.6;"><?php echo nl2br(htmlspecialchars($item['description'])); ?></p>
                                <?php if ($item['image_url']): ?>
                                    <img src="<?php echo htmlspecialchars($item['image_url']); ?>" style="width: 100%; max-width: 400px; margin-top: 12px; border-radius: 8px;" alt="<?php echo htmlspecialchars($item['title']); ?>">
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        
    <?php elseif ($active_tab === 'performers'): ?>
        <?php
        $stmt = $db->query("
            SELECT tp.*, s.first_name, s.last_name, s.admission_number, c.class_name
            FROM school_top_performers tp
            JOIN students s ON tp.student_id = s.id
            LEFT JOIN classes c ON s.class_id = c.id
            WHERE tp.status = 'active'
            ORDER BY tp.academic_year DESC, tp.position ASC
        ");
        $performers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        ?>
        
        <div class="content-card">
            <h2 style="margin: 0 0 20px 0;">Top Performers</h2>
            
            <?php if (empty($performers)): ?>
                <div class="empty-state">
                    <span class="material-icons">emoji_events</span>
                    <p>No top performers records available yet</p>
                </div>
            <?php else: ?>
                <div class="grid">
                    <?php foreach ($performers as $performer): ?>
                        <div class="resource-card">
                            <?php if ($performer['photo_url']): ?>
                                <img src="<?php echo htmlspecialchars($performer['photo_url']); ?>" class="resource-image" alt="<?php echo htmlspecialchars($performer['first_name'] . ' ' . $performer['last_name']); ?>">
                            <?php else: ?>
                                <div class="resource-image" style="display: flex; align-items: center; justify-content: center; background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);">
                                    <span class="material-icons" style="font-size: 64px; color: white;">person</span>
                                </div>
                            <?php endif; ?>
                            <div class="resource-content">
                                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
                                    <span style="background: #ffd700; color: #000; padding: 4px 12px; border-radius: 12px; font-weight: 600; font-size: 12px;">
                                        Position <?php echo $performer['position']; ?>
                                    </span>
                                </div>
                                <h3 class="resource-title"><?php echo htmlspecialchars($performer['first_name'] . ' ' . $performer['last_name']); ?></h3>
                                <p class="resource-description">
                                    <?php echo htmlspecialchars($performer['class_name']); ?><br>
                                    <?php echo htmlspecialchars($performer['exam_type']); ?> - <?php echo htmlspecialchars($performer['academic_year']); ?><br>
                                    Average: <?php echo number_format($performer['average_marks'], 2); ?>% | Grade: <?php echo htmlspecialchars($performer['grade']); ?>
                                </p>
                                <?php if ($performer['achievements']): ?>
                                    <p style="font-size: 12px; color: #5f6368; margin-top: 8px;"><?php echo htmlspecialchars($performer['achievements']); ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        
    <?php elseif ($active_tab === 'awards'): ?>
        <?php
        $stmt = $db->query("SELECT * FROM school_awards WHERE status = 'active' ORDER BY year_won DESC, display_order ASC");
        $awards = $stmt->fetchAll(PDO::FETCH_ASSOC);
        ?>
        
        <div class="content-card">
            <h2 style="margin: 0 0 20px 0;">School Awards & Trophies</h2>
            
            <?php if (empty($awards)): ?>
                <div class="empty-state">
                    <span class="material-icons">military_tech</span>
                    <p>No awards records available yet</p>
                </div>
            <?php else: ?>
                <?php foreach ($awards as $award): ?>
                    <div class="award-card">
                        <?php if ($award['image_url']): ?>
                            <img src="<?php echo htmlspecialchars($award['image_url']); ?>" class="award-image" alt="<?php echo htmlspecialchars($award['award_name']); ?>">
                        <?php else: ?>
                            <div class="award-image" style="display: flex; align-items: center; justify-content: center; background: linear-gradient(135deg, #ffd700 0%, #ffed4e 100%);">
                                <span class="material-icons" style="font-size: 48px; color: #f57c00;">emoji_events</span>
                            </div>
                        <?php endif; ?>
                        <div class="award-content">
                            <h3 class="award-name"><?php echo htmlspecialchars($award['award_name']); ?></h3>
                            <span class="award-year"><?php echo htmlspecialchars($award['year_won']); ?></span>
                            <?php if ($award['competition_name']): ?>
                                <p style="font-size: 14px; color: #5f6368; margin: 8px 0;">
                                    <strong>Competition:</strong> <?php echo htmlspecialchars($award['competition_name']); ?>
                                </p>
                            <?php endif; ?>
                            <?php if ($award['category']): ?>
                                <p style="font-size: 13px; color: #5f6368; margin: 4px 0;">
                                    <strong>Category:</strong> <?php echo htmlspecialchars($award['category']); ?>
                                </p>
                            <?php endif; ?>
                            <p style="font-size: 14px; color: #202124; margin: 8px 0; line-height: 1.6;">
                                <?php echo nl2br(htmlspecialchars($award['description'])); ?>
                            </p>
                            <?php if ($award['certificate_url']): ?>
                                <a href="<?php echo htmlspecialchars($award['certificate_url']); ?>" class="btn-download" target="_blank" style="margin-top: 8px;">
                                    <span class="material-icons" style="font-size: 18px;">description</span>
                                    View Certificate
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php
if ($_SESSION['role'] === 'parent') {
    // Mobile navigation for parent
    ?>
    <div class="mobile-nav" style="position: fixed; bottom: 0; left: 0; right: 0; background: white; display: flex; justify-content: space-around; padding: 8px 0; box-shadow: 0 -2px 10px rgba(0,0,0,0.1); z-index: 9999;">
        <a href="parent_dashboard.php" class="mobile-nav-item" style="display: flex; flex-direction: column; align-items: center; text-decoration: none; color: #5f6368; font-size: 12px; padding: 4px 12px;">
            <span class="material-icons" style="font-size: 24px; margin-bottom: 4px;">dashboard</span>
            <span>Dashboard</span>
        </a>
        <a href="fee_statements.php" class="mobile-nav-item" style="display: flex; flex-direction: column; align-items: center; text-decoration: none; color: #5f6368; font-size: 12px; padding: 4px 12px;">
            <span class="material-icons" style="font-size: 24px; margin-bottom: 4px;">receipt</span>
            <span>Fees</span>
        </a>
        <a href="school_resources_view.php" class="mobile-nav-item active" style="display: flex; flex-direction: column; align-items: center; text-decoration: none; color: #1976d2; font-size: 12px; padding: 4px 12px;">
            <span class="material-icons" style="font-size: 24px; margin-bottom: 4px;">library_books</span>
            <span>Resources</span>
        </a>
        <a href="parent_chat.php" class="mobile-nav-item" style="display: flex; flex-direction: column; align-items: center; text-decoration: none; color: #5f6368; font-size: 12px; padding: 4px 12px;">
            <span class="material-icons" style="font-size: 24px; margin-bottom: 4px;">chat</span>
            <span>Chat</span>
        </a>
    </div>
    <?php
}
?>

<?php include 'includes/footer.php'; ?>
