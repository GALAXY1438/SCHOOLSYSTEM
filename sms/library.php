<?php
/**
 * Library — book catalogue, borrowing/returns and late-return fines.
 *
 * Access: library.view to open, library.manage for the catalogue,
 * library.circulate to issue/return, library.fines to settle or waive fines.
 * Settled fines are recorded as school income and appear in the Finance module.
 */
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/library_core.php';
require_once 'includes/fines_core.php';
require_once 'includes/sms_wrapper.php';
require_once 'includes/notification_helper.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();
library_ensure($db);
fines_ensure($db);

$is_super      = ($_SESSION['role'] ?? '') === 'super_admin';
$can_view      = $is_super || userHasPermission('library.view');
$can_manage    = $is_super || userHasPermission('library.manage');
$can_circulate = $is_super || userHasPermission('library.circulate');
$can_fines     = $is_super || userHasPermission('library.fines');

if (!$can_view) {
    header('Location: index.php');
    exit;
}

function lib_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function lib_redirect(string $tab, string $msg = '', string $type = 'success'): void
{
    if ($msg !== '') {
        $_SESSION['library_flash'] = ['msg' => $msg, 'type' => $type];
    }
    header('Location: library?tab=' . urlencode($tab));
    exit;
}

$settings    = library_get_settings($db);
$loan_days   = (int)$settings['loan_days'];
$fine_rate   = (float)$settings['fine_per_day'];
$free_exercise_books = !empty($settings['free_exercise_books']);
$conditions  = library_conditions();
$borrower_types = library_borrower_types();

