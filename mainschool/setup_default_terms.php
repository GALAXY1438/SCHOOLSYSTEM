<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>🔧 Setting Up Default Terms</h2>";

try {
    // Get or create current academic year
    $stmt = $db->query("SELECT id, year_name FROM academic_years WHERE is_current = 1 LIMIT 1");
    $current_year = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$current_year) {
        // Create current academic year if it doesn't exist
        $current_year_name = date('Y');
        $stmt = $db->prepare("INSERT INTO academic_years (year_name, start_date, end_date, is_current) VALUES (?, ?, ?, ?)");
        $stmt->execute([
            $current_year_name,
            $current_year_name . '-01-01',
            $current_year_name . '-12-31',
            1
        ]);
        $year_id = $db->lastInsertId();
        echo "✅ Created academic year: $current_year_name<br>";
    } else {
        $year_id = $current_year['id'];
        echo "✅ Found current academic year: {$current_year['year_name']}<br>";
    }
    
    // Check if terms exist for this academic year
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM terms WHERE academic_year_id = ?");
    $stmt->execute([$year_id]);
    $term_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    if ($term_count == 0) {
        // Insert default 3 terms
        $stmt = $db->prepare("INSERT INTO terms (academic_year_id, term_number, term_name, start_date, end_date, is_current) VALUES (?, ?, ?, ?, ?, ?)");
        
        $year_name = $current_year['year_name'] ?? date('Y');
        
        $terms = [
            [$year_id, 1, 'Term 1', $year_name . '-01-15', $year_name . '-04-15', 1],
            [$year_id, 2, 'Term 2', $year_name . '-05-01', $year_name . '-08-15', 0],
            [$year_id, 3, 'Term 3', $year_name . '-09-01', $year_name . '-12-15', 0]
        ];
        
        foreach ($terms as $term) {
            $stmt->execute($term);
        }
        
        echo "✅ Created 3 default terms (Term 1, Term 2, Term 3)<br>";
        echo "✅ Term 1 is set as current term<br>";
    } else {
        echo "✅ Terms already exist ($term_count terms found)<br>";
        
        // Show existing terms
        $stmt = $db->prepare("SELECT term_number, term_name, is_current FROM terms WHERE academic_year_id = ? ORDER BY term_number");
        $stmt->execute([$year_id]);
        $terms = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo "<br><strong>Existing Terms:</strong><br>";
        foreach ($terms as $term) {
            $current_badge = $term['is_current'] ? ' <span style="color: green;">(Current)</span>' : '';
            echo "- {$term['term_name']}{$current_badge}<br>";
        }
    }
    
    echo "<br><span style='color: green; font-size: 18px; font-weight: bold;'>🎉 Terms Setup Complete!</span><br>";
    echo "<br><a href='new_exams.php' style='padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px;'>Go to Exam Management</a>";
    
} catch (Exception $e) {
    echo "<span style='color: red;'>❌ Error: " . $e->getMessage() . "</span><br>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}
?>
