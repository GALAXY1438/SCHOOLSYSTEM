<?php
require_once 'config/database.php';

$db = (new Database())->connect();

try {
    // Drop the old table if it exists
    $db->exec("DROP TABLE IF EXISTS student_documents");
    
    // Create the correct table structure
    $sql = "CREATE TABLE student_documents (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id INT NOT NULL,
        document_title VARCHAR(255) NOT NULL,
        file_path VARCHAR(500) NOT NULL,
        file_size INT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql);
    
    echo "✅ student_documents table created successfully with correct structure!";
    
} catch (PDOException $e) {
    echo "❌ Error: " . $e->getMessage();
}
?>