// ---- Actions --------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $tab = $_POST['tab'] ?? 'books';

    try {
        switch ($action) {
            case 'save_book': {
                if (!$can_manage) {
                    throw new Exception('You do not have permission to manage the catalogue.');
                }
                $id = (int)($_POST['id'] ?? 0);
                $title = trim($_POST['title'] ?? '');
                if ($title === '') {
                    throw new Exception('Enter the book title.');
                }
                $condition = in_array($_POST['book_condition'] ?? '', $conditions, true)
                    ? $_POST['book_condition'] : 'Good';
                $copies = max(1, (int)($_POST['total_copies'] ?? 1));
                $consumable = !empty($_POST['is_consumable']) ? 1 : 0;
                $replacement_cost = max(0, (float)($_POST['replacement_cost'] ?? 0));

                $data = [
                    trim($_POST['book_code'] ?? '') ?: null,
                    trim($_POST['barcode'] ?? '') ?: null,
                    $title,
                    trim($_POST['author'] ?? '') ?: null,
                    trim($_POST['category'] ?? '') ?: null,
                    trim($_POST['isbn'] ?? '') ?: null,
                    trim($_POST['publisher'] ?? '') ?: null,
                    trim($_POST['edition'] ?? '') ?: null,
                    $copies,
                    trim($_POST['shelf'] ?? '') ?: null,
                    $condition,
                    $consumable,
                    $replacement_cost,
                    trim($_POST['notes'] ?? '') ?: null,
                ];

                if ($id > 0) {
                    $data[] = date('Y-m-d H:i:s');
                    $data[] = $id;
                    $db->prepare("UPDATE library_books SET book_code = ?, barcode = ?, title = ?, author = ?, category = ?,
                        isbn = ?, publisher = ?, edition = ?, total_copies = ?, shelf = ?, book_condition = ?,
                        is_consumable = ?, replacement_cost = ?, notes = ?, updated_at = ? WHERE id = ?")->execute($data);
                    lib_redirect('books', 'Book updated.');
                }

                $data[] = (int)($_SESSION['user_id'] ?? 0) ?: null;
                $db->prepare("INSERT INTO library_books (book_code, barcode, title, author, category, isbn, publisher,
                    edition, total_copies, shelf, book_condition, is_consumable, replacement_cost, notes, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")->execute($data);
                lib_redirect('books', 'Book "' . $title . '" added to the catalogue.');
            }

            case 'add_stationery': {
                // Quick-add consumable items (exercise books, pens, chalk, …).
                if (!$can_manage) {
                    throw new Exception('You do not have permission to manage the catalogue.');
                }
                $names = $_POST['item_name'] ?? [];
                $qtys  = $_POST['item_qty'] ?? [];
                if (!is_array($names)) { $names = []; }
                if (!is_array($qtys)) { $qtys = []; }

                $added = 0;
                $topped = 0;
                foreach ($names as $i => $name) {
                    $name = trim((string)$name);
                    if ($name === '') {
                        continue;
                    }
                    $qty = max(1, (int)($qtys[$i] ?? 1));

                    // Merge into an existing consumable item with the same name.
                    $stmt = $db->prepare("SELECT id FROM library_books
                                          WHERE is_consumable = 1 AND LOWER(title) = LOWER(?)
                                          LIMIT 1");
                    $stmt->execute([$name]);
                    $existing = $stmt->fetchColumn();

                    if ($existing) {
                        $db->prepare("UPDATE library_books SET total_copies = total_copies + ?, updated_at = ? WHERE id = ?")
                           ->execute([$qty, date('Y-m-d H:i:s'), (int)$existing]);
                        $topped++;
                    } else {
                        $db->prepare("INSERT INTO library_books (title, category, total_copies, book_condition, is_consumable, created_by)
                                      VALUES (?, 'Stationery', ?, 'Good', 1, ?)")
                           ->execute([$name, $qty, (int)($_SESSION['user_id'] ?? 0) ?: null]);
                        $added++;
                    }
                }

                if ($added === 0 && $topped === 0) {
                    throw new Exception('Tick at least one item to add.');
                }
                lib_redirect('books', 'Stationery saved — ' . $added . ' new, ' . $topped . ' topped up.');
            }

            case 'purge_orphan_loans': {
                // Remove loan records whose book no longer exists in the catalogue.
                if (!$can_circulate) {
                    throw new Exception('You do not have permission to manage loans.');
                }
                $n = (int)$db->query("SELECT COUNT(*)
                                      FROM library_loans l
                                      LEFT JOIN library_books b ON b.id = l.book_id
                                      WHERE b.id IS NULL")->fetchColumn();
                $db->exec("DELETE FROM library_loans
                           WHERE book_id NOT IN (SELECT id FROM library_books)");
                lib_redirect('loans', $n > 0
                    ? ('Cleared ' . $n . ' deleted record(s).')
                    : 'There were no deleted records to clear.');
            }

            case 'delete_loans': {
                // Bulk-delete loan records: either the ticked rows ("selected")
                // or every row in the current view ("view" — respects the list
                // filters so "Clear all" never wipes more than the user sees).
                if (!$can_circulate) {
                    throw new Exception('You do not have permission to manage loans.');
                }
                $mode = ($_POST['delete_mode'] ?? '') === 'view' ? 'view' : 'selected';

                if ($mode === 'view') {
                    $f_status = trim((string)($_POST['filter_status'] ?? ''));
                    $f_q      = trim((string)($_POST['filter_q'] ?? ''));
                    $f_year   = trim((string)($_POST['filter_year'] ?? ''));
                    $where = " WHERE 1 = 1";
                    $params = [];
                    if ($f_status === 'out') {
                        $where .= " AND l.status = 'borrowed'";
                    } elseif ($f_status === 'overdue') {
                        $where .= " AND l.status = 'borrowed' AND l.due_date < ?";
                        $params[] = date('Y-m-d');
                    } elseif ($f_status === 'returned') {
                        $where .= " AND l.status = 'returned'";
                    } elseif ($f_status === 'lost') {
                        $where .= " AND l.status = 'lost'";
                    }
                    if ($f_year !== '' && ctype_digit($f_year)) {
                        $where .= " AND YEAR(l.issued_date) = ?";
                        $params[] = (int)$f_year;
                    }
                    if ($f_q !== '') {
                        $where .= " AND (LOWER(l.borrower_name) LIKE LOWER(?) OR LOWER(l.borrower_ref) LIKE LOWER(?)
                                    OR LOWER(b.title) LIKE LOWER(?))";
                        $like = '%' . $f_q . '%';
                        $params = array_merge($params, [$like, $like, $like]);
                    }
                    $sel = $db->prepare("SELECT l.id FROM library_loans l
                                         LEFT JOIN library_books b ON b.id = l.book_id" . $where);
                    $sel->execute($params);
                    $ids = $sel->fetchAll(PDO::FETCH_COLUMN);
                } else {
                    $ids = array_values(array_filter(
                        array_map('intval', (array)($_POST['loan_ids'] ?? [])),
                        static function ($v) { return $v > 0; }
                    ));
                    if (empty($ids)) {
                        throw new Exception('Select at least one loan to delete.');
                    }
                }

                $count = 0;
                if (!empty($ids)) {
                    $ph = implode(',', array_fill(0, count($ids), '?'));
                    $del = $db->prepare("DELETE FROM library_loans WHERE id IN ($ph)");
                    $del->execute($ids);
                    $count = $del->rowCount();
                }

                lib_redirect('loans', $count > 0
                    ? ($count . ' loan record' . ($count === 1 ? '' : 's') . ' deleted.')
                    : 'Nothing to delete for that selection.');
            }

            case 'delete_book': {
                if (!$can_manage) {
                    throw new Exception('You do not have permission to manage the catalogue.');
                }
                $id = (int)($_POST['id'] ?? 0);
                if (library_book_copies_out($db, $id) > 0) {
                    throw new Exception('This book still has copies out on loan. Record the returns first.');
                }
                $db->prepare("DELETE FROM library_books WHERE id = ?")->execute([$id]);
                lib_redirect('books', 'Book removed from the catalogue.');
            }

            case 'issue_book': {
                if (!$can_circulate) {
                    throw new Exception('You do not have permission to issue books.');
                }
                $borrower_name = trim($_POST['borrower_name'] ?? '');
                if ($borrower_name === '') {
                    throw new Exception('Select a borrower and add at least one item.');
                }
                $borrower_type = in_array($_POST['borrower_type'] ?? '', $borrower_types, true)
                    ? $_POST['borrower_type'] : 'Student';

                // Unpaid fines block new borrowing (settle them in Finance → Fines).
                $unpaid = fines_unpaid_for_borrower($db, $borrower_name, trim($_POST['borrower_ref'] ?? ''));
                if (!empty($unpaid['count'])) {
                    throw new Exception($borrower_name . ' has ' . $unpaid['count'] . ' unpaid fine'
                        . ($unpaid['count'] === 1 ? '' : 's') . ' totalling ' . formatCurrency($unpaid['total'])
                        . '. Settle the fine in Finance → Fines before issuing new books.');
                }

                // Build the cart (book id => copies) from the posted item lists.
                $cart = [];
                $cart_barcode = [];
                $cart_books = (array)($_POST['cart_book'] ?? []);
                $cart_qty   = (array)($_POST['cart_qty'] ?? []);
                $cart_bars  = (array)($_POST['cart_barcode'] ?? []);
                foreach ($cart_books as $i => $bid) {
                    $bid = (int)$bid;
                    if ($bid <= 0) {
                        continue;
                    }
                    $q = max(1, (int)($cart_qty[$i] ?? 1));
                    $cart[$bid] = ($cart[$bid] ?? 0) + $q;
                    $bc = trim((string)($cart_bars[$i] ?? ''));
                    if ($bc !== '' && empty($cart_barcode[$bid])) {
                        $cart_barcode[$bid] = $bc;
                    }
                }
                if (empty($cart)) {
                    throw new Exception('Add at least one item to the list.');
                }

                $issued = trim($_POST['issued_date'] ?? '') ?: date('Y-m-d');
                $due_post = trim($_POST['due_date'] ?? '');

                // Look up every book in the cart, then check stock before writing.
                $ph = implode(',', array_fill(0, count($cart), '?'));
                $stmt = $db->prepare("SELECT id, title, total_copies, is_consumable FROM library_books WHERE id IN ($ph)");
                $stmt->execute(array_keys($cart));
                $booksById = [];
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $booksById[(int)$row['id']] = $row;
                }

                $plan = [];
                foreach ($cart as $bid => $want) {
                    $book = $booksById[$bid] ?? null;
                    if (!$book) {
                        throw new Exception('One of the items no longer exists.');
                    }
                    $avail = (int)$book['total_copies'] - library_book_copies_out($db, $bid);
                    if ($avail < $want) {
                        throw new Exception('"' . $book['title'] . '" only has ' . max(0, $avail)
                            . ' cop' . (abs($avail) === 1 ? 'y' : 'ies') . ' available (you asked for ' . $want . ').');
                    }
                    $is_consumable = !empty($book['is_consumable']);
                    if ($is_consumable) {
                        // Stationery / exercise books are not due back — no due date.
                        $due = $issued;
                    } elseif ($due_post !== '') {
                        $due = $due_post;
                    } else {
                        $due = date('Y-m-d', strtotime($issued . ' +' . $loan_days . ' day'));
                    }
                    $plan[] = ['id' => $bid, 'qty' => $want, 'due' => $due, 'title' => (string)$book['title']];
                }

                $borrower_ref = trim($_POST['borrower_ref'] ?? '') ?: null;
                $phone = trim($_POST['phone'] ?? '') ?: null;
                $userId = (int)($_SESSION['user_id'] ?? 0) ?: null;

                $ins = $db->prepare("INSERT INTO library_loans (book_id, borrower_type, borrower_name, borrower_ref,
                    phone, barcode, issued_date, due_date, status, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'borrowed', ?)");

                $created = 0;
                $summary = [];
                foreach ($plan as $item) {
                    $bc = $cart_barcode[$item['id']] ?? null;
                    for ($i = 0; $i < $item['qty']; $i++) {
                        $ins->execute([$item['id'], $borrower_type, $borrower_name, $borrower_ref,
                            $phone, $bc ?: null, $issued, $item['due'], $userId]);
                        $created++;
                    }
                    $summary[] = $item['title'] . ($item['qty'] > 1 ? ' ×' . $item['qty'] : '');
                }

                if (!empty($_POST['print_register'])) {
                    $qs = ['borrower_ref' => $borrower_ref, 'borrower_name' => $borrower_name, 'print' => 1];
                    header('Location: library_register.php?' . http_build_query(array_filter($qs, static function ($v) {
                        return $v !== '' && $v !== null;
                    })));
                    exit;
                }

                lib_redirect('loans', $created . ' item' . ($created === 1 ? '' : 's') . ' issued to '
                    . $borrower_name . ': ' . implode(', ', $summary) . '.');
            }

            case 'bulk_issue': {
                if (!$can_circulate) {
                    throw new Exception('You do not have permission to issue books.');
                }
                $book_ids = array_values(array_unique(array_filter(
                    array_map('intval', (array)($_POST['book_ids'] ?? [])),
                    static function ($v) { return $v > 0; }
                )));
                $student_ids = array_values(array_unique(array_filter(
                    array_map('intval', (array)($_POST['student_ids'] ?? [])),
                    static function ($v) { return $v > 0; }
                )));
                if (empty($book_ids)) {
                    throw new Exception('Select at least one book to issue.');
                }
                if (empty($student_ids)) {
                    throw new Exception('Select at least one student.');
                }

                $issued = trim($_POST['issued_date'] ?? '') ?: date('Y-m-d');
                $due = trim($_POST['due_date'] ?? '');
                if ($due === '') {
                    $due = date('Y-m-d', strtotime($issued . ' +' . $loan_days . ' day'));
                }
                $class_id = (int)($_POST['class_id'] ?? 0);

                $ph = implode(',', array_fill(0, count($book_ids), '?'));
                $stmt = $db->prepare("SELECT id, total_copies, is_consumable FROM library_books WHERE id IN ($ph)");
                $stmt->execute($book_ids);
                $booksById = [];
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $b) {
                    $booksById[(int)$b['id']] = $b;
                }

                $ph2 = implode(',', array_fill(0, count($student_ids), '?'));
                $stmt = $db->prepare("SELECT s.id, s.admission_number,
                                             CONCAT(s.first_name, ' ', s.last_name) AS name
                                      FROM students s WHERE s.id IN ($ph2)");
                $stmt->execute($student_ids);
                $studentsById = [];
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $s) {
                    $studentsById[(int)$s['id']] = $s;
                }

                // Copies still available for each book after current loans.
                $remaining = [];
                foreach ($book_ids as $bid) {
                    $total = (int)($booksById[$bid]['total_copies'] ?? 0);
                    $remaining[$bid] = $total - library_book_copies_out($db, $bid);
                }

                // Students with unpaid fines cannot borrow new books.
                $blocked = 0;
                $blockedNames = [];
                $allowed_students = [];
                foreach ($student_ids as $sid) {
                    if (!isset($studentsById[$sid])) {
                        continue;
                    }
                    $st = $studentsById[$sid];
                    $unpaid = fines_unpaid_for_borrower($db, (string)$st['name'], (string)($st['admission_number'] ?? '') ?: null);
                    if (!empty($unpaid['count'])) {
                        $blocked++;
                        $blockedNames[] = (string)$st['name'];
                        continue;
                    }
                    $allowed_students[] = $sid;
                }
                $student_ids = $allowed_students;

                $ins = $db->prepare("INSERT INTO library_loans (book_id, borrower_type, borrower_name, borrower_ref,
                    issued_date, due_date, status, created_by)
                    VALUES (?, 'Student', ?, ?, ?, ?, 'borrowed', ?)");
                $userId = (int)($_SESSION['user_id'] ?? 0) ?: null;

                $created = 0;
                $short = 0; // student/book pairs skipped because copies ran out
                foreach ($book_ids as $bid) {
                    foreach ($student_ids as $sid) {
                        if (!isset($studentsById[$sid])) {
                            continue;
                        }
                        if ((int)$remaining[$bid] <= 0) {
                            $short++;
                            continue;
                        }
                        $st = $studentsById[$sid];
                        // Stationery / consumables carry no due date.
                        $dueForBook = !empty($booksById[$bid]['is_consumable']) ? $issued : $due;
                        $ins->execute([
                            $bid,
                            (string)$st['name'],
                            (string)($st['admission_number'] ?? '') ?: null,
                            $issued,
                            $dueForBook,
                            $userId,
                        ]);
                        $remaining[$bid]--;
                        $created++;
                    }
                }

                $msg = $created . ' book' . ($created === 1 ? '' : 's') . ' issued to '
                    . count($student_ids) . ' student' . (count($student_ids) === 1 ? '' : 's') . '.';
                if ($short > 0) {
                    $msg .= ' ' . $short . ' could not be issued (not enough copies).';
                }
                if ($blocked > 0) {
                    $msg .= ' ' . $blocked . ' student' . ($blocked === 1 ? '' : 's')
                        . ' skipped for unpaid fines (' . implode(', ', array_slice($blockedNames, 0, 5))
                        . (count($blockedNames) > 5 ? ', ...' : '') . ') — settle in Finance → Fines.';
                }

                if (!empty($_POST['print_register'])) {
                    $_SESSION['library_flash'] = ['msg' => $msg, 'type' => ($short > 0 || $blocked > 0) ? 'error' : 'success'];
                    $qs = ['print' => 1];
                    if ($class_id > 0) {
                        $qs['class_id'] = $class_id;
                    } else {
                        $qs['all'] = 1;
                    }
                    header('Location: library_register.php?' . http_build_query($qs));
                    exit;
                }

                lib_redirect('loans', $msg, ($short > 0 || $blocked > 0) ? 'error' : 'success');
            }

            case 'teacher_bulk_issue': {
                // A teacher collects several copies of one or more books for a
                // class. The librarian sets how many copies the teacher takes.
                if (!$can_circulate) {
                    throw new Exception('You do not have permission to issue books.');
                }
                $teacher_name = trim($_POST['teacher_name'] ?? '');
                if ($teacher_name === '') {
                    throw new Exception('Select the teacher who is collecting the books.');
                }
                $teacher_ref = trim($_POST['teacher_ref'] ?? '') ?: null;
                $teacher_phone = trim($_POST['teacher_phone'] ?? '') ?: null;

                // Unpaid fines block new borrowing (settle them in Finance → Fines).
                $unpaid = fines_unpaid_for_borrower($db, $teacher_name, $teacher_ref);
                if (!empty($unpaid['count'])) {
                    throw new Exception($teacher_name . ' has ' . $unpaid['count'] . ' unpaid fine'
                        . ($unpaid['count'] === 1 ? '' : 's') . ' totalling ' . formatCurrency($unpaid['total'])
                        . '. Settle the fine in Finance → Fines before issuing new books.');
                }
                $class_id = (int)($_POST['class_id'] ?? 0);
                $class_label = '';
                if ($class_id > 0) {
                    $stmtc = $db->prepare("SELECT class_name FROM classes WHERE id = ?");
                    $stmtc->execute([$class_id]);
                    $class_label = (string)($stmtc->fetchColumn() ?: '');
                }

                $book_ids = array_values(array_unique(array_filter(
                    array_map('intval', (array)($_POST['book_ids'] ?? [])),
                    static function ($v) { return $v > 0; }
                )));
                if (empty($book_ids)) {
                    throw new Exception('Select at least one book.');
                }
                $qty = (array)($_POST['qty'] ?? []);

                $issued = trim($_POST['issued_date'] ?? '') ?: date('Y-m-d');
                $due = trim($_POST['due_date'] ?? '');
                if ($due === '') {
                    $due = date('Y-m-d', strtotime($issued . ' +' . $loan_days . ' day'));
                }

                $ins = $db->prepare("INSERT INTO library_loans (book_id, borrower_type, borrower_name, borrower_ref,
                    phone, issued_date, due_date, status, created_by, notes)
                    VALUES (?, 'Teacher', ?, ?, ?, ?, ?, 'borrowed', ?, ?)");
                $userId = (int)($_SESSION['user_id'] ?? 0) ?: null;
                $note = $class_label !== '' ? ('Bulk for class: ' . $class_label) : null;

                $created = 0;
                $short = 0;
                foreach ($book_ids as $bid) {
                    $want = max(1, (int)($qty[$bid] ?? 1));
                    $stmt = $db->prepare("SELECT total_copies, is_consumable FROM library_books WHERE id = ?");
                    $stmt->execute([$bid]);
                    $brow = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['total_copies' => 0, 'is_consumable' => 0];
                    $total = (int)$brow['total_copies'];
                    if ($total <= 0) {
                        $short += $want;
                        continue;
                    }
                    // Stationery / consumables carry no due date.
                    $dueForBook = !empty($brow['is_consumable']) ? $issued : $due;
                    $avail = $total - library_book_copies_out($db, $bid);
                    $give = min($want, max(0, $avail));
                    for ($i = 0; $i < $give; $i++) {
                        $ins->execute([$bid, $teacher_name, $teacher_ref, $teacher_phone, $issued, $dueForBook, $userId, $note]);
                        $created++;
                    }
                    if ($give < $want) {
                        $short += ($want - $give);
                    }
                }

                $msg = $created . ' cop' . ($created === 1 ? 'y' : 'ies') . ' issued to ' . $teacher_name . '.';
                if ($short > 0) {
                    $msg .= ' ' . $short . ' could not be issued (not enough copies).';
                }

                if (!empty($_POST['print_register']) && $teacher_ref !== null) {
                    $_SESSION['library_flash'] = ['msg' => $msg, 'type' => $short > 0 ? 'error' : 'success'];
                    $qs = ['borrower_ref' => $teacher_ref, 'borrower_name' => $teacher_name, 'print' => 1];
                    header('Location: library_register.php?' . http_build_query($qs));
                    exit;
                }

                lib_redirect('loans', $msg, $short > 0 ? 'error' : 'success');
            }

            case 'return_by_scan': {
                if (!$can_circulate) {
                    throw new Exception('You do not have permission to record returns.');
                }
                $barcode = trim($_POST['barcode'] ?? '');
                if ($barcode === '') {
                    throw new Exception('Scan or type a book barcode to return it.');
                }
                $loan = library_borrowed_loan_by_barcode($db, $barcode);
                if (!$loan) {
                    throw new Exception('No book on loan matches barcode "' . $barcode . '".');
                }
                $returned = date('Y-m-d');
                $fine = !empty($loan['book_consumable'])
                    ? 0.0
                    : library_fine_for((string)$loan['due_date'], $fine_rate, $returned);

                // A late return must be settled (paid or waived) before it is confirmed.
                if ($fine > 0) {
                    throw new Exception('"' . ($loan['book_title'] ?: 'Book') . '" is '
                        . library_days_late((string)$loan['due_date'], $returned)
                        . ' day(s) late — a fine of ' . formatCurrency($fine)
                        . ' is due. Use the Return button on the loan row to pay or waive it first.');
                }

                $db->prepare("UPDATE library_loans
                              SET returned_date = ?, status = 'returned', fine_amount = 0, fine_status = 'none', updated_at = ?
                              WHERE id = ?")
                   ->execute([$returned, date('Y-m-d H:i:s'), (int)$loan['id']]);

                $name = $loan['book_title'] ?: 'Book';
                lib_redirect('loans', '"' . $name . '" returned from ' . $loan['borrower_name'] . '. No fine.');
            }

            case 'return_book': {
                if (!$can_circulate) {
                    throw new Exception('You do not have permission to record returns.');
                }
                $id = (int)($_POST['id'] ?? 0);
                $loan = library_loan_by_id($db, $id);
                if (!$loan) {
                    throw new Exception('Loan not found.');
                }
                if ($loan['status'] === 'returned') {
                    throw new Exception('This book has already been returned.');
                }
                $returned = trim($_POST['returned_date'] ?? '') ?: date('Y-m-d');
                $fine = !empty($loan['book_consumable'])
                    ? 0.0
                    : library_fine_for((string)$loan['due_date'], $fine_rate, $returned);
                $settle = (string)($_POST['settle'] ?? '');
                $user_id = (int)($_SESSION['user_id'] ?? 0);

                // No return may be confirmed while a fine is outstanding: the
                // operator must either collect the fine (Pay) or forgive it
                // (Waive) as part of the return.
                if ($fine > 0 && !in_array($settle, ['pay', 'waive'], true)) {
                    throw new Exception('A late fine of ' . formatCurrency($fine)
                        . ' is due on this return. Choose “Pay Fine & Return” or “Waive & Return” to confirm it.');
                }
                if ($fine <= 0) {
                    $settle = '';
                }

                if ($settle === 'pay') {
                    if (!$can_fines) {
                        throw new Exception('You do not have permission to collect fines.');
                    }
                    $reference = library_record_fine_payment($db, $loan, $fine, $user_id);
                    $db->prepare("UPDATE library_loans
                                  SET returned_date = ?, status = 'returned', updated_at = ?
                                  WHERE id = ?")
                       ->execute([$returned, date('Y-m-d H:i:s'), $id]);
                    lib_redirect('loans', 'Book returned. Fine of ' . formatCurrency($fine)
                        . ' collected and recorded as income (' . $reference . ').');
                }

                if ($settle === 'waive') {
                    if (!$can_fines) {
                        throw new Exception('You do not have permission to waive fines.');
                    }
                    $db->prepare("UPDATE library_loans
                                  SET returned_date = ?, status = 'returned', fine_amount = ?, fine_status = 'waived', updated_at = ?
                                  WHERE id = ?")
                       ->execute([$returned, $fine, date('Y-m-d H:i:s'), $id]);
                    lib_redirect('loans', 'Book returned. Fine of ' . formatCurrency($fine) . ' waived.');
                }

                $db->prepare("UPDATE library_loans
                              SET returned_date = ?, status = 'returned', fine_amount = 0, fine_status = 'none', updated_at = ?
                              WHERE id = ?")
                   ->execute([$returned, date('Y-m-d H:i:s'), $id]);

                lib_redirect('loans', 'Book returned on time. No fine.');
            }

            case 'renew_loan': {
                if (!$can_circulate) {
                    throw new Exception('You do not have permission to extend loans.');
                }
                $id = (int)($_POST['id'] ?? 0);
                $loan = library_loan_by_id($db, $id);
                if (!$loan) {
                    throw new Exception('Loan not found.');
                }
                if ($loan['status'] === 'returned') {
                    throw new Exception('This book has already been returned.');
                }
                $chosen = trim($_POST['due_date'] ?? '');
                if ($chosen !== '') {
                    $ts = strtotime($chosen);
                    if ($ts === false) {
                        throw new Exception('Enter a valid new due date.');
                    }
                    $new_due = date('Y-m-d', $ts);
                } else {
                    $new_due = date('Y-m-d', strtotime((string)$loan['due_date'] . ' +' . $loan_days . ' day'));
                }
                $db->prepare("UPDATE library_loans SET due_date = ?, updated_at = ? WHERE id = ?")
                   ->execute([$new_due, date('Y-m-d H:i:s'), $id]);
                lib_redirect('loans', 'Loan extended to ' . date('d M Y', strtotime($new_due)) . '.');
            }

            case 'consume_loan': {
                // A free exercise book that has been written in / used up. It is
                // not returned and never attracts a fine; the borrower may be
                // handed a fresh copy straight away.
                if (!$can_circulate) {
                    throw new Exception('You do not have permission to manage loans.');
                }
                $id = (int)($_POST['id'] ?? 0);
                $loan = library_loan_by_id($db, $id);
                if (!$loan) {
                    throw new Exception('Loan not found.');
                }
                if ($loan['status'] !== 'borrowed') {
                    throw new Exception('This loan is no longer active.');
                }
                $today = date('Y-m-d');

                $db->prepare("UPDATE library_loans
                              SET status = 'consumed', returned_date = ?, fine_amount = 0, fine_status = 'none', updated_at = ?
                              WHERE id = ?")
                   ->execute([$today, date('Y-m-d H:i:s'), $id]);

                // The copy has left the school, so reduce the catalogue count
                // (never below the copies still on loan).
                $book_id = (int)$loan['book_id'];
                $out = library_book_copies_out($db, $book_id);
                $stmt = $db->prepare("SELECT total_copies FROM library_books WHERE id = ?");
                $stmt->execute([$book_id]);
                $total = (int)$stmt->fetchColumn();
                $new_total = max($out, $total - 1);
                if ($new_total !== $total) {
                    $db->prepare("UPDATE library_books SET total_copies = ?, updated_at = ? WHERE id = ?")
                       ->execute([$new_total, date('Y-m-d H:i:s'), $book_id]);
                }

                if (!empty($_POST['replace'])) {
                    $avail = $new_total - library_book_copies_out($db, $book_id);
                    if ($avail <= 0) {
                        lib_redirect('loans', 'Copy marked used up, but no copies are left to replace it — add stock first.', 'error');
                    }
                    $due = date('Y-m-d', strtotime($today . ' +' . $loan_days . ' day'));
                    $db->prepare("INSERT INTO library_loans (book_id, borrower_type, borrower_name, borrower_ref,
                        phone, issued_date, due_date, status, created_by)
                        VALUES (?, ?, ?, ?, ?, ?, ?, 'borrowed', ?)")
                       ->execute([
                           $book_id,
                           (string)$loan['borrower_type'],
                           (string)$loan['borrower_name'],
                           $loan['borrower_ref'] ?: null,
                           $loan['phone'] ?: null,
                           $today,
                           $due,
                           (int)($_SESSION['user_id'] ?? 0) ?: null,
                       ]);
                    lib_redirect('loans', 'Worn-out copy replaced with a new one for ' . $loan['borrower_name'] . ' (free).');
                }

                lib_redirect('loans', 'Exercise book recorded as used up for ' . $loan['borrower_name'] . '.');
            }

            case 'mark_lost': {
                // The borrower has lost the book. Mark the copy lost, raise the
                // money charge (settled later in Finance) or ask for a
                // replacement copy, then notify the parent (students) or the
                // borrower themself (teachers/staff).
                if (!$can_circulate) {
                    throw new Exception('You do not have permission to manage loans.');
                }
                $id = (int)($_POST['id'] ?? 0);
                $loan = library_loan_by_id($db, $id);
                if (!$loan) {
                    throw new Exception('Loan not found.');
                }
                if ($loan['status'] !== 'borrowed') {
                    throw new Exception('Only a book that is currently on loan can be marked lost.');
                }

                $ts = strtotime(trim($_POST['lost_date'] ?? ''));
                $lost_date = $ts !== false ? date('Y-m-d', $ts) : date('Y-m-d');

                $resolution = (($_POST['resolution'] ?? 'money') === 'replace') ? 'replace' : 'money';
                $charge = $resolution === 'money' ? max(0.0, (float)($_POST['charge'] ?? 0)) : 0.0;
                $stored_resolution = $charge > 0 ? 'money' : 'replace';

                $note_line = 'Reported lost on ' . date('d M Y', strtotime($lost_date))
                    . ($charge > 0 ? ' — charge raised' : ' — replacement copy requested');
                $notes = trim((string)($loan['notes'] ?? ''));
                $notes = $notes === '' ? $note_line : $notes . "\n" . $note_line;

                $db->prepare("UPDATE library_loans
                              SET status = 'lost', lost_date = ?, lost_resolution = ?, fine_amount = ?, fine_status = ?,
                                  notes = ?, updated_at = ?
                              WHERE id = ?")
                   ->execute([
                       $lost_date,
                       $stored_resolution,
                       $charge,
                       $charge > 0 ? 'unpaid' : 'none',
                       $notes,
                       date('Y-m-d H:i:s'),
                       $id,
                   ]);

                // The physical copy is gone — reduce the catalogue count (never
                // below the copies still on loan).
                $book_id = (int)$loan['book_id'];
                $out = library_book_copies_out($db, $book_id);
                $stmt = $db->prepare("SELECT total_copies FROM library_books WHERE id = ?");
                $stmt->execute([$book_id]);
                $total = (int)$stmt->fetchColumn();
                $new_total = max($out, $total - 1);
                if ($new_total !== $total) {
                    $db->prepare("UPDATE library_books SET total_copies = ?, updated_at = ? WHERE id = ?")
                       ->execute([$new_total, date('Y-m-d H:i:s'), $book_id]);
                }

                // Compose the message.
                $school = getSchoolSettings();
                $school_name = trim((string)($school['school_name'] ?? '')) ?: 'School';
                $title = (string)($loan['book_title'] ?: 'a library book');
                $code  = trim((string)($loan['book_code'] ?? ''));
                $borrower = (string)$loan['borrower_name'];

                $msg = $school_name . ' Library: the book "' . $title . '"'
                    . ($code !== '' ? ' (' . $code . ')' : '')
                    . ' borrowed by ' . $borrower . ' has been reported lost.';
                if ($resolution === 'money' && $charge > 0) {
                    $msg .= ' Kindly pay ' . formatCurrency($charge)
                        . ' or bring a new copy / an acceptable alternative of the book to the school library.';
                } else {
                    $msg .= ' Kindly bring a new copy or an acceptable alternative of the book to the school library as a replacement.';
                }

                $contact = library_borrower_contact($db, $loan);
                $info = [];

                // In-app notification for borrowers who have a login (teachers/staff).
                if (!empty($contact['user_id']) && $loan['borrower_type'] !== 'Student') {
                    notifyUser($db, (int)$contact['user_id'], 'Library: book reported lost', $msg, 'warning');
                    $info[] = 'in-app notification sent';
                }

                // SMS: to the parent for a student, else to the borrower's phone.
                if (!empty($_POST['notify'])) {
                    $phone = trim((string)$contact['phone']);
                    if ($phone === '') {
                        $info[] = 'no phone on file';
                    } else {
                        $phone_fmt = BlessedTextsSMS::formatPhoneNumber($phone);
                        $res = sendSingleSMSWithBalance($db, $_SESSION['user_id'] ?? null, $phone_fmt, $msg);
                        if (!empty($res['success'])) {
                            try {
                                $db->prepare("INSERT INTO sms_logs
                                    (recipient_type, recipient_id, phone_number, message, message_type, status, sent_at)
                                    VALUES (?, ?, ?, ?, 'library_lost', 'sent', NOW())")
                                   ->execute([strtolower((string)$loan['borrower_type']), (int)$loan['id'], $phone_fmt, $msg]);
                            } catch (Exception $e) {
                                // ignore logging errors
                            }
                            $info[] = 'SMS sent to ' . $phone_fmt;
                        } else {
                            $info[] = 'SMS failed (' . ($res['error'] ?? 'unknown') . ')';
                        }
                    }
                }

                $suffix = $info ? ' (' . implode(', ', $info) . ')' : '';
                lib_redirect('loans', 'Book marked lost for ' . $borrower . '.' . $suffix);
            }

            case 'waive_fine': {
                if (!$can_fines) {
                    throw new Exception('You do not have permission to waive fines.');
                }
                $id = (int)($_POST['id'] ?? 0);
                $db->prepare("UPDATE library_loans SET fine_status = 'waived', updated_at = ? WHERE id = ?")
                   ->execute([date('Y-m-d H:i:s'), $id]);
                lib_redirect('fines', 'Fine waived.');
            }

            case 'delete_fine_charge': {
                if (!$can_fines) {
                    throw new Exception('You do not have permission to delete fines.');
                }
                $id = (int)($_POST['id'] ?? 0);
                $loan = library_loan_by_id($db, $id);
                if (!$loan) {
                    throw new Exception('Fine not found.');
                }
                // Remove any income recorded for this fine so the books stay balanced.
                $reference = $loan['income_ref'] ?: ('LIB-FINE-' . $id);
                $db->prepare("DELETE FROM school_income WHERE reference = ?")->execute([$reference]);
                $db->prepare("UPDATE library_loans
                              SET fine_amount = 0, fine_status = 'none', fine_paid_date = NULL, income_ref = NULL, updated_at = ?
                              WHERE id = ?")
                   ->execute([date('Y-m-d H:i:s'), $id]);
                lib_redirect('fines', 'Fine deleted.');
            }

            case 'save_settings': {
                if (!$can_manage) {
                    throw new Exception('You do not have permission to change library settings.');
                }
                library_save_settings($db, (int)($_POST['loan_days'] ?? 14), (float)($_POST['fine_per_day'] ?? 0),
                    !empty($_POST['free_exercise_books']) ? 1 : 0);
                lib_redirect('settings', 'Library settings saved.');
            }
        }
    } catch (Throwable $e) {
        lib_redirect($tab, $e->getMessage(), 'error');
    }
}

// ---- Flash ----------------------------------------------------------------
$message = '';
$message_type = 'success';
if (!empty($_SESSION['library_flash'])) {
    $message = (string)($_SESSION['library_flash']['msg'] ?? '');
    $message_type = (string)($_SESSION['library_flash']['type'] ?? 'success');
    unset($_SESSION['library_flash']);
}

// ---- Data -----------------------------------------------------------------
$active_tab = in_array($_GET['tab'] ?? '', ['books', 'loans', 'fines', 'settings'], true)
    ? $_GET['tab'] : 'books';

$q = trim($_GET['q'] ?? '');
$category = trim($_GET['category'] ?? '');
$status = trim($_GET['status'] ?? '');
$year = trim($_GET['year'] ?? '');

$books = library_books_all($db, $active_tab === 'books' ? $q : '', $category);
$categories = library_book_categories($db);
$loans = library_loans_all($db, $active_tab === 'loans' ? $status : '', $active_tab === 'loans' ? $q : '', $active_tab === 'loans' ? $year : '');

// Distinct issue years, for the loans "Year" filter/grouping.
$loan_years = [];
if ($active_tab === 'loans') {
    try {
        $loan_years = $db->query("SELECT DISTINCT YEAR(issued_date) AS y
                                  FROM library_loans
                                  WHERE issued_date IS NOT NULL
                                  ORDER BY y DESC")->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {
        $loan_years = [];
    }
}

// Loan records whose book has since been removed from the catalogue.
$orphan_count = 0;
if ($active_tab === 'loans') {
    try {
        $orphan_count = (int)$db->query("SELECT COUNT(*)
                                         FROM library_loans l
                                         LEFT JOIN library_books b ON b.id = l.book_id
                                         WHERE b.id IS NULL")->fetchColumn();
    } catch (Exception $e) {
        $orphan_count = 0;
    }
}

// Fines: every loan that has (or is accruing) a fine.
$fines = [];
foreach (library_loans_all($db, '') as $l) {
    if (!empty($l['book_consumable'])) {
        continue; // Free exercise books never attract a fine.
    }
    if (library_overdue_fine($l, $fine_rate) > 0 || (float)$l['fine_amount'] > 0) {
        $fines[] = $l;
    }
}

// Books with at least one copy available, for the issue dropdown.
$issuable_books = array_values(array_filter(library_books_all($db), static function ($b) {
    return ((int)$b['total_copies'] - (int)$b['copies_out']) > 0;
}));

$today = date('Y-m-d');
$default_due = date('Y-m-d', strtotime($today . ' +' . $loan_days . ' day'));

$page_title = 'Library';
include 'includes/header.php';
?>
<style>
.lib-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 12px; }
.lib-head h2 { margin: 0 0 3px; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.lib-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }

.lib-tabs { display: flex; gap: 4px; flex-wrap: wrap; margin-bottom: 12px; border-bottom: 1px solid var(--mono-border); }
.lib-tab { padding: 9px 14px; border: none; background: none; cursor: pointer; font-family: inherit; font-size: 13px; font-weight: 500; color: var(--mono-muted); border-bottom: 2px solid transparent; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
.lib-tab .mi { font-size: 17px; }
.lib-tab:hover { color: var(--mono-text); }
.lib-tab.active { color: var(--mono-text); border-bottom-color: var(--mono-solid); }

body .card { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: none !important; margin-bottom: 12px !important; }
.card-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
.card-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }
.card-sub { font-size: 11.5px; color: var(--mono-muted); }
.table-container { overflow-x: auto; }

body .data-table { width: 100%; border-collapse: collapse; }
body .data-table th { background: var(--mono-surface-2) !important; padding: 9px 12px; text-align: left; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted) !important; border-bottom: 1px solid var(--mono-border) !important; white-space: nowrap; }
body .data-table td { padding: 10px 12px; border-bottom: 1px solid var(--mono-border) !important; font-size: 12.5px; color: var(--mono-text); vertical-align: middle; }
body .data-table tbody tr:hover { background: var(--mono-hover) !important; }
body .data-table td[colspan] { text-align: center; color: var(--mono-muted) !important; padding: 24px 12px; }

body .badge { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 10px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; background: transparent !important; border: 1px solid var(--mono-border) !important; color: var(--mono-text-2) !important; }
.lib-badge-ok { border-color: var(--mono-border-strong) !important; color: var(--mono-text) !important; }
.lib-badge-late { border-style: dashed !important; }
.lib-badge-wait { border-style: solid !important; }

body .material-btn, body .mbtn { height: 32px; padding: 0 13px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; font-family: inherit; font-size: 12.5px; font-weight: 500; border-radius: 6px; background: transparent; color: var(--mono-text); border: 1px solid var(--mono-border-strong); cursor: pointer; text-decoration: none; white-space: nowrap; }
body .material-btn:hover, body .mbtn:hover { background: var(--mono-hover); }
body .material-btn .mi, body .mbtn .mi { font-size: 16px; }
body .material-btn.primary, body .mbtn.primary { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; border-color: var(--mono-solid) !important; }
body .mbtn.ghost { border-color: var(--mono-border) !important; }

body .action-btn { height: 28px; min-width: 28px; padding: 0 8px; display: inline-flex; align-items: center; justify-content: center; gap: 4px; border: 1px solid var(--mono-border) !important; border-radius: 6px; background: var(--mono-surface) !important; color: var(--mono-text-2) !important; margin-right: 4px; cursor: pointer; font-size: 11.5px; font-family: inherit; }
body .action-btn:hover { background: var(--mono-hover) !important; color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }
body .action-btn .mi { font-size: 16px; }

.lib-filters { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
.lib-search { position: relative; width: 220px; max-width: 100%; }
.lib-search input { width: 100%; height: 32px; padding: 0 10px 0 32px; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text); font-family: inherit; font-size: 12px; box-sizing: border-box; }
.lib-search input:focus { outline: none; border-color: var(--mono-border-strong); }
.lib-search .mi { position: absolute; left: 9px; top: 50%; transform: translateY(-50%); font-size: 17px; color: var(--mono-text-2) !important; opacity: 1; pointer-events: none; }
body .form-group .lib-search input { padding-left: 32px; }
.lib-filters select { height: 32px; padding: 0 10px; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text); font-family: inherit; font-size: 12px; }

.lib-stats { display: flex; gap: 8px; flex-wrap: wrap; }
.lib-stat { min-width: 96px; padding: 8px 12px; background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 8px; }
.lib-stat .n { font-size: 18px; font-weight: 600; color: var(--mono-text); }
.lib-stat .l { font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }

.alert { padding: 10px 12px; border-radius: 8px; margin-bottom: 12px; display: flex; align-items: center; gap: 8px; font-size: 12.5px; background: var(--mono-surface-2) !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border) !important; border-left: 3px solid var(--mono-border-strong) !important; }
.alert .mi { font-size: 16px; }

.modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,.45); z-index: 1000; align-items: center; justify-content: center; padding: 16px; }
.modal.show { display: flex; }
body .modal-content { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; width: 92%; max-width: 580px; max-height: 90vh; overflow-y: auto; padding: 0 !important; }
#deleteModal.modal .modal-content, #returnModal.modal .modal-content, #extendModal.modal .modal-content { max-width: 440px; }
.modal-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; position: sticky; top: 0; background: var(--mono-surface); z-index: 2; }
.modal-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }
.modal-body { padding: 14px; }
.modal-body p { margin: 0 0 10px; font-size: 12.5px; color: var(--mono-muted); }
.modal-footer { padding: 10px 14px; border-top: 1px solid var(--mono-border); display: flex; justify-content: flex-end; gap: 8px; }
.close-btn { display: flex; align-items: center; justify-content: center; width: 26px; height: 26px; padding: 0; background: none; border: none; border-radius: 6px; color: var(--mono-text-2); cursor: pointer; }
.close-btn:hover { background: var(--mono-hover); }
.close-btn .mi { font-size: 17px; }

.form-group { margin-bottom: 10px; }
.form-group label { display: block; margin-bottom: 4px; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }
.form-group input, .form-group select, .form-group textarea { width: 100%; height: 36px; padding: 0 10px; border: 1px solid var(--mono-border); border-radius: 6px; font-family: inherit; font-size: 12.5px; background: var(--mono-surface); color: var(--mono-text); box-sizing: border-box; }
.form-group textarea { height: auto; min-height: 60px; padding: 8px 10px; resize: vertical; }
.form-group input:focus, .form-group select:focus, .form-group textarea:focus { outline: none; border-color: var(--mono-border-strong); }
.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 0 12px; }

.lib-check { display: flex; align-items: center; gap: 7px; font-size: 12.5px; color: var(--mono-text); cursor: pointer; }
.lib-check input { width: 15px; height: 15px; margin: 0; accent-color: var(--mono-solid); }
.bulk-box { max-height: 210px; overflow-y: auto; border: 1px solid var(--mono-border); border-radius: 8px; background: var(--mono-surface); }
.lib-check-row { display: flex; align-items: flex-start; gap: 8px; padding: 7px 10px; border-bottom: 1px solid var(--mono-border); font-size: 12.5px; color: var(--mono-text); cursor: pointer; }
.lib-check-row:last-child { border-bottom: none; }
.lib-check-row:hover { background: var(--mono-hover); }
.lib-check-row input { width: 15px; height: 15px; margin: 2px 0 0; flex: 0 0 auto; accent-color: var(--mono-solid); }
.lib-scanbar { display: flex; gap: 8px; align-items: flex-end; flex-wrap: wrap; }
.lib-scanbar .form-group { margin: 0; flex: 1 1 260px; }

.tb-row { display: flex; align-items: center; gap: 8px; padding: 7px 10px; border-bottom: 1px solid var(--mono-border); font-size: 12.5px; color: var(--mono-text); }
.tb-row:last-child { border-bottom: none; }
.tb-row input[type=checkbox] { width: 15px; height: 15px; margin: 0; flex: 0 0 auto; accent-color: var(--mono-solid); }
.tb-row .tb-title { flex: 1 1 auto; }
.tb-row .tb-qty, .tb-row input[type=number] { width: 76px; height: 30px; padding: 0 6px; flex: 0 0 auto; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text); font-family: inherit; font-size: 12.5px; }
.tb-row input[type=text] { flex: 1 1 auto; min-width: 0; height: 30px; padding: 0 8px; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text); font-family: inherit; font-size: 12.5px; }

.issue-add { display: flex; gap: 8px; align-items: center; }
.issue-add select { flex: 1 1 auto; min-width: 0; }
.issue-add input[type=number] { width: 76px; flex: 0 0 auto; }
.issue-add .mbtn { flex: 0 0 auto; display: inline-flex; align-items: center; gap: 5px; }
.issue-cart { margin-top: 8px; border: 1px solid var(--mono-border); border-radius: 8px; overflow: hidden; }
.issue-cart-row { display: flex; align-items: center; gap: 8px; padding: 8px 10px; border-bottom: 1px solid var(--mono-border); font-size: 12.5px; color: var(--mono-text); }
.issue-cart-row:last-child { border-bottom: none; }
.issue-cart-title { flex: 1 1 auto; min-width: 0; display: flex; align-items: center; gap: 6px; }
.issue-cart-name { flex: 1 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.issue-cart-title .badge { flex: 0 0 auto; }
.issue-cart-qty { width: 64px; height: 30px; padding: 0 6px; flex: 0 0 auto; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text); font-family: inherit; font-size: 12.5px; text-align: center; }
.issue-cart-del { flex: 0 0 auto; width: 30px; height: 30px; display: inline-flex; align-items: center; justify-content: center; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-muted); cursor: pointer; }
.issue-cart-del:hover { color: var(--mono-text); background: var(--mono-hover); }
.issue-cart-del .mi { font-size: 16px; }

.loans-toolbar { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; padding: 9px 14px; border-bottom: 1px solid var(--mono-border); background: var(--mono-surface-2); }
.loans-toolbar-actions { display: flex; gap: 8px; margin-left: auto; }
body .loans-toolbar-actions .mbtn { height: 30px; }
body .mbtn:disabled { opacity: .5; cursor: not-allowed; }
body .check-col { width: 38px; text-align: center; padding-left: 12px !important; padding-right: 0 !important; }
body .check-col input[type=checkbox] { width: 15px; height: 15px; margin: 0; accent-color: var(--mono-solid); cursor: pointer; }
body .data-table tr.year-row td { background: var(--mono-surface-2) !important; padding: 6px 12px !important; border-bottom: 1px solid var(--mono-border) !important; }
body .data-table tr.year-row:hover td { background: var(--mono-surface-2) !important; }
.year-tag { display: inline-block; font-size: 11px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }

@media (max-width: 720px) { .lib-search { width: 100%; } .form-row { grid-template-columns: 1fr; } .loans-toolbar-actions { margin-left: 0; } }
</style>

<?php if ($message !== ''): ?>
<div class="alert">
    <span class="mi <?php echo 'mi-' . ($message_type === 'success' ? 'check_circle' : 'error'); ?>"></span>
    <span><?php echo lib_e($message); ?></span>
</div>
<?php endif; ?>

<div class="lib-head">
    <div>
        <h2>Library</h2>
        <p>Catalogue, borrowing &amp; returns &mdash; late returns attract a fine settled through Finance</p>
    </div>
    <?php if ($active_tab === 'books' && $can_manage): ?>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <button type="button" class="material-btn" onclick="openStationeryModal()">
            <span class="mi mi-inventory"></span> Add Stationery
        </button>
        <button type="button" class="material-btn primary" onclick="openBookModal()">
            <span class="mi mi-add"></span> Add Book
        </button>
    </div>
    <?php elseif ($active_tab === 'loans' && $can_circulate): ?>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <?php if ($orphan_count > 0): ?>
        <form method="POST" style="display:inline;" onsubmit="return confirm('Delete <?php echo (int)$orphan_count; ?> loan record(s) whose book no longer exists? This cannot be undone.');">
            <input type="hidden" name="action" value="purge_orphan_loans">
            <input type="hidden" name="tab" value="loans">
            <button type="submit" class="material-btn">
                <span class="mi mi-delete"></span> Clear deleted (<?php echo (int)$orphan_count; ?>)
            </button>
        </form>
        <?php endif; ?>
        <button type="button" class="material-btn" onclick="openTeacherModal()">
            <span class="mi mi-assignment_ind"></span> Teacher Borrow
        </button>
        <button type="button" class="material-btn" onclick="openBulkModal()">
            <span class="mi mi-done_all"></span> Bulk Issue
        </button>
        <button type="button" class="material-btn primary" onclick="openIssueModal()">
            <span class="mi mi-add"></span> Issue Book
        </button>
    </div>
    <?php endif; ?>
</div>

<div class="lib-tabs">
    <a class="lib-tab <?php echo $active_tab === 'books' ? 'active' : ''; ?>" href="library?tab=books"><span class="mi mi-library_books"></span> Catalogue</a>
    <a class="lib-tab <?php echo $active_tab === 'loans' ? 'active' : ''; ?>" href="library?tab=loans"><span class="mi mi-swap_horiz"></span> Circulation</a>
    <a class="lib-tab <?php echo $active_tab === 'fines' ? 'active' : ''; ?>" href="library?tab=fines"><span class="mi mi-payments"></span> Fines</a>
    <?php if ($can_manage): ?>
    <a class="lib-tab <?php echo $active_tab === 'settings' ? 'active' : ''; ?>" href="library?tab=settings"><span class="mi mi-tune"></span> Settings</a>
    <?php endif; ?>
</div>

<?php /* ================= CATALOGUE ================= */ ?>
<?php if ($active_tab === 'books'): ?>
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Books <span class="card-sub">(<?php echo count($books); ?>)</span></h3>
        <form method="GET" class="lib-filters">
            <input type="hidden" name="tab" value="books">
            <div class="lib-search">
                <span class="mi mi-search"></span>
                <input type="text" name="q" value="<?php echo lib_e($q); ?>" placeholder="Search title, author, code...">
            </div>
            <select name="category" onchange="this.form.submit()">
                <option value="">All categories</option>
                <?php foreach ($categories as $cat): ?>
                <option value="<?php echo lib_e($cat); ?>" <?php echo $category === $cat ? 'selected' : ''; ?>><?php echo lib_e($cat); ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
    <div class="table-container">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Code</th><th>Title</th><th>Author</th><th>Category</th><th>Condition</th><th>Copies</th><th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($books)): ?>
                <tr><td colspan="7">No books<?php echo ($q !== '' || $category !== '') ? ' match your filter' : ' yet'; ?>.<?php echo $can_manage ? ' Use “Add Book” to start the catalogue.' : ''; ?></td></tr>
                <?php endif; ?>
                <?php foreach ($books as $b):
                    $avail = (int)$b['total_copies'] - (int)$b['copies_out']; ?>
                <tr>
                    <td><?php echo lib_e($b['book_code'] ?: '-'); ?><?php if (!empty($b['barcode'])): ?><br><span class="card-sub"><?php echo lib_e($b['barcode']); ?></span><?php endif; ?></td>
                    <td><strong><?php echo lib_e($b['title']); ?></strong><?php if (!empty($b['is_consumable'])): ?> <span class="badge">Consumable</span><?php endif; ?><?php if (!empty($b['shelf'])): ?><br><span class="card-sub">Shelf <?php echo lib_e($b['shelf']); ?></span><?php endif; ?></td>
                    <td><?php echo lib_e($b['author'] ?: '-'); ?></td>
                    <td><?php echo lib_e($b['category'] ?: '-'); ?></td>
                    <td><span class="badge"><?php echo lib_e($b['book_condition']); ?></span></td>
                    <td><?php echo $avail; ?> / <?php echo (int)$b['total_copies']; ?> available</td>
                    <td>
                        <?php if ($can_manage): ?>
                        <button type="button" class="action-btn" title="Edit"
                                onclick='editBook(<?php echo json_encode([
                                    "id" => (int)$b["id"], "book_code" => $b["book_code"], "barcode" => $b["barcode"],
                                    "title" => $b["title"],
                                    "author" => $b["author"], "category" => $b["category"], "isbn" => $b["isbn"],
                                    "publisher" => $b["publisher"], "edition" => $b["edition"],
                                    "total_copies" => (int)$b["total_copies"], "shelf" => $b["shelf"],
                                    "book_condition" => $b["book_condition"], "notes" => $b["notes"],
                                    "is_consumable" => (int)$b["is_consumable"],
                                    "replacement_cost" => (float)$b["replacement_cost"],
                                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>
                            <span class="mi mi-edit"></span>
                        </button>
                        <button type="button" class="action-btn" title="Delete"
                                data-name="<?php echo lib_e($b['title']); ?>"
                                onclick="confirmBookDelete(<?php echo (int)$b['id']; ?>, this)">
                            <span class="mi mi-delete"></span>
                        </button>
                        <?php else: ?>
                        <span class="card-sub">View only</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php /* ================= CIRCULATION ================= */ ?>
