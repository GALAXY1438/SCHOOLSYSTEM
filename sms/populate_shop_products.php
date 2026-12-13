<?php
require_once 'config/database.php';

$db = (new Database())->connect();

// Clear existing products (only if no orders exist)
$db->exec("SET FOREIGN_KEY_CHECKS = 0");
$db->exec("TRUNCATE TABLE shop_products");
$db->exec("SET FOREIGN_KEY_CHECKS = 1");

// Pre-populated products
$products = [
    // Laptops
    ['HP Pavilion 15', 'Laptops', 'Intel Core i5, 8GB RAM, 256GB SSD, 15.6" Display', 55000, 'TechMart Kenya', '0712345678'],
    ['Dell Inspiron 14', 'Laptops', 'Intel Core i7, 16GB RAM, 512GB SSD, 14" Display', 75000, 'TechMart Kenya', '0712345678'],
    ['Lenovo ThinkPad E14', 'Laptops', 'Intel Core i5, 8GB RAM, 256GB SSD, Business Laptop', 62000, 'TechMart Kenya', '0712345678'],
    ['Acer Aspire 5', 'Laptops', 'AMD Ryzen 5, 8GB RAM, 512GB SSD, 15.6" Display', 48000, 'TechMart Kenya', '0712345678'],
    ['ASUS VivoBook 15', 'Laptops', 'Intel Core i3, 4GB RAM, 1TB HDD, Budget Laptop', 38000, 'TechMart Kenya', '0712345678'],
    
    // Desktops
    ['HP Desktop PC', 'Desktops', 'Intel Core i5, 8GB RAM, 1TB HDD, Monitor Included', 45000, 'TechMart Kenya', '0712345678'],
    ['Dell OptiPlex Desktop', 'Desktops', 'Intel Core i7, 16GB RAM, 512GB SSD, Business PC', 68000, 'TechMart Kenya', '0712345678'],
    ['Lenovo ThinkCentre', 'Desktops', 'Intel Core i5, 8GB RAM, 256GB SSD, Compact Design', 52000, 'TechMart Kenya', '0712345678'],
    
    // Printers
    ['HP LaserJet Pro M15w', 'Printers', 'Wireless Laser Printer, Black & White', 12500, 'Office Supplies Ltd', '0723456789'],
    ['Canon PIXMA G3420', 'Printers', 'Ink Tank Printer, Color Printing, Scanning, Copying', 28000, 'Office Supplies Ltd', '0723456789'],
    ['Epson EcoTank L3250', 'Printers', 'All-in-One Ink Tank Printer, WiFi Enabled', 32000, 'Office Supplies Ltd', '0723456789'],
    ['Brother DCP-T520W', 'Printers', 'Ink Tank Printer with WiFi, Print, Scan, Copy', 25000, 'Office Supplies Ltd', '0723456789'],
    ['HP DeskJet 2710', 'Printers', 'All-in-One Printer, Wireless, Budget Friendly', 8500, 'Office Supplies Ltd', '0723456789'],
    
    // Projectors
    ['Epson EB-X06 Projector', 'Projectors', '3600 Lumens, XGA Resolution, HDMI', 45000, 'AV Solutions Kenya', '0734567890'],
    ['BenQ MH535A Projector', 'Projectors', '3600 Lumens, Full HD, Classroom Projector', 52000, 'AV Solutions Kenya', '0734567890'],
    ['ViewSonic PA503W', 'Projectors', '3800 Lumens, WXGA, Portable Projector', 38000, 'AV Solutions Kenya', '0734567890'],
    
    // Monitors
    ['Dell 24" Monitor', 'Monitors', 'Full HD 1920x1080, IPS Panel, HDMI', 18000, 'TechMart Kenya', '0712345678'],
    ['HP 22" Monitor', 'Monitors', 'Full HD, LED Backlit, VGA & HDMI', 14500, 'TechMart Kenya', '0712345678'],
    ['LG 27" Monitor', 'Monitors', 'Full HD, IPS, Ultra Slim Design', 22000, 'TechMart Kenya', '0712345678'],
    
    // Keyboards & Mouse
    ['Logitech Wireless Keyboard', 'Keyboards', 'Wireless Keyboard with USB Receiver', 2500, 'Office Supplies Ltd', '0723456789'],
    ['HP Wired Keyboard', 'Keyboards', 'Standard USB Keyboard, Durable', 800, 'Office Supplies Ltd', '0723456789'],
    ['Logitech Wireless Mouse', 'Mouse', 'Wireless Mouse with USB Receiver', 1500, 'Office Supplies Ltd', '0723456789'],
    ['HP Wired Mouse', 'Mouse', 'USB Wired Mouse, Optical', 500, 'Office Supplies Ltd', '0723456789'],
    
    // Headphones & Speakers
    ['JBL Headphones', 'Headphones', 'Over-Ear Headphones, Noise Cancelling', 4500, 'Audio World', '0745678901'],
    ['Sony Earphones', 'Headphones', 'In-Ear Earphones, Deep Bass', 1200, 'Audio World', '0745678901'],
    ['Logitech Speakers', 'Speakers', '2.1 Speaker System, 40W RMS', 5500, 'Audio World', '0745678901'],
    
    // Storage Devices
    ['SanDisk 64GB Flash Drive', 'Storage', 'USB 3.0 Flash Drive, High Speed', 800, 'TechMart Kenya', '0712345678'],
    ['Seagate 1TB External HDD', 'Storage', 'Portable External Hard Drive, USB 3.0', 5500, 'TechMart Kenya', '0712345678'],
    ['Kingston 256GB SSD', 'Storage', 'Internal SSD, SATA III, High Performance', 4200, 'TechMart Kenya', '0712345678'],
    
    // Networking
    ['TP-Link WiFi Router', 'Networking', 'Wireless N Router, 300Mbps', 2800, 'TechMart Kenya', '0712345678'],
    ['D-Link 8-Port Switch', 'Networking', 'Gigabit Ethernet Switch', 3500, 'TechMart Kenya', '0712345678'],
    
    // White Boards
    ['Magnetic Whiteboard 4x3ft', 'White Boards', 'Magnetic Dry Erase Board with Aluminum Frame', 4500, 'School Supplies Co', '0756789012'],
    ['Magnetic Whiteboard 6x4ft', 'White Boards', 'Large Magnetic Whiteboard with Tray', 7500, 'School Supplies Co', '0756789012'],
    ['Portable Whiteboard 3x2ft', 'White Boards', 'Small Portable Whiteboard with Stand', 2800, 'School Supplies Co', '0756789012'],
    
    // Markers & Writing
    ['Whiteboard Markers (Pack of 12)', 'Markers', 'Assorted Colors, Dry Erase Markers', 600, 'Stationery Hub', '0767890123'],
    ['Permanent Markers (Pack of 10)', 'Markers', 'Black Permanent Markers', 400, 'Stationery Hub', '0767890123'],
    ['Ballpoint Pens (Pack of 50)', 'Pens', 'Blue Ballpoint Pens, Smooth Writing', 500, 'Stationery Hub', '0767890123'],
    ['Gel Pens (Pack of 12)', 'Pens', 'Assorted Colors, Gel Ink Pens', 800, 'Stationery Hub', '0767890123'],
    ['HB Pencils (Pack of 100)', 'Pencils', 'Standard HB Pencils for Students', 1000, 'Stationery Hub', '0767890123'],
    ['Colored Pencils (Pack of 24)', 'Pencils', '24 Assorted Colors, Art Pencils', 1200, 'Stationery Hub', '0767890123'],
    
    // Erasers & Rulers
    ['Erasers (Pack of 20)', 'Erasers', 'White Rubber Erasers', 200, 'Stationery Hub', '0767890123'],
    ['Rulers 30cm (Pack of 10)', 'Rulers', 'Plastic Rulers with Metric Scale', 300, 'Stationery Hub', '0767890123'],
    
    // Notebooks & Paper
    ['A4 Exercise Books (Pack of 10)', 'Notebooks', '96 Pages, Ruled Exercise Books', 500, 'Stationery Hub', '0767890123'],
    ['A5 Notebooks (Pack of 5)', 'Notebooks', '200 Pages, Spiral Bound Notebooks', 800, 'Stationery Hub', '0767890123'],
    ['A4 Printing Paper (Ream)', 'Paper', '500 Sheets, 80gsm White Paper', 600, 'Stationery Hub', '0767890123'],
    ['Chart Paper (Pack of 50)', 'Paper', 'Assorted Colors, Large Chart Paper', 1500, 'Stationery Hub', '0767890123'],
    
    // Folders & Files
    ['Plastic Folders (Pack of 10)', 'Folders', 'Assorted Colors, A4 Size', 400, 'Stationery Hub', '0767890123'],
    ['Box Files (Pack of 5)', 'Folders', 'Cardboard Box Files with Labels', 1200, 'Stationery Hub', '0767890123'],
    
    // Office Tools
    ['Stapler with Staples', 'Staplers', 'Heavy Duty Stapler, 1000 Staples Included', 800, 'Office Supplies Ltd', '0723456789'],
    ['Scissors (Pack of 5)', 'Scissors', 'Stainless Steel Scissors, 8 inch', 600, 'Office Supplies Ltd', '0723456789'],
    ['Glue Sticks (Pack of 12)', 'Glue', 'Non-Toxic Glue Sticks, 21g Each', 500, 'Stationery Hub', '0767890123'],
    ['Adhesive Tape (Pack of 6)', 'Glue', 'Clear Adhesive Tape with Dispenser', 400, 'Stationery Hub', '0767890123'],
    
    // Calculators
    ['Scientific Calculator', 'Calculators', 'Casio FX-82MS, 240 Functions', 1800, 'Stationery Hub', '0767890123'],
    ['Basic Calculator', 'Calculators', '12-Digit Display, Solar Powered', 500, 'Stationery Hub', '0767890123'],
    
    // Books
    ['English Grammar Textbook', 'Books', 'Secondary School English Grammar', 800, 'Bookstore Kenya', '0778901234'],
    ['Mathematics Textbook Form 1', 'Books', 'KLB Mathematics Form 1', 650, 'Bookstore Kenya', '0778901234'],
    ['Science Textbook Form 2', 'Books', 'Integrated Science Form 2', 700, 'Bookstore Kenya', '0778901234'],
    
    // Art Supplies
    ['Crayons (Pack of 24)', 'Art Supplies', '24 Assorted Colors, Wax Crayons', 400, 'Stationery Hub', '0767890123'],
    ['Watercolor Paint Set', 'Art Supplies', '12 Colors with Brushes', 1200, 'Stationery Hub', '0767890123'],
    ['Drawing Paper (Pack of 50)', 'Art Supplies', 'A4 Size, 120gsm Drawing Paper', 800, 'Stationery Hub', '0767890123'],
    
    // Science Equipment
    ['Laboratory Beakers Set', 'Science Equipment', 'Glass Beakers 50ml-500ml, Set of 5', 2500, 'Science Supplies Ltd', '0789012345'],
    ['Test Tubes (Pack of 20)', 'Science Equipment', 'Glass Test Tubes with Rack', 1800, 'Science Supplies Ltd', '0789012345'],
    ['Microscope', 'Science Equipment', 'Student Microscope, 40x-1000x Magnification', 15000, 'Science Supplies Ltd', '0789012345'],
    
    // Sports Equipment
    ['Football Size 5', 'Sports Equipment', 'Official Size Football, Durable', 1500, 'Sports World', '0790123456'],
    ['Basketball Size 7', 'Sports Equipment', 'Official Size Basketball', 2000, 'Sports World', '0790123456'],
    ['Volleyball', 'Sports Equipment', 'Official Size Volleyball', 1800, 'Sports World', '0790123456'],
    ['Skipping Ropes (Pack of 10)', 'Sports Equipment', 'Adjustable Skipping Ropes', 1200, 'Sports World', '0790123456'],
    
    // Furniture
    ['Student Desk', 'Furniture', 'Wooden Student Desk with Chair', 4500, 'Furniture Plus', '0701234567'],
    ['Teacher\'s Desk', 'Furniture', 'Large Office Desk with Drawers', 12000, 'Furniture Plus', '0701234567'],
    ['Plastic Chairs (Set of 10)', 'Furniture', 'Stackable Plastic Chairs', 8000, 'Furniture Plus', '0701234567'],
    ['Bookshelf', 'Furniture', '5-Tier Wooden Bookshelf', 6500, 'Furniture Plus', '0701234567'],
    
    // Cleaning Supplies
    ['Brooms (Pack of 5)', 'Cleaning Supplies', 'Soft Bristle Brooms', 1500, 'Cleaning Solutions', '0712345670'],
    ['Mops (Pack of 3)', 'Cleaning Supplies', 'Cotton Mops with Handles', 1200, 'Cleaning Solutions', '0712345670'],
    ['Disinfectant (5 Liters)', 'Cleaning Supplies', 'Multi-Purpose Disinfectant', 1800, 'Cleaning Solutions', '0712345670'],
    ['Trash Bins (Pack of 5)', 'Cleaning Supplies', '50L Plastic Trash Bins', 3500, 'Cleaning Solutions', '0712345670'],
];

// Insert products
$stmt = $db->prepare("
    INSERT INTO shop_products (product_name, category, description, price, supplier, supplier_contact)
    VALUES (?, ?, ?, ?, ?, ?)
");

$count = 0;
foreach ($products as $product) {
    $stmt->execute($product);
    $count++;
}

echo "Successfully populated {$count} products!\n";
echo "Products are now available in the School Shop.\n";
