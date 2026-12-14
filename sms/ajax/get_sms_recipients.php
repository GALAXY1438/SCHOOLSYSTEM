<?php
/**
 * Returns the recipients that match the current "Send to" selection on sms.php,
 * so the user can see exactly who will receive the message before sending.
 *
 * The queries mirror the ones used when actually sending in sms.php, so the
 * list always matches the true recipient set.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

function sms_recipients_json(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

if (!isLoggedIn()) {
    sms_recipients_json(['error' => 'Not authenticated'], 401);
}

if (!in_array($_SESSION['role'] ?? '', ['super_admin', 'custom'], true)) {
    sms_recipients_json(['error' => 'Not allowed'], 403);
}

$db = (new Database())->connect();
if (!$db) {
    sms_recipients_json(['error' => 'Database connection failed'], 500);
}

$type = isset($_GET['recipient_type']) ? (string)$_GET['recipient_type'] : 'all_parents';
$grade = isset($_GET['grade']) ? trim((string)$_GET['grade']) : '';
$stream = isset($_GET['stream']) ? trim((string)$_GET['stream']) : '';

$sql = '';
$params = [];
$label = 'Recipient';

switch ($type) {
    case 'all_parents':
        $label = 'Parent';
        $sql = "SELECT u.full_name AS name, p.phone AS phone
                FROM parents p
                JOIN users u ON p.user_id = u.id
                WHERE u.status = 'active' AND p.phone IS NOT NULL AND p.phone <> ''
                ORDER BY u.full_name";
        break;

    case 'all_teachers':
        $label = 'Teacher';
        $sql = "SELECT u.full_name AS name, t.phone AS phone
                FROM teachers t
                JOIN users u ON t.user_id = u.id
                WHERE u.status = 'active' AND t.phone IS NOT NULL AND t.phone <> ''
                ORDER BY u.full_name";
        break;

    case 'all_staff':
        $label = 'Staff';
        $sql = "SELECT name, phone FROM (
                    SELECT u.full_name AS name, u.phone AS phone
                    FROM users u
                    WHERE u.role IN ('teacher', 'admin', 'super_admin')
                      AND u.status = 'active' AND u.phone IS NOT NULL AND u.phone <> ''
                    UNION
                    SELECT u.full_name AS name, t.phone AS phone
                    FROM teachers t
                    JOIN users u ON t.user_id = u.id
                    WHERE u.status = 'active' AND t.phone IS NOT NULL AND t.phone <> ''
                ) staff
                ORDER BY name";
        break;

    case 'students_by_grade':
        if ($grade === '') {
            sms_recipients_json(['count' => 0, 'recipients' => [], 'label' => 'Parent']);
        }
        $label = 'Parent';
        $sql = "SELECT DISTINCT u.full_name AS name, p.phone AS phone
                FROM students s
                JOIN classes c ON s.class_id = c.id
                JOIN student_parents sp ON s.id = sp.student_id
                JOIN parents p ON sp.parent_id = p.id
                JOIN users u ON p.user_id = u.id
                WHERE s.status = 'active' AND u.status = 'active'
                  AND p.phone IS NOT NULL AND p.phone <> ''
                  AND c.grade_level = ?";
        $params[] = $grade;
        if ($stream !== '' && $stream !== 'all') {
            $sql .= " AND c.stream_name = ?";
            $params[] = $stream;
        }
        $sql .= " ORDER BY name";
        break;

    case 'students_by_stream':
        if ($stream === '') {
            sms_recipients_json(['count' => 0, 'recipients' => [], 'label' => 'Parent']);
        }
        $label = 'Parent';
        $sql = "SELECT DISTINCT u.full_name AS name, p.phone AS phone
                FROM students s
                JOIN classes c ON s.class_id = c.id
                JOIN student_parents sp ON s.id = sp.student_id
                JOIN parents p ON sp.parent_id = p.id
                JOIN users u ON p.user_id = u.id
                WHERE s.status = 'active' AND u.status = 'active'
                  AND p.phone IS NOT NULL AND p.phone <> ''
                  AND c.stream_name = ?
                ORDER BY name";
        $params[] = $stream;
        break;

    default:
        sms_recipients_json(['count' => 0, 'recipients' => [], 'label' => 'Recipient']);
}

try {
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    sms_recipients_json(['error' => 'Could not load recipients: ' . $e->getMessage()], 500);
}

$recipients = [];
foreach ($rows as $row) {
    $recipients[] = [
        'name'  => (string)($row['name'] ?? ''),
        'phone' => (string)($row['phone'] ?? ''),
        'label' => $label,
    ];
}

sms_recipients_json(['count' => count($recipients), 'recipients' => $recipients, 'label' => $label]);