<?php if ($active_tab === 'loans'):
    $out_count = 0; $overdue_count = 0;
    foreach ($loans as $l) {
        if ($l['status'] === 'borrowed') { $out_count++; if (library_days_late((string)$l['due_date']) > 0) { $overdue_count++; } }
    }
?>
<?php if ($can_circulate): ?>
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Scan to return</h3>
        <span class="card-sub"><?php echo $out_count; ?> out &middot; <?php echo $overdue_count; ?> overdue</span>
    </div>
    <div class="modal-body">
        <form method="POST" class="lib-scanbar">
            <input type="hidden" name="action" value="return_by_scan">
            <input type="hidden" name="tab" value="loans">
            <div class="form-group">
                <label>Book barcode</label>
                <div class="lib-search" style="width:100%;">
                    <span class="mi mi-search"></span>
                    <input type="text" name="barcode" placeholder="Scan or type the book barcode and press Enter" autocomplete="off" autofocus>
                </div>
            </div>
            <button type="submit" class="mbtn primary" style="height:36px;"><span class="mi mi-swap_horiz"></span> Return</button>
        </form>
        <p class="card-sub" style="margin:8px 0 0;">Scanning finds the book on loan and records the return. If the book is late, use the <strong>Return</strong> button on the loan row so the fine can be paid or waived first.</p>
    </div>
