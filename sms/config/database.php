<?php
/**
 * Database Configuration — PostgreSQL
 *
 * The application was originally written against MySQL. It now connects to
 * PostgreSQL through PgCompatPdo, which translates the small set of
 * MySQL-only SQL constructs used by the app (GROUP_CONCAT, DATE_FORMAT,
 * ON DUPLICATE KEY, SHOW/DESCRIBE, LIMIT a,b, ...) on the fly.
 */

require_once __DIR__ . '/env.php';

// First-run guard: a fresh copy (no lock, or a lock for another database)
// opens the wizard instead of failing on missing tables.
if (PHP_SAPI !== 'cli') {
    $installed = false;
    $lockFile = __DIR__ . '/install.lock';
    if (is_file($lockFile)) {
        $meta = json_decode((string)@file_get_contents($lockFile), true);
        try {
            $configuredDb = Env::get('DB_NAME', 'sms1');
        } catch (Throwable $e) {
            $configuredDb = null;
        }
        $installed = !is_array($meta) || empty($meta['db']) || $configuredDb === null || $meta['db'] === $configuredDb;
    }
    if (!$installed) {
        $entry = basename($_SERVER['SCRIPT_NAME'] ?? '');
        if ($entry !== 'setup.php' && strpos($entry, 'api_') !== 0) {
            header('Location: setup');
            exit;
        }
    }
}

require_once __DIR__ . '/theme_inject.php';

define('DB_DRIVER', Env::get('DB_DRIVER', 'pgsql'));
define('DB_HOST', Env::get('DB_HOST', '127.0.0.1'));
define('DB_PORT', Env::get('DB_PORT', '5432'));
define('DB_USER', Env::get('DB_USER', 'admin'));
define('DB_PASS', Env::get('DB_PASS', 'admin'));
define('DB_NAME', Env::get('DB_NAME', 'sms1'));

final class PgCompatPdo extends PDO
{
    /** @var array<string,array<int,array{primary:bool,cols:string[]}>> */
    private array $uniqueKeyCache = [];

    public function __construct(string $dsn, ?string $username = null, ?string $password = null, ?array $options = null)
    {
        parent::__construct($dsn, $username, $password, $options ?? []);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(self::translate($query, $this), $options);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $sql = self::translate($query, $this);
        if ($fetchMode !== null) {
            return parent::query($sql, $fetchMode, ...$fetchModeArgs);
        }
        return parent::query($sql);
    }

    public function exec(string $statement): int|false
    {
        return parent::exec(self::translate($statement, $this));
    }

    public function lastInsertId(?string $name = null): string|false
    {
        try {
            if ($name !== null && $name !== '') {
                $stmt = parent::query('SELECT currval(' . parent::quote($name) . ')');
                return (string)$stmt->fetchColumn();
            }
        } catch (Throwable $e) {
            // fall through to lastval()
        }
        try {
            return (string)parent::query('SELECT lastval()')->fetchColumn();
        } catch (Throwable $e) {
            return '0';
        }
    }

    /** Internal catalog query that bypasses translation. */
    public function rawQuery(string $sql): PDOStatement|false
    {
        return parent::query($sql);
    }

