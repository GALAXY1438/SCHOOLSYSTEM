<?php
/**
 * Super Admin Database Configuration
 * All credentials are defined once here as constants.
 * Never hardcode host/user/password anywhere else — use these classes.
 */

// ── Single source of truth for DB credentials ──────────────────────────────
define('SA_DB_HOST',     'localhost');
define('SA_DB_USER',     'root');
define('SA_DB_PASS',     '');
define('SA_DB_NAME',     'superadminapi'); // Super-admin database
define('SA_DB_CHARSET',  'utf8mb4');

/**
 * Connects to the super-admin database (superadminapi).
 */
class SuperAdminDatabase {
    public function connect(): ?PDO {
        try {
            $dsn = sprintf(
                'mysql:host=%s;dbname=%s;charset=%s',
                SA_DB_HOST, SA_DB_NAME, SA_DB_CHARSET
            );
            $pdo = new PDO($dsn, SA_DB_USER, SA_DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            return $pdo;
        } catch (PDOException $e) {
            error_log('SuperAdminDatabase connection error: ' . $e->getMessage());
            echo 'Database connection failed. Please contact the administrator.';
            return null;
        }
    }
}

/**
 * Connects to any individual school database by name.
 * Uses the same host/user/pass constants — no hardcoding at call sites.
 *
 * Usage:
 *   $school_db = (new SchoolDatabase('sms1'))->connect();
 *   $school_db = (new SchoolDatabase($school['database_name']))->connect();
 */
class SchoolDatabase {
    private string $db_name;

    public function __construct(string $db_name) {
        $this->db_name = $db_name;
    }

    public function connect(): ?PDO {
        try {
            $dsn = sprintf(
                'mysql:host=%s;dbname=%s;charset=%s',
                SA_DB_HOST, $this->db_name, SA_DB_CHARSET
            );
            $pdo = new PDO($dsn, SA_DB_USER, SA_DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            return $pdo;
        } catch (PDOException $e) {
            error_log("SchoolDatabase ({$this->db_name}) connection error: " . $e->getMessage());
            return null;
        }
    }
}
