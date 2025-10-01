<?php
require_once '../includes/init.php';
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    // Validate session
    if (!isset($_SESSION['user_id'])) {
        throw new Exception('Authentication required');
    }

    $assignment_id = intval($_GET['assignment_id'] ?? 0);
    
    if (!$assignment_id) {
        throw new Exception('Assignment ID is required');
    }

    // Get pending additional parts requests for this assignment
    $stmt = $conn->prepare("
        SELECT 
            wopu.work_order_parts_used_id,
            wopu.quantity,
            wopu.unit_price,
            wopu.total_price,
            wopu.status,
            wopu.created_at,
            wopu.notes,
            i.inventory_id,
            i.part_name_number,
            i.description,
            i.current_stock
        FROM work_order_parts_used wopu
        JOIN inventory i ON wopu.inventory_id = i.inventory_id
        JOIN work_order_repair_items wori ON wopu.work_order_repair_item_id = wori.work_order_repair_item_id
        JOIN mechanic_assignments ma ON wori.work_order_repair_item_id = ma.work_order_repair_item_id
        WHERE ma.assignment_id = ?
        AND wopu.status IN ('Pending Approval', 'Approved', 'Rejected')
        ORDER BY wopu.created_at DESC
    ");
    $stmt->execute([$assignment_id]);
    $additional_parts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'additional_parts' => $additional_parts
    ]);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?> 