    /**
     * Unique indexes for a public table, primary key first.
     *
     * @return array<int,array{primary:bool,cols:string[]}>
     */
    public function uniqueKeysFor(string $table): array
    {
        $key = strtolower($table);
        if (isset($this->uniqueKeyCache[$key])) {
            return $this->uniqueKeyCache[$key];
        }
        $indexes = [];
        try {
            $stmt = parent::query(
                "SELECT i.indexrelid::text AS idx, i.indisprimary AS is_primary, a.attname AS col
                 FROM pg_index i
                 JOIN pg_class c ON c.oid = i.indrelid
                 JOIN pg_namespace n ON n.oid = c.relnamespace
                 CROSS JOIN LATERAL unnest(i.indkey) WITH ORDINALITY AS k(attnum, ord)
                 JOIN pg_attribute a ON a.attrelid = i.indrelid AND a.attnum = k.attnum
                 WHERE n.nspname = 'public'
                   AND c.relname = " . parent::quote($table) . "
                   AND i.indisunique AND i.indpred IS NULL
                 ORDER BY i.indisprimary DESC, i.indexrelid, k.ord"
            );
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $idx = $row['idx'];
                if (!isset($indexes[$idx])) {
                    $indexes[$idx] = ['primary' => $row['is_primary'] === true || $row['is_primary'] === 't', 'cols' => []];
                }
                $indexes[$idx]['cols'][] = $row['col'];
            }
        } catch (Throwable $e) {
            $indexes = [];
        }
        return $this->uniqueKeyCache[$key] = array_values($indexes);
    }

    // ------------------------------------------------------------------ SQL translation

    private static function translate(string $sql, self $db): string
    {
        $trimmed = ltrim($sql);
        // MySQL session statements that have no PostgreSQL equivalent here
        if (preg_match('/^SET\s+(?:(?:SESSION|GLOBAL|LOCAL)\s+)?(?:FOREIGN_KEY_CHECKS|UNIQUE_CHECKS|SQL_MODE|NAMES)\b/i', $trimmed)) {
            return 'SELECT 1';
        }
        if (preg_match('/^SHOW\s+TABLES\b/i', $trimmed)) {
            return self::translateShowTables($trimmed);
        }
        if (preg_match('/^SHOW\s+(?:FULL\s+)?COLUMNS\s+FROM\s+[`"\w.]+/i', $trimmed)
            || preg_match('/^DESCRIBE\s+[`"\w.]+/i', $trimmed)
            || preg_match('/^DESC\s+[`"\w.]+/i', $trimmed)) {
            return self::translateDescribe($trimmed);
        }
        if (preg_match('/^SHOW\s+INDEX\s+FROM\s+[`"\w.]+/i', $trimmed)) {
            return self::translateShowIndex($trimmed);
        }

        $sql = self::rewriteFunctions($sql);
        $sql = self::applyOutsideStrings($sql, static function (string $segment): string {
            $segment = str_replace('`', '"', $segment);
            $segment = preg_replace('/\bLIKE\b/i', 'ILIKE', $segment);
            $segment = preg_replace('/\bRLIKE\b/i', '~', $segment);
            $segment = preg_replace('/\bLIMIT\s+(\d+)\s*,\s*(\d+)/i', 'LIMIT $2 OFFSET $1', $segment);
            // tinyint columns are stored as smallint; compare against 1/0
            $segment = preg_replace('/\bTRUE\b/i', '1', $segment);
            $segment = preg_replace('/\bFALSE\b/i', '0', $segment);
            return $segment;
        });

        return self::rewriteUpserts($sql, $db);
    }

    private static function quoteLiteral(string $value): string
    {
        return "'" . str_replace("'", "''", $value) . "'";
    }

    private static function translateShowTables(string $sql): string
    {
        $pattern = null;
        if (preg_match('/^SHOW\s+TABLES\s+LIKE\s+(.+)$/i', $sql, $m)) {
            $pattern = trim($m[1]);
        }
        $where = "schemaname = 'public'";
        if ($pattern !== null) {
            $where .= ' AND tablename ILIKE ' . $pattern;
        }
        return 'SELECT tablename AS "Tables_in_' . DB_NAME . '" FROM pg_tables WHERE ' . $where . ' ORDER BY tablename';
    }

    private static function translateDescribe(string $sql): string
    {
        if (!preg_match('/^(?:SHOW\s+(?:FULL\s+)?COLUMNS\s+FROM|DESCRIBE|DESC)\s+([`"\w.]+)(?:\s+LIKE\s+(.+))?/i', $sql, $m)) {
            return $sql;
        }
        $table = trim($m[1], "`\" \t\n\r");
        $table = str_replace('`', '', $table);
        if (str_contains($table, '.')) {
            $parts = explode('.', $table);
            $table = end($parts);
        }
        $filter = '';
        if (!empty($m[2])) {
            $filter = ' AND c.column_name ILIKE ' . trim($m[2]);
        }
        return
            'SELECT c.column_name AS "Field",
                    CASE
                        WHEN c.data_type = \'character varying\' THEN \'varchar(\' || c.character_maximum_length || \')\'
                        WHEN c.data_type = \'character\' THEN \'char(\' || c.character_maximum_length || \')\'
                        WHEN c.data_type = \'numeric\' THEN \'decimal(\' || c.numeric_precision || \',\' || c.numeric_scale || \')\'
                        WHEN c.data_type = \'timestamp without time zone\' THEN \'datetime\'
                        WHEN c.data_type = \'integer\' THEN \'int(11)\'
                        WHEN c.data_type = \'bigint\' THEN \'bigint\'
                        WHEN c.data_type = \'smallint\' THEN \'tinyint(1)\'
                        ELSE c.data_type
                    END AS "Type",
                    CASE WHEN c.is_nullable = \'YES\' THEN \'YES\' ELSE \'NO\' END AS "Null",
                    COALESCE((
                        SELECT \'PRI\' FROM information_schema.table_constraints tc
                        JOIN information_schema.key_column_usage kcu
                          ON kcu.constraint_schema = tc.constraint_schema
                         AND kcu.constraint_name = tc.constraint_name
                         AND kcu.table_name = tc.table_name
                        WHERE tc.table_schema = \'public\' AND tc.table_name = c.table_name
                          AND tc.constraint_type = \'PRIMARY KEY\' AND kcu.column_name = c.column_name
                        LIMIT 1
                    ), \'\') AS "Key",
                    c.column_default AS "Default",
                    CASE WHEN c.is_identity = \'YES\' THEN \'auto_increment\' ELSE \'\' END AS "Extra"
             FROM information_schema.columns c
             WHERE c.table_schema = \'public\' AND c.table_name = ' . self::quoteLiteral($table) . $filter . '
             ORDER BY c.ordinal_position';
    }

    private static function translateShowIndex(string $sql): string
    {
        if (!preg_match('/^SHOW\s+INDEX\s+FROM\s+([`"\w.]+)/i', $sql, $m)) {
            return $sql;
        }
        $table = trim($m[1], "`\" \t\n\r");
        return 'SELECT indexname AS "Key_name", indexdef AS "Index_type" FROM pg_indexes WHERE schemaname = \'public\' AND tablename = ' . self::quoteLiteral($table);
    }

    /** Apply a callback only to the parts of the SQL outside quoted strings/identifiers. */
    private static function applyOutsideStrings(string $sql, callable $fn): string
    {
        $out = '';
        $buf = '';
        $len = strlen($sql);
        $i = 0;
        while ($i < $len) {
            $ch = $sql[$i];
            if ($ch === "'" || $ch === '"') {
                $end = $ch === "'" ? self::skipQuoted($sql, $i) : self::skipQuoted($sql, $i, '"');
                $out .= $fn($buf);
                $buf = '';
                $out .= substr($sql, $i, $end - $i + 1);
                $i = $end + 1;
                continue;
            }
            if ($ch === '-' && $i + 1 < $len && $sql[$i + 1] === '-') {
                $end = strpos($sql, "\n", $i);
                $end = $end === false ? $len : $end;
                $buf .= substr($sql, $i, $end - $i);
                $i = $end;
                continue;
            }
            if ($ch === '/' && $i + 1 < $len && $sql[$i + 1] === '*') {
                $end = strpos($sql, '*/', $i + 2);
                $end = $end === false ? $len : $end + 2;
                $buf .= substr($sql, $i, $end - $i);
                $i = $end;
                continue;
            }
            $buf .= $ch;
            $i++;
        }
        $out .= $fn($buf);
        return $out;
    }

    private static function skipQuoted(string $sql, int $start, string $quote = "'"): int
    {
        $len = strlen($sql);
        $i = $start + 1;
        while ($i < $len) {
            if ($sql[$i] === '\\') {
                $i += 2;
                continue;
            }
            if ($sql[$i] === $quote) {
                if ($i + 1 < $len && $sql[$i + 1] === $quote) {
                    $i += 2;
                    continue;
                }
                return $i;
            }
            $i++;
        }
        return $len - 1;
    }

    private static function isInsideString(string $sql, int $pos): bool
    {
        $i = 0;
        while ($i < $pos) {
            if ($sql[$i] === "'") {
                $end = self::skipQuoted($sql, $i);
                if ($end >= $pos) {
                    return true;
                }
                $i = $end + 1;
                continue;
            }
            $i++;
        }
        return false;
    }

    private static function findMatchingParen(string $sql, int $open): int
    {
        $depth = 0;
        $len = strlen($sql);
        for ($i = $open; $i < $len; $i++) {
            $ch = $sql[$i];
            if ($ch === "'") {
                $i = self::skipQuoted($sql, $i);
                continue;
            }
            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }
        return -1;
    }

    /** @return string[] */
    private static function splitTopLevel(string $content, string $delimiter = ','): array
    {
        $parts = [];
        $buf = '';
        $depth = 0;
        $len = strlen($content);
        for ($i = 0; $i < $len; $i++) {
            $ch = $content[$i];
            if ($ch === "'") {
                $end = self::skipQuoted($content, $i);
                $buf .= substr($content, $i, $end - $i + 1);
                $i = $end;
                continue;
            }
            if ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth--;
            }
            if ($ch === $delimiter && $depth === 0) {
                $parts[] = trim($buf);
                $buf = '';
                continue;
            }
            $buf .= $ch;
        }
        if (trim($buf) !== '') {
            $parts[] = trim($buf);
        }
        return $parts;
    }

    private static function rewriteFunctions(string $sql): string
    {
        $pattern = '/\b(GROUP_CONCAT|DATE_FORMAT|DATE_ADD|DATE_SUB|UNIX_TIMESTAMP|MONTHNAME|CURDATE|RAND|YEAR|MONTH|DAY|FIELD|IFNULL|SUBSTRING_INDEX)\s*\(/i';
        $offset = 0;
        while (preg_match($pattern, $sql, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $start = $m[0][1];
            $fn = strtoupper($m[1][0]);
            if (self::isInsideString($sql, $start)) {
                $offset = $start + 1;
                continue;
            }
            $open = $start + strlen($m[0][0]) - 1;
            $close = self::findMatchingParen($sql, $open);
            if ($close < 0) {
                $offset = $open + 1;
                continue;
            }
            $inner = substr($sql, $open + 1, $close - $open - 1);
            $replacement = self::translateFunction($fn, $inner);
            if ($replacement === null) {
                $offset = $close + 1;
                continue;
            }
            $sql = substr($sql, 0, $start) . $replacement . substr($sql, $close + 1);
            $offset = $start + strlen($replacement);
        }
        return $sql;
    }

    private static function translateFunction(string $fn, string $inner): ?string
    {
        switch ($fn) {
            case 'CURDATE':
                return 'CURRENT_DATE';

            case 'RAND':
                return 'random()';

            case 'IFNULL':
                $args = self::splitTopLevel($inner);
                if (count($args) === 2) {
                    return 'COALESCE(' . self::rewriteFunctions($args[0]) . ', ' . self::rewriteFunctions($args[1]) . ')';
                }
                return null;

            case 'YEAR':
            case 'MONTH':
            case 'DAY':
                return '(EXTRACT(' . $fn . ' FROM (' . self::rewriteFunctions(trim($inner)) . ')))::int';

            case 'MONTHNAME':
                return "to_char((" . self::rewriteFunctions(trim($inner)) . "), 'FMMonth')";

            case 'UNIX_TIMESTAMP':
                $arg = trim($inner);
                $expr = $arg === '' ? 'CURRENT_TIMESTAMP' : '(' . self::rewriteFunctions($arg) . ')';
                return '(EXTRACT(EPOCH FROM ' . $expr . '))::bigint';

            case 'DATE_FORMAT':
                $args = self::splitTopLevel($inner);
                if (count($args) < 2) {
                    return null;
                }
                $format = trim($args[1]);
                if (preg_match("/^'((?:[^'\\\\]|\\\\.|'')*)'$/s", $format, $fm)) {
                    $format = str_replace("''", "'", stripcslashes($fm[1]));
                } else {
                    $format = trim($format, "'\"");
                }
                $map = [
                    '%%' => "\x01", '%Y' => 'YYYY', '%y' => 'YY', '%m' => 'MM', '%c' => 'FMMM',
                    '%d' => 'DD', '%e' => 'FMDD', '%H' => 'HH24', '%k' => 'FMHH24',
                    '%h' => 'HH12', '%l' => 'FMHH12', '%i' => 'MI', '%s' => 'SS', '%S' => 'SS',
                    '%p' => 'AM', '%M' => 'FMMonth', '%b' => 'FMMon', '%W' => 'FMDay',
                    '%a' => 'FMDy', '%j' => 'DDD', '%T' => 'HH24:MI:SS', '%r' => 'HH12:MI:SS AM',
                    '%f' => 'US',
                ];
                $format = strtr($format, $map);
                $format = str_replace("\x01", '%', $format);
                return "to_char((" . self::rewriteFunctions($args[0]) . "), '" . str_replace("'", "''", $format) . "')";

            case 'DATE_ADD':
            case 'DATE_SUB':
                $args = self::splitTopLevel($inner);
                if (count($args) < 2) {
                    return null;
                }
                if (!preg_match('/^\s*INTERVAL\s+(.+?)\s+([A-Za-z]+)\s*$/is', $args[1], $im)) {
                    return null;
                }
                $amount = self::rewriteFunctions(trim($im[1]));
                $unit = strtolower($im[2]);
                if ($unit !== 's') {
                    $unit = rtrim($unit, 's');
                }
                $allowed = ['second', 'minute', 'hour', 'day', 'week', 'month', 'year'];
                if (!in_array($unit, $allowed, true)) {
                    return null;
                }
                $op = $fn === 'DATE_ADD' ? '+' : '-';
                return '((' . self::rewriteFunctions($args[0]) . ')::timestamp ' . $op
                    . ' ((' . $amount . ') * INTERVAL \'1 ' . $unit . '\'))';

            case 'FIELD':
                $args = self::splitTopLevel($inner);
                if (count($args) < 2) {
                    return null;
                }
                $expr = '(' . self::rewriteFunctions(array_shift($args)) . ')::text';
                $values = array_map(static fn($v) => '(' . self::rewriteFunctions($v) . ')::text', $args);
                return 'COALESCE(array_position(ARRAY[' . implode(', ', $values) . '], ' . $expr . '), 0)';

            case 'SUBSTRING_INDEX':
                $args = self::splitTopLevel($inner);
                if (count($args) !== 3) {
                    return null;
                }
                $str = self::rewriteFunctions($args[0]);
                $delim = self::rewriteFunctions($args[1]);
                $count = trim($args[2]);
                if ($count === '-1') {
                    return '(regexp_split_to_array((' . $str . ')::text, (' . $delim . ')::text))'
                        . '[array_length(regexp_split_to_array((' . $str . ')::text, (' . $delim . ')::text), 1)]';
                }
                if (preg_match('/^\d+$/', $count)) {
                    return 'array_to_string((regexp_split_to_array((' . $str . ')::text, (' . $delim . ')::text))[1:' . $count . '], (' . $delim . ')::text)';
                }
                return null;

            case 'GROUP_CONCAT':
                return self::translateGroupConcat($inner);
        }
        return null;
    }

    private static function translateGroupConcat(string $inner): string
    {
        $separator = "','";
        if (preg_match("/\\s+SEPARATOR\\s+('(?:[^'\\\\]|\\\\.|'')*')/i", $inner, $sm, PREG_OFFSET_CAPTURE)) {
            $separator = $sm[1][0];
            $inner = trim(substr($inner, 0, $sm[0][1]) . substr($inner, $sm[0][1] + strlen($sm[0][0])));
        }

        $orderBy = '';
        if (preg_match('/\s+ORDER\s+BY\s+/i', $inner, $om, PREG_OFFSET_CAPTURE)) {
            $pos = $om[0][1];
            $orderBy = trim(substr($inner, $pos + strlen($om[0][0])));
            $inner = trim(substr($inner, 0, $pos));
        }

        $distinct = false;
        if (preg_match('/^\s*DISTINCT\s+/i', $inner, $dm)) {
            $distinct = true;
            $inner = preg_replace('/^\s*DISTINCT\s+/i', '', $inner, 1);
        }

        $expr = self::rewriteFunctions(trim($inner));
        $textExpr = '(' . $expr . ')::text';

        $sql = 'string_agg(' . ($distinct ? 'DISTINCT ' : '') . $textExpr . ', ' . $separator;
        if ($orderBy !== '') {
            $orderBy = self::rewriteFunctions($orderBy);
            if ($distinct) {
                $orderBy = '(' . $orderBy . ')::text';
            }
            $sql .= ' ORDER BY ' . $orderBy;
        }
        return $sql . ')';
    }

    private static function rewriteUpserts(string $sql, self $db): string
    {
        $store = [];
        $masked = self::maskStrings($sql, $store);

        // INSERT IGNORE -> INSERT ... ON CONFLICT DO NOTHING
        $hadIgnore = false;
        if (preg_match('/^(\s*)INSERT\s+IGNORE\b/i', $masked, $m)) {
            $hadIgnore = true;
            $masked = preg_replace('/^(\s*)INSERT\s+IGNORE\b/i', '$1INSERT', $masked, 1);
        }

        if (preg_match('/\bON\s+DUPLICATE\s+KEY\s+UPDATE\b/i', $masked, $m, PREG_OFFSET_CAPTURE)) {
            $pos = $m[0][1];
            $head = substr($masked, 0, $pos);
            $tail = ltrim(substr($masked, $pos + strlen($m[0][0])));

            $table = null;
            $insertCols = [];
            if (preg_match('/\bINSERT\s+(?:IGNORE\s+)?INTO\s+([`"\w.]+)\s*(?:\(([^)]*)\))?/i', $head, $tm)) {
                $table = trim($tm[1], "`\" \t\n\r");
                if (str_contains($table, '.')) {
                    $parts = explode('.', $table);
                    $table = end($parts);
                }
                if (!empty($tm[2])) {
                    foreach (explode(',', $tm[2]) as $c) {
                        $insertCols[] = strtolower(trim(trim($c), "`\" \t\n\r"));
                    }
                }
            }

            $conflictCols = [];
            if ($table !== null) {
                foreach ($db->uniqueKeysFor($table) as $index) {
                    if ($index['primary']) {
                        $conflictCols = $index['cols'];
                        if (empty($insertCols)) {
                            break;
                        }
                    }
                    if (empty($insertCols) || !array_diff(array_map('strtolower', $index['cols']), $insertCols)) {
                        $conflictCols = $index['cols'];
                        break;
                    }
                }
            }

            if (empty($conflictCols)) {
                $masked = rtrim($head);
            } else {
                $tail = preg_replace('/\bVALUES\s*\(\s*([`"\w.]+)\s*\)/i', 'EXCLUDED.$1', $tail);
                $target = implode(', ', array_map(static fn($c) => '"' . str_replace('"', '""', $c) . '"', $conflictCols));
                $masked = $head . 'ON CONFLICT (' . $target . ') DO UPDATE SET ' . $tail;
            }
        } elseif ($hadIgnore && !preg_match('/\bON\s+CONFLICT\b/i', $masked)) {
            $masked = rtrim($masked) . ' ON CONFLICT DO NOTHING';
        }

        return self::unmaskStrings($masked, $store);
    }

    private static function maskStrings(string $sql, array &$store): string
    {
        $out = '';
        $len = strlen($sql);
        $i = 0;
        while ($i < $len) {
            if ($sql[$i] === "'") {
                $end = self::skipQuoted($sql, $i);
                $store[] = substr($sql, $i, $end - $i + 1);
                $out .= "\x01" . (count($store) - 1) . "\x01";
                $i = $end + 1;
                continue;
            }
            $out .= $sql[$i];
            $i++;
        }
        return $out;
    }

    private static function unmaskStrings(string $sql, array $store): string
    {
        if (!$store) {
            return $sql;
        }
        return preg_replace_callback('/\x01(\d+)\x01/', static function (array $m) use ($store) {
            return $store[(int)$m[1]] ?? $m[0];
        }, $sql);
    }
}

