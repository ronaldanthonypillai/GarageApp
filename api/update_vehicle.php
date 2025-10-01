<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    // Get POST data
    $data = json_decode(file_get_contents('php://input'), true);
    
    // Validate required fields
    $required_fields = ['vehicle_id', 'vehicle_type_id', 'year', 'make', 'model', 'vin', 'unit_number', 'status'];
    foreach ($required_fields as $field) {
        if (!isset($data[$field]) || empty($data[$field])) {
            throw new Exception("Field '$field' is required");
        }
    }

    // Validate status
    $valid_statuses = ['Drivable', 'In Service', 'Out of Service', 'Scrapped', 'Ordered'];
    if (!in_array($data['status'], $valid_statuses)) {
        throw new Exception('Invalid vehicle status');
    }



    // Check for duplicate VIN (excluding current vehicle)
    $stmt = $conn->prepare("SELECT COUNT(*) FROM vehicles WHERE vin = ? AND vehicle_id != ?");
    $stmt->execute([$data['vin'], $data['vehicle_id']]);
    if ($stmt->fetchColumn() > 0) {
        throw new Exception('Another vehicle with this VIN already exists');
    }
    
    // Check for duplicate unit number (excluding current vehicle)
    $stmt = $conn->prepare("SELECT COUNT(*) FROM vehicles WHERE unit_number = ? AND vehicle_id != ?");
    $stmt->execute([$data['unit_number'], $data['vehicle_id']]);
    if ($stmt->fetchColumn() > 0) {
        throw new Exception('Another vehicle with this unit number already exists');
    }

    // Start transaction
    $conn->beginTransaction();

    // Update vehicle
    $stmt = $conn->prepare("
        UPDATE vehicles SET
            vehicle_type_id = ?,
            year = ?,
            make = ?,
            model = ?,
            trim = ?,
            vin = ?,
            unit_number = ?,
            status = ?
        WHERE vehicle_id = ?
    ");

    $stmt->execute([
        $data['vehicle_type_id'],
        $data['year'],
        $data['make'],
        $data['model'],
        $data['trim'] ?? null,
        $data['vin'],
        $data['unit_number'],
        $data['status'],
        $data['vehicle_id']
    ]);

    // Commit transaction
    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Vehicle updated successfully',
        'vehicle_id' => $data['vehicle_id']
    ]);

} catch (PDOException $e) {
    // Rollback transaction on error
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    
    // Check for duplicate entry error
    if ($e->getCode() == 23000 && strpos($e->getMessage(), 'Duplicate entry') !== false) {
        if (strpos($e->getMessage(), 'vin') !== false) {
            http_response_code(409); // Conflict
            echo json_encode([
                'success' => false,
                'message' => 'A vehicle with this VIN already exists. Please check the VIN and try again.'
            ]);
        } elseif (strpos($e->getMessage(), 'unit_number') !== false) {
            http_response_code(409); // Conflict
            echo json_encode([
                'success' => false,
                'message' => 'A vehicle with this unit number already exists. Please check the unit number and try again.'
            ]);
        } else {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Database error: ' . $e->getMessage()
            ]);
        }
    } else {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Database error: ' . $e->getMessage()
        ]);
    }
} catch (Exception $e) {
    // Rollback transaction on error
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    
    // Handle our custom duplicate check error
    if ($e->getMessage() === 'Another vehicle with this VIN already exists') {
        http_response_code(409); // Conflict
        echo json_encode([
            'success' => false,
            'message' => 'A vehicle with this VIN already exists. Please check the VIN and try again.'
        ]);
    } elseif ($e->getMessage() === 'Another vehicle with this unit number already exists') {
        http_response_code(409); // Conflict
        echo json_encode([
            'success' => false,
            'message' => 'A vehicle with this unit number already exists. Please check the unit number and try again.'
        ]);
    } else {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }
} 