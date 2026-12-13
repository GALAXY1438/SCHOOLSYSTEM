<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

header('Content-Type: application/json');

try {
    $db = (new Database())->connect();
    $grade_id = $_GET['grade_id'] ?? '';

    if (empty($grade_id)) {
        // Return all active students if no grade specified
        $stmt = $db->prepare("
            SELECT s.id, s.admission_number, s.first_name, s.last_name, 
                   c.stream_name, c.class_name, c.grade_level
            FROM students s
            LEFT JOIN classes c ON s.class_id = c.id
            WHERE s.status = 'active'
            ORDER BY c.class_name, s.first_name, s.last_name
        ");
        $stmt->execute();
    } else {
        // Get students by grade
        $stmt = $db->prepare("
            SELECT s.id, s.admission_number, s.first_name, s.last_name, 
                   c.stream_name, c.class_name, c.grade_level
            FROM students s
            INNER JOIN classes c ON s.class_id = c.id
            INNER JOIN cbc_grades g ON c.grade_level = g.grade_name
            WHERE g.id = ? AND s.status = 'active'
            ORDER BY c.class_name, s.first_name, s.last_name
        ");
        $stmt->execute([$grade_id]);
    }
    
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Return empty array if no students found (not an error)
    echo json_encode($students ?: []);
    
} catch (Exception $e) {
    // Log the error for debugging
    error_log("Error in get_students_by_grade.php: " . $e->getMessage());
    
    // Return error response
    http_response_code(500);
    echo json_encode([
        'error' => true,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
