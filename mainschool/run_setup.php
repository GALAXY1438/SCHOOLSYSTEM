<?php
/**
 * Simple Database Setup Runner
 * This is a simplified version that just runs the SQL file
 */

// Check if setup_database.php exists and redirect to it
if (file_exists(__DIR__ . '/setup_database.php')) {
    header("Location: setup_database.php");
    exit;
}

// If setup_database.php doesn't exist, show error
echo "<!DOCTYPE html>
<html>
<head>
    <title>SMS Setup Error</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 600px; margin: 50px auto; padding: 20px; }
        .error { color: red; padding: 20px; background: #ffebee; border-radius: 8px; }
    </style>
</head>
<body>
    <div class='error'>
        <h2>Setup Error</h2>
        <p>The setup_database.php file is missing. Please make sure all SMS files are properly uploaded.</p>
        <p><a href='index.php'>Go to Main Page</a></p>
    </div>
</body>
</html>";
?>