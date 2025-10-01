<?php
require_once '../includes/init.php';
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    if (!isset($_GET['assignment_id'])) {
        throw new Exception('Assignment ID is required');
    }

    $assignment_id = intval($_GET['assignment_id']);

    // Get the repair item ID from the assignment
    $stmt = $conn->prepare("
        SELECT wori.repair_item_id
        FROM mechanic_assignments ma
        JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
        WHERE ma.assignment_id = ?
    ");
    $stmt->execute([$assignment_id]);
    $repair = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$repair) {
        throw new Exception('Repair item not found');
    }

    // Check if all required parts are either used or rejected
    $stmt = $conn->prepare("
        SELECT 
            rip.inventory_id,
            rip.is_required,
            rip.quantity as required_quantity,
            COALESCE(
                (SELECT SUM(wopu.quantity)
                FROM work_order_parts_used wopu
                JOIN work_order_repair_items wori ON wopu.work_order_id = wori.work_order_id
                JOIN mechanic_assignments ma ON wori.work_order_repair_item_id = ma.work_order_repair_item_id
                WHERE ma.assignment_id = ? AND wopu.inventory_id = rip.inventory_id),
                0
            ) as used_quantity
        FROM repair_item_parts rip
        WHERE rip.repair_item_id = ?
    ");
    $stmt->execute([$assignment_id, $repair['repair_item_id']]);
    $parts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $can_complete = true;
    foreach ($parts as $part) {
        // If part is required and not fully used, work cannot be completed
        if ($part['is_required'] && $part['used_quantity'] < $part['required_quantity']) {
            $can_complete = false;
            break;
        }
    }

    echo json_encode([
        'success' => true,
        'can_complete' => $can_complete
    ]);

} catch (Exception $e) {
    error_log("Error in check_parts_status.php: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
} 