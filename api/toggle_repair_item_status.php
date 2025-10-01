<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'User not logged in']);
    exit;
}

try {
    $data = json_decode(file_get_contents('php://input'), true);

    if (!isset($data['repair_item_id'])) {
        throw new Exception('Repair item ID is required');
    }

    if (!isset($data['is_active'])) {
        throw new Exception('Status (is_active) is required');
    }

    $conn->beginTransaction();

    // Check if repair item exists
    $stmt = $conn->prepare("SELECT name, is_active FROM repair_items WHERE repair_item_id = ?");
    $stmt->execute([$data['repair_item_id']]);
    $repair_item = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$repair_item) {
        throw new Exception('Repair item not found');
    }

    // Update the repair item status
    $stmt = $conn->prepare("UPDATE repair_items SET is_active = ? WHERE repair_item_id = ?");
    $stmt->execute([$data['is_active'] ? 1 : 0, $data['repair_item_id']]);

    // Log the activity
    $action = $data['is_active'] ? 'unarchived' : 'archived';
    $stmt = $conn->prepare("
        INSERT INTO user_activity_log (
            user_id,
            activity_type,
            description,
            ip_address,
            user_agent
        ) VALUES (?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        $_SESSION['user_id'],
        'repair_item_status_changed',
        "Repair item {$action}: {$repair_item['name']} (ID: {$data['repair_item_id']})",
        $_SERVER['REMOTE_ADDR'],
        $_SERVER['HTTP_USER_AGENT']
    ]);

    $conn->commit();

    $action_text = $data['is_active'] ? 'unarchived' : 'archived';
    echo json_encode([
        'success' => true,
        'message' => "Repair item {$action_text} successfully"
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
