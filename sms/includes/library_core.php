<?php
/**
 * Library — shared data layer.
 *
 * The school library: a book catalogue plus borrowing/returns. When a book is
 * returned late a fine is raised (per day, configurable in Library settings)
 * and can be settled from the Library — the money is recorded as real school
 * income so it shows up in the Finance module.
 *
 * Tables and permissions are created on demand so existing installs upgrade
 * themselves the first time this module is opened.
 */

if (!function_exists('library_conditions')) {
    /** Physical condition labels for a book copy. */
    function library_conditions(): array
    {
        return ['Good', 'Fair', 'Worn', 'Damaged'];
    }
}

if (!function_exists('library_borrower_types')) {
    /** Who may borrow a book. */
    function library_borrower_types(): array
    {
        return ['Student', 'Teacher', 'Staff', 'Other'];
    }
}

if (!function_exists('library_default_categories')) {
    /** Suggested book categories (free text is also allowed). */
    function library_default_categories(): array
    {
        return [
            'Textbook',
            'Reference',
            'Fiction',
            'Non-Fiction',
            'Science',
            'Mathematics',
            'Languages',
            'History',
            'Past Papers',
            'Exercise Books',
            'Stationery',
            'Other',
        ];
    }
}

if (!function_exists('library_stationery_defaults')) {
    /** Ready-made consumable / stationery items for quick adding. */
    function library_stationery_defaults(): array
    {
        return [
            'Exercise Book',
            'Squared Book',
            'Lined Book',
            'Pens',
            'Pencils',
            'Rubber',
            'Ruler',
            'Duster',
            'Manila Paper',
            'Marker Pen',
            'Chalk',
            'Printing Paper',
            'Thermal Paper',
            'Staples',
            'Glue',
        ];
    }
}

if (!function_exists('library_default_settings')) {
    /** Fallback library rules when no settings row exists yet. */
    function library_default_settings(): array
    {
        return ['loan_days' => 14, 'fine_per_day' => 10.0, 'free_exercise_books' => 0];
    }
}

if (!function_exists('library_ensure')) {
    /** Create the library tables and permissions once per request. */
    function library_ensure(PDO $db): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        try {
            library_ensure_tables($db);
        } catch (Throwable $e) {
            error_log('library_ensure_tables failed: ' . $e->getMessage());
        }

        try {
            library_ensure_permissions($db);
        } catch (Throwable $e) {
            error_log('library_ensure_permissions failed: ' . $e->getMessage());
        }
    }
}

if (!function_exists('library_ensure_tables')) {
    function library_ensure_tables(PDO $db): void
    {
        $isMysql = defined('DB_DRIVER') && DB_DRIVER === 'mysql';
        $pk = $isMysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'SERIAL PRIMARY KEY';
        $engine = $isMysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';

        $db->exec("CREATE TABLE IF NOT EXISTS library_books (
            id $pk,
            book_code VARCHAR(60) DEFAULT NULL,
            barcode VARCHAR(80) DEFAULT NULL,
            title VARCHAR(200) NOT NULL,
            author VARCHAR(160) DEFAULT NULL,
            category VARCHAR(80) DEFAULT NULL,
            isbn VARCHAR(40) DEFAULT NULL,
            publisher VARCHAR(160) DEFAULT NULL,
            edition VARCHAR(60) DEFAULT NULL,
            total_copies INTEGER NOT NULL DEFAULT 1,
            shelf VARCHAR(60) DEFAULT NULL,
            book_condition VARCHAR(20) NOT NULL DEFAULT 'Good',
            is_consumable INTEGER NOT NULL DEFAULT 0,
            replacement_cost NUMERIC(10,2) NOT NULL DEFAULT 0,
            notes TEXT DEFAULT NULL,
            created_by INTEGER DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT NULL
        )$engine");

        $db->exec("CREATE TABLE IF NOT EXISTS library_loans (
            id $pk,
            book_id INTEGER NOT NULL,
            borrower_type VARCHAR(20) NOT NULL DEFAULT 'Student',
            borrower_name VARCHAR(160) NOT NULL,
            borrower_ref VARCHAR(60) DEFAULT NULL,
            phone VARCHAR(30) DEFAULT NULL,
            barcode VARCHAR(80) DEFAULT NULL,
            issued_date DATE NOT NULL,
            due_date DATE NOT NULL,
            returned_date DATE DEFAULT NULL,
            lost_date DATE DEFAULT NULL,
            lost_resolution VARCHAR(20) DEFAULT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'borrowed',
            fine_amount NUMERIC(10,2) NOT NULL DEFAULT 0,
            fine_status VARCHAR(20) NOT NULL DEFAULT 'none',
            fine_paid_date DATE DEFAULT NULL,
            income_ref VARCHAR(100) DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            created_by INTEGER DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT NULL
        )$engine");

        $db->exec("CREATE TABLE IF NOT EXISTS library_settings (
            id $pk,
            loan_days INTEGER NOT NULL DEFAULT 14,
            fine_per_day NUMERIC(10,2) NOT NULL DEFAULT 10,
            free_exercise_books INTEGER NOT NULL DEFAULT 0,
            updated_at TIMESTAMP DEFAULT NULL
        )$engine");

        // Self-upgrade: add columns introduced after the first release. The
        // CREATE TABLE IF NOT EXISTS above is a no-op on existing installs, so
        // columns added later must be applied here explicitly.
        library_add_column($db, 'library_books', 'barcode', 'VARCHAR(80) DEFAULT NULL', $isMysql);
        library_add_column($db, 'library_loans', 'barcode', 'VARCHAR(80) DEFAULT NULL', $isMysql);
        library_add_column($db, 'library_books', 'is_consumable', 'INTEGER NOT NULL DEFAULT 0', $isMysql);
        library_add_column($db, 'library_books', 'replacement_cost', 'NUMERIC(10,2) NOT NULL DEFAULT 0', $isMysql);
        library_add_column($db, 'library_settings', 'free_exercise_books', 'INTEGER NOT NULL DEFAULT 0', $isMysql);
        library_add_column($db, 'library_loans', 'lost_date', 'DATE DEFAULT NULL', $isMysql);
        library_add_column($db, 'library_loans', 'lost_resolution', 'VARCHAR(20) DEFAULT NULL', $isMysql);
    }
}

