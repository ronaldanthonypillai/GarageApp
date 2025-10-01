<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    if (!isset($_GET['vehicle_id'])) {
        throw new Exception('Vehicle ID is required');
    }

    $vehicle_id = $_GET['vehicle_id'];

    // Fetch defects for the vehicle with linked repair items
    $stmt = $conn->prepare("
        SELECT 
            d.*,
            v.vehicle_type_id,
            GROUP_CONCAT(dri.repair_item_id) as linked_repair_items
        FROM defects d
        JOIN vehicles v ON d.vehicle_id = v.vehicle_id
        LEFT JOIN defect_repair_items dri ON d.defect_id = dri.defect_id
        WHERE d.vehicle_id = ? 
        AND d.status = 'Open'
        AND d.work_order_id IS NULL
        GROUP BY d.defect_id
        ORDER BY d.created_at DESC
    ");
    $stmt->execute([$vehicle_id]);
    $defects = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'defects' => $defects
    ]);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} 