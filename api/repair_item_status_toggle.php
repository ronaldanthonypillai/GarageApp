<?php
session_start();
require_once '../includes/init.php';
require_once '../includes/auth_check.php';
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    // Get JSON data
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($data['repair_item_id']) || !is_numeric($data['repair_item_id'])) {
        throw new Exception('Invalid repair item ID');
    }

    $repair_item_id = (int)$data['repair_item_id'];

    // Start transaction
    $conn->beginTransaction();

    // Get current status and repair item info
    $stmt = $conn->prepare("
        SELECT ri.is_active, ri.name 
        FROM repair_items ri 
        WHERE ri.repair_item_id = ?
    ");
    $stmt->execute([$repair_item_id]);
    $repair_item = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$repair_item) {
        throw new Exception('Repair item not found');
    }

    // Toggle is_active status
    $new_status = $repair_item['is_active'] ? 0 : 1;
    $stmt = $conn->prepare("
        UPDATE repair_items 
        SET is_active = ? 
        WHERE repair_item_id = ?
    ");
    $stmt->execute([$new_status, $repair_item_id]);

    // Log the activity
    $action = $new_status ? 'unarchived' : 'archived';
    $stmt = $conn->prepare("
        INSERT INTO user_activity_log (user_id, activity_type, description, ip_address, user_agent)
        VALUES (?, 'toggle_repair_item_status', ?, ?, ?)
    ");
    $stmt->execute([
        $_SESSION['user_id'],
        "Repair item {$action}: {$repair_item['name']} (ID: {$repair_item_id})",
        $_SERVER['REMOTE_ADDR'],
        $_SERVER['HTTP_USER_AGENT']
    ]);

    // Commit transaction
    $conn->commit();

    // Return success response
    echo json_encode([
        'success' => true,
        'message' => "Repair item '{$repair_item['name']}' has been {$action} successfully",
        'new_status' => $new_status,
        'action' => $action
    ]);

} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
