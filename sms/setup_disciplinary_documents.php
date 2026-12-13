<?php
/**
 * Setup Disciplinary and Documents Tables
 */

require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "<h2>Setting up Disciplinary and Documents Tables</h2>";
    
    // Create disciplinary_records table
    $sql = "CREATE TABLE IF NOT EXISTS disciplinary_records (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id INT NOT NULL,
        incident_date DATE NOT NULL,
        incident_type VARCHAR(100) NOT NULL,
        severity ENUM('minor', 'moderate', 'serious', 'severe') DEFAULT 'minor',
        description TEXT NOT NULL,
        action_taken TEXT,
        reported_by VARCHAR(100),
        status ENUM('open', 'resolved', 'under_review') DEFAULT 'open',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
        INDEX idx_student (student_id),
        INDEX idx_date (incident_date),
        INDEX idx_severity (severity),
        INDEX idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql);
    echo "<p>✓ Created disciplinary_records table</p>";
    
    // Create student_documents table
    $sql = "CREATE TABLE IF NOT EXISTS student_documents (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id INT NOT NULL,
        document_type VARCHAR(100) NOT NULL,
        document_name VARCHAR(255) NOT NULL,
        file_path VARCHAR(500) NOT NULL,
        file_size INT,
        uploaded_by INT,
        description TEXT,
        upload_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
        FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL,
        INDEX idx_student (student_id),
        INDEX idx_type (document_type),
        INDEX idx_date (upload_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql);
    echo "<p>✓ Created student_documents table</p>";
    
    // Create uploads directory if it doesn't exist
    $upload_dir = __DIR__ . '/uploads/student_documents';
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0755, true);
        echo "<p>✓ Created uploads directory</p>";
    }
    
    echo "<h3 style='color: green;'>Setup completed successfully!</h3>";
    echo "<p><a href='students.php'>Go to Students Management</a></p>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}
?>
