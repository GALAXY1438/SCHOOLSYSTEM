<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/email_helper.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'edit_request':
            $request_id = (int)$_POST['request_id'];
            $selected_products = $_POST['products'] ?? [];
            $additional_notes = sanitize($_POST['additional_notes'] ?? '');
            
            if (empty($selected_products)) {
                $message = "Please select at least one product to request.";
                $message_type = 'error';
                break;
            }
            
            try {
                // Get old request details for comparison
                $stmt = $db->prepare("SELECT product_name FROM product_requests WHERE id = ? AND requested_by = ?");
                $stmt->execute([$request_id, $_SESSION['user_id']]);
                $old_request = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$old_request) {
                    $message = "Request not found or you don't have permission to edit it.";
                    $message_type = 'error';
                    break;
                }
                
                // Delete old request
                $stmt = $db->prepare("DELETE FROM product_requests WHERE id = ? AND requested_by = ?");
                $stmt->execute([$request_id, $_SESSION['user_id']]);
                
                // Insert updated requests
                $requested_items = [];
                foreach ($selected_products as $product) {
                    $product_name = sanitize($product);
                    
                    $stmt = $db->prepare("
                        INSERT INTO product_requests (product_name, category, description, requested_by, status, admin_notes)
                        VALUES (?, 'General', ?, ?, 'pending', ?)
                    ");
                    $stmt->execute([$product_name, $additional_notes, $_SESSION['user_id'], $additional_notes]);
                    
                    $requested_items[] = $product_name;
                }
                
                // Get user and school details
                $stmt = $db->prepare("SELECT username, email, phone FROM users WHERE id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                $stmt = $db->query("SELECT school_name, school_phone, school_email, school_address FROM school_settings LIMIT 1");
                $school_settings = $stmt->fetch(PDO::FETCH_ASSOC);
                
                $school_name = $school_settings['school_name'] ?? 'School Management System';
                $school_phone = $school_settings['school_phone'] ?? 'N/A';
                $school_email = $school_settings['school_email'] ?? 'N/A';
                $school_address = $school_settings['school_address'] ?? 'N/A';
                
                // Send email notification
                $subject = "Updated Product Request from " . $school_name;
                $products_list = implode("\n", array_map(fn($p) => "• " . $p, $requested_items));
                
                $email_body = "
                    <html>
                    <head>
                        <style>
                            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                            .header { background: #ff9800; color: white; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
                            .content { background: #f5f5f5; padding: 20px; }
                            .school-info { background: white; padding: 15px; margin-bottom: 20px; border-left: 4px solid #1976d2; border-radius: 4px; }
                            .product-list { background: white; padding: 15px; margin: 15px 0; border-left: 4px solid #4caf50; border-radius: 4px; }
                            .user-info { background: white; padding: 15px; margin: 15px 0; border-left: 4px solid #ff9800; border-radius: 4px; }
                            .footer { text-align: center; padding: 20px; color: #757575; font-size: 12px; background: #fafafa; border-radius: 0 0 8px 8px; }
                            .info-row { margin: 8px 0; }
                            .label { font-weight: bold; color: #1976d2; display: inline-block; min-width: 120px; }
                            .update-badge { background: #ff9800; color: white; padding: 4px 12px; border-radius: 12px; font-size: 12px; font-weight: bold; }
                            h2 { margin: 0; font-size: 24px; }
                            h3 { color: #1976d2; margin: 0 0 10px 0; font-size: 16px; }
                            h4 { color: #4caf50; margin: 0 0 10px 0; font-size: 14px; }
                        </style>
                    </head>
                    <body>
                        <div class='container'>
                            <div class='header'>
                                <h2>🔄 Updated Product Request</h2>
                                <p style='margin: 5px 0 0 0; font-size: 14px;'><span class='update-badge'>UPDATED</span> School Shop - Product Request</p>
                            </div>
                            <div class='content'>
                                <div class='school-info'>
                                    <h3>🏫 School Information</h3>
                                    <div class='info-row'>
                                        <span class='label'>School Name:</span> " . htmlspecialchars($school_name) . "
                                    </div>
                                    <div class='info-row'>
                                        <span class='label'>Phone:</span> " . htmlspecialchars($school_phone) . "
                                    </div>
                                    <div class='info-row'>
                                        <span class='label'>Email:</span> " . htmlspecialchars($school_email) . "
                                    </div>
                                    <div class='info-row'>
                                        <span class='label'>Address:</span> " . htmlspecialchars($school_address) . "
                                    </div>
                                </div>
                                
                                <div class='user-info'>
                                    <h3>👤 Updated By</h3>
                                    <div class='info-row'>
                                        <span class='label'>Name:</span> " . htmlspecialchars($user['username']) . "
                                    </div>
                                    <div class='info-row'>
                                        <span class='label'>Email:</span> " . htmlspecialchars($user['email'] ?? 'N/A') . "
                                    </div>
                                    <div class='info-row'>
                                        <span class='label'>Phone:</span> " . htmlspecialchars($user['phone'] ?? 'N/A') . "
                                    </div>
                                    <div class='info-row'>
                                        <span class='label'>Updated:</span> " . date('F j, Y, g:i a') . "
                                    </div>
                                </div>
                                
                                <div class='product-list'>
                                    <h4>📦 Updated Product List (" . count($requested_items) . " items):</h4>
                                    <pre style='font-family: Arial; font-size: 14px; margin: 10px 0; line-height: 1.8;'>" . $products_list . "</pre>
                                </div>
                                
                                " . ($additional_notes ? "
                                <div style='background: white; padding: 15px; border-left: 4px solid #9c27b0; border-radius: 4px;'>
                                    <h3 style='color: #9c27b0;'>📝 Additional Notes:</h3>
                                    <p style='margin: 10px 0; white-space: pre-wrap;'>" . nl2br(htmlspecialchars($additional_notes)) . "</p>
                                </div>
                                " : "") . "
                            </div>
                            <div class='footer'>
                                <p style='margin: 5px 0;'><strong>This is an automated notification from " . htmlspecialchars($school_name) . "</strong></p>
                                <p style='margin: 5px 0;'>This request has been updated. Please review the changes.</p>
                                <p style='margin: 5px 0; color: #999;'>School Management System © " . date('Y') . "</p>
                            </div>
                        </div>
                    </body>
                    </html>
                ";
                
                // Send email
                $email_result = sendEmail($db, 'dantech1438@gmail.com', $subject, $email_body);
                
                if ($email_result['success']) {
                    $message = "Request updated successfully! Email notification sent.";
                } else {
                    $message = "Request updated successfully! (Email notification failed: " . $email_result['message'] . ")";
                }
                $message_type = 'success';
                
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'delete_request':
            $request_id = (int)$_POST['request_id'];
            
            try {
                // Get the creation time of this request to delete all requests from the same group
                $stmt = $db->prepare("SELECT created_at FROM product_requests WHERE id = ? AND requested_by = ?");
                $stmt->execute([$request_id, $_SESSION['user_id']]);
                $request = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($request) {
                    $created_at = $request['created_at'];
                    $time_key = date('Y-m-d H:i', strtotime($created_at));
                    
                    // Delete all requests created at the same time (same group)
                    $stmt = $db->prepare("
                        DELETE FROM product_requests 
                        WHERE requested_by = ? 
                        AND DATE_FORMAT(created_at, '%Y-%m-%d %H:%i') = ?
                    ");
                    $stmt->execute([$_SESSION['user_id'], $time_key]);
                    
                    $message = "Request deleted successfully!";
                    $message_type = 'success';
                } else {
                    $message = "Request not found or you don't have permission to delete it.";
                    $message_type = 'error';
                }
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'request_product':
            $selected_products = $_POST['products'] ?? [];
            $additional_notes = sanitize($_POST['additional_notes'] ?? '');
            
            if (empty($selected_products)) {
                $message = "Please select at least one product to request.";
                $message_type = 'error';
                break;
            }
            
            try {
                $requested_items = [];
                
                foreach ($selected_products as $product) {
                    $product_name = sanitize($product);
                    
                    $stmt = $db->prepare("
                        INSERT INTO product_requests (product_name, category, description, requested_by, status, admin_notes)
                        VALUES (?, 'General', ?, ?, 'pending', ?)
                    ");
                    $stmt->execute([$product_name, $additional_notes, $_SESSION['user_id'], $additional_notes]);
                    
                    $requested_items[] = $product_name;
                }
                
                // Get user details
                $stmt = $db->prepare("SELECT username, email, phone FROM users WHERE id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                // Get school details from settings
                $stmt = $db->query("SELECT school_name, school_phone, school_email, school_address FROM school_settings LIMIT 1");
                $school_settings = $stmt->fetch(PDO::FETCH_ASSOC);
                
                $school_name = $school_settings['school_name'] ?? 'School Management System';
                $school_phone = $school_settings['school_phone'] ?? 'N/A';
                $school_email = $school_settings['school_email'] ?? 'N/A';
                $school_address = $school_settings['school_address'] ?? 'N/A';
                
                // Send email notification
                $subject = "New Product Request from " . $school_name;
                $products_list = implode("\n", array_map(fn($p) => "• " . $p, $requested_items));
                
                $email_body = "
                    <html>
                    <head>
                        <style>
                            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                            .header { background: #1976d2; color: white; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
                            .content { background: #f5f5f5; padding: 20px; }
                            .school-info { background: white; padding: 15px; margin-bottom: 20px; border-left: 4px solid #1976d2; border-radius: 4px; }
                            .product-list { background: white; padding: 15px; margin: 15px 0; border-left: 4px solid #4caf50; border-radius: 4px; }
                            .user-info { background: white; padding: 15px; margin: 15px 0; border-left: 4px solid #ff9800; border-radius: 4px; }
                            .footer { text-align: center; padding: 20px; color: #757575; font-size: 12px; background: #fafafa; border-radius: 0 0 8px 8px; }
                            .info-row { margin: 8px 0; }
                            .label { font-weight: bold; color: #1976d2; display: inline-block; min-width: 120px; }
                            h2 { margin: 0; font-size: 24px; }
                            h3 { color: #1976d2; margin: 0 0 10px 0; font-size: 16px; }
                            h4 { color: #4caf50; margin: 0 0 10px 0; font-size: 14px; }
                        </style>
                    </head>
                    <body>
                        <div class='container'>
                            <div class='header'>
                                <h2>🛒 New Product Request</h2>
                                <p style='margin: 5px 0 0 0; font-size: 14px;'>School Shop - Product Request Notification</p>
                            </div>
                            <div class='content'>
                                <div class='school-info'>
                                    <h3>🏫 School Information</h3>
                                    <div class='info-row'>
                                        <span class='label'>School Name:</span> " . htmlspecialchars($school_name) . "
                                    </div>
                                    <div class='info-row'>
                                        <span class='label'>Phone:</span> " . htmlspecialchars($school_phone) . "
                                    </div>
                                    <div class='info-row'>
                                        <span class='label'>Email:</span> " . htmlspecialchars($school_email) . "
                                    </div>
                                    <div class='info-row'>
                                        <span class='label'>Address:</span> " . htmlspecialchars($school_address) . "
                                    </div>
                                </div>
                                
                                <div class='user-info'>
                                    <h3>👤 Requested By</h3>
                                    <div class='info-row'>
                                        <span class='label'>Name:</span> " . htmlspecialchars($user['username']) . "
                                    </div>
                                    <div class='info-row'>
                                        <span class='label'>Email:</span> " . htmlspecialchars($user['email'] ?? 'N/A') . "
                                    </div>
                                    <div class='info-row'>
                                        <span class='label'>Phone:</span> " . htmlspecialchars($user['phone'] ?? 'N/A') . "
                                    </div>
                                    <div class='info-row'>
                                        <span class='label'>Date:</span> " . date('F j, Y, g:i a') . "
                                    </div>
                                </div>
                                
                                <div class='product-list'>
                                    <h4>📦 Requested Products (" . count($requested_items) . " items):</h4>
                                    <pre style='font-family: Arial; font-size: 14px; margin: 10px 0; line-height: 1.8;'>" . $products_list . "</pre>
                                </div>
                                
                                " . ($additional_notes ? "
                                <div style='background: white; padding: 15px; border-left: 4px solid #9c27b0; border-radius: 4px;'>
                                    <h3 style='color: #9c27b0;'>📝 Additional Notes:</h3>
                                    <p style='margin: 10px 0; white-space: pre-wrap;'>" . nl2br(htmlspecialchars($additional_notes)) . "</p>
                                </div>
                                " : "") . "
                            </div>
                            <div class='footer'>
                                <p style='margin: 5px 0;'><strong>This is an automated notification from " . htmlspecialchars($school_name) . "</strong></p>
                                <p style='margin: 5px 0;'>Please review and add these products to the shop catalog if appropriate.</p>
                                <p style='margin: 5px 0; color: #999;'>School Management System © " . date('Y') . "</p>
                            </div>
                        </div>
                    </body>
                    </html>
                ";
                
                // Send email using the email helper
                $email_result = sendEmail($db, 'dantech1438@gmail.com', $subject, $email_body);
                
                if ($email_result['success']) {
                    $message = count($requested_items) . " product(s) requested successfully! Email notification sent.";
                } else {
                    $message = count($requested_items) . " product(s) requested successfully! (Email notification failed: " . $email_result['message'] . ")";
                }
                $message_type = 'success';
                
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'add_product':
            $product_name = sanitize($_POST['product_name']);
            $category = sanitize($_POST['category']);
            $description = sanitize($_POST['description']);
            $price = (float)$_POST['price'];
            $supplier = sanitize($_POST['supplier']);
            $supplier_contact = sanitize($_POST['supplier_contact']);
            
            try {
                $stmt = $db->prepare("
                    INSERT INTO shop_products (product_name, category, description, price, supplier, supplier_contact)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$product_name, $category, $description, $price, $supplier, $supplier_contact]);
                
                $message = "Product added successfully!";
                $message_type = 'success';
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'place_order':
            $product_id = (int)$_POST['product_id'];
            $quantity = (int)$_POST['quantity'];
            $notes = sanitize($_POST['notes'] ?? '');
            
            try {
                // Get product details
                $stmt = $db->prepare("SELECT * FROM shop_products WHERE id = ?");
                $stmt->execute([$product_id]);
                $product = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($product) {
                    $total_amount = $product['price'] * $quantity;
                    
                    $stmt = $db->prepare("
                        INSERT INTO shop_orders (product_id, quantity, unit_price, total_amount, ordered_by, notes, status)
                        VALUES (?, ?, ?, ?, ?, ?, 'pending')
                    ");
                    $stmt->execute([$product_id, $quantity, $product['price'], $total_amount, $_SESSION['user_id'], $notes]);
                    
                    $message = "Order placed successfully! Total: KES " . number_format($total_amount, 2);
                    $message_type = 'success';
                }
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'update_order_status':
            $order_id = (int)$_POST['order_id'];
            $status = sanitize($_POST['status']);
            
            try {
                $stmt = $db->prepare("UPDATE shop_orders SET status = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$status, $order_id]);
                
                $message = "Order status updated successfully!";
                $message_type = 'success';
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'delete_order':
            $order_id = (int)$_POST['order_id'];
            
            try {
                $stmt = $db->prepare("DELETE FROM shop_orders WHERE id = ?");
                $stmt->execute([$order_id]);
                
                $message = "Order deleted successfully!";
                $message_type = 'success';
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'delete_product':
            $product_id = (int)$_POST['product_id'];
            
            try {
                // Check if product has orders
                $stmt = $db->prepare("SELECT COUNT(*) FROM shop_orders WHERE product_id = ?");
                $stmt->execute([$product_id]);
                $order_count = $stmt->fetchColumn();
                
                if ($order_count > 0) {
                    $message = "Cannot delete product. It has {$order_count} order(s) associated with it.";
                    $message_type = 'error';
                } else {
                    $stmt = $db->prepare("DELETE FROM shop_products WHERE id = ?");
                    $stmt->execute([$product_id]);
                    
                    $message = "Product deleted successfully!";
                    $message_type = 'success';
                }
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
    }
}

// Get all products
$products = $db->query("SELECT * FROM shop_products ORDER BY category, product_name")->fetchAll(PDO::FETCH_ASSOC);

// Get all orders
$orders = $db->query("
    SELECT o.*, p.product_name, p.category, u.username as ordered_by_name
    FROM shop_orders o
    JOIN shop_products p ON o.product_id = p.id
    JOIN users u ON o.ordered_by = u.id
    ORDER BY o.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Get user's product requests
$my_requests = $db->prepare("
    SELECT id, product_name, description, status, created_at
    FROM product_requests
    WHERE requested_by = ?
    ORDER BY created_at DESC
");
$my_requests->execute([$_SESSION['user_id']]);
$my_requests = $my_requests->fetchAll(PDO::FETCH_ASSOC);

// Group requests by creation time (to show requests made together)
$grouped_requests = [];
foreach ($my_requests as $request) {
    $time_key = date('Y-m-d H:i', strtotime($request['created_at']));
    if (!isset($grouped_requests[$time_key])) {
        $grouped_requests[$time_key] = [
            'created_at' => $request['created_at'],
            'status' => $request['status'],
            'description' => $request['description'],
            'products' => [],
            'ids' => []
        ];
    }
    $grouped_requests[$time_key]['products'][] = $request['product_name'];
    $grouped_requests[$time_key]['ids'][] = $request['id'];
}

// Calculate statistics
$total_orders = count($orders);
$pending_orders = count(array_filter($orders, fn($o) => $o['status'] === 'pending'));
$completed_orders = count(array_filter($orders, fn($o) => $o['status'] === 'completed'));
$total_spent = array_sum(array_column(array_filter($orders, fn($o) => $o['status'] === 'completed'), 'total_amount'));

$page_title = "School Shop";
include 'includes/header.php';
?>

<style>
/* Full Width Material UI Container */
.shop-container {
    padding: 24px;
    max-width: 100%;
    width: 100%;
    margin: 0 auto;
}

/* Material UI Page Header */
.shop-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 32px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e0e0e0;
}

.shop-header h1 {
    font-size: 32px;
    font-weight: 400;
    margin: 0 0 8px 0;
    color: #212121;
}

.shop-header p {
    margin: 0;
    color: #757575;
    font-size: 14px;
}

/* Material Stats Cards */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 24px;
    margin-bottom: 32px;
}

.stat-card {
    background: white;
    padding: 24px;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    transition: box-shadow 0.3s;
}

.stat-card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.stat-value {
    font-size: 36px;
    font-weight: 400;
    color: #1976d2;
    margin: 8px 0;
}

.stat-label {
    color: #757575;
    font-size: 14px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* Material Tabs */
.tabs {
    display: flex;
    gap: 0;
    border-bottom: 1px solid #e0e0e0;
    margin-bottom: 24px;
    background: white;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.tab {
    padding: 16px 24px;
    background: none;
    border: none;
    border-bottom: 2px solid transparent;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
    color: #757575;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    transition: all 0.3s;
}

.tab:hover {
    background: #f5f5f5;
    color: #1976d2;
}

.tab.active {
    color: #1976d2;
    border-bottom-color: #1976d2;
}

.tab-content {
    display: none;
}

.tab-content.active {
    display: block;
}

/* Material Product Cards */
.products-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
    gap: 24px;
}

.product-card {
    background: white;
    border-radius: 8px;
    padding: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    transition: transform 0.2s, box-shadow 0.2s;
    display: flex;
    flex-direction: column;
}

.product-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 8px 16px rgba(0,0,0,0.15);
}

.product-category {
    display: inline-block;
    padding: 6px 12px;
    border-radius: 16px;
    font-size: 11px;
    font-weight: 600;
    margin-bottom: 12px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* Category Colors */
.category-laptops { background: #e3f2fd; color: #1976d2; }
.category-desktops { background: #f3e5f5; color: #7b1fa2; }
.category-printers { background: #e8f5e9; color: #388e3c; }
.category-projectors { background: #fff3e0; color: #f57c00; }
.category-scanners { background: #fce4ec; color: #c2185b; }
.category-tablets { background: #e0f2f1; color: #00796b; }
.category-monitors { background: #e1f5fe; color: #0277bd; }
.category-keyboards { background: #f1f8e9; color: #558b2f; }
.category-mouse { background: #fce4ec; color: #ad1457; }
.category-headphones { background: #ede7f6; color: #5e35b1; }
.category-speakers { background: #e0f7fa; color: #00838f; }
.category-cables { background: #fff9c4; color: #f57f17; }
.category-storage { background: #ffebee; color: #c62828; }
.category-networking { background: #e8eaf6; color: #3949ab; }
.category-whiteboards { background: #f3e5f5; color: #6a1b9a; }
.category-markers { background: #e0f2f1; color: #00695c; }
.category-pens { background: #e3f2fd; color: #1565c0; }
.category-pencils { background: #fff3e0; color: #ef6c00; }
.category-erasers { background: #fce4ec; color: #c2185b; }
.category-rulers { background: #f1f8e9; color: #689f38; }
.category-notebooks { background: #fff9c4; color: #f9a825; }
.category-paper { background: #e8f5e9; color: #43a047; }
.category-folders { background: #ede7f6; color: #673ab7; }
.category-staplers { background: #e0f7fa; color: #0097a7; }
.category-scissors { background: #ffebee; color: #d32f2f; }
.category-glue { background: #f3e5f5; color: #8e24aa; }
.category-calculators { background: #e1f5fe; color: #0288d1; }
.category-books { background: #fff3e0; color: #fb8c00; }
.category-artsupplies { background: #fce4ec; color: #e91e63; }
.category-scienceequipment { background: #e8eaf6; color: #3f51b5; }
.category-sportsequipment { background: #e8f5e9; color: #4caf50; }
.category-furniture { background: #efebe9; color: #5d4037; }
.category-cleaningsupplies { background: #e0f2f1; color: #00897b; }
.category-branding { background: #fff9c4; color: #fbc02d; }
.category-uniforms { background: #e3f2fd; color: #1976d2; }
.category-other { background: #f5f5f5; color: #616161; }

.product-name {
    font-size: 18px;
    font-weight: 500;
    margin-bottom: 8px;
    color: #212121;
}

.product-price {
    font-size: 28px;
    font-weight: 400;
    color: #2e7d32;
    margin: 12px 0;
}

.product-supplier {
    font-size: 13px;
    color: #757575;
    margin-bottom: 16px;
    flex-grow: 1;
}

/* Material Table */
.order-table {
    width: 100%;
    background: white;
    border-radius: 8px;
    overflow: hidden;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.order-table th,
.order-table td {
    padding: 16px;
    text-align: left;
    border-bottom: 1px solid #e0e0e0;
}

.order-table th {
    background: #fafafa;
    font-weight: 500;
    color: #212121;
    text-transform: uppercase;
    font-size: 12px;
    letter-spacing: 0.5px;
}

.order-table tr:hover {
    background: #f5f5f5;
}

.status-badge {
    display: inline-block;
    padding: 6px 12px;
    border-radius: 16px;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.status-pending { background: #fff3e0; color: #f57c00; }
.status-approved { background: #e3f2fd; color: #1976d2; }
.status-completed { background: #e8f5e9; color: #2e7d32; }
.status-cancelled { background: #ffebee; color: #c62828; }

/* Material Modal */
.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0,0,0,0.6);
    z-index: 1000;
    align-items: center;
    justify-content: center;
    animation: fadeIn 0.3s;
}

@keyframes fadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
}

.modal.show {
    display: flex;
}

.modal-content {
    background: white;
    border-radius: 8px;
    padding: 32px;
    max-width: 700px;
    width: 90%;
    max-height: 85vh;
    overflow-y: auto;
    box-shadow: 0 11px 15px -7px rgba(0,0,0,0.2), 0 24px 38px 3px rgba(0,0,0,0.14);
    animation: slideUp 0.3s;
}

@keyframes slideUp {
    from { 
        transform: translateY(50px);
        opacity: 0;
    }
    to { 
        transform: translateY(0);
        opacity: 1;
    }
}

.modal-content h3 {
    font-size: 24px;
    font-weight: 400;
    color: #212121;
    margin: 0 0 8px 0;
}

.modal-content > p {
    color: #757575;
    margin-bottom: 24px;
    font-size: 14px;
    line-height: 1.5;
}

/* Material Form */
.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    font-weight: 500;
    color: #212121;
    font-size: 14px;
}

.form-control {
    width: 100%;
    padding: 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    transition: border-color 0.3s;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.2);
}

/* Material Buttons */
.btn {
    padding: 10px 24px;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.btn-primary {
    background: #1976d2;
    color: white;
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}

.btn-primary:hover {
    background: #1565c0;
    box-shadow: 0 4px 8px rgba(0,0,0,0.3);
}

.btn-success {
    background: #2e7d32;
    color: white;
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}

.btn-success:hover {
    background: #1b5e20;
    box-shadow: 0 4px 8px rgba(0,0,0,0.3);
}

.btn-secondary {
    background: #757575;
    color: white;
}

.btn-secondary:hover {
    background: #616161;
}

/* Icon Button for Delete */
.btn-icon-delete {
    padding: 6px;
    border: none;
    background: #ffebee;
    color: #c62828;
    border-radius: 4px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s;
}

.btn-icon-delete:hover {
    background: #c62828;
    color: white;
    box-shadow: 0 2px 4px rgba(198, 40, 40, 0.3);
}

/* Alert */
.alert {
    padding: 16px;
    border-radius: 4px;
    margin-bottom: 20px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.alert-success {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 4px solid #4caf50;
}

.alert-error {
    background: #ffebee;
    color: #c62828;
    border-left: 4px solid #f44336;
}

/* Checkbox Items */
.checkbox-item {
    display: flex;
    align-items: center;
    padding: 12px 16px;
    margin-bottom: 8px;
    background: white;
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.2s;
}

.checkbox-item:hover {
    background: #e3f2fd;
    border-color: #1976d2;
    transform: translateX(4px);
}

.checkbox-item input[type="checkbox"] {
    margin-right: 12px;
    width: 20px;
    height: 20px;
    cursor: pointer;
    accent-color: #1976d2;
}

.checkbox-item:has(input:checked) {
    background: #e3f2fd;
    border-color: #1976d2;
}

.checkbox-section {
    margin-bottom: 24px;
}

.checkbox-section h4 {
    color: #1976d2;
    margin: 0 0 12px 0;
    font-size: 13px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    font-weight: 600;
    padding-left: 4px;
}

.checkbox-container {
    max-height: 450px;
    overflow-y: auto;
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    padding: 20px;
    background: #fafafa;
}

.checkbox-container::-webkit-scrollbar {
    width: 8px;
}

.checkbox-container::-webkit-scrollbar-track {
    background: #f1f1f1;
    border-radius: 4px;
}

.checkbox-container::-webkit-scrollbar-thumb {
    background: #1976d2;
    border-radius: 4px;
}

.checkbox-container::-webkit-scrollbar-thumb:hover {
    background: #1565c0;
}
</style>

<style>
/* Compact monochrome shop layout */
.shop-container { padding: 0; }
.shop-header {
    margin: 0 0 18px;
    padding: 0 0 12px;
    border-bottom: 1px solid var(--mono-border);
}
.shop-header h1 {
    font-size: 20px !important;
    font-weight: 600 !important;
    margin: 0 0 2px !important;
}
.shop-header p {
    font-size: 12.5px !important;
    color: var(--mono-muted) !important;
}
.stats-grid {
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 10px;
    margin-bottom: 16px;
}
.stat-card {
    padding: 12px 14px;
    border-radius: 10px;
    box-shadow: none !important;
}
.stat-card:hover { box-shadow: none; }
.stat-label {
    font-size: 9.5px;
    font-weight: 600;
    letter-spacing: .5px;
}
.stat-value {
    font-size: 20px;
    font-weight: 600;
    margin: 2px 0 0;
}
.tabs {
    border: 1px solid var(--mono-border);
    border-bottom: 1px solid var(--mono-border);
    border-radius: 10px;
    gap: 4px;
    padding: 6px;
    margin-bottom: 16px;
    background: transparent;
    box-shadow: none;
}
.tab {
    padding: 7px 14px;
    border-radius: 7px;
    font-size: 12px;
    font-weight: 500;
    letter-spacing: 0;
    text-transform: none;
    color: var(--mono-text-2);
}
.tab.active {
    background: var(--mono-solid) !important;
    color: var(--mono-on-solid) !important;
    border-color: var(--mono-border-strong) !important;
    border-bottom-color: var(--mono-border-strong) !important;
}
.products-grid {
    grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
    gap: 10px;
}
.product-card {
    padding: 14px;
    border-radius: 10px;
    box-shadow: none !important;
    background: var(--mono-surface);
    border: 1px solid var(--mono-border);
    color: var(--mono-text);
}
.product-card:hover {
    transform: none;
    box-shadow: none !important;
}
.product-category {
    padding: 2px 8px;
    border: 1px solid var(--mono-border);
    border-radius: 999px;
    font-size: 9.5px;
    font-weight: 600;
    background: var(--mono-surface-2);
    color: var(--mono-text);
}
.product-name {
    font-size: 13.5px;
    font-weight: 600;
    margin-bottom: 4px;
}
.product-price {
    font-size: 15px;
    font-weight: 600;
    margin: 6px 0;
    color: var(--mono-text);
}
.product-card p {
    font-size: 12px !important;
    color: var(--mono-muted) !important;
    margin-bottom: 8px !important;
}
.product-supplier {
    font-size: 11.5px;
    color: var(--mono-muted);
    margin-bottom: 0;
}
.order-table {
    border: 1px solid var(--mono-border);
    border-radius: 10px;
    box-shadow: none;
    background: var(--mono-surface);
}
.order-table th,
.order-table td {
    padding: 8px 12px;
    border-bottom: 1px solid var(--mono-border);
}
.order-table th {
    font-size: 10.5px;
    font-weight: 600;
    letter-spacing: .5px;
}
.order-table td { font-size: 12.5px; }
.shop-empty {
    text-align: center;
    padding: 40px 20px;
    color: var(--mono-muted);
}
.shop-empty .material-icons {
    font-size: 44px;
    color: var(--mono-muted);
}
.shop-empty h3 {
    font-size: 14px;
    font-weight: 600;
    color: var(--mono-text);
    margin: 8px 0 4px;
}
.shop-empty p {
    font-size: 12.5px;
    color: var(--mono-muted);
    margin: 0;
}
#requests-tab > div > div[style*="background: white"] {
    padding: 14px !important;
    border: 1px solid var(--mono-border);
    border-radius: 10px !important;
    box-shadow: none !important;
}
#requests-tab h3 { font-size: 14px !important; }
</style>

<div class="shop-container">
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>" style="margin-bottom: 20px;">
        <?php echo htmlspecialchars($message); ?>
    </div>
    <?php endif; ?>
    
    <div class="shop-header">
        <div>
            <h1 style="margin: 0 0 8px 0;">🛒 School Shop</h1>
            <p style="margin: 0; color: #5f6368;">Purchase equipment and supplies for the school</p>
        </div>
        <button onclick="openRequestProductModal()" class="btn btn-primary">
            <span class="material-icons">add_shopping_cart</span>
            Request Product
        </button>
    </div>
    
    <!-- Statistics -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">Total Products</div>
            <div class="stat-value"><?php echo count($products); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Pending Orders</div>
            <div class="stat-value"><?php echo $pending_orders; ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Completed Orders</div>
            <div class="stat-value"><?php echo $completed_orders; ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Total Spent</div>
            <div class="stat-value">KES <?php echo number_format($total_spent, 2); ?></div>
        </div>
    </div>
    
    <!-- Tabs -->
    <div class="tabs">
        <button class="tab active" onclick="switchTab('products', event)">Products Catalog</button>
        <button class="tab" onclick="switchTab('requests', event)">My Requests</button>
    </div>
    
    <!-- Products Tab -->
    <div id="products-tab" class="tab-content active">
        <?php if (empty($products)): ?>
        <div class="shop-empty">
            <span class="material-icons">shopping_cart</span>
            <h3>No Products Available</h3>
            <p>Add products to start shopping</p>
        </div>
        <?php else: ?>
        <div class="products-grid">
            <?php foreach ($products as $product): ?>
            <div class="product-card">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 8px;">
                    <span class="product-category category-<?php echo strtolower(str_replace(' ', '', $product['category'])); ?>">
                        <?php echo htmlspecialchars($product['category']); ?>
                    </span>
                </div>
                <div class="product-name"><?php echo htmlspecialchars($product['product_name']); ?></div>
                <div class="product-price">KES <?php echo number_format($product['price'], 2); ?></div>
                <p style="color: #757575; font-size: 14px; margin-bottom: 12px;">
                    <?php echo htmlspecialchars($product['description']); ?>
                </p>
                <div class="product-supplier">
                    <strong>Supplier:</strong> <?php echo htmlspecialchars($product['supplier']); ?><br>
                    <strong>Contact:</strong> <?php echo htmlspecialchars($product['supplier_contact']); ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- My Requests Tab -->
    <div id="requests-tab" class="tab-content">
        <?php if (empty($grouped_requests)): ?>
        <div class="shop-empty">
            <span class="material-icons">request_quote</span>
            <h3>No Product Requests Yet</h3>
            <p>Request products that aren't in our catalog</p>
            <button onclick="openRequestProductModal()" class="btn btn-primary" style="margin-top: 12px;">
                <span class="material-icons">add_shopping_cart</span>
                Request Products
            </button>
        </div>
        <?php else: ?>
        <div style="display: grid; gap: 20px;">
            <?php foreach ($grouped_requests as $time_key => $request_group): ?>
            <div style="background: white; border-radius: 8px; padding: 24px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 16px;">
                    <div>
                        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 8px;">
                            <h3 style="margin: 0; color: #212121; font-size: 18px;">Product Request</h3>
                            <span class="status-badge status-<?php echo $request_group['status']; ?>">
                                <?php echo ucfirst($request_group['status']); ?>
                            </span>
                        </div>
                        <p style="color: #757575; font-size: 13px; margin: 0;">
                            <span class="material-icons" style="font-size: 14px; vertical-align: middle;">schedule</span>
                            <?php echo date('F j, Y \a\t g:i a', strtotime($request_group['created_at'])); ?>
                        </p>
                    </div>
                    <div style="display: flex; gap: 8px;">
                        <button onclick="openEditRequestModal(<?php echo htmlspecialchars(json_encode($request_group['products'])); ?>, '<?php echo htmlspecialchars($request_group['description']); ?>', <?php echo $request_group['ids'][0]; ?>)" 
                                class="btn" style="background: #1976d2; color: white; padding: 8px 16px;">
                            <span class="material-icons" style="font-size: 18px;">edit</span>
                            Edit
                        </button>
                        <button onclick="deleteRequest(<?php echo $request_group['ids'][0]; ?>)" 
                                class="btn-icon-delete" style="padding: 8px 16px;">
                            <span class="material-icons" style="font-size: 18px;">delete</span>
                            Delete
                        </button>
                    </div>
                </div>
                
                <div style="background: #f5f5f5; padding: 16px; border-radius: 4px; margin-bottom: 12px;">
                    <h4 style="margin: 0 0 12px 0; color: #1976d2; font-size: 14px; text-transform: uppercase;">
                        <span class="material-icons" style="font-size: 16px; vertical-align: middle;">shopping_basket</span>
                        Requested Products (<?php echo count($request_group['products']); ?>)
                    </h4>
                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                        <?php foreach ($request_group['products'] as $product): ?>
                        <span style="background: white; padding: 6px 12px; border-radius: 16px; font-size: 13px; border: 1px solid #e0e0e0;">
                            <?php echo htmlspecialchars($product); ?>
                        </span>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <?php if (!empty($request_group['description'])): ?>
                <div style="background: #fff3e0; padding: 12px; border-radius: 4px; border-left: 4px solid #ff9800;">
                    <strong style="color: #e65100; font-size: 13px;">📝 Notes:</strong>
                    <p style="margin: 8px 0 0 0; color: #5f6368; font-size: 14px; white-space: pre-wrap;"><?php echo htmlspecialchars($request_group['description']); ?></p>
                </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Edit Request Modal -->
<div id="editRequestModal" class="modal">
    <div class="modal-content">
        <h3>✏️ Edit Product Request</h3>
        <p>Update your product request. An email notification will be sent with the changes.</p>
        
        <form method="POST">
            <input type="hidden" name="action" value="edit_request">
            <input type="hidden" name="request_id" id="edit_request_id">
            
            <div class="form-group">
                <label style="margin-bottom: 16px; font-size: 15px;">Select Products You Need *</label>
                <div class="checkbox-container" id="edit_checkbox_container">
                    <!-- Checkboxes will be populated by JavaScript -->
                </div>
            </div>
            
            <div class="form-group">
                <label>Additional Notes (Optional)</label>
                <textarea name="additional_notes" id="edit_additional_notes" class="form-control" rows="4" placeholder="Specify quantities, brands, specifications, or any other details..."></textarea>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" onclick="closeModal('editRequestModal')" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">Update Request</button>
            </div>
        </form>
    </div>
</div>

<!-- Request Product Modal -->
<div id="requestProductModal" class="modal">
    <div class="modal-content">
        <h3>🛒 Request Products</h3>
        <p>Can't find what you're looking for? Select the products you need and we'll add them to our catalog.</p>
        
        <form method="POST">
            <input type="hidden" name="action" value="request_product">
            
            <div class="form-group">
                <label style="margin-bottom: 16px; font-size: 15px;">Select Products You Need *</label>
                <div class="checkbox-container">
                    
                    <div class="checkbox-section">
                        <h4>💻 Electronics</h4>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Laptops"> Laptops</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Desktops"> Desktops</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Printers"> Printers</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Projectors"> Projectors</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Scanners"> Scanners</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Tablets"> Tablets</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Monitors"> Monitors</label>
                    </div>
                    
                    <div class="checkbox-section">
                        <h4>🖱️ Computer Accessories</h4>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Keyboards"> Keyboards</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Mouse"> Mouse</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Headphones"> Headphones</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Speakers"> Speakers</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Cables & Adapters"> Cables & Adapters</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Storage Devices"> Storage Devices (USB, HDD, SSD)</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Networking Equipment"> Networking Equipment</label>
                    </div>
                    
                    <div class="checkbox-section">
                        <h4>✏️ Writing & Stationery</h4>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Pens"> Pens</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Pencils"> Pencils</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Markers"> Markers</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Erasers/Rubbers"> Erasers/Rubbers</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Rulers"> Rulers</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Notebooks"> Notebooks</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Paper & Stationery"> Paper & Stationery</label>
                    </div>
                    
                    <div class="checkbox-section">
                        <h4>📎 Office Supplies</h4>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Folders & Files"> Folders & Files</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Staplers & Punches"> Staplers & Punches</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Scissors"> Scissors</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Glue & Tape"> Glue & Tape</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Calculators"> Calculators</label>
                    </div>
                    
                    <div class="checkbox-section">
                        <h4>📚 Educational</h4>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="White Boards"> White Boards</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Books & Textbooks"> Books & Textbooks</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Art Supplies"> Art Supplies</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Science Equipment"> Science Equipment</label>
                    </div>
                    
                    <div class="checkbox-section">
                        <h4>🏫 Other</h4>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Sports Equipment"> Sports Equipment</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Furniture"> Furniture</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Cleaning Supplies"> Cleaning Supplies</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="School Branding"> School Branding</label>
                        <label class="checkbox-item"><input type="checkbox" name="products[]" value="Uniforms"> Uniforms</label>
                    </div>
                </div>
            </div>
            
            <div class="form-group">
                <label>Additional Notes (Optional)</label>
                <textarea name="additional_notes" class="form-control" rows="4" placeholder="Specify quantities, brands, specifications, or any other details..."></textarea>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" onclick="closeModal('requestProductModal')" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">Submit Request</button>
            </div>
        </form>
    </div>
</div>
    </div>
</div>

<!-- Add Product Modal (Admin Only) -->
<div id="addProductModal" class="modal">
    <div class="modal-content">
        <h3 style="margin: 0 0 20px 0;">Add New Product</h3>
        <form method="POST">
            <input type="hidden" name="action" value="add_product">
            
            <div class="form-group">
                <label>Product Name *</label>
                <input type="text" name="product_name" class="form-control" required>
            </div>
            
            <div class="form-group">
                <label>Category *</label>
                <select name="category" class="form-control" required>
                    <option value="">Select Category</option>
                    <option value="Laptops">Laptops</option>
                    <option value="Desktops">Desktops</option>
                    <option value="Printers">Printers</option>
                    <option value="Projectors">Projectors</option>
                    <option value="Scanners">Scanners</option>
                    <option value="Tablets">Tablets</option>
                    <option value="Monitors">Monitors</option>
                    <option value="Keyboards">Keyboards</option>
                    <option value="Mouse">Mouse</option>
                    <option value="Headphones">Headphones</option>
                    <option value="Speakers">Speakers</option>
                    <option value="Cables">Cables & Adapters</option>
                    <option value="Storage">Storage Devices</option>
                    <option value="Networking">Networking Equipment</option>
                    <option value="White Boards">White Boards</option>
                    <option value="Markers">Markers</option>
                    <option value="Pens">Pens</option>
                    <option value="Pencils">Pencils</option>
                    <option value="Erasers">Erasers/Rubbers</option>
                    <option value="Rulers">Rulers</option>
                    <option value="Notebooks">Notebooks</option>
                    <option value="Paper">Paper & Stationery</option>
                    <option value="Folders">Folders & Files</option>
                    <option value="Staplers">Staplers & Punches</option>
                    <option value="Scissors">Scissors</option>
                    <option value="Glue">Glue & Tape</option>
                    <option value="Calculators">Calculators</option>
                    <option value="Books">Books & Textbooks</option>
                    <option value="Art Supplies">Art Supplies</option>
                    <option value="Science Equipment">Science Equipment</option>
                    <option value="Sports Equipment">Sports Equipment</option>
                    <option value="Furniture">Furniture</option>
                    <option value="Cleaning Supplies">Cleaning Supplies</option>
                    <option value="Branding">School Branding</option>
                    <option value="Uniforms">Uniforms</option>
                    <option value="Other">Other</option>
                </select>
            </div>
            
            <div class="form-group">
                <label>Description</label>
                <textarea name="description" class="form-control" rows="3"></textarea>
            </div>
            
            <div class="form-group">
                <label>Price (KES) *</label>
                <input type="number" name="price" class="form-control" step="0.01" required>
            </div>
            
            <div class="form-group">
                <label>Supplier *</label>
                <input type="text" name="supplier" class="form-control" required>
            </div>
            
            <div class="form-group">
                <label>Supplier Contact *</label>
                <input type="text" name="supplier_contact" class="form-control" required>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" onclick="closeModal('addProductModal')" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">Add Product</button>
            </div>
        </form>
    </div>
</div>

<script>
let currentUnitPrice = 0;

function switchTab(tabName, event) {
    document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(t => t.classList.remove('active'));
    
    if (event) {
        event.currentTarget.classList.add('active');
    }
    document.getElementById(tabName + '-tab').classList.add('active');
}

function openRequestProductModal() {
    document.getElementById('requestProductModal').classList.add('show');
}

function openEditRequestModal(products, notes, requestId) {
    document.getElementById('edit_request_id').value = requestId;
    document.getElementById('edit_additional_notes').value = notes;
    
    // Create checkbox list
    const categories = {
        '💻 Electronics': ['Laptops', 'Desktops', 'Printers', 'Projectors', 'Scanners', 'Tablets', 'Monitors'],
        '🖱️ Computer Accessories': ['Keyboards', 'Mouse', 'Headphones', 'Speakers', 'Cables & Adapters', 'Storage Devices', 'Networking Equipment'],
        '✏️ Writing & Stationery': ['Pens', 'Pencils', 'Markers', 'Erasers/Rubbers', 'Rulers', 'Notebooks', 'Paper & Stationery'],
        '📎 Office Supplies': ['Folders & Files', 'Staplers & Punches', 'Scissors', 'Glue & Tape', 'Calculators'],
        '📚 Educational': ['White Boards', 'Books & Textbooks', 'Art Supplies', 'Science Equipment'],
        '🏫 Other': ['Sports Equipment', 'Furniture', 'Cleaning Supplies', 'School Branding', 'Uniforms']
    };
    
    let html = '';
    for (const [category, items] of Object.entries(categories)) {
        html += `<div class="checkbox-section"><h4>${category}</h4>`;
        items.forEach(item => {
            const checked = products.includes(item) ? 'checked' : '';
            html += `<label class="checkbox-item"><input type="checkbox" name="products[]" value="${item}" ${checked}> ${item}</label>`;
        });
        html += '</div>';
    }
    
    document.getElementById('edit_checkbox_container').innerHTML = html;
    document.getElementById('editRequestModal').classList.add('show');
}

function deleteRequest(requestId) {
    if (confirm('Are you sure you want to delete this request? This action cannot be undone.')) {
        const form = document.createElement('form');
        form.method = 'POST';
        
        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'delete_request';
        form.appendChild(actionInput);
        
        const requestInput = document.createElement('input');
        requestInput.type = 'hidden';
        requestInput.name = 'request_id';
        requestInput.value = requestId;
        form.appendChild(requestInput);
        
        document.body.appendChild(form);
        form.submit();
    }
}

function openOrderModal(productId, productName, price) {
    document.getElementById('order_product_id').value = productId;
    document.getElementById('order_product_name').value = productName;
    document.getElementById('order_unit_price').value = 'KES ' + price.toFixed(2);
    document.getElementById('order_quantity').value = 1;
    currentUnitPrice = price;
    calculateTotal();
    document.getElementById('orderModal').classList.add('show');
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('show');
}

function calculateTotal() {
    const quantity = parseInt(document.getElementById('order_quantity').value) || 0;
    const total = currentUnitPrice * quantity;
    document.getElementById('order_total').value = 'KES ' + total.toFixed(2);
}

function updateOrderStatus(orderId, status) {
    if (!status) return;
    
    if (confirm('Update order status to ' + status + '?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        
        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'update_order_status';
        form.appendChild(actionInput);
        
        const orderInput = document.createElement('input');
        orderInput.type = 'hidden';
        orderInput.name = 'order_id';
        orderInput.value = orderId;
        form.appendChild(orderInput);
        
        const statusInput = document.createElement('input');
        statusInput.type = 'hidden';
        statusInput.name = 'status';
        statusInput.value = status;
        form.appendChild(statusInput);
        
        document.body.appendChild(form);
        form.submit();
    }
}

function deleteOrder(orderId) {
    if (confirm('Are you sure you want to delete this order? This action cannot be undone.')) {
        const form = document.createElement('form');
        form.method = 'POST';
        
        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'delete_order';
        form.appendChild(actionInput);
        
        const orderInput = document.createElement('input');
        orderInput.type = 'hidden';
        orderInput.name = 'order_id';
        orderInput.value = orderId;
        form.appendChild(orderInput);
        
        document.body.appendChild(form);
        form.submit();
    }
}

function deleteProduct(productId) {
    if (confirm('Are you sure you want to delete this product? This action cannot be undone.')) {
        const form = document.createElement('form');
        form.method = 'POST';
        
        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'delete_product';
        form.appendChild(actionInput);
        
        const productInput = document.createElement('input');
        productInput.type = 'hidden';
        productInput.name = 'product_id';
        productInput.value = productId;
        form.appendChild(productInput);
        
        document.body.appendChild(form);
        form.submit();
    }
}

// Close modal when clicking outside
document.addEventListener('click', function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
    }
});
</script>

<?php include 'includes/footer.php'; ?>