</div>
<?php endif; ?>
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Loans <span class="card-sub">(<?php echo count($loans); ?>)</span></h3>
        <form method="GET" class="lib-filters">
            <input type="hidden" name="tab" value="loans">
            <div class="lib-search">
                <span class="mi mi-search"></span>
                <input type="text" name="q" value="<?php echo lib_e($q); ?>" placeholder="Search borrower or book...">
            </div>
            <select name="status" onchange="this.form.submit()">
                <option value="">All loans</option>
                <option value="out" <?php echo $status === 'out' ? 'selected' : ''; ?>>Out now</option>
                <option value="overdue" <?php echo $status === 'overdue' ? 'selected' : ''; ?>>Overdue</option>
                <option value="returned" <?php echo $status === 'returned' ? 'selected' : ''; ?>>Returned</option>
                <option value="lost" <?php echo $status === 'lost' ? 'selected' : ''; ?>>Lost</option>
            </select>
            <select name="year" onchange="this.form.submit()" title="Filter &amp; group by issue year">
                <option value="">All years</option>
                <?php foreach ($loan_years as $ly): ?>
                <option value="<?php echo (int)$ly; ?>" <?php echo $year === (string)$ly ? 'selected' : ''; ?>><?php echo (int)$ly; ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
    <?php if ($can_circulate && !empty($loans)): ?>
    <div class="loans-toolbar" id="loansToolbar"
         data-status="<?php echo lib_e($status); ?>"
         data-q="<?php echo lib_e($q); ?>"
         data-year="<?php echo lib_e($year); ?>">
        <label class="lib-check" for="loansSelectAll"><input type="checkbox" id="loansSelectAll"> <span>Select all</span></label>
        <span class="card-sub" id="loansSelCount">0 selected</span>
        <div class="loans-toolbar-actions">
            <button type="button" class="mbtn" id="loansDeleteSelBtn" disabled onclick="libDeleteLoans('selected')"><span class="mi mi-delete"></span> Delete selected</button>
            <button type="button" class="mbtn" id="loansClearAllBtn" onclick="libDeleteLoans('view')"><span class="mi mi-clear"></span> Clear all (this view)</button>
        </div>
    </div>
    <?php endif; ?>
        <div class="table-container">
        <table class="data-table">
            <thead>
                <tr><th class="check-col"></th><th>Book</th><th>Borrower</th><th>Issued</th><th>Due / Replace</th><th>Status</th><th>Fine</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php if (empty($loans)): ?>
                <tr><td colspan="8">No loans<?php echo ($q !== '' || $status !== '' || $year !== '') ? ' match your filter' : ' yet'; ?>.<?php echo $can_circulate ? ' Use “Issue Book” to lend one.' : ''; ?></td></tr>
                <?php endif; ?>
                <?php $loan_year_seen = null; ?>
                <?php foreach ($loans as $l):
                    $is_out = $l['status'] === 'borrowed';
                    $consumable = !empty($l['book_consumable']);
                    $late = ($is_out && !$consumable) ? library_days_late((string)$l['due_date']) : 0;
                    $accruing = $consumable ? 0.0
                        : ($is_out ? library_fine_for((string)$l['due_date'], $fine_rate) : (float)$l['fine_amount']);
                    $row_year = $l['issued_date'] ? date('Y', strtotime($l['issued_date'])) : '—';
                    if ($row_year !== $loan_year_seen):
                        $loan_year_seen = $row_year;
                ?>
                <tr class="year-row"><td colspan="8"><span class="year-tag">Year <?php echo lib_e($row_year); ?></span></td></tr>
                <?php endif; ?>
                <tr>
                    <td class="check-col"><?php if ($can_circulate): ?><input type="checkbox" class="loan-check" name="loan_ids[]" value="<?php echo (int)$l['id']; ?>"><?php endif; ?></td>
                    <td><strong><?php echo lib_e($l['book_title'] ?: '(deleted book)'); ?></strong><?php if ($consumable): ?> <span class="badge">Consumable</span><?php endif; ?><?php if (!empty($l['book_code'])): ?><br><span class="card-sub"><?php echo lib_e($l['book_code']); ?></span><?php endif; ?></td>
                    <td><?php echo lib_e($l['borrower_name']); ?><br><span class="card-sub"><?php echo lib_e($l['borrower_type']); ?><?php echo $l['borrower_ref'] ? ' · ' . lib_e($l['borrower_ref']) : ''; ?></span></td>
                    <td><?php echo $l['issued_date'] ? lib_e(date('d M Y', strtotime($l['issued_date']))) : '-'; ?></td>
                    <td>
                        <?php if ($consumable): ?>
                            <?php if ($l['status'] === 'consumed' && $l['returned_date']): ?>
                                <?php echo lib_e(date('d M Y', strtotime($l['returned_date']))); ?><br><span class="card-sub">Replaced</span>
                            <?php else: ?>
                                <span class="card-sub">&mdash;</span>
                            <?php endif; ?>
                        <?php else: ?>
                            <?php echo $l['due_date'] ? lib_e(date('d M Y', strtotime($l['due_date']))) : '-'; ?>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($is_out): ?>
                            <?php if ($late > 0): ?>
                            <span class="badge lib-badge-late"><?php echo $late; ?>d overdue</span>
                            <?php else: ?>
                            <span class="badge lib-badge-wait"><?php echo $consumable ? 'Issued' : 'Out'; ?></span>
                            <?php endif; ?>
                        <?php elseif ($l['status'] === 'consumed'): ?>
                            <span class="badge lib-badge-ok">Replaced <?php echo $l['returned_date'] ? lib_e(date('d M', strtotime($l['returned_date']))) : ''; ?></span>
                        <?php elseif ($l['status'] === 'lost'): ?>
                            <span class="badge lib-badge-late">Lost <?php echo $l['lost_date'] ? lib_e(date('d M', strtotime($l['lost_date']))) : ''; ?></span>
                        <?php else: ?>
                            <span class="badge lib-badge-ok">Returned <?php echo $l['returned_date'] ? lib_e(date('d M', strtotime($l['returned_date']))) : ''; ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($accruing > 0): ?>
                            <?php echo lib_e(formatCurrency($accruing)); ?>
                            <br><span class="card-sub"><?php echo lib_e(ucfirst((string)$l['fine_status'])); ?></span>
                        <?php else: ?>
                            <span class="card-sub">&mdash;</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($consumable && $is_out && $can_circulate): ?>
                        <form method="POST" style="display:inline" onsubmit="return confirm('Replace this worn-out item for <?php echo lib_e($l['borrower_name']); ?> with a fresh one, free of charge?');">
                            <input type="hidden" name="action" value="consume_loan">
                            <input type="hidden" name="tab" value="loans">
                            <input type="hidden" name="id" value="<?php echo (int)$l['id']; ?>">
                            <input type="hidden" name="replace" value="1">
                            <button type="submit" class="action-btn" title="Replace with a new copy and record the replace date"><span class="mi mi-sync"></span> Replace</button>
                        </form>
                        <?php elseif ($is_out && $can_circulate): ?>
                        <button type="button" class="action-btn" title="Record return"
                                data-book="<?php echo lib_e($l['book_title']); ?>"
                                data-due="<?php echo lib_e($l['due_date'] ? date('Y-m-d', strtotime($l['due_date'])) : ''); ?>"
                                data-consumable="<?php echo $consumable ? '1' : '0'; ?>"
                                onclick="openReturnModal(<?php echo (int)$l['id']; ?>, this)">
                            <span class="mi mi-swap_horiz"></span> Return
                        </button>
                        <button type="button" class="action-btn" title="Extend due date"
                                data-book="<?php echo lib_e($l['book_title']); ?>"
                                data-current="<?php echo lib_e($l['due_date'] ? date('Y-m-d', strtotime($l['due_date'])) : $today); ?>"
                                data-default="<?php echo lib_e(date('Y-m-d', strtotime((string)$l['due_date'] . ' +' . $loan_days . ' day'))); ?>"
                                onclick="openExtendModal(<?php echo (int)$l['id']; ?>, this)">
                            <span class="mi mi-update"></span>
                        </button>
                        <button type="button" class="action-btn" title="Report this book lost"
                                data-book="<?php echo lib_e($l['book_title']); ?>"
                                data-borrower="<?php echo lib_e($l['borrower_name']); ?>"
                                data-type="<?php echo lib_e($l['borrower_type']); ?>"
                                data-cost="<?php echo lib_e(number_format((float)($l['book_replacement_cost'] ?? 0), 2, '.', '')); ?>"
                                onclick="openLostModal(<?php echo (int)$l['id']; ?>, this)">
                            <span class="mi mi-warning"></span> Lost
                        </button>
                        <?php elseif (!empty($l['lost_date'])): ?>
                        <span class="card-sub">Lost <?php echo lib_e(date('d M Y', strtotime($l['lost_date']))); ?><?php echo ($l['lost_resolution'] ?? '') === 'replace' ? ' · replacement' : ' · charge'; ?></span>
                        <?php elseif ($consumable && $l['status'] === 'consumed'): ?>
                        <span class="card-sub">Replaced <?php echo $l['returned_date'] ? lib_e(date('d M Y', strtotime($l['returned_date']))) : ''; ?></span>
                        <?php else: ?>
                        <span class="card-sub"><?php echo $l['returned_date'] ? lib_e(date('d M Y', strtotime($l['returned_date']))) : ''; ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
