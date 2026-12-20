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
                LEFT JOIN users u ON tt.teacher_id = u.id
                WHERE tt.class_id = ?
                ORDER BY 
                    FIELD(tt.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'),
                    tt.start_time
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
            $start_time = $input['start_time'] ?? '';
            $end_time = $input['end_time'] ?? '';
            $subject_id = $input['subject_id'] ?? '';
            $teacher_id = $input['teacher_id'] ?? '';
            $room = $input['room'] ?? null;
            
            if (empty($class_id) || empty($day_of_week) || empty($start_time) || empty($end_time) || empty($subject_id)) {
                echo json_encode(['success' => false, 'message' => 'Class, day, start time, end time and subject are required']);
                exit;
            }
            
            // Check for conflicts (same class, day and start time)
            $stmt = $db->prepare("
                SELECT id FROM timetable 
                WHERE class_id = ? AND day_of_week = ? AND start_time = ?
            ");
            $stmt->execute([$class_id, $day_of_week, $start_time]);
            
            if ($stmt->fetch()) {
                echo json_encode(['success' => false, 'message' => 'This time slot is already occupied']);
                exit;
            }
            
            $stmt = $db->prepare("
                INSERT INTO timetable (class_id, day_of_week, subject_id, teacher_id, start_time, end_time, room)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$class_id, $day_of_week, $subject_id, $teacher_id ?: null, $start_time, $end_time, $room ?: null]);
            
            echo json_encode(['success' => true, 'message' => 'Lesson added successfully']);
            
        } elseif ($action === 'update') {
            $id = $input['id'] ?? '';
            $class_id = $input['class_id'] ?? '';
            $day_of_week = $input['day_of_week'] ?? '';
            $start_time = $input['start_time'] ?? '';
            $end_time = $input['end_time'] ?? '';
            $subject_id = $input['subject_id'] ?? '';
            $teacher_id = $input['teacher_id'] ?? '';
            $room = $input['room'] ?? null;
            
            if (empty($id) || empty($class_id) || empty($day_of_week) || empty($start_time) || empty($end_time) || empty($subject_id)) {
                echo json_encode(['success' => false, 'message' => 'Class, day, start time, end time and subject are required']);
                exit;
            }
            
            // Check for conflicts (excluding current lesson)
            $stmt = $db->prepare("
                SELECT id FROM timetable 
                WHERE class_id = ? AND day_of_week = ? AND start_time = ? AND id != ?
            ");
            $stmt->execute([$class_id, $day_of_week, $start_time, $id]);
            
            if ($stmt->fetch()) {
                echo json_encode(['success' => false, 'message' => 'This time slot is already occupied']);
                exit;
            }
            
            $stmt = $db->prepare("
                UPDATE timetable 
                SET class_id = ?, day_of_week = ?, subject_id = ?, teacher_id = ?, start_time = ?, end_time = ?, room = ?
                WHERE id = ?
            ");
            $stmt->execute([$class_id, $day_of_week, $subject_id, $teacher_id ?: null, $start_time, $end_time, $room ?: null, $id]);
            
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
