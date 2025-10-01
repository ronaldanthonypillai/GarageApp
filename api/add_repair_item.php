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
    
    if (!isset($data['name']) || !isset($data['description']) || !isset($data['estimated_hours'])) {
        throw new Exception('Required fields are missing');
    }

    $conn->beginTransaction();

    // Insert repair item
    $stmt = $conn->prepare("
        INSERT INTO repair_items (
            name,
            description,
            estimated_hours,
            labor_cost,
            has_parts,
            work_description,
            total_estimated_cost
        ) VALUES (?, ?, ?, ?, ?, ?, ?)
    ");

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

    $stmt->execute([
        $data['name'],
        $data['description'],
        $data['estimated_hours'],
        isset($data['labor_cost']) ? $data['labor_cost'] : 0,
        isset($data['has_parts']) ? 1 : 0,
        $data['work_description'],
        $total_estimated_cost
    ]);

    $repair_item_id = $conn->lastInsertId();

    // Insert vehicle type associations
    $stmt = $conn->prepare("
        INSERT INTO repair_item_vehicle_types (
            repair_item_id,
            vehicle_type_id
        ) VALUES (?, ?)
    ");

    foreach ($data['vehicle_types'] as $vehicle_type_id) {
        $stmt->execute([$repair_item_id, $vehicle_type_id]);
    }

    // Handle parts if present
    if (isset($data['parts']) && is_array($data['parts']) && isset($data['quantities']) && is_array($data['quantities'])) {
        // Check for duplicate parts
        if (count($data['parts']) !== count(array_unique($data['parts']))) {
            throw new Exception('Each part can only be added once. Please combine quantities for duplicate parts.');
        }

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
                    $repair_item_id,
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
        'repair_item_created',
        "Created new repair item: {$data['name']} (ID: $repair_item_id)",
        $_SERVER['REMOTE_ADDR'],
        $_SERVER['HTTP_USER_AGENT']
    ]);

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Repair item created successfully',
        'repair_item_id' => $repair_item_id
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