<?php
require_once 'config/database.php';

$db = (new Database())->connect();

try {
    // Create expenses table
    $db->exec("
        CREATE TABLE IF NOT EXISTS school_expenses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            category VARCHAR(100) NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            expense_date DATE NOT NULL,
            academic_year VARCHAR(20) NOT NULL,
            term INT NOT NULL,
            description TEXT NOT NULL,
            reference VARCHAR(100),
            created_by INT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_term (academic_year, term),
            INDEX idx_category (category),
            INDEX idx_date (expense_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    
    echo "✓ school_expenses table created successfully<br>";
    
    // Create income table
    $db->exec("
        CREATE TABLE IF NOT EXISTS school_income (
            id INT AUTO_INCREMENT PRIMARY KEY,
            source VARCHAR(100) NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            income_date DATE NOT NULL,
            academic_year VARCHAR(20) NOT NULL,
            term INT NOT NULL,
            description TEXT NOT NULL,
            reference VARCHAR(100),
            created_by INT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_term (academic_year, term),
            INDEX idx_source (source),
            INDEX idx_date (income_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    
    echo "✓ school_income table created successfully<br>";
    
    echo "<br><strong>Setup completed successfully!</strong>";
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
