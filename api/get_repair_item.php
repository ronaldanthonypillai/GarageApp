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
    if (!isset($_GET['id'])) {
        throw new Exception('Repair item ID is required');
    }

    // Get repair item details
    $stmt = $conn->prepare("
        SELECT 
            ri.*,
            u.username as created_by_name,
            GROUP_CONCAT(DISTINCT vt.name) as vehicle_types,
            GROUP_CONCAT(DISTINCT vt.vehicle_type_id) as vehicle_type_ids
        FROM repair_items ri
        LEFT JOIN users u ON ri.created_by = u.user_id
        LEFT JOIN repair_item_vehicle_types rivt ON ri.repair_item_id = rivt.repair_item_id
        LEFT JOIN vehicle_types vt ON rivt.vehicle_type_id = vt.vehicle_type_id
        WHERE ri.repair_item_id = ?
        GROUP BY ri.repair_item_id
    ");

    $stmt->execute([$_GET['id']]);
    $repair_item = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$repair_item) {
        throw new Exception('Repair item not found');
    }

    // Convert vehicle types string to array
    $repair_item['vehicle_types'] = $repair_item['vehicle_types'] ? explode(',', $repair_item['vehicle_types']) : [];
    $repair_item['vehicle_type_ids'] = $repair_item['vehicle_type_ids'] ? explode(',', $repair_item['vehicle_type_ids']) : [];

    // Get modules and their parts
    $stmt = $conn->prepare("
        SELECT 
            rm.*,
            GROUP_CONCAT(
                DISTINCT CONCAT_WS(':', 
                    rmp.inventory_id,
                    rmp.quantity,
                    i.part_name_number,
                    i.description,
                    i.unit_cost
                )
            ) as parts
        FROM repair_modules rm
        LEFT JOIN repair_module_parts rmp ON rm.module_id = rmp.module_id
        LEFT JOIN inventory i ON rmp.inventory_id = i.inventory_id
        WHERE rm.repair_item_id = ?
        GROUP BY rm.module_id
        ORDER BY rm.sequence_number
    ");

    $stmt->execute([$_GET['id']]);
    $modules = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Process modules and parts data
    foreach ($modules as &$module) {
        $parts_data = $module['parts'] ? explode(',', $module['parts']) : [];
        $module['parts'] = [];
        
        foreach ($parts_data as $part_string) {
            if (empty($part_string)) continue;
            
            list($inventory_id, $quantity, $part_name, $description, $unit_cost) = explode(':', $part_string);
            $module['parts'][] = [
                'inventory_id' => $inventory_id,
                'quantity' => $quantity,
                'part_name' => $part_name,
                'description' => $description,
                'unit_cost' => $unit_cost
            ];
        }
    }

    $repair_item['modules'] = $modules;

    echo json_encode([
        'success' => true,
        'repair_item' => $repair_item
    ]);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} 