<?php
require_once 'config/database.php';

if (isset($_GET['exam_id'])) {
    $db = (new Database())->connect();
    $exam_id = (int)$_GET['exam_id'];
    
    // Count saved results for this exam
    $stmt = $db->prepare("
        SELECT 
            COUNT(DISTINCT ser.student_id) as students_with_results,
            COUNT(ser.id) as total_results,
            e.exam_name,
            c.class_name
        FROM student_exam_results ser
        JOIN exams e ON ser.exam_id = e.id
        JOIN classes c ON e.class_id = c.id
        WHERE ser.exam_id = ?
        GROUP BY e.id
    ");
    $stmt->execute([$exam_id]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($result) {
        echo json_encode([
            'success' => true,
            'exam_name' => $result['exam_name'],
            'class_name' => $result['class_name'],
            'students_with_results' => $result['students_with_results'],
            'total_results' => $result['total_results'],
            'message' => "✅ {$result['total_results']} results saved for {$result['students_with_results']} students"
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => "❌ No results saved for this exam yet"
        ]);
    }
} else {
    echo json_encode(['error' => 'No exam ID provided']);
}
?>