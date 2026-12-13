<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "Setting up enhanced students system...\n";
    
    // Read and execute the SQL setup script
    $sql = file_get_contents('database/enhanced_students_system.sql');
    
    // Split SQL into individual statements
    $statements = array_filter(array_map('trim', explode(';', $sql)));
    
    foreach ($statements as $statement) {
        if (empty($statement) || strpos($statement, '--') === 0) {
            continue; // Skip empty statements and comments
        }
        
        try {
            $db->exec($statement);
            echo "✓ Executed: " . substr($statement, 0, 50) . "...\n";
        } catch (PDOException $e) {
            echo "⚠ Warning: " . $e->getMessage() . "\n";
        }
    }
    
    // Create uploads directory structure
    $upload_dirs = [
        'uploads',
        'uploads/students',
        'uploads/students/photos',
        'uploads/students/documents',
        'uploads/students/id_cards'
    ];
    
    foreach ($upload_dirs as $dir) {
        if (!file_exists($dir)) {
            mkdir($dir, 0755, true);
            echo "✓ Created directory: $dir\n";
        }
    }
    
    // Create .htaccess for uploads security
    $htaccess_content = "# Deny direct access to uploaded files\n";
    $htaccess_content .= "Options -Indexes\n";
    $htaccess_content .= "<Files ~ \"\\.(php|php3|php4|php5|phtml|pl|py|jsp|asp|sh|cgi)$\">\n";
    $htaccess_content .= "    deny from all\n";
    $htaccess_content .= "</Files>\n";
    
    file_put_contents('uploads/.htaccess', $htaccess_content);
    echo "✓ Created uploads security file\n";
    
    echo "\n✅ Enhanced students system setup completed!\n";
    echo "Features added:\n";
    echo "- Photo uploads for students\n";
    echo "- Boarding/Day scholar classification\n";
    echo "- Exam results management\n";
    echo "- Attendance tracking\n";
    echo "- Fees management\n";
    echo "- Disciplinary records\n";
    echo "- Document management\n";
    
} catch (Exception $e) {
    echo "❌ Error setting up enhanced students system: " . $e->getMessage() . "\n";
}
?>