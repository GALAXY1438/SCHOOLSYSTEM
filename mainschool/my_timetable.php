<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('teacher');

$db = (new Database())->connect();

// Get teacher information
$stmt = $db->prepare("SELECT id, user_id FROM teachers WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$teacher = $stmt->fetch();

if (!$teacher) {
    die("Teacher record not found");
}

// Get teacher's name
$stmt = $db->prepare("SELECT full_name FROM users WHERE id = ?");
$stmt->execute([$teacher['user_id']]);
$user = $stmt->fetch();
$teacher_name = $user['full_name'];

// Days of the week
$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];

// Time periods
$periods = [
    ['time' => '8:00 - 9:00', 'label' => 'Period 1'],
    ['time' => '9:00 - 10:00', 'label' => 'Period 2'],
    ['time' => '10:00 - 10:30', 'label' => 'Break'],
    ['time' => '10:30 - 11:30', 'label' => 'Period 3'],
    ['time' => '11:30 - 12:30', 'label' => 'Period 4'],
    ['time' => '12:30 - 1:30', 'label' => 'Lunch'],
    ['time' => '1:30 - 2:30', 'label' => 'Period 5'],
    ['time' => '2:30 - 3:30', 'label' => 'Period 6']
];

// Get teacher's timetable entries
$stmt = $db->prepare("
    SELECT 
        t.*,
        s.subject_name,
        s.subject_code,
        c.class_name
    FROM timetable t
    LEFT JOIN subjects s ON t.subject_id = s.id
    LEFT JOIN classes c ON t.class_id = c.id
    WHERE t.teacher_id = ?
    ORDER BY 
        FIELD(t.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'),
        t.start_time
");
$stmt->execute([$teacher['id']]);
$timetable_entries = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Organize timetable by day and period
$timetable = [];
foreach ($days as $day) {
    $timetable[$day] = [];
}

foreach ($timetable_entries as $entry) {
    $timetable[$entry['day_of_week']][] = $entry;
}

$page_title = "My Timetable";
$page_subtitle = "View your teaching schedule";
include 'includes/teacher_material_header.php';
?>

<style>
.timetable-container {
    padding: 24px;
    max-width: 1400px;
    margin: 0 auto;
}

.page-header {
    margin-bottom: 24px;
}

.page-header h1 {
    font-size: 28px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 8px;
}

.page-subtitle {
    font-size: 14px;
    color: #5f6368;
}

.teacher-info {
    background: white;
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 24px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
    display: flex;
    align-items: center;
    gap: 16px;
}

.teacher-avatar {
    width: 64px;
    height: 64px;
    border-radius: 50%;
    background: linear-gradient(135deg, #2e7d32 0%, #4caf50 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 24px;
    font-weight: 600;
}

.teacher-details h2 {
    font-size: 20px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 4px;
}

.teacher-details p {
    font-size: 14px;
    color: #5f6368;
}

.timetable-card {
    background: white;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
    overflow-x: auto;
}

.card-header {
    padding: 20px 24px;
    background: linear-gradient(135deg, #2e7d32 0%, #4caf50 100%);
    color: white;
}

.card-header h2 {
    font-size: 18px;
    font-weight: 500;
}

.timetable-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 800px;
}

.timetable-table th {
    padding: 16px;
    text-align: left;
    font-size: 13px;
    font-weight: 600;
    color: #202124;
    background: #f8f9fa;
    border-bottom: 2px solid #e0e0e0;
}

.timetable-table td {
    padding: 12px 16px;
    border: 1px solid #e0e0e0;
    vertical-align: top;
}

.time-cell {
    background: #f8f9fa;
    font-weight: 500;
    color: #5f6368;
    white-space: nowrap;
}

.period-cell {
    min-height: 80px;
    position: relative;
}

.period-card {
    background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%);
    border-left: 4px solid #2e7d32;
    border-radius: 6px;
    padding: 12px;
    margin-bottom: 8px;
}

.period-card:last-child {
    margin-bottom: 0;
}

.subject-name {
    font-weight: 600;
    color: #1b5e20;
    font-size: 14px;
    margin-bottom: 4px;
}

.class-name {
    font-size: 13px;
    color: #2e7d32;
    display: flex;
    align-items: center;
    gap: 4px;
}

.class-name .material-icons {
    font-size: 16px;
}

.time-info {
    font-size: 12px;
    color: #5f6368;
    margin-top: 4px;
}

.break-cell {
    background: #fff3e0;
    text-align: center;
    font-weight: 500;
    color: #e65100;
}

.empty-cell {
    background: #fafafa;
    text-align: center;
    color: #9e9e9e;
    font-size: 13px;
}

.legend {
    display: flex;
    gap: 24px;
    padding: 20px 24px;
    background: #f8f9fa;
    border-top: 1px solid #e0e0e0;
}

.legend-item {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    color: #5f6368;
}

.legend-color {
    width: 20px;
    height: 20px;
    border-radius: 4px;
}

.legend-color.class {
    background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%);
    border-left: 4px solid #2e7d32;
}

.legend-color.break {
    background: #fff3e0;
}

.legend-color.free {
    background: #fafafa;
}

.current-day {
    background: #e8f5e9 !important;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.stat-card {
    background: white;
    border-radius: 8px;
    padding: 20px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
    display: flex;
    align-items: center;
    gap: 16px;
}

.stat-icon {
    width: 48px;
    height: 48px;
    border-radius: 12px;
    background: linear-gradient(135deg, #2e7d32 0%, #4caf50 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
}

.stat-icon .material-icons {
    font-size: 28px;
}

.stat-info h3 {
    font-size: 24px;
    font-weight: 600;
    color: #202124;
    margin-bottom: 4px;
}

.stat-info p {
    font-size: 13px;
    color: #5f6368;
}
</style>

<div class="timetable-container">
    <div class="page-header">
        <h1>My Timetable</h1>
        <p class="page-subtitle">Your weekly teaching schedule</p>
    </div>
    
    <div class="teacher-info">
        <div class="teacher-avatar">
            <?php echo strtoupper(substr($teacher_name, 0, 2)); ?>
        </div>
        <div class="teacher-details">
            <h2><?php echo htmlspecialchars($teacher_name); ?></h2>
            <p>Teacher ID: <?php echo htmlspecialchars($teacher['id']); ?></p>
        </div>
    </div>
    
    <?php
    // Calculate stats
    $total_periods = 0;
    $classes_taught = [];
    $subjects_taught = [];
    
    foreach ($timetable_entries as $entry) {
        if ($entry['subject_id']) {
            $total_periods++;
            $classes_taught[$entry['class_id']] = true;
            $subjects_taught[$entry['subject_id']] = true;
        }
    }
    ?>
    
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon">
                <span class="material-icons">schedule</span>
            </div>
            <div class="stat-info">
                <h3><?php echo $total_periods; ?></h3>
                <p>Periods per Week</p>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon">
                <span class="material-icons">school</span>
            </div>
            <div class="stat-info">
                <h3><?php echo count($classes_taught); ?></h3>
                <p>Classes</p>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon">
                <span class="material-icons">book</span>
            </div>
            <div class="stat-info">
                <h3><?php echo count($subjects_taught); ?></h3>
                <p>Subjects</p>
            </div>
        </div>
    </div>
    
    <div class="timetable-card">
        <div class="card-header">
            <h2>Weekly Schedule</h2>
        </div>
        
        <table class="timetable-table">
            <thead>
                <tr>
                    <th style="width: 150px;">Time</th>
                    <?php foreach ($days as $day): ?>
                    <th class="<?php echo date('l') === $day ? 'current-day' : ''; ?>">
                        <?php echo $day; ?>
                    </th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($periods as $period): ?>
                <tr>
                    <td class="time-cell">
                        <div><?php echo $period['label']; ?></div>
                        <div style="font-size: 12px; color: #9e9e9e;"><?php echo $period['time']; ?></div>
                    </td>
                    <?php foreach ($days as $day): ?>
                    <td class="period-cell <?php echo date('l') === $day ? 'current-day' : ''; ?>">
                        <?php if (strpos($period['label'], 'Break') !== false || strpos($period['label'], 'Lunch') !== false): ?>
                            <div class="break-cell"><?php echo $period['label']; ?></div>
                        <?php else: ?>
                            <?php
                            $has_class = false;
                            foreach ($timetable[$day] as $entry) {
                                $entry_time = date('H:i', strtotime($entry['start_time']));
                                $period_time = explode(' - ', $period['time'])[0];
                                
                                if ($entry_time === $period_time && $entry['subject_id']) {
                                    $has_class = true;
                                    ?>
                                    <div class="period-card">
                                        <div class="subject-name"><?php echo htmlspecialchars($entry['subject_name']); ?></div>
                                        <div class="class-name">
                                            <span class="material-icons">school</span>
                                            <?php echo htmlspecialchars($entry['class_name']); ?>
                                        </div>
                                        <div class="time-info">
                                            <?php echo date('g:i A', strtotime($entry['start_time'])) . ' - ' . date('g:i A', strtotime($entry['end_time'])); ?>
                                        </div>
                                    </div>
                                    <?php
                                }
                            }
                            if (!$has_class): ?>
                                <div class="empty-cell">Free</div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <div class="legend">
            <div class="legend-item">
                <div class="legend-color class"></div>
                <span>Class Period</span>
            </div>
            <div class="legend-item">
                <div class="legend-color break"></div>
                <span>Break/Lunch</span>
            </div>
            <div class="legend-item">
                <div class="legend-color free"></div>
                <span>Free Period</span>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/teacher_bottom_nav.php'; ?>
<?php include 'includes/footer.php'; ?>
