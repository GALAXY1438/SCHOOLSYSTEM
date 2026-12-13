<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

header('Content-Type: application/json');

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $action = $_GET['action'] ?? '';
        
        if ($action === 'get') {
            $class_id = $_GET['class_id'] ?? '';
            
            if (empty($class_id)) {
                echo json_encode(['error' => true, 'message' => 'Class ID is required']);
                exit;
            }
            
            $stmt = $db->prepare("
                SELECT 
                    tt.*,
                    s.subject_name,
                    u.full_name as teacher_name
                FROM timetable tt
                JOIN subjects s ON tt.subject_id = s.id
                JOIN users u ON tt.teacher_id = u.id
                WHERE tt.class_id = ?
                ORDER BY 
                    FIELD(tt.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'),
                    tt.period_number
            ");
            $stmt->execute([$class_id]);
            $lessons = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode($lessons);
            
        } elseif ($action === 'get_single') {
            $id = $_GET['id'] ?? '';
            
            if (empty($id)) {
                echo json_encode(['error' => true, 'message' => 'Lesson ID is required']);
                exit;
            }
            
            $stmt = $db->prepare("SELECT * FROM timetable WHERE id = ?");
            $stmt->execute([$id]);
            $lesson = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($lesson) {
                echo json_encode($lesson);
            } else {
                echo json_encode(['error' => true, 'message' => 'Lesson not found']);
            }
        }
        
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        $action = $input['action'] ?? '';
        
        if ($action === 'create') {
            $class_id = $input['class_id'] ?? '';
            $day_of_week = $input['day_of_week'] ?? '';
            $period_number = $input['period_number'] ?? '';
            $subject_id = $input['subject_id'] ?? '';
            $teacher_id = $input['teacher_id'] ?? '';
            
            if (empty($class_id) || empty($day_of_week) || empty($period_number) || empty($subject_id) || empty($teacher_id)) {
                echo json_encode(['success' => false, 'message' => 'All fields are required']);
                exit;
            }
            
            // Check for conflicts
            $stmt = $db->prepare("
                SELECT id FROM timetable 
                WHERE class_id = ? AND day_of_week = ? AND period_number = ?
            ");
            $stmt->execute([$class_id, $day_of_week, $period_number]);
            
            if ($stmt->fetch()) {
                echo json_encode(['success' => false, 'message' => 'This time slot is already occupied']);
                exit;
            }
            
            $stmt = $db->prepare("
                INSERT INTO timetable (class_id, day_of_week, period_number, subject_id, teacher_id, created_at)
                VALUES (?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([$class_id, $day_of_week, $period_number, $subject_id, $teacher_id]);
            
            echo json_encode(['success' => true, 'message' => 'Lesson added successfully']);
            
        } elseif ($action === 'update') {
            $id = $input['id'] ?? '';
            $class_id = $input['class_id'] ?? '';
            $day_of_week = $input['day_of_week'] ?? '';
            $period_number = $input['period_number'] ?? '';
            $subject_id = $input['subject_id'] ?? '';
            $teacher_id = $input['teacher_id'] ?? '';
            
            if (empty($id) || empty($class_id) || empty($day_of_week) || empty($period_number) || empty($subject_id) || empty($teacher_id)) {
                echo json_encode(['success' => false, 'message' => 'All fields are required']);
                exit;
            }
            
            // Check for conflicts (excluding current lesson)
            $stmt = $db->prepare("
                SELECT id FROM timetable 
                WHERE class_id = ? AND day_of_week = ? AND period_number = ? AND id != ?
            ");
            $stmt->execute([$class_id, $day_of_week, $period_number, $id]);
            
            if ($stmt->fetch()) {
                echo json_encode(['success' => false, 'message' => 'This time slot is already occupied']);
                exit;
            }
            
            $stmt = $db->prepare("
                UPDATE timetable 
                SET class_id = ?, day_of_week = ?, period_number = ?, subject_id = ?, teacher_id = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$class_id, $day_of_week, $period_number, $subject_id, $teacher_id, $id]);
            
            echo json_encode(['success' => true, 'message' => 'Lesson updated successfully']);
            
        } elseif ($action === 'delete') {
            $id = $input['id'] ?? '';
            
            if (empty($id)) {
                echo json_encode(['success' => false, 'message' => 'Lesson ID is required']);
                exit;
            }
            
            $stmt = $db->prepare("DELETE FROM timetable WHERE id = ?");
            $stmt->execute([$id]);
            
            echo json_encode(['success' => true, 'message' => 'Lesson deleted successfully']);
        }
    }
    
} catch (Exception $e) {
    echo json_encode(['error' => true, 'message' => $e->getMessage()]);
}
?>
