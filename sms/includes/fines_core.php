<?php
/**
 * Fines — shared data layer.
 *
 * A single place for every kind of fine the school raises: library fines
 * (late returns / lost books), disciplinary fines, property-damage charges and
 * any other custom charge. Settling a fine records it as real school income so
 * it shows up in the Finance module.
 *
 * Library fines are not duplicated here — they keep living on the loan row
 * (library_loans.fine_amount / fine_status) and are merged into the Finance
 * "Fines" view alongside the rows in the table below.
 *
 * The table is created on demand so existing installs upgrade themselves the
 * first time this module is used.
 */

if (!function_exists('fines_types')) {
    /** The kinds of fine the school can raise. */
    function fines_types(): array
    {
        return ['Library', 'Disciplinary', 'Property Damage', 'Other'];
    }
}

if (!function_exists('fines_statuses')) {
    /** Status labels keyed by the stored value. */
    function fines_statuses(): array
    {
        return ['unpaid' => 'Unpaid', 'paid' => 'Paid', 'waived' => 'Waived'];
    }
}

if (!function_exists('fines_ensure')) {
    /** Create the fines table once per request. */
    function fines_ensure(PDO $db): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        try {
            fines_ensure_tables($db);
        } catch (Throwable $e) {
            error_log('fines_ensure_tables failed: ' . $e->getMessage());
        }
    }
}

if (!function_exists('fines_ensure_tables')) {
    function fines_ensure_tables(PDO $db): void
    {
        $isMysql = defined('DB_DRIVER') && DB_DRIVER === 'mysql';
        $pk = $isMysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'SERIAL PRIMARY KEY';
        $engine = $isMysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';

        $db->exec("CREATE TABLE IF NOT EXISTS fines (
            id $pk,
            fine_type VARCHAR(40) NOT NULL DEFAULT 'Other',
            student_id INTEGER DEFAULT NULL,
            person_name VARCHAR(160) NOT NULL,
            person_ref VARCHAR(60) DEFAULT NULL,
            description TEXT DEFAULT NULL,
            amount NUMERIC(10,2) NOT NULL DEFAULT 0,
            fine_date DATE NOT NULL,
            due_date DATE DEFAULT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'unpaid',
            paid_date DATE DEFAULT NULL,
            income_ref VARCHAR(100) DEFAULT NULL,
            recorded_by INTEGER DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT NULL
        )$engine");
    }
}

