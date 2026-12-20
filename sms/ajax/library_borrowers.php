<?php
/**
 * Library borrower picker — feeds the "Issue Book" form.
 *
 * Returns the lists used to auto-detect a borrower:
 *   ?type=classes                    -> classes (for the student filter)
 *   ?type=students&class_id=<id>     -> active students (optionally one class)
 *   ?type=teachers                   -> active teachers
 *   ?type=staff                      -> active staff
 *   ?type=book&barcode=<code>        -> one catalogue book by scanned code
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/library_core.php';

header('Content-Type: application/json');

requireLogin();

$db = (new Database())->connect();
library_ensure($db);

$is_super = ($_SESSION['role'] ?? '') === 'super_admin';
if (!$is_super && !userHasPermission('library.view')) {
    http_response_code(403);
    echo json_encode(['error' => 'Access denied.']);
    exit;
}

$type = isset($_GET['type']) ? (string)$_GET['type'] : '';
$out = ['items' => []];

try {
    switch ($type) {
        case 'classes':
            $rows = $db->query("SELECT id, class_name FROM classes ORDER BY class_name")->fetchAll(PDO::FETCH_ASSOC);
            $out['items'] = array_map(static function ($r) {
                return ['id' => (int)$r['id'], 'name' => (string)$r['class_name']];
            }, $rows);
            break;

        case 'students':
            $class_id = (int)($_GET['class_id'] ?? 0);
            $sql = "SELECT s.id, s.admission_number,
                           CONCAT(s.first_name, ' ', s.last_name) AS name,
                           c.class_name
                    FROM students s
                    LEFT JOIN classes c ON s.class_id = c.id
                    WHERE s.status = 'active'";
            $params = [];
            if ($class_id > 0) {
                $sql .= " AND s.class_id = ?";
                $params[] = $class_id;
            }
            $sql .= " ORDER BY s.first_name, s.last_name LIMIT 2000";
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $out['items'] = array_map(static function ($r) {
                return [
                    'id'    => (int)$r['id'],
                    'name'  => (string)$r['name'],
                    'ref'   => (string)($r['admission_number'] ?? ''),
                    'class' => (string)($r['class_name'] ?? ''),
                ];
            }, $rows);
            break;

        case 'teachers':
            $rows = $db->query("SELECT t.id, t.teacher_id, u.full_name AS name, t.phone
                                FROM teachers t
                                JOIN users u ON t.user_id = u.id
                                WHERE u.status = 'active'
                                ORDER BY u.full_name")->fetchAll(PDO::FETCH_ASSOC);
            $out['items'] = array_map(static function ($r) {
                return [
                    'id'    => (int)$r['id'],
                    'name'  => (string)$r['name'],
                    'ref'   => (string)($r['teacher_id'] ?? ''),
                    'phone' => (string)($r['phone'] ?? ''),
                ];
            }, $rows);
            break;

        case 'staff':
            try {
                $rows = $db->query("SELECT s.id, s.staff_id, u.full_name AS name, u.phone
                                    FROM staff s
                                    JOIN users u ON s.user_id = u.id
                                    WHERE u.status = 'active'
                                    ORDER BY u.full_name")->fetchAll(PDO::FETCH_ASSOC);
                $out['items'] = array_map(static function ($r) {
                    return [
                        'id'    => (int)$r['id'],
                        'name'  => (string)$r['name'],
                        'ref'   => (string)($r['staff_id'] ?? ''),
                        'phone' => (string)($r['phone'] ?? ''),
                    ];
                }, $rows);
            } catch (Throwable $e) {
                // No staff table on this install — return an empty list.
                $out['items'] = [];
            }
            break;

        case 'book':
            $barcode = trim((string)($_GET['barcode'] ?? ''));
            $book = library_book_by_code($db, $barcode);
            if ($book) {
                $avail = (int)$book['total_copies'] - library_book_copies_out($db, (int)$book['id']);
                $out['items'] = [[
                    'id'         => (int)$book['id'],
                    'title'      => (string)$book['title'],
                    'book_code'  => (string)($book['book_code'] ?? ''),
                    'barcode'    => (string)($book['barcode'] ?? ''),
                    'available'  => $avail,
                    'consumable' => !empty($book['is_consumable']) ? 1 : 0,
                ]];
            }
            break;

        default:
            http_response_code(400);
            $out = ['error' => 'Unknown borrower type.'];
    }
} catch (Throwable $e) {
    http_response_code(500);
    $out = ['error' => 'Could not load borrowers: ' . $e->getMessage()];
}

echo json_encode($out);
