<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "=== Checking School Settings ===\n\n";
    
    $stmt = $db->query("SELECT config_key, config_value FROM academic_config ORDER BY config_key");
    $settings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($settings)) {
        echo "❌ No settings found in academic_config table!\n";
    } else {
        echo "✓ Found " . count($settings) . " settings:\n\n";
        foreach ($settings as $setting) {
            $value = $setting['config_value'];
            if (strlen($value) > 100) {
                $value = substr($value, 0, 100) . '... (truncated)';
            }
            echo "  {$setting['config_key']} = {$value}\n";
        }
    }
    
    echo "\n=== Checking for school_logo specifically ===\n";
    $stmt = $db->query("SELECT config_value FROM academic_config WHERE config_key = 'school_logo'");
    $logo = $stmt->fetchColumn();
    
    if ($logo) {
        echo "✓ School logo found: {$logo}\n";
        if (file_exists($logo)) {
            echo "✓ Logo file exists at: {$logo}\n";
        } else {
            echo "❌ Logo file NOT found at: {$logo}\n";
        }
    } else {
        echo "❌ No school_logo setting found\n";
    }
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