</div>
<?php endif; ?>

<?php /* ================= FINES ================= */ ?>
<?php if ($active_tab === 'fines'):
    $outstanding_total = 0.0;
    foreach ($fines as $f) {
        if ($f['fine_status'] !== 'paid' && $f['fine_status'] !== 'waived') {
            $outstanding_total += library_overdue_fine($f, $fine_rate);
        }
    }
?>
<div class="lib-stats" style="margin-bottom:12px;">
    <div class="lib-stat"><div class="n"><?php echo count($fines); ?></div><div class="l">Fines raised</div></div>
    <div class="lib-stat"><div class="n"><?php echo lib_e(formatCurrency($outstanding_total)); ?></div><div class="l">Outstanding</div></div>
</div>
<div class="card" id="finesCard">
    <div class="card-header">
        <h3 class="card-title">Fines &amp; lost-book charges</h3>
        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <span class="card-sub">Fines are confirmed and settled in Finance &rarr; Fines</span>
            <button type="button" class="action-btn" onclick="printFinesList()" title="Print the fines list"><span class="mi mi-print"></span> Print list</button>
        </div>
    </div>
    <div class="table-container">
        <table class="data-table">
            <thead>
                <tr><th>Book</th><th>Borrower</th><th>Due</th><th>Returned</th><th>Fine</th><th>Status</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php if (empty($fines)): ?>
                <tr><td colspan="7">No fines. Late returns and lost books will appear here.</td></tr>
                <?php endif; ?>
                <?php foreach ($fines as $f):
                    $amount = library_overdue_fine($f, $fine_rate);
                    $is_lost = $f['status'] === 'lost';
                    $settled = in_array($f['fine_status'], ['paid', 'waived'], true) && in_array($f['status'], ['returned', 'lost', 'consumed'], true);
                ?>
                <tr>
                    <td><strong><?php echo lib_e($f['book_title'] ?: '(deleted book)'); ?></strong><?php if ($is_lost): ?> <span class="badge lib-badge-late">Lost</span><?php endif; ?></td>
                    <td><?php echo lib_e($f['borrower_name']); ?><br><span class="card-sub"><?php echo lib_e($f['borrower_type']); ?></span></td>
                    <td><?php echo lib_e(date('d M Y', strtotime($f['due_date']))); ?></td>
                    <td><?php
                        if ($is_lost) {
                            echo $f['lost_date'] ? lib_e(date('d M Y', strtotime($f['lost_date']))) : '<span class="card-sub">lost</span>';
                        } elseif ($f['returned_date']) {
                            echo lib_e(date('d M Y', strtotime($f['returned_date'])));
                        } else {
                            echo '<span class="card-sub">still out</span>';
                        }
                    ?></td>
                    <td><strong><?php echo lib_e(formatCurrency($amount)); ?></strong></td>
                    <td><span class="badge <?php echo $settled ? 'lib-badge-ok' : 'lib-badge-late'; ?>"><?php echo lib_e(ucfirst((string)$f['fine_status'])); ?></span></td>
                    <td>
                        <div style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
                            <?php if ($can_fines && $f['fine_status'] === 'unpaid' && $amount > 0): ?>
                            <a href="finance?tab=fines&amp;fine_q=<?php echo urlencode((string)$f['borrower_name']); ?>"
                               class="action-btn" title="Settle in Finance — payment is confirmed there">
                                <span class="mi mi-payments"></span> Settle in Finance
                            </a>
                            <form method="POST" style="display:inline" onsubmit="return confirm('Waive this fine? It will not be charged.');">
                                <input type="hidden" name="action" value="waive_fine">
                                <input type="hidden" name="tab" value="fines">
                                <input type="hidden" name="id" value="<?php echo (int)$f['id']; ?>">
                                <button type="submit" class="action-btn" title="Waive fine"><span class="mi mi-block"></span> Waive</button>
                            </form>
                            <?php elseif ($f['fine_status'] === 'paid'): ?>
                            <span class="card-sub">Paid<?php echo $f['income_ref'] ? ' · ' . lib_e($f['income_ref']) : ''; ?></span>
                            <?php else: ?>
                            <span class="card-sub">Waived</span>
                            <?php endif; ?>
                            <a href="fines_receipt.php?kind=library&amp;id=<?php echo (int)$f['id']; ?>" target="_blank" rel="noopener"
                               class="action-btn" title="Print 80mm receipt"><span class="mi mi-print"></span> Print</a>
                            <?php if ($can_fines): ?>
                            <form method="POST" style="display:inline" onsubmit="return confirm('Delete this fine? Any income recorded for it will also be removed.');">
                                <input type="hidden" name="action" value="delete_fine_charge">
                                <input type="hidden" name="tab" value="fines">
                                <input type="hidden" name="id" value="<?php echo (int)$f['id']; ?>">
                                <button type="submit" class="action-btn" title="Delete fine"><span class="mi mi-delete"></span></button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php /* ================= SETTINGS ================= */ ?>
<?php if ($active_tab === 'settings' && $can_manage): ?>
<div class="card" style="max-width:520px;">
    <div class="card-header"><h3 class="card-title">Library settings</h3></div>
    <form method="POST">
        <input type="hidden" name="action" value="save_settings">
        <input type="hidden" name="tab" value="settings">
        <div class="modal-body">
            <div class="form-group">
                <label>Loan period (days)</label>
                <input type="number" name="loan_days" min="1" max="365" value="<?php echo (int)$loan_days; ?>" required>
            </div>
            <div class="form-group">
                <label>Fine per day late (KES)</label>
                <input type="number" name="fine_per_day" min="0" step="0.01" value="<?php echo lib_e(number_format($fine_rate, 2, '.', '')); ?>" required>
            </div>
            <label class="lib-check" style="margin:0 0 10px;">
                <input type="checkbox" name="free_exercise_books" value="1" <?php echo $free_exercise_books ? 'checked' : ''; ?>>
                The school provides free exercise books
            </label>
            <p class="card-sub" style="margin:0;">A book issued today is due in <?php echo (int)$loan_days; ?> days. Every day past the due date adds <?php echo lib_e(formatCurrency($fine_rate)); ?> to the fine. When free exercise books are enabled you can mark a book as one; it then never attracts a fine and a worn-out copy can be replaced free of charge.</p>
        </div>
        <div class="modal-footer">
            <button type="submit" class="mbtn primary">Save Settings</button>
        </div>
    </form>
</div>
<?php endif; ?>

