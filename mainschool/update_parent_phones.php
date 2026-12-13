<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';

// Handle phone update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_phone') {
    try {
        $user_id = (int)$_POST['user_id'];
        $phone = sanitize($_POST['phone']);
        
        $stmt = $db->prepare("UPDATE users SET phone = ? WHERE id = ?");
        $stmt->execute([$phone, $user_id]);
        
        $message = "Phone number updated successfully!";
        $message_type = 'success';
    } catch (Exception $e) {
        $message = "Error: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Get all parents with their phone numbers
$stmt = $db->query("
    SELECT 
        p.id as parent_id,
        u.id as user_id,
        u.full_name,
        u.email,
        u.phone,
        GROUP_CONCAT(CONCAT(s.first_name, ' ', s.last_name) SEPARATOR ', ') as students
    FROM parents p
    JOIN users u ON p.user_id = u.id
    LEFT JOIN student_parents sp ON p.id = sp.parent_id
    LEFT JOIN students s ON sp.student_id = s.id
    GROUP BY p.id, u.id, u.full_name, u.email, u.phone
    ORDER BY u.full_name
");
$parents = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html>
<head>
    <title>Update Parent Phone Numbers</title>
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f5f5f5; padding: 20px; }
        .container { max-width: 1200px; margin: 0 auto; }
        .header { background: white; padding: 24px; border-radius: 12px; margin-bottom: 24px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .header h1 { font-size: 24px; color: #202124; margin-bottom: 8px; }
        .header p { color: #5f6368; font-size: 14px; }
        .alert { padding: 16px; border-radius: 8px; margin-bottom: 20px; }
        .alert.success { background: #e8f5e9; color: #2e7d32; border-left: 4px solid #2e7d32; }
        .alert.error { background: #ffebee; color: #c62828; border-left: 4px solid #c62828; }
        .card { background: white; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); overflow: hidden; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #f5f5f5; padding: 16px; text-align: left; font-weight: 500; color: #202124; border-bottom: 2px solid #e0e0e0; }
        td { padding: 16px; border-bottom: 1px solid #e0e0e0; }
        tr:hover { background: #f9f9f9; }
        input[type="text"] { padding: 8px 12px; border: 1px solid #dadce0; border-radius: 6px; width: 200px; font-size: 14px; }
        input[type="text"]:focus { outline: none; border-color: #1a73e8; }
        .btn { padding: 8px 16px; background: #1a73e8; color: white; border: none; border-radius: 6px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 6px; }
        .btn:hover { background: #1557b0; }
        .no-phone { color: #d32f2f; font-weight: 500; }
        .has-phone { color: #2e7d32; }
        .back-btn { display: inline-flex; align-items: center; gap: 8px; color: #1a73e8; text-decoration: none; margin-bottom: 20px; }
        .back-btn:hover { text-decoration: underline; }
    </style>
</head>
<body>
    <div class="container">
        <a href="finance.php?tab=sms" class="back-btn">
            <span class="material-icons">arrow_back</span>
            Back to Finance
        </a>
        
        <div class="header">
            <h1>Update Parent Phone Numbers</h1>
            <p>Add or update phone numbers for parents to enable SMS notifications</p>
        </div>
        
        <?php if ($message): ?>
        <div class="alert <?php echo $message_type; ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
        <?php endif; ?>
        
        <div class="card">
            <table>
                <thead>
                    <tr>
                        <th>Parent Name</th>
                        <th>Email</th>
                        <th>Students</th>
                        <th>Phone Number</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($parents as $parent): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($parent['full_name']); ?></td>
                        <td><?php echo htmlspecialchars($parent['email']); ?></td>
                        <td><?php echo htmlspecialchars($parent['students'] ?? 'No students'); ?></td>
                        <td>
                            <form method="POST" style="display: inline-flex; align-items: center; gap: 8px;">
                                <input type="hidden" name="action" value="update_phone">
                                <input type="hidden" name="user_id" value="<?php echo $parent['user_id']; ?>">
                                <input type="text" 
                                       name="phone" 
                                       value="<?php echo htmlspecialchars($parent['phone'] ?? ''); ?>"
                                       placeholder="0722123456"
                                       pattern="[0-9]{10,13}"
                                       title="Enter 10-13 digit phone number">
                                <button type="submit" class="btn">
                                    <span class="material-icons" style="font-size: 18px;">save</span>
                                    Save
                                </button>
                            </form>
                        </td>
                        <td>
                            <?php if (empty($parent['phone'])): ?>
                                <span class="no-phone">⚠ No Phone</span>
                            <?php else: ?>
                                <span class="has-phone">✓ Has Phone</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <div style="margin-top: 24px; padding: 16px; background: #e3f2fd; border-radius: 8px; border-left: 4px solid #1976d2;">
            <p style="margin: 0; color: #202124; font-size: 14px;">
                <strong>Note:</strong> Phone numbers should be in format: 0722123456 or 254722123456. The system will automatically format them for SMS sending.
            </p>
        </div>
    </div>
</body>
</html>
