<?php
require_once '../includes/session_config.php';
require_once '../includes/auth_check.php';
require_once '../config/database.php';

// Set JSON response headers
header('Content-Type: application/json');

try {
    // Validate required fields
    if (!isset($_POST['inventory_id']) || !is_numeric($_POST['inventory_id'])) {
        throw new Exception('Invalid inventory ID');
    }

    $inventory_id = (int)$_POST['inventory_id'];

    // Start transaction
    $conn->beginTransaction();

    // Check if inventory item exists
    $stmt = $conn->prepare("SELECT * FROM inventory WHERE inventory_id = ?");
    $stmt->execute([$inventory_id]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$item) {
        throw new Exception('Inventory item not found');
    }

    // Prepare updateable fields
    $updateFields = [];
    $params = [];

    // List of fields that can be updated
    $allowedFields = [
        'po_number',
        'description',
        'description_purchase',
        'description_sale',
        'sale_price',
        'min_reorder_point',
        'purchase_account',
        'sales_account',
        'cogs_account'
    ];

    // Build update query dynamically
    foreach ($allowedFields as $field) {
        if (isset($_POST[$field])) {
            $updateFields[] = "$field = ?";
            $params[] = $_POST[$field];
        }
    }

    // Handle picture upload if provided
    if (!empty($_FILES['picture']['name'])) {
        error_log('Processing file upload: ' . $_FILES['picture']['name']);
        
        $upload_dir = '../uploads/inventory/images/';
        if (!file_exists($upload_dir)) {
            error_log('Creating upload directory: ' . $upload_dir);
            if (!mkdir($upload_dir, 0777, true)) {
                error_log('Failed to create directory: ' . error_get_last()['message']);
                throw new Exception('Failed to create upload directory for pictures');
            }
        }
        
        if (!is_writable($upload_dir)) {
            error_log('Upload directory not writable: ' . $upload_dir);
            throw new Exception('Upload directory is not writable');
        }
        
        $file_extension = strtolower(pathinfo($_FILES['picture']['name'], PATHINFO_EXTENSION));
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
        
        error_log('File extension: ' . $file_extension);
        
        if (!in_array($file_extension, $allowed_extensions)) {
            error_log('Invalid file type: ' . $file_extension);
            throw new Exception('Invalid file type. Only JPG, PNG, and GIF files are allowed.');
        }
        
        if ($_FILES['picture']['size'] > 5 * 1024 * 1024) {
            error_log('File too large: ' . $_FILES['picture']['size'] . ' bytes');
            throw new Exception('File is too large. Maximum size is 5MB.');
        }
        
        $filename = uniqid() . '.' . $file_extension;
        $target_file = $upload_dir . $filename;
        
        error_log('Attempting to move uploaded file to: ' . $target_file);
        
        if (!move_uploaded_file($_FILES['picture']['tmp_name'], $target_file)) {
            $uploadError = error_get_last();
            error_log('Failed to move uploaded file. PHP Error: ' . ($uploadError ? $uploadError['message'] : 'Unknown error'));
            error_log('Upload error code: ' . $_FILES['picture']['error']);
            throw new Exception('Failed to upload picture file');
        }

        error_log('File successfully uploaded to: ' . $target_file);

        // Add picture_url to update fields
        $picture_url = str_replace('../', '', $target_file);
        $updateFields[] = "picture_url = ?";
        $params[] = $picture_url;

        // Delete old picture if exists
        if (!empty($item['picture_url']) && file_exists('../' . $item['picture_url'])) {
            error_log('Deleting old picture: ' . $item['picture_url']);
            if (!unlink('../' . $item['picture_url'])) {
                error_log('Warning: Failed to delete old picture: ' . error_get_last()['message']);
            }
        }
    }

    // Generate new QR code if part numbers changed
    if ($item['part_name_number'] !== $_POST['part_name_number'] ||
        $item['manufacturer_part_number'] !== $_POST['manufacturer_part_number'] ||
        $item['supplier_part_number'] !== $_POST['supplier_part_number']) {
        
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
        
        // QR code data with proper JSON encoding
        $qr_data = json_encode([
            'part_name' => $_POST['part_name_number'],
            'mfg_part' => $_POST['manufacturer_part_number'] ?? '',
            'sup_part' => $_POST['supplier_part_number'] ?? ''
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        
        // Generate QR code using PHP QR Code library
        require_once '../vendor/autoload.php';
        
        try {
            $options = new \chillerlan\QRCode\QROptions([
                'version'      => 7,  // Increased version for more data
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
            
            // Delete old QR code if exists
            if (!empty($item['qr_code']) && file_exists('../' . $item['qr_code'])) {
                unlink('../' . $item['qr_code']);
            }

            // Add QR code to update fields
            $updateFields[] = "qr_code = ?";
            $params[] = $qr_code_url;

        } catch (Exception $e) {
            error_log('QR Code Generation Error: ' . $e->getMessage());
            throw new Exception('Failed to generate QR code: ' . $e->getMessage());
        }
    }

    // Add updated_at timestamp
    $updateFields[] = "updated_at = CURRENT_TIMESTAMP";

    // If there are fields to update
    if (!empty($updateFields)) {
        // Build and execute update query
        $sql = "UPDATE inventory SET " . implode(", ", $updateFields) . " WHERE inventory_id = ?";
        $params[] = $inventory_id;

        error_log('Executing update query: ' . $sql);
        error_log('Query parameters: ' . print_r($params, true));

        $stmt = $conn->prepare($sql);
        if (!$stmt->execute($params)) {
            $error = $stmt->errorInfo();
            error_log('Database error: ' . print_r($error, true));
            throw new Exception('Failed to update inventory: ' . $error[2]);
        }

        error_log('Database update successful');

        // Log the activity
        $log_stmt = $conn->prepare("
            INSERT INTO user_activity_log 
            (user_id, activity_type, description, ip_address, user_agent) 
            VALUES (?, ?, ?, ?, ?)
        ");

        $description = sprintf(
            'Updated inventory item: %s (Lot #%s)',
            $item['part_name_number'],
            $item['lot_number']
        );

        $log_stmt->execute([
            $_SESSION['user_id'] ?? 1,
            'UPDATE_INVENTORY',
            $description,
            $_SERVER['REMOTE_ADDR'] ?? '',
            $_SERVER['HTTP_USER_AGENT'] ?? ''
        ]);
    }

    // Commit transaction
    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Inventory item updated successfully'
    ]);

} catch (Exception $e) {
    // Rollback transaction if started
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    // Delete uploaded file if it exists and there was an error
    if (isset($target_file) && file_exists($target_file)) {
        unlink($target_file);
    }

    error_log('Inventory Update Error: ' . $e->getMessage());
    error_log('POST Data: ' . print_r($_POST, true));
    if (isset($_FILES['picture'])) {
        error_log('File Upload Data: ' . print_r($_FILES['picture'], true));
    }

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} 