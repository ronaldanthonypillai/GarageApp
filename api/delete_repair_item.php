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

    $conn->beginTransaction();

    // Check if repair item exists
    $stmt = $conn->prepare("SELECT name FROM repair_items WHERE repair_item_id = ?");
    $stmt->execute([$data['repair_item_id']]);
    $repair_item = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$repair_item) {
        throw new Exception('Repair item not found');
    }

    // Check if repair item is associated with work orders
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM defect_repair_items WHERE repair_item_id = ?");
    $stmt->execute([$data['repair_item_id']]);
    $workOrderCount = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

    if ($workOrderCount > 0) {
        throw new Exception("Cannot delete repair item: It is associated with {$workOrderCount} work order(s). Please remove the repair item from all work orders first.");
    }

    // Delete associated vehicle types
    $stmt = $conn->prepare("DELETE FROM repair_item_vehicle_types WHERE repair_item_id = ?");
    $stmt->execute([$data['repair_item_id']]);

    // Delete associated parts
    $stmt = $conn->prepare("DELETE FROM repair_item_parts WHERE repair_item_id = ?");
    $stmt->execute([$data['repair_item_id']]);

    // Delete the repair item
    $stmt = $conn->prepare("DELETE FROM repair_items WHERE repair_item_id = ?");
    $stmt->execute([$data['repair_item_id']]);

    // Log the activity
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
        'repair_item_deleted',
        "Deleted repair item: {$repair_item['name']} (ID: {$data['repair_item_id']})",
        $_SERVER['REMOTE_ADDR'],
        $_SERVER['HTTP_USER_AGENT']
    ]);

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Repair item deleted successfully'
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