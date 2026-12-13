<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$response = ['success' => false, 'message' => '', 'url' => ''];

try {
    if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('No file uploaded or upload error occurred');
    }
    
    $file = $_FILES['file'];
    $fileType = $_POST['file_type'] ?? 'general';
    
    // Define allowed file types based on resource type
    $allowedTypes = [
        'video_thumbnail' => ['jpg', 'jpeg', 'png', 'gif', 'webp'],
        'book' => ['pdf', 'doc', 'docx', 'epub', 'txt'],
        'image' => ['jpg', 'jpeg', 'png', 'gif', 'webp'],
        'certificate' => ['pdf', 'jpg', 'jpeg', 'png'],
        'general' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'epub']
    ];
    
    $allowed = $allowedTypes[$fileType] ?? $allowedTypes['general'];
    
    // Get file extension
    $filename = $file['name'];
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    
    if (!in_array($ext, $allowed)) {
        throw new Exception('File type not allowed. Allowed types: ' . implode(', ', $allowed));
    }
    
    // Check file size (max 50MB)
    $maxSize = 50 * 1024 * 1024; // 50MB
    if ($file['size'] > $maxSize) {
        throw new Exception('File size exceeds 50MB limit');
    }
    
    // Create upload directory if it doesn't exist
    $uploadDir = 'uploads/school_resources/';
    if (!file_exists($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }
    
    // Generate unique filename
    $newFilename = uniqid() . '_' . time() . '.' . $ext;
    $uploadPath = $uploadDir . $newFilename;
    
    // Move uploaded file
    if (!move_uploaded_file($file['tmp_name'], $uploadPath)) {
        throw new Exception('Failed to move uploaded file');
    }
    
    // Get file size in human-readable format
    $fileSize = '';
    $bytes = filesize($uploadPath);
    if ($bytes >= 1073741824) {
        $fileSize = number_format($bytes / 1073741824, 2) . ' GB';
    } elseif ($bytes >= 1048576) {
        $fileSize = number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        $fileSize = number_format($bytes / 1024, 2) . ' KB';
    } else {
        $fileSize = $bytes . ' bytes';
    }
    
    $response['success'] = true;
    $response['message'] = 'File uploaded successfully';
    $response['url'] = $uploadPath;
    $response['filename'] = $filename;
    $response['size'] = $fileSize;
    
} catch (Exception $e) {
    $response['message'] = $e->getMessage();
}

echo json_encode($response);
?>
