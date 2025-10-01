<?php
require_once 'config/database.php';

// Set up error handling
error_reporting(E_ALL);
ini_set('display_errors', 1);

try {
    // Start transaction
    $conn->beginTransaction();

    // Create necessary directories
    $image_dir = 'uploads/inventory/images';
    $qr_dir = 'uploads/inventory/qrcodes';

    if (!file_exists($image_dir)) {
        mkdir($image_dir, 0777, true);
    }
    if (!file_exists($qr_dir)) {
        mkdir($qr_dir, 0777, true);
    }

    // Get all inventory items
    $stmt = $conn->query("SELECT inventory_id, picture_url, qr_code FROM inventory WHERE picture_url != '' OR qr_code != ''");
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $updates = [];
    
    foreach ($items as $item) {
        // Handle picture URL
        if (!empty($item['picture_url'])) {
            $old_path = $item['picture_url'];
            if (strpos($old_path, 'uploads/inventory/') === 0 && strpos($old_path, 'uploads/inventory/images/') === false) {
                $filename = basename($old_path);
                $new_path = 'uploads/inventory/images/' . $filename;
                
                // Move the file if it exists
                if (file_exists($old_path)) {
                    rename($old_path, $new_path);
                    $updates[] = [
                        'id' => $item['inventory_id'],
                        'field' => 'picture_url',
                        'value' => $new_path
                    ];
                }
            }
        }

        // Handle QR code
        if (!empty($item['qr_code'])) {
            $old_path = $item['qr_code'];
            if (strpos($old_path, 'uploads/qrcodes/') === 0) {
                $filename = basename($old_path);
                $new_path = 'uploads/inventory/qrcodes/' . $filename;
                
                // Move the file if it exists
                if (file_exists($old_path)) {
                    rename($old_path, $new_path);
                    $updates[] = [
                        'id' => $item['inventory_id'],
                        'field' => 'qr_code',
                        'value' => $new_path
                    ];
                }
            }
        }
    }

    // Update database records
    if (!empty($updates)) {
        $update_stmt = $conn->prepare("UPDATE inventory SET {field} = ? WHERE inventory_id = ?");
        
        foreach ($updates as $update) {
            $update_stmt->execute([$update['value'], $update['id']]);
        }
    }

    // Log the migration
    $log_stmt = $conn->prepare("
        INSERT INTO user_activity_log 
        (user_id, activity_type, description, ip_address, user_agent) 
        VALUES (?, ?, ?, ?, ?)
    ");

    $log_stmt->execute([
        0, // System user
        'SYSTEM_MIGRATION',
        'Updated inventory file paths to new structure',
        'localhost',
        'Migration Script'
    ]);

    // Commit transaction
    $conn->commit();
    
    echo "Migration completed successfully.\n";
    echo "Updated " . count($updates) . " file paths.\n";

} catch (Exception $e) {
    // Rollback transaction on error
    if ($conn && $conn->inTransaction()) {
        $conn->rollBack();
    }
    
    echo "Error during migration: " . $e->getMessage() . "\n";
    exit(1);
} 