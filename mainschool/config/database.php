<?php
/**
 * Database Configuration
 * Uses environment variables from .env file for security
 */

// Load environment variables
require_once __DIR__ . '/env.php';

// Database configuration from environment
define('DB_HOST', Env::get('DB_HOST', 'localhost'));
define('DB_USER', Env::get('DB_USER', 'root'));
define('DB_PASS', Env::get('DB_PASS', ''));
define('DB_NAME', Env::get('DB_NAME', 'mainschool')); 

class Database {
    private $conn;
    
    public function connect() {
        $this->conn = null;
        
        try {
            $this->conn = new PDO(
                "pgsql:host=" . DB_HOST . ";dbname=" . DB_NAME,
                DB_USER,
                DB_PASS
            );
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        } catch(PDOException $e) {
            // Don't expose database credentials in error messages
            if (Env::isDebug()) {
                echo "Connection Error: " . $e->getMessage();
            } else {
                error_log("Database Connection Error: " . $e->getMessage());
                echo "Database connection failed. Please contact the administrator.";
            }
        }
        
        return $this->conn;
    }
}
?>
