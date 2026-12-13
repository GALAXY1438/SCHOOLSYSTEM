<?php
require_once 'config/database.php';

echo "<h2>Setting up Subjects System</h2>\n";

try {
    $db = (new Database())->connect();
    
    if (!$db) {
        throw new Exception("Database connection failed!");
    }
    
    echo "<p>Connected to database successfully.</p>\n";
    
    // Read and execute the SQL setup script
    $sql = file_get_contents('database/subjects_system.sql');
    
    // Split SQL into individual statements
    $statements = array_filter(array_map('trim', explode(';', $sql)));
    
    foreach ($statements as $statement) {
        if (empty($statement) || strpos($statement, '--') === 0) {
            continue; // Skip empty statements and comments
        }
        
        try {
            $db->exec($statement);
            echo "<p>✓ Executed: " . substr($statement, 0, 50) . "...</p>\n";
        } catch (PDOException $e) {
            echo "<p>⚠ Warning: " . $e->getMessage() . "</p>\n";
        }
    }
    
    // Verify tables were created
    echo "<h3>Verifying Tables:</h3>\n";
    
    $tables = ['subjects', 'grade_subjects', 'teacher_subject_assignments'];
    foreach ($tables as $table) {
        try {
            $result = $db->query("SELECT COUNT(*) as count FROM $table");
            $count = $result->fetch()['count'];
            echo "<p>✓ Table '$table' exists with $count records</p>\n";
        } catch (Exception $e) {
            echo "<p>❌ Table '$table' error: " . $e->getMessage() . "</p>\n";
        }
    }
    
    echo "<h3>✅ Subjects system setup completed successfully!</h3>\n";
    echo "<p><a href='subjects.php'>Go to Subjects Management</a></p>\n";
    
} catch (Exception $e) {
    echo "<h3>❌ Error setting up subjects system:</h3>\n";
    echo "<p style='color: red;'>" . htmlspecialchars($e->getMessage()) . "</p>\n";
}
?>

<style>
body { font-family: Arial, sans-serif; margin: 20px; }
</style>