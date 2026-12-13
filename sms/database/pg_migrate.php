<?php
/**
 * MySQL (sms1) -> PostgreSQL (sms1) schema + data migrator.
 * CLI only.
 *
 * Usage:
 *   php database/pg_migrate.php --fresh
 *   php database/pg_migrate.php --verify
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

$opts = getopt('', ['fresh', 'verify', 'data-only', 'schema-only']);
$doFresh = isset($opts['fresh']);
$verifyOnly = isset($opts['verify']);

$mysqlDsn = 'mysql:host=localhost;dbname=sms1;charset=utf8mb4';
$mysqlUser = 'root';
$mysqlPass = '';
$pgDsn = 'pgsql:host=127.0.0.1;port=5432;dbname=sms1';
$pgUser = 'admin';
$pgPass = 'admin';

function q(string $ident): string {
    return '"' . str_replace('"', '""', $ident) . '"';
}

function qm(string $ident): string {
    return '`' . str_replace('`', '``', $ident) . '`';
}

function pgIndexName(string $table, string $suffix, int $max = 63): string {
    $name = strtolower(preg_replace('/[^a-zA-Z0-9_]+/', '_', $table . '_' . $suffix));
    if (strlen($name) <= $max) {
        return $name;
    }
    return substr($name, 0, $max - 9) . '_' . substr(md5($name), 0, 8);
}

function isZeroDate($v): bool {
    return is_string($v) && (str_starts_with($v, '0000-00-00') || str_starts_with($v, '0000-00-00 00:00:00'));
}

function cleanUtf8($v) {
    if (!is_string($v)) {
        return $v;
    }
    if (mb_check_encoding($v, 'UTF-8')) {
        return $v;
    }
    return mb_convert_encoding($v, 'UTF-8', 'Windows-1252');
}

$mysql = new PDO($mysqlDsn, $mysqlUser, $mysqlPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$mysql->exec("SET SESSION sql_mode = ''");

$pg = new PDO($pgDsn, $pgUser, $pgPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pg->exec("SET client_encoding = 'UTF8'");
$pg->exec("SET search_path TO public");

// ---------------------------------------------------------------- catalog
$tables = $mysql->query("
    SELECT table_name
    FROM information_schema.tables
    WHERE table_schema = 'sms1' AND table_type = 'BASE TABLE'
    ORDER BY table_name
")->fetchAll(PDO::FETCH_COLUMN);

$columnsStmt = $mysql->prepare("
    SELECT column_name, ordinal_position, data_type, column_type,
           is_nullable, column_default, extra,
           character_maximum_length, numeric_precision, numeric_scale,
           datetime_precision
    FROM information_schema.columns
    WHERE table_schema = 'sms1' AND table_name = ?
    ORDER BY ordinal_position
");

$pkStmt = $mysql->prepare("
    SELECT column_name
    FROM information_schema.statistics
    WHERE table_schema = 'sms1' AND table_name = ? AND index_name = 'PRIMARY'
    ORDER BY seq_in_index
");

function pgType(array $c): string {
    $t = strtolower($c['data_type']);
    switch ($t) {
        case 'int':
        case 'mediumint':
            return 'integer';
        case 'bigint':
            return 'bigint';
        case 'smallint':
            return 'smallint';
        case 'tinyint':
            return 'smallint';
        case 'varchar':
            $n = (int)$c['character_maximum_length'];
            return 'varchar(' . max($n, 1) . ')';
        case 'char':
            $n = (int)$c['character_maximum_length'];
            return 'char(' . max($n, 1) . ')';
        case 'text':
        case 'tinytext':
        case 'mediumtext':
        case 'longtext':
            return 'text';
        case 'decimal':
        case 'numeric':
            return 'numeric(' . (int)$c['numeric_precision'] . ',' . (int)$c['numeric_scale'] . ')';
        case 'float':
            return 'real';
        case 'double':
            return 'double precision';
        case 'date':
            return 'date';
        case 'datetime':
        case 'timestamp':
            return 'timestamp without time zone';
        case 'time':
            return 'time without time zone';
        case 'year':
            return 'smallint';
        case 'enum':
            $max = 1;
            if (preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $c['column_type'], $m)) {
                foreach ($m[1] as $v) {
                    $max = max($max, mb_strlen(stripcslashes($v)));
                }
            }
            return 'varchar(' . max($max, 1) . ')';
        case 'set':
            return 'varchar(255)';
        case 'blob':
        case 'tinyblob':
        case 'mediumblob':
        case 'longblob':
        case 'binary':
        case 'varbinary':
            return 'bytea';
        case 'json':
            return 'jsonb';
        case 'bit':
            return 'smallint';
        default:
            fwrite(STDERR, "WARN: unmapped type {$c['column_type']} for {$c['column_name']}, using text\n");
            return 'text';
    }
}

function pgDefault(array $c, string $pgType): ?string {
    $d = $c['column_default'];
    if ($d === null || strtoupper((string)$d) === 'NULL') {
        return null;
    }
    $extra = strtolower((string)$c['extra']);
    if (str_contains($extra, 'auto_increment')) {
        return null;
    }
    $low = strtolower((string)$d);
    if (str_starts_with($low, 'current_timestamp')) {
        return 'CURRENT_TIMESTAMP';
    }
    if (str_starts_with($low, 'current_date')) {
        return 'CURRENT_DATE';
    }
    if (isZeroDate($d)) {
        return null;
    }
    if (preg_match('/^-?\d+(\.\d+)?$/', (string)$d)) {
        return $d;
    }
    // MariaDB 10.4+ returns string defaults already wrapped in single quotes
    if (preg_match("/^'(.*)'$/s", (string)$d)) {
        return (string)$d;
    }
    return "'" . str_replace("'", "''", (string)$d) . "'";
}

function pgColumnDef(array $c): string {
    $name = q($c['column_name']);
    $type = pgType($c);
    $extra = strtolower((string)$c['extra']);
    $parts = [$name, $type];

    if (str_contains($extra, 'auto_increment') && in_array($type, ['integer', 'bigint', 'smallint'], true)) {
        $parts[] = 'GENERATED BY DEFAULT AS IDENTITY';
    } else {
        $def = pgDefault($c, $type);
        if ($def !== null) {
            $parts[] = 'DEFAULT ' . $def;
        }
    }
    if ($c['is_nullable'] === 'NO' && !str_contains($extra, 'auto_increment')) {
        $parts[] = 'NOT NULL';
    }
    return implode(' ', $parts);
}

// ---------------------------------------------------------------- verify only
if ($verifyOnly) {
    $bad = 0;
    foreach ($tables as $t) {
        $my = (int)$mysql->query('SELECT COUNT(*) FROM ' . qm($t))->fetchColumn();
        try {
            $pgr = (int)$pg->query('SELECT COUNT(*) FROM ' . q($t))->fetchColumn();
        } catch (Throwable $e) {
            echo "MISSING  {$t}\n";
            $bad++;
            continue;
        }
        if ($my !== $pgr) {
            echo "MISMATCH {$t}: mysql={$my} pg={$pgr}\n";
            $bad++;
        }
    }
    echo $bad === 0 ? "VERIFY OK: all table row counts match\n" : "VERIFY FAILED: {$bad} table(s)\n";
    exit($bad === 0 ? 0 : 1);
}

// ---------------------------------------------------------------- fresh
if ($doFresh) {
    echo "Dropping existing public tables...\n";
    $pg->exec('DROP SCHEMA public CASCADE');
    $pg->exec('CREATE SCHEMA public');
    $pg->exec('GRANT ALL ON SCHEMA public TO admin');
}

$existing = (int)$pg->query("SELECT COUNT(*) FROM pg_tables WHERE schemaname='public'")->fetchColumn();
if ($existing > 0 && !$doFresh) {
    fwrite(STDERR, "PostgreSQL public schema already has {$existing} tables. Re-run with --fresh to recreate.\n");
    exit(2);
}

// ---------------------------------------------------------------- schema
echo "Creating tables...\n";
$meta = [];
foreach ($tables as $t) {
    $columnsStmt->execute([$t]);
    $cols = $columnsStmt->fetchAll();
    $pkStmt->execute([$t]);
    $pk = $pkStmt->fetchAll(PDO::FETCH_COLUMN);
    if (empty($cols)) {
        fwrite(STDERR, "WARN: no columns for {$t}\n");
        continue;
    }
    $meta[$t] = ['columns' => $cols, 'pk' => $pk];

    $defs = array_map('pgColumnDef', $cols);
    if (!empty($pk)) {
        $defs[] = 'PRIMARY KEY (' . implode(', ', array_map('q', $pk)) . ')';
    }
    $sql = 'CREATE TABLE ' . q($t) . " (\n  " . implode(",\n  ", $defs) . "\n)";
    $pg->exec($sql);
    echo "  {$t}\n";
}

// ---------------------------------------------------------------- data
if (!isset($opts['schema-only'])) {
    echo "Copying data...\n";
    $total = 0;
    foreach ($meta as $t => $m) {
        $cols = $m['columns'];
        $colNames = array_column($cols, 'column_name');
        $dateCols = [];
        $nullable = [];
        foreach ($cols as $c) {
            if (in_array($c['data_type'], ['date', 'datetime', 'timestamp', 'time'], true)) {
                $dateCols[$c['column_name']] = $c;
            }
            $nullable[$c['column_name']] = $c['is_nullable'] === 'YES';
        }

        $rows = $mysql->query('SELECT * FROM ' . qm($t))->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) {
            echo "  {$t}: 0 rows\n";
            continue;
        }

        // Convert values
        $converted = [];
        $skipped = 0;
        foreach ($rows as $row) {
            $out = [];
            foreach ($colNames as $cn) {
                $v = $row[$cn] ?? null;
                if ($v !== null) {
                    if (isset($dateCols[$cn])) {
                        if (isZeroDate($v)) {
                            if ($nullable[$cn]) {
                                $v = null;
                            } elseif ($dateCols[$cn]['data_type'] === 'time') {
                                $v = '00:00:00';
                            } elseif ($dateCols[$cn]['data_type'] === 'date') {
                                $v = '1970-01-01';
                            } else {
                                $v = '1970-01-01 00:00:00';
                            }
                        }
                    } elseif (is_string($v)) {
                        $v = cleanUtf8($v);
                    }
                }
                $out[] = $v;
            }
            $converted[] = $out;
        }

        $batch = 250;
        $colList = implode(', ', array_map('q', $colNames));
        $inserted = 0;
        foreach (array_chunk($converted, $batch) as $chunk) {
            $tuple = '(' . implode(', ', array_fill(0, count($colNames), '?')) . ')';
            $placeholders = implode(', ', array_fill(0, count($chunk), $tuple));
            $sql = 'INSERT INTO ' . q($t) . ' (' . $colList . ') VALUES ' . $placeholders;
            $flat = [];
            foreach ($chunk as $r) {
                foreach ($r as $v) {
                    $flat[] = $v;
                }
            }
            try {
                $stmt = $pg->prepare($sql);
                $stmt->execute($flat);
                $inserted += count($chunk);
            } catch (Throwable $e) {
                // Row-by-row fallback to isolate bad rows
                foreach ($chunk as $r) {
                    $one = '(' . implode(', ', array_fill(0, count($colNames), '?')) . ')';
                    try {
                        $s = $pg->prepare('INSERT INTO ' . q($t) . ' (' . $colList . ') VALUES ' . $one);
                        $s->execute($r);
                        $inserted++;
                    } catch (Throwable $e2) {
                        $skipped++;
                        fwrite(STDERR, "  SKIP {$t}: " . $e2->getMessage() . "\n");
                    }
                }
            }
        }
        $total += $inserted;
        echo "  {$t}: {$inserted} rows" . ($skipped ? " ({$skipped} skipped)" : '') . "\n";
    }
    echo "Total rows copied: {$total}\n";
}

// ---------------------------------------------------------------- indexes
if (!isset($opts['data-only'])) {
    // Secondary indexes (primary keys already created)
    echo "Creating indexes...\n";
    $idxRows = $mysql->query("
        SELECT table_name, index_name, non_unique, seq_in_index, column_name, collation
        FROM information_schema.statistics
        WHERE table_schema = 'sms1' AND index_name <> 'PRIMARY'
        ORDER BY table_name, index_name, seq_in_index
    ")->fetchAll(PDO::FETCH_ASSOC);

    $grouped = [];
    foreach ($idxRows as $r) {
        $key = $r['table_name'] . "\0" . $r['index_name'];
        if (!isset($grouped[$key])) {
            $grouped[$key] = [
                'table' => $r['table_name'],
                'name' => $r['index_name'],
                'unique' => ((int)$r['non_unique'] === 0),
                'cols' => [],
            ];
        }
        $grouped[$key]['cols'][] = [$r['column_name'], strtoupper((string)$r['collation']) === 'D' ? ' DESC' : ''];
    }

    foreach ($grouped as $g) {
        $name = pgIndexName($g['table'], $g['name']);
        $colSql = implode(', ', array_map(fn($c) => q($c[0]) . $c[1], $g['cols']));
        $sql = 'CREATE ' . ($g['unique'] ? 'UNIQUE ' : '') . 'INDEX ' . q($name)
             . ' ON ' . q($g['table']) . ' (' . $colSql . ')';
        try {
            $pg->exec($sql);
        } catch (Throwable $e) {
            fwrite(STDERR, "  INDEX FAIL {$g['table']}.{$g['name']}: " . $e->getMessage() . "\n");
        }
    }
    echo "  " . count($grouped) . " indexes processed\n";

    // ------------------------------------------------------------ foreign keys
    echo "Creating foreign keys...\n";
    $fkRows = $mysql->query("
        SELECT k.constraint_name, k.table_name, k.column_name,
               k.referenced_table_name, k.referenced_column_name,
               k.ordinal_position, r.delete_rule, r.update_rule
        FROM information_schema.key_column_usage k
        JOIN information_schema.referential_constraints r
          ON r.constraint_schema = k.constraint_schema
         AND r.constraint_name = k.constraint_name
        WHERE k.table_schema = 'sms1' AND k.referenced_table_name IS NOT NULL
        ORDER BY k.constraint_name, k.ordinal_position
    ")->fetchAll(PDO::FETCH_ASSOC);

    $fks = [];
    foreach ($fkRows as $r) {
        $cn = $r['constraint_name'];
        if (!isset($fks[$cn])) {
            $fks[$cn] = [
                'name' => $cn,
                'table' => $r['table_name'],
                'ref' => $r['referenced_table_name'],
                'cols' => [],
                'refcols' => [],
                'del' => strtoupper($r['delete_rule']),
                'upd' => strtoupper($r['update_rule']),
            ];
        }
        $fks[$cn]['cols'][] = $r['column_name'];
        $fks[$cn]['refcols'][] = $r['referenced_column_name'];
    }

    $fkOk = 0;
    $fkBad = 0;
    foreach ($fks as $fk) {
        $name = pgIndexName($fk['table'], 'fk_' . $fk['name']);
        $sql = 'ALTER TABLE ' . q($fk['table'])
             . ' ADD CONSTRAINT ' . q($name)
             . ' FOREIGN KEY (' . implode(', ', array_map('q', $fk['cols'])) . ')'
             . ' REFERENCES ' . q($fk['ref']) . ' (' . implode(', ', array_map('q', $fk['refcols'])) . ')'
             . ' ON DELETE ' . $fk['del'] . ' ON UPDATE ' . $fk['upd']
             . ' NOT VALID';
        try {
            $pg->exec($sql);
            $pg->exec('ALTER TABLE ' . q($fk['table']) . ' VALIDATE CONSTRAINT ' . q($name));
            $fkOk++;
        } catch (Throwable $e) {
            $fkBad++;
            fwrite(STDERR, "  FK FAIL {$fk['table']}.{$fk['name']}: " . $e->getMessage() . "\n");
        }
    }
    echo "  {$fkOk} foreign keys created, {$fkBad} failed\n";

    // ------------------------------------------------------------ on-update triggers
    echo "Creating updated_at triggers...\n";
    $pg->exec(<<<SQL
CREATE OR REPLACE FUNCTION set_updated_at() RETURNS trigger AS $$
BEGIN
    IF NEW.updated_at IS NOT DISTINCT FROM OLD.updated_at THEN
        NEW.updated_at := CURRENT_TIMESTAMP;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql
SQL);
    $onUpdate = $mysql->query("
        SELECT table_name, column_name
        FROM information_schema.columns
        WHERE table_schema='sms1' AND extra LIKE '%on update%'
    ")->fetchAll(PDO::FETCH_ASSOC);
    $trg = 0;
    foreach ($onUpdate as $r) {
        if ($r['column_name'] !== 'updated_at') {
            continue;
        }
        $name = pgIndexName($r['table_name'], 'set_updated_at');
        try {
            $pg->exec('DROP TRIGGER IF EXISTS ' . q($name) . ' ON ' . q($r['table_name']));
            $pg->exec('CREATE TRIGGER ' . q($name) . ' BEFORE UPDATE ON ' . q($r['table_name'])
                . ' FOR EACH ROW EXECUTE FUNCTION set_updated_at()');
            $trg++;
        } catch (Throwable $e) {
            fwrite(STDERR, "  TRIGGER FAIL {$r['table_name']}: " . $e->getMessage() . "\n");
        }
    }
    echo "  {$trg} triggers created\n";
}

// ---------------------------------------------------------------- sequences
echo "Syncing identity sequences...\n";
foreach ($meta as $t => $m) {
    foreach ($m['columns'] as $c) {
        if (!str_contains(strtolower((string)$c['extra']), 'auto_increment')) {
            continue;
        }
        $seq = $pg->query("SELECT pg_get_serial_sequence(" . $pg->quote($t) . ", " . $pg->quote($c['column_name']) . ")")->fetchColumn();
        if (!$seq) {
            continue;
        }
        $max = (int)$pg->query('SELECT COALESCE(MAX(' . q($c['column_name']) . '), 0) FROM ' . q($t))->fetchColumn();
        if ($max > 0) {
            $pg->query("SELECT setval(" . $pg->quote($seq) . ", {$max}, true)");
        } else {
            $pg->query("SELECT setval(" . $pg->quote($seq) . ", 1, false)");
        }
    }
}
echo "Done.\n";
