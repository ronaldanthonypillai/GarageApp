<?php
// Ensure proper error handling
error_reporting(E_ALL);
ini_set('display_errors', 0);

// Set JSON response headers
header('Content-Type: application/json');

require_once '../includes/session_config.php';
require_once '../includes/auth_check.php';
require_once '../config/database.php';

try {
    // Validate required fields
    $required_fields = ['part_id', 'part_name_number', 'unit_cost'];
    foreach ($required_fields as $field) {
        if (!isset($_POST[$field]) || trim($_POST[$field]) === '') {
            throw new Exception("Missing required field: $field");
        }
    }

    // Validate numeric fields
    if (!is_numeric($_POST['unit_cost']) || $_POST['unit_cost'] < 0) {
        throw new Exception('Invalid unit cost');
    }
    if (isset($_POST['sale_price']) && $_POST['sale_price'] !== '' && (!is_numeric($_POST['sale_price']) || $_POST['sale_price'] < 0)) {
        throw new Exception('Invalid sale price');
    }
    if (isset($_POST['min_reorder_point']) && $_POST['min_reorder_point'] !== '' && (!is_numeric($_POST['min_reorder_point']) || $_POST['min_reorder_point'] < 0)) {
        throw new Exception('Invalid minimum reorder point');
    }

    // Start transaction
    $conn->beginTransaction();

    // Generate lot number in format YYYYMMDDNNNN
    $today = date('Ymd');
    
    // Find the highest lot number for today
    $stmt = $conn->prepare("SELECT MAX(lot_number) as max_lot FROM inventory WHERE lot_number LIKE ?");
    $stmt->execute([$today . '%']);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $sequence = 1; // Default start with 0001
    if ($result && $result['max_lot']) {
        // Extract sequence number from the max lot number and increment
        $sequence = (int)substr($result['max_lot'], -4) + 1;
    }
    
    // Format the lot number
    $lot_number = $today . str_pad($sequence, 4, '0', STR_PAD_LEFT);

    // Handle picture upload
    $picture_url = '';
    if (!empty($_FILES['picture']['name'])) {
        $upload_dir = '../uploads/inventory/images/';
        if (!file_exists($upload_dir)) {
            if (!mkdir($upload_dir, 0777, true)) {
                throw new Exception('Failed to create upload directory for pictures');
            }
        }
        
        if (!is_writable($upload_dir)) {
            throw new Exception('Upload directory is not writable');
        }
        
        $file_extension = strtolower(pathinfo($_FILES['picture']['name'], PATHINFO_EXTENSION));
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
        
        if (!in_array($file_extension, $allowed_extensions)) {
            throw new Exception('Invalid file type. Only JPG, PNG, and GIF files are allowed.');
        }
        
        if ($_FILES['picture']['size'] > 5 * 1024 * 1024) { // 5MB limit
            throw new Exception('File is too large. Maximum size is 5MB.');
        }
        
        $filename = uniqid() . '.' . $file_extension;
        $target_file = $upload_dir . $filename;
        
        if (!move_uploaded_file($_FILES['picture']['tmp_name'], $target_file)) {
            throw new Exception('Failed to upload picture file');
        }
        $picture_url = str_replace('../', '', $target_file);
    }

    // Generate QR code
    $qr_code_url = '';
    if (!empty($_POST['part_name_number'])) {
        $qr_dir = '../uploads/inventory/qrcodes/';
        if (!file_exists($qr_dir)) {
            if (!mkdir($qr_dir, 0777, true)) {
                throw new Exception('Failed to create upload directory for QR codes');
            }
        }
        
        if (!is_writable($qr_dir)) {
            throw new Exception('QR code directory is not writable');
        }
        
        // Generate unique QR code filename
        $qr_filename = uniqid() . '.png';
        $qr_path = $qr_dir . $qr_filename;
        
        // QR code data
        $qr_data = $_POST['part_id'];  // Only use part_id for QR code
        
        // Generate QR code using PHP QR Code library
        require_once '../vendor/autoload.php';
        
        try {
            $options = new \chillerlan\QRCode\QROptions([
                'version'      => 5,  // Reduced version since we have less data
                'outputType'   => 'png',
                'eccLevel'     => \chillerlan\QRCode\QRCode::ECC_H,
                'scale'        => 10,
                'imageBase64'  => false,
            ]);

            // Create QR code and save to file
            $qrcode = new \chillerlan\QRCode\QRCode($options);
            $qrcode_image = $qrcode->render($qr_data);
            
            if (file_put_contents($qr_path, $qrcode_image) === false) {
                throw new Exception('Failed to save QR code to file');
            }

            // Set proper permissions
            chmod($qr_path, 0644);
            
            // Store relative path in database
            $qr_code_url = str_replace('../', '', $qr_path);
            
            // Verify the file exists and is readable
            if (!file_exists($qr_path) || !is_readable($qr_path)) {
                throw new Exception('QR code file was not created properly');
            }
        } catch (Exception $e) {
            error_log('QR Code Generation Error: ' . $e->getMessage());
            error_log('QR Code Generation Error Details: ' . print_r([
                'dir_exists' => file_exists($qr_dir),
                'dir_writable' => is_writable($qr_dir),
                'php_user' => get_current_user(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ], true));
            throw new Exception('Failed to generate QR code: ' . $e->getMessage());
        }
    }

    // Insert inventory item
    $stmt = $conn->prepare("
        INSERT INTO inventory (
            part_id, lot_number, po_number, part_name_number, manufacturer_part_number, supplier_part_number,
            description, description_purchase, description_sale,
            unit_cost, sale_price, initial_quantity, current_stock, min_reorder_point,
            purchase_account, sales_account, cogs_account,
            picture_url, qr_code, is_active
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
    ");

    $initial_qty = isset($_POST['current_stock']) ? intval($_POST['current_stock']) : 0;

    $stmt->execute([
        $_POST['part_id'],
        $lot_number, // Using auto-generated lot number
        $_POST['po_number'] ?? NULL, // Add po_number, defaulting to NULL if not set
        $_POST['part_name_number'],
        $_POST['manufacturer_part_number'] ?? '',
        $_POST['supplier_part_number'] ?? '',
        $_POST['description'] ?? '',
        $_POST['description_purchase'] ?? '',
        $_POST['description_sale'] ?? '',
        $_POST['unit_cost'],
        $_POST['sale_price'] ?? 0,
        $initial_qty,  // Set initial_quantity
        $initial_qty,  // Set current_stock to same value initially
        $_POST['min_reorder_point'] ?? 0,
        $_POST['purchase_account'] ?? '',
        $_POST['sales_account'] ?? '',
        $_POST['cogs_account'] ?? '',
        $picture_url,
        $qr_code_url
    ]);

    // Get the new inventory ID
    $inventory_id = $conn->lastInsertId();

    // Create initial stock transaction if quantity > 0
    if ($initial_qty > 0) {
        $trans_stmt = $conn->prepare("
            INSERT INTO inventory_transactions 
            (inventory_id, part_id, transaction_type, quantity, reference, notes, unit_price, total_amount, transaction_date, document_type, document_number, created_by) 
            VALUES (?, ?, 'in', ?, 'Initial Stock', 'Initial stock entry', ?, ?, CURRENT_DATE, 'Stock Adjustment', ?, ?)
        ");
        
        $unit_cost = floatval($_POST['unit_cost']);
        $total_amount = $unit_cost * $initial_qty;
        $document_number = 'SA-' . str_pad($inventory_id, 3, '0', STR_PAD_LEFT);
        
        $trans_stmt->execute([
            $inventory_id,
            $_POST['part_id'],
            $initial_qty,
            $unit_cost,
            $total_amount,
            $document_number,
            $_SESSION['user_id'] ?? 0
        ]);
    }

    // Log the activity
    $log_stmt = $conn->prepare("
        INSERT INTO user_activity_log 
        (user_id, activity_type, description, ip_address, user_agent) 
        VALUES (?, ?, ?, ?, ?)
    ");

    $description = sprintf(
        'Created new inventory item: %s (ID: %d), Lot #%s',
        $_POST['part_name_number'],
        $inventory_id,
        $lot_number
    );
    
    $log_stmt->execute([
        $_SESSION['user_id'] ?? 0,
        'CREATE_INVENTORY',
        $description,
        $_SERVER['REMOTE_ADDR'] ?? '',
        $_SERVER['HTTP_USER_AGENT'] ?? ''
    ]);

    // Commit transaction
    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Inventory item added successfully',
        'inventory_id' => $inventory_id
    ]);

} catch (Exception $e) {
    // Rollback transaction if started
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    // Delete uploaded file if it exists
    if (isset($target_file) && file_exists($target_file)) {
        unlink($target_file);
    }

    // Log error but don't display it
    error_log('Inventory Add Error: ' . $e->getMessage());
    error_log('Inventory Add Error Trace: ' . $e->getTraceAsString());
    
    // Return JSON error response
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} 