if (!function_exists('fines_get')) {
    /** A single fines row. */
    function fines_get(PDO $db, int $id): ?array
    {
        $stmt = $db->prepare("SELECT * FROM fines WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}

if (!function_exists('fines_unified_list')) {
    /**
     * Every fine the school has raised, newest first: the rows in the `fines`
     * table merged with the unpaid/paid fines that sit on library loans.
     *
     * @return array<int,array<string,mixed>>
     */
    function fines_unified_list(PDO $db, string $type = '', string $status = '', string $q = ''): array
    {
        $rows = [];

        // Manual / central fines (disciplinary, property damage, other, ...).
        try {
            $sql = "SELECT id, fine_type, person_name, person_ref, description, amount, status,
                           fine_date, paid_date, income_ref
                    FROM fines WHERE 1 = 1";
            $params = [];
            if ($type !== '') {
                $sql .= " AND fine_type = ?";
                $params[] = $type;
            }
            if ($status !== '') {
                $sql .= " AND status = ?";
                $params[] = $status;
            }
            if ($q !== '') {
                $sql .= " AND (LOWER(person_name) LIKE LOWER(?) OR LOWER(person_ref) LIKE LOWER(?)
                            OR LOWER(description) LIKE LOWER(?))";
                $like = '%' . $q . '%';
                $params = array_merge($params, [$like, $like, $like]);
            }
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $rows[] = [
                    'kind'        => 'central',
                    'id'          => (int)$r['id'],
                    'fine_type'   => (string)$r['fine_type'],
                    'person_name' => (string)$r['person_name'],
                    'person_ref'  => (string)($r['person_ref'] ?? ''),
                    'description' => (string)($r['description'] ?? ''),
                    'amount'      => (float)$r['amount'],
                    'status'      => (string)$r['status'],
                    'fine_date'   => (string)($r['fine_date'] ?? ''),
                    'paid_date'   => $r['paid_date'] ?: '',
                    'income_ref'  => (string)($r['income_ref'] ?? ''),
                ];
            }
        } catch (Throwable $e) {
            // Table not ready — skip.
        }

        // Library fines live on the loan row.
        if ($type === '' || $type === 'Library') {
            try {
                $sql = "SELECT l.id, l.borrower_name, l.borrower_ref, l.fine_amount, l.fine_status,
                               l.fine_paid_date, l.income_ref, l.issued_date, l.returned_date,
                               b.title AS book_title
                        FROM library_loans l
                        LEFT JOIN library_books b ON b.id = l.book_id
                        WHERE l.fine_amount > 0";
                $params = [];
                if ($status !== '') {
                    $sql .= " AND l.fine_status = ?";
                    $params[] = $status;
                }
                if ($q !== '') {
                    $sql .= " AND (LOWER(l.borrower_name) LIKE LOWER(?) OR LOWER(l.borrower_ref) LIKE LOWER(?)
                                OR LOWER(b.title) LIKE LOWER(?))";
                    $like = '%' . $q . '%';
                    $params = array_merge($params, [$like, $like, $like]);
                }
                $stmt = $db->prepare($sql);
                $stmt->execute($params);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $rows[] = [
                        'kind'        => 'library',
                        'id'          => (int)$r['id'],
                        'fine_type'   => 'Library',
                        'person_name' => (string)$r['borrower_name'],
                        'person_ref'  => (string)($r['borrower_ref'] ?? ''),
                        'description' => 'Library: ' . ($r['book_title'] ?: 'book'),
                        'amount'      => (float)$r['fine_amount'],
                        'status'      => (string)($r['fine_status'] ?? 'unpaid'),
                        'fine_date'   => (string)($r['returned_date'] ?: $r['issued_date']),
                        'paid_date'   => $r['fine_paid_date'] ?: '',
                        'income_ref'  => (string)($r['income_ref'] ?? ''),
                    ];
                }
            } catch (Throwable $e) {
                // Library tables not ready — skip.
            }
        }

        usort($rows, static function ($a, $b) {
            return strcmp((string)$b['fine_date'], (string)$a['fine_date']);
        });

        return $rows;
    }
}

if (!function_exists('fines_record_income')) {
    /** Post a settled fine into school_income so it appears in Finance. */
    function fines_record_income(PDO $db, string $source, float $amount, string $description, string $reference, int $user_id): void
    {
        $stmt = $db->prepare("INSERT INTO school_income
            (source, amount, income_date, academic_year, term, description, reference, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $source,
            $amount,
            date('Y-m-d'),
            function_exists('getCurrentAcademicYear') ? getCurrentAcademicYear() : date('Y'),
            function_exists('getCurrentTerm') ? getCurrentTerm() : 1,
            $description,
            $reference,
            $user_id ?: null,
        ]);
    }
}

if (!function_exists('fines_settle')) {
    /**
     * Settle a central fine: record the money as income and mark it paid.
     *
     * @return string The income reference used.
     */
    function fines_settle(PDO $db, array $row, int $user_id): string
    {
        $amount = (float)$row['amount'];
        if ($amount <= 0) {
            throw new Exception('There is no outstanding amount to settle.');
        }
        $id = (int)$row['id'];
        $reference = 'FINE-' . $id;
        $description = $row['fine_type'] . ' fine — ' . $row['person_name']
            . (!empty($row['description']) ? ' (' . $row['description'] . ')' : '');

        fines_record_income($db, 'Fines', $amount, $description, $reference, $user_id);

        $db->prepare("UPDATE fines SET status = 'paid', paid_date = ?, income_ref = ?, updated_at = ? WHERE id = ?")
           ->execute([date('Y-m-d'), $reference, date('Y-m-d H:i:s'), $id]);

        return $reference;
    }
}

if (!function_exists('fines_waive')) {
    /** Waive a central fine (no money recorded). */
    function fines_waive(PDO $db, int $id): void
    {
        $db->prepare("UPDATE fines SET status = 'waived', updated_at = ? WHERE id = ?")
           ->execute([date('Y-m-d H:i:s'), $id]);
    }
}

