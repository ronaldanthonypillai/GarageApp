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

    // Get all required parts for this repair item
    $stmt = $conn->prepare("
        SELECT 
            i.inventory_id,
            i.part_name_number,
            i.current_stock,
            rip.quantity as required_quantity,
            rip.is_required,
            COALESCE(
                (SELECT SUM(quantity)
                FROM work_order_parts_used
                WHERE work_order_id = wo.work_order_id
                AND inventory_id = i.inventory_id
                AND status = 'Accepted'),
                0
            ) as used_quantity,
            (
                SELECT status
                FROM work_order_parts_used
                WHERE work_order_id = wo.work_order_id
                AND inventory_id = i.inventory_id
                AND work_order_repair_item_id = wori.work_order_repair_item_id
                ORDER BY created_at DESC
                LIMIT 1
            ) as part_status
        FROM mechanic_assignments ma
        JOIN work_order_repair_items wori ON ma.work_order_repair_item_id = wori.work_order_repair_item_id
        JOIN work_orders wo ON wori.work_order_id = wo.work_order_id
        JOIN repair_items ri ON wori.repair_item_id = ri.repair_item_id
        JOIN repair_item_parts rip ON ri.repair_item_id = rip.repair_item_id
        JOIN inventory i ON rip.inventory_id = i.inventory_id
        WHERE ma.assignment_id = ?
    ");
    $stmt->execute([$assignment_id]);
    $parts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'parts' => $parts
    ]);

} catch (Exception $e) {
    error_log("Error in get_required_parts.php: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
} 