class Database
{
    /** One connection per request, shared by every (new Database())->connect() call. */
    private static $shared = null;
    private $conn;

    public function connect()
    {
        if (self::$shared instanceof PDO) {
            $this->conn = self::$shared;
            return $this->conn;
        }

        $this->conn = null;
        try {
            if (DB_DRIVER === 'mysql') {
                $this->conn = new PDO(
                    'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME,
                    DB_USER,
                    DB_PASS
                );
                $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $this->conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
                self::$shared = $this->conn;
                return $this->conn;
            }

            $dsn = 'pgsql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME;
            $this->conn = new PgCompatPdo($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => true,
                // Reuse the pooled connection between requests; opening a new
                // one costs ~250ms on this host.
                PDO::ATTR_PERSISTENT => true,
            ]);
            // Discard any transaction a previous request may have left open
            if ($this->conn->inTransaction()) {
                $this->conn->exec('ROLLBACK');
            }
        } catch (PDOException $e) {
            if (Env::isDebug()) {
                echo 'Connection Error: ' . $e->getMessage();
            } else {
                error_log('Database Connection Error: ' . $e->getMessage());
                echo 'Database connection failed. Please contact the administrator.';
            }
        }
        if ($this->conn instanceof PDO) {
            self::$shared = $this->conn;
        }
        return $this->conn;
    }
}

// ---------------------------------------------------------------------------
// System-wide activity logging.
//
// Every page loads this file, so registering the request-level auto logger here
// guarantees "everything that happens" is recorded — adds, edits and deletes
// (POST) plus page views (GET) — along with the network context (IP, user agent,
// method, URI). Events a module logs explicitly are not duplicated.
require_once __DIR__ . '/../includes/activity_log.php';
activity_log_autolog_register();
http://192.168.88.238:8080