if (!function_exists('fines_unpaid_for_student')) {
    /**
     * Unpaid fines that belong to a student, matched on the linked student id
     * (central fines recorded in Finance) and on the admission reference
     * (library fines live on the loan row). Returns the individual charges so
     * the parent portal can show a breakdown and fold the total into the
     * outstanding balance.
     *
     * @return array{total:float,count:int,items:array<int,array<string,mixed>>}
     */
    function fines_unpaid_for_student(PDO $db, int $student_id, string $ref = ''): array
    {
        $items = [];
        $total = 0.0;
        $ref = trim($ref);

        if ($student_id <= 0 && $ref === '') {
            return ['total' => 0.0, 'count' => 0, 'items' => []];
        }

        // Central fines (disciplinary, property damage, other, ...).
        try {
            $sql = "SELECT id, fine_type, description, amount, fine_date
                    FROM fines
                    WHERE status = 'unpaid' AND amount > 0";
            $params = [];
            if ($student_id > 0 && $ref !== '') {
                $sql .= " AND (student_id = ? OR person_ref = ?)";
                $params[] = $student_id;
                $params[] = $ref;
            } elseif ($student_id > 0) {
                $sql .= " AND student_id = ?";
                $params[] = $student_id;
            } else {
                $sql .= " AND person_ref = ?";
                $params[] = $ref;
            }
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $amt = (float)$r['amount'];
                $items[] = [
                    'type'        => (string)$r['fine_type'],
                    'description' => (string)($r['description'] ?? ''),
                    'amount'      => $amt,
                    'date'        => (string)($r['fine_date'] ?? ''),
                ];
                $total += $amt;
            }
        } catch (Throwable $e) {
            // Fines table not ready — skip.
        }

        // Library fines live on the loan row (matched on the admission number).
        if ($ref !== '') {
            try {
                $stmt = $db->prepare("SELECT l.id, l.fine_amount, l.issued_date, l.returned_date, b.title
                                      FROM library_loans l
                                      LEFT JOIN library_books b ON b.id = l.book_id
                                      WHERE l.fine_status = 'unpaid' AND l.fine_amount > 0 AND l.borrower_ref = ?");
                $stmt->execute([$ref]);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $amt = (float)$r['fine_amount'];
                    $items[] = [
                        'type'        => 'Library',
                        'description' => 'Library: ' . ($r['title'] ?: 'book'),
                        'amount'      => $amt,
                        'date'        => (string)($r['returned_date'] ?: $r['issued_date']),
                    ];
                    $total += $amt;
                }
            } catch (Throwable $e) {
                // Library tables not ready — skip.
            }
        }

        return ['total' => round($total, 2), 'count' => count($items), 'items' => $items];
    }
}

if (!function_exists('fines_unpaid_for_borrower')) {
    /**
     * Unpaid fines that belong to a borrower, matched on their reference
     * (admission / staff / teacher id) and, when no reference is given, on the
     * exact name. Used to block new library borrowing until the fine is paid.
     *
     * @return array{total:float,count:int,items:array<int,array<string,mixed>>}
     */
    function fines_unpaid_for_borrower(PDO $db, string $name, ?string $ref = null): array
    {
        $name = trim($name);
        $ref = $ref !== null ? trim($ref) : '';
        $items = [];
        $total = 0.0;

        if ($name === '' && $ref === '') {
            return ['total' => 0.0, 'count' => 0, 'items' => []];
        }

        // Library fines still unpaid.
        try {
            $sql = "SELECT id, fine_amount FROM library_loans WHERE fine_status = 'unpaid' AND fine_amount > 0";
            $params = [];
            if ($ref !== '') {
                $sql .= " AND borrower_ref = ?";
                $params[] = $ref;
            } else {
                $sql .= " AND LOWER(borrower_name) = LOWER(?)";
                $params[] = $name;
            }
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $items[] = ['source' => 'Library', 'id' => (int)$r['id'], 'amount' => (float)$r['fine_amount']];
                $total += (float)$r['fine_amount'];
            }
        } catch (Throwable $e) {
            // Library tables not ready — skip.
        }

        // Central fines recorded in Finance.
        try {
            $sql = "SELECT id, fine_type, amount FROM fines WHERE status = 'unpaid' AND amount > 0";
            $params = [];
            if ($ref !== '') {
                $sql .= " AND person_ref = ?";
                $params[] = $ref;
            } else {
                $sql .= " AND LOWER(person_name) = LOWER(?)";
                $params[] = $name;
            }
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $items[] = ['source' => (string)$r['fine_type'], 'id' => (int)$r['id'], 'amount' => (float)$r['amount']];
                $total += (float)$r['amount'];
            }
        } catch (Throwable $e) {
            // Fines table not ready — skip.
        }

        return ['total' => round($total, 2), 'count' => count($items), 'items' => $items];
    }
}