<?php if ($can_manage && $active_tab === 'books'): ?>
<!-- Add / Edit book modal -->
<div id="bookModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title" id="bookModalTitle">Add Book</h3>
            <button type="button" class="close-btn" onclick="closeModal('bookModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST" id="bookForm">
            <input type="hidden" name="action" value="save_book">
            <input type="hidden" name="tab" value="books">
            <input type="hidden" name="id" id="bookId" value="">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label>Book code / no.</label>
                        <input type="text" name="book_code" id="bookCode" maxlength="60" placeholder="e.g. LIB-0001">
                    </div>
                    <div class="form-group">
                        <label>Barcode (scan or type)</label>
                        <input type="text" name="barcode" id="bookBarcode" maxlength="80" placeholder="Scan the book barcode">
                    </div>
                </div>
                <div class="form-group">
                    <label>Title *</label>
                    <input type="text" name="title" id="bookTitle" required maxlength="200" placeholder="Book title">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Author</label>
                        <input type="text" name="author" id="bookAuthor" maxlength="160">
                    </div>
                    <div class="form-group">
                        <label>Category</label>
                        <input type="text" name="category" id="bookCategory" list="categoryList" maxlength="80" placeholder="e.g. Textbook">
                        <datalist id="categoryList">
                            <?php
                            $cat_options = array_values(array_unique(array_merge(library_default_categories(), $categories)));
                            sort($cat_options);
                            foreach ($cat_options as $cat): ?><option value="<?php echo lib_e($cat); ?>"></option><?php endforeach; ?>
                        </datalist>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>ISBN</label>
                        <input type="text" name="isbn" id="bookIsbn" maxlength="40">
                    </div>
                    <div class="form-group">
                        <label>Publisher</label>
                        <input type="text" name="publisher" id="bookPublisher" maxlength="160">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Edition</label>
                        <input type="text" name="edition" id="bookEdition" maxlength="60">
                    </div>
                    <div class="form-group">
                        <label>Total copies</label>
                        <input type="number" name="total_copies" id="bookCopies" min="1" value="1" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Shelf / location</label>
                        <input type="text" name="shelf" id="bookShelf" maxlength="60">
                    </div>
                    <div class="form-group">
                        <label>Condition</label>
                        <select name="book_condition" id="bookCondition">
                            <?php foreach ($conditions as $c): ?><option value="<?php echo lib_e($c); ?>"><?php echo lib_e($c); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label>Replacement cost</label>
                    <input type="number" name="replacement_cost" id="bookReplacementCost" min="0" step="0.01" value="0">
                    <p class="card-sub" style="margin:5px 0 0;">Default amount charged if a student loses this book.</p>
                </div>
                <div class="form-group">
                    <label>Notes</label>
                    <textarea name="notes" id="bookNotes" placeholder="Any extra details"></textarea>
                </div>
                <label class="lib-check" style="margin-top:2px;">
                    <input type="checkbox" name="is_consumable" id="bookConsumable" value="1">
                    Consumable &mdash; issued once and not returned (exercise books, pens, chalk, stationery&hellip;); never fined
                </label>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('bookModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Save Book</button>
            </div>
        </form>
    </div>
</div>

<!-- Stationery / consumables quick-add modal -->
<div id="stationeryModal" class="modal">
    <div class="modal-content" style="max-width:620px;">
        <div class="modal-header">
            <h3 class="modal-title">Add Stationery &amp; Exercise Books</h3>
            <button type="button" class="close-btn" onclick="closeModal('stationeryModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="add_stationery">
            <input type="hidden" name="tab" value="books">
            <div class="modal-body">
                <p class="card-sub" style="margin-top:0;">Tick what the school is adding and set how many. These are consumables &mdash; issued once, tracked in the register, and never fined.</p>
                <div class="tb-list" style="max-height:300px; overflow:auto; border:1px solid var(--mono-border); border-radius:8px;">
                    <?php foreach (library_stationery_defaults() as $item): ?>
                    <div class="tb-row">
                        <label class="lib-check" style="flex:1; min-width:0; margin:0;">
                            <input type="checkbox" class="st-check" data-name="<?php echo lib_e($item); ?>">
                            <span class="tb-title"><?php echo lib_e($item); ?></span>
                        </label>
                        <input type="number" class="tb-qty st-qty" min="1" value="1" disabled>
                    </div>
                    <?php endforeach; ?>
                </div>
                <p class="card-sub" style="margin:10px 0 4px;">Something else? Add your own items below.</p>
                <?php for ($i = 0; $i < 3; $i++): ?>
                <div class="tb-row">
                    <input type="text" class="st-custom-name" placeholder="Item name (e.g. Chalk box)" style="flex:1; min-width:0;">
                    <input type="number" class="st-custom-qty" min="1" value="1" disabled>
                </div>
                <?php endfor; ?>
                <div id="stHidden"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('stationeryModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Add Items</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete book modal -->
<div id="deleteModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Delete Book</h3>
            <button type="button" class="close-btn" onclick="closeModal('deleteModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="delete_book">
            <input type="hidden" name="tab" value="books">
            <input type="hidden" name="id" id="deleteId" value="">
            <div class="modal-body"><p id="deleteText"></p></div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('deleteModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Delete</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($can_circulate && $active_tab === 'loans'): ?>
<!-- Issue book modal -->
<div id="issueModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Issue Book</h3>
            <button type="button" class="close-btn" onclick="closeModal('issueModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST" id="issueForm">
            <input type="hidden" name="action" value="issue_book">
            <input type="hidden" name="tab" value="loans">
            <input type="hidden" name="borrower_name" id="fName" value="">
            <input type="hidden" name="borrower_ref" id="fRef" value="">
            <input type="hidden" name="phone" id="fPhone" value="">
            <div class="modal-body">
                <div class="form-group">
                    <label>Scan book barcode</label>
                    <div class="lib-search" style="width:100%;">
                        <span class="mi mi-search"></span>
                        <input type="text" id="issueScan" placeholder="Scan a barcode to pick the book" autocomplete="off">
                    </div>
                    <p class="card-sub" id="issueScanMsg" style="margin:5px 0 0;"></p>
                </div>
                <div class="form-group">
                    <label>Add items *</label>
                    <div class="issue-add">
                        <select id="issueBookId">
                            <option value="">Select a book</option>
                            <?php foreach ($issuable_books as $ib): $avail = (int)$ib['total_copies'] - (int)$ib['copies_out']; ?>
                            <option value="<?php echo (int)$ib['id']; ?>" data-consumable="<?php echo !empty($ib['is_consumable']) ? 1 : 0; ?>" data-barcode="<?php echo lib_e($ib['barcode'] ?? ''); ?>" data-title="<?php echo lib_e($ib['title']); ?>"><?php echo lib_e($ib['title']); ?> (<?php echo $avail; ?> available)</option>
                            <?php endforeach; ?>
                        </select>
                        <input type="number" id="issueQty" min="1" value="1" title="Number of copies">
                        <button type="button" class="mbtn" id="issueAddBtn"><span class="mi mi-add"></span> Add</button>
                    </div>
                    <div id="issueCart" class="issue-cart"></div>
                    <div id="issueCartHidden"></div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Borrower type</label>
                        <select name="borrower_type" id="issueBorrowerType">
                            <option value="Student">Student</option>
                            <option value="Teacher">Teacher</option>
                            <option value="Staff">Staff</option>
                            <option value="Other">Custom person (enter details)</option>
                        </select>
                    </div>
                    <div class="form-group" id="grpClass" style="display:none;">
                        <label>Filter by class</label>
                        <select id="issueClass">
                            <option value="0">All classes</option>
                        </select>
                    </div>
                </div>

                <div class="form-group" id="grpStudent" style="display:none;">
                    <label>Student *</label>
                    <select id="issueStudent"><option value="">Loading&hellip;</option></select>
                </div>

                <div class="form-group" id="grpTeacher" style="display:none;">
                    <label>Teacher *</label>
                    <select id="issueTeacher"><option value="">Loading&hellip;</option></select>
                </div>

                <div class="form-group" id="grpStaff" style="display:none;">
                    <label>Staff *</label>
                    <select id="issueStaff"><option value="">Loading&hellip;</option></select>
                </div>

                <div id="grpManual" style="display:none;">
                    <div class="form-group">
                        <label>Full name *</label>
                        <input type="text" id="manName" maxlength="160" placeholder="Full name">
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>ID / Admission no.</label>
                            <input type="text" id="manRef" maxlength="60" placeholder="e.g. ADM-1024">
                        </div>
                        <div class="form-group">
                            <label>Phone</label>
                            <input type="text" id="manPhone" maxlength="30" placeholder="For reminders">
                        </div>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Issued date</label>
                        <input type="date" name="issued_date" id="issueDate" value="<?php echo lib_e($today); ?>">
                    </div>
                    <div class="form-group" id="issueDueGroup">
                        <label>Due date</label>
                        <input type="date" name="due_date" id="issueDue" value="<?php echo lib_e($default_due); ?>">
                    </div>
                </div>
                <p class="card-sub" id="issueConsumableNote" style="display:none;margin:0;">Stationery / consumables in the list are issued once and are not returned &mdash; they ignore the due date. You can record a replace date later.</p>
                <label class="lib-check"><input type="checkbox" name="print_register" value="1"> Print this borrower&rsquo;s book register after issuing</label>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('issueModal')">Cancel</button>
                <button type="submit" class="mbtn primary" id="issueSubmitBtn">Issue Items</button>
            </div>
        </form>
    </div>
</div>

<!-- Return modal -->
<div id="returnModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Record Return</h3>
            <button type="button" class="close-btn" onclick="closeModal('returnModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST" id="returnForm">
            <input type="hidden" name="action" value="return_book">
            <input type="hidden" name="tab" value="loans">
            <input type="hidden" name="id" id="returnId" value="">
            <input type="hidden" name="settle" id="returnSettle" value="">
            <div class="modal-body">
                <p id="returnText"></p>
                <div class="form-group">
                    <label>Returned on</label>
                    <input type="date" name="returned_date" id="returnDate" value="<?php echo lib_e($today); ?>" onchange="refreshReturnFine()">
                </div>
                <p class="card-sub" style="margin:0 0 8px;">If returned late, a fine of <?php echo lib_e(formatCurrency($fine_rate)); ?> per day is raised automatically.</p>
                <div id="returnFineBox" style="display:none; background:#fff7ed; border:1px solid #fdba74; border-radius:8px; padding:10px 12px;">
                    <div style="font-weight:700; color:#b45309;"><span class="mi mi-warning"></span> Late fine due: <span id="returnFineAmt">—</span></div>
                    <div class="card-sub" style="margin:4px 0 0;">This fine must be paid or waived before the return can be confirmed.</div>
                </div>
            </div>
            <div class="modal-footer" style="gap:8px; flex-wrap:wrap;">
                <button type="button" class="mbtn ghost" onclick="closeModal('returnModal')">Cancel</button>
                <button type="button" class="mbtn" id="returnWaiveBtn" style="display:none; background:#eceff1; color:#37474f;" onclick="submitReturn('waive')"><span class="mi mi-block"></span> Waive &amp; Return</button>
                <button type="button" class="mbtn primary" id="returnPayBtn" style="display:none; background:#2e7d32;" onclick="submitReturn('pay')"><span class="mi mi-payments"></span> Pay Fine &amp; Return</button>
                <button type="button" class="mbtn primary" id="returnConfirmBtn" onclick="submitReturn('')">Confirm Return</button>
            </div>
        </form>
    </div>
</div>

<!-- Lost book modal -->
<div id="lostModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Report Book Lost</h3>
            <button type="button" class="close-btn" onclick="closeModal('lostModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="mark_lost">
            <input type="hidden" name="tab" value="loans">
            <input type="hidden" name="id" id="lostId" value="">
            <div class="modal-body">
                <p id="lostText"></p>
                <div class="form-group">
                    <label>Date reported lost</label>
                    <input type="date" name="lost_date" value="<?php echo lib_e($today); ?>">
                </div>
                <div class="form-group">
                    <label>How it will be settled</label>
                    <label class="lib-check"><input type="radio" name="resolution" id="lostMoney" value="money" checked> <span>Charge money (settled later in Finance)</span></label>
                    <label class="lib-check" style="margin-top:6px;"><input type="radio" name="resolution" id="lostReplace" value="replace"> <span>Ask for a replacement / alternative copy</span></label>
                </div>
                <div class="form-group" id="lostChargeGroup">
                    <label>Amount to charge</label>
                    <input type="number" name="charge" id="lostCharge" min="0" step="0.01" value="0">
                    <p class="card-sub" style="margin:5px 0 0;">Prefilled from the book&rsquo;s replacement cost &mdash; edit if needed.</p>
                </div>
                <label class="lib-check"><input type="checkbox" name="notify" id="lostNotify" value="1" checked> <span id="lostNotifyLabel">Send an SMS to the parent</span></label>
                <p class="card-sub" style="margin:6px 0 0;" id="lostNotifyHint"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('lostModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Mark Lost</button>
            </div>
        </form>
    </div>
</div>

<!-- Bulk issue modal: many books to many students in one class -->
<div id="bulkModal" class="modal">
    <div class="modal-content" style="max-width:720px;">
        <div class="modal-header">
            <h3 class="modal-title">Bulk Issue</h3>
            <button type="button" class="close-btn" onclick="closeModal('bulkModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST" id="bulkForm">
            <input type="hidden" name="action" value="bulk_issue">
            <input type="hidden" name="tab" value="loans">
            <input type="hidden" name="class_id" id="bulkClassId" value="0">
            <div class="modal-body">
                <p class="card-sub" style="margin:0 0 10px;">Pick the class, the books and the students. Every ticked student receives every ticked book &mdash; the class teacher can collect the books and hand them out.</p>

                <div class="form-row">
                    <div class="form-group">
                        <label>Class</label>
                        <select id="bulkClass"><option value="0">Select a class</option></select>
                    </div>
                    <div class="form-group">
                        <label>Filter books</label>
                        <div class="lib-search" style="width:100%;">
                            <span class="mi mi-search"></span>
                            <input type="text" id="bulkBookFilter" placeholder="Type to filter the book list" autocomplete="off">
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label>Books to issue *</label>
                    <div class="bulk-box" id="bulkBooks">
                        <?php if (empty($issuable_books)): ?>
                        <p class="card-sub" style="padding:10px;">No books with available copies.</p>
                        <?php endif; ?>
                        <?php foreach ($issuable_books as $ib): $avail = (int)$ib['total_copies'] - (int)$ib['copies_out']; ?>
                        <label class="lib-check-row" data-title="<?php echo lib_e(strtolower($ib['title'] . ' ' . ($ib['book_code'] ?? '') . ' ' . ($ib['barcode'] ?? ''))); ?>">
                            <input type="checkbox" name="book_ids[]" value="<?php echo (int)$ib['id']; ?>">
                            <span><?php echo lib_e($ib['title']); ?> <span class="card-sub">(<?php echo $avail; ?> available<?php echo !empty($ib['book_code']) ? ' · ' . lib_e($ib['book_code']) : ''; ?>)</span></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label>Students (pick a class first) *</label>
                    <div class="bulk-box" id="bulkStudents">
                        <p class="card-sub" style="padding:10px;">Select a class to list its students.</p>
                    </div>
                    <label class="lib-check" style="margin-top:6px;"><input type="checkbox" id="bulkAllStudents"> Select all students in the class</label>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Issued date</label>
                        <input type="date" name="issued_date" id="bulkIssueDate" value="<?php echo lib_e($today); ?>">
                    </div>
                    <div class="form-group">
                        <label>Due date</label>
                        <input type="date" name="due_date" id="bulkDueDate" value="<?php echo lib_e($default_due); ?>">
                    </div>
                </div>
                <label class="lib-check"><input type="checkbox" name="print_register" value="1" checked> Print the class book register after issuing</label>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('bulkModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Issue to Selected Students</button>
            </div>
        </form>
    </div>
</div>

<!-- Extend due date modal -->
<div id="extendModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Extend Due Date</h3>
            <button type="button" class="close-btn" onclick="closeModal('extendModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="renew_loan">
            <input type="hidden" name="tab" value="loans">
            <input type="hidden" name="id" id="extendId" value="">
            <div class="modal-body">
                <p id="extendText"></p>
                <div class="form-group">
                    <label>New due date</label>
                    <input type="date" name="due_date" id="extendDue" value="<?php echo lib_e($default_due); ?>" required>
                </div>
                <p class="card-sub" style="margin:0;">The default adds <?php echo (int)$loan_days; ?> days to the current due date &mdash; or pick any date.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('extendModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Extend Loan</button>
            </div>
        </form>
    </div>
</div>

<!-- Teacher bulk borrow modal: one teacher collects many copies for a class -->
<div id="teacherModal" class="modal">
    <div class="modal-content" style="max-width:720px;">
        <div class="modal-header">
            <h3 class="modal-title">Teacher Bulk Borrow</h3>
            <button type="button" class="close-btn" onclick="closeModal('teacherModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST" id="teacherForm">
            <input type="hidden" name="action" value="teacher_bulk_issue">
            <input type="hidden" name="tab" value="loans">
            <input type="hidden" name="teacher_name" id="tbName" value="">
            <input type="hidden" name="teacher_ref" id="tbRef" value="">
            <input type="hidden" name="teacher_phone" id="tbPhone" value="">
            <input type="hidden" name="class_id" id="tbClassId" value="0">
            <div class="modal-body">
                <p class="card-sub" style="margin:0 0 10px;">A teacher collects copies on behalf of a class. Choose the teacher, the class, and how many copies of each book the librarian is handing over.</p>
                <div class="form-row">
                    <div class="form-group">
                        <label>Teacher *</label>
                        <select id="tbTeacher"><option value="">Loading&hellip;</option></select>
                    </div>
                    <div class="form-group">
                        <label>For class (optional)</label>
                        <select id="tbClass"><option value="0">No specific class</option></select>
                    </div>
                </div>
                <div class="form-group">
                    <label>Books &amp; copies *</label>
                    <div class="bulk-box" id="tbBooks">
                        <?php if (empty($issuable_books)): ?>
                        <p class="card-sub" style="padding:10px;">No books with available copies.</p>
                        <?php endif; ?>
                        <?php foreach ($issuable_books as $ib): $avail = (int)$ib['total_copies'] - (int)$ib['copies_out']; ?>
                        <div class="tb-row">
                            <input type="checkbox" name="book_ids[]" value="<?php echo (int)$ib['id']; ?>">
                            <span class="tb-title"><?php echo lib_e($ib['title']); ?> <span class="card-sub">(<?php echo $avail; ?> available)</span></span>
                            <input type="number" class="tb-qty" name="qty[<?php echo (int)$ib['id']; ?>]" min="1" max="<?php echo max(1, $avail); ?>" value="1">
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Issued date</label>
                        <input type="date" name="issued_date" id="tbIssueDate" value="<?php echo lib_e($today); ?>">
                    </div>
                    <div class="form-group">
                        <label>Due date</label>
                        <input type="date" name="due_date" id="tbDueDate" value="<?php echo lib_e($default_due); ?>">
                    </div>
                </div>
                <label class="lib-check"><input type="checkbox" name="print_register" value="1" checked> Print the teacher&rsquo;s book register after issuing</label>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('teacherModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Issue to Teacher</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
function openModal(id) { document.getElementById(id).classList.add('show'); }
function closeModal(id) { document.getElementById(id).classList.remove('show'); }

<?php if ($active_tab === 'fines'): ?>
function printFinesList() {
    var table = document.querySelector('#finesCard table.data-table');
    if (!table) { return; }
    var clone = table.cloneNode(true);
    // Drop the trailing "Actions" column from the printed copy.
    clone.querySelectorAll('tr').forEach(function (tr) {
        if (tr.children.length) { tr.removeChild(tr.children[tr.children.length - 1]); }
    });
    var school = <?php echo json_encode((string)sys_setting_get('school_name', 'School')); ?>;
    var w = window.open('', '_blank', 'width=900,height=700');
    if (!w) { return; }
    w.document.write('<html><head><title>Library Fines</title><style>'
        + 'body{font-family:Arial,Helvetica,sans-serif;padding:20px;color:#111;}'
        + 'h2{margin:0 0 4px;font-size:18px;}'
        + '.sub{color:#666;font-size:12px;margin-bottom:14px;}'
        + 'table{width:100%;border-collapse:collapse;font-size:12px;}'
        + 'th,td{border:1px solid #bbb;padding:6px 8px;text-align:left;}'
        + 'th{background:#f2f2f2;}'
        + '</style></head><body>'
        + '<h2>' + school + ' &mdash; Library Fines</h2>'
        + '<div class="sub">Printed ' + new Date().toLocaleString() + '</div>'
        + clone.outerHTML
        + '</body></html>');
    w.document.close();
    w.focus();
    setTimeout(function () { w.print(); }, 250);
}
<?php endif; ?>

<?php if ($can_manage && $active_tab === 'books'): ?>
function openBookModal() {
    document.getElementById('bookForm').reset();
    document.getElementById('bookId').value = '';
    document.getElementById('bookModalTitle').textContent = 'Add Book';
    document.getElementById('bookCopies').value = 1;
    document.getElementById('bookCondition').value = 'Good';
    document.getElementById('bookReplacementCost').value = '0';
    openModal('bookModal');
}
function editBook(b) {
    document.getElementById('bookModalTitle').textContent = 'Edit Book';
    document.getElementById('bookId').value = b.id;
    document.getElementById('bookCode').value = b.book_code || '';
    document.getElementById('bookBarcode').value = b.barcode || '';
    document.getElementById('bookTitle').value = b.title || '';
    document.getElementById('bookAuthor').value = b.author || '';
    document.getElementById('bookCategory').value = b.category || '';
    document.getElementById('bookIsbn').value = b.isbn || '';
    document.getElementById('bookPublisher').value = b.publisher || '';
    document.getElementById('bookEdition').value = b.edition || '';
    document.getElementById('bookCopies').value = b.total_copies || 1;
    document.getElementById('bookShelf').value = b.shelf || '';
    document.getElementById('bookCondition').value = b.book_condition || 'Good';
    document.getElementById('bookReplacementCost').value = b.replacement_cost || '0';
    document.getElementById('bookNotes').value = b.notes || '';
    var cons = document.getElementById('bookConsumable');
    if (cons) { cons.checked = !!b.is_consumable; }
    openModal('bookModal');
}
function confirmBookDelete(id, btn) {
    var name = btn ? btn.getAttribute('data-name') : 'this book';
    document.getElementById('deleteId').value = id;
    document.getElementById('deleteText').textContent = 'Remove "' + name + '" from the catalogue? This cannot be undone.';
    openModal('deleteModal');
}
function openStationeryModal() {
    var m = document.getElementById('stationeryModal');
    m.querySelectorAll('input[type=checkbox]').forEach(function (cb) { cb.checked = false; });
    m.querySelectorAll('.st-qty, .st-custom-qty').forEach(function (q) { q.value = 1; q.disabled = true; });
    m.querySelectorAll('.st-custom-name').forEach(function (t) { t.value = ''; });
    openModal('stationeryModal');
}
(function () {
    var modal = document.getElementById('stationeryModal');
    if (!modal) { return; }

    modal.querySelectorAll('.st-check').forEach(function (cb) {
        cb.addEventListener('change', function () {
            var qty = cb.closest('.tb-row').querySelector('.st-qty');
            if (qty) { qty.disabled = !cb.checked; }
        });
    });
    modal.querySelectorAll('.st-custom-name').forEach(function (nameInput) {
        nameInput.addEventListener('input', function () {
            var qty = nameInput.closest('.tb-row').querySelector('.st-custom-qty');
            if (qty) { qty.disabled = nameInput.value.trim() === ''; }
        });
    });

    var form = modal.querySelector('form');
    if (form) {
        form.addEventListener('submit', function (e) {
            var host = document.getElementById('stHidden');
            host.innerHTML = '';
            var count = 0;
            function add(name, qty) {
                var n = document.createElement('input');
                n.type = 'hidden'; n.name = 'item_name[]'; n.value = name;
                var q = document.createElement('input');
                q.type = 'hidden'; q.name = 'item_qty[]'; q.value = qty;
                host.appendChild(n);
                host.appendChild(q);
                count++;
            }
            modal.querySelectorAll('.st-check').forEach(function (cb) {
                if (cb.checked) {
                    var qty = cb.closest('.tb-row').querySelector('.st-qty');
                    add(cb.getAttribute('data-name'), Math.max(1, parseInt(qty.value, 10) || 1));
                }
            });
            modal.querySelectorAll('.st-custom-name').forEach(function (nameInput) {
                var name = nameInput.value.trim();
                if (name !== '') {
                    var qty = nameInput.closest('.tb-row').querySelector('.st-custom-qty');
                    add(name, Math.max(1, parseInt(qty.value, 10) || 1));
                }
            });
            if (count === 0) {
                e.preventDefault();
                alert('Tick at least one item or type a custom item.');
            }
        });
    }
})();
<?php endif; ?>

<?php if ($can_circulate && $active_tab === 'loans'): ?>
var returnCtx = { due: '', consumable: false, rate: <?php echo (float)$fine_rate; ?> };
function openReturnModal(id, btn) {
    var book = btn ? btn.getAttribute('data-book') : 'this book';
    returnCtx.due = btn ? (btn.getAttribute('data-due') || '') : '';
    returnCtx.consumable = !!(btn && btn.getAttribute('data-consumable') === '1');
    document.getElementById('returnId').value = id;
    document.getElementById('returnSettle').value = '';
    document.getElementById('returnText').textContent = 'Record the return of "' + book + '"?';
    refreshReturnFine();
    openModal('returnModal');
}
function refreshReturnFine() {
    var dateEl = document.getElementById('returnDate');
    var returned = dateEl ? dateEl.value : '';
    var fine = 0;
    if (returnCtx.due && returned && !returnCtx.consumable) {
        var d1 = new Date(returnCtx.due + 'T00:00:00');
        var d2 = new Date(returned + 'T00:00:00');
        var days = Math.floor((d2.getTime() - d1.getTime()) / 86400000);
        if (days > 0) { fine = Math.round(days * returnCtx.rate * 100) / 100; }
    }
    var box = document.getElementById('returnFineBox');
    var amt = document.getElementById('returnFineAmt');
    var payBtn = document.getElementById('returnPayBtn');
    var waiveBtn = document.getElementById('returnWaiveBtn');
    var confirmBtn = document.getElementById('returnConfirmBtn');
    if (fine > 0) {
        if (box) { box.style.display = 'block'; }
        if (amt) { amt.textContent = 'KSH ' + fine.toFixed(2); }
        if (payBtn) { payBtn.style.display = ''; }
        if (waiveBtn) { waiveBtn.style.display = ''; }
        if (confirmBtn) { confirmBtn.disabled = true; confirmBtn.style.opacity = '0.45'; confirmBtn.style.cursor = 'not-allowed'; }
    } else {
        if (box) { box.style.display = 'none'; }
        if (payBtn) { payBtn.style.display = 'none'; }
        if (waiveBtn) { waiveBtn.style.display = 'none'; }
        if (confirmBtn) { confirmBtn.disabled = false; confirmBtn.style.opacity = ''; confirmBtn.style.cursor = ''; }
    }
}
function submitReturn(mode) {
    var confirmBtn = document.getElementById('returnConfirmBtn');
    if (mode === '' && confirmBtn && confirmBtn.disabled) { return; }
    document.getElementById('returnSettle').value = mode;
    document.getElementById('returnForm').submit();
}
function openExtendModal(id, btn) {
    var book = btn ? btn.getAttribute('data-book') : 'this book';
    var def  = btn ? btn.getAttribute('data-default') : '';
    document.getElementById('extendId').value = id;
    if (def) { document.getElementById('extendDue').value = def; }
    document.getElementById('extendText').textContent = 'Choose a new due date for "' + book + '".';
    openModal('extendModal');
}
function openLostModal(id, btn) {
    var book = btn ? btn.getAttribute('data-book') : 'this book';
    var borrower = btn ? btn.getAttribute('data-borrower') : '';
    var type = btn ? btn.getAttribute('data-type') : '';
    var cost = btn ? btn.getAttribute('data-cost') : '0';
    document.getElementById('lostId').value = id;
    document.getElementById('lostText').textContent = 'Report "' + book + '"' +
        (borrower ? ' (borrowed by ' + borrower + ')' : '') +
        ' as lost? The copy is removed from the catalogue.';
    var chargeEl = document.getElementById('lostCharge');
    if (chargeEl) { chargeEl.value = (cost && parseFloat(cost) > 0) ? cost : '0'; }
    var isStudent = (type === 'Student');
    document.getElementById('lostNotifyLabel').textContent = isStudent
        ? 'Send an SMS to the parent / guardian'
        : 'Send an SMS to the borrower';
    document.getElementById('lostNotifyHint').textContent = isStudent
        ? 'The message says the book is lost and asks for the charge or a replacement copy.'
        : 'The borrower also gets an in-app notification about the lost book.';
    openModal('lostModal');
}
// Show the amount box only when the settlement is a money charge.
(function () {
    var money = document.getElementById('lostMoney');
    var replace = document.getElementById('lostReplace');
    var grp = document.getElementById('lostChargeGroup');
    if (!money || !grp) { return; }
    function sync() { grp.style.display = money.checked ? '' : 'none'; }
    money.addEventListener('change', sync);
    if (replace) { replace.addEventListener('change', sync); }
    sync();
})();
// Default the due date to the issue date + loan period.
(function () {
    var issue = document.getElementById('issueDate');
    var due = document.getElementById('issueDue');
    if (!issue || !due) { return; }
    issue.addEventListener('change', function () {
        if (!issue.value) { return; }
        var d = new Date(issue.value + 'T00:00:00');
        d.setDate(d.getDate() + <?php echo (int)$loan_days; ?>);
        due.value = d.toISOString().slice(0, 10);
    });
})();

// Borrower picker: choose a student (optionally filtered by class), a teacher
// or a staff member — or enter a custom person manually.
(function () {
    var typeSel = document.getElementById('issueBorrowerType');
    if (!typeSel) { return; }

    var grpClass   = document.getElementById('grpClass');
    var grpStudent = document.getElementById('grpStudent');
    var grpTeacher = document.getElementById('grpTeacher');
    var grpStaff   = document.getElementById('grpStaff');
    var grpManual  = document.getElementById('grpManual');
    var classSel   = document.getElementById('issueClass');
    var studentSel = document.getElementById('issueStudent');
    var teacherSel = document.getElementById('issueTeacher');
    var staffSel   = document.getElementById('issueStaff');
    var fName  = document.getElementById('fName');
    var fRef   = document.getElementById('fRef');
    var fPhone = document.getElementById('fPhone');
    var manName  = document.getElementById('manName');
    var manRef   = document.getElementById('manRef');
    var manPhone = document.getElementById('manPhone');
    var endpoint = 'ajax/library_borrowers.php';
    var classesLoaded = false, teachersLoaded = false, staffLoaded = false;

    function show(el, on) { el.style.display = on ? '' : 'none'; }
    function clearTarget() { fName.value = ''; fRef.value = ''; fPhone.value = ''; }

    function useOption(sel) {
        var opt = sel.options[sel.selectedIndex];
        if (!opt || !opt.value) { clearTarget(); return; }
        fName.value  = opt.getAttribute('data-name') || '';
        fRef.value   = opt.getAttribute('data-ref') || '';
        fPhone.value = opt.getAttribute('data-phone') || '';
    }

    function syncManual() {
        fName.value  = manName.value.trim();
        fRef.value   = manRef.value.trim();
        fPhone.value = manPhone.value.trim();
    }

    function fill(sel, items, label, placeholder) {
        sel.innerHTML = '<option value="">' + placeholder + '</option>';
        (items || []).forEach(function (it) {
            var o = document.createElement('option');
            o.value = it.id;
            o.setAttribute('data-name', it.name || '');
            o.setAttribute('data-ref', it.ref || '');
            o.setAttribute('data-phone', it.phone || '');
            o.textContent = label(it);
            sel.appendChild(o);
        });
    }

    function get(url, done) {
        fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (data) { done(data ? data.items : []); })
            .catch(function () { done([]); });
    }

    function loadClasses() {
        if (classesLoaded) { return; }
        classesLoaded = true;
        get(endpoint + '?type=classes', function (items) {
            (items || []).forEach(function (c) {
                var o = document.createElement('option');
                o.value = c.id;
                o.textContent = c.name;
                classSel.appendChild(o);
            });
        });
    }

    function loadStudents() {
        studentSel.innerHTML = '<option value="">Loading&hellip;</option>';
        get(endpoint + '?type=students&class_id=' + (classSel.value || 0), function (items) {
            fill(studentSel, items, function (i) {
                return i.name + (i.class ? ' \u2014 ' + i.class : '') + (i.ref ? ' (' + i.ref + ')' : '');
            }, 'Select student');
        });
    }

    function loadTeachers() {
        if (teachersLoaded) { return; }
        teachersLoaded = true;
        get(endpoint + '?type=teachers', function (items) {
            fill(teacherSel, items, function (i) { return i.name + (i.ref ? ' (' + i.ref + ')' : ''); }, 'Select teacher');
        });
    }

    function loadStaff() {
        if (staffLoaded) { return; }
        staffLoaded = true;
        get(endpoint + '?type=staff', function (items) {
            fill(staffSel, items, function (i) { return i.name + (i.ref ? ' (' + i.ref + ')' : ''); }, 'Select staff');
        });
    }

    function applyType() {
        var t = typeSel.value;
        show(grpClass, t === 'Student');
        show(grpStudent, t === 'Student');
        show(grpTeacher, t === 'Teacher');
        show(grpStaff, t === 'Staff');
        show(grpManual, t === 'Other');
        clearTarget();
        if (t === 'Student') { loadClasses(); loadStudents(); }
        else if (t === 'Teacher') { loadTeachers(); }
        else if (t === 'Staff') { loadStaff(); }
        else { syncManual(); }
    }

    typeSel.addEventListener('change', applyType);
    classSel.addEventListener('change', loadStudents);
    studentSel.addEventListener('change', function () { useOption(studentSel); });
    teacherSel.addEventListener('change', function () { useOption(teacherSel); });
    staffSel.addEventListener('change', function () { useOption(staffSel); });
    [manName, manRef, manPhone].forEach(function (el) {
        el.addEventListener('input', function () { if (typeSel.value === 'Other') { syncManual(); } });
    });

    var form = document.getElementById('issueForm');
    form.addEventListener('submit', function (e) {
        var t = typeSel.value;
        if (t === 'Student') {
            if (!studentSel.value) { e.preventDefault(); alert('Select a student.'); return; }
            useOption(studentSel);
        } else if (t === 'Teacher') {
            if (!teacherSel.value) { e.preventDefault(); alert('Select a teacher.'); return; }
            useOption(teacherSel);
        } else if (t === 'Staff') {
            if (!staffSel.value) { e.preventDefault(); alert('Select a staff member.'); return; }
            useOption(staffSel);
        } else {
            syncManual();
            if (!fName.value) { e.preventDefault(); alert('Enter the person\u2019s name.'); return; }
        }
        var cartHidden = document.getElementById('issueCartHidden');
        if (cartHidden && cartHidden.children.length === 0) {
            e.preventDefault();
            alert('Add at least one item to the list before issuing.');
        }
    });

    // Reset to the default (Student) each time the modal is opened.
    window.openIssueModal = function () {
        form.reset();
        var scanMsg = document.getElementById('issueScanMsg');
        if (scanMsg) { scanMsg.textContent = ''; }
        var sc = document.getElementById('issueScan');
        if (sc) { sc.value = ''; }
        typeSel.value = 'Student';
        applyType();
        if (window.issueResetCart) { window.issueResetCart(); }
        openModal('issueModal');
    };
})();

// Issue form: build a cart of items — a mix of books, exercise books, pens, etc.
(function () {
    var sel     = document.getElementById('issueBookId');
    var qtyIn   = document.getElementById('issueQty');
    var addBtn  = document.getElementById('issueAddBtn');
    var cartBox = document.getElementById('issueCart');
    var hidden  = document.getElementById('issueCartHidden');
    var note    = document.getElementById('issueConsumableNote');
    var scan    = document.getElementById('issueScan');
    var msg     = document.getElementById('issueScanMsg');
    if (!sel || !cartBox || !hidden) { return; }

    var cart = []; // { id, title, qty, barcode, consumable }

    function setMsg(t) { if (msg) { msg.textContent = t || ''; } }

    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function optionFor(id) {
        for (var i = 0; i < sel.options.length; i++) {
            if (sel.options[i].value === String(id)) { return sel.options[i]; }
        }
        return null;
    }

    function render() {
        var anyConsumable = false;
        if (!cart.length) {
            cartBox.innerHTML = '<p class="card-sub" style="margin:6px 0 0;">No items yet \u2014 pick a book, set the number of copies and press Add. You can mix books, exercise books, pens and other stationery.</p>';
        } else {
            var html = '';
            cart.forEach(function (it, idx) {
                if (it.consumable) { anyConsumable = true; }
                html += '<div class="issue-cart-row">'
                      + '<span class="issue-cart-title">'
                      + '<span class="issue-cart-name">' + esc(it.title) + '</span>'
                      + (it.consumable ? '<span class="badge">Consumable</span>' : '')
                      + '</span>'
                      + '<input type="number" min="1" class="issue-cart-qty" data-idx="' + idx + '" value="' + it.qty + '" title="Copies">'
                      + '<button type="button" class="issue-cart-del" data-idx="' + idx + '" title="Remove"><span class="mi mi-close"></span></button>'
                      + '</div>';
            });
            cartBox.innerHTML = html;
        }
        if (note) { note.style.display = anyConsumable ? 'block' : 'none'; }

        // Rebuild the hidden inputs the server reads.
        hidden.innerHTML = '';
        cart.forEach(function (it) {
            [['cart_book', it.id], ['cart_qty', it.qty], ['cart_barcode', it.barcode || '']].forEach(function (pair) {
                var el = document.createElement('input');
                el.type = 'hidden';
                el.name = pair[0];
                el.value = pair[1];
                hidden.appendChild(el);
            });
        });
    }

    function add(id, qty, barcode) {
        id = String(id || '');
        if (!id) { setMsg('Pick a book to add.'); return; }
        var opt = optionFor(id);
        if (!opt) { return; }
        qty = Math.max(1, parseInt(qty, 10) || 1);
        var title = opt.getAttribute('data-title') || opt.textContent.replace(/\s*\(\d+ available\)\s*$/, '');
        var consumable = opt.getAttribute('data-consumable') === '1';
        var found = null;
        for (var i = 0; i < cart.length; i++) { if (String(cart[i].id) === id) { found = cart[i]; break; } }
        if (found) {
            found.qty += qty;
        } else {
            cart.push({ id: id, title: title, qty: qty, barcode: barcode || '', consumable: consumable });
        }
        render();
    }

    if (addBtn) {
        addBtn.addEventListener('click', function () {
            var opt = sel.options[sel.selectedIndex];
            add(sel.value, qtyIn ? qtyIn.value : 1, opt ? opt.getAttribute('data-barcode') : '');
            if (qtyIn) { qtyIn.value = 1; }
            sel.value = '';
        });
    }

    cartBox.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('.issue-cart-del') : null;
        if (!btn) { return; }
        cart.splice(parseInt(btn.getAttribute('data-idx'), 10), 1);
        render();
    });
    cartBox.addEventListener('change', function (e) {
        var inp = e.target;
        if (inp && inp.classList && inp.classList.contains('issue-cart-qty')) {
            var idx = parseInt(inp.getAttribute('data-idx'), 10);
            cart[idx].qty = Math.max(1, parseInt(inp.value, 10) || 1);
            render();
        }
    });

    // Scanning a barcode adds the matching book straight into the cart.
    function lookup() {
        var code = scan.value.trim();
        if (!code) { return; }
        setMsg('Looking up ' + code + '\u2026');
        fetch('ajax/library_borrowers.php?type=book&barcode=' + encodeURIComponent(code),
              { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                var items = (data && data.items) ? data.items : [];
                if (!items.length) { setMsg('No book matches barcode ' + code + '.'); return; }
                var b = items[0];
                if (!optionFor(b.id)) {
                    var o = document.createElement('option');
                    o.value = b.id;
                    o.setAttribute('data-barcode', b.barcode || '');
                    o.setAttribute('data-consumable', b.consumable ? 1 : 0);
                    o.setAttribute('data-title', b.title);
                    o.textContent = b.title + ' (' + b.available + ' available)';
                    sel.appendChild(o);
                }
                add(b.id, qtyIn ? qtyIn.value : 1, b.barcode || code);
                if (qtyIn) { qtyIn.value = 1; }
                setMsg(b.title + ' added' + (b.available > 0
                    ? ' \u2014 ' + b.available + ' available.' : ' \u2014 no copies available.'));
                scan.value = '';
            })
            .catch(function () { setMsg('Could not look up that barcode.'); });
    }

    if (scan) {
        scan.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); lookup(); } });
    }

    window.issueResetCart = function () {
        cart = [];
        if (qtyIn) { qtyIn.value = 1; }
        render();
    };

    render();
})();

