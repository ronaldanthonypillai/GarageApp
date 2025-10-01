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
    // Get JSON data
    $data = json_decode(file_get_contents('php://input'), true);

    if (!isset($data['repair_item_id'])) {
        throw new Exception('Repair item ID is required');
    }

    $conn->beginTransaction();

    // Calculate total estimated cost (labor + parts)
    $total_estimated_cost = isset($data['labor_cost']) ? $data['labor_cost'] : 0;
    if (isset($data['parts']) && is_array($data['parts']) && isset($data['quantities']) && is_array($data['quantities'])) {
        // Get parts costs from inventory
        $parts_stmt = $conn->prepare("SELECT unit_cost FROM inventory WHERE inventory_id = ?");
        foreach ($data['parts'] as $index => $inventory_id) {
            if (!$inventory_id || !isset($data['quantities'][$index])) {
                continue;
            }
            $parts_stmt->execute([$inventory_id]);
            $part_cost = $parts_stmt->fetchColumn();
            $total_estimated_cost += $part_cost * $data['quantities'][$index];
        }
    }

    // Update repair item
    $updateFields = [];
    $params = [];

    if (isset($data['name'])) {
        $updateFields[] = "name = ?";
        $params[] = $data['name'];
    }
    if (isset($data['description'])) {
        $updateFields[] = "description = ?";
        $params[] = $data['description'];
    }
    if (isset($data['estimated_hours'])) {
        $updateFields[] = "estimated_hours = ?";
        $params[] = $data['estimated_hours'];
    }
    if (isset($data['labor_cost'])) {
        $updateFields[] = "labor_cost = ?";
        $params[] = $data['labor_cost'];
    }
    if (isset($data['has_parts'])) {
        $updateFields[] = "has_parts = ?";
        $params[] = $data['has_parts'] ? 1 : 0;
    }
    if (isset($data['work_description'])) {
        $updateFields[] = "work_description = ?";
        $params[] = $data['work_description'];
    }

    // Always update total_estimated_cost
    $updateFields[] = "total_estimated_cost = ?";
    $params[] = $total_estimated_cost;

    // Add repair_item_id to params array
    $params[] = $data['repair_item_id'];

    if (!empty($updateFields)) {
    $stmt = $conn->prepare("
        UPDATE repair_items 
            SET " . implode(", ", $updateFields) . "
        WHERE repair_item_id = ?
    ");
        $stmt->execute($params);
    }

    // Update vehicle type associations if provided
    if (isset($data['vehicle_types']) && is_array($data['vehicle_types'])) {
        // Remove existing associations
    $stmt = $conn->prepare("DELETE FROM repair_item_vehicle_types WHERE repair_item_id = ?");
    $stmt->execute([$data['repair_item_id']]);

        // Add new associations
    $stmt = $conn->prepare("
        INSERT INTO repair_item_vehicle_types (
            repair_item_id,
            vehicle_type_id
        ) VALUES (?, ?)
    ");

    foreach ($data['vehicle_types'] as $vehicle_type_id) {
        $stmt->execute([$data['repair_item_id'], $vehicle_type_id]);
    }
    }

    // Update parts if provided
    if (isset($data['parts']) && is_array($data['parts']) && isset($data['quantities']) && is_array($data['quantities'])) {
        // Check for duplicate parts
        if (count($data['parts']) !== count(array_unique($data['parts']))) {
            throw new Exception('Each part can only be added once. Please combine quantities for duplicate parts.');
        }

        // Remove existing parts
        $stmt = $conn->prepare("DELETE FROM repair_item_parts WHERE repair_item_id = ?");
        $stmt->execute([$data['repair_item_id']]);

        // Add new parts
        $stmt = $conn->prepare("
            INSERT INTO repair_item_parts (
                repair_item_id,
                inventory_id,
                quantity
            ) VALUES (?, ?, ?)
        ");

        foreach ($data['parts'] as $index => $inventory_id) {
            if (!$inventory_id || !isset($data['quantities'][$index])) {
                continue;
            }

            try {
            $stmt->execute([
                $data['repair_item_id'],
                $inventory_id,
                $data['quantities'][$index]
            ]);
            } catch (PDOException $e) {
                if ($e->getCode() == '23000') { // Duplicate entry error
                    throw new Exception('Each part can only be added once. Please combine quantities for duplicate parts.');
                }
                throw $e;
            }
        }
    }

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
        'repair_item_updated',
        "Updated repair item ID: {$data['repair_item_id']}",
        $_SERVER['REMOTE_ADDR'],
        $_SERVER['HTTP_USER_AGENT']
    ]);

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Repair item updated successfully',
        'repair_item_id' => $data['repair_item_id'],
        'total_estimated_cost' => $total_estimated_cost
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