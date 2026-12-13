<?php
require_once __DIR__ . "/config/database.php";
$db = (new Database())->connect();

// Force reset sort_order based on current alphabetical order for ALL exams
$exams = $db->query("SELECT DISTINCT exam_id FROM exam_subjects_new")->fetchAll(PDO::FETCH_COLUMN);
$count = 0;
$gstmt = $db->prepare("SELECT es.id FROM exam_subjects_new es JOIN subjects s ON es.subject_id = s.id WHERE es.exam_id = ? ORDER BY s.subject_name");
$ustmt = $db->prepare("UPDATE exam_subjects_new SET sort_order = ? WHERE id = ?");
foreach ($exams as $eid) {
    $gstmt->execute([$eid]);
    foreach ($gstmt->fetchAll(PDO::FETCH_COLUMN) as $pos => $rid) {
        $ustmt->execute([$pos, $rid]);
        $count++;
    }
}
echo "Updated $count subject rows across " . count($exams) . " exams. sort_order is now set.";
?>
