<?php
/**
 * Super Admin Database Configuration
 * All credentials are defined once here as constants.
 * Never hardcode host/user/password anywhere else — use these classes.
 *
 * The Super Admin (owner) portal runs on PostgreSQL, the same engine used by
 * the school installs. This database is NOT shipped to schools — it belongs to
 * the owner only.
 */

// ── Single source of truth for DB credentials ──────────────────────────────
// SA_DB_PORT can be supplied by the desktop launcher (which starts a private,
// dynamically-ported PostgreSQL cluster). When the portal is served the normal
// way (Apache/XAMPP) the variable is absent and 5432 is used unchanged.
define('SA_DB_DRIVER',  'pgsql');
define('SA_DB_HOST',    '127.0.0.1');
define('SA_DB_PORT',    (getenv('SA_DB_PORT') ?: '5432'));
define('SA_DB_USER',    'admin');
define('SA_DB_PASS',    'admin');
define('SA_DB_NAME',    'superadminapi'); // Super-admin database

/**
 * Connects to the super-admin database (superadminapi).
 */
class SuperAdminDatabase {
    public function connect(): ?PDO {
        try {
            $dsn = sprintf(
                '%s:host=%s;port=%s;dbname=%s',
                SA_DB_DRIVER, SA_DB_HOST, SA_DB_PORT, SA_DB_NAME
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
                '%s:host=%s;port=%s;dbname=%s',
                SA_DB_DRIVER, SA_DB_HOST, SA_DB_PORT, $this->db_name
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