// Bulk issue: pick a class, its students and the books they all receive.
(function () {
    var classSel   = document.getElementById('bulkClass');
    if (!classSel) { return; }
    var studentsBox = document.getElementById('bulkStudents');
    var allChk      = document.getElementById('bulkAllStudents');
    var bookFilter  = document.getElementById('bulkBookFilter');
    var booksBox    = document.getElementById('bulkBooks');
    var classHidden = document.getElementById('bulkClassId');
    var endpoint    = 'ajax/library_borrowers.php';
    var loadedClasses = false;

    function get(url, done) {
        fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { done(d ? d.items : []); })
            .catch(function () { done([]); });
    }

    function loadStudents() {
        var cid = classSel.value || '0';
        classHidden.value = cid;
        allChk.checked = false;
        if (cid === '0') {
            studentsBox.innerHTML = '<p class="card-sub" style="padding:10px;">Select a class to list its students.</p>';
            return;
        }
        studentsBox.innerHTML = '<p class="card-sub" style="padding:10px;">Loading\u2026</p>';
        get(endpoint + '?type=students&class_id=' + encodeURIComponent(cid), function (items) {
            if (!items.length) {
                studentsBox.innerHTML = '<p class="card-sub" style="padding:10px;">No active students in this class.</p>';
                return;
            }
            studentsBox.innerHTML = '';
            items.forEach(function (it) {
                var label = document.createElement('label');
                label.className = 'lib-check-row';
                var cb = document.createElement('input');
                cb.type = 'checkbox';
                cb.name = 'student_ids[]';
                cb.value = it.id;
                var span = document.createElement('span');
                span.textContent = it.name + (it.ref ? ' (' + it.ref + ')' : '');
                label.appendChild(cb);
                label.appendChild(span);
                studentsBox.appendChild(label);
            });
        });
    }

    classSel.addEventListener('change', loadStudents);
    allChk.addEventListener('change', function () {
        var boxes = studentsBox.querySelectorAll('input[type=checkbox]');
        for (var i = 0; i < boxes.length; i++) { boxes[i].checked = allChk.checked; }
    });

    if (bookFilter) {
        bookFilter.addEventListener('input', function () {
            var q = bookFilter.value.trim().toLowerCase();
            var rows = booksBox.querySelectorAll('.lib-check-row');
            for (var i = 0; i < rows.length; i++) {
                var t = rows[i].getAttribute('data-title') || '';
                rows[i].style.display = (!q || t.indexOf(q) !== -1) ? '' : 'none';
            }
        });
    }

    var bIssue = document.getElementById('bulkIssueDate');
    var bDue   = document.getElementById('bulkDueDate');
    if (bIssue && bDue) {
        bIssue.addEventListener('change', function () {
            if (!bIssue.value) { return; }
            var d = new Date(bIssue.value + 'T00:00:00');
            d.setDate(d.getDate() + <?php echo (int)$loan_days; ?>);
            bDue.value = d.toISOString().slice(0, 10);
        });
    }

    var form = document.getElementById('bulkForm');
    form.addEventListener('submit', function (e) {
        var books = booksBox.querySelectorAll('input[name="book_ids[]"]:checked');
        var students = studentsBox.querySelectorAll('input[name="student_ids[]"]:checked');
        if (!books.length) { e.preventDefault(); alert('Select at least one book.'); return; }
        if (!students.length) { e.preventDefault(); alert('Select at least one student.'); return; }
    });

    window.openBulkModal = function () {
        form.reset();
        allChk.checked = false;
        classHidden.value = '0';
        studentsBox.innerHTML = '<p class="card-sub" style="padding:10px;">Select a class to list its students.</p>';
        if (bookFilter) {
            bookFilter.value = '';
            var rows = booksBox.querySelectorAll('.lib-check-row');
            for (var i = 0; i < rows.length; i++) { rows[i].style.display = ''; }
        }
        if (!loadedClasses) {
            loadedClasses = true;
            get(endpoint + '?type=classes', function (items) {
                items.forEach(function (c) {
                    var o = document.createElement('option');
                    o.value = c.id;
                    o.textContent = c.name;
                    classSel.appendChild(o);
                });
            });
        }
        openModal('bulkModal');
    };
})();

