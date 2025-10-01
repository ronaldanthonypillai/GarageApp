<?php
session_start();
require_once '../includes/init.php';
require_once '../includes/auth_check.php';
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        throw new Exception('Invalid security token');
    }

    // Validate inventory_id
    if (!isset($_POST['inventory_id']) || !is_numeric($_POST['inventory_id'])) {
        throw new Exception('Invalid inventory ID');
    }

    $inventory_id = (int)$_POST['inventory_id'];

    // Start transaction
    $conn->beginTransaction();

    // Get current status and part info
    $stmt = $conn->prepare("
        SELECT i.is_active, i.part_id, i.part_name_number 
        FROM inventory i 
        WHERE i.inventory_id = ?
    ");
    $stmt->execute([$inventory_id]);
    $part = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$part) {
        throw new Exception('Part not found');
    }

    // Toggle is_active status for all lots of this part
    $new_status = $part['is_active'] ? 0 : 1;
    $stmt = $conn->prepare("
        UPDATE inventory 
        SET is_active = ? 
        WHERE part_id = ?
    ");
    $stmt->execute([$new_status, $part['part_id']]);

    // Log the activity
    $action = $new_status ? 'unarchived' : 'archived';
    $stmt = $conn->prepare("
        INSERT INTO user_activity_log (user_id, activity_type, description, ip_address, user_agent)
        VALUES (?, 'toggle_archive_status', ?, ?, ?)
    ");
    $stmt->execute([
        $_SESSION['user_id'],
        "Part {$action}: {$part['part_name_number']} (Part ID: {$part['part_id']})",
        $_SERVER['REMOTE_ADDR'],
        $_SERVER['HTTP_USER_AGENT']
    ]);

    // Commit transaction
    $conn->commit();

    // Return success response
    echo json_encode([
        'success' => true,
        'message' => "Part successfully " . ($new_status ? 'unarchived' : 'archived')
    ]);

} catch (Exception $e) {
    // Rollback transaction if active
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    // Return error response
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} 