if (!function_exists('library_add_column')) {
    /** Add a column when it does not already exist (portable MySQL/PostgreSQL). */
    function library_add_column(PDO $db, string $table, string $column, string $definition, bool $isMysql): void
    {
        try {
            if ($isMysql) {
                $stmt = $db->prepare("SELECT COUNT(*) FROM information_schema.columns
                                      WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?");
            } else {
                $stmt = $db->prepare("SELECT COUNT(*) FROM information_schema.columns
                                      WHERE table_name = ? AND column_name = ?");
            }
            $stmt->execute([$table, $column]);
            if ((int)$stmt->fetchColumn() > 0) {
                return;
            }
            $db->exec("ALTER TABLE $table ADD COLUMN $column $definition");
        } catch (Throwable $e) {
            error_log("library_add_column($table.$column) failed: " . $e->getMessage());
        }
    }
}

if (!function_exists('library_ensure_permissions')) {
    /**
     * Seed the Library permissions and grant them to the system role
     * (super admin) plus any admin/librarian-like role. Existing grants are
     * never removed.
     */
    function library_ensure_permissions(PDO $db): void
    {
        $wanted = [
            ['View Library',      'library.view',      'Library', 'Open the library catalogue, loans and fines'],
            ['Manage Books',      'library.manage',    'Library', 'Add, edit and remove books in the catalogue'],
            ['Issue & Return',    'library.circulate', 'Library', 'Issue books to borrowers and record returns'],
            ['Manage Fines',      'library.fines',     'Library', 'Settle or waive late-return fines'],
        ];

        foreach ($wanted as [$name, $key, $module, $description]) {
            $stmt = $db->prepare("SELECT id FROM permissions WHERE permission_key = ?");
            $stmt->execute([$key]);
            $permId = $stmt->fetchColumn();

            if (!$permId) {
                $nextId = (int)$db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM permissions")->fetchColumn();
                $db->prepare("INSERT INTO permissions (id, permission_name, permission_key, module, description) VALUES (?, ?, ?, ?, ?)")
                   ->execute([$nextId, $name, $key, $module, $description]);
                $permId = $nextId;
            }

            $roleIds = $db->query("SELECT id FROM roles
                                   WHERE is_system_role = 1
                                      OR UPPER(role_name) LIKE '%ADMIN%'
                                      OR UPPER(role_name) LIKE '%LIBRARI%'
                                      OR UPPER(role_name) LIKE '%SECRETAR%'")
                          ->fetchAll(PDO::FETCH_COLUMN);

            foreach ($roleIds as $roleId) {
                $chk = $db->prepare("SELECT 1 FROM role_permissions WHERE role_id = ? AND permission_id = ?");
                $chk->execute([$roleId, $permId]);
                if ($chk->fetchColumn()) {
                    continue;
                }
                $linkId = (int)$db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM role_permissions")->fetchColumn();
                $db->prepare("INSERT INTO role_permissions (id, role_id, permission_id) VALUES (?, ?, ?)")
                   ->execute([$linkId, $roleId, $permId]);
            }
        }
    }
}

if (!function_exists('library_get_settings')) {
    /**
     * Library rules (loan period + daily fine + free exercise books). Falls
     * back to defaults and always returns numeric values.
     *
     * @return array{loan_days:int,fine_per_day:float,free_exercise_books:int}
     */
    function library_get_settings(PDO $db): array
    {
        $defaults = library_default_settings();
        try {
            $row = $db->query("SELECT loan_days, fine_per_day, free_exercise_books FROM library_settings ORDER BY id ASC LIMIT 1")
                      ->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                return [
                    'loan_days'           => max(1, (int)$row['loan_days']),
                    'fine_per_day'        => max(0, (float)$row['fine_per_day']),
                    'free_exercise_books' => !empty($row['free_exercise_books']) ? 1 : 0,
                ];
            }
        } catch (Throwable $e) {
            // Fall through to defaults.
        }
        return $defaults;
    }
}

if (!function_exists('library_save_settings')) {
    /** Persist the library rules (single row). */
    function library_save_settings(PDO $db, int $loan_days, float $fine_per_day, int $free_exercise_books = 0): void
    {
        $loan_days = max(1, $loan_days);
        $fine_per_day = max(0, $fine_per_day);
        $free_exercise_books = $free_exercise_books ? 1 : 0;

        $row = $db->query("SELECT id FROM library_settings ORDER BY id ASC LIMIT 1")->fetchColumn();
        if ($row) {
            $db->prepare("UPDATE library_settings SET loan_days = ?, fine_per_day = ?, free_exercise_books = ?, updated_at = ? WHERE id = ?")
               ->execute([$loan_days, $fine_per_day, $free_exercise_books, date('Y-m-d H:i:s'), (int)$row]);
            return;
        }
        $db->prepare("INSERT INTO library_settings (loan_days, fine_per_day, free_exercise_books, updated_at) VALUES (?, ?, ?, ?)")
           ->execute([$loan_days, $fine_per_day, $free_exercise_books, date('Y-m-d H:i:s')]);
    }
}

if (!function_exists('library_days_late')) {
    /** Whole days a book is past its due date (0 when not late). */
    function library_days_late(string $due_date, ?string $as_of = null): int
    {
        $due = strtotime($due_date);
        if ($due === false) {
            return 0;
        }
        $as = strtotime($as_of ?: date('Y-m-d'));
        if ($as === false || $as <= $due) {
            return 0;
        }
        return (int)floor(($as - $due) / 86400);
    }
}

if (!function_exists('library_fine_for')) {
    /** Fine owed = whole days late × daily rate. */
    function library_fine_for(string $due_date, float $rate, ?string $as_of = null): float
    {
        return round(library_days_late($due_date, $as_of) * $rate, 2);
    }
}

if (!function_exists('library_books_all')) {
    /**
     * Catalogue with the number of copies currently out on loan.
     *
     * @return array<int,array<string,mixed>>
     */
    function library_books_all(PDO $db, string $q = '', string $category = ''): array
    {
        $sql = "SELECT b.*,
                       COALESCE(x.active, 0) AS copies_out
                FROM library_books b
                LEFT JOIN (
                    SELECT book_id, COUNT(*) AS active
                    FROM library_loans
                    WHERE status = 'borrowed'
                    GROUP BY book_id
                ) x ON x.book_id = b.id
                WHERE 1 = 1";
        $params = [];

        if ($q !== '') {
            $sql .= " AND (LOWER(b.title) LIKE LOWER(?) OR LOWER(b.author) LIKE LOWER(?)
                        OR LOWER(b.book_code) LIKE LOWER(?) OR LOWER(b.isbn) LIKE LOWER(?)
                        OR LOWER(b.barcode) LIKE LOWER(?))";
            $like = '%' . $q . '%';
            $params = array_merge($params, [$like, $like, $like, $like, $like]);
        }
        if ($category !== '') {
            $sql .= " AND b.category = ?";
            $params[] = $category;
        }

        $sql .= " ORDER BY b.title ASC LIMIT 1000";

        try {
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('library_book_categories')) {
    /** Categories present in the catalogue plus the suggested defaults. */
    function library_book_categories(PDO $db): array
    {
        $names = library_default_categories();
        try {
            $existing = $db->query("SELECT DISTINCT category FROM library_books
                WHERE category IS NOT NULL AND category <> '' ORDER BY category")
                ->fetchAll(PDO::FETCH_COLUMN);
            $names = array_values(array_unique(array_merge($existing, $names)));
        } catch (Throwable $e) {
            // Keep defaults.
        }
        sort($names);
        return $names;
    }
}

if (!function_exists('library_loans_all')) {
    /**
     * Loans (with the book title) filtered by status/search.
     *
     * @return array<int,array<string,mixed>>
     */
    function library_loans_all(PDO $db, string $filter = '', string $q = '', string $year = ''): array
    {
        $sql = "SELECT l.*, b.title AS book_title, b.book_code, b.is_consumable AS book_consumable,
                       b.replacement_cost AS book_replacement_cost
                FROM library_loans l
                LEFT JOIN library_books b ON b.id = l.book_id
                WHERE 1 = 1";
        $params = [];

        if ($filter === 'out') {
            $sql .= " AND l.status = 'borrowed'";
        } elseif ($filter === 'overdue') {
            $sql .= " AND l.status = 'borrowed' AND l.due_date < ?";
            $params[] = date('Y-m-d');
        } elseif ($filter === 'returned') {
            $sql .= " AND l.status = 'returned'";
        } elseif ($filter === 'lost') {
            $sql .= " AND l.status = 'lost'";
        } elseif ($filter === 'unpaid') {
            $sql .= " AND l.fine_status = 'unpaid'";
        }

        if ($year !== '' && ctype_digit((string)$year)) {
            $sql .= " AND YEAR(l.issued_date) = ?";
            $params[] = (int)$year;
        }

        if ($q !== '') {
            $sql .= " AND (LOWER(l.borrower_name) LIKE LOWER(?) OR LOWER(l.borrower_ref) LIKE LOWER(?)
                        OR LOWER(b.title) LIKE LOWER(?))";
            $like = '%' . $q . '%';
            $params = array_merge($params, [$like, $like, $like]);
        }

        $sql .= " ORDER BY l.issued_date DESC, l.id DESC LIMIT 1000";

        try {
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('library_loan_by_id')) {
    /** A single loan row (with book title). */
    function library_loan_by_id(PDO $db, int $id): ?array
    {
        $stmt = $db->prepare("SELECT l.*, b.title AS book_title, b.is_consumable AS book_consumable
                              FROM library_loans l
                              LEFT JOIN library_books b ON b.id = l.book_id
                              WHERE l.id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}

if (!function_exists('library_book_copies_out')) {
    /** Copies of a book currently on loan. */
    function library_book_copies_out(PDO $db, int $book_id): int
    {
        $stmt = $db->prepare("SELECT COUNT(*) FROM library_loans WHERE book_id = ? AND status = 'borrowed'");
        $stmt->execute([$book_id]);
        return (int)$stmt->fetchColumn();
    }
}

if (!function_exists('library_book_by_code')) {
    /**
     * Look up a catalogue book by barcode or book code (used when scanning).
     * Falls back to an ISBN / title match so a scanned value still helps.
     */
    function library_book_by_code(PDO $db, string $code): ?array
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }
        try {
            $stmt = $db->prepare("SELECT * FROM library_books
                                  WHERE barcode = ? OR book_code = ?
                                  ORDER BY id ASC LIMIT 1");
            $stmt->execute([$code, $code]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                return $row;
            }
            $stmt = $db->prepare("SELECT * FROM library_books WHERE isbn = ? ORDER BY id ASC LIMIT 1");
            $stmt->execute([$code]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }
}

if (!function_exists('library_borrowed_loan_by_barcode')) {
    /**
     * Find an active (not yet returned) loan by a scanned barcode. Looks at the
     * loan's own barcode first, then the book's barcode/book_code — so a
     * librarian can scan either the copy label or the book itself.
     */
    function library_borrowed_loan_by_barcode(PDO $db, string $barcode): ?array
    {
        $barcode = trim($barcode);
        if ($barcode === '') {
            return null;
        }
        try {
            $stmt = $db->prepare("SELECT l.*, b.title AS book_title, b.book_code, b.barcode AS book_barcode, b.is_consumable AS book_consumable
                                  FROM library_loans l
                                  LEFT JOIN library_books b ON b.id = l.book_id
                                  WHERE l.status = 'borrowed' AND l.barcode = ?
                                  ORDER BY l.id DESC LIMIT 1");
            $stmt->execute([$barcode]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                return $row;
            }
            $stmt = $db->prepare("SELECT l.*, b.title AS book_title, b.book_code, b.barcode AS book_barcode, b.is_consumable AS book_consumable
                                  FROM library_loans l
                                  JOIN library_books b ON b.id = l.book_id
                                  WHERE l.status = 'borrowed' AND (b.barcode = ? OR b.book_code = ?)
                                  ORDER BY l.id DESC LIMIT 1");
            $stmt->execute([$barcode, $barcode]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }
}

if (!function_exists('library_overdue_fine')) {
    /**
     * Fine currently owed on a loan: the stored amount once the loan is
     * returned or its fine already settled/waived, otherwise the amount
     * accruing while the book is still out.
     */
    function library_overdue_fine(array $loan, float $rate): float
    {
        if (in_array($loan['status'], ['returned', 'lost', 'consumed'], true) || in_array($loan['fine_status'], ['paid', 'waived'], true)) {
            return (float)$loan['fine_amount'];
        }
        return library_fine_for((string)$loan['due_date'], $rate);
    }
}

if (!function_exists('library_record_fine_payment')) {
    /**
     * Settle a loan's fine by recording it as school income, so the money is
     * visible and counted in the Finance module.
     *
     * @return string The income reference used.
     */
    function library_record_fine_payment(PDO $db, array $loan, float $amount, int $user_id): string
    {
        if ($amount <= 0) {
            throw new Exception('There is no outstanding fine to settle.');
        }

        $reference = 'LIB-FINE-' . (int)$loan['id'];
        $label = ($loan['status'] ?? '') === 'lost' ? 'Library lost book' : 'Library fine';
        $description = $label . ' — ' . ($loan['book_title'] ?: 'book')
            . ' (' . $loan['borrower_name'] . ')';

        $stmt = $db->prepare("INSERT INTO school_income
            (source, amount, income_date, academic_year, term, description, reference, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            'Library Fines',
            $amount,
            date('Y-m-d'),
            getCurrentAcademicYear(),
            getCurrentTerm(),
            $description,
            $reference,
            $user_id ?: null,
        ]);

        $db->prepare("UPDATE library_loans
                      SET fine_amount = ?, fine_status = 'paid', fine_paid_date = ?, income_ref = ?, updated_at = ?
                      WHERE id = ?")
           ->execute([$amount, date('Y-m-d'), $reference, date('Y-m-d H:i:s'), (int)$loan['id']]);

        return $reference;
    }
}

if (!function_exists('library_borrower_contact')) {
    /**
     * Resolve who to notify about a loan: the contact phone and (when the
     * borrower has a login) the user id for an in-app notification.
     *
     * - Student  → the primary parent's phone (parents.phone, else users.phone)
     * - Teacher  → teachers.phone (else users.phone) + the teacher's user id
     * - Staff    → staff.phone (else users.phone) + the staff user id
     * - Other    → the phone captured on the loan itself
     *
     * @return array{phone:string,user_id:int,name:string}
     */
    function library_borrower_contact(PDO $db, array $loan): array
    {
        $out = [
            'phone'   => (string)($loan['phone'] ?? ''),
            'user_id' => 0,
            'name'    => (string)($loan['borrower_name'] ?? ''),
        ];
        $ref = trim((string)($loan['borrower_ref'] ?? ''));
        if ($ref === '') {
            return $out;
        }

        try {
            if ($loan['borrower_type'] === 'Student') {
                $stmt = $db->prepare("SELECT COALESCE(p.phone, u.phone) AS phone, u.id AS user_id, u.full_name AS name
                                      FROM students s
                                      JOIN student_parents sp ON sp.student_id = s.id
                                      JOIN parents p ON p.id = sp.parent_id
                                      LEFT JOIN users u ON u.id = p.user_id
                                      WHERE s.admission_number = ?
                                      ORDER BY sp.is_primary DESC
                                      LIMIT 1");
            } elseif ($loan['borrower_type'] === 'Teacher') {
                $stmt = $db->prepare("SELECT COALESCE(t.phone, u.phone) AS phone, u.id AS user_id, u.full_name AS name
                                      FROM teachers t
                                      JOIN users u ON u.id = t.user_id
                                      WHERE t.teacher_id = ?
                                      LIMIT 1");
            } elseif ($loan['borrower_type'] === 'Staff') {
                $stmt = $db->prepare("SELECT u.phone AS phone, u.id AS user_id, u.full_name AS name
                                      FROM staff s
                                      JOIN users u ON u.id = s.user_id
                                      WHERE s.staff_id = ?
                                      LIMIT 1");
            } else {
                return $out;
            }

            $stmt->execute([$ref]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                if (!empty($row['phone'])) {
                    $out['phone'] = (string)$row['phone'];
                }
                if (!empty($row['user_id'])) {
                    $out['user_id'] = (int)$row['user_id'];
                }
                if (!empty($row['name'])) {
                    $out['name'] = (string)$row['name'];
                }
            }
        } catch (Throwable $e) {
            // Keep the loan-phone fallback.
        }

        return $out;
    }
}