// Teacher bulk borrow: one teacher collects copies of the chosen books for a class.
(function () {
    var teacherSel = document.getElementById('tbTeacher');
    if (!teacherSel) { return; }
    var classSel    = document.getElementById('tbClass');
    var classHidden = document.getElementById('tbClassId');
    var booksBox    = document.getElementById('tbBooks');
    var tName  = document.getElementById('tbName');
    var tRef   = document.getElementById('tbRef');
    var tPhone = document.getElementById('tbPhone');
    var endpoint = 'ajax/library_borrowers.php';
    var classesLoaded = false, teachersLoaded = false;

    function get(url, done) {
        fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { done(d ? d.items : []); })
            .catch(function () { done([]); });
    }

    function loadTeachers() {
        if (teachersLoaded) { return; }
        teachersLoaded = true;
        get(endpoint + '?type=teachers', function (items) {
            teacherSel.innerHTML = '<option value="">Select a teacher</option>';
            items.forEach(function (it) {
                var o = document.createElement('option');
                o.value = it.id;
                o.setAttribute('data-name', it.name || '');
                o.setAttribute('data-ref', it.ref || '');
                o.setAttribute('data-phone', it.phone || '');
                o.textContent = it.name + (it.ref ? ' (' + it.ref + ')' : '');
                teacherSel.appendChild(o);
            });
        });
    }

    function useTeacher() {
        var opt = teacherSel.options[teacherSel.selectedIndex];
        if (!opt || !opt.value) { tName.value = ''; tRef.value = ''; tPhone.value = ''; return; }
        tName.value  = opt.getAttribute('data-name') || '';
        tRef.value   = opt.getAttribute('data-ref') || '';
        tPhone.value = opt.getAttribute('data-phone') || '';
    }
    teacherSel.addEventListener('change', useTeacher);

    classSel.addEventListener('change', function () { classHidden.value = classSel.value || '0'; });

    var tbIssue = document.getElementById('tbIssueDate');
    var tbDue   = document.getElementById('tbDueDate');
    if (tbIssue && tbDue) {
        tbIssue.addEventListener('change', function () {
            if (!tbIssue.value) { return; }
            var d = new Date(tbIssue.value + 'T00:00:00');
            d.setDate(d.getDate() + <?php echo (int)$loan_days; ?>);
            tbDue.value = d.toISOString().slice(0, 10);
        });
    }

    var form = document.getElementById('teacherForm');
    form.addEventListener('submit', function (e) {
        useTeacher();
        if (!tName.value) { e.preventDefault(); alert('Select the teacher who is collecting the books.'); return; }
        var picked = booksBox.querySelectorAll('input[name="book_ids[]"]:checked');
        if (!picked.length) { e.preventDefault(); alert('Tick at least one book to hand over.'); return; }
    });

    window.openTeacherModal = function () {
        form.reset();
        tName.value = ''; tRef.value = ''; tPhone.value = '';
        classHidden.value = '0';
        loadTeachers();
        if (!classesLoaded) {
            classesLoaded = true;
            get(endpoint + '?type=classes', function (items) {
                items.forEach(function (c) {
                    var o = document.createElement('option');
                    o.value = c.id;
                    o.textContent = c.name;
                    classSel.appendChild(o);
                });
            });
        }
        openModal('teacherModal');
    };
})();
<?php endif; ?>

document.addEventListener('click', function (event) {
    if (event.target.classList && event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
    }
});

<?php if ($can_circulate && $active_tab === 'loans' && !empty($loans)): ?>
(function () {
    var all    = document.getElementById('loansSelectAll');
    var boxes  = Array.prototype.slice.call(document.querySelectorAll('.loan-check'));
    var count  = document.getElementById('loansSelCount');
    var delSel = document.getElementById('loansDeleteSelBtn');

    function refresh() {
        var n = boxes.filter(function (b) { return b.checked; }).length;
        if (count)  { count.textContent = n + ' selected'; }
        if (delSel) { delSel.disabled = n === 0; }
        if (all)    { all.checked = n > 0 && n === boxes.length; all.indeterminate = n > 0 && n < boxes.length; }
    }

    if (all) {
        all.addEventListener('change', function () {
            boxes.forEach(function (b) { b.checked = all.checked; });
            refresh();
        });
    }
    boxes.forEach(function (b) { b.addEventListener('change', refresh); });
    refresh();
})();

// Bulk-delete loan records without wrapping the table in a <form> (the rows
// already contain their own inline forms, e.g. "Replace").
function libDeleteLoans(mode) {
    var bar = document.getElementById('loansToolbar');
    if (!bar) { return; }
    var ids = Array.prototype.slice.call(document.querySelectorAll('.loan-check:checked'))
        .map(function (b) { return b.value; });

    if (mode === 'selected') {
        if (!ids.length) { return; }
        if (!confirm('Delete ' + ids.length + ' selected loan record(s)? This cannot be undone.')) { return; }
    } else {
        var total = document.querySelectorAll('.loan-check').length;
        if (!confirm('Delete ALL loans shown in this view (' + total + ')? This cannot be undone.')) { return; }
    }

    var form = document.createElement('form');
    form.method = 'POST';
    form.action = '';
    function add(name, value) {
        var i = document.createElement('input');
        i.type = 'hidden'; i.name = name; i.value = value;
        form.appendChild(i);
    }
    add('action', 'delete_loans');
    add('tab', 'loans');
    add('delete_mode', mode);
    if (mode === 'view') {
        add('filter_status', bar.getAttribute('data-status') || '');
        add('filter_q',      bar.getAttribute('data-q') || '');
        add('filter_year',   bar.getAttribute('data-year') || '');
    } else {
        ids.forEach(function (id) { add('loan_ids[]', id); });
    }
    document.body.appendChild(form);
    form.submit();
}
<?php endif; ?>
</script>

<?php include 'includes/footer.php'